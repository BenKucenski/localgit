<?php
declare(strict_types=1);

namespace pages\repo\refs;

use common\git\GitBranch;
use common\git\GitTag;
use common\web\RepoPage;

/**
 * The repository's branches and tags. Always read live: they move.
 */
class refs extends RepoPage
{
    /** @var GitBranch[] */
    public static array $Branches = [];
    /** @var GitTag[] */
    public static array $Tags = [];

    public static function Get(): void
    {
        self::Load(static function (): void {
            self::$Branches = self::$Browser->Repo->Branches();
            self::$Tags = self::$Browser->Repo->Tags();
        });
    }
}
