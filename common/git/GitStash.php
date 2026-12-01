<?php
declare(strict_types=1);

namespace common\git;

final readonly class GitStash
{
    /**
     * @param int $Index position in the stash list, 0 is the newest. It shifts as stashes are added or dropped.
     */
    public function __construct(
        public int    $Index,
        public string $Hash,
        public string $Message
    )
    {
    }
}
