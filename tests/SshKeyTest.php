<?php
declare(strict_types=1);

namespace tests;

use common\git\GitClient;
use common\keys\SshKeyStore;
use common\keys\SshPublicKey;
use common\users\UserAccount;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Keys are generated fresh by the real ssh-keygen (from Git for Windows) and compared with
 * what it says about them. None are stored in the project.
 */
final class SshKeyTest extends TestCase
{
    private static string $folder;
    /** @var array<string,string> public key lines by name */
    private static array $generated = [];

    public static function setUpBeforeClass(): void
    {
        if (!defined('DATA_FOLDER')) {
            $folder = sys_get_temp_dir() . '/localgit-data-' . bin2hex(random_bytes(6));
            mkdir($folder);
            define('DATA_FOLDER', $folder);
        }
        self::$folder = sys_get_temp_dir() . '/localgit-keys-' . bin2hex(random_bytes(6));
        mkdir(self::$folder);
    }

    public static function tearDownAfterClass(): void
    {
        array_map('unlink', glob(self::$folder . '/*'));
        rmdir(self::$folder);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob(DATA_FOLDER . '/keys/*.json') ?: []);
    }

    private static function sshKeygen(array $args): string
    {
        $tool = dirname(GitClient::FindBinary(), 2) . '/usr/bin/ssh-keygen.exe';
        if (!is_file($tool)) {
            $tool = 'ssh-keygen';
        }
        $pipes = [];
        $process = proc_open(array_merge([$tool], $args), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        self::assertSame(0, proc_close($process), $error);
        return $output;
    }

    private static function key(string $name, array $type = ['-t', 'ed25519']): string
    {
        if (!isset(self::$generated[$name])) {
            $file = self::$folder . '/' . $name;
            self::sshKeygen(array_merge(['-q', '-N', '', '-C', $name . '@laptop', '-f', $file], $type));
            self::$generated[$name] = trim(file_get_contents($file . '.pub'));
        }
        return self::$generated[$name];
    }

    private static function store(): SshKeyStore
    {
        $id = bin2hex(random_bytes(6));
        return new SshKeyStore(UserAccount::Create("keys-$id@example.test", $id . $id));
    }

    private static function refused(callable $action, string $message): void
    {
        try {
            $action();
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString($message, $e->getMessage());
            return;
        }
        self::fail('expected: ' . $message);
    }

    public static function keyTypes(): array
    {
        return [
            'ed25519' => ['ed', ['-t', 'ed25519']],
            'rsa 2048' => ['rsa2048', ['-t', 'rsa', '-b', '2048']],
            'rsa 4096' => ['rsa4096', ['-t', 'rsa', '-b', '4096']],
            'ecdsa 256' => ['ec256', ['-t', 'ecdsa', '-b', '256']],
            'ecdsa 384' => ['ec384', ['-t', 'ecdsa', '-b', '384']],
            'ecdsa 521' => ['ec521', ['-t', 'ecdsa', '-b', '521']],
        ];
    }

    #[DataProvider('keyTypes')]
    public function testRealKeysParseWithTheSameFingerprintAsSshKeygen(string $name, array $type): void
    {
        $line = self::key($name, $type);
        $key = SshPublicKey::Parse("  $line\r\n");

        self::assertStringContainsString(' ' . $key->Fingerprint() . ' ', self::sshKeygen(['-lf', self::$folder . "/$name.pub"]));
        self::assertSame($name . '@laptop', $key->Comment);
        self::assertSame(implode(' ', array_slice(explode(' ', $line), 0, 2)), $key->Line());
    }

    public function testHardwareKeyFormats(): void
    {
        // built by hand: generating these needs a physical security key
        $blob = static fn(string ...$fields) => base64_encode(implode('', array_map(static fn($f) => pack('N', strlen($f)) . $f, $fields)));
        $ed = 'sk-ssh-ed25519@openssh.com';
        $ec = 'sk-ecdsa-sha2-nistp256@openssh.com';
        self::assertSame($ed, SshPublicKey::Parse("$ed " . $blob($ed, str_repeat('k', 32), 'ssh:'))->Type);
        self::assertSame($ec, SshPublicKey::Parse("$ec " . $blob($ec, 'nistp256', "\x04" . str_repeat('k', 64), 'ssh:'))->Type);
        self::refused(fn() => SshPublicKey::Parse("$ed " . $blob($ed, str_repeat('k', 32))), 'damaged');
    }

    public function testBadKeysAreRefused(): void
    {
        $line = self::key('ed');
        [$type, $data] = explode(' ', $line);
        $blob = base64_decode($data);
        $private = file_get_contents(self::$folder . '/ed');

        self::refused(fn() => SshPublicKey::Parse($private), 'PRIVATE key');
        self::refused(fn() => SshPublicKey::Parse(''), 'Paste your public key');
        self::refused(fn() => SshPublicKey::Parse($line . "\n" . self::key('second')), 'single line');
        self::refused(fn() => SshPublicKey::Parse('command="calc.exe" ' . $line), 'supported public key');
        self::refused(fn() => SshPublicKey::Parse('no-pty,' . $line), 'supported public key');
        self::refused(fn() => SshPublicKey::Parse('ssh-dss AAAAB3NzaC1kc3M='), 'DSA');
        self::refused(fn() => SshPublicKey::Parse($type), 'damaged');
        self::refused(fn() => SshPublicKey::Parse("$type not*base64"), 'damaged');
        self::refused(fn() => SshPublicKey::Parse("$type " . base64_encode(substr($blob, 0, -1))), 'damaged');
        self::refused(fn() => SshPublicKey::Parse("$type " . base64_encode($blob . 'x')), 'damaged');
        self::refused(fn() => SshPublicKey::Parse("$type " . base64_encode($blob . pack('N', 0))), 'damaged');
        self::refused(fn() => SshPublicKey::Parse("$type " . base64_encode(pack('N', 0xFFFFFFFF) . 'x')), 'damaged');
        // the label has to match what is inside
        self::refused(fn() => SshPublicKey::Parse("ssh-rsa $data"), 'damaged');
        self::refused(fn() => SshPublicKey::Parse(str_repeat('a', SshPublicKey::MAX_INPUT_BYTES + 1)), 'too long');
        self::refused(fn() => SshPublicKey::Parse(self::key('weak', ['-t', 'rsa', '-b', '1024'])), '1024 bits');
    }

    public function testPuttyFormats(): void
    {
        // made-up contents in the layout of PuTTY's files
        $ppk = "PuTTY-User-Key-File-3: ssh-ed25519\nEncryption: none\nComment: eddsa-key-1\nPublic-Lines: 2\nAAAA\nBBBB\nPrivate-Lines: 1\nCCCC\nPrivate-MAC: 0000";
        foreach ([$ppk, "Private-Lines: 1\nCCCC", 'Private-MAC: 0000'] as $text) {
            self::assertTrue(SshPublicKey::LooksPrivate($text));
            self::refused(fn() => SshPublicKey::Parse($text), 'PRIVATE key');
        }
        self::assertFalse(SshPublicKey::LooksPrivate(self::key('ed')));
        $saved = "---- BEGIN SSH2 PUBLIC KEY ----\nComment: \"eddsa-key-1\"\nAAAA\n---- END SSH2 PUBLIC KEY ----";
        self::refused(fn() => SshPublicKey::Parse($saved), 'PuTTYgen');

        // the one-line form PuTTYgen shows for pasting is an ordinary OpenSSH line
        [$type, $data] = explode(' ', self::key('ed'));
        self::assertSame('eddsa-key-20261201', SshPublicKey::Parse("$type $data eddsa-key-20261201")->Comment);
    }

    public function testAddListAndDelete(): void
    {
        $store = self::store();
        self::assertSame([], $store->All());

        $first = $store->Add('  Work laptop ünï  ', self::key('ed'));
        $second = $store->Add('', self::key('second'));
        self::assertSame(['Work laptop ünï', 'second@laptop'], array_column($store->All(), 'title'));
        self::assertStringNotContainsString('@laptop', $first['key']);

        self::assertFalse($store->Delete('nope'));
        self::assertTrue($store->Delete($first['id']));
        self::assertSame([$second['id']], array_column($store->All(), 'id'));
    }

    public function testAKeyCanOnlyBeAddedOnce(): void
    {
        $mine = self::store();
        $theirs = self::store();
        $added = $mine->Add('one', self::key('ed'));

        self::refused(fn() => $mine->Add('again', self::key('ed')), 'already been added');
        // a different comment doesn't make it a different key
        self::refused(fn() => $theirs->Add('copy', preg_replace('/\S+@laptop$/', 'other', self::key('ed'))), 'already been added');
        self::assertSame([], $theirs->All());

        // and one user can't delete another's key
        self::assertFalse($theirs->Delete($added['id']));
        self::assertCount(1, $mine->All());

        $mine->Delete($added['id']);
        self::assertSame('moved', $theirs->Add('moved', self::key('ed'))['title']);
    }

    public function testTitlesAreChecked(): void
    {
        $store = self::store();
        self::refused(fn() => $store->Add("two\nlines", self::key('ed')), 'aren\'t allowed');
        self::refused(fn() => $store->Add("bad \xFF byte", self::key('ed')), 'aren\'t allowed');
        self::refused(fn() => $store->Add(str_repeat('é', SshKeyStore::TITLE_MAX_LENGTH + 1), self::key('ed')), 'at most');
        $noComment = implode(' ', array_slice(explode(' ', self::key('ed')), 0, 2));
        self::refused(fn() => $store->Add('   ', $noComment), 'Enter a title');
        self::assertSame([], $store->All());
    }

    public function testDamagedFileIsNeverOverwritten(): void
    {
        $store = self::store();
        $store->Add('one', self::key('ed'));
        $file = glob(DATA_FOLDER . '/keys/*.json')[0];
        file_put_contents($file, '{broken');

        try {
            $store->Add('two', self::key('second'));
            self::fail('a damaged file was accepted');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('damaged', $e->getMessage());
        }
        self::assertSame('{broken', file_get_contents($file));
    }
}
