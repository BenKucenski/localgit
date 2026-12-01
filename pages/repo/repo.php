<?php
declare(strict_types=1);

namespace pages\repo;

use common\git\GitTreeEntry;
use common\repos\UserWorkspace;
use common\web\RepoPage;
use common\web\Visitor;
use models\CurrentUser;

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
    /** true on the repository's top page, where the clone directions go */
    public static bool $ShowClone = false;
    /** the repository's folder, for cloning without SSH; null unless local details may be shown */
    public static ?string $CloneSource = null;

    public static function Get(): void
    {
        self::Load(static function (): void {
            self::$Path = self::Query('path');
            if (trim(self::$Path, '/') === '') {
                self::PrepareClone();
            }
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

    /**
     * The SSH address (when SSH is set up) is shown to everyone. The folder path only works on
     * this computer and reveals where things are, so it needs MaySeeLocalDetails().
     */
    private static function PrepareClone(): void
    {
        self::$ShowClone = true;
        // repositories made before the push settings existed get them now
        (new UserWorkspace(CurrentUser::Account()))->AcceptPushes(self::$Browser->Repo);
        if (Visitor::MaySeeLocalDetails()) {
            self::$CloneSource = self::$Browser->Repo->Path;
        }
    }
}
