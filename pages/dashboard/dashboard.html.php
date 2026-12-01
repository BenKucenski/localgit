<?php
declare(strict_types=1);
namespace pages\dashboard;

use common\repos\UserWorkspace;
use QuickDRY\Web\Csrf;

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

<div class="card">
    <h2>Your repositories</h2>
    <?php if (!dashboard::$Repositories) { ?>
        <p class="hint">You don't have any repositories yet.</p>
    <?php } else { ?>
        <ul class="list">
            <?php foreach (dashboard::$Repositories as $repository) { ?>
                <li><a href="/repo?name=<?= htmlspecialchars(rawurlencode($repository)) ?>"><?= htmlspecialchars($repository) ?></a></li>
            <?php } ?>
        </ul>
    <?php } ?>
</div>
