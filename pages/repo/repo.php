<?php
declare(strict_types=1);

namespace pages\repo;

use common\git\GitTreeEntry;
use common\web\RepoPage;

/**
 * The code at a branch, tag or commit: a folder listing or one file.
 */
class repo extends RepoPage
{
    public static string $Path = '';
    /** @var array<int,array>|null set when $Path is a folder */
    public static ?array $Entries = null;
    /** set when $Path is a file: RepoBrowser::File() */
    public static ?array $File = null;
    /** the README of the folder being shown */
    public static ?array $Readme = null;
    public static ?string $ReadmeName = null;
    /** RepoBrowser::LatestCommit() */
    public static ?array $Latest = null;
    public static int $CommitCount = 0;

    public static function Get(): void
    {
        self::Load(static function (): void {
            self::$Path = self::Query('path');
            if (self::$Commit === null) {
                return; // no commits yet
            }

            $path = trim(self::$Path, '/');
            // "." and ".." never name anything in a commit
            $type = array_intersect(explode('/', $path), $path === '' ? [] : ['', '.', '..']) || str_contains($path, '\\') || str_contains($path, "\0")
                ? null
                : self::$Browser->PathType(self::$Commit, $path);
            self::$Path = $path;

            if ($type === GitTreeEntry::FOLDER) {
                self::$Entries = self::$Browser->Folder(self::$Commit, $path);
                foreach (self::$Entries as $entry) {
                    if ($entry['type'] === GitTreeEntry::FILE && preg_match('/^readme(\.(md|markdown|txt))?\z/i', $entry['name'])) {
                        self::$ReadmeName = $entry['name'];
                        self::$Readme = self::$Browser->File(self::$Commit, ltrim($path . '/' . $entry['name'], '/'));
                        break;
                    }
                }
            } elseif ($type === GitTreeEntry::FILE) {
                self::$File = self::$Browser->File(self::$Commit, $path);
            } else {
                self::NotFound('That file or folder doesn\'t exist here.');
                return;
            }

            self::$Latest = self::$Browser->LatestCommit(self::$Commit, $path === '' ? null : $path);
            self::$CommitCount = self::$Browser->CommitCount(self::$Commit, $path === '' ? null : $path);
        });
    }
}
