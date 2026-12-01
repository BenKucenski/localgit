<?php
declare(strict_types=1);

namespace common\git;

/**
 * Operations on one repository. Get one from GitClient::Open(), Init() or Clone().
 *
 * Paths are relative to the top of the working tree and are always literal (no wildcards).
 * Failures throw GitException; stopping on conflicts returns a GitMergeResult.
 *
 * Opening a repository doesn't make it trustworthy: committing, checking out, merging and
 * pushing run its hooks and any filters its config names. Only point this at repositories
 * you would run git in yourself.
 */
class GitRepository
{
    public const string RESET_SOFT = 'soft';
    public const string RESET_MIXED = 'mixed';
    public const string RESET_HARD = 'hard';

    public const string OPERATION_MERGE = 'merge';
    public const string OPERATION_REBASE = 'rebase';
    public const string OPERATION_CHERRY_PICK = 'cherry-pick';
    public const string OPERATION_REVERT = 'revert';

    public function __construct(
        public readonly GitClient $Git,
        public readonly string    $Path,
        public readonly bool      $IsBare = false
    )
    {
    }

    /**
     * Run any git command in this repository. See GitClient::Run().
     *
     * @param string[] $args
     */
    public function Run(array $args, ?string $input = null, ?int $timeout = null, bool $check = true, ?int $maxOutput = null): GitResult
    {
        return $this->Git->Run($args, $this->Path, $input, $timeout, $check, $maxOutput);
    }

    // ---- status and staging ----

    public function Status(): GitStatus
    {
        return GitStatus::Parse($this->Run(['status', '--porcelain=v2', '--branch', '-z', '--untracked-files=all'])->Output);
    }

    /**
     * Stage files, including deletions.
     *
     * @param string[]|string $paths
     */
    public function Add(array|string $paths): void
    {
        $this->Run(array_merge(['add', '-A', '--'], self::Paths($paths)));
    }

    public function AddAll(): void
    {
        $this->Run(['add', '-A']);
    }

    /**
     * Take files out of the index, keeping the changes in the working tree. For a staged rename
     * pass both the old and new path.
     *
     * @param string[]|string $paths
     */
    public function Unstage(array|string $paths): void
    {
        $this->Run(array_merge(['reset', '--quiet', '--'], self::Paths($paths)));
    }

    public function UnstageAll(): void
    {
        $this->Run(['reset', '--quiet']);
    }

    /**
     * DESTRUCTIVE: throw away unstaged changes to tracked files (they go back to what's staged).
     *
     * @param string[]|string $paths
     */
    public function DiscardChanges(array|string $paths): void
    {
        $this->Run(array_merge(['restore', '--worktree', '--'], self::Paths($paths)));
    }

    /**
     * DESTRUCTIVE: delete untracked files. Ignored files are left alone.
     *
     * @param string[]|string $paths
     */
    public function DeleteUntracked(array|string $paths): void
    {
        $this->Run(array_merge(['clean', '--force', '-d', '--quiet', '--'], self::Paths($paths)));
    }

    /**
     * Move or rename a tracked file.
     */
    public function Move(string $from, string $to): void
    {
        $this->Run(['mv', '--', $from, $to]);
    }

    /**
     * git rm.
     *
     * @param string[]|string $paths
     * @param bool $keepFile only stop tracking, leave the file on disk
     */
    public function Remove(array|string $paths, bool $keepFile = false): void
    {
        $args = ['rm', '-r', '--quiet'];
        if ($keepFile) {
            $args[] = '--cached';
        }
        $args[] = '--';
        $this->Run(array_merge($args, self::Paths($paths)));
    }

    // ---- commits and history ----

    /**
     * Commit what's staged.
     *
     * @param string|null $author "Name <email>", when it isn't the configured user
     * @return GitCommit the new commit
     */
    public function Commit(string $message, bool $amend = false, ?string $author = null, bool $allowEmpty = false): GitCommit
    {
        if (trim($message) === '') {
            throw new GitException('A commit message is required');
        }
        $args = ['commit', '--quiet', '--file=-'];
        if ($amend) {
            $args[] = '--amend';
        }
        if ($author !== null) {
            $args[] = '--author=' . $author;
        }
        if ($allowEmpty) {
            $args[] = '--allow-empty';
        }
        $this->Run($args, $message);

        return $this->GetCommit('HEAD');
    }

    /** The commit hash a branch, tag, "HEAD~2" etc. points to */
    public function Resolve(string $revision): string
    {
        GitClient::RequireName($revision, 'revision');
        $result = $this->Run(['rev-parse', '--verify', '--quiet', '--end-of-options', $revision . '^{commit}'], check: false);
        if (!$result->Succeeded()) {
            throw new GitException('Unknown revision: "' . $revision . '"', $result);
        }
        return $result->Text();
    }

    /** Resolve(), skipping the git call when given a full hash */
    private function Hash(string $revision): string
    {
        return preg_match('/^(?:[0-9a-f]{40}|[0-9a-f]{64})\z/', $revision) ? $revision : $this->Resolve($revision);
    }

    /** false before the first commit */
    public function HasCommits(): bool
    {
        return $this->Run(['rev-parse', '--verify', '--quiet', 'HEAD'], check: false)->Succeeded();
    }

    public function GetCommit(string $revision = 'HEAD'): GitCommit
    {
        return $this->Log($revision, 1)[0];
    }

    /**
     * Newest first.
     *
     * @param string|null $revision branch, tag, hash or range such as "main..feature"; null = HEAD
     * @param string|null $path only commits that changed this file or folder
     * @return GitCommit[]
     */
    public function Log(?string $revision = null, int $limit = 100, int $skip = 0, ?string $path = null, bool $allBranches = false): array
    {
        if ($revision === null && !$allBranches && !$this->HasCommits()) {
            return [];
        }

        $args = ['log', '-z', '--no-show-signature', '--format=' . GitCommit::FORMAT,
            '--max-count=' . max(0, $limit), '--skip=' . max(0, $skip)];
        if ($allBranches) {
            $args[] = '--all';
        }
        if ($revision !== null) {
            GitClient::RequireName($revision, 'revision');
            array_push($args, '--end-of-options', $revision);
        }
        $args[] = '--';
        if ($path !== null) {
            $args[] = self::Literal($path);
        }

        return GitCommit::Parse($this->Run($args)->Output);
    }

    /**
     * The patch a commit introduced. A merge commit is compared with its first parent.
     */
    public function CommitDiff(string $revision, ?string $path = null, ?int $maxBytes = null): string
    {
        $hash = $this->Hash($revision);
        $args = ['show', '--format=', '--patch', '--diff-merges=first-parent', '--no-show-signature',
            '--no-ext-diff', '--no-textconv', $hash, '--'];
        if ($path !== null) {
            $args[] = self::Literal($path);
        }
        return $this->Run($args, maxOutput: $maxBytes)->Output;
    }

    /**
     * Files a commit changed. A merge commit is compared with its first parent.
     *
     * @return array<int,array{status:string,path:string,originalPath:?string}>
     */
    public function CommitFiles(string $revision): array
    {
        $hash = $this->Hash($revision);
        return self::ParseNameStatus($this->Run(['show', '--format=', '--name-status', '-z', '--diff-merges=first-parent',
            '--no-show-signature', $hash, '--'])->Output);
    }

    /** Unstaged changes (working tree against the index) */
    public function Diff(?string $path = null): string
    {
        return $this->RunDiff([], $path);
    }

    /** Staged changes (index against HEAD) */
    public function DiffStaged(?string $path = null): string
    {
        return $this->RunDiff(['--cached'], $path);
    }

    /** Changes from one commit, branch or tag to another */
    public function DiffBetween(string $from, string $to, ?string $path = null): string
    {
        return $this->RunDiff([$this->Resolve($from), $this->Resolve($to)], $path);
    }

    /**
     * A file's contents at a revision.
     */
    public function FileContents(string $path, string $revision = 'HEAD'): string
    {
        $hash = $this->Hash($revision);
        return $this->Run(['cat-file', 'blob', $hash . ':' . str_replace('\\', '/', $path)])->Output;
    }

    /**
     * git blame, as git's --line-porcelain text.
     */
    public function Blame(string $path, string $revision = 'HEAD'): string
    {
        return $this->Run(['blame', '--line-porcelain', $this->Resolve($revision), '--', $path])->Output;
    }

    // ---- browsing a commit ----

    /**
     * What a path is at a revision: a GitTreeEntry type, or null when there's nothing there.
     * "" is the top folder.
     */
    public function PathType(string $revision, string $path = ''): ?string
    {
        $result = $this->Run(['cat-file', '-t', $this->ObjectName($revision, $path)], check: false);
        return $result->Succeeded() ? $result->Text() : null;
    }

    /** Size in bytes of a file at a revision, without reading it */
    public function FileSize(string $path, string $revision = 'HEAD'): int
    {
        return (int)$this->Run(['cat-file', '-s', $this->ObjectName($revision, $path)])->Text();
    }

    /**
     * The contents of one folder at a revision (not its sub-folders): folders first, then files.
     *
     * @return GitTreeEntry[]
     */
    public function ListTree(string $revision, string $path = ''): array
    {
        $output = $this->Run(['ls-tree', '-z', '--long', $this->ObjectName($revision, $path)])->Output;

        $entries = [];
        foreach (explode("\0", $output) as $record) {
            if ($record === '') {
                continue;
            }
            // <mode> <type> <hash> <size or ->\t<name>
            [$info, $name] = explode("\t", $record, 2);
            [$mode, $type, $hash, $size] = preg_split('/ +/', $info);
            $entries[] = new GitTreeEntry($name, $type, $mode, $hash, $size === '-' ? null : (int)$size);
        }

        usort($entries, static fn(GitTreeEntry $a, GitTreeEntry $b) =>
            [$a->Type !== GitTreeEntry::FOLDER, strtolower($a->Name), $a->Name]
            <=> [$b->Type !== GitTreeEntry::FOLDER, strtolower($b->Name), $b->Name]);

        return $entries;
    }

    /**
     * For each file or folder directly inside a folder, the newest commit that changed it.
     * History is read once; names last changed more than $maxCommits commits ago are left out.
     *
     * @return array<string,array{hash:string,date:string,subject:string}> keyed by entry name
     */
    public function LastCommits(string $revision, string $path = '', int $maxCommits = 5000): array
    {
        $hash = $this->Hash($revision);
        // dense-combined lists a merge's files only when it differs from every parent
        $args = ['log', '-z', '--no-show-signature', '--no-renames', '--diff-merges=dense-combined', '--name-only',
            '--format=%x01%H%x00%aI%x00%s', '--max-count=' . $maxCommits, $hash, '--'];
        $prefix = '';
        if ($path !== '') {
            self::RequireRepoPath($path);
            $args[] = self::Literal($path);
            $prefix = $path . '/';
        }

        $found = [];
        $commit = null;
        $tokens = explode("\0", $this->Run($args)->Output);
        for ($i = 0, $n = count($tokens); $i < $n; $i++) {
            $token = ltrim($tokens[$i], "\n");
            if ($token === '') {
                continue;
            }
            if ($token[0] === "\x01") {
                $commit = ['hash' => substr($token, 1), 'date' => $tokens[++$i], 'subject' => $tokens[++$i]];
                continue;
            }
            if ($commit && str_starts_with($token, $prefix)) {
                $name = explode('/', substr($token, strlen($prefix)), 2)[0];
                $found[$name] ??= $commit;
            }
        }
        return $found;
    }

    /** How many commits Log() would return without a limit */
    public function CountCommits(string $revision = 'HEAD', ?string $path = null): int
    {
        $args = ['rev-list', '--count', $this->Hash($revision), '--'];
        if ($path !== null) {
            $args[] = self::Literal($path);
        }
        return (int)$this->Run($args)->Text();
    }

    /**
     * Rejects paths that aren't plain "folder/file" paths inside the repository.
     *
     * @throws GitException
     */
    public static function RequireRepoPath(string $path): void
    {
        if (str_contains($path, "\0") || str_contains($path, '\\')
            || array_intersect(explode('/', $path), ['', '.', '..'])) {
            throw new GitException('Invalid path in the repository: "' . $path . '"');
        }
    }

    /** "<commit>:<path>", which git reads literally */
    private function ObjectName(string $revision, string $path): string
    {
        if ($path !== '') {
            self::RequireRepoPath($path);
        }
        return $this->Hash($revision) . ':' . $path;
    }

    // ---- branches ----

    /** null when HEAD is detached */
    public function CurrentBranch(): ?string
    {
        $result = $this->Run(['symbolic-ref', '--quiet', '--short', 'HEAD'], check: false);
        return $result->Succeeded() ? $result->Text() : null;
    }

    /**
     * Local branches, and remote-tracking ones if asked. A new repository has none until its
     * first commit.
     *
     * @return GitBranch[]
     */
    public function Branches(bool $includeRemote = false): array
    {
        $args = ['for-each-ref',
            '--format=%(refname)%00%(objectname)%00%(HEAD)%00%(upstream:short)%00%(symref)%00%(contents:subject)',
            'refs/heads'];
        if ($includeRemote) {
            $args[] = 'refs/remotes';
        }

        $branches = [];
        foreach ($this->Run($args)->Lines() as $line) {
            [$ref, $hash, $current, $upstream, $symref, $subject] = explode("\0", $line, 6);
            if ($symref !== '') {
                continue; // origin/HEAD is an alias, not a branch
            }
            $remote = str_starts_with($ref, 'refs/remotes/');
            $branches[] = new GitBranch(
                substr($ref, strlen($remote ? 'refs/remotes/' : 'refs/heads/')),
                $hash,
                $current === '*',
                $remote,
                $upstream === '' ? null : $upstream,
                $subject
            );
        }
        return $branches;
    }

    public function BranchExists(string $name): bool
    {
        return $this->Run(['show-ref', '--verify', '--quiet', 'refs/heads/' . $name], check: false)->Succeeded();
    }

    public function CreateBranch(string $name, ?string $startPoint = null, bool $checkout = false): void
    {
        GitClient::RequireName($name, 'branch name');
        $args = $checkout ? ['switch', '--quiet', '--create', $name] : ['branch', $name];
        if ($startPoint !== null) {
            GitClient::RequireName($startPoint, 'start point');
            $args[] = $startPoint;
        }
        $this->Run($args);
    }

    /**
     * Switch to a branch. A name that only exists on one remote creates a local tracking branch.
     */
    public function Checkout(string $branch): void
    {
        GitClient::RequireName($branch, 'branch name');
        $this->Run(['switch', '--quiet', $branch]);
    }

    /** Check out a commit or tag without being on a branch (detached HEAD) */
    public function CheckoutDetached(string $revision): void
    {
        $this->Run(['switch', '--quiet', '--detach', $this->Resolve($revision)]);
    }

    public function RenameBranch(string $from, string $to): void
    {
        GitClient::RequireName($from, 'branch name');
        GitClient::RequireName($to, 'branch name');
        $this->Run(['branch', '--move', $from, $to]);
    }

    /**
     * @param bool $force DESTRUCTIVE: delete even if its commits aren't merged anywhere
     */
    public function DeleteBranch(string $name, bool $force = false): void
    {
        GitClient::RequireName($name, 'branch name');
        $this->Run(['branch', $force ? '-D' : '-d', $name]);
    }

    /** e.g. SetUpstream('main', 'origin/main') */
    public function SetUpstream(string $branch, string $upstream): void
    {
        GitClient::RequireName($branch, 'branch name');
        GitClient::RequireName($upstream, 'upstream');
        $this->Run(['branch', '--set-upstream-to=' . $upstream, $branch]);
    }

    // ---- merge, rebase, cherry-pick, revert, reset ----

    /**
     * Merge a branch into the current one.
     *
     * @param bool $noFastForward always create a merge commit
     */
    public function Merge(string $revision, bool $noFastForward = false, ?string $message = null): GitMergeResult
    {
        GitClient::RequireName($revision, 'revision');
        $args = ['merge', '--no-edit'];
        if ($noFastForward) {
            $args[] = '--no-ff';
        }
        if ($message !== null) {
            $args[] = '--message=' . $message;
        }
        $args[] = $revision;
        return $this->RunMerging($args);
    }

    /** Replay the current branch's commits on top of another branch */
    public function Rebase(string $onto): GitMergeResult
    {
        GitClient::RequireName($onto, 'revision');
        return $this->RunMerging(['rebase', $onto]);
    }

    /** Copy a (non-merge) commit onto the current branch */
    public function CherryPick(string $revision): GitMergeResult
    {
        return $this->RunMerging(['cherry-pick', $this->Resolve($revision)]);
    }

    /** New commit that undoes a (non-merge) commit */
    public function Revert(string $revision): GitMergeResult
    {
        return $this->RunMerging(['revert', '--no-edit', $this->Resolve($revision)]);
    }

    /** The merge, rebase, cherry-pick or revert that is waiting to be finished (an OPERATION_ constant) */
    public function OperationInProgress(): ?string
    {
        if ($this->GitPathExists('rebase-merge') || $this->GitPathExists('rebase-apply')) {
            return self::OPERATION_REBASE;
        }
        if ($this->GitPathExists('MERGE_HEAD')) {
            return self::OPERATION_MERGE;
        }
        if ($this->GitPathExists('CHERRY_PICK_HEAD')) {
            return self::OPERATION_CHERRY_PICK;
        }
        if ($this->GitPathExists('REVERT_HEAD')) {
            return self::OPERATION_REVERT;
        }
        return null;
    }

    /** Finish the operation in progress after resolving and adding the conflicted files */
    public function Continue(): GitMergeResult
    {
        return $this->RunMerging([$this->RequireOperation(), '--continue']);
    }

    /** Cancel the operation in progress and go back to how things were before it */
    public function Abort(): void
    {
        $this->Run([$this->RequireOperation(), '--abort']);
    }

    /**
     * Move the current branch.
     *
     * @param string $mode RESET_SOFT keeps changes staged, RESET_MIXED keeps them unstaged,
     *                     RESET_HARD is DESTRUCTIVE: uncommitted changes are lost
     */
    public function Reset(string $revision = 'HEAD', string $mode = self::RESET_MIXED): void
    {
        if (!in_array($mode, [self::RESET_SOFT, self::RESET_MIXED, self::RESET_HARD], true)) {
            throw new GitException('Unknown reset mode: "' . $mode . '"');
        }
        $this->Run(['reset', '--quiet', '--' . $mode, $this->Resolve($revision), '--']);
    }

    // ---- tags ----

    /** @return GitTag[] */
    public function Tags(): array
    {
        $result = $this->Run(['for-each-ref',
            '--format=%(refname)%00%(objectname)%00%(*objectname)%00%(objecttype)%00%(contents:subject)',
            'refs/tags']);

        $tags = [];
        foreach ($result->Lines() as $line) {
            [$ref, $object, $target, $type, $subject] = explode("\0", $line, 5);
            $tags[] = new GitTag(substr($ref, strlen('refs/tags/')), $target ?: $object, $type === 'tag', $subject);
        }
        return $tags;
    }

    /**
     * @param string|null $message makes an annotated tag
     */
    public function CreateTag(string $name, string $revision = 'HEAD', ?string $message = null): void
    {
        GitClient::RequireName($name, 'tag name');
        $hash = $this->Resolve($revision);
        if ($message === null) {
            $this->Run(['tag', $name, $hash]);
        } else {
            $this->Run(['tag', '--annotate', '--file=-', $name, $hash], $message);
        }
    }

    public function DeleteTag(string $name): void
    {
        GitClient::RequireName($name, 'tag name');
        $this->Run(['tag', '--delete', $name]);
    }

    // ---- remotes and syncing ----

    /** @return GitRemote[] */
    public function Remotes(): array
    {
        $remotes = [];
        foreach ($this->Run(['remote'])->Lines() as $name) {
            $remotes[] = new GitRemote(
                $name,
                $this->Run(['remote', 'get-url', $name])->Text(),
                $this->Run(['remote', 'get-url', '--push', $name])->Text()
            );
        }
        return $remotes;
    }

    public function AddRemote(string $name, string $url): void
    {
        GitClient::RequireName($name, 'remote name');
        GitClient::RequireUrl($url);
        $this->Run(['remote', 'add', $name, $url]);
    }

    public function SetRemoteUrl(string $name, string $url): void
    {
        GitClient::RequireName($name, 'remote name');
        GitClient::RequireUrl($url);
        $this->Run(['remote', 'set-url', $name, $url]);
    }

    public function RenameRemote(string $from, string $to): void
    {
        GitClient::RequireName($from, 'remote name');
        GitClient::RequireName($to, 'remote name');
        $this->Run(['remote', 'rename', $from, $to]);
    }

    public function RemoveRemote(string $name): void
    {
        GitClient::RequireName($name, 'remote name');
        $this->Run(['remote', 'remove', $name]);
    }

    /**
     * @param string|null $remote null = all remotes
     * @param bool $prune forget remote branches that were deleted
     */
    public function Fetch(?string $remote = null, bool $prune = false): GitResult
    {
        $args = ['fetch'];
        if ($prune) {
            $args[] = '--prune';
        }
        if ($remote === null) {
            $args[] = '--all';
        } else {
            GitClient::RequireName($remote, 'remote name');
            $args[] = $remote;
        }
        return $this->Run($args, timeout: $this->Git->NetworkTimeout);
    }

    /**
     * Fetch and bring the current branch up to date.
     *
     * @param bool $rebase rebase local commits instead of merging
     * @param bool $fastForwardOnly fail rather than merge or rebase when the branches have diverged
     */
    public function Pull(?string $remote = null, ?string $branch = null, bool $rebase = false, bool $fastForwardOnly = false): GitMergeResult
    {
        $args = ['pull', '--no-edit', $rebase ? '--rebase' : '--no-rebase'];
        if ($fastForwardOnly) {
            $args[] = '--ff-only';
        }
        array_push($args, ...self::RemoteAndBranch($remote, $branch));

        return $this->RunMerging($args, $this->Git->NetworkTimeout);
    }

    /**
     * @param string|null $remote null = the branch's upstream
     * @param bool $setUpstream track the pushed branch (needs $remote and $branch)
     * @param bool $forceWithLease DESTRUCTIVE: overwrite the remote branch, unless it moved since the last fetch
     * @param bool $tags push tags too
     */
    public function Push(?string $remote = null, ?string $branch = null, bool $setUpstream = false, bool $forceWithLease = false, bool $tags = false): GitResult
    {
        // "+branch" is a force push and ":branch" deletes, so a name can't smuggle those in
        if ($branch !== null && ($branch === '' || $branch[0] === '+' || str_contains($branch, ':'))) {
            throw new GitException('Invalid branch name: "' . $branch . '"');
        }
        $args = ['push'];
        if ($setUpstream) {
            if ($remote === null || $branch === null) {
                throw new GitException('Setting the upstream needs a remote and a branch');
            }
            $args[] = '--set-upstream';
        }
        if ($forceWithLease) {
            $args[] = '--force-with-lease';
        }
        if ($tags) {
            $args[] = '--tags';
        }
        array_push($args, ...self::RemoteAndBranch($remote, $branch));

        return $this->Run($args, timeout: $this->Git->NetworkTimeout);
    }

    /** DESTRUCTIVE: delete a branch on the remote */
    public function DeleteRemoteBranch(string $remote, string $branch): GitResult
    {
        GitClient::RequireName($remote, 'remote name');
        GitClient::RequireName($branch, 'branch name');
        return $this->Run(['push', $remote, '--delete', 'refs/heads/' . $branch], timeout: $this->Git->NetworkTimeout);
    }

    // ---- stash ----

    /** @return GitStash[] newest first */
    public function Stashes(): array
    {
        $output = $this->Run(['stash', 'list', '-z', '--no-show-signature', '--format=%H%x00%gs'])->Output;
        if ($output === '') {
            return [];
        }

        $stashes = [];
        foreach (array_chunk(explode("\0", rtrim($output, "\0")), 2) as $i => [$hash, $message]) {
            $stashes[] = new GitStash($i, $hash, $message);
        }
        return $stashes;
    }

    /**
     * Shelve uncommitted changes.
     *
     * @return bool false when there was nothing to stash
     */
    public function StashPush(?string $message = null, bool $includeUntracked = false): bool
    {
        $before = count($this->Stashes());
        $args = ['stash', 'push', '--quiet'];
        if ($includeUntracked) {
            $args[] = '--include-untracked';
        }
        if ($message !== null) {
            $args[] = '--message=' . $message;
        }
        $this->Run($args);

        return count($this->Stashes()) > $before;
    }

    /** Bring a stash back and keep it in the list */
    public function StashApply(int $index = 0): GitMergeResult
    {
        return $this->RunMerging(['stash', 'apply', '--quiet', self::StashName($index)]);
    }

    /** Bring a stash back and remove it from the list (it stays if there are conflicts) */
    public function StashPop(int $index = 0): GitMergeResult
    {
        return $this->RunMerging(['stash', 'pop', '--quiet', self::StashName($index)]);
    }

    /** DESTRUCTIVE */
    public function StashDrop(int $index = 0): void
    {
        $this->Run(['stash', 'drop', '--quiet', self::StashName($index)]);
    }

    // ---- config ----

    /** The value in effect (repository, user or system); null when unset */
    public function GetConfig(string $key): ?string
    {
        GitClient::RequireName($key, 'config key');
        $result = $this->Run(['config', '--null', '--get', $key], check: false);
        if ($result->ExitCode === 1) {
            return null;
        }
        if (!$result->Succeeded()) {
            throw new GitException('Could not read config "' . $key . '": ' . trim($result->ErrorOutput), $result);
        }
        return substr($result->Output, 0, -1);
    }

    /**
     * Sets a value for this repository only. Many keys name programs for git to run, so never
     * let user input choose the key.
     */
    public function SetConfig(string $key, string $value): void
    {
        GitClient::RequireName($key, 'config key');
        $this->Run(['config', '--local', '--replace-all', '--', $key, $value]);
    }

    // ---- helpers ----

    private function RunMerging(array $args, ?int $timeout = null): GitMergeResult
    {
        // only conflicts this command created count; with older ones git just refuses to run
        $isContinue = ($args[1] ?? null) === '--continue';
        $existing = $isContinue ? [] : $this->ConflictPaths();

        $result = $this->Run($args, timeout: $timeout, check: false);
        $conflicts = $this->ConflictPaths();

        if (!$result->Succeeded() && (!$conflicts || $existing)) {
            $message = trim($result->ErrorOutput . "\n" . $result->Output);
            throw new GitException(GitClient::HideCredentials('git ' . implode(' ', $args) . ' failed: ' . $message), $result);
        }

        return new GitMergeResult($result, $conflicts);
    }

    /** @return string[] */
    private function ConflictPaths(): array
    {
        $output = $this->Run(['diff', '--name-only', '--diff-filter=U', '-z'])->Output;
        return array_values(array_unique(array_filter(explode("\0", $output), static fn(string $p) => $p !== '')));
    }

    private function RequireOperation(): string
    {
        return $this->OperationInProgress()
            ?? throw new GitException('There is no merge, rebase, cherry-pick or revert in progress');
    }

    private function GitPathExists(string $name): bool
    {
        $path = $this->Run(['rev-parse', '--git-path', $name])->Text();
        if (!GitClient::IsAbsolutePath($path)) {
            $path = $this->Path . '/' . $path;
        }
        clearstatcache(true, $path);
        return file_exists($path);
    }

    private function RunDiff(array $revisions, ?string $path): string
    {
        $args = array_merge(['diff', '--no-ext-diff', '--no-textconv'], $revisions, ['--']);
        if ($path !== null) {
            $args[] = self::Literal($path);
        }
        return $this->Run($args)->Output;
    }

    private static function ParseNameStatus(string $output): array
    {
        $parts = explode("\0", rtrim($output, "\0"));
        $files = [];
        for ($i = 0, $n = count($parts); $i + 1 < $n;) {
            $status = $parts[$i++][0];
            $original = $status === 'R' || $status === 'C' ? $parts[$i++] : null;
            $files[] = ['status' => $status, 'path' => $parts[$i++], 'originalPath' => $original];
        }
        return $files;
    }

    /**
     * An empty list is refused: "git reset --" or "git clean --" with no paths acts on everything.
     *
     * @return string[]
     */
    private static function Paths(array|string $paths): array
    {
        $paths = array_values((array)$paths);
        if (!$paths || in_array('', $paths, true)) {
            throw new GitException('At least one path is required, and paths may not be empty');
        }
        return array_map(self::Literal(...), $paths);
    }

    /**
     * A pathspec that matches only this file or folder. (The GIT_LITERAL_PATHSPECS variable would
     * do this globally, but it breaks "git stash push --include-untracked".)
     */
    private static function Literal(string $path): string
    {
        return ':(literal)' . $path;
    }

    /** @return string[] */
    private static function RemoteAndBranch(?string $remote, ?string $branch): array
    {
        if ($remote === null) {
            if ($branch !== null) {
                throw new GitException('A branch needs a remote');
            }
            return [];
        }
        GitClient::RequireName($remote, 'remote name');
        if ($branch === null) {
            return [$remote];
        }
        GitClient::RequireName($branch, 'branch name');
        return [$remote, $branch];
    }

    private static function StashName(int $index): string
    {
        if ($index < 0) {
            throw new GitException('Invalid stash index: ' . $index);
        }
        return 'stash@{' . $index . '}';
    }
}
