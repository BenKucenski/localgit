<?php
declare(strict_types=1);

namespace tests;

use common\git\GitException;
use common\git\GitRepository;
use common\repos\JsonCache;
use common\repos\RepoBrowser;
use common\repos\UserWorkspace;
use common\users\UserAccount;
use PHPUnit\Framework\TestCase;

final class RepoBrowserTest extends TestCase
{
    private GitRepository $repo;
    private RepoBrowser $browser;
    private string $scope;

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
        $id = bin2hex(random_bytes(6));
        $this->repo = (new UserWorkspace(UserAccount::Create("browse-$id@example.test", $id . $id)))->Create('browse');
        $this->repo->SetConfig('user.name', 'Test');
        $this->repo->SetConfig('user.email', 'test@example.test');
        $this->repo->SetConfig('core.autocrlf', 'false');
        $this->scope = 'test/' . $id;
        $this->browser = new RepoBrowser($this->repo, new JsonCache($this->scope));
    }

    private function commit(array $files, string $message): string
    {
        foreach ($files as $path => $contents) {
            $full = $this->repo->Path . '/' . $path;
            if (!is_dir(dirname($full))) {
                mkdir(dirname($full), 0777, true);
            }
            file_put_contents($full, $contents);
        }
        $this->repo->AddAll();
        return $this->repo->Commit($message)->Hash;
    }

    public function testFolderListingWithLastCommits(): void
    {
        $first = $this->commit(['b.txt' => "b\n", 'src/[x] file.php' => "1\n", 'src/deep/z.txt' => "z\n", 'é.txt' => "e\n"], 'first');
        $second = $this->commit(['src/deep/z.txt' => "z2\n"], "second \"quoted\" ünï");

        $top = $this->browser->Folder($second, '');
        self::assertSame(['src', 'b.txt', 'é.txt'], array_column($top, 'name'));
        self::assertSame(['tree', 'blob', 'blob'], array_column($top, 'type'));
        self::assertSame([$second, $first, $first], array_column(array_column($top, 'commit'), 'hash'));
        self::assertSame("second \"quoted\" ünï", $top[0]['commit']['subject']);
        self::assertSame(2, $top[1]['size']);

        $src = $this->browser->Folder($second, 'src');
        self::assertSame(['deep', '[x] file.php'], array_column($src, 'name'));
        self::assertSame([$second, $first], array_column(array_column($src, 'commit'), 'hash'));

        self::assertSame('tree', $this->repo->PathType($second, 'src/deep'));
        self::assertSame('blob', $this->repo->PathType($second, 'src/[x] file.php'));
        self::assertNull($this->repo->PathType($second, 'src/nothing'));
        self::assertSame(2, $this->browser->CommitCount($second));
        self::assertSame(1, $this->browser->CommitCount($second, 'b.txt'));
    }

    public function testFilesChangedOnABranchAreCreditedToTheirCommitNotTheMerge(): void
    {
        $this->commit(['a.txt' => "a\n"], 'base');
        $this->repo->CreateBranch('side', checkout: true);
        $side = $this->commit(['side.txt' => "s\n"], 'on side');
        $this->repo->Checkout('main');
        $this->commit(['main.txt' => "m\n"], 'on main');
        $this->repo->Merge('side', noFastForward: true);
        $head = $this->repo->Resolve('HEAD');

        self::assertSame($side, $this->repo->LastCommits($head)['side.txt']['hash']);
    }

    public function testPathsOutsideTheCommitAreRefused(): void
    {
        $head = $this->commit(['a/b.txt' => "b\n"], 'first');
        foreach (['../x', 'a/../a/b.txt', './a', 'a//b.txt', '/a', 'a/', 'a\\b.txt', "a\0"] as $path) {
            foreach (['PathType', 'ListTree'] as $method) {
                try {
                    $this->repo->$method($head, $path);
                    self::fail($method . ' accepted ' . json_encode($path));
                } catch (GitException) {
                    self::assertTrue(true);
                }
            }
        }
    }

    public function testCacheIsUsedAndSurvivesDamage(): void
    {
        $head = $this->commit(['a.txt' => "a\n"], 'first');
        $calls = 0;
        $cache = new JsonCache($this->scope);
        $compute = function () use (&$calls) {
            return ['calls' => ++$calls];
        };

        self::assertSame(['calls' => 1], $cache->Remember(['k', $head], $compute));
        self::assertSame(['calls' => 1], $cache->Remember(['k', $head], $compute));
        self::assertSame(['calls' => 2], $cache->Remember(['k', 'other'], $compute));

        foreach (glob(DATA_FOLDER . '/cache/' . $this->scope . '/*.json') as $file) {
            file_put_contents($file, '{broken');
        }
        self::assertSame(['calls' => 3], $cache->Remember(['k', $head], $compute));
        self::assertSame([], glob(DATA_FOLDER . '/cache/' . $this->scope . '/*.tmp'));

        $listing = $this->browser->Folder($head, '');
        self::assertSame($listing, $this->browser->Folder($head, ''));
    }

    public function testNonUtf8MessagesCanBeCached(): void
    {
        $this->repo->SetConfig('i18n.commitEncoding', 'ISO-8859-1');
        $this->repo->SetConfig('i18n.logOutputEncoding', 'ISO-8859-1');
        $head = $this->commit(['a.txt' => "a\n"], "caf\xE9");
        $listing = $this->browser->Folder($head, '');
        self::assertStringStartsWith('caf', $this->browser->Folder($head, '')[0]['commit']['subject']);
        self::assertSame('a.txt', $listing[0]['name']);
    }

    public function testFilesThatCannotBeShown(): void
    {
        $head = $this->commit([
            'text.txt' => "hello\n",
            'binary.bin' => "a\0b",
            'big.txt' => str_repeat('x', RepoBrowser::MAX_FILE_BYTES + 1),
        ], 'files');

        self::assertSame("hello\n", $this->browser->File($head, 'text.txt')['text']);
        self::assertNull($this->browser->File($head, 'binary.bin')['text']);
        self::assertNull($this->browser->File($head, 'big.txt')['text']);
    }

    public function testPatch(): void
    {
        $this->commit(['a.txt' => "one\n-- dashes\n"], 'first');
        $second = $this->commit(['a.txt' => "one\n++ pluses\n"], 'second');

        $patch = $this->browser->Patch($second);
        self::assertFalse($patch['truncated']);
        self::assertCount(1, $patch['parts']);
        self::assertSame('a/a.txt b/a.txt', $patch['parts'][0]['title']);
        // lines that start like patch headers are still changes
        $lines = array_column($patch['parts'][0]['lines'], 'kind', 'text');
        self::assertSame('remove', $lines['--- dashes']);
        self::assertSame('add', $lines['+++ pluses']);
    }

    public function testLargePatchIsCutOff(): void
    {
        $head = $this->commit(['big.txt' => str_repeat(str_repeat('y', 99) . "\n", 8000)], 'big');
        $patch = $this->browser->Patch($head);
        self::assertTrue($patch['truncated']);
        $last = $patch['parts'][0]['lines'][array_key_last($patch['parts'][0]['lines'])];
        self::assertSame(100, strlen($last['text']));
    }
}
