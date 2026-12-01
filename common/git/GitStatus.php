<?php
declare(strict_types=1);

namespace common\git;

/**
 * The state of the working tree.
 */
final readonly class GitStatus
{
    /**
     * @param string|null $Branch null when HEAD is detached
     * @param string|null $Head commit hash; null before the first commit
     * @param int|null $Ahead commits not on the upstream; null without an upstream (or if it's gone)
     * @param GitFileStatus[] $Files
     */
    public function __construct(
        public ?string $Branch,
        public ?string $Head,
        public ?string $Upstream,
        public ?int    $Ahead,
        public ?int    $Behind,
        public array   $Files
    )
    {
    }

    public function IsClean(): bool
    {
        return !$this->Files;
    }

    /** @return GitFileStatus[] */
    public function Staged(): array
    {
        return $this->Filter(static fn(GitFileStatus $f) => $f->IsStaged());
    }

    /** @return GitFileStatus[] */
    public function Unstaged(): array
    {
        return $this->Filter(static fn(GitFileStatus $f) => $f->IsUnstaged());
    }

    /** @return GitFileStatus[] */
    public function Untracked(): array
    {
        return $this->Filter(static fn(GitFileStatus $f) => $f->IsUntracked());
    }

    /** @return GitFileStatus[] */
    public function Conflicts(): array
    {
        return $this->Filter(static fn(GitFileStatus $f) => $f->IsConflict);
    }

    private function Filter(callable $test): array
    {
        return array_values(array_filter($this->Files, $test));
    }

    /**
     * Parses "git status --porcelain=v2 --branch -z".
     */
    public static function Parse(string $output): self
    {
        $branch = $head = $upstream = $ahead = $behind = null;
        $files = [];
        $records = explode("\0", $output);

        for ($i = 0, $n = count($records); $i < $n; $i++) {
            $record = $records[$i];
            if ($record === '') {
                continue;
            }

            switch ($record[0]) {
                case '#':
                    [, $key, $value] = explode(' ', $record, 3);
                    if ($key === 'branch.oid') {
                        $head = $value === '(initial)' ? null : $value;
                    } elseif ($key === 'branch.head') {
                        $branch = $value === '(detached)' ? null : $value;
                    } elseif ($key === 'branch.upstream') {
                        $upstream = $value;
                    } elseif ($key === 'branch.ab') {
                        [$a, $b] = explode(' ', $value);
                        $ahead = abs((int)$a);
                        $behind = abs((int)$b);
                    }
                    break;
                case '1': // 1 XY sub mH mI mW hH hI path
                    $p = explode(' ', $record, 9);
                    $files[] = new GitFileStatus($p[8], $p[1][0], $p[1][1]);
                    break;
                case '2': // 2 XY sub mH mI mW hH hI Xscore path, then the original path
                    $p = explode(' ', $record, 10);
                    $files[] = new GitFileStatus($p[9], $p[1][0], $p[1][1], $records[++$i]);
                    break;
                case 'u': // u XY sub m1 m2 m3 mW h1 h2 h3 path
                    $p = explode(' ', $record, 11);
                    $files[] = new GitFileStatus($p[10], $p[1][0], $p[1][1], null, true);
                    break;
                case '?':
                    $files[] = new GitFileStatus(substr($record, 2), '?', '?');
                    break;
            }
        }

        return new self($branch, $head, $upstream, $ahead, $behind, $files);
    }
}
