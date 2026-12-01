<?php
declare(strict_types=1);

namespace tests;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../pages/help/help.php';

use pages\help\help;

final class HelpValuesTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!defined('DATA_FOLDER')) {
            $folder = sys_get_temp_dir() . '/localgit-data-' . bin2hex(random_bytes(6));
            mkdir($folder);
            define('DATA_FOLDER', $folder);
        }
    }

    public function testPlaceholdersRevealNothingAboutThisServer(): void
    {
        $values = help::PlaceholderValues(['SERVER_SOFTWARE' => 'Microsoft-IIS/10.0', 'APP_POOL_ID' => 'secret-site-name']);

        $everything = json_encode($values);
        foreach ([DATA_FOLDER, str_replace('\\', '/', DATA_FOLDER), (string)realpath(__DIR__ . '/..'), PHP_BINARY, (string)getenv('USERNAME'), 'secret-site-name'] as $real) {
            if ($real !== '') {
                self::assertStringNotContainsStringIgnoringCase(str_replace('\\', '\\\\', $real), $everything, $real);
                self::assertStringNotContainsStringIgnoringCase($real, $everything, $real);
            }
        }
        self::assertSame('IIS APPPOOL\\your-application-pool-name', $values['appPool']);
        self::assertSame('C:\\ProgramData\\localgit-ssh', $values['ssh']);
    }

    public function testApplicationPoolOnlyUnderIis(): void
    {
        self::assertNull(help::PlaceholderValues(['SERVER_SOFTWARE' => 'PHP 8.5 Development Server'])['appPool']);
        self::assertNull(help::PlaceholderValues([])['appPool']);
        self::assertSame('IIS APPPOOL\\site', help::AppPoolAccount(['SERVER_SOFTWARE' => 'Microsoft-IIS/10.0', 'APP_POOL_ID' => 'site']));
        self::assertNull(help::AppPoolAccount(['SERVER_SOFTWARE' => 'Apache', 'APP_POOL_ID' => 'site']));
    }

    public function testRealValuesAreThisServers(): void
    {
        $values = help::RealValues(['SERVER_SOFTWARE' => 'Microsoft-IIS/10.0', 'APP_POOL_ID' => 'site']);
        self::assertSame(str_replace('/', '\\', (string)realpath(DATA_FOLDER)), $values['data']);
        self::assertSame(str_replace('/', '\\', (string)realpath(__DIR__ . '/..')), $values['app']);
        self::assertSame('IIS APPPOOL\\site', $values['appPool']);
    }
}
