<?php
declare(strict_types=1);

namespace tests;

use common\users\UserAccount;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class UserAccountTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        // env.php isn't loaded by the tests, so they never touch the real data folder
        if (!defined('DATA_FOLDER')) {
            $folder = sys_get_temp_dir() . '/localgit-data-' . bin2hex(random_bytes(6));
            mkdir($folder);
            define('DATA_FOLDER', $folder);
        }
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob(DATA_FOLDER . '/users/*.json'));
    }

    public function testCreateAndFind(): void
    {
        $password = bin2hex(random_bytes(8));
        UserAccount::Create('  Someone@Example.test ', $password);

        $account = UserAccount::Find('SOMEONE@example.test');
        self::assertSame('someone@example.test', $account->Email);
        self::assertTrue($account->CheckPassword($password));
        self::assertFalse($account->CheckPassword($password . 'x'));
        self::assertStringNotContainsString($password, file_get_contents(UserAccount::FileFor($account->Email)));
        self::assertNull(UserAccount::Find('nobody@example.test'));
    }

    public function testAuthenticate(): void
    {
        $password = bin2hex(random_bytes(8));
        UserAccount::Create('auth@example.test', $password);

        self::assertSame('auth@example.test', UserAccount::Authenticate('AUTH@example.test', $password)?->Email);
        self::assertNull(UserAccount::Authenticate('auth@example.test', $password . 'x'));
        self::assertNull(UserAccount::Authenticate('nobody@example.test', $password));
        self::assertNull(UserAccount::Authenticate('auth@example.test', "a\0b"));
        self::assertNull(UserAccount::Authenticate('auth@example.test', str_repeat('a', 100)));
    }

    public function testDuplicateDoesNotOverwrite(): void
    {
        $first = bin2hex(random_bytes(8));
        UserAccount::Create('a@example.test', $first);
        try {
            UserAccount::Create('A@example.test', bin2hex(random_bytes(8)));
            self::fail('a duplicate was created');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('already exists', $e->getMessage());
        }
        self::assertTrue(UserAccount::Find('a@example.test')->CheckPassword($first));
    }

    public function testBadInputIsRefused(): void
    {
        $long = str_repeat('a', UserAccount::PASSWORD_MAX_BYTES + 1);
        foreach ([['not-an-email', 'long enough'], ['../../x@y', 'long enough'], ['b@example.test', 'short'], ['b@example.test', $long]] as [$email, $password]) {
            try {
                UserAccount::Create($email, $password);
                self::fail('accepted ' . $email);
            } catch (InvalidArgumentException) {
            }
        }
        self::assertSame([], glob(DATA_FOLDER . '/users/*.json'));
    }

    public function testFileStaysInTheUsersFolder(): void
    {
        self::assertMatchesRegularExpression('#/users/[0-9a-f]{64}\.json$#', UserAccount::FileFor('../../evil'));
    }
}
