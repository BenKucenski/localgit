<?php
declare(strict_types=1);

// Clone directions for the repository's top page. Open when the repository is empty.

use common\web\Html;
use pages\repo\repo;

$empty = repo::$Commit === null;
$source = repo::$CloneSource;
?>
<details class="panel clone" <?= $empty ? 'open' : '' ?>>
    <summary>Clone this repository</summary>
    <div class="guide pad">
        <?php if ($source === null) { ?>
            <p>Cloning from another computer isn't available yet. To see the directions, open this page in a browser on the computer that runs localgit.</p>
        <?php } else { ?>
            <p>These commands work in PowerShell or Git Bash <strong>on the computer that runs localgit</strong>.
                Cloning from another computer, including over SSH, isn't available yet.</p>

            <h3>1. Clone it</h3>
            <p>Go to the folder where you want your copy. Use a different place from the repository's own folder, shown in this command.</p>
            <pre>git clone "<?= Html::E($source) ?>"</pre>

            <h3>2. Open your copy</h3>
            <pre>cd <?= Html::E(repo::$Name) ?></pre>

            <?php if ($empty) { ?>
                <p class="hint">Git warns that you cloned an empty repository. That's expected.</p>

                <h3>3. Make the first commit</h3>
                <p>Add at least one file to your copy, then run:</p>
                <pre>git add -A
git commit -m "First commit"
git push -u origin HEAD</pre>

                <h3>Or push a project you already have</h3>
                <p>If your project is already a Git repository with commits, skip the steps above and run these in its folder:</p>
                <pre>git remote add localgit "<?= Html::E($source) ?>"
git push -u localgit HEAD</pre>
            <?php } else { ?>
                <h3>3. Work with it</h3>
                <p>Get new commits:</p>
                <pre>git pull</pre>
                <p>Send your changes:</p>
                <pre>git add -A
git commit -m "Describe your change"
git push</pre>
            <?php } ?>

            <p class="hint">A push to the branch that's checked out here also updates the files in the repository's folder.
                Git rejects that push if the folder has uncommitted changes: commit or discard them there first.</p>
        <?php } ?>
    </div>
</details>
