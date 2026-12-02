<?php
declare(strict_types=1);

namespace common\web;

use common\git\GitException;
use common\repos\JsonCache;
use common\repos\LastModified;
use common\repos\RepoBrowser;
use common\repos\UserWorkspace;
use InvalidArgumentException;
use models\CurrentUser;
use QuickDRY\Web\BasePage;
use RuntimeException;

/**
 * Base for the pages under /repo. All are signed-in only and read-only. The query string
 * supplies ?name= (the repository) and usually ?ref= (a branch, tag or commit).
 *
 * Get() calls Load() with a function that fills in the page. Anything that goes wrong sets
 * $Problem, which the view shows instead of the page.
 */
abstract class RepoPage extends BasePage
{
    public static string $Name = '';
    /** what the visitor chose: a branch, tag or hash */
    public static string $Ref = '';
    /** the commit $Ref points to; null in a repository with no commits */
    public static ?string $Commit = null;
    public static ?string $Problem = null;
    public static ?RepoBrowser $Browser = null;
    /** @var string[] for the ref picker */
    public static array $BranchNames = [];
    /** @var string[] */
    public static array $TagNames = [];

    public static function Init(): void
    {
        parent::Init();
        self::setMasterPage(MASTERPAGE_USER);
    }

    /** A query string value; anything that isn't a plain string counts as missing */
    protected static function Query(string $key): string
    {
        $value = $_GET[$key] ?? '';
        return is_string($value) ? $value : '';
    }

    protected static function Load(callable $page): void
    {
        self::$Name = self::Query('name');
        self::setMetaTitle(self::$Name !== '' ? self::$Name : 'Repository');

        try {
            $workspace = new UserWorkspace(CurrentUser::Account());
            // Open() checks the name and that the repository really is inside the user's folder
            $repo = $workspace->Open(self::$Name);
        } catch (InvalidArgumentException|RuntimeException $e) {
            error_log('Opening a repository failed: ' . $e->getMessage());
            self::NotFound('Repository not found.');
            return;
        }

        try {
            $scope = UserWorkspace::HashFor(CurrentUser::ID()) . '/' . strtolower(self::$Name);
            $modified = new LastModified($scope);
            self::$Browser = new RepoBrowser($repo, new JsonCache($scope), $modified);

            $branches = $repo->Branches();
            // branches exist but none is checked out: a push straight into the folder used another name
            if ($branches && !array_filter($branches, static fn($b) => $b->IsCurrent) && $workspace->AdoptBranch($repo)) {
                $branches = $repo->Branches();
            }
            // records what the dashboard shows, for repositories changed some other way than a push
            try {
                $modified->Update($repo);
            } catch (RuntimeException $e) {
                error_log('Recording last-changed times failed: ' . $e->getMessage());
            }
            self::$BranchNames = array_column($branches, 'Name');
            self::$TagNames = array_column($repo->Tags(), 'Name');

            $tips = array_column($branches, 'Hash', 'Name');
            $current = array_column(array_filter($branches, static fn($b) => $b->IsCurrent), 'Name')[0] ?? null;
            self::$Ref = self::Query('ref') ?: ($current ?? 'HEAD');

            if (isset($tips[self::$Ref])) {
                // the branch list already has the commit; a branch wins over a tag of the same name
                self::$Commit = $tips[self::$Ref];
            } elseif ($repo->HasCommits()) {
                try {
                    self::$Commit = $repo->Resolve(self::$Ref);
                } catch (GitException) {
                    self::NotFound('There is no branch, tag or commit called "' . self::$Ref . '".');
                    return;
                }
            }

            $page();
        } catch (GitException $e) {
            // git's message has server paths in it, so it goes to the log, not the page
            error_log('Reading a repository failed: ' . $e->getMessage());
            self::$Problem = 'Git could not read this repository.';
            http_response_code(500);
        }
    }

    protected static function NotFound(string $message): void
    {
        self::$Problem = $message;
        http_response_code(404);
    }

    /**
     * A link within this repository. Empty values are left out. Escape it before printing.
     *
     * @param string $page "", "history", "commit" or "refs"
     * @param array<string,string|int|null> $query
     */
    public static function Url(string $page = '', array $query = []): string
    {
        $query = ['name' => self::$Name] + $query;
        return '/repo' . ($page === '' ? '' : '/' . $page) . '?'
            . http_build_query(array_filter($query, static fn($v) => $v !== null && $v !== ''), '', '&', PHP_QUERY_RFC3986);
    }
}
