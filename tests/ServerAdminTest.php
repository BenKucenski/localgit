<?php
declare(strict_types=1);

namespace tests;

use common\web\ServerAdmin;
use PHPUnit\Framework\TestCase;

final class ServerAdminTest extends TestCase
{
    public function testOnlyTheConfiguredAccountMatches(): void
    {
        self::assertTrue(ServerAdmin::Is('admin@example.test', 'admin@example.test'));
        self::assertTrue(ServerAdmin::Is('Admin@Example.TEST', '  admin@example.test '), 'case and spaces are ignored, as for sign-in');
        self::assertFalse(ServerAdmin::Is('other@example.test', 'admin@example.test'));
        self::assertFalse(ServerAdmin::Is('admin@example.test.evil.test', 'admin@example.test'));
        self::assertFalse(ServerAdmin::Is('xadmin@example.test', 'admin@example.test'));
        self::assertFalse(ServerAdmin::Is('admin@example.test ', 'admin@example.testx'));
    }

    public function testNothingMatchesWithoutASetting(): void
    {
        // an empty or missing setting must never match an empty or missing email
        foreach ([[null, ''], ['', ''], ['a@example.test', ''], [null, 'admin@example.test'], ['', 'admin@example.test'], ['a@example.test', '   ']] as [$email, $configured]) {
            self::assertFalse(ServerAdmin::Is($email, $configured), json_encode([$email, $configured]));
        }
        // env.local.php isn't loaded by the tests, so the constant is undefined here
        self::assertFalse(defined('SERVER_ADMIN_EMAIL'));
        self::assertFalse(ServerAdmin::Is('admin@example.test'));
    }
}
