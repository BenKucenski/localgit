<?php
declare(strict_types=1);

namespace common\keys;

use common\users\UserAccount;
use InvalidArgumentException;
use QuickDRY\Utilities\DataFolder;
use RuntimeException;

/**
 * Users' SSH public keys: one JSON file per user, DATA_FOLDER/keys/<user hash>.json.
 *
 * A key can be registered only once across all users, so that a key will identify exactly
 * one account when it's used to sign in over SSH.
 *
 * Deleting an account leaves its key file. Anything that authenticates with these keys must
 * also check that the account still exists.
 */
final class SshKeyStore
{
    public const int MAX_KEYS = 50;
    public const int TITLE_MAX_LENGTH = 100;

    private const string FOLDER = 'keys';

    private readonly string $UserHash;

    public function __construct(UserAccount $account)
    {
        $this->UserHash = hash('sha256', UserAccount::NormalizeEmail($account->Email));
    }

    /**
     * @return array<int,array{id:string,title:string,type:string,key:string,fingerprint:string,created_at:string}>
     *         oldest first
     */
    public function All(): array
    {
        return self::Read($this->File());
    }

    /**
     * @param string $title blank uses the key's comment
     * @throws InvalidArgumentException with a message for the user
     * @throws RuntimeException when the keys can't be read or saved
     */
    public function Add(string $title, string $publicKey): array
    {
        $key = SshPublicKey::Parse($publicKey);
        $title = self::CleanTitle($title !== '' && trim($title) !== '' ? $title : $key->Comment);
        $fingerprint = $key->Fingerprint();

        return $this->Locked(function () use ($key, $title, $fingerprint): array {
            // every user's file, inside the lock, so two requests can't both register a key
            foreach (glob(self::Folder() . '/*.json') ?: [] as $file) {
                if (in_array($fingerprint, array_column(self::Read($file), 'fingerprint'), true)) {
                    throw new InvalidArgumentException('That key has already been added.');
                }
            }

            $keys = $this->All();
            if (count($keys) >= self::MAX_KEYS) {
                throw new InvalidArgumentException('You can have at most ' . self::MAX_KEYS . ' keys. Delete one first.');
            }

            $added = [
                'id' => bin2hex(random_bytes(8)),
                'title' => $title,
                'type' => $key->Type,
                'key' => $key->Line(),
                'fingerprint' => $fingerprint,
                'created_at' => gmdate('c'),
            ];
            $keys[] = $added;
            $this->Write($keys);
            return $added;
        });
    }

    /** @return bool false when you have no key with that id */
    public function Delete(string $id): bool
    {
        return $this->Locked(function () use ($id): bool {
            $keys = $this->All();
            $kept = array_values(array_filter($keys, static fn(array $k) => $k['id'] !== $id));
            if (count($kept) === count($keys)) {
                return false;
            }
            $this->Write($kept);
            return true;
        });
    }

    private static function CleanTitle(string $title): string
    {
        $title = trim($title);
        if ($title === '') {
            throw new InvalidArgumentException('Enter a title, such as the name of the computer the key is on.');
        }
        if (!mb_check_encoding($title, 'UTF-8') || preg_match('/\p{C}/u', $title)) {
            throw new InvalidArgumentException('The title has characters that aren\'t allowed.');
        }
        if (mb_strlen($title) > self::TITLE_MAX_LENGTH) {
            throw new InvalidArgumentException('The title can be at most ' . self::TITLE_MAX_LENGTH . ' characters.');
        }
        return $title;
    }

    private static function Folder(): string
    {
        return DataFolder::Folder(self::FOLDER);
    }

    private function File(): string
    {
        return self::Folder() . '/' . $this->UserHash . '.json';
    }

    /** A damaged file is an error, never treated as empty: saving would then throw keys away */
    private static function Read(string $file): array
    {
        clearstatcache(true, $file);
        if (!is_file($file)) {
            return [];
        }
        $data = json_decode((string)file_get_contents($file), true);
        if (!is_array($data) || !is_array($data['keys'] ?? null)) {
            throw new RuntimeException('A key file is damaged: ' . $file);
        }
        return $data['keys'];
    }

    private function Write(array $keys): void
    {
        $json = json_encode(['keys' => $keys], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
        $file = $this->File();
        // written aside and renamed, so a failure can't leave half a file
        $temp = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';
        if (@file_put_contents($temp, $json) !== strlen($json) || !@rename($temp, $file)) {
            @unlink($temp);
            throw new RuntimeException('Could not save the keys.');
        }
    }

    private function Locked(callable $action): mixed
    {
        $handle = fopen(self::Folder() . '/.lock', 'c');
        if ($handle === false || !flock($handle, LOCK_EX)) {
            throw new RuntimeException('Could not lock the key files.');
        }
        try {
            return $action();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
