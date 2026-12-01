<?php
declare(strict_types=1);

namespace common\git;

/**
 * Outcome of a command that can stop on conflicts: merge, pull, rebase, cherry-pick, revert and
 * stash apply/pop. Conflicts aren't an exception, they're a state to resolve:
 *
 *   fix the files, Add() them, then Continue() - or Abort().
 *
 * Conflicts from a stash have nothing to continue or abort; fix and Add() the files. A stash that
 * conflicts is kept in the stash list.
 */
final readonly class GitMergeResult
{
    /**
     * @param string[] $Conflicts paths with conflicts
     */
    public function __construct(
        public GitResult $Result,
        public array     $Conflicts
    )
    {
    }

    public function HasConflicts(): bool
    {
        return (bool)$this->Conflicts;
    }
}
