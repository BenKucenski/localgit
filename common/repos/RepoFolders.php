<?php
declare(strict_types=1);

namespace common\repos;

use common\users\UserAccount;
use InvalidArgumentException;
use QuickDRY\Utilities\DataFolder;
use RuntimeException;

/**
 * How one user sorts their repositories on the dashboard: DATA_FOLDER/folders/<user hash>.json.
 *
 * Folders are only labels. The repositories stay where they are on disk, so their clone
 * addresses never change. A folder holds repositories and can't hold another folder.
 * A repository that is in no folder is shown at the top level. Assignments to repositories
 * that no longer exist are ignored when read, and dropped the next time anything is saved.
 */
final class RepoFolders
{
    public const int MAX_FOLDERS = 100;
    public const int NAME_MAX_LENGTH = 50;

    private const string FOLDER = 'folders';

    private readonly string $UserHash;

    public function __construct(UserAccount $account)
    {
        $this->UserHash = UserWorkspace::HashFor($account->Email);
    }

    /**
     * @return array{folders:string[],assign:array<string,string>} folder names in natural order,
     *         and repository name => folder name
     */
    public function All(): array
    {
        return self::Read($this->File());
    }

    /**
     * @param string[] $repositories the repositories that exist
     * @return array{folders:array<string,string[]>,loose:string[]} each folder's repositories, and
     *         the ones in no folder. Both in the order given.
     */
    public function Group(array $repositories): array
    {
        $all = $this->All();
        $folders = array_fill_keys($all['folders'], []);
        $loose = [];
        foreach ($repositories as $name) {
            $folder = $all['assign'][$name] ?? null;
            if ($folder !== null && isset($folders[$folder])) {
                $folders[$folder][] = $name;
            } else {
                $loose[] = $name;
            }
        }
        return ['folders' => $folders, 'loose' => $loose];
    }

    /** @return string|null what's wrong with a folder name, or null when it's fine */
    public static function NameProblem(string $name): ?string
    {
        if (trim($name) === '') {
            return 'Enter a folder name.';
        }
        if (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            return 'A folder name can be at most ' . self::NAME_MAX_LENGTH . ' characters.';
        }
        if (preg_match('/[\x00-\x1f\x7f]/', $name) || $name !== trim($name)) {
            return 'A folder name can\'t have control characters or start or end with a space.';
        }
        return null;
    }

    /**
     * @throws InvalidArgumentException with a message for the user
     * @throws RuntimeException when the folders can't be read or saved
     */
    public function Create(string $name): void
    {
        $name = trim($name);
        if ($problem = self::NameProblem($name)) {
            throw new InvalidArgumentException($problem);
        }
        $this->Update(function (array $data) use ($name): array {
            if (self::IndexOf($data['folders'], $name) !== null) {
                throw new InvalidArgumentException('You already have a folder named "' . $name . '".');
            }
            if (count($data['folders']) >= self::MAX_FOLDERS) {
                throw new InvalidArgumentException('You can have at most ' . self::MAX_FOLDERS . ' folders.');
            }
            $data['folders'][] = $name;
            return $data;
        });
    }

    /**
     * @throws InvalidArgumentException with a message for the user
     * @throws RuntimeException when the folders can't be read or saved
     */
    public function Rename(string $from, string $to): void
    {
        $to = trim($to);
        if ($problem = self::NameProblem($to)) {
            throw new InvalidArgumentException($problem);
        }
        $this->Update(function (array $data) use ($from, $to): array {
            $index = self::IndexOf($data['folders'], $from);
            if ($index === null) {
                throw new InvalidArgumentException('That folder no longer exists.');
            }
            $other = self::IndexOf($data['folders'], $to);
            if ($other !== null && $other !== $index) {
                throw new InvalidArgumentException('You already have a folder named "' . $to . '".');
            }
            $old = $data['folders'][$index];
            $data['folders'][$index] = $to;
            foreach ($data['assign'] as $repository => $folder) {
                if ($folder === $old) {
                    $data['assign'][$repository] = $to;
                }
            }
            return $data;
        });
    }

    /**
     * Its repositories go back to the top level.
     *
     * @throws InvalidArgumentException when there's no such folder
     * @throws RuntimeException when the folders can't be read or saved
     */
    public function Delete(string $name): void
    {
        $this->Update(function (array $data) use ($name): array {
            $index = self::IndexOf($data['folders'], $name);
            if ($index === null) {
                throw new InvalidArgumentException('That folder no longer exists.');
            }
            $old = $data['folders'][$index];
            array_splice($data['folders'], $index, 1);
            $data['assign'] = array_filter($data['assign'], static fn(string $folder) => $folder !== $old);
            return $data;
        });
    }

    /**
     * @param string|null $folder null (or an empty string) takes it out of its folder
     * @throws InvalidArgumentException for a bad repository name or a folder that doesn't exist
     * @throws RuntimeException when the folders can't be read or saved
     */
    public function Assign(string $repository, ?string $folder): void
    {
        if ($problem = UserWorkspace::NameProblem($repository)) {
            throw new InvalidArgumentException($problem);
        }
        $this->Update(function (array $data) use ($repository, $folder): array {
            if ($folder === null || $folder === '') {
                unset($data['assign'][$repository]);
                return $data;
            }
            $index = self::IndexOf($data['folders'], $folder);
            if ($index === null) {
                throw new InvalidArgumentException('That folder no longer exists.');
            }
            $data['assign'][$repository] = $data['folders'][$index];
            return $data;
        });
    }

    /** @param string[] $folders the position of a name, ignoring case */
    private static function IndexOf(array $folders, string $name): ?int
    {
        foreach ($folders as $index => $existing) {
            if (mb_strtolower($existing) === mb_strtolower($name)) {
                return $index;
            }
        }
        return null;
    }

    /**
     * @param callable(array):array $change gets the saved data and returns the new data
     * @throws RuntimeException when the file can't be locked or saved
     */
    private function Update(callable $change): void
    {
        $file = $this->File();
        $handle = fopen(dirname($file) . '/.lock', 'c');
        if ($handle === false || !flock($handle, LOCK_EX)) {
            throw new RuntimeException('Could not lock the folder files.');
        }
        try {
            $data = $change(self::Read($file));
            natcasesort($data['folders']);
            $data['folders'] = array_values($data['folders']);

            $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            // written aside and renamed, so a reader never sees half a file
            $temp = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';
            if ($json === false || @file_put_contents($temp, $json) !== strlen($json) || !@rename($temp, $file)) {
                @unlink($temp);
                throw new RuntimeException('Could not save ' . $file);
            }
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function File(): string
    {
        return DataFolder::Folder(self::FOLDER) . '/' . $this->UserHash . '.json';
    }

    /** @return array{folders:string[],assign:array<string,string>} */
    private static function Read(string $file): array
    {
        $empty = ['folders' => [], 'assign' => []];
        if (!is_file($file)) {
            return $empty;
        }
        $stored = json_decode((string)@file_get_contents($file), true);
        if (!is_array($stored)) {
            return $empty;
        }

        $folders = [];
        foreach (is_array($stored['folders'] ?? null) ? $stored['folders'] : [] as $name) {
            if (is_string($name) && self::NameProblem($name) === null && self::IndexOf($folders, $name) === null) {
                $folders[] = $name;
            }
        }
        $assign = [];
        foreach (is_array($stored['assign'] ?? null) ? $stored['assign'] : [] as $repository => $folder) {
            if (is_string($folder) && UserWorkspace::NameProblem((string)$repository) === null) {
                $index = self::IndexOf($folders, $folder);
                if ($index !== null) {
                    $assign[(string)$repository] = $folders[$index];
                }
            }
        }
        return ['folders' => $folders, 'assign' => $assign];
    }
}
