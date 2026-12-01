<?php
declare(strict_types=1);
namespace pages\keys;

use common\keys\SshKeyStore;
use common\web\Html;
use QuickDRY\Web\Csrf;

?>
<h1>SSH keys</h1>

<?php if (keys::$Notice) { ?>
    <p class="notice" role="status"><?= Html::E(keys::$Notice) ?></p>
<?php } ?>
<?php if (keys::$Error) { ?>
    <p class="error" role="alert"><?= Html::E(keys::$Error) ?></p>
<?php } ?>

<p>Add the <strong>public</strong> half of a key pair here. The private half stays on your computer.</p>
<p class="hint">You can save keys now, but connecting to your repositories over SSH isn't available yet.</p>

<?php if (keys::$Keys !== null) { ?>
    <div class="panel">
        <div class="panel-head"><strong>Your keys</strong></div>
        <ul class="commits">
            <?php foreach (keys::$Keys as $key) { ?>
                <li>
                    <div class="subject"><?= Html::E($key['title']) ?></div>
                    <div class="mono wrap muted"><?= Html::E($key['fingerprint']) ?></div>
                    <div class="muted"><?= Html::E($key['type']) ?> &middot; added <?= Html::E(Html::Date($key['created_at'])) ?> UTC</div>
                    <details class="confirm">
                        <summary>Delete</summary>
                        <form method="post" action="/keys">
                            <?= Csrf::HiddenInput() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= Html::E($key['id']) ?>">
                            <span>Delete this key? This can't be undone.</span>
                            <button type="submit" class="danger">Delete key</button>
                        </form>
                    </details>
                </li>
            <?php }
            if (!keys::$Keys) { ?>
                <li class="muted">You haven't added any keys yet.</li>
            <?php } ?>
        </ul>
    </div>
<?php } ?>

<div class="card">
    <h2>Add a key</h2>
    <form method="post" action="/keys">
        <?= Csrf::HiddenInput() ?>
        <input type="hidden" name="action" value="add">

        <label for="title">Title</label>
        <input type="text" id="title" name="title" maxlength="<?= SshKeyStore::TITLE_MAX_LENGTH ?>" autocomplete="off"
               placeholder="For example, Work laptop" value="<?= Html::E(keys::$Title) ?>">
        <p class="hint">Leave blank to use the comment at the end of the key.</p>

        <label for="public_key">Public key</label>
        <textarea id="public_key" name="public_key" rows="5" required spellcheck="false" autocomplete="off"
                  placeholder="Starts with ssh-ed25519, ecdsa-sha2- or ssh-rsa"><?= "\n" . Html::E(keys::$PublicKey) ?></textarea>
        <p><button type="submit">Add key</button></p>
    </form>
</div>

<div class="card guide">
    <h2>How to generate a key</h2>
    <p>On the computer you'll connect from, open a terminal. On Windows, use PowerShell or Git Bash (included with Git for Windows).</p>

    <h3>1. Check for an existing key</h3>
    <pre>ls ~/.ssh</pre>
    <p>If you see <code>id_ed25519.pub</code>, you already have a key and can skip to step 3.</p>

    <h3>2. Generate a new key</h3>
    <pre>ssh-keygen -t ed25519 -C "<?= Html::E(keys::$CommentEmail) ?>"</pre>
    <ul>
        <li>Press Enter to accept the suggested file location.</li>
        <li>If it asks to overwrite a file, answer <code>n</code>. Overwriting destroys the old key, and anything that uses it stops working.</li>
        <li>Enter a passphrase when asked. It protects the key if someone gets a copy of the file. Nothing shows as you type.</li>
    </ul>
    <p class="hint">Only if a system you use can't handle Ed25519 keys, use <code>ssh-keygen -t rsa -b 4096</code> instead.
        Its files are named <code>id_rsa</code> rather than <code>id_ed25519</code>.</p>

    <h3>3. Copy the public key</h3>
    <p>Windows PowerShell:</p>
    <pre>Get-Content $HOME\.ssh\id_ed25519.pub | Set-Clipboard</pre>
    <p>Git Bash on Windows:</p>
    <pre>clip &lt; ~/.ssh/id_ed25519.pub</pre>
    <p>macOS:</p>
    <pre>pbcopy &lt; ~/.ssh/id_ed25519.pub</pre>
    <p>Linux (prints the key so you can select and copy it):</p>
    <pre>cat ~/.ssh/id_ed25519.pub</pre>

    <h3>4. Add it above</h3>
    <p>Paste into <strong>Public key</strong>, give it a title, and select <strong>Add key</strong>.</p>
    <p class="error">Only ever copy the file ending in <code>.pub</code>. The file without it is your private key: don't paste, send or upload it anywhere.</p>

    <h3>Check that you added the right key</h3>
    <pre>ssh-keygen -lf ~/.ssh/id_ed25519.pub</pre>
    <p>The part starting with <code>SHA256:</code> should match the fingerprint listed under your key.</p>
</div>
