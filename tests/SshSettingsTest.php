<?php
declare(strict_types=1);

namespace tests;

use common\ssh\SshSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class SshSettingsTest extends TestCase
{
    public static function hosts(): array
    {
        return [
            'website subdomain becomes ssh' => ['git.bkucenski.com', 'ssh.bkucenski.com'],
            'port is ignored' => ['git.bkucenski.com:8443', 'ssh.bkucenski.com'],
            'upper case' => ['GIT.Example.ORG', 'ssh.example.org'],
            'deeper name' => ['a.b.example.org', 'ssh.b.example.org'],
            'bare domain gets ssh in front' => ['bkucenski.com', 'ssh.bkucenski.com'],
            'localhost' => ['localhost', 'ssh.example.com'],
            'localhost with port' => ['localhost:8000', 'ssh.example.com'],
            'local test name' => ['git.localhost', 'ssh.example.com'],
            '.test name' => ['git.mysite.test', 'ssh.example.com'],
            'IPv4' => ['192.168.1.5', 'ssh.example.com'],
            'IPv4 with port' => ['127.0.0.1:8000', 'ssh.example.com'],
            'IPv6' => ['[::1]:8000', 'ssh.example.com'],
            'empty' => ['', 'ssh.example.com'],
            'not a domain' => ['git bkucenski com', 'ssh.example.com'],
            'markup' => ['"><script>.example.org', 'ssh.example.com'],
            'trailing dash label' => ['-bad-.example.org', 'ssh.example.com'],
        ];
    }

    #[DataProvider('hosts')]
    public function testSuggestedHost(string $httpHost, string $expected): void
    {
        self::assertSame($expected, SshSettings::SuggestedPublicHost($httpHost));
    }

    public function testClientConfig(): void
    {
        self::assertSame("Host ssh.example.org\n    ProxyCommand cloudflared access ssh --hostname %h\n", SshSettings::ClientConfig('ssh.example.org'));
    }

    public function testDefaults(): void
    {
        // env.local.php isn't loaded by the tests
        self::assertFalse(SshSettings::ViaCloudflare());
        self::assertFalse(SshSettings::Enabled());
        self::assertSame(22, SshSettings::ClientPort());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testThroughCloudflareThePortDoesNotMatter(): void
    {
        define('SSH_HOST', 'ssh.example.org');
        define('SSH_PORT', 2222);
        define('SSH_CLOUDFLARE', true);

        self::assertTrue(SshSettings::ViaCloudflare());
        self::assertSame(22, SshSettings::ClientPort());
        self::assertSame('git@ssh.example.org:Repo', SshSettings::CloneUrl('Repo'));
        self::assertSame('ssh -T git@ssh.example.org', SshSettings::TestCommand());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testWithoutCloudflareAnotherPortIsUsed(): void
    {
        define('SSH_HOST', 'ssh.example.org');
        define('SSH_PORT', 2222);

        self::assertSame(2222, SshSettings::ClientPort());
        self::assertSame('ssh://git@ssh.example.org:2222/Repo', SshSettings::CloneUrl('Repo'));
        self::assertSame('ssh -T -p 2222 git@ssh.example.org', SshSettings::TestCommand());
    }
}
