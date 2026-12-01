<?php
declare(strict_types=1);
namespace pages\contributions;

use common\web\Html;

$url = static fn(int $year, string $day = ''): string => '/contributions' . ($year > 0 || $day !== '' ? '?' : '')
    . implode('&', array_filter([$year > 0 ? 'year=' . $year : '', $day !== '' ? 'day=' . $day : '']));
$plural = static fn(int $n, string $word): string => number_format($n) . ' ' . $word . ($n === 1 ? '' : 's');
$repositories = static fn(int $n): string => $n === 1 ? '1 repository' : number_format($n) . ' repositories';
?>
<h1>Contributions</h1>
<p class="hint">Commits written with your account's email address, in <?= $repositories(contributions::$RepositoryCount) ?> with commits,
    on any branch, counted once on the day they were made.</p>

<div class="contrib-layout">
    <div class="card contrib-main">
        <h2><?= $plural(contributions::$Total, 'contribution') ?> <?= contributions::$Year > 0 ? 'in ' . contributions::$Year : 'in the last year' ?></h2>

        <div class="contrib-scroll">
            <div class="contrib" role="group" aria-label="Commits per day">
                <div class="contrib-months" style="--weeks: <?= count(contributions::$Weeks) ?>">
                    <?php foreach (contributions::$Months as [$label, $index]) { ?>
                        <span style="grid-column: <?= $index + 1 ?>"><?= Html::E($label) ?></span>
                    <?php } ?>
                </div>
                <div class="contrib-weekdays" aria-hidden="true"><span></span><span>Mon</span><span></span><span>Wed</span><span></span><span>Fri</span><span></span></div>
                <div class="contrib-grid" style="--weeks: <?= count(contributions::$Weeks) ?>">
                    <?php foreach (contributions::$Weeks as $week) { ?>
                        <?php foreach ($week as $cell) { ?>
                            <?php if ($cell === null) { ?>
                                <span class="contrib-cell blank"></span>
                            <?php } else { ?>
                                <a class="contrib-cell level-<?= $cell['level'] ?><?= $cell['date'] === contributions::$Day ? ' selected' : '' ?>"
                                   href="<?= Html::E($url(contributions::$Year, $cell['date'])) ?>"
                                   title="<?= Html::E($plural($cell['count'], 'commit') . ' on ' . $cell['date']) ?>"
                                   aria-label="<?= Html::E($plural($cell['count'], 'commit') . ' on ' . $cell['date']) ?>"></a>
                            <?php } ?>
                        <?php } ?>
                    <?php } ?>
                </div>
            </div>
        </div>

        <div class="contrib-legend" aria-hidden="true">
            Less <span class="contrib-cell level-0"></span><span class="contrib-cell level-1"></span><span class="contrib-cell level-2"></span><span class="contrib-cell level-3"></span><span class="contrib-cell level-4"></span> More
        </div>
    </div>

    <?php if (contributions::$Years) { ?>
        <nav class="contrib-years" aria-label="Year">
            <a href="<?= Html::E($url(0)) ?>" class="<?= contributions::$Year === 0 ? 'active' : '' ?>">Last year</a>
            <?php foreach (contributions::$Years as $year) { ?>
                <a href="<?= Html::E($url($year)) ?>" class="<?= contributions::$Year === $year ? 'active' : '' ?>"><?= $year ?></a>
            <?php } ?>
        </nav>
    <?php } ?>
</div>

<?php if (contributions::$Day !== '') { ?>
    <div class="card">
        <h2><?= Html::E(date('F j, Y', (int)strtotime(contributions::$Day))) ?></h2>
        <?php if (!contributions::$DayRepositories) { ?>
            <p class="hint">No commits on this day.</p>
        <?php } else { ?>
            <?php $all = array_sum(contributions::$DayRepositories); $most = max(contributions::$DayRepositories); ?>
            <p><strong><?= $plural($all, 'commit') ?></strong> in <?= $repositories(count(contributions::$DayRepositories)) ?></p>
            <ul class="list contrib-day">
                <?php foreach (contributions::$DayRepositories as $name => $count) { ?>
                    <li>
                        <a href="/repo/history?name=<?= Html::E(rawurlencode((string)$name)) ?>"><?= Html::E((string)$name) ?></a>
                        <span class="hint"><?= $plural($count, 'commit') ?></span>
                        <span class="contrib-bar-track"><span class="contrib-bar" style="width: <?= max(4, (int)round(100 * $count / $most)) ?>%"></span></span>
                    </li>
                <?php } ?>
            </ul>
        <?php } ?>
    </div>
<?php } elseif (contributions::$Total === 0) { ?>
    <div class="card"><p class="hint">Nothing to show yet. Commits you push to your repositories, written with the email address you sign in with, appear here.</p></div>
<?php } else { ?>
    <p class="hint">Select a day to see which repositories it was in.</p>
<?php } ?>
