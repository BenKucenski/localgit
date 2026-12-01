<?php
declare(strict_types=1);
namespace pages\password;

use common\users\UserAccount;
use common\web\Form;
use common\web\Html;
use QuickDRY\Web\Csrf;

?>
<div class="page-title"><h1>Change password</h1></div>

<?php if (password::$Error) { ?>
    <p class="error" role="alert"><?= Html::E(password::$Error) ?></p>
<?php } ?>

<?php if (password::$Forced) { ?>
    <p class="notice" role="status"><strong>Choose a password of your own to continue.</strong> The one you just used was given to you by
        whoever made your account, so it may be known to them. You can use the rest of the site after you've changed it.</p>
<?php } ?>

<div class="card narrow-card">
    <form method="post" action="/password">
        <?= Csrf::HiddenInput() ?>
        <?= Form::PasswordField('current_password', 'current_password', password::$Forced ? 'Current password (the one you were given)' : 'Current password', 'current-password', null, true) ?>
        <?= Form::PasswordField('new_password', 'new_password', 'New password', 'new-password', 'At least ' . UserAccount::PASSWORD_MIN_LENGTH . ' characters. A long phrase is better than a short complicated one.') ?>
        <?= Form::PasswordField('confirm_password', 'confirm_password', 'Confirm new password', 'new-password') ?>
        <div class="form-actions">
            <button type="submit" class="btn">Change password</button>
            <?php if (!password::$Forced) { ?><a class="btn btn-secondary" href="/dashboard">Cancel</a><?php } ?>
        </div>
    </form>
    <?php if (!password::$Forced) { ?>
        <p class="form-text">Changing your password signs you out everywhere else you're signed in. Your SSH keys aren't affected.</p>
    <?php } ?>
</div>
