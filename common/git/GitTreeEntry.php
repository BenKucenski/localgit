<?php
declare(strict_types=1);

namespace common\git;

/**
 * One entry in a folder at some commit.
 */
final readonly class GitTreeEntry
{
    public const string FOLDER = 'tree';
    public const string FILE = 'blob';
    public const string SUBMODULE = 'commit';

    /**
     * @param string $Type FOLDER, FILE or SUBMODULE
     * @param string $Mode git's file mode, e.g. 100644, or 120000 for a symlink
     * @param int|null $Size bytes, for files
     */
    public function __construct(
        public string $Name,
        public string $Type,
        public string $Mode,
        public string $Hash,
        public ?int   $Size
    )
    {
    }
}
