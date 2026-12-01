<?php
declare(strict_types=1);
namespace pages\repo\history;

use common\web\Html;

$tab = 'history';
$pickerPage = 'history';
require __DIR__ . '/../_header.php';

if (history::$Problem !== null) { ?>
    <p class="error" role="alert"><?= Html::E(history::$Problem) ?></p>
    <?php return;
}

if (history::$Commit === null) { ?>
    <div class="card"><p>There's no history yet: this repository has no commits.</p></div>
    <?php return;
}

$pageUrl = static fn(int $p) => Html::E(history::Url('history', ['ref' => history::$Ref, 'path' => history::$Path, 'p' => $p]));
?>

<?php if (history::$Path !== '') { ?>
    <p>Changes to <strong><?= Html::E(history::$Path) ?></strong> &middot;
        <a href="<?= Html::E(history::Url('history', ['ref' => history::$Ref])) ?>">show all history</a></p>
<?php } ?>

<div class="panel">
    <div class="panel-head"><span><?= number_format(history::$Total) ?> commit<?= history::$Total === 1 ? '' : 's' ?></span></div>
    <ul class="commits">
        <?php foreach (history::$Commits as $commit) { ?>
            <li>
                <a class="subject" href="<?= Html::E(history::Url('commit', ['hash' => $commit->Hash])) ?>"><?= Html::E($commit->Subject === '' ? '(no message)' : $commit->Subject) ?></a>
                <?php if ($commit->IsMerge()) { ?><span class="badge">merge</span><?php } ?>
                <div class="muted">
                    <?= Html::E($commit->AuthorName) ?> &middot; <?= Html::E(Html::Date($commit->AuthoredAt)) ?> &middot;
                    <span class="mono"><?= Html::E($commit->ShortHash) ?></span> &middot;
                    <a href="<?= Html::E(history::Url('', ['ref' => $commit->Hash])) ?>">browse files</a>
                </div>
            </li>
        <?php }
        if (!history::$Commits) { ?>
            <li class="muted">No commits changed this path.</li>
        <?php } ?>
    </ul>
</div>

<?php if (history::$Pages > 1) { ?>
    <p class="pager">
        <?php if (history::$Page > 1) { ?><a href="<?= $pageUrl(history::$Page - 1) ?>">&larr; Newer</a><?php } ?>
        <span class="muted">Page <?= history::$Page ?> of <?= history::$Pages ?></span>
        <?php if (history::$Page < history::$Pages) { ?><a href="<?= $pageUrl(history::$Page + 1) ?>">Older &rarr;</a><?php } ?>
    </p>
<?php } ?>
