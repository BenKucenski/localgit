<?php
declare(strict_types=1);
namespace pages\repo\commit;

use common\web\Html;

$tab = '';
$pickerPage = null;
require __DIR__ . '/../_header.php';

if (commit::$Problem !== null) { ?>
    <p class="error" role="alert"><?= Html::E(commit::$Problem) ?></p>
    <?php return;
}

$info = commit::$Info;
$statuses = ['A' => 'Added', 'M' => 'Modified', 'D' => 'Deleted', 'R' => 'Renamed', 'C' => 'Copied', 'T' => 'Type changed'];
?>

<div class="panel">
    <div class="pad">
        <h2><?= Html::E($info->Subject === '' ? '(no message)' : $info->Subject) ?></h2>
        <?php if ($info->Body !== '') { ?><pre class="message"><?= Html::E($info->Body) ?></pre><?php } ?>
        <div class="muted">
            <?= Html::E($info->AuthorName) ?> &lt;<?= Html::E($info->AuthorEmail) ?>&gt; &middot; <?= Html::E(Html::Date($info->AuthoredAt)) ?>
        </div>
        <div class="muted mono wrap">commit <?= Html::E($info->Hash) ?></div>
        <div class="muted">
            <?= count($info->Parents) === 0 ? 'First commit' : (count($info->Parents) === 1 ? 'Parent' : 'Parents') ?>
            <?php foreach ($info->Parents as $parent) { ?>
                <a class="mono" href="<?= Html::E(commit::Url('commit', ['hash' => $parent])) ?>"><?= Html::E(substr($parent, 0, 7)) ?></a>
            <?php } ?>
            &middot; <a href="<?= Html::E(commit::Url('', ['ref' => $info->Hash])) ?>">browse files at this commit</a>
        </div>
        <?php if ($info->IsMerge()) { ?>
            <p class="muted">This is a merge. The changes shown are what it brought into the first parent.</p>
        <?php } ?>
    </div>
</div>

<div class="panel">
    <div class="panel-head"><strong><?= number_format(commit::$FileCount) ?> file<?= commit::$FileCount === 1 ? '' : 's' ?> changed</strong></div>
    <ul class="commits">
        <?php foreach (commit::$Files as $file) {
            // a deleted file's history is read from the parent, where it still existed
            $ref = $info->Hash; ?>
            <li class="wrap">
                <span class="badge"><?= Html::E($statuses[$file['status']] ?? $file['status']) ?></span>
                <?php if ($file['originalPath'] !== null) { ?><?= Html::E($file['originalPath']) ?> &rarr; <?php } ?>
                <?php if ($file['status'] === 'D') { ?>
                    <a href="<?= Html::E(commit::Url('history', ['ref' => $ref, 'path' => $file['path']])) ?>"><?= Html::E($file['path']) ?></a>
                <?php } else { ?>
                    <a href="<?= Html::E(commit::Url('', ['ref' => $ref, 'path' => $file['path']])) ?>"><?= Html::E($file['path']) ?></a>
                <?php } ?>
            </li>
        <?php }
        if (commit::$FileCount > count(commit::$Files)) { ?>
            <li class="muted">Only the first <?= commit::MAX_FILES ?> files are listed.</li>
        <?php } ?>
    </ul>
</div>

<?php foreach (commit::$Patch['parts'] as $part) { ?>
    <div class="panel">
        <div class="panel-head"><span class="mono wrap"><?= Html::E($part['title']) ?></span></div>
        <div class="scroll">
            <table class="code diff">
                <?php foreach ($part['lines'] as $line) { ?>
                    <tr class="<?= $line['kind'] ?>"><td class="line"><?= Html::E(rtrim($line['text'], "\r")) ?></td></tr>
                <?php } ?>
            </table>
        </div>
    </div>
<?php }
if (commit::$Patch['truncated']) { ?>
    <p class="error">This commit's diff is too large to show in full.</p>
<?php } ?>
