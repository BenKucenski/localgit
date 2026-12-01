<?php
declare(strict_types=1);

namespace pages\repo;

use common\git\GitTreeEntry;
use common\repos\UserWorkspace;
use common\web\RepoPage;
use models\CurrentUser;
use QuickDRY\Web\Server;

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
    /** what to give "git clone": the folder's path; null for visitors on another computer */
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
     * Cloning works only from the folder itself so far, so the path is only useful (and only
     * shown) to a browser on this computer. Server::REMOTE_ADDR() sees through a local proxy.
     */
    private static function PrepareClone(): void
    {
        self::$ShowClone = true;
        $address = (string)Server::REMOTE_ADDR();
        if ($address === '::1' || Server::IPInRange($address, '127.0.0.0/8')) {
            // repositories made before this setting existed get it now
            (new UserWorkspace(CurrentUser::Account()))->AcceptPushes(self::$Browser->Repo);
            self::$CloneSource = self::$Browser->Repo->Path;
        }
    }
}
