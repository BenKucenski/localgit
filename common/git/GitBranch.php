<?php
declare(strict_types=1);

namespace common\git;

final readonly class GitBranch
{
    /**
     * @param string $Name e.g. "main", or "origin/main" for a remote branch
     * @param string|null $Upstream the branch this one tracks, e.g. "origin/main"
     */
    public function __construct(
        public string  $Name,
        public string  $Hash,
        public bool    $IsCurrent,
        public bool    $IsRemote,
        public ?string $Upstream,
        public string  $Subject
    )
    {
    }
}
