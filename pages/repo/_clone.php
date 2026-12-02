<?php
declare(strict_types=1);

// Clone directions for the repository's top page. Open when the repository is empty.
// SSH is used when it's set up (SSH_HOST); the folder path works only on this computer.

use common\ssh\SshSettings;
use common\web\Html;
use pages\repo\repo;

$empty = repo::$Commit === null;
$ssh = SshSettings::Enabled() ? SshSettings::CloneUrl(repo::$Name) : null;
$folder = repo::$CloneSource;
$source = $ssh ?? $folder;
// an SSH address needs no quotes; a folder path may have spaces
$argument = $ssh ?? '"' . $folder . '"';
?>
<details class="panel clone" <?= $empty ? 'open' : '' ?>>
    <summary>Clone this repository</summary>
    <div class="guide pad">
        <?php if ($source === null) { ?>
            <p>Cloning isn't available yet, because SSH isn't set up. See <a href="/help">Help</a>.</p>
        <?php } else { ?>
            <?php if ($ssh !== null) { ?>
                <p>These commands connect over SSH, using your key. First <a href="/keys">add your SSH key</a>;
                    <a href="/help#using-ssh">Help</a> shows how to test it.
                    <?php if (SshSettings::ViaCloudflare()) { ?>
                        This server is reached through a Cloudflare Tunnel, so you also need <code>cloudflared</code> installed:
                        <a href="/help#cloudflare-client">see Help</a>.
                    <?php } ?></p>
            <?php } else { ?>
                <p>These commands work in PowerShell or Git Bash <strong>on the computer that runs localgit</strong>.
                    Cloning from another computer isn't available until <a href="/help">SSH is set up</a>.</p>
            <?php } ?>

            <h3>1. Clone it</h3>
            <p>Go to the folder where you want your copy.</p>
            <pre>git clone <?= Html::E($argument) ?></pre>

            <h3>2. Open your copy</h3>
            <pre>cd <?= Html::E(repo::$Name) ?></pre>

            <?php if ($empty) { ?>
                <p class="hint">Git warns that you cloned an empty repository. That's expected.</p>

                <h3>3. Make the first commit</h3>
                <p>Add at least one file to your copy, then run:</p>
                <pre>git add -A
git commit -m "First commit"
git push -u origin HEAD</pre>
            <?php } else { ?>
                <h3>3. Work with it</h3>
                <p>Get new commits:</p>
                <pre>git pull</pre>
                <p>Send your changes:</p>
                <pre>git add -A
git commit -m "Describe your change"
git push</pre>
            <?php } ?>

            <h3><?= $empty ? 'Or push a project you already have' : 'Move an existing project here' ?></h3>
            <p>If your project is already a Git repository with commits<?= $empty ? ', skip the steps above and' : ' somewhere else, you can' ?> run these in its folder:</p>
            <pre>git remote add localgit <?= Html::E($argument) ?>

git push -u localgit HEAD</pre>
            <?php if (!$empty) { ?>
                <p class="hint">Git rejects the push if its history doesn't match what's already here.
                    To point a copy that you cloned from somewhere else at this server instead, run
                    <code>git remote set-url origin <?= Html::E($argument) ?></code></p>
            <?php } ?>

            <?php if ($ssh !== null && $folder !== null) { ?>
                <p class="hint">On the computer that runs localgit you can also clone from the folder, without SSH:
                    <code>git clone "<?= Html::E($folder) ?>"</code></p>
            <?php } ?>
            <p class="hint">A push to the branch that's checked out on the server also updates the files in the repository's folder there.
                Git rejects that push if the folder has uncommitted changes.</p>
        <?php } ?>
    </div>
</details>
