<?php
declare(strict_types=1);

namespace pages\repo\commit;

use common\git\GitCommit;
use common\git\GitException;
use common\web\RepoPage;

/**
 * One commit (?hash=): its message, the files it changed and the diff. A merge is compared
 * with its first parent.
 */
class commit extends RepoPage
{
    public const int MAX_FILES = 500;

    public static ?GitCommit $Info = null;
    /** @var array<int,array{status:string,path:string,originalPath:?string}> */
    public static array $Files = [];
    public static int $FileCount = 0;
    /** RepoBrowser::Patch() */
    public static array $Patch = ['parts' => [], 'truncated' => false];

    public static function Get(): void
    {
        self::Load(static function (): void {
            $hash = self::Query('hash');
            // only hashes here, so a commit page's address always means the same commit
            if (!preg_match('/^[0-9a-f]{4,64}\z/i', $hash)) {
                self::NotFound('Commit not found.');
                return;
            }
            try {
                $hash = self::$Browser->Repo->Resolve($hash);
            } catch (GitException) {
                self::NotFound('Commit not found.');
                return;
            }

            self::$Info = self::$Browser->Repo->GetCommit($hash);
            $files = self::$Browser->Repo->CommitFiles($hash);
            self::$FileCount = count($files);
            self::$Files = array_slice($files, 0, self::MAX_FILES);
            self::$Patch = self::$Browser->Patch($hash);
        });
    }
}
