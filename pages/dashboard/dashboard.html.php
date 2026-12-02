<?php
declare(strict_types=1);
namespace pages\dashboard;

use common\repos\RepoFolders;
use common\repos\UserWorkspace;
use QuickDRY\Web\Csrf;

$e = static fn(string $value): string => htmlspecialchars($value);

// One repository: draggable, with when it last changed. The select does the same job as dragging,
// for the keyboard and for browsers without the script.
$row = static function (string $repository, string $current) use ($e): void {
    $time = dashboard::$Modified[$repository] ?? null;
    ?>
    <li class="repo-row" draggable="true" data-repo="<?= $e($repository) ?>">
        <a class="repo-name" href="/repo?name=<?= $e(rawurlencode($repository)) ?>"><?= $e($repository) ?></a>
        <?php if ($time !== null) { ?>
            <time class="repo-when hint" datetime="<?= gmdate('c', $time) ?>" data-ts="<?= $time ?>"><?= gmdate('Y-m-d H:i', $time) ?> UTC</time>
        <?php } else { ?>
            <span class="repo-when hint">No commits yet</span>
        <?php } ?>
        <?php if (dashboard::$Folders) { ?>
            <form method="post" action="/dashboard" class="repo-move">
                <?= Csrf::HiddenInput() ?>
                <input type="hidden" name="action" value="move">
                <input type="hidden" name="repository" value="<?= $e($repository) ?>">
                <select name="folder" aria-label="Folder for <?= $e($repository) ?>" data-submit-on-change>
                    <option value="">No folder</option>
                    <?php foreach (array_keys(dashboard::$Folders) as $folder) { ?>
                        <option value="<?= $e($folder) ?>" <?= $folder === $current ? 'selected' : '' ?>><?= $e($folder) ?></option>
                    <?php } ?>
                </select>
                <noscript><button type="submit" class="btn-secondary">Move</button></noscript>
            </form>
        <?php } ?>
    </li>
    <?php
};
?>
<h1>Dashboard</h1>

<?php if (dashboard::$Notice) { ?>
    <p class="notice" role="status"><?= htmlspecialchars(dashboard::$Notice) ?></p>
<?php } ?>
<?php if (dashboard::$Error) { ?>
    <p class="error" role="alert"><?= htmlspecialchars(dashboard::$Error) ?></p>
<?php } ?>

<div class="card">
    <h2>New repository</h2>
    <form method="post" action="/dashboard" class="row">
        <?= Csrf::HiddenInput() ?>
        <input type="text" id="name" name="name" aria-label="Repository name" placeholder="Repository name"
               required maxlength="<?= UserWorkspace::NAME_MAX_LENGTH ?>" autocomplete="off" spellcheck="false"
               value="<?= htmlspecialchars(dashboard::$Name) ?>">
        <button type="submit">Create</button>
    </form>
    <p class="hint">Letters, numbers, dots, dashes and underscores.</p>
</div>

<div class="card" id="repositories">
    <h2>Your repositories</h2>
    <?php if (!dashboard::$Repositories) { ?>
        <p class="hint">You don't have any repositories yet.</p>
    <?php } else { ?>
        <p class="hint">Drag a repository onto a folder to sort it. Folders only organize this list: clone addresses don't change.</p>

        <?php foreach (dashboard::$Folders as $folder => $repositories) { ?>
            <details class="folder drop-zone" open data-folder="<?= $e((string)$folder) ?>">
                <summary>
                    <span class="folder-name"><?= $e((string)$folder) ?></span>
                    <span class="badge"><?= count($repositories) ?></span>
                </summary>
                <ul class="list">
                    <?php foreach ($repositories as $repository) { $row($repository, (string)$folder); } ?>
                    <?php if (!$repositories) { ?><li class="hint folder-empty">Drop repositories here.</li><?php } ?>
                </ul>
                <div class="folder-tools">
                    <details class="confirm">
                        <summary>Rename</summary>
                        <form method="post" action="/dashboard">
                            <?= Csrf::HiddenInput() ?>
                            <input type="hidden" name="action" value="rename_folder">
                            <input type="hidden" name="folder" value="<?= $e((string)$folder) ?>">
                            <input type="text" name="new_name" aria-label="New folder name" value="<?= $e((string)$folder) ?>"
                                   required maxlength="<?= RepoFolders::NAME_MAX_LENGTH ?>" autocomplete="off">
                            <button type="submit" class="btn-secondary">Rename</button>
                        </form>
                    </details>
                    <details class="confirm">
                        <summary>Delete folder</summary>
                        <form method="post" action="/dashboard">
                            <?= Csrf::HiddenInput() ?>
                            <input type="hidden" name="action" value="delete_folder">
                            <input type="hidden" name="folder" value="<?= $e((string)$folder) ?>">
                            <span>The repositories in it aren't deleted: they go back to the top level.</span>
                            <button type="submit" class="danger">Delete folder</button>
                        </form>
                    </details>
                </div>
            </details>
        <?php } ?>

        <div class="drop-zone loose" data-folder="">
            <?php if (dashboard::$Folders) { ?><h3>Not in a folder</h3><?php } ?>
            <ul class="list">
                <?php foreach (dashboard::$Loose as $repository) { $row($repository, ''); } ?>
                <?php if (!dashboard::$Loose) { ?><li class="hint folder-empty">Drop repositories here to take them out of a folder.</li><?php } ?>
            </ul>
        </div>
    <?php } ?>

    <form method="post" action="/dashboard" class="row new-folder">
        <?= Csrf::HiddenInput() ?>
        <input type="hidden" name="action" value="create_folder">
        <input type="text" name="folder" aria-label="Folder name" placeholder="New folder name"
               required maxlength="<?= RepoFolders::NAME_MAX_LENGTH ?>" autocomplete="off">
        <button type="submit" class="btn-secondary">Add folder</button>
    </form>
</div>
