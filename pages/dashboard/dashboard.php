<?php
declare(strict_types=1);

namespace pages\dashboard;

use common\git\GitException;
use common\repos\RepoFolders;
use common\repos\UserWorkspace;
use InvalidArgumentException;
use models\CurrentUser;
use QuickDRY\Utilities\HTTP;
use QuickDRY\Web\BasePage;
use QuickDRY\Web\Session;
use RuntimeException;

/**
 * Signed-in users only: MASTERPAGE_USER is listed as a secure master page in index.php.
 * That check runs after Init(), so Init() must not touch the user's repositories.
 */
class dashboard extends BasePage
{
    /** @var string[] */
    public static array $Repositories = [];
    /** what was typed, to refill the form after a failed attempt */
    public static string $Name = '';

    public static function Init(): void
    {
        parent::Init();
        self::setMasterPage(MASTERPAGE_USER);
        self::setMetaTitle('Dashboard');
    }

    /** @var array<string,string[]> folder name => its repositories */
    public static array $Folders = [];
    /** repositories that are in no folder */
    public static array $Loose = [];
    /** @var array<string,array{recorded:bool,time:?int}> by repository name, from modified.json */
    public static array $Modified = [];

    public static function Get(): void
    {
        self::$Repositories = self::Workspace()->Names();
        self::$Modified = self::Workspace()->LastModified(self::$Repositories);
        try {
            $group = (new RepoFolders(CurrentUser::Account()))->Group(self::$Repositories);
            self::$Folders = $group['folders'];
            self::$Loose = $group['loose'];
        } catch (RuntimeException $e) {
            error_log($e->getMessage());
            self::$Loose = self::$Repositories; // no folders, but the repositories are still there
        }
        self::$Name = (string)Session::Get('new_repository_name');
        Session::Set('new_repository_name', null);
    }

    /**
     * Create a repository, or (action=create_folder, rename_folder, delete_folder, move) sort them
     * into folders. Folder changes made by the page's script answer with JSON; plain form posts
     * redirect back.
     */
    public static function Post(): void
    {
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
        if ($action !== '') {
            self::SortIntoFolders($action);
            return;
        }

        $name = is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '';

        try {
            self::Workspace()->Create($name);
        } catch (GitException $e) {
            // git's message has server paths in it, so it goes to the log, not the page
            error_log('Creating a repository failed: ' . $e->getMessage());
            self::Fail($name, 'Git could not create the repository.');
        } catch (InvalidArgumentException|RuntimeException $e) {
            self::Fail($name, $e->getMessage());
        }

        HTTP::RedirectNotice('Created the repository "' . $name . '".', '/dashboard');
    }

    private static function SortIntoFolders(string $action): void
    {
        $field = static fn(string $name): string => is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
        $wantsJson = ($_POST['json'] ?? '') === '1';
        $store = new RepoFolders(CurrentUser::Account());

        try {
            switch ($action) {
                case 'create_folder':
                    $store->Create($field('folder'));
                    $notice = 'Created the folder "' . trim($field('folder')) . '".';
                    break;
                case 'rename_folder':
                    $store->Rename($field('folder'), $field('new_name'));
                    $notice = 'Renamed the folder to "' . trim($field('new_name')) . '".';
                    break;
                case 'delete_folder':
                    $store->Delete($field('folder'));
                    $notice = 'Deleted the folder. Its repositories are back at the top level.';
                    break;
                case 'move':
                    // the repository has to exist, so a typo can't leave a stray entry behind
                    if (!in_array($field('repository'), self::Workspace()->Names(), true)) {
                        throw new InvalidArgumentException('That repository no longer exists.');
                    }
                    $store->Assign($field('repository'), $field('folder') === '' ? null : $field('folder'));
                    $notice = 'Moved "' . $field('repository') . '".';
                    break;
                default:
                    throw new InvalidArgumentException('Unknown request.');
            }
        } catch (InvalidArgumentException $e) {
            self::FolderFailed($wantsJson, $e->getMessage(), 422);
        } catch (RuntimeException $e) {
            error_log($e->getMessage());
            self::FolderFailed($wantsJson, 'Your folders couldn\'t be read or saved.', 500);
        }

        if ($wantsJson) {
            HTTP::ExitJSON(['ok' => true]);
        }
        HTTP::RedirectNotice($notice, '/dashboard');
    }

    private static function FolderFailed(bool $wantsJson, string $message, int $status): never
    {
        if ($wantsJson) {
            HTTP::ExitJSON(['ok' => false, 'error' => $message], $status);
        }
        HTTP::RedirectError($message, '/dashboard');
        exit; // RedirectError only returns on the command line
    }

    private static function Workspace(): UserWorkspace
    {
        return new UserWorkspace(CurrentUser::Account());
    }

    private static function Fail(string $name, string $message): never
    {
        Session::Set('new_repository_name', mb_substr($name, 0, UserWorkspace::NAME_MAX_LENGTH));
        HTTP::RedirectError($message, '/dashboard');
        exit; // RedirectError only returns on the command line
    }
}
