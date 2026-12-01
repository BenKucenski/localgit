<?php
declare(strict_types=1);

namespace tests;

use common\git\GitClient;
use common\git\GitException;
use common\repos\UserWorkspace;
use common\users\UserAccount;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class UserWorkspaceTest extends TestCase
{
    private UserWorkspace $mine;
    private UserWorkspace $theirs;
    private string $outside;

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
        // new accounts each time, so every test starts with empty workspaces
        $id = bin2hex(random_bytes(6));
        $this->mine = new UserWorkspace(UserAccount::Create("mine-$id@example.test", $id . $id));
        $this->theirs = new UserWorkspace(UserAccount::Create("theirs-$id@example.test", $id . $id));
        $this->outside = str_replace('\\', '/', sys_get_temp_dir()) . '/localgit-outside-' . $id;
        (new GitClient())->Init($this->outside);
    }

    private static function refused(callable $action, string $what): void
    {
        try {
            $action();
        } catch (InvalidArgumentException|RuntimeException) {
            self::assertTrue(true);
            return;
        }
        self::fail($what . ' was allowed');
    }

    /** a Windows junction needs no special rights; elsewhere a symlink does the same job */
    private static function link(string $link, string $target): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            exec('cmd /c mklink /J "' . str_replace('/', '\\', $link) . '" "' . str_replace('/', '\\', $target) . '"', $out, $code);
            self::assertSame(0, $code, 'could not create a junction');
        } else {
            symlink($target, $link);
        }
    }

    private static function unlinkFolder(string $link): void
    {
        PHP_OS_FAMILY === 'Windows' ? rmdir($link) : unlink($link);
    }

    public function testCreateListAndOpen(): void
    {
        self::assertSame([], $this->mine->Names());
        $repo = $this->mine->Create('project-10');
        $this->mine->Create('project-9');

        self::assertSame($this->mine->Root() . '/project-10', $repo->Path);
        self::assertStringStartsWith(str_replace('\\', '/', realpath(DATA_FOLDER)) . '/', $repo->Path);
        self::assertSame('main', $this->mine->Open('project-10')->Status()->Branch);
        self::assertSame(['project-9', 'project-10'], $this->mine->Names());
    }

    public function testClonesCanPushToTheCheckedOutBranch(): void
    {
        $repo = $this->mine->Create('shared');
        // a plain client stands for the user's own git, which may use local folders
        $user = new GitClient();
        $copy = $user->Clone($repo->Path, $this->outside . '-copy');
        $copy->SetConfig('user.name', 'Test');
        $copy->SetConfig('user.email', 'test@example.test');
        $copy->SetConfig('core.autocrlf', 'false');
        $repo->SetConfig('core.autocrlf', 'false');

        // the first push, into a repository with no commits, then another
        foreach (["one\n", "two\n"] as $i => $contents) {
            file_put_contents($copy->Path . '/a.txt', $contents);
            $copy->Add('a.txt');
            $copy->Commit('commit ' . $i);
            $copy->Push('origin', 'main');
            self::assertSame($contents, file_get_contents($repo->Path . '/a.txt'));
            self::assertTrue($repo->Status()->IsClean());
        }

        // uncommitted work in the repository's folder is never overwritten
        file_put_contents($repo->Path . '/a.txt', "edited here\n");
        file_put_contents($copy->Path . '/a.txt', "three\n");
        $copy->Add('a.txt');
        $copy->Commit('commit 2');
        self::refused(fn() => $copy->Push('origin', 'main'), 'pushing over uncommitted changes');
        self::assertSame("edited here\n", file_get_contents($repo->Path . '/a.txt'));
    }

    public function testFirstPushOfAnotherBranchNameIsCheckedOut(): void
    {
        $repo = $this->mine->Create('legacy');
        $project = (new GitClient())->Init($this->outside . '-project', initialBranch: 'master');
        $project->SetConfig('user.name', 'Test');
        $project->SetConfig('user.email', 'test@example.test');
        file_put_contents($project->Path . '/a.txt', 'a');
        $project->Add('a.txt');
        $project->Commit('first');
        $project->AddRemote('server', $repo->Path);

        self::assertFalse($this->mine->AdoptBranch($repo), 'nothing pushed yet');
        $project->Push('server', 'master');
        self::assertFalse($repo->HasCommits());
        self::assertTrue($this->mine->AdoptBranch($repo));
        self::assertSame('master', $repo->CurrentBranch());
        self::assertFileExists($repo->Path . '/a.txt');
        self::assertTrue($repo->Status()->IsClean());
        self::assertFalse($this->mine->AdoptBranch($repo));
    }

    public function testEachRepositoryKeepsItsOwnLineEndingSetting(): void
    {
        $local = static fn($repo) => $repo->Run(['config', '--local', '--get', 'core.autocrlf'], check: false)->Text();
        self::assertSame('false', $local($this->mine->Create('fresh')));

        // an older repository with files keeps what they were checked out with
        $older = (new GitClient())->Init($this->mine->Root() . '/older-files');
        $older->SetConfig('user.name', 'Test');
        $older->SetConfig('user.email', 'test@example.test');
        file_put_contents($older->Path . '/a.txt', "a\n");
        $older->Add('a.txt');
        $older->Commit('first');
        $expected = $older->GetConfig('core.autocrlf') ?? 'false';
        $this->mine->AcceptPushes($older);
        self::assertSame($expected, $local($older));
        self::assertTrue($older->Status()->IsClean());

        $older->SetConfig('core.autocrlf', 'input');
        $this->mine->AcceptPushes($older);
        self::assertSame('input', $local($older));
    }

    public function testExistingPushSettingIsKept(): void
    {
        $repo = $this->mine->Create('strict');
        self::assertSame('updateInstead', $repo->GetConfig('receive.denyCurrentBranch'));
        $repo->SetConfig('receive.denyCurrentBranch', 'refuse');
        $this->mine->AcceptPushes($repo);
        self::assertSame('refuse', $repo->GetConfig('receive.denyCurrentBranch'));
    }

    public function testUsersAreSeparate(): void
    {
        $this->theirs->Create('secret');
        self::assertNotSame($this->mine->Root(), $this->theirs->Root());
        self::assertSame([], $this->mine->Names());
        self::refused(fn() => $this->mine->Open('secret'), 'opening another user\'s repository');
    }

    public function testDuplicateNamesAreRefusedIgnoringCase(): void
    {
        $repo = $this->mine->Create('Demo');
        file_put_contents($repo->Path . '/keep.txt', 'keep');
        self::refused(fn() => $this->mine->Create('Demo'), 'a duplicate');
        if (PHP_OS_FAMILY === 'Windows') {
            self::refused(fn() => $this->mine->Create('demo'), 'a duplicate in another case');
        }
        self::assertFileExists($repo->Path . '/keep.txt');
    }

    public function testBadNamesAreRefused(): void
    {
        $this->theirs->Create('secret');
        $hash = basename($this->theirs->Root());
        $names = ['', '.', '..', '../x', '..\\x', "../$hash/secret", "..\\$hash\\secret", 'a/b', 'a\\b', 'C:', 'C:x', 'C:/x',
            '.git', 'x.git', '.hidden', '-flag', 'a..b', 'trail.', 'trail ', "line\n", "nul\0byte", 'CON', 'nul.txt', 'com1',
            'ünïcode', 'a*b', str_repeat('a', UserWorkspace::NAME_MAX_LENGTH + 1)];
        foreach ($names as $name) {
            self::refused(fn() => $this->mine->Create($name), 'creating ' . json_encode($name));
            self::refused(fn() => $this->mine->Open($name), 'opening ' . json_encode($name));
        }
        self::assertSame([], $this->mine->Names());
    }

    public function testLongestNameWorks(): void
    {
        $name = str_repeat('a', UserWorkspace::NAME_MAX_LENGTH);
        $repo = $this->mine->Create($name);
        file_put_contents($repo->Path . '/a.txt', "a\n");
        $repo->Add('a.txt');
        $repo->SetConfig('user.name', 'Test');
        $repo->SetConfig('user.email', 'test@example.test');
        self::assertSame('first', $repo->Commit('first')->Subject);
    }

    public function testJunctionToAnotherFolderIsRefused(): void
    {
        $link = $this->mine->Root() . '/linked';
        self::link($link, $this->outside);
        try {
            self::refused(fn() => $this->mine->Open('linked'), 'a junction out of the workspace');
        } finally {
            self::unlinkFolder($link);
        }
    }

    public function testJunctionedGitFolderIsRefused(): void
    {
        mkdir($this->mine->Root() . '/fake');
        $link = $this->mine->Root() . '/fake/.git';
        self::link($link, $this->outside . '/.git');
        try {
            self::refused(fn() => $this->mine->Open('fake'), 'a junctioned .git folder');
        } finally {
            self::unlinkFolder($link);
        }
    }

    public function testGitdirFileIsRefused(): void
    {
        mkdir($this->mine->Root() . '/pointer');
        file_put_contents($this->mine->Root() . '/pointer/.git', 'gitdir: ' . $this->outside . "/.git\n");
        self::refused(fn() => $this->mine->Open('pointer'), 'a gitdir: file');
    }

    public function testRedirectingRepositorySettingsAreRefused(): void
    {
        $repo = $this->mine->Create('worktree');
        $repo->SetConfig('core.worktree', $this->outside);
        self::refused(fn() => $this->mine->Open('worktree'), 'core.worktree');

        foreach (['commondir', 'objects/info/alternates'] as $i => $file) {
            $repo = $this->mine->Create('borrow' . $i);
            file_put_contents($repo->Path . '/.git/' . $file, $this->outside . "/.git\n");
            self::refused(fn() => $this->mine->Open('borrow' . $i), $file);
        }
    }

    public function testLocalFoldersCannotBeRemotes(): void
    {
        $secret = $this->theirs->Create('secret');
        $repo = $this->mine->Create('thief');
        $repo->SetConfig('user.name', 'Test');
        $repo->SetConfig('user.email', 'test@example.test');
        $repo->Commit('empty', allowEmpty: true);

        $urls = [$secret->Path, 'file:///' . ltrim($secret->Path, '/'), '../../' . basename($this->theirs->Root()) . '/secret'];
        foreach ($urls as $i => $url) {
            $repo->AddRemote("r$i", $url);
            foreach ([fn() => $repo->Fetch("r$i"), fn() => $repo->Push("r$i", 'main'), fn() => $repo->Pull("r$i", 'main')] as $action) {
                try {
                    $action();
                    self::fail('a local remote was used: ' . $url);
                } catch (GitException $e) {
                    self::assertStringContainsString("transport 'file' not allowed", $e->getMessage());
                }
            }
            self::refused(fn() => $repo->Git->Clone($url, $repo->Path . "/copy$i"), 'cloning a local folder');
        }
        self::assertFalse($secret->HasCommits());
    }

    public function testFilePathsCannotLeaveTheRepository(): void
    {
        $repo = $this->mine->Create('paths');
        file_put_contents($this->mine->Root() . '/beside.txt', 'x');
        self::refused(fn() => $repo->Add('../beside.txt'), 'adding a file outside');
        self::refused(fn() => $repo->DeleteUntracked('../beside.txt'), 'deleting a file outside');
        self::refused(fn() => $repo->Diff('../beside.txt'), 'diffing a file outside');
        self::assertFileExists($this->mine->Root() . '/beside.txt');
    }
}
