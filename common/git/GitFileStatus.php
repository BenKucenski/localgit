<?php
declare(strict_types=1);

namespace common\git;

/**
 * One changed file. Index and WorkTree are git's status letters:
 * "." unchanged, M modified, T type changed, A added, D deleted, R renamed, C copied,
 * U unmerged, ? untracked.
 */
final readonly class GitFileStatus
{
    public function __construct(
        public string  $Path,
        public string  $Index,
        public string  $WorkTree,
        public ?string $OriginalPath = null,
        public bool    $IsConflict = false
    )
    {
    }

    public function IsUntracked(): bool
    {
        return $this->Index === '?';
    }

    public function IsStaged(): bool
    {
        return !$this->IsConflict && $this->Index !== '.' && $this->Index !== '?';
    }

    /** changed in the working tree but not staged (untracked files are reported separately) */
    public function IsUnstaged(): bool
    {
        return !$this->IsConflict && $this->WorkTree !== '.' && $this->WorkTree !== '?';
    }
}
