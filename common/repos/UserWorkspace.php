<?php
declare(strict_types=1);

namespace common\repos;

use common\git\GitClient;
use common\git\GitException;
use common\git\GitRepository;
use common\users\UserAccount;
use InvalidArgumentException;
use QuickDRY\Utilities\DataFolder;
use RuntimeException;

/**
 * One user's repositories, in DATA_FOLDER/<user hash>/<name>.
 *
 * This is the only way web code should get a GitRepository. A request supplies a repository
 * NAME, never a path: don't create a GitClient in a page, and don't pass request data to Run().
 *
 * What keeps a user inside their folder:
 *  - names can't contain path separators or ".."
 *  - Open() checks where the folder, its .git and its working tree really are on disk, so
 *    junctions, symlinks, "gitdir:" files, core.worktree and borrowed object stores are refused
 *  - git may not use local folders as remotes (it could otherwise clone, fetch from or push to
 *    any repository on the machine, including another user's)
 *  - git doesn't search above the user's folder for a repository
 */
final class UserWorkspace
{
    public const int NAME_MAX_LENGTH = 64;
    /** the protocols git may use for remotes; "file" (local folders) and "ext" are left out */
    private const string ALLOWED_PROTOCOLS = 'https:http:ssh:git';

    private readonly string $UserHash;
    private ?GitClient $Client = null;

    public function __construct(UserAccount $account)
    {
        $this->UserHash = self::HashFor($account->Email);
    }

    public static function HashFor(string $email): string
    {
        return hash('sha256', UserAccount::NormalizeEmail($email));
    }

    /** The user's folder, created the first time it's needed */
    public function Root(): string
    {
        $path = DataFolder::Folder($this->UserHash);
        $real = realpath($path);
        $data = realpath(DataFolder::Root());
        if ($real === false || $data === false || !self::SamePath($real, $data . DIRECTORY_SEPARATOR . $this->UserHash)) {
            throw new RuntimeException('The user folder is a link to somewhere else: ' . $path);
        }
        return self::Slashes($real);
    }

    /** @return string|null what's wrong with it, or null when it's fine */
    public static function NameProblem(string $name): ?string
    {
        if ($name === '') {
            return 'Enter a repository name.';
        }
        if (strlen($name) > self::NAME_MAX_LENGTH) {
            return 'The name can be at most ' . self::NAME_MAX_LENGTH . ' characters.';
        }
        // \z, not $: $ would allow a trailing newline
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*\z/', $name)) {
            return 'Use letters, numbers, dots, dashes and underscores, starting with a letter or number.';
        }
        if (str_contains($name, '..') || str_ends_with($name, '.')) {
            return 'The name can\'t end with a dot or have two dots in a row.';
        }
        if (str_ends_with(strtolower($name), '.git')) {
            return 'The name can\'t end with ".git".';
        }
        if (preg_match('/^(con|prn|aux|nul|com[0-9]|lpt[0-9])(\.|\z)/i', $name)) {
            return 'Windows reserves that name.';
        }
        return null;
    }

    /** @return string[] repository names, in natural order */
    public function Names(): array
    {
        $root = $this->Root();
        $names = [];
        foreach (scandir($root) ?: [] as $name) {
            if (self::NameProblem($name) === null && is_dir($root . '/' . $name . '/.git')) {
                $names[] = $name;
            }
        }
        natcasesort($names);
        return array_values($names);
    }

    /**
     * When each repository last changed: the time of its newest commit on any branch or tag.
     * A repository that is empty, or can't be read, has none.
     *
     * @param string[] $names repository names, from Names()
     * @return array<string,int|null> name => Unix time
     */
    public function LastModified(array $names): array
    {
        $times = [];
        foreach ($names as $name) {
            $times[$name] = null;
            try {
                $newest = trim($this->Open($name)->Run(
                    ['for-each-ref', '--sort=-committerdate', '--count=1', '--format=%(committerdate:unix)', 'refs/heads', 'refs/tags'],
                    check: false
                )->Text());
                $times[$name] = ctype_digit($newest) ? (int)$newest : null;
            } catch (InvalidArgumentException|RuntimeException $e) {
                error_log('Could not read when ' . $name . ' changed: ' . $e->getMessage());
            }
        }
        return $times;
    }

    /**
     * Names are unique ignoring case, as Windows folder names are.
     *
     * @throws InvalidArgumentException for a bad name
     * @throws RuntimeException when the name is taken or the folder can't be made
     */
    public function Create(string $name): GitRepository
    {
        if ($problem = self::NameProblem($name)) {
            throw new InvalidArgumentException($problem);
        }

        $path = $this->Root() . '/' . $name;
        // mkdir fails if anything is already there, so two requests can't both create it
        if (!@mkdir($path)) {
            throw new RuntimeException(file_exists($path)
                ? 'You already have a repository named "' . $name . '".'
                : 'Could not create the repository folder.');
        }

        try {
            $this->AcceptPushes($this->Git()->Init($path));
        } catch (GitException $e) {
            self::DeleteTree($path); // it was empty a moment ago, so only git's files are in it
            throw $e;
        }

        return $this->Open($name);
    }

    /**
     * @throws InvalidArgumentException for a bad name
     * @throws RuntimeException when there's no such repository, or it reaches outside its folder
     */
    public function Open(string $name): GitRepository
    {
        if ($problem = self::NameProblem($name)) {
            throw new InvalidArgumentException($problem);
        }

        $root = $this->Root();
        $path = $root . '/' . $name;
        if (!is_dir($path)) {
            throw new RuntimeException('Repository not found: ' . $name);
        }

        $gitDir = $path . '/.git';
        self::RequireRealFolder($path, $root . '/' . $name);
        self::RequireRealFolder($gitDir, $path . '/.git');
        // either file makes git read objects or refs from another folder
        foreach (['commondir', 'objects/info/alternates'] as $file) {
            if (file_exists($gitDir . '/' . $file)) {
                throw new RuntimeException('The repository borrows data from another folder (.git/' . $file . ')');
            }
        }

        // asks git itself, which also catches core.worktree pointing elsewhere
        $repo = $this->Git()->Open($path);
        $top = realpath($repo->Path);
        if ($repo->IsBare || $top === false || !self::SamePath($top, $path)) {
            throw new RuntimeException('The repository\'s working tree is not in its folder: ' . $name);
        }

        return $repo;
    }

    /**
     * Lets clones push to the checked-out branch, which git refuses by default. With
     * "updateInstead" the repository's files are updated to match, and the push is still
     * refused if they have uncommitted changes. A value that's already set is left alone.
     */
    public function AcceptPushes(GitRepository $repo): void
    {
        // one git call in the usual case, where both are already set; names are listed in lower case
        $local = $repo->Run(['config', '--local', '--name-only', '--list'])->Lines();
        if (!in_array('receive.denycurrentbranch', $local, true) && $repo->GetConfig('receive.denyCurrentBranch') === null) {
            $repo->SetConfig('receive.denyCurrentBranch', 'updateInstead');
        }
        if (!in_array('core.autocrlf', $local, true)) {
            self::PinLineEndings($repo);
        }
    }

    /**
     * The website and SSH run as different Windows accounts, which can have different
     * core.autocrlf settings. Files written under one would then look edited to the other,
     * and pushes would be refused. So each repository keeps its own value: none ("false")
     * while it has no files, otherwise whatever its files were checked out with here.
     */
    private static function PinLineEndings(GitRepository $repo): void
    {
        $repo->SetConfig('core.autocrlf', $repo->HasCommits() ? ($repo->GetConfig('core.autocrlf') ?? 'false') : 'false');
    }

    /**
     * A new repository expects its first branch to be "main", but the first push may bring
     * "master" or another name. The repository would then still look empty, so this switches
     * it to a branch that exists and checks out its files. Git refuses to overwrite files
     * that are already in the folder.
     *
     * @return bool whether it switched
     */
    public function AdoptBranch(GitRepository $repo): bool
    {
        if ($repo->HasCommits()) {
            return false;
        }
        $names = array_column($repo->Branches(), 'Name');
        if (!$names) {
            return false;
        }
        $preferred = array_values(array_intersect(['main', 'master'], $names));
        $repo->Checkout($preferred[0] ?? $names[0]);

        return true;
    }

    private function Git(): GitClient
    {
        return $this->Client ??= new GitClient(Environment: [
            'GIT_ALLOW_PROTOCOL' => self::ALLOWED_PROTOCOLS,
            'GIT_CEILING_DIRECTORIES' => $this->Root(),
        ]);
    }

    private static function RequireRealFolder(string $path, string $expected): void
    {
        $real = realpath($path);
        if ($real === false || !is_dir($real) || !self::SamePath($real, $expected)) {
            throw new RuntimeException('Not a folder inside your workspace: ' . basename($path));
        }
    }

    private static function Slashes(string $path): string
    {
        return rtrim(str_replace('\\', '/', $path), '/');
    }

    private static function SamePath(string $a, string $b): bool
    {
        $a = self::Slashes($a);
        $b = self::Slashes($b);
        return PHP_OS_FAMILY === 'Windows' ? strcasecmp($a, $b) === 0 : $a === $b;
    }

    private static function DeleteTree(string $path): void
    {
        foreach (scandir($path) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $child = $path . '/' . $item;
            if (is_dir($child) && !is_link($child)) {
                self::DeleteTree($child);
            } else {
                @chmod($child, 0666);
                @unlink($child);
            }
        }
        @rmdir($path);
    }
}
