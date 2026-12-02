<?php
declare(strict_types=1);

namespace common\repos;

use common\git\GitRepository;
use QuickDRY\Utilities\DataFolder;
use RuntimeException;

/**
 * When each file and folder was last changed, kept in one JSON file per repository
 * (DATA_FOLDER/cache/<user hash>/<repository>/modified.json) for the tip of every branch.
 *
 * It's brought up to date after a push, reading only the new commits, so the code browser
 * doesn't have to search history and the dashboard doesn't have to run git at all. Commits made
 * some other way (straight in the server's folder) are picked up the next time the repository is
 * looked at. Deleting the file is safe: it's written again the same way.
 */
final class LastModified
{
    /** change this when the shape of the file changes, so old files are rebuilt */
    private const int VERSION = 2;
    /** reading a long history for the first time can take a while */
    private const int TIMEOUT = 300;

    /** @param string $scope "<user hash>/<repository in lower case>". It must come from checked values. */
    public function __construct(private readonly string $scope)
    {
    }

    /**
     * Brings the file up to date with the repository's branches.
     *
     * @return array<string,array{commit:string,time:int,paths:array,commits:array}> by branch name
     * @throws RuntimeException when git or the file fails
     */
    public function Update(GitRepository $repo): array
    {
        $stored = $this->Read();
        $current = [];
        $done = [];
        $times = [];
        foreach ($repo->Run(['for-each-ref', '--format=%(objectname) %(committerdate:unix)', 'refs/heads'])->Lines() as $line) {
            [$hash, $time] = array_pad(explode(' ', $line, 2), 2, '');
            $times[$hash] = (int)$time;
        }
        foreach ($repo->Branches() as $branch) {
            if ($branch->IsRemote) {
                continue;
            }
            $old = $stored[$branch->Name] ?? null;
            // branches often share a tip, and a new branch usually starts at another's
            $same = $done[$branch->Hash] ?? null;
            foreach ($same ? [] : $stored as $entry) {
                if ($entry['commit'] === $branch->Hash) {
                    $same = $entry;
                    break;
                }
            }
            if (!$same) {
                $isNewer = $old && $repo->Run(['merge-base', '--is-ancestor', $old['commit'], $branch->Hash], check: false)->Succeeded();
                // a rewritten branch (or a new one) is read from the start
                $same = $isNewer
                    ? self::Merge($old, $this->Collect($repo, $branch->Hash, $old['commit']))
                    : $this->Collect($repo, $branch->Hash, null);
            }
            $same['time'] = $times[$branch->Hash] ?? 0;
            $current[$branch->Name] = $done[$branch->Hash] = $same;
        }

        // loose comparison: the same entries in another order aren't a change. An empty
        // repository still gets a file, which is how it's told apart from one never recorded.
        if ($current != $stored || !is_file($this->File())) {
            $this->Write($current);
        }

        return $current;
    }

    /**
     * When the repository last changed, from the file alone: git isn't run.
     *
     * @return array{recorded:bool,time:?int} "recorded" is false when there's no usable file yet;
     *         "time" is the newest branch's last commit (Unix time), or null when there are none
     */
    public function Latest(): array
    {
        $branches = $this->Read();
        $recorded = $branches !== [];
        if (!$recorded) {
            try {
                $stored = json_decode((string)@file_get_contents($this->File()), true);
                $recorded = is_array($stored) && ($stored['version'] ?? null) === self::VERSION;
            } catch (RuntimeException $e) {
                error_log($e->getMessage());
            }
        }
        $times = array_filter(array_column($branches, 'time'));

        return ['recorded' => $recorded, 'time' => $times ? max($times) : null];
    }

    /**
     * The last change to each file and folder directly inside a folder.
     *
     * @param string $commit full hash. Only branch tips are kept.
     * @return array<string,array{hash:string,date:string,subject:string}>|null keyed by name,
     *         or null when this commit isn't the tip of a branch
     */
    public function Folder(GitRepository $repo, string $commit, string $path): ?array
    {
        $entry = self::At($this->Read(), $commit);
        if (!$entry) {
            $isTip = array_filter($repo->Branches(), static fn($b) => !$b->IsRemote && $b->Hash === $commit);
            if (!$isTip) {
                return null;
            }
            // out of date: something was committed without a push through this server
            $entry = self::At($this->Update($repo), $commit);
            if (!$entry) {
                return null;
            }
        }

        $prefix = $path === '' ? '' : $path . '/';
        $found = [];
        foreach ($entry['paths'] as $name => $hash) {
            $name = (string)$name;
            if (!str_starts_with($name, $prefix)) {
                continue;
            }
            $name = substr($name, strlen($prefix));
            if ($name === '' || str_contains($name, '/') || !isset($entry['commits'][$hash])) {
                continue;
            }
            [, $date, $subject] = $entry['commits'][$hash];
            $found[$name] = ['hash' => $hash, 'date' => $date, 'subject' => $subject];
        }

        return $found;
    }

    private static function At(array $branches, string $commit): ?array
    {
        foreach ($branches as $entry) {
            if ($entry['commit'] === $commit) {
                return $entry;
            }
        }
        return null;
    }

    /**
     * Reads history from $tip, back to but not including $since.
     *
     * @return array{commit:string,paths:array<string,string>,commits:array<string,array{0:int,1:string,2:string}>}
     */
    private function Collect(GitRepository $repo, string $tip, ?string $since): array
    {
        // dense-combined lists a merge's files only when it differs from every parent
        $args = ['log', '-z', '--no-show-signature', '--no-renames', '--diff-merges=dense-combined', '--name-only',
            '--format=%x01%H%x00%ct%x00%aI%x00%s', $tip];
        if ($since !== null) {
            $args[] = '^' . $since;
        }
        $args[] = '--';

        $paths = [];
        $commits = [];
        $hash = null;
        $info = null;
        $tokens = explode("\0", $repo->Run($args, timeout: self::TIMEOUT)->Output);
        for ($i = 0, $n = count($tokens); $i < $n; $i++) {
            $token = ltrim($tokens[$i], "\n");
            if ($token === '') {
                continue;
            }
            if ($token[0] === "\x01") {
                $hash = substr($token, 1);
                $info = [(int)$tokens[++$i], $tokens[++$i], $tokens[++$i]];
                continue;
            }
            if ($hash === null) {
                continue;
            }
            // the file, then each folder it's in. Newest comes first, so the first one seen stays.
            for ($name = $token; ; $name = substr($name, 0, $slash)) {
                if (!isset($paths[$name])) {
                    $paths[$name] = $hash;
                    $commits[$hash] = $info;
                }
                $slash = strrpos($name, '/');
                if ($slash === false) {
                    break;
                }
            }
        }

        return ['commit' => $tip, 'paths' => $paths, 'commits' => $commits];
    }

    /** Adds newer commits to an entry. A merged-in commit that's older than what's there doesn't replace it. */
    private static function Merge(array $old, array $new): array
    {
        $paths = $old['paths'];
        $commits = $old['commits'] + $new['commits'];
        foreach ($new['paths'] as $name => $hash) {
            if (!isset($paths[$name]) || $new['commits'][$hash][0] >= ($commits[$paths[$name]][0] ?? 0)) {
                $paths[$name] = $hash;
            }
        }
        // forget commits that no path points to any more
        $commits = array_intersect_key($commits, array_flip($paths));

        return ['commit' => $new['commit'], 'paths' => $paths, 'commits' => $commits];
    }

    private function File(): string
    {
        return DataFolder::File('cache/' . $this->scope . '/modified.json');
    }

    /** @return array<string,array> by branch name; empty when there's no usable file */
    private function Read(): array
    {
        try {
            $file = $this->File();
        } catch (RuntimeException $e) {
            error_log('Last-modified file unavailable: ' . $e->getMessage());
            return [];
        }
        $stored = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;

        return is_array($stored) && ($stored['version'] ?? null) === self::VERSION && is_array($stored['branches'] ?? null)
            ? $stored['branches']
            : [];
    }

    private function Write(array $branches): void
    {
        $file = $this->File();
        $json = json_encode(['version' => self::VERSION, 'branches' => (object)$branches],
            JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        // written aside and renamed, so another request never reads half a file
        $temp = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';
        if ($json === false || @file_put_contents($temp, $json) !== strlen($json) || !@rename($temp, $file)) {
            @unlink($temp);
            // the answer is still right; it's just worked out again next time
            error_log('Could not save ' . $file);
        }
    }
}
