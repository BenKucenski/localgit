<?php
declare(strict_types=1);
namespace pages\home;

use QuickDRY\Web\Csrf;

?>
<div class="card narrow">
    <h1>Sign in</h1>

    <?php if (home::$Error) { ?>
        <p class="error" role="alert"><?= htmlspecialchars(home::$Error) ?></p>
    <?php } ?>

    <form method="post" action="/home">
        <?= Csrf::HiddenInput() ?>

        <label for="email">Email</label>
        <input type="email" id="email" name="email" autocomplete="username" required maxlength="254"
               value="<?= htmlspecialchars(home::$Email) ?>" <?= home::$Email === '' ? 'autofocus' : '' ?>>

        <label for="password">Password</label>
        <input type="password" id="password" name="password" autocomplete="current-password" required
               <?= home::$Email === '' ? '' : 'autofocus' ?>>

        <button type="submit">Sign in</button>
    </form>
</div>
