<?php
declare(strict_types=1);

namespace pages\contributions;

use common\repos\Contributions as ContributionData; // not "Contributions": this page's class is called contributions
use common\repos\UserWorkspace;
use DateInterval;
use DateTimeImmutable;
use models\CurrentUser;
use QuickDRY\Web\BasePage;

/**
 * Commits per day across the signed-in user's repositories. Signed-in users only (MASTERPAGE_USER).
 * Init() must not touch the user's repositories: the sign-in check runs after it.
 */
class contributions extends BasePage
{
    /** @var array<int,array<int,array{date:string,count:int,level:int}|null>> */
    public static array $Weeks = [];
    /** @var array<int,array{0:string,1:int}> month label and the index of the week it starts in */
    public static array $Months = [];
    public static int $Total = 0;
    /** @var int[] calendar years that have commits */
    public static array $Years = [];
    /** 0 for the last twelve months */
    public static int $Year = 0;
    public static string $Day = '';
    /** @var array<string,int> repository => commits on the chosen day */
    public static array $DayRepositories = [];
    public static int $RepositoryCount = 0;

    public static function Init(): void
    {
        parent::Init();
        self::setMasterPage(MASTERPAGE_USER);
        self::setMetaTitle('Contributions');
    }

    public static function Get(): void
    {
        $account = CurrentUser::Account();
        $perRepository = (new ContributionData(new UserWorkspace($account), $account->Email))->PerRepository();
        $days = ContributionData::Totals($perRepository);

        self::$RepositoryCount = count($perRepository);
        self::$Years = ContributionData::Years($days);

        $today = new DateTimeImmutable('today');
        $year = self::Query('year');
        self::$Year = ctype_digit($year) && in_array((int)$year, self::$Years, true) ? (int)$year : 0;

        if (self::$Year > 0) {
            $from = new DateTimeImmutable(self::$Year . '-01-01');
            $to = new DateTimeImmutable(self::$Year . '-12-31');
        } else {
            $to = $today;
            $from = $today->sub(new DateInterval('P364D'));
        }

        self::$Weeks = ContributionData::Calendar($days, $from, $to);
        foreach (self::$Weeks as $index => $week) {
            foreach ($week as $cell) {
                if ($cell !== null && substr($cell['date'], 8) === '01') {
                    self::$Months[] = [(new DateTimeImmutable($cell['date']))->format('M'), $index];
                    break;
                }
            }
            foreach ($week as $cell) {
                self::$Total += $cell['count'] ?? 0;
            }
        }

        $day = self::Query('day');
        $date = ContributionData::ParseDay($day);
        if ($date && $date >= $from && $date <= $to) {
            self::$Day = $day;
            self::$DayRepositories = ContributionData::ForDay($perRepository, $day);
        }
    }

    private static function Query(string $key): string
    {
        $value = $_GET[$key] ?? '';
        return is_string($value) ? $value : '';
    }
}
