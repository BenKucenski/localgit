<?php
declare(strict_types=1);
namespace pages\keys;

use common\keys\SshKeyStore;
use common\ssh\SshSettings;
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
<?php if (SshSettings::Enabled()) { ?>
    <p class="hint">Use your key to clone, pull and push. <a href="/help#using-ssh">Help</a> shows how to test it. A new key can take a minute to start working.</p>
<?php } else { ?>
    <p class="hint">You can save keys now, but SSH isn't turned on yet. See <a href="/help">Help</a>.</p>
<?php } ?>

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
    <p><strong>Using TortoiseGit?</strong> See <a href="#tortoisegit">Using TortoiseGit</a> below.</p>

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

<div class="card guide" id="tortoisegit">
    <h2>Using TortoiseGit</h2>
    <p>TortoiseGit usually connects with its own SSH program, <strong>TortoiseGitPlink</strong>, which uses PuTTY's key files
        (<code>.ppk</code>). It doesn't look in your <code>.ssh</code> folder, so a key that works from the command line may
        not work in TortoiseGit. Use <strong>one</strong> of these two ways.</p>

    <h3>Option A: create a PuTTY key</h3>
    <p>This keeps TortoiseGit's normal settings.</p>
    <ol>
        <li>Open <strong>PuTTYgen</strong> from the Start menu. It's installed with TortoiseGit.</li>
        <li>Under <strong>Parameters</strong>, choose <strong>EdDSA</strong>, with the curve <strong>Ed25519</strong>.</li>
        <li>Select <strong>Generate</strong>, and move the mouse over the blank area until it finishes.</li>
        <li>Enter a <strong>Key passphrase</strong>, and enter it again to confirm. It protects the key if someone gets a copy of the file.</li>
        <li>Select <strong>Save private key</strong>, and save the <code>.ppk</code> file somewhere only you can read, such as your
            <code>.ssh</code> folder. Give it a new name so you don't replace another key.</li>
        <li>At the top of the window, copy <strong>all the text</strong> in the box labelled
            <strong>"Public key for pasting into OpenSSH authorized_keys file"</strong>. It's one long line, so scroll to be sure
            you have all of it. It starts with <code>ssh-ed25519</code>.</li>
        <li>Paste it into <strong>Public key</strong> in the form above, give it a title, and select <strong>Add key</strong>.</li>
    </ol>
    <p class="error">Don't use PuTTYgen's <strong>Save public key</strong> button for this: it saves a different format that isn't
        accepted here. And never paste the <code>.ppk</code> file: it contains your private key.</p>
    <p class="hint">To see the public key again later, open PuTTYgen, select <strong>Load</strong>, and choose your
        <code>.ppk</code> file.</p>

    <h3>Option B: use the key from the steps above</h3>
    <p>If you already made a key with <code>ssh-keygen</code>, you can have TortoiseGit use ordinary SSH instead. You don't
        need a <code>.ppk</code> file.</p>
    <ol>
        <li>Right-click in File Explorer and choose <strong>TortoiseGit &rarr; Settings &rarr; Network</strong>. On Windows 11
            you may need <strong>Show more options</strong> first.</li>
        <li>Set <strong>SSH client</strong> to this, then select <strong>OK</strong>:
            <pre>C:\Program Files\Git\usr\bin\ssh.exe</pre></li>
        <li>When cloning, leave <strong>Load Putty Key</strong> unchecked.</li>
    </ol>
    <p class="hint">This setting applies to all your repositories in TortoiseGit. If others use PuTTY keys, they'll stop
        working unless you also set up keys for them with ordinary SSH. If your command line uses Windows' SSH program and the
        path above doesn't work, try <code>C:\Windows\System32\OpenSSH\ssh.exe</code>.</p>
    <?php if (SshSettings::ViaCloudflare()) { ?>
        <p class="error">This server is reached through a Cloudflare Tunnel, so TortoiseGit has to use <strong>option B</strong>
            with <code>C:\Windows\System32\OpenSSH\ssh.exe</code>, which reads your SSH config file. Install cloudflared and add the
            config entry first: see <a href="/help#cloudflare-client">Help</a>. TortoiseGitPlink can't do this.</p>
    <?php } ?>
    <h3>Clone with TortoiseGit</h3>
    <?php if (!SshSettings::Enabled()) { ?>
        <p class="error">SSH isn't turned on yet, so cloning over SSH won't work until it is. See <a href="/help">Help</a>.</p>
    <?php } ?>
    <ol>
        <li>Right-click the folder where you want your copy and choose <strong>Git Clone</strong>.</li>
        <li>For <strong>URL</strong>, enter your repository's address, replacing <code>RepositoryName</code>:
            <pre><?= Html::E(SshSettings::Enabled() ? SshSettings::CloneUrl('RepositoryName') : SshSettings::User() . '@localhost:RepositoryName') ?></pre></li>
        <li><strong>With option A:</strong> check <strong>Load Putty Key</strong> and choose your <code>.ppk</code> file.
            <strong>With option B:</strong> leave it unchecked.</li>
        <li>Select <strong>OK</strong>. Enter your key's passphrase if asked. With option A, PuTTY's key agent
            (<strong>Pageant</strong>) holds the key while it's running.</li>
    </ol>
    <p>The first time, you're asked whether to trust the server's key. Compare the fingerprint shown with the one from whoever
        runs the server, and accept only if they match.</p>

    <h3>If a copy you already have can't connect</h3>
    <p>With option A, open <strong>TortoiseGit &rarr; Settings &rarr; Git &rarr; Remote</strong> in that folder, select the
        remote (usually <code>origin</code>), choose your <code>.ppk</code> file under <strong>Putty Key</strong>, and save it.
        With option B, that field isn't used.</p>
</div>
