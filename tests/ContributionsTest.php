<?php
declare(strict_types=1);

namespace tests;

use common\git\GitRepository;
use common\repos\Contributions;
use common\repos\UserWorkspace;
use common\users\UserAccount;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ContributionsTest extends TestCase
{
    private UserWorkspace $workspace;
    private string $email;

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
        $this->email = "Contrib-$id@Example.test";
        $this->workspace = new UserWorkspace(UserAccount::Create($this->email, $id . $id));
    }

    private function repo(string $name): GitRepository
    {
        $repo = $this->workspace->Create($name);
        $repo->SetConfig('user.name', 'Test');
        $repo->SetConfig('user.email', 'test@example.test');
        $repo->SetConfig('core.autocrlf', 'false');
        return $repo;
    }

    private function commit(GitRepository $repo, string $date, string $email): void
    {
        $repo->Run(['commit', '--allow-empty', '--quiet', '-m', 'c ' . bin2hex(random_bytes(3)), '--date=' . $date . 'T12:00:00', '--author=Someone <' . $email . '>']);
    }

    private function counts(): array
    {
        return (new Contributions($this->workspace, $this->email))->PerRepository();
    }

    public function testCountsOnlyTheAccountsCommitsPerDay(): void
    {
        $repo = $this->repo('mine');
        $this->commit($repo, '2026-03-05', strtolower($this->email));
        $this->commit($repo, '2026-03-05', strtoupper($this->email));
        $this->commit($repo, '2026-03-06', $this->email);
        $this->commit($repo, '2026-03-06', 'someone-else@example.test');

        self::assertSame(['mine' => ['2026-03-05' => 2, '2026-03-06' => 1]], $this->counts());
    }

    public function testACommitOnSeveralBranchesCountsOnce(): void
    {
        $repo = $this->repo('branches');
        $this->commit($repo, '2026-04-01', $this->email);
        $repo->Run(['branch', 'other']);
        $repo->Run(['branch', 'third']);
        $this->commit($repo, '2026-04-02', $this->email);

        self::assertSame(['branches' => ['2026-04-01' => 1, '2026-04-02' => 1]], $this->counts());
    }

    public function testRepositoriesWithoutMatchingCommitsAreLeftOut(): void
    {
        $this->repo('empty');
        $other = $this->repo('theirs');
        $this->commit($other, '2026-05-01', 'someone-else@example.test');
        $mine = $this->repo('mine');
        $this->commit($mine, '2026-05-02', $this->email);

        self::assertSame(['mine' => ['2026-05-02' => 1]], $this->counts());
    }

    public function testNewCommitsAppearAfterTheCachedResult(): void
    {
        $repo = $this->repo('grows');
        $this->commit($repo, '2026-06-01', $this->email);
        self::assertSame(['grows' => ['2026-06-01' => 1]], $this->counts());
        self::assertSame(['grows' => ['2026-06-01' => 1]], $this->counts(), 'second read, from the cache');

        $this->commit($repo, '2026-06-01', $this->email);
        $this->commit($repo, '2026-06-09', $this->email);
        self::assertSame(['grows' => ['2026-06-01' => 2, '2026-06-09' => 1]], $this->counts());
    }

    public function testTotalsYearsAndDays(): void
    {
        $per = ['a' => ['2025-12-31' => 1, '2026-01-02' => 3], 'b' => ['2026-01-02' => 5, '2024-02-29' => 2]];
        $totals = Contributions::Totals($per);
        self::assertSame(['2024-02-29' => 2, '2025-12-31' => 1, '2026-01-02' => 8], $totals);
        self::assertSame([2026, 2025, 2024], Contributions::Years($totals));
        self::assertSame(['b' => 5, 'a' => 3], Contributions::ForDay($per, '2026-01-02'));
        self::assertSame([], Contributions::ForDay($per, '2026-01-03'));
    }

    public function testParseDayRejectsAnythingButARealDate(): void
    {
        self::assertSame('2024-02-29', Contributions::ParseDay('2024-02-29')?->format('Y-m-d'));
        foreach (['2025-02-29', '2026-13-01', '2026-1-1', '', "2026-01-01\n", '2026-01-01x', '../etc', '26-01-01'] as $bad) {
            self::assertNull(Contributions::ParseDay($bad), $bad);
        }
    }

    public function testLevels(): void
    {
        self::assertSame(0, Contributions::Level(0, 10));
        self::assertSame(0, Contributions::Level(5, 0));
        self::assertSame([1, 1, 2, 3, 4], [Contributions::Level(1, 10), Contributions::Level(2, 10), Contributions::Level(5, 10), Contributions::Level(7, 10), Contributions::Level(10, 10)]);
        self::assertSame(4, Contributions::Level(1, 1));
    }

    public function testCalendarIsWholeWeeksStartingOnSunday(): void
    {
        // 2026-12-01 is a Tuesday
        $weeks = Contributions::Calendar(['2026-12-01' => 4, '2026-12-02' => 1], new DateTimeImmutable('2026-11-29'), new DateTimeImmutable('2026-12-12'));
        self::assertCount(2, $weeks);
        foreach ($weeks as $week) {
            self::assertCount(7, $week);
        }
        self::assertSame('2026-11-29', $weeks[0][0]['date']);
        self::assertSame('2026-12-01', $weeks[0][2]['date']);
        self::assertSame(['count' => 4, 'level' => 4], ['count' => $weeks[0][2]['count'], 'level' => $weeks[0][2]['level']]);
        self::assertSame(1, $weeks[0][3]['level']);
        self::assertSame('2026-12-12', $weeks[1][6]['date']);
    }

    public function testDaysOutsideTheRangeAreBlank(): void
    {
        // Wednesday to Friday: the rest of both weeks is empty
        $weeks = Contributions::Calendar([], new DateTimeImmutable('2026-12-02'), new DateTimeImmutable('2026-12-04'));
        self::assertCount(1, $weeks);
        self::assertSame([null, null, null], array_slice($weeks[0], 0, 3));
        self::assertNull($weeks[0][0]);
        self::assertSame('2026-12-02', $weeks[0][3]['date']);
        self::assertSame('2026-12-04', $weeks[0][5]['date']);
        self::assertNull($weeks[0][6]);
        self::assertSame([], Contributions::Calendar([], new DateTimeImmutable('2026-12-05'), new DateTimeImmutable('2026-12-01')));
    }
}
