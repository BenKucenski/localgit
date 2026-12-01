<?php
declare(strict_types=1);

namespace common\repos;

use DateInterval;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;

/**
 * Commits per day across a person's repositories, for a contribution calendar like GitHub's.
 *
 * A commit counts when its author email is the account's email (case ignored), on any branch,
 * once however many branches it's on. The day is the commit's own date in the author's time zone.
 * Nothing here is a pull request or an issue: this server has neither.
 *
 * What's worked out for a repository is cached by a fingerprint of its branches and tags, so a
 * repository is only read again after something was pushed to it.
 */
final class Contributions
{
    /** @param string $email the account's email: only commits written by this address count */
    public function __construct(private readonly UserWorkspace $workspace, private readonly string $email)
    {
    }

    /**
     * @return array<string,array<string,int>> repository name => date (Y-m-d) => number of commits
     */
    public function PerRepository(): array
    {
        $result = [];
        $email = strtolower(trim($this->email));
        foreach ($this->workspace->Names() as $name) {
            try {
                $repo = $this->workspace->Open($name);
            } catch (InvalidArgumentException|RuntimeException $e) {
                error_log('Contributions skipped a repository: ' . $e->getMessage());
                continue;
            }
            if (!$repo->HasCommits()) {
                continue;
            }

            $cache = new JsonCache(UserWorkspace::HashFor($this->email) . '/' . strtolower($name));
            $days = $cache->Remember(['contributions', $email, $this->Fingerprint($repo)], function () use ($repo, $email) {
                $counts = [];
                $log = $repo->Run(['log', '--all', '--format=%ae%x09%ad', '--date=short'], check: false);
                foreach ($log->Lines() as $line) {
                    [$author, $day] = array_pad(explode("\t", $line, 2), 2, '');
                    if (strtolower(trim($author)) === $email && preg_match('/^\d{4}-\d{2}-\d{2}\z/', $day)) {
                        $counts[$day] = ($counts[$day] ?? 0) + 1;
                    }
                }
                ksort($counts);
                return $counts === [] ? new \stdClass() : $counts;
            });
            // an empty result is stored as an object; either way it comes back as an array
            $days = (array)$days;
            if ($days) {
                $result[$name] = array_map('intval', $days);
            }
        }

        return $result;
    }

    /** What every commit in the repository depends on: its branches and tags and where they point */
    private function Fingerprint(\common\git\GitRepository $repo): string
    {
        return hash('sha256', $repo->Run(['for-each-ref', '--format=%(objectname) %(refname)'], check: false)->Output);
    }

    /**
     * @param array<string,array<string,int>> $perRepository
     * @return array<string,int> date => commits across all repositories
     */
    public static function Totals(array $perRepository): array
    {
        $days = [];
        foreach ($perRepository as $counts) {
            foreach ($counts as $day => $count) {
                $days[$day] = ($days[$day] ?? 0) + $count;
            }
        }
        ksort($days);
        return $days;
    }

    /**
     * Calendar years that have commits, newest first.
     *
     * @param array<string,int> $days
     * @return int[]
     */
    public static function Years(array $days): array
    {
        $years = [];
        foreach (array_keys($days) as $day) {
            $years[(int)substr((string)$day, 0, 4)] = true;
        }
        $years = array_keys($years);
        rsort($years);
        return $years;
    }

    /**
     * Repositories that had commits on a day, busiest first.
     *
     * @param array<string,array<string,int>> $perRepository
     * @return array<string,int> repository name => commits that day
     */
    public static function ForDay(array $perRepository, string $day): array
    {
        $found = [];
        foreach ($perRepository as $name => $counts) {
            if (!empty($counts[$day])) {
                $found[$name] = $counts[$day];
            }
        }
        arsort($found);
        return $found;
    }

    /** @return DateTimeImmutable|null null when it isn't a real date in Y-m-d form */
    public static function ParseDay(string $day): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day);
        $errors = DateTimeImmutable::getLastErrors();
        if (!$date || ($errors && ($errors['warning_count'] || $errors['error_count'])) || $date->format('Y-m-d') !== $day) {
            return null;
        }
        return $date;
    }

    /**
     * Weeks of days, Sunday first, from the Sunday on or before $from to the Saturday on or after $to.
     * Days outside the range are null so the grid stays rectangular.
     *
     * @param array<string,int> $days date => commits
     * @return array<int,array<int,array{date:string,count:int,level:int}|null>> weeks, each with 7 entries
     */
    public static function Calendar(array $days, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $from = $from->setTime(0, 0);
        $to = $to->setTime(0, 0);
        if ($to < $from) {
            return [];
        }

        $max = 0;
        for ($d = $from; $d <= $to; $d = $d->add(new DateInterval('P1D'))) {
            $max = max($max, $days[$d->format('Y-m-d')] ?? 0);
        }

        $weeks = [];
        $d = $from->sub(new DateInterval('P' . (int)$from->format('w') . 'D'));
        $last = $to->add(new DateInterval('P' . (6 - (int)$to->format('w')) . 'D'));
        while ($d <= $last) {
            $week = [];
            for ($i = 0; $i < 7; $i++, $d = $d->add(new DateInterval('P1D'))) {
                if ($d < $from || $d > $to) {
                    $week[] = null;
                    continue;
                }
                $count = $days[$d->format('Y-m-d')] ?? 0;
                $week[] = ['date' => $d->format('Y-m-d'), 'count' => $count, 'level' => self::Level($count, $max)];
            }
            $weeks[] = $week;
        }

        return $weeks;
    }

    /** 0 for no commits, then 1 to 4 in quarters of the busiest day shown */
    public static function Level(int $count, int $max): int
    {
        if ($count <= 0 || $max <= 0) {
            return 0;
        }
        return min(4, max(1, (int)ceil(4 * $count / $max)));
    }
}
