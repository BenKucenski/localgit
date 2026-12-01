<?php
declare(strict_types=1);

namespace pages\help;

use common\ssh\SshSettings;
use common\web\Visitor;
use QuickDRY\Utilities\DataFolder;
use QuickDRY\Web\BasePage;

/**
 * How to connect over SSH, and (on the computer running localgit) how to set up the SSH
 * server. Signed-in users only. The page changes nothing.
 */
class help extends BasePage
{
    /**
     * Values for the setup commands. Null unless local details may be shown: the steps are
     * for whoever runs the server, and show its folders and account name.
     *
     * @var array{data:string,app:string,php:string,ssh:string,appPool:?string}|null
     */
    public static ?array $Setup = null;

    public static function Init(): void
    {
        parent::Init();
        self::setMasterPage(MASTERPAGE_USER);
        self::setMetaTitle('Help');
    }

    public static function Get(): void
    {
        if (!Visitor::MaySeeLocalDetails()) {
            return;
        }

        $windows = static fn(string $path) => str_replace('/', '\\', $path);
        // the web server may run php-cgi.exe, but the tasks need the command line program next to it
        $php = dirname(PHP_BINARY) . '/php.exe';

        self::$Setup = [
            'data' => $windows((string)realpath(DataFolder::Root())),
            'app' => $windows((string)realpath(__DIR__ . '/../..')),
            'php' => $windows(is_file($php) ? $php : PHP_BINARY),
            'ssh' => SshSettings::Folder(),
            'appPool' => self::AppPoolAccount($_SERVER),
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
