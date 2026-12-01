<?php
declare(strict_types=1);

namespace pages\dashboard;

use common\git\GitException;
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

    public static function Get(): void
    {
        self::$Repositories = self::Workspace()->Names();
        self::$Name = (string)Session::Get('new_repository_name');
        Session::Set('new_repository_name', null);
    }

    /** Create a repository */
    public static function Post(): void
    {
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
