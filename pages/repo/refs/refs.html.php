<?php
declare(strict_types=1);
namespace pages\repo\refs;

use common\web\Html;

$tab = 'refs';
$pickerPage = null;
require __DIR__ . '/../_header.php';

if (refs::$Problem !== null) { ?>
    <p class="error" role="alert"><?= Html::E(refs::$Problem) ?></p>
    <?php return;
}
?>

<div class="panel">
    <div class="panel-head"><strong>Branches</strong></div>
    <ul class="commits">
        <?php foreach (refs::$Branches as $branch) { ?>
            <li class="wrap">
                <a class="subject" href="<?= Html::E(refs::Url('', ['ref' => $branch->Name])) ?>"><?= Html::E($branch->Name) ?></a>
                <?php if ($branch->IsCurrent) { ?><span class="badge">current</span><?php } ?>
                <div class="muted">
                    <a class="mono" href="<?= Html::E(refs::Url('commit', ['hash' => $branch->Hash])) ?>"><?= Html::E(substr($branch->Hash, 0, 7)) ?></a>
                    <?= Html::E($branch->Subject) ?>
                </div>
            </li>
        <?php }
        if (!refs::$Branches) { ?>
            <li class="muted">No branches yet. The first one appears with the first commit.</li>
        <?php } ?>
    </ul>
</div>

<div class="panel">
    <div class="panel-head"><strong>Tags</strong></div>
    <ul class="commits">
        <?php foreach (refs::$Tags as $tag) {
            // by hash, so a tag still opens when a branch has the same name ?>
            <li class="wrap">
                <a class="subject" href="<?= Html::E(refs::Url('', ['ref' => in_array($tag->Name, refs::$BranchNames, true) ? $tag->Hash : $tag->Name])) ?>"><?= Html::E($tag->Name) ?></a>
                <div class="muted">
                    <span class="mono"><?= Html::E(substr($tag->Hash, 0, 7)) ?></span>
                    <?= Html::E($tag->Subject) ?>
                </div>
            </li>
        <?php }
        if (!refs::$Tags) { ?>
            <li class="muted">No tags.</li>
        <?php } ?>
    </ul>
</div>
