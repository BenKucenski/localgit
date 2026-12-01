<?php
declare(strict_types=1);

namespace tests;

use common\keys\SshKeyStore;
use common\ssh\AuthorizedKeys;
use common\ssh\GitShell;
use common\users\UserAccount;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SshShellTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!defined('DATA_FOLDER')) {
            $folder = sys_get_temp_dir() . '/localgit-data-' . bin2hex(random_bytes(6));
            mkdir($folder);
            define('DATA_FOLDER', $folder);
        }
    }

    protected function setUp(): void
    {
        array_map('unlink', glob(DATA_FOLDER . '/keys/*.json') ?: []);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob(DATA_FOLDER . '/keys/*.json') ?: []);
    }

    private static function account(): UserAccount
    {
        $id = bin2hex(random_bytes(6));
        return UserAccount::Create("ssh-$id@example.test", $id . $id);
    }

    /** a well-formed public key that has no private half */
    private static function publicKey(): string
    {
        return 'ssh-ed25519 ' . base64_encode(pack('N', 11) . 'ssh-ed25519' . pack('N', 32) . random_bytes(32));
    }

    public function testOnlyFetchAndPushAreUnderstood(): void
    {
        foreach (["git-upload-pack 'repo'", "git-upload-pack '/repo'", "git-upload-pack 'repo.git'", "git-upload-pack '/repo.GIT'"] as $command) {
            self::assertSame(['service' => 'upload-pack', 'name' => 'repo'], GitShell::ParseCommand($command), $command);
        }
        self::assertSame(['service' => 'receive-pack', 'name' => 'My-Repo.v2'], GitShell::ParseCommand("git-receive-pack 'My-Repo.v2'"));

        $bad = ['', 'whoami', "git-upload-archive 'repo'", "git upload-pack 'repo'", 'git-upload-pack repo', 'git-upload-pack "repo"',
            "git-upload-pack 'repo' x", "git-upload-pack 'repo'; whoami", "git-upload-pack 'repo'\n", " git-upload-pack 'repo'",
            "git-upload-pack --strict 'repo'", "git-upload-pack '--help'", "git-upload-pack 'a/b'", "git-upload-pack '../repo'",
            "git-upload-pack '//repo'", "git-upload-pack '~repo'", "git-upload-pack 'C:\\repo'", "git-upload-pack ''", "git-upload-pack '.git'",
            "git-upload-pack 'repo.git.git'", "git-upload-pack '..'", "git-upload-pack 'repo'\0"];
        foreach ($bad as $command) {
            self::assertNull(GitShell::ParseCommand($command), (string)json_encode($command));
        }
    }

    public function testKeyMustStillBelongToTheAccount(): void
    {
        $account = self::account();
        $other = self::account();
        $key = (new SshKeyStore($account))->Add('k', self::publicKey());
        $hash = hash('sha256', $account->Email);

        self::assertSame($account->Email, GitShell::Account($hash, $key['id'])?->Email);
        self::assertNull(GitShell::Account(hash('sha256', $other->Email), $key['id']));
        self::assertNull(GitShell::Account($hash, '0000000000000000'));
        self::assertNull(GitShell::Account('../' . $hash, $key['id']));

        unlink(UserAccount::FileFor($account->Email));
        self::assertNull(GitShell::Account($hash, $key['id']));
    }

    public function testAuthorizedKeys(): void
    {
        $account = self::account();
        $gone = self::account();
        $public = self::publicKey();
        $key = (new SshKeyStore($account))->Add('title" command="evil', $public . ' comment');
        (new SshKeyStore($gone))->Add('k', self::publicKey());
        unlink(UserAccount::FileFor($gone->Email));

        $built = AuthorizedKeys::Build('C:\\ssh\\git-shell.cmd');
        self::assertSame(1, $built['count']);
        self::assertSame([], $built['problems']);
        self::assertSame(
            'restrict,command="C:\\ssh\\git-shell.cmd ' . hash('sha256', $account->Email) . ' ' . $key['id'] . '" ' . $public,
            explode("\n", $built['content'])[1]
        );
    }

    public function testEditedKeyFileCannotAddOptionsOrLines(): void
    {
        $bad = self::account();
        $good = self::account();
        (new SshKeyStore($bad))->Add('k', self::publicKey());
        (new SshKeyStore($good))->Add('k', self::publicKey());
        $file = DATA_FOLDER . '/keys/' . hash('sha256', $bad->Email) . '.json';
        $data = json_decode(file_get_contents($file), true);
        $data['keys'][0]['key'] .= "\n" . self::publicKey();
        file_put_contents($file, json_encode($data));

        $built = AuthorizedKeys::Build('/launcher');
        self::assertSame(1, $built['count']);
        self::assertCount(1, $built['problems']);
        self::assertStringNotContainsString(hash('sha256', $bad->Email), $built['content']);
    }

    public function testUnsafeLauncherPathsAreRefused(): void
    {
        foreach (['C:\\Program Files\\x.cmd', 'x"y', "x\ny", 'x;y', 'x&y'] as $launcher) {
            try {
                AuthorizedKeys::Build($launcher);
                self::fail('accepted ' . $launcher);
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        self::assertSame(
            "@echo off\r\n\"C:\\Program Files\\PHP\\php.exe\" \"C:\\app\\tasks\\git_shell.php\" %1 %2\r\n",
            AuthorizedKeys::Launcher('C:/Program Files/PHP/php.exe', 'C:/app/tasks/git_shell.php')
        );
    }
}
