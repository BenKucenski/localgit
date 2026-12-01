<?php
declare(strict_types=1);
namespace pages\repo;

use common\git\GitTreeEntry;
use common\web\Html;

$tab = 'code';
$pickerPage = '';
require __DIR__ . '/_header.php';

if (repo::$Problem !== null) { ?>
    <p class="error" role="alert"><?= Html::E(repo::$Problem) ?></p>
    <?php return;
}

if (repo::$Commit === null) { ?>
    <div class="card">
        <h2>This repository is empty</h2>
        <p>Its files and history will show here after the first commit.</p>
    </div>
    <?php if (repo::$ShowClone) {
        require __DIR__ . '/_clone.php';
    }
    return;
}

if (repo::$ShowClone) {
    require __DIR__ . '/_clone.php';
}

$segments = repo::$Path === '' ? [] : explode('/', repo::$Path);
$link = static fn(string $path) => Html::E(repo::Url('', ['ref' => repo::$Ref, 'path' => $path]));
?>

<?php if ($segments) { ?>
    <p class="crumbs">
        <a href="<?= $link('') ?>"><?= Html::E(repo::$Name) ?></a>
        <?php foreach ($segments as $i => $segment) { ?>
            / <?php if ($i < count($segments) - 1) { ?>
                <a href="<?= $link(implode('/', array_slice($segments, 0, $i + 1))) ?>"><?= Html::E($segment) ?></a>
            <?php } else { ?>
                <strong><?= Html::E($segment) ?></strong>
            <?php }
        } ?>
    </p>
<?php } ?>

<div class="panel">
    <div class="panel-head">
        <?php if (repo::$Latest) { ?>
            <span>
                <a class="mono" href="<?= Html::E(repo::Url('commit', ['hash' => repo::$Latest['hash']])) ?>"><?= Html::E(repo::$Latest['short']) ?></a>
                <?= Html::E(repo::$Latest['subject']) ?>
                <span class="muted">&middot; <?= Html::E(repo::$Latest['author']) ?> &middot; <?= Html::E(Html::Date(repo::$Latest['date'])) ?></span>
            </span>
        <?php } ?>
        <a href="<?= Html::E(repo::Url('history', ['ref' => repo::$Ref, 'path' => repo::$Path])) ?>">
            <?= number_format(repo::$CommitCount) ?> commit<?= repo::$CommitCount === 1 ? '' : 's' ?></a>
    </div>

    <?php if (repo::$Entries !== null) { ?>
        <div class="scroll">
            <table>
                <thead><tr><th>Name</th><th>Last change</th><th>Date</th></tr></thead>
                <tbody>
                <?php if ($segments) { ?>
                    <tr><td><a href="<?= $link(implode('/', array_slice($segments, 0, -1))) ?>">..</a></td><td></td><td></td></tr>
                <?php }
                foreach (repo::$Entries as $entry) {
                    $folder = $entry['type'] === GitTreeEntry::FOLDER; ?>
                    <tr>
                        <td class="name">
                            <span aria-hidden="true"><?= $folder ? '&#128193;' : '&#128196;' ?></span>
                            <?php if ($entry['type'] === GitTreeEntry::SUBMODULE) { ?>
                                <?= Html::E($entry['name']) ?> <span class="muted">(submodule)</span>
                            <?php } else { ?>
                                <a href="<?= $link(ltrim(repo::$Path . '/' . $entry['name'], '/')) ?>"><?= Html::E($entry['name']) . ($folder ? '/' : '') ?></a>
                            <?php } ?>
                        </td>
                        <td>
                            <?php if ($entry['commit']) { ?>
                                <a class="quiet" href="<?= Html::E(repo::Url('commit', ['hash' => $entry['commit']['hash']])) ?>"><?= Html::E($entry['commit']['subject']) ?></a>
                            <?php } ?>
                        </td>
                        <td class="nowrap muted"><?= $entry['commit'] ? Html::E(Html::Date($entry['commit']['date'])) : '' ?></td>
                    </tr>
                <?php }
                if (!repo::$Entries) { ?>
                    <tr><td colspan="3" class="muted">This folder is empty.</td></tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
    <?php } elseif (repo::$File['text'] === null) { ?>
        <p class="pad"><?= Html::E(repo::$File['reason']) ?> <span class="muted">(<?= Html::E(Html::Size(repo::$File['size'])) ?>)</span></p>
    <?php } else {
        $text = repo::$File['text'];
        $lines = $text === '' ? [] : explode("\n", str_ends_with($text, "\n") ? substr($text, 0, -1) : $text); ?>
        <div class="pad muted"><?= number_format(count($lines)) ?> line<?= count($lines) === 1 ? '' : 's' ?> &middot; <?= Html::E(Html::Size(repo::$File['size'])) ?></div>
        <div class="scroll">
            <table class="code">
                <?php foreach ($lines as $i => $line) { ?>
                    <tr id="L<?= $i + 1 ?>"><td class="num"><a href="#L<?= $i + 1 ?>"><?= $i + 1 ?></a></td><td class="line"><?= Html::E(rtrim($line, "\r")) ?></td></tr>
                <?php } ?>
            </table>
        </div>
    <?php } ?>
</div>

<?php if (repo::$Readme !== null && repo::$Readme['text'] !== null) { ?>
    <div class="panel">
        <div class="panel-head"><strong><?= Html::E(repo::$ReadmeName) ?></strong></div>
        <pre class="readme"><?= Html::E(repo::$Readme['text']) ?></pre>
    </div>
<?php } ?>
