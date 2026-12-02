<?php
declare(strict_types=1);

namespace tests;

use common\git\GitRepository;
use common\repos\LastModified;
use common\repos\UserWorkspace;
use common\users\UserAccount;
use PHPUnit\Framework\TestCase;
use QuickDRY\Utilities\DataFolder;

final class LastModifiedTest extends TestCase
{
    private GitRepository $repo;
    private LastModified $index;
    private string $scope;
    private int $clock = 0;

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
        $this->repo = (new UserWorkspace(UserAccount::Create("modified-$id@example.test", $id . $id)))->Create('modified');
        $this->repo->SetConfig('user.name', 'Test');
        $this->repo->SetConfig('user.email', 'test@example.test');
        $this->repo->SetConfig('core.autocrlf', 'false');
        $this->scope = 'test/' . $id;
        $this->index = new LastModified($this->scope);
    }

    protected function tearDown(): void
    {
        putenv('GIT_COMMITTER_DATE');
    }

    private function commit(array $files, string $message): string
    {
        foreach ($files as $path => $contents) {
            $full = $this->repo->Path . '/' . $path;
            if ($contents === null) {
                unlink($full);
                continue;
            }
            if (!is_dir(dirname($full))) {
                mkdir(dirname($full), 0777, true);
            }
            file_put_contents($full, $contents);
        }
        $this->repo->AddAll();
        // a minute apart, so "newer" never depends on how fast the test runs
        putenv('GIT_COMMITTER_DATE=' . date(DATE_ATOM, 1_700_000_000 + 60 * ++$this->clock));
        return $this->repo->Commit($message)->Hash;
    }

    private function tip(): string
    {
        return $this->repo->Run(['rev-parse', 'HEAD'])->Text();
    }

    private function stored(): array
    {
        return json_decode((string)file_get_contents(DataFolder::File('cache/' . $this->scope . '/modified.json')), true)['branches'];
    }

    /** The file must say what searching history says, for every folder given */
    private function assertMatchesHistory(string ...$folders): void
    {
        foreach ($folders as $folder) {
            $expected = $this->repo->LastCommits($this->tip(), $folder);
            $actual = $this->index->Folder($this->repo, $this->tip(), $folder);
            // history also names deleted files, and the order of names doesn't matter
            ksort($expected);
            ksort($actual);
            self::assertSame($expected, $actual, 'folder "' . $folder . '"');
        }
    }

    public function testFilesAndFolders(): void
    {
        $this->commit(['a.txt' => "1\n", 'src/b.php' => "1\n", 'src/deep/[x] é.txt' => "1\n", '123' => "1\n"], 'first');
        $second = $this->commit(['src/deep/[x] é.txt' => "2\n"], 'second "quoted"');
        $this->index->Update($this->repo);

        self::assertSame($second, $this->index->Folder($this->repo, $second, '')['src']['hash']);
        self::assertSame('second "quoted"', $this->index->Folder($this->repo, $second, 'src/deep')['[x] é.txt']['subject']);
        $this->assertMatchesHistory('', 'src', 'src/deep');
    }

    public function testNewCommitsAreAdded(): void
    {
        $first = $this->commit(['a.txt' => "1\n", 'src/b.php' => "1\n", 'src/c.php' => "1\n"], 'first');
        $this->index->Update($this->repo);
        $branch = $this->repo->CurrentBranch();
        self::assertSame($first, $this->stored()[$branch]['commit']);

        $this->commit(['src/b.php' => "2\n"], 'second');
        $third = $this->commit(['new/d.txt' => "1\n", 'src/c.php' => null], 'third');
        $this->index->Update($this->repo);

        self::assertSame($third, $this->stored()[$branch]['commit']);
        $this->assertMatchesHistory('', 'new');
        self::assertSame($first, $this->index->Folder($this->repo, $third, '')['a.txt']['hash']);
    }

    public function testCommitsNotPushedThroughTheServerArePickedUpWhenLookedAt(): void
    {
        $this->commit(['a.txt' => "1\n"], 'first');
        $this->index->Update($this->repo);
        $second = $this->commit(['a.txt' => "2\n"], 'made in the folder');

        self::assertSame($second, $this->index->Folder($this->repo, $second, '')['a.txt']['hash']);
        self::assertSame($second, $this->stored()[$this->repo->CurrentBranch()]['commit']);
    }

    public function testOlderCommitsAreNotKept(): void
    {
        $first = $this->commit(['a.txt' => "1\n"], 'first');
        $this->commit(['a.txt' => "2\n"], 'second');
        $this->index->Update($this->repo);

        self::assertNull($this->index->Folder($this->repo, $first, ''));
    }

    public function testMergedBranches(): void
    {
        $this->commit(['a.txt' => "1\n", 'b.txt' => "1\n"], 'first');
        $main = $this->repo->CurrentBranch();
        $this->repo->Run(['checkout', '--quiet', '-b', 'side']);
        $this->commit(['b.txt' => "side\n", 'src/side.txt' => "1\n"], 'on the side');
        $this->repo->Run(['checkout', '--quiet', $main]);
        $this->commit(['a.txt' => "main\n", 'src/main.txt' => "1\n"], 'on main');
        $this->index->Update($this->repo);
        self::assertSame([$main, 'side'], array_values(array_intersect([$main, 'side'], array_keys($this->stored()))));

        putenv('GIT_COMMITTER_DATE=' . date(DATE_ATOM, 1_700_000_000 + 60 * ++$this->clock));
        $this->repo->Run(['merge', '--quiet', '--no-ff', '-m', 'merge side', 'side']);
        $this->index->Update($this->repo);

        $this->assertMatchesHistory('', 'src');
    }

    public function testRewrittenAndDeletedBranches(): void
    {
        $first = $this->commit(['a.txt' => "1\n"], 'first');
        $this->commit(['a.txt' => "2\n", 'gone.txt' => "1\n"], 'to be dropped');
        $this->repo->Run(['branch', 'extra']);
        $this->index->Update($this->repo);
        self::assertArrayHasKey('extra', $this->stored());

        $this->repo->Run(['branch', '-D', 'extra']);
        $this->repo->Run(['reset', '--quiet', '--hard', $first]);
        $this->commit(['other.txt' => "1\n"], 'instead');
        $this->index->Update($this->repo);

        $stored = $this->stored();
        self::assertSame([$this->repo->CurrentBranch()], array_keys($stored));
        self::assertArrayNotHasKey('gone.txt', $stored[$this->repo->CurrentBranch()]['paths']);
        $this->assertMatchesHistory('');
    }

    public function testTheLatestTimeComesFromTheFileAlone(): void
    {
        self::assertSame(['recorded' => false, 'time' => null], $this->index->Latest());
        $this->index->Update($this->repo);
        self::assertSame(['recorded' => true, 'time' => null], $this->index->Latest(), 'empty repository');

        $this->commit(['a.txt' => "1\n"], 'first');
        self::assertSame(['recorded' => true, 'time' => null], $this->index->Latest(), 'not updated yet');
        $this->index->Update($this->repo);
        self::assertSame(1_700_000_060, $this->index->Latest()['time']);

        // the newest of all branches, not just the one checked out
        $main = $this->repo->CurrentBranch();
        $this->repo->Run(['checkout', '--quiet', '-b', 'side']);
        $this->commit(['b.txt' => "1\n"], 'on the side');
        $this->repo->Run(['checkout', '--quiet', $main]);
        $this->index->Update($this->repo);
        self::assertSame(1_700_000_120, $this->index->Latest()['time']);
    }

    public function testANewRepositoryIsRecordedAndTheListDoesNotAskGit(): void
    {
        $id = bin2hex(random_bytes(6));
        $workspace = new UserWorkspace(UserAccount::Create("list-$id@example.test", $id . $id));
        $workspace->Create('Fresh');
        self::assertSame(['Fresh' => ['recorded' => true, 'time' => null]], $workspace->LastModified(['Fresh']));
        // a name with no repository behind it: only the file is looked for, so nothing fails
        self::assertSame(['missing' => ['recorded' => false, 'time' => null]], $workspace->LastModified(['missing']));
    }

    public function testADamagedFileIsRebuilt(): void
    {
        $this->commit(['a.txt' => "1\n"], 'first');
        $this->index->Update($this->repo);
        file_put_contents(DataFolder::File('cache/' . $this->scope . '/modified.json'), '{not json');

        $this->assertMatchesHistory('');
    }
}
