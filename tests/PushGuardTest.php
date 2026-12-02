<?php
declare(strict_types=1);

namespace tests;

use common\ssh\PushGuard;
use PHPUnit\Framework\TestCase;

final class PushGuardTest extends TestCase
{
    private const ZERO = '0000000000000000000000000000000000000000';
    private const SHA_A = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const SHA_B = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    private static function packet(string $body): string
    {
        return sprintf('%04x', strlen($body) + 4) . $body;
    }

    /** the start of a push: commands as [old, new, ref], the capabilities after the first, then the flush */
    private static function push(array $updates): string
    {
        $bytes = '';
        foreach ($updates as $i => [$old, $new, $ref]) {
            $bytes .= self::packet("$old $new $ref" . ($i === 0 ? "\0report-status side-band-64k agent=git/2.45" : '') . "\n");
        }
        return $bytes . '0000';
    }

    public function testReadCommandsStopsAtTheFlushAndKeepsEveryByte(): void
    {
        $head = self::push([[self::ZERO, self::SHA_A, 'refs/heads/feature']]);
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $head . 'PACK-DATA');
        rewind($stream);

        self::assertSame($head, PushGuard::ReadCommands($stream));
        self::assertSame('PACK-DATA', stream_get_contents($stream));
    }

    public function testReadCommandsOnAnEmptyOrBrokenStreamReturnsWhatItGot(): void
    {
        $stream = fopen('php://memory', 'r+');
        self::assertSame('', PushGuard::ReadCommands($stream));

        $stream = fopen('php://memory', 'r+');
        fwrite($stream, 'zzzzhello');
        rewind($stream);
        self::assertSame('zzzz', PushGuard::ReadCommands($stream));
    }

    public function testParseAndNewBranches(): void
    {
        $head = self::push([
            [self::ZERO, self::SHA_A, 'refs/heads/Feature'],
            [self::SHA_A, self::SHA_B, 'refs/heads/main'],
            [self::SHA_B, self::ZERO, 'refs/heads/old'],
            [self::ZERO, self::SHA_A, 'refs/tags/v1'],
        ]);
        $commands = PushGuard::ParseCommands($head);

        self::assertCount(4, $commands);
        self::assertSame('refs/heads/Feature', $commands[0]['ref']);
        self::assertSame(['Feature'], PushGuard::NewBranches($commands));
    }

    public function testCaseConflicts(): void
    {
        $message = PushGuard::CaseConflict(['Feature'], ['main', 'feature']);
        self::assertNotNull($message);
        self::assertStringContainsString("'Feature'", $message);
        self::assertStringContainsString("'feature'", $message);

        self::assertNotNull(PushGuard::CaseConflict(['Dev/Fix'], ['dev/fix']));
        self::assertNotNull(PushGuard::CaseConflict(['Topic', 'topic'], []), 'two new branches in one push');
        self::assertNull(PushGuard::CaseConflict(['feature'], ['main', 'feature']), 'same name is not new');
        self::assertNull(PushGuard::CaseConflict(['other'], ['main', 'feature']));
        self::assertNull(PushGuard::CaseConflict([], ['main']));
    }
}
