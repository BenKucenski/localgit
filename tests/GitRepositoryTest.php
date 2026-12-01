<?php
declare(strict_types=1);

namespace tests;

use common\git\GitClient;
use common\git\GitException;
use common\git\GitRepository;
use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Runs against real git, in throw-away repositories under the temp folder. The user's and
 * the system's git config are ignored.
 */
final class GitRepositoryTest extends TestCase
{
    private string $root;
    private GitClient $git;
    private GitRepository $repo;

    protected function setUp(): void
    {
        $this->root = str_replace('\\', '/', sys_get_temp_dir()) . '/localgit-test-' . bin2hex(random_bytes(6));
        mkdir($this->root);
        file_put_contents($this->root . '/gitconfig', "[user]\n\tname = Test User\n\temail = test@example.test\n[core]\n\tautocrlf = false\n");

        $this->git = new GitClient(Environment: [
            'GIT_CONFIG_GLOBAL' => $this->root . '/gitconfig',
            'GIT_CONFIG_NOSYSTEM' => '1',
        ]);
        // a space in the folder name to prove quoting works
        $this->repo = $this->git->Init($this->root . '/work tree');
    }

    protected function tearDown(): void
    {
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                chmod($item->getPathname(), 0666); // git's object files are read-only
                unlink($item->getPathname());
            }
        }
        rmdir($this->root);
    }

    private function write(string $file, string $contents, ?GitRepository $repo = null): void
    {
        file_put_contents(($repo ?? $this->repo)->Path . '/' . $file, $contents);
    }

    private function read(string $file): string
    {
        return file_get_contents($this->repo->Path . '/' . $file);
    }

    private function commitFile(string $file, string $contents, string $message): string
    {
        $this->write($file, $contents);
        $this->repo->Add($file);
        return $this->repo->Commit($message)->Hash;
    }

    /** @param object[] $items */
    private static function paths(array $items): array
    {
        return array_map(static fn(object $f) => $f->Path, $items);
    }

    public function testVersionAndOpen(): void
    {
        self::assertMatchesRegularExpression('/^\d+\.\d+/', $this->git->Version());
        mkdir($this->repo->Path . '/sub');
        self::assertSame($this->repo->Path, $this->git->Open($this->repo->Path . '/sub')->Path);
        self::assertTrue($this->git->IsRepository($this->repo->Path));
        self::assertFalse($this->git->IsRepository($this->root));

        $this->expectException(GitException::class);
        $this->git->Open($this->root);
    }

    public function testNewRepository(): void
    {
        $status = $this->repo->Status();
        self::assertSame('main', $status->Branch);
        self::assertNull($status->Head);
        self::assertTrue($status->IsClean());
        self::assertFalse($this->repo->HasCommits());
        self::assertSame([], $this->repo->Log());
        self::assertSame([], $this->repo->Branches());
        self::assertSame([], $this->repo->Tags());
        self::assertSame([], $this->repo->Stashes());
        self::assertSame([], $this->repo->Remotes());

        $this->write('a.txt', "a\n");
        $this->repo->Add('a.txt');
        $this->repo->Unstage('a.txt');
        self::assertSame(['a.txt'], self::paths($this->repo->Status()->Untracked()));
    }

    public function testStatusStageUnstageDiscard(): void
    {
        $this->commitFile('a.txt', "one\n", 'first');
        $this->commitFile('old name.txt', str_repeat("line\n", 20), 'second');

        $this->write('a.txt', "two\n");
        $this->write('new.txt', "new\n");
        $this->repo->Move('old name.txt', 'new name.txt');

        $status = $this->repo->Status();
        self::assertSame(['a.txt'], self::paths($status->Unstaged()));
        self::assertSame(['new.txt'], self::paths($status->Untracked()));
        self::assertSame(['new name.txt'], self::paths($status->Staged()));
        self::assertSame('old name.txt', $status->Staged()[0]->OriginalPath);
        self::assertStringContainsString('+two', $this->repo->Diff('a.txt'));
        self::assertSame('', $this->repo->Diff('new.txt'));

        $this->repo->Add('a.txt');
        self::assertStringContainsString('+two', $this->repo->DiffStaged());
        $this->repo->Unstage('a.txt');
        $this->repo->DiscardChanges('a.txt');
        self::assertSame("one\n", $this->read('a.txt'));

        $this->repo->DeleteUntracked('new.txt');
        self::assertFileDoesNotExist($this->repo->Path . '/new.txt');

        $this->repo->Remove('a.txt', keepFile: true);
        self::assertFileExists($this->repo->Path . '/a.txt');
    }

    public function testAwkwardNamesAndMessagesSurvive(): void
    {
        $name = "héllo 日本 & %PATH% ^'(x).txt";
        $message = "Subject with \"quotes\" & %PATH% and a trailing backslash \\\n\nBody line 1\n#not a comment?\nünïcode ✓";
        $this->write($name, "x\n");
        $this->repo->Add($name);
        self::assertSame([$name], self::paths($this->repo->Status()->Staged()));

        $commit = $this->repo->Commit($message, author: 'Ann "A" Author <ann@example.test>');
        self::assertSame('Subject with "quotes" & %PATH% and a trailing backslash \\', $commit->Subject);
        self::assertStringContainsString('ünïcode ✓', $commit->Body);
        self::assertSame('ann@example.test', $commit->AuthorEmail);
        self::assertSame('Test User', $commit->CommitterName);
        self::assertSame([['status' => 'A', 'path' => $name, 'originalPath' => null]], $this->repo->CommitFiles('HEAD'));
        self::assertSame("x\n", $this->repo->FileContents($name));
    }

    public function testPathsAreLiteral(): void
    {
        $this->write('a.txt', "a\n");
        $this->write('b.txt', "b\n");
        try {
            $this->repo->Add('*.txt');
            self::fail('a wildcard should not match');
        } catch (GitException) {
        }
        self::assertSame([], $this->repo->Status()->Staged());

        $this->repo->DeleteUntracked('*');
        self::assertSame(['a.txt', 'b.txt'], self::paths($this->repo->Status()->Untracked()));

        // brackets are wildcards to git unless the path is literal
        $this->write('[a].txt', "bracket
");
        $this->repo->Add('[a].txt');
        self::assertSame(['[a].txt'], self::paths($this->repo->Status()->Staged()));
        $this->repo->Commit('bracket');
        self::assertCount(1, $this->repo->Log(path: '[a].txt'));
        self::assertSame([], $this->repo->Log(path: '*.txt'));
    }

    public function testEmptyPathListNeverMeansEverything(): void
    {
        $this->commitFile('a.txt', "a\n", 'first');
        $this->write('keep.txt', "untracked\n");

        foreach (['Add', 'Unstage', 'DiscardChanges', 'DeleteUntracked', 'Remove'] as $method) {
            try {
                $this->repo->$method([]);
                self::fail($method . ' accepted an empty list');
            } catch (GitException) {
            }
        }
        self::assertFileExists($this->repo->Path . '/keep.txt');
    }

    public function testLogAndHistory(): void
    {
        $first = $this->commitFile('a.txt', "1\n", 'first');
        $second = $this->commitFile('b.txt', "2\n", 'second');

        $log = $this->repo->Log();
        self::assertSame([$second, $first], array_column($log, 'Hash'));
        self::assertSame([$first], $log[0]->Parents);
        self::assertSame([], $log[1]->Parents);
        self::assertSame([$first], array_column($this->repo->Log(skip: 1), 'Hash'));
        self::assertSame([$first], array_column($this->repo->Log(path: 'a.txt'), 'Hash'));
        self::assertSame([$second], array_column($this->repo->Log($first . '..HEAD'), 'Hash'));
        self::assertStringContainsString('+2', $this->repo->CommitDiff($second));
        self::assertStringContainsString('b.txt', $this->repo->DiffBetween($first, $second));
        self::assertStringContainsString('author Test User', $this->repo->Blame('a.txt'));

        $amended = $this->repo->Commit('second, amended', amend: true);
        self::assertSame('second, amended', $amended->Subject);
        self::assertCount(2, $this->repo->Log());

        $this->repo->Reset('HEAD~1', GitRepository::RESET_SOFT);
        self::assertSame(['b.txt'], self::paths($this->repo->Status()->Staged()));
    }

    public function testBranchesAndTags(): void
    {
        $hash = $this->commitFile('a.txt', "1\n", 'first');
        $this->repo->CreateBranch('feature/x', checkout: true);
        self::assertSame('feature/x', $this->repo->CurrentBranch());
        $this->repo->Checkout('main');
        $this->repo->RenameBranch('feature/x', 'feature/y');
        self::assertTrue($this->repo->BranchExists('feature/y'));

        $names = array_column($this->repo->Branches(), 'IsCurrent', 'Name');
        self::assertSame(['feature/y' => false, 'main' => true], $names);
        $this->repo->DeleteBranch('feature/y');
        self::assertFalse($this->repo->BranchExists('feature/y'));

        $this->repo->CreateTag('light');
        $this->repo->CreateTag('v1.0', message: 'Version one');
        [$light, $annotated] = $this->repo->Tags();
        self::assertFalse($light->IsAnnotated);
        self::assertTrue($annotated->IsAnnotated);
        self::assertSame($hash, $annotated->Hash);
        self::assertSame('Version one', $annotated->Subject);
        $this->repo->DeleteTag('light');
        self::assertCount(1, $this->repo->Tags());

        $this->repo->CheckoutDetached('v1.0');
        self::assertNull($this->repo->CurrentBranch());
        self::assertNull($this->repo->Status()->Branch);
    }

    private function makeConflict(): void
    {
        $this->commitFile('a.txt', "base\n", 'base');
        $this->repo->CreateBranch('other', checkout: true);
        $this->commitFile('a.txt', "theirs\n", 'theirs');
        $this->repo->Checkout('main');
        $this->commitFile('a.txt', "ours\n", 'ours');
    }

    public function testMergeConflictAbortAndContinue(): void
    {
        $this->makeConflict();

        $result = $this->repo->Merge('other');
        self::assertTrue($result->HasConflicts());
        self::assertSame(['a.txt'], $result->Conflicts);
        self::assertSame(GitRepository::OPERATION_MERGE, $this->repo->OperationInProgress());
        self::assertSame(['a.txt'], self::paths($this->repo->Status()->Conflicts()));

        // a second merge is an error, not another "conflicts" result
        try {
            $this->repo->Merge('other');
            self::fail('expected an exception');
        } catch (GitException) {
        }

        $this->repo->Abort();
        self::assertNull($this->repo->OperationInProgress());
        self::assertSame("ours\n", $this->read('a.txt'));

        $this->repo->Merge('other');
        $this->write('a.txt', "resolved\n");
        $this->repo->Add('a.txt');
        self::assertFalse($this->repo->Continue()->HasConflicts());
        self::assertTrue($this->repo->GetCommit()->IsMerge());
        self::assertSame([['status' => 'M', 'path' => 'a.txt', 'originalPath' => null]], $this->repo->CommitFiles('HEAD'));
    }

    public function testRebaseCherryPickRevert(): void
    {
        $this->makeConflict();

        self::assertTrue($this->repo->Rebase('other')->HasConflicts());
        self::assertSame(GitRepository::OPERATION_REBASE, $this->repo->OperationInProgress());
        $this->write('a.txt', "resolved\n");
        $this->repo->Add('a.txt');
        self::assertFalse($this->repo->Continue()->HasConflicts());
        self::assertNull($this->repo->OperationInProgress());
        self::assertSame('main', $this->repo->CurrentBranch());

        $this->repo->CreateBranch('side', checkout: true);
        $pick = $this->commitFile('b.txt', "b\n", 'add b');
        $this->repo->Checkout('main');
        self::assertFalse($this->repo->CherryPick($pick)->HasConflicts());
        self::assertFileExists($this->repo->Path . '/b.txt');
        self::assertFalse($this->repo->Revert('HEAD')->HasConflicts());
        self::assertFileDoesNotExist($this->repo->Path . '/b.txt');
    }

    public function testStash(): void
    {
        $this->commitFile('a.txt', "1\n", 'first');
        self::assertFalse($this->repo->StashPush());

        $this->write('a.txt', "2\n");
        $this->write('u.txt', "u\n");
        self::assertTrue($this->repo->StashPush('work in progress', includeUntracked: true));
        self::assertTrue($this->repo->Status()->IsClean());
        self::assertStringContainsString('work in progress', $this->repo->Stashes()[0]->Message);

        self::assertFalse($this->repo->StashApply()->HasConflicts());
        self::assertSame("2\n", $this->read('a.txt'));
        self::assertCount(1, $this->repo->Stashes());

        $this->repo->Reset(mode: GitRepository::RESET_HARD);
        $this->repo->DeleteUntracked('u.txt');
        $this->commitFile('a.txt', "3\n", 'third');
        self::assertTrue($this->repo->StashPop()->HasConflicts());
        self::assertCount(1, $this->repo->Stashes());
        $this->repo->StashDrop();
        self::assertSame([], $this->repo->Stashes());
    }

    public function testRemotesCloneFetchPullPush(): void
    {
        $this->commitFile('a.txt', "1\n", 'first');
        $server = $this->git->Init($this->root . '/server.git', bare: true);
        self::assertTrue($server->IsBare);

        $this->repo->AddRemote('origin', $server->Path);
        $this->repo->Push('origin', 'main', setUpstream: true);
        self::assertSame($server->Path, $this->repo->Remotes()[0]->FetchUrl);
        self::assertSame('origin/main', $this->repo->Status()->Upstream);

        $other = $this->git->Clone($server->Path, $this->root . '/clone');
        $this->write('b.txt', "from clone\n", $other);
        $other->Add('b.txt');
        $other->Commit('from clone');
        self::assertSame(1, $other->Status()->Ahead);
        $other->Push();
        $other->CreateBranch('topic', checkout: true);
        $other->Push('origin', 'topic');

        $this->repo->Fetch('origin');
        self::assertSame(1, $this->repo->Status()->Behind);
        $remote = array_filter($this->repo->Branches(includeRemote: true), static fn($b) => $b->IsRemote);
        self::assertSame(['origin/main', 'origin/topic'], array_values(array_column($remote, 'Name')));
        self::assertFalse($this->repo->Pull(fastForwardOnly: true)->HasConflicts());
        self::assertFileExists($this->repo->Path . '/b.txt');

        $this->repo->DeleteRemoteBranch('origin', 'topic');
        $this->repo->Fetch(prune: true);
        self::assertCount(2, $this->repo->Branches(includeRemote: true));

        $this->repo->RenameRemote('origin', 'upstream');
        $this->repo->SetRemoteUrl('upstream', $this->root . '/elsewhere');
        self::assertSame('upstream', $this->repo->Remotes()[0]->Name);
        $this->repo->RemoveRemote('upstream');
        self::assertSame([], $this->repo->Remotes());
    }

    public function testConfig(): void
    {
        self::assertNull($this->repo->GetConfig('localgit.value'));
        $this->repo->SetConfig('localgit.value', '--dashes and spaces ');
        self::assertSame('--dashes and spaces ', $this->repo->GetConfig('localgit.value'));
    }

    public function testOptionInjectionIsRefused(): void
    {
        $this->commitFile('a.txt', "1\n", 'first');
        $target = $this->root . '/injected';
        $attempts = [
            fn() => $this->repo->Checkout('--force'),
            fn() => $this->repo->CreateBranch('-D'),
            fn() => $this->repo->Log('--output=' . $target),
            fn() => $this->repo->DiffBetween('--output=' . $target, 'HEAD'),
            fn() => $this->repo->Rebase('--exec=echo'),
            fn() => $this->repo->Fetch('--upload-pack=echo'),
            fn() => $this->repo->Push('origin', '+main'),
            fn() => $this->repo->Push('origin', ':main'),
            fn() => $this->repo->AddRemote('evil', 'ext::sh -c echo'),
            fn() => $this->git->Clone('--upload-pack=echo', $target),
            fn() => $this->git->Clone('ext::sh -c echo', $target),
            fn() => $this->git->Clone($this->repo->Path, '--bare'),
        ];
        foreach ($attempts as $i => $attempt) {
            try {
                $attempt();
                self::fail('attempt ' . $i . ' was accepted');
            } catch (GitException) {
            }
        }
        self::assertFileDoesNotExist($target);
    }

    public function testLargeOutputDoesNotDeadlock(): void
    {
        $big = str_repeat(str_repeat('x', 99) . "\n", 50000); // 5 MB
        $this->commitFile('big.txt', $big, 'big');
        self::assertSame($big, $this->repo->FileContents('big.txt'));
    }

    public function testTimeoutStopsGit(): void
    {
        $start = microtime(true);
        try {
            // an alias that runs a 30 second child process
            $this->git->Run(['-c', 'alias.wait=!sleep 30', 'wait'], $this->repo->Path, timeout: 2);
            self::fail('expected a timeout');
        } catch (GitException $e) {
            self::assertStringContainsString('timed out', $e->getMessage());
        }
        self::assertLessThan(15, microtime(true) - $start);
    }

    public function testErrorsCarryResultAndHideCredentials(): void
    {
        try {
            $this->git->Clone('http://bob:s3cret@127.0.0.1:1/repo.git', $this->root . '/nope');
            self::fail('expected an exception');
        } catch (GitException $e) {
            self::assertStringNotContainsString('s3cret', $e->getMessage());
            self::assertNotSame(0, $e->Result->ExitCode);
        }
    }
}
