<?php
declare(strict_types=1);

namespace common\repos;

use common\git\GitRepository;
use common\git\GitTreeEntry;

/**
 * What the web pages show about a repository, with the slow parts cached. Commits passed in
 * must be full hashes (from Resolve()), because they're used as cache keys.
 */
final class RepoBrowser
{
    /** larger files aren't shown */
    public const int MAX_FILE_BYTES = 512 * 1024;
    /** larger diffs are cut off */
    public const int MAX_DIFF_BYTES = 512 * 1024;

    public function __construct(
        public readonly GitRepository $Repo,
        private readonly JsonCache    $Cache,
        private readonly ?LastModified $Modified = null
    )
    {
    }

    /**
     * A folder's entries, each with the commit that last changed it.
     *
     * @return array<int,array{name:string,type:string,mode:string,size:?int,commit:?array{hash:string,date:string,subject:string}}>
     */
    public function Folder(string $commit, string $path): array
    {
        return $this->Cache->Remember(['folder', $commit, $path], function () use ($commit, $path) {
            $entries = $this->Repo->ListTree($commit, $path);
            $last = $this->Modified?->Folder($this->Repo, $commit, $path);
            // search history only for what the file can't answer: older commits, tags, odd names
            if ($last === null || array_filter($entries, static fn(GitTreeEntry $e) => !isset($last[$e->Name]))) {
                $last = $this->Repo->LastCommits($commit, $path);
            }
            return array_map(static fn(GitTreeEntry $e) => [
                'name' => $e->Name,
                'type' => $e->Type,
                'mode' => $e->Mode,
                'size' => $e->Size,
                'commit' => $last[$e->Name] ?? null,
            ], $entries);
        });
    }

    public function CommitCount(string $commit, ?string $path = null): int
    {
        // zero isn't stored: it's what any made-up path gives
        return $this->Cache->Remember(['count', $commit, $path], fn() => $this->Repo->CountCommits($commit, $path) ?: null) ?? 0;
    }

    /** A GitTreeEntry type, or null when there's nothing at the path */
    public function PathType(string $commit, string $path): ?string
    {
        return $this->Cache->Remember(['type', $commit, $path], fn() => $this->Repo->PathType($commit, $path));
    }

    /**
     * The newest commit in $commit's history, or the newest that changed $path.
     *
     * @return array{hash:string,short:string,subject:string,author:string,date:string}|null
     */
    public function LatestCommit(string $commit, ?string $path = null): ?array
    {
        return $this->Cache->Remember(['latest', $commit, $path], function () use ($commit, $path) {
            $latest = $this->Repo->Log($commit, 1, path: $path)[0] ?? null;
            return $latest ? [
                'hash' => $latest->Hash,
                'short' => $latest->ShortHash,
                'subject' => $latest->Subject,
                'author' => $latest->AuthorName,
                'date' => $latest->AuthoredAt->format(DATE_ATOM),
            ] : null;
        });
    }

    /**
     * @return array{size:int,text:?string,reason:?string} text is null when it can't be shown
     */
    public function File(string $commit, string $path): array
    {
        $size = $this->Repo->FileSize($path, $commit);
        if ($size > self::MAX_FILE_BYTES) {
            return ['size' => $size, 'text' => null, 'reason' => 'This file is too large to show.'];
        }

        $text = $this->Repo->FileContents($path, $commit);
        if (str_contains($text, "\0")) {
            return ['size' => $size, 'text' => null, 'reason' => 'This is a binary file.'];
        }

        return ['size' => $size, 'text' => $text, 'reason' => null];
    }

    /**
     * A commit's patch, split into one part per file.
     *
     * @return array{parts:array<int,array{title:string,lines:array<int,array{kind:string,text:string}>}>,truncated:bool}
     */
    public function Patch(string $commit): array
    {
        $patch = $this->Repo->CommitDiff($commit, maxBytes: self::MAX_DIFF_BYTES + 1);
        $truncated = strlen($patch) > self::MAX_DIFF_BYTES;
        if ($truncated) {
            // end on a whole line
            $patch = substr($patch, 0, (int)strrpos(substr($patch, 0, self::MAX_DIFF_BYTES), "\n"));
        }
        return ['parts' => self::ParsePatch($patch), 'truncated' => $truncated];
    }

    /**
     * @return array<int,array{title:string,lines:array<int,array{kind:string,text:string}>}>
     *         kind is "add", "remove", "hunk", "note" or "same"
     */
    public static function ParsePatch(string $patch): array
    {
        $parts = [];
        $current = -1;
        $inHunk = false;

        foreach (explode("\n", rtrim($patch, "\n")) as $line) {
            if (str_starts_with($line, 'diff --git ')) {
                $parts[++$current] = ['title' => substr($line, strlen('diff --git ')), 'lines' => []];
                $inHunk = false;
                continue;
            }
            if ($current < 0) {
                continue;
            }

            if (str_starts_with($line, '@@')) {
                $inHunk = true;
                $kind = 'hunk';
            } elseif (!$inHunk) {
                if (str_starts_with($line, '--- ') || str_starts_with($line, '+++ ') || str_starts_with($line, 'index ')) {
                    continue; // repeats what the title says
                }
                $kind = 'note';
            } else {
                $kind = match ($line[0] ?? ' ') {
                    '+' => 'add',
                    '-' => 'remove',
                    '\\' => 'note',
                    default => 'same',
                };
            }
            $parts[$current]['lines'][] = ['kind' => $kind, 'text' => $line];
        }

        return $parts;
    }
}
