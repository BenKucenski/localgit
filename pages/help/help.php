<?php
declare(strict_types=1);

namespace pages\help;

use common\ssh\SshSettings;
use common\web\ServerAdmin;
use common\web\Visitor;
use models\CurrentUser;
use QuickDRY\Utilities\DataFolder;
use QuickDRY\Web\BasePage;

/**
 * How to connect over SSH, and how to set up the SSH server. Signed-in users only. The page
 * changes nothing.
 */
class help extends BasePage
{
    /**
     * Values for the setup commands. Real folders and account names only for the server
     * administrator (SERVER_ADMIN_EMAIL) or when local details may be shown (see Visitor);
     * everyone else gets placeholders to replace, so the directions are available without
     * telling visitors where things are.
     *
     * @var array{data:string,app:string,php:string,ssh:string,appPool:?string}
     */
    public static array $Setup = [];
    /** whether $Setup holds this server's real values */
    public static bool $RealValues = false;
    /** whether the signed-in account is the one named by SERVER_ADMIN_EMAIL */
    public static bool $IsServerAdmin = false;

    public static function Init(): void
    {
        parent::Init();
        self::setMasterPage(MASTERPAGE_USER);
        self::setMetaTitle('Help');
    }

    public static function Get(): void
    {
        self::$IsServerAdmin = ServerAdmin::Is(CurrentUser::ID());
        self::$RealValues = self::$IsServerAdmin || Visitor::MaySeeLocalDetails();
        self::$Setup = self::$RealValues ? self::RealValues($_SERVER) : self::PlaceholderValues($_SERVER);
    }

    /** @return array{data:string,app:string,php:string,ssh:string,appPool:?string} */
    public static function RealValues(array $server): array
    {
        $windows = static fn(string $path) => str_replace('/', '\\', $path);
        // the web server may run php-cgi.exe, but the tasks need the command line program next to it
        $php = dirname(PHP_BINARY) . '/php.exe';

        return [
            'data' => $windows((string)realpath(DataFolder::Root())),
            'app' => $windows((string)realpath(__DIR__ . '/../..')),
            'php' => $windows(is_file($php) ? $php : PHP_BINARY),
            'ssh' => SshSettings::Folder(),
            'appPool' => self::AppPoolAccount($server),
        ];
    }

    /**
     * Nothing from this server: not its folders, its configured SSH folder, nor the name of
     * its application pool. The SSH folder is the documented default.
     *
     * @return array{data:string,app:string,php:string,ssh:string,appPool:?string}
     */
    public static function PlaceholderValues(array $server): array
    {
        return [
            'data' => 'C:\\path\\to\\data_folder',
            'app' => 'C:\\path\\to\\localgit',
            'php' => 'C:\\path\\to\\php.exe',
            'ssh' => 'C:\\ProgramData\\localgit-ssh',
            'appPool' => str_contains((string)($server['SERVER_SOFTWARE'] ?? ''), 'Microsoft-IIS')
                ? 'IIS APPPOOL\\your-application-pool-name'
                : null,
        ];
    }

    /**
     * The Windows account of the IIS application pool, or null when the website isn't running
     * under IIS. Permissions have to name it.
     */
    public static function AppPoolAccount(array $server): ?string
    {
        $pool = (string)($server['APP_POOL_ID'] ?? getenv('APP_POOL_ID'));
        $iis = str_contains((string)($server['SERVER_SOFTWARE'] ?? ''), 'Microsoft-IIS');

        return $iis && $pool !== '' ? 'IIS APPPOOL\\' . $pool : null;
    }

    /** a PowerShell single-quoted string, where nothing is expanded */
    public static function Quote(string $value): string
    {
        return "'" . str_replace("'", "''", $value) . "'";
    }
}
