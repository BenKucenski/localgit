<?php
declare(strict_types=1);

namespace common\git;

use DateTimeImmutable;

final readonly class GitCommit
{
    /** git log --format for Parse(): NUL separated fields, in constructor order */
    public const string FORMAT = '%H%x00%h%x00%P%x00%an%x00%ae%x00%aI%x00%cn%x00%ce%x00%cI%x00%s%x00%b';
    private const int FIELDS = 11;

    /**
     * @param string[] $Parents more than one for a merge commit
     */
    public function __construct(
        public string            $Hash,
        public string            $ShortHash,
        public array             $Parents,
        public string            $AuthorName,
        public string            $AuthorEmail,
        public DateTimeImmutable $AuthoredAt,
        public string            $CommitterName,
        public string            $CommitterEmail,
        public DateTimeImmutable $CommittedAt,
        public string            $Subject,
        public string            $Body
    )
    {
    }

    public function IsMerge(): bool
    {
        return count($this->Parents) > 1;
    }

    /**
     * @param string $output of "git log -z --format=FORMAT"
     * @return self[]
     */
    public static function Parse(string $output): array
    {
        if ($output === '') {
            return [];
        }
        if (str_ends_with($output, "\0")) {
            $output = substr($output, 0, -1);
        }

        $commits = [];
        foreach (array_chunk(explode("\0", $output), self::FIELDS) as $f) {
            $commits[] = new self(
                $f[0],
                $f[1],
                $f[2] === '' ? [] : explode(' ', $f[2]),
                $f[3],
                $f[4],
                new DateTimeImmutable($f[5]),
                $f[6],
                $f[7],
                new DateTimeImmutable($f[8]),
                $f[9],
                rtrim($f[10], "\r\n")
            );
        }
        return $commits;
    }
}
