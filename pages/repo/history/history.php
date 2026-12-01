<?php
declare(strict_types=1);

namespace pages\repo\history;

use common\git\GitCommit;
use common\web\RepoPage;

/**
 * Commits reachable from a branch, tag or commit, optionally only those that changed ?path=.
 */
class history extends RepoPage
{
    public const int PER_PAGE = 30;

    public static string $Path = '';
    /** @var GitCommit[] */
    public static array $Commits = [];
    public static int $Page = 1;
    public static int $Pages = 1;
    public static int $Total = 0;

    public static function Get(): void
    {
        self::Load(static function (): void {
            self::$Path = trim(self::Query('path'), '/');
            if (self::$Commit === null) {
                return;
            }

            // the path may have been deleted since, so it isn't required to exist
            $path = self::$Path === '' ? null : self::$Path;
            self::$Total = self::$Browser->CommitCount(self::$Commit, $path);
            self::$Pages = max(1, (int)ceil(self::$Total / self::PER_PAGE));
            self::$Page = min(self::$Pages, max(1, (int)self::Query('p')));
            self::$Commits = self::$Browser->Repo->Log(self::$Commit, self::PER_PAGE, (self::$Page - 1) * self::PER_PAGE, $path);
        });
    }
}
