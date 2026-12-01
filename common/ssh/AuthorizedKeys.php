<?php
declare(strict_types=1);

namespace common\ssh;

use common\keys\SshKeyStore;
use common\keys\SshPublicKey;
use common\users\UserAccount;
use InvalidArgumentException;
use QuickDRY\Utilities\DataFolder;
use RuntimeException;

/**
 * Builds the SSH server's authorized_keys file from every account's saved keys. Each line
 * ties a key to the forced command, with its owner and id as arguments.
 */
final class AuthorizedKeys
{
    /**
     * @param string $launcher the program each key runs; no spaces or quotes, because the
     *                         SSH server passes the command through a shell
     * @return array{content:string,count:int,problems:string[]} a user whose keys can't be
     *         read is left out (and reported) rather than stopping everyone's update
     */
    public static function Build(string $launcher): array
    {
        if (!preg_match('#^[A-Za-z0-9_.:\\\\/-]+\z#', $launcher)) {
            throw new InvalidArgumentException('The launcher path may not contain spaces, quotes or other special characters: ' . $launcher);
        }

        $lines = [];
        $problems = [];
        $files = glob(DataFolder::Folder('keys') . '/*.json');
        if ($files === false) {
            throw new RuntimeException('Could not list the key files.');
        }
        sort($files);

        foreach ($files as $file) {
            $userHash = basename($file, '.json');
            try {
                $account = UserAccount::FindByHash($userHash);
                if (!$account) {
                    continue; // a deleted account's keys stay saved but stop working
                }
                foreach ((new SshKeyStore($account))->All() as $key) {
                    if (!preg_match('/^[0-9a-f]{16}\z/', (string)($key['id'] ?? ''))) {
                        throw new RuntimeException('a key has a bad id');
                    }
                    // rebuilt from the checked parts, so an edited key file can't add options or lines
                    $line = SshPublicKey::Parse((string)($key['key'] ?? ''))->Line();
                    $lines[] = 'restrict,command="' . $launcher . ' ' . $userHash . ' ' . $key['id'] . '" ' . $line;
                }
            } catch (InvalidArgumentException|RuntimeException $e) {
                $problems[] = $userHash . ': ' . $e->getMessage();
            }
        }

        $content = "# Written by localgit (tasks/sync_ssh_keys.php). Changes made here are lost.\n"
            . implode('', array_map(static fn(string $l) => $l . "\n", $lines));

        return ['content' => $content, 'count' => count($lines), 'problems' => $problems];
    }

    /**
     * The Windows launcher keys run. It exists so the command in authorized_keys needs no
     * quotes, whatever folder PHP is installed in.
     */
    public static function Launcher(string $php, string $script): string
    {
        foreach ([$php, $script] as $path) {
            if (preg_match('/["%\r\n]/', $path)) {
                throw new InvalidArgumentException('Unsupported character in the path: ' . $path);
            }
        }
        $backslashes = static fn(string $p) => str_replace('/', '\\', $p);

        return "@echo off\r\n\"" . $backslashes($php) . '" "' . $backslashes($script) . "\" %1 %2\r\n";
    }

    /**
     * Replaces a file only when its contents change, writing aside first so the SSH server
     * never reads half a file.
     *
     * @return bool whether it changed
     */
    public static function WriteIfChanged(string $file, string $content): bool
    {
        if (is_file($file) && file_get_contents($file) === $content) {
            return false;
        }
        $temp = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';
        if (@file_put_contents($temp, $content) !== strlen($content) || !@rename($temp, $file)) {
            @unlink($temp);
            throw new RuntimeException('Could not write ' . $file);
        }
        return true;
    }
}
