<?php
declare(strict_types=1);
namespace pages\home;

use common\web\Form;
use common\web\Html;
use QuickDRY\Web\Csrf;

?>
<div class="auth-wrap">
    <div class="auth-box">
        <div class="auth-title">localgit</div>
        <div class="card auth-card">
            <h1>Sign in</h1>

            <?php if (home::$Error) { ?>
                <p class="error" role="alert"><?= Html::E(home::$Error) ?></p>
            <?php } ?>

            <form method="post" action="/home">
                <?= Csrf::HiddenInput() ?>

                <div class="mb-3">
                    <label for="email" class="form-label">Email address</label>
                    <input type="email" class="form-control" id="email" name="email" autocomplete="username" required maxlength="254"
                           autocapitalize="off" spellcheck="false" value="<?= Html::E(home::$Email) ?>" <?= home::$Email === '' ? 'autofocus' : '' ?>>
                </div>

                <?= Form::PasswordField('password', 'password', 'Password', 'current-password', null, home::$Email !== '') ?>

                <button type="submit" class="btn btn-block">Sign in</button>
            </form>
        </div>
    </div>
</div>
