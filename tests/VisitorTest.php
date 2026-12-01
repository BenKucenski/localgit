<?php
declare(strict_types=1);

namespace tests;

use common\web\Visitor;
use PHPUnit\Framework\TestCase;

final class VisitorTest extends TestCase
{
    private array $server;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
    }

    public function testOnlyDirectRequestsFromThisComputerCount(): void
    {
        foreach (['127.0.0.1', '::1', '127.5.5.5', '::ffff:127.0.0.1'] as $address) {
            self::assertTrue(Visitor::IsDirectFromThisComputer(['REMOTE_ADDR' => $address]), $address);
        }
        foreach (['192.168.1.5', '203.0.113.9', '', 'nonsense'] as $address) {
            self::assertFalse(Visitor::IsDirectFromThisComputer(['REMOTE_ADDR' => $address]), $address);
        }
        self::assertFalse(Visitor::IsDirectFromThisComputer([]));
    }

    public function testAnythingForwardedIsNotLocalEvenIfItClaimsToBe(): void
    {
        $headers = ['HTTP_FORWARDED', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED_HOST', 'HTTP_X_FORWARDED_PROTO',
            'HTTP_X_REAL_IP', 'HTTP_VIA', 'HTTP_CF_CONNECTING_IP', 'HTTP_CF_RAY', 'HTTP_TRUE_CLIENT_IP'];
        foreach ($headers as $header) {
            foreach (['127.0.0.1', '::1', ''] as $claimed) {
                self::assertFalse(Visitor::IsDirectFromThisComputer(['REMOTE_ADDR' => '127.0.0.1', $header => $claimed]), "$header=$claimed");
            }
        }
    }

    public function testTheSettingIsRequiredAndOffByDefault(): void
    {
        $_SERVER = ['REMOTE_ADDR' => '127.0.0.1'];
        // env.php isn't loaded by the tests, so this is the default
        self::assertFalse(Visitor::MaySeeLocalDetails());
        self::assertFalse(Visitor::MaySeeLocalDetails(false));
        self::assertTrue(Visitor::MaySeeLocalDetails(true));
        $_SERVER['HTTP_CF_CONNECTING_IP'] = '127.0.0.1';
        self::assertFalse(Visitor::MaySeeLocalDetails(true));
    }
}
