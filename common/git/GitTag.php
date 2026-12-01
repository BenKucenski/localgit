<?php
declare(strict_types=1);

namespace common\git;

final readonly class GitTag
{
    /**
     * @param string $Hash the tagged object (usually a commit), also for annotated tags
     * @param string $Subject first line of the tag message, or of the commit for a lightweight tag
     */
    public function __construct(
        public string $Name,
        public string $Hash,
        public bool   $IsAnnotated,
        public string $Subject
    )
    {
    }
}
