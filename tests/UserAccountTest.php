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

    public function testTheResetFlag(): void
    {
        $password = bin2hex(random_bytes(8));
        self::assertFalse(UserAccount::Create('plain@example.test', $password)->MustChangePassword);
        self::assertFalse(UserAccount::Find('plain@example.test')->MustChangePassword);
        self::assertFalse(json_decode(file_get_contents(UserAccount::FileFor('plain@example.test')), true)['reset_password']);

        self::assertTrue(UserAccount::Create('first@example.test', $password, mustChangePassword: true)->MustChangePassword);
        self::assertTrue(UserAccount::Find('first@example.test')->MustChangePassword);
        self::assertTrue(json_decode(file_get_contents(UserAccount::FileFor('first@example.test')), true)['reset_password']);
    }

    public function testAccountsFromBeforeTheFlagAreNotForcedToChange(): void
    {
        $file = UserAccount::FileFor('old@example.test');
        file_put_contents($file, json_encode(['email' => 'old@example.test', 'password_hash' => password_hash('whatever-1', PASSWORD_DEFAULT), 'created_at' => '2026-01-01T00:00:00+00:00']));
        self::assertFalse(UserAccount::Find('old@example.test')->MustChangePassword);

        // anything that isn't exactly true counts as not set
        foreach ([1, 'true', 'yes', null, []] as $value) {
            file_put_contents($file, json_encode(['email' => 'old@example.test', 'password_hash' => 'x', 'created_at' => 'y', 'reset_password' => $value]));
            self::assertFalse(UserAccount::Find('old@example.test')->MustChangePassword, json_encode($value));
        }
    }

    public function testChangingThePassword(): void
    {
        $old = bin2hex(random_bytes(8));
        $new = bin2hex(random_bytes(8));
        $created = UserAccount::Create('change@example.test', $old, mustChangePassword: true);
        $file = UserAccount::FileFor('change@example.test');
        // something else kept in the file must survive
        $data = json_decode(file_get_contents($file), true);
        $data['note'] = 'keep me';
        file_put_contents($file, json_encode($data));

        $changed = UserAccount::ChangePassword('CHANGE@example.test', $new);

        self::assertFalse($changed->MustChangePassword);
        self::assertTrue($changed->CheckPassword($new));
        self::assertFalse($changed->CheckPassword($old));
        self::assertNotSame($created->PasswordHash, $changed->PasswordHash);
        self::assertSame($created->CreatedAt, $changed->CreatedAt);
        self::assertNull(UserAccount::Authenticate('change@example.test', $old));
        self::assertSame('change@example.test', UserAccount::Authenticate('change@example.test', $new)?->Email);

        $saved = json_decode(file_get_contents($file), true);
        self::assertFalse($saved['reset_password']);
        self::assertSame('keep me', $saved['note']);
        self::assertArrayHasKey('password_changed_at', $saved);
        self::assertStringNotContainsString($new, file_get_contents($file));
        self::assertSame([], glob(DATA_FOLDER . '/users/*.tmp'), 'no temporary files are left behind');
    }

    public function testChangingAgainAndAgain(): void
    {
        UserAccount::Create('again@example.test', bin2hex(random_bytes(8)));
        for ($i = 0; $i < 5; $i++) {
            $password = bin2hex(random_bytes(8));
            UserAccount::ChangePassword('again@example.test', $password);
            self::assertTrue(UserAccount::Find('again@example.test')->CheckPassword($password));
        }
    }

    public function testBadNewPasswordsAndMissingAccountsChangeNothing(): void
    {
        $old = bin2hex(random_bytes(8));
        UserAccount::Create('safe@example.test', $old, mustChangePassword: true);
        $before = file_get_contents(UserAccount::FileFor('safe@example.test'));

        foreach (['short', str_repeat('a', UserAccount::PASSWORD_MAX_BYTES + 1), "nul\0byte-password"] as $bad) {
            try {
                UserAccount::ChangePassword('safe@example.test', $bad);
                self::fail('accepted a bad password');
            } catch (InvalidArgumentException) {
            }
        }
        self::assertSame($before, file_get_contents(UserAccount::FileFor('safe@example.test')));

        $this->expectException(RuntimeException::class);
        UserAccount::ChangePassword('nobody@example.test', bin2hex(random_bytes(8)));
    }

    public function testFileStaysInTheUsersFolder(): void
    {
        self::assertMatchesRegularExpression('#/users/[0-9a-f]{64}\.json$#', UserAccount::FileFor('../../evil'));
    }
}
