<?php
declare(strict_types=1);
namespace pages\help;

use common\ssh\SshSettings;
use common\web\Html;

$setup = help::$Setup;
$enabled = SshSettings::Enabled();
$host = SshSettings::Host() ?: 'localhost';
$viaCloudflare = SshSettings::ViaCloudflare();
// the address to give users: the one already set, else a suggestion based on this website's own address
$sshAddress = SshSettings::Enabled() && $viaCloudflare ? SshSettings::Host() : SshSettings::SuggestedPublicHost((string)($_SERVER['HTTP_HOST'] ?? ''));$q = static fn(string $value) => Html::E(help::Quote($value));
?>
<h1>Help</h1>

<div class="card guide">
    <h2>Contents</h2>
    <ul>
        <li><a href="#using-ssh">Using SSH to clone, pull and push</a></li>
        <li><a href="#server-setup">Setting up the SSH server on Windows</a></li>
        <li><a href="#cloudflare">Reaching SSH through a Cloudflare Tunnel</a></li>
        <li><a href="#network">Allowing other computers to connect</a></li>
        <li><a href="#git-password">Changing the git account's password</a></li>
        <li><a href="#troubleshooting">Troubleshooting</a></li>
        <li><a href="#remove">Turning SSH off and removing it</a></li>
    </ul>
</div>

<div class="card guide" id="using-ssh">
    <h2>Using SSH to clone, pull and push</h2>
    <?php if (!$enabled) { ?>
        <p class="error">SSH isn't turned on yet. Ask whoever runs this server, who can follow the
            <a href="#server-setup">server setup directions</a> below.</p>
    <?php } ?>
    <?php if ($viaCloudflare) { ?>
        <p class="notice">This server's SSH is reached through a Cloudflare Tunnel. <strong>Before step 1</strong>, install
            Cloudflare's <code>cloudflared</code> tool and add the SSH config entry in
            <a href="#cloudflare-client">Cloudflare Tunnel, for everyone connecting</a>.</p>
    <?php } ?>

    <h3>1. Create a key and add it</h3>
    <p>Follow the directions on the <a href="/keys">SSH keys</a> page.
        A new key can take about a minute to start working. A deleted key stops working immediately.</p>

    <h3>2. Test the connection</h3>
    <pre><?= Html::E(SshSettings::TestCommand()) ?></pre>
    <p>The first time, SSH shows the server's fingerprint and asks whether to continue. Compare it with the one from whoever
        runs the server, and answer <code>yes</code> only if they match. A working key answers
        <code>Hi &lt;your email&gt;! Your key works.</code></p>

    <h3>3. Clone a repository</h3>
    <pre>git clone <?= Html::E($enabled ? SshSettings::CloneUrl('RepositoryName') : SshSettings::User() . '@' . $host . ':RepositoryName') ?></pre>
    <p>Each repository's page has its exact address. You can only reach your own repositories. After cloning, use
        <code>git pull</code> and <code>git push</code> as usual. Create new repositories on the <a href="/dashboard">dashboard</a>;
        pushing doesn't create them.</p>
</div>


<div class="card guide" id="server-setup">
    <h2>Setting up the SSH server on Windows</h2>
    <p>This sets up Windows' own OpenSSH server so that, at first, only this computer can connect. Get that working before
        <a href="#network">allowing other computers</a>. These steps <strong>change this computer's security settings</strong>:
        they install a service, add a Windows account and change folder permissions. Read each step before running it.</p>
    <p>How it fits together:</p>
    <ul>
        <li>Everyone connects as one limited Windows account, <code><?= Html::E(SshSettings::User()) ?></code>. Their key says who they are.</li>
        <li>A key can't open a command prompt. It can only run <code>tasks/git_shell.php</code>, which allows clone, fetch, pull and push on its owner's repositories.</li>
        <li>A scheduled task, running as that account, copies the saved keys into the SSH server's key list every minute.</li>
    </ul>
    <?php if (SshSettings::User() !== 'git') { ?>
        <p class="error">These steps create an account called "git". Your SSH_USER setting differs: use your name wherever the commands say git.</p>
    <?php } ?>

    <?php if (help::$IsServerAdmin) { ?>
        <p class="notice">You're signed in as this server's administrator (<code>SERVER_ADMIN_EMAIL</code>), so these directions
            have this server's real folders and names filled in. You can copy and paste each block as it is. Other users see
            placeholders.</p>
    <?php } elseif (!help::$RealValues) { ?>
        <p class="error">The folders and names in these directions are <strong>placeholders</strong>, because this page doesn't
            reveal this server's real ones. Replace each with the real value wherever you see one
            (<code>C:\path\to\...</code> or <code>your-application-pool-name</code>).
            To have them filled in, set <code>SERVER_ADMIN_EMAIL</code> in <code>env.local.php</code> to the email of
            your localgit account, then sign in with that account.</p>
    <?php } ?>

    <h3>Step 1. Open PowerShell as administrator</h3>
    <p>Right-click <strong>Start</strong> and choose <strong>Terminal (Admin)</strong>. Use a Windows PowerShell tab. Then set these
        values, which the later steps use. <strong>If you close the window, run this block again.</strong></p>
    <pre>$app  = <?= $q($setup['app']) ?>

$data = <?= $q($setup['data']) ?>

$php  = <?= $q($setup['php']) ?>

$ssh  = <?= $q($setup['ssh']) ?>

$me   = [System.Security.Principal.WindowsIdentity]::GetCurrent().Name<?php if ($setup['appPool'] !== null) { ?>

$pool = <?= $q($setup['appPool']) ?><?php } ?></pre>
    <p><code>$me</code> is your own account, the one running this window.
        <?php if ($setup['appPool'] !== null) { ?>
            <code>$pool</code> is the account IIS runs this website as. <strong>It needs its own permissions in step 4</strong>,
            or the website stops loading.
        <?php } else { ?>
            This page isn't being served by IIS. If you use IIS, open this page through IIS before continuing, so that it shows
            the extra commands IIS needs. Without them IIS can't read the website after step 4.
        <?php } ?></p>

    <h3>Step 2. Install the OpenSSH server</h3>
    <pre>Add-WindowsCapability -Online -Name OpenSSH.Server~~~~0.0.1.0</pre>
    <p>Installing can add a firewall rule that lets other computers connect. Turn it off for now:</p>
    <pre>Disable-NetFirewallRule -Name 'OpenSSH-Server-In-TCP' -ErrorAction SilentlyContinue</pre>

    <h3>Step 3. Create the git account</h3>
    <p>Choose a long, random password and keep it in your password manager. You'll type it again in step 7.
        Nobody uses it to connect over SSH.</p>
    <pre>$password = Read-Host -AsSecureString 'Password for the new git account'
New-LocalUser -Name 'git' -Password $password -PasswordNeverExpires -UserMayNotChangePassword -Description 'localgit SSH'
Add-LocalGroupMember -SID 'S-1-5-32-545' -Member 'git'</pre>
    <p>That adds it to the ordinary <strong>Users</strong> group. Never make it an administrator. If PowerShell says an account
        called git already exists, stop and find out what uses it before going on.</p>

    <h3>Step 4. Restrict the folders</h3>
    <p class="error">Don't skip this. Folders created directly under C:\ can usually be changed by every account on the computer.
        Without this step, the git account (or any other account) could change the code that the website runs.</p>
    <p>First save the current permissions, so you can look back at them:</p>
    <pre>icacls $app /save "$env:USERPROFILE\localgit-permissions-app.txt" /t /q
icacls $data /save "$env:USERPROFILE\localgit-permissions-data.txt" /t /q</pre>
    <p>Each command may say <strong>"Successfully processed 0 files"</strong> even though it saved the permissions.
        Check the files instead. Both should have been written just now, with a size above zero:</p>
    <pre>Get-Item "$env:USERPROFILE\localgit-permissions-*.txt" | Select-Object Name, Length, LastWriteTime</pre>
    <p>Create the folders:</p>
    <pre>New-Item -ItemType Directory -Force -Path "$data\users", "$data\keys", "$data\logs", "$data\tmp", $ssh | Out-Null</pre>
    <p>Give access to Windows itself, administrators, the website's account and git, and to no one else.
        (<code>*S-1-5-18</code> is SYSTEM and <code>*S-1-5-32-544</code> is Administrators.)</p>
    <pre># the app: git may only read it
icacls $app /inheritance:r /grant:r '*S-1-5-18:(OI)(CI)F' '*S-1-5-32-544:(OI)(CI)F' "${me}:(OI)(CI)F" 'git:(OI)(CI)RX'
# the data: git must change repositories when someone pushes
icacls $data /inheritance:r /grant:r '*S-1-5-18:(OI)(CI)F' '*S-1-5-32-544:(OI)(CI)F' "${me}:(OI)(CI)F" 'git:(OI)(CI)M'
# accounts and keys: git may only read them
icacls "$data\users" /inheritance:r /grant:r '*S-1-5-18:(OI)(CI)F' '*S-1-5-32-544:(OI)(CI)F' "${me}:(OI)(CI)F" 'git:(OI)(CI)RX'
icacls "$data\keys" /inheritance:r /grant:r '*S-1-5-18:(OI)(CI)F' '*S-1-5-32-544:(OI)(CI)F' "${me}:(OI)(CI)F" 'git:(OI)(CI)RX'
# the SSH server's key list: only git writes it
icacls $ssh /inheritance:r /grant:r '*S-1-5-18:(OI)(CI)F' '*S-1-5-32-544:(OI)(CI)F' 'git:(OI)(CI)M'</pre>
    <?php if ($setup['appPool'] !== null) { ?>
        <h3 id="iis-access">Step 4, for IIS: give the website its access back</h3>
        <p>Run these right away. The website may read the app but not change it, and may change the data it creates. That includes
            the accounts folder, because people change their own passwords on the website. (Accounts are still only
            <em>created</em> from the command line.)</p>
        <pre># IIS: read the app
icacls $app /grant "${pool}:(OI)(CI)RX"
# IIS: repositories, cache, logs and keys
icacls $data /grant "${pool}:(OI)(CI)M"
icacls "$data\keys" /grant "${pool}:(OI)(CI)M"
# IIS: accounts (people change their own password on the website)
icacls "$data\users" /grant "${pool}:(OI)(CI)M"</pre>
        <p class="hint">If you set this up before passwords could be changed on the website, the website only has read access to the
            accounts. Run just the last line again, and the Change Password page will work.</p>
        <p>Then reload a page of the website. If it answers with a <strong>401</strong> error instead, IIS is using its default
            anonymous account: follow <a href="#iis-anonymous">step 9</a> and choose <strong>Application pool identity</strong>.</p>
    <?php } ?>
    <p>Check the result. You shouldn't see <strong>Authenticated Users</strong> or <strong>Everyone</strong>:</p>
    <pre>icacls $app; icacls $data; icacls "$data\users"; icacls $ssh</pre>
    <p class="hint">Permissions that were added to a folder by hand aren't removed by these commands. If any other account is listed,
        remove it with <code>icacls &lt;folder&gt; /remove &lt;account&gt;</code>. PHP and Git must be installed where ordinary users
        can run them, such as C:\Program Files.</p>

    <h3>Step 5. Turn SSH on in localgit</h3>
    <p>This adds <code>SSH_HOST</code> to <code>env.local.php</code>, the file for settings that belong to this server and aren't
        kept in Git. It's the name people connect to, here <code><?= Html::E($host) ?></code>: use the server's name on your
        network, or the address you give out for SSH, and change it later by editing that file. The command does nothing if
        the setting is already there. It leaves <code>SSH_USER</code>, <code>SSH_PORT</code> and <code>SSH_FOLDER</code> at their
        defaults.</p>
    <pre>$local = "$app\env.local.php"
if (Select-String -Path $local -Pattern 'SSH_HOST' -Quiet) {
    'SSH_HOST is already set in env.local.php. Edit it there if it needs to change.'
} else {
    Add-Content -Path $local -Encoding ascii -Value @'

const SSH_HOST = <?= Html::E(help::Quote($host)) ?>;
'@
    'Added SSH_HOST.'
}</pre>
    <p class="hint">If the SSH server's key list isn't in the default folder, also set <code>SSH_FOLDER</code> in that file (see
        <code>env.local.php.example</code>). If your SSH server listens on another port, set <code>SSH_PORT</code> there too.</p>

    <h3>Step 6. Configure the SSH server</h3>
    <p>Start it once so Windows creates its settings file and server keys, then stop it:</p>
    <pre>Start-Service sshd
Stop-Service sshd
Copy-Item "$env:ProgramData\ssh\sshd_config" "$env:ProgramData\ssh\sshd_config.before-localgit"</pre>
    <p class="hint">If you already used this SSH server for something else, stop here: the next command replaces its settings, and
        only the git account will be able to sign in.</p>
    <p>Replace the settings. Copy and run the whole block:</p>
    <pre>@"
# localgit. The original file is sshd_config.before-localgit.
Port <?= SshSettings::Port() ?>

# this computer only, for now
ListenAddress 127.0.0.1
ListenAddress ::1

# keys only, and only the git account
AllowUsers git
PubkeyAuthentication yes
PasswordAuthentication no
KbdInteractiveAuthentication no
PermitEmptyPasswords no
AuthorizedKeysFile $($ssh -replace '\\','/')/authorized_keys

AllowTcpForwarding no
AllowAgentForwarding no
PermitTTY no
"@ | Set-Content -Encoding ascii "$env:ProgramData\ssh\sshd_config"</pre>
    <p>Check the settings. No output means they're valid:</p>
    <pre>&amp; "$env:SystemRoot\System32\OpenSSH\sshd.exe" -t</pre>
    <p>Then start it, and have it start with Windows:</p>
    <pre>Set-Service sshd -StartupType Automatic
Start-Service sshd</pre>
    <p>Confirm it's listening only on this computer. The only addresses should be <code>127.0.0.1</code> and <code>::1</code>:</p>
    <pre>Get-NetTCPConnection -LocalPort <?= SshSettings::Port() ?> -State Listen | Select-Object LocalAddress, LocalPort</pre>

    <h3>Step 7. Create the key sync task</h3>
    <p><strong>First, allow the git account to run background tasks.</strong> A new account may lack the Windows right
        "Log on as a batch job", and then the task never runs. Windows Home has no settings screen for it, so these commands add
        it using Windows' own security functions. They give this one right to this one account and change nothing else.
        It doesn't make git an administrator. In your administrator window, paste this whole block, which only defines the helper:</p>
    <pre>$code = @'
using System;
using System.ComponentModel;
using System.Runtime.InteropServices;
using System.Security.Principal;

public static class LocalGitRight {
    [StructLayout(LayoutKind.Sequential)]
    struct UnicodeString { public ushort Length; public ushort MaximumLength; public IntPtr Buffer; }

    [StructLayout(LayoutKind.Sequential)]
    struct ObjectAttributes { public int Length; public IntPtr RootDirectory; public IntPtr ObjectName; public int Attributes; public IntPtr SecurityDescriptor; public IntPtr SecurityQualityOfService; }

    [DllImport("advapi32.dll")] static extern uint LsaOpenPolicy(IntPtr system, ref ObjectAttributes attributes, int access, out IntPtr policy);
    [DllImport("advapi32.dll")] static extern uint LsaAddAccountRights(IntPtr policy, byte[] sid, UnicodeString[] rights, int count);
    [DllImport("advapi32.dll")] static extern int LsaNtStatusToWinError(uint status);
    [DllImport("advapi32.dll")] static extern uint LsaClose(IntPtr policy);

    static void Check(uint status) {
        if (status != 0) { throw new Win32Exception(LsaNtStatusToWinError(status)); }
    }

    public static void AllowBatchLogon(SecurityIdentifier account) {
        byte[] sid = new byte[account.BinaryLength];
        account.GetBinaryForm(sid, 0);
        ObjectAttributes attributes = new ObjectAttributes();
        IntPtr policy;
        // 0x800: look up accounts. 0x10: create the account's entry if it has no rights yet.
        Check(LsaOpenPolicy(IntPtr.Zero, ref attributes, 0x810, out policy));
        string name = "SeBatchLogonRight";
        UnicodeString[] right = new UnicodeString[1];
        right[0].Buffer = Marshal.StringToHGlobalUni(name);
        right[0].Length = (ushort)(name.Length * 2);
        right[0].MaximumLength = (ushort)(name.Length * 2 + 2);
        try {
            Check(LsaAddAccountRights(policy, sid, right, 1));
        } finally {
            Marshal.FreeHGlobal(right[0].Buffer);
            LsaClose(policy);
        }
    }
}
'@
Add-Type -TypeDefinition $code</pre>
    <p>Then give the right to the git account. No output means it worked:</p>
    <pre>[LocalGitRight]::AllowBatchLogon((Get-LocalUser -Name 'git').SID)</pre>
    <p><strong>Now create the task.</strong> A window asks for the git account's password. Windows Task Scheduler stores it so the task can run.</p>
    <pre>$login = Get-Credential -UserName "$env:COMPUTERNAME\git" -Message 'Password for the git account'
$action = New-ScheduledTaskAction -Execute $php -Argument "`"$app\tasks\sync_ssh_keys.php`""
$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date) -RepetitionInterval (New-TimeSpan -Minutes 1)
# without these, Windows won't run the task on battery power
$settings = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable
Register-ScheduledTask -TaskName 'localgit SSH keys' -Action $action -Trigger $trigger -Settings $settings -User $login.UserName -Password $login.GetNetworkCredential().Password</pre>
    <p>Run it now and check it. <code>LastTaskResult</code> should be <code>0</code> (<code>267009</code> means it's still running, so check again):</p>
    <pre>Start-ScheduledTask -TaskName 'localgit SSH keys'
Start-Sleep -Seconds 5
Get-ScheduledTaskInfo -TaskName 'localgit SSH keys' | Select-Object LastRunTime, LastTaskResult
Get-Content "$ssh\authorized_keys"</pre>
    <p>The file has one line for each saved key. Don't run the sync script yourself against this folder: the SSH server ignores
        a key list that the wrong account owns.</p>

    <h3>Step 8. Test it</h3>
    <p>Get the server's fingerprint, to compare when SSH asks:</p>
    <pre>ssh-keygen -lf "$env:ProgramData\ssh\ssh_host_ed25519_key.pub"</pre>
    <p>Then open an <strong>ordinary</strong> (not administrator) terminal as yourself, and test your key:</p>
    <pre><?= Html::E(SshSettings::TestCommand()) ?></pre>
    <p>When that greets you, <a href="#using-ssh">clone a repository</a>. Make a commit and push it to check both directions.</p>

    <h3 id="iis-anonymous">Step 9. If you use IIS: let visitors in without a Windows sign-in</h3>
    <p>Do this once everything above works, and again if you ever recreate the website in IIS. Step 4 removed the broad permissions that
        let IIS's default anonymous account read the website. IIS then refuses every visitor with an <strong>empty 401
        error</strong>, which through a tunnel looks like Cloudflare blocking you. The fix is to have IIS read the website as its
        own application pool identity, the account that step 4 gave access to.</p>
    <ol>
        <li>Open <strong>IIS Manager</strong>. In <strong>Connections</strong>, expand <strong>Sites</strong> and select this website.</li>
        <li>Double-click <strong>Authentication</strong>.</li>
        <li>Select <strong>Anonymous Authentication</strong>. Its status must be <strong>Enabled</strong>; if it says Disabled, choose
            <strong>Enable</strong> in the <strong>Actions</strong> pane on the right. Leave <strong>ASP.NET Impersonation</strong> disabled.</li>
        <li>With it selected, choose <strong>Edit&hellip;</strong> in the <strong>Actions</strong> pane. In <strong>Edit Anonymous
            Authentication Credentials</strong>, select <strong>Application pool identity</strong> (not <strong>Specific user</strong>)
            and select <strong>OK</strong>.</li>
        <li>Check that the website uses the application pool you gave access to in step 4. Select the website, choose <strong>Basic
            Settings&hellip;</strong> in the <strong>Actions</strong> pane, and compare <strong>Application pool</strong> with
            <code>$pool</code>. A site created or renamed in IIS usually gets a pool of its own, named after the site: if
            it's different, run the IIS commands in step 4 again with the new pool's name
            (<code>IIS APPPOOL\</code> followed by the pool's name).</li>
        <li>Reload the website. You don't need to restart IIS.</li>
    </ol>
    <p class="hint">Administrators can list each site's pool and folder in an administrator PowerShell window with
        <code>Import-Module WebAdministration; Get-Website | Select-Object Name, State, PhysicalPath, ApplicationPool</code>.
        The website's folder should be this app's <code>public</code> folder.</p>
</div>

<div class="card guide" id="cloudflare">
    <h2>Reaching SSH through a Cloudflare Tunnel</h2>
    <p>If this website is already published with a Cloudflare Tunnel, SSH can use the same tunnel, with <strong>no router
        changes</strong>, and without revealing this computer's home address. The SSH server keeps accepting only connections from this
        computer (step 6), because the tunnel's connector, <code>cloudflared</code>, connects to it locally. The cost is that
        everyone who connects also installs <code>cloudflared</code>.</p>
    <p>This follows Cloudflare's guide,
        <a href="https://developers.cloudflare.com/cloudflare-one/networks/connectors/cloudflare-tunnel/use-cases/ssh/ssh-cloudflared-authentication/">Connect to SSH with client-side cloudflared</a>.
        Its menus change from time to time, so check it if a name below doesn't match what you see.</p>
    <p class="hint">The tunnel's connector has to run on the same computer as the SSH server. If it runs somewhere else, use this
        computer's address instead of <code>localhost</code> in administrator step 1, and make the SSH server listen on that address.</p>

    <h3 id="cloudflare-admin">For the server administrator, step 1. Add an SSH address to the tunnel</h3>
    <p>In the Cloudflare dashboard, open <strong>Zero Trust</strong> (also called <strong>Cloudflare One</strong>), then
        <strong>Networks &rarr; Tunnels</strong>. Select the tunnel that serves this website and add a <strong>published
        application route</strong> (older dashboards call it a <strong>public hostname</strong>) with these values:</p>
    <ul>
        <li><strong>Hostname:</strong> <code><?= Html::E($sshAddress) ?></code>. Any name works, but it must differ from the website's.
            This is the address people will use for SSH. Cloudflare creates its DNS record.</li>
        <li><strong>Service type:</strong> <code>SSH</code></li>
        <li><strong>URL:</strong> <code>localhost:22</code></li>
    </ul>
    <p class="hint">If you manage the tunnel with a configuration file instead, the matching entry is
        <code>hostname: <?= Html::E($sshAddress) ?></code> with <code>service: ssh://localhost:22</code>.</p>

    <h3>For the server administrator, step 2. Limit who can reach it (strongly recommended)</h3>
    <p>Without this, anyone who learns the address can reach the SSH server's login. They'd still need a registered key, but
        it's one more thing exposed to the whole internet. In Zero Trust, open <strong>Access</strong> (or <strong>Access
        controls</strong>) &rarr; <strong>Applications</strong>, add a <strong>self-hosted</strong> application for that same
        hostname, and add a policy that allows only the email addresses of your users. People then sign in with Cloudflare in a
        browser when they connect.</p>

    <h3>For the server administrator, step 3. Tell localgit</h3>
    <p>This sets <code>SSH_HOST</code> to the SSH address and turns on <code>SSH_CLOUDFLARE</code> in
        <code>env.local.php</code>, so repository pages show the right clone address and this page tells users what to install.
        It replaces any existing <code>const SSH_HOST</code> and <code>const SSH_CLOUDFLARE</code> lines, so change the address in
        the first line if yours differs. Use the <code>$app</code> value from <a href="#server-setup">step 1</a>:</p>
    <pre>$address = <?= $q($sshAddress) ?>

$local = "$app\env.local.php"
$text = [IO.File]::ReadAllText($local)
$text = [regex]::Replace($text, '(?m)^[ \t]*const (SSH_HOST|SSH_CLOUDFLARE)\b.*\r?\n?', '')
$text = $text.TrimEnd() + "`r`n`r`nconst SSH_HOST = '$address';`r`nconst SSH_CLOUDFLARE = true;`r`n"
[IO.File]::WriteAllText($local, $text, (New-Object System.Text.UTF8Encoding($false)))
Select-String -Path $local -Pattern 'SSH_'</pre>
    <p class="hint">That file must stay plain text without a byte order mark: a stray one at the start would break every page,
        which is why this uses .NET to write it. If you set these constants with <code>define()</code> instead of
        <code>const</code>, edit the file by hand.</p>

    <h3 id="cloudflare-client">For everyone connecting, step 1. Install cloudflared</h3>
    <p>On the computer you'll connect from. Windows, in PowerShell:</p>
    <pre>winget install --id Cloudflare.cloudflared</pre>
    <p>macOS: <code>brew install cloudflared</code>. Linux: see Cloudflare's downloads for your system. Then open a <strong>new</strong>
        terminal and check it's found:</p>
    <pre>cloudflared --version</pre>

    <h3>For everyone connecting, step 2. Add the SSH config entry</h3>
    <p>Create the file if it doesn't exist, and open it:</p>
    <pre>if (-not (Test-Path "$HOME\.ssh\config")) { New-Item -Force -ItemType File "$HOME\.ssh\config" | Out-Null }
notepad "$HOME\.ssh\config"</pre>
    <p>Add this at the end (on macOS and Linux the file is <code>~/.ssh/config</code>):</p>
    <pre><?= Html::E(SshSettings::ClientConfig($sshAddress)) ?></pre>
    <p class="hint">If SSH says it can't run <code>cloudflared</code>, give the full path instead:
        <code>where.exe cloudflared</code> shows it. Put it in quotes if it contains spaces.</p>

    <h3>For everyone connecting, step 3. Test it</h3>
    <pre>ssh -T git@<?= Html::E($sshAddress) ?></pre>
    <p>If an access policy is set up (administrator step 2), a browser window opens the first time, and again when the sign-in
        expires, so you can sign in with Cloudflare. SSH also asks you to confirm the server's fingerprint once: compare it with the
        one from whoever runs the server (<a href="#using-ssh">Using SSH</a>, step 2). A working key then greets you.</p>

    <h3>For everyone connecting, step 4. Make Git use it</h3>
    <p>Git for Windows comes with its own SSH program, which may not start Windows programs such as cloudflared the same way. Tell
        Git to use the SSH program built into Windows, which reads the same config file:</p>
    <pre>git config --global core.sshCommand "C:/Windows/System32/OpenSSH/ssh.exe"</pre>
    <p>In TortoiseGit, use this same program as the <strong>SSH client</strong> (the "Option B" steps on the
        <a href="/keys#tortoisegit">SSH keys</a> page), not TortoiseGitPlink, which doesn't read the SSH config file. Then clone as
        usual:</p>
    <pre>git clone <?= Html::E(SshSettings::User() . '@' . $sshAddress . ':RepositoryName') ?></pre>
    <p class="hint">If Git seems to hang, a browser sign-in may be waiting behind it. Sign in ahead of time with
        <code>cloudflared access login https://<?= Html::E($sshAddress) ?></code>, then try again.</p>

    <p class="hint">What you can't see: the SSH server and <code>ssh.log</code> record every connection as coming from this
        computer, because the tunnel connects locally. Cloudflare's own logs show where people really connected from. These
        directions haven't been tried against a real Cloudflare account, so check them against Cloudflare's guide.</p>
</div>

<div class="card guide" id="network">
    <h2>Allowing other computers to connect</h2>
    <p class="error">Do this only after everything works on this computer. Other devices on your network will be able to try to connect.
        Don't forward the SSH port on your router, which would open it to the whole internet. To reach SSH from outside without
        router changes, use <a href="#cloudflare">a Cloudflare Tunnel</a> instead.</p>
    <p>In an administrator PowerShell window, remove the two "this computer only" lines and restart:</p>
    <pre>$config = "$env:ProgramData\ssh\sshd_config"
(Get-Content $config) | Where-Object { $_ -notmatch '^ListenAddress ' } | Set-Content -Encoding ascii $config
Restart-Service sshd</pre>
    <p>Allow connections only from your local network, and only while Windows treats the network as private:</p>
    <pre>if (-not (Get-NetFirewallRule -Name 'OpenSSH-Server-In-TCP' -ErrorAction SilentlyContinue)) {
    New-NetFirewallRule -Name 'OpenSSH-Server-In-TCP' -DisplayName 'OpenSSH Server (localgit)' -Direction Inbound -Protocol TCP -LocalPort <?= SshSettings::Port() ?> -Action Allow
}
Set-NetFirewallRule -Name 'OpenSSH-Server-In-TCP' -Profile Private -RemoteAddress LocalSubnet -Enabled True</pre>
    <p>Other firewall rules for this port still apply, so check there are none. Then change <code>SSH_HOST</code> in
        <code>env.php</code> to the name other computers use for this one, usually the output of <code>hostname</code>.</p>
    <p class="hint">SSH encrypts Git traffic. It doesn't encrypt this website. Before anyone signs in to the website from another
        computer, put it behind HTTPS; until then, add their keys from this computer or don't open the website to the network.</p>
</div>

<div class="card guide" id="git-password">
    <h2>Changing the git account's password</h2>
    <p>Use these steps to change the password, or to set a new one if you've forgotten it. You don't need the old one.
        The key sync task stores its own copy of the password, so <strong>update both</strong>. Otherwise new keys stop reaching
        the SSH server. SSH users aren't affected: they sign in with their keys, not this password.</p>
    <p class="hint">Windows warns that resetting an account's password, rather than changing it while signed in as that account,
        can lose its saved passwords and encrypted files. localgit doesn't keep any in the git account. If you've used the account
        for something else, check that first.</p>

    <h3>1. Set the new password</h3>
    <p>Create a long, random password and save it in your password manager first. Then open <strong>Terminal (Admin)</strong>,
        use a Windows PowerShell tab, and run these. Paste or type the new password when asked:</p>
    <pre>$password = Read-Host -AsSecureString 'New password for the git account'
Set-LocalUser -Name 'git' -Password $password</pre>
    <p>If this shows an error, such as the password not meeting Windows' rules, run both lines again before going on.</p>

    <h3>2. Update the key sync task</h3>
    <p>In the same window, give the task the same password. If you haven't created the task yet
        (<a href="#server-setup">setup step 7</a>), skip this and the next step.</p>
    <pre>$login = New-Object System.Management.Automation.PSCredential("$env:COMPUTERNAME\git", $password)
Set-ScheduledTask -TaskName 'localgit SSH keys' -User $login.UserName -Password $login.GetNetworkCredential().Password</pre>

    <h3>3. Check that the task works</h3>
    <pre>Start-ScheduledTask -TaskName 'localgit SSH keys'
Start-Sleep -Seconds 5
Get-ScheduledTaskInfo -TaskName 'localgit SSH keys' | Select-Object LastRunTime, LastTaskResult</pre>
    <p><code>LastRunTime</code> should be just now and <code>LastTaskResult</code> should be <code>0</code>
        (<code>267009</code> means it's still running, so run the last line again). If it fails, repeat steps 1 and 2
        in one window so both get the same password, and see <a href="#troubleshooting">Troubleshooting</a>.</p>
    <p>When you're done, remove the password from the window's memory:</p>
    <pre>Remove-Variable password, login -ErrorAction SilentlyContinue</pre>
</div>

<div class="card guide" id="troubleshooting">
    <h2>Troubleshooting</h2>
    <h3>Where to look</h3>
    <p>What localgit allowed or refused:</p>
    <pre>Get-Content "$data\logs\ssh.log" -Tail 20</pre>
    <p>What the SSH server saw (administrator window):</p>
    <pre>Get-WinEvent -LogName 'OpenSSH/Operational' -MaxEvents 30 | Format-List TimeCreated, Message</pre>
    <p>What your SSH client tried:</p>
    <pre><?= Html::E(preg_replace('/^ssh /', 'ssh -v ', SshSettings::TestCommand())) ?></pre>

    <h3>Common problems</h3>
    <ul>
        <li><strong>"Your password couldn't be saved" on the Change Password page:</strong> the website can read the accounts folder
            but not write to it. In an administrator window, set the values from <a href="#server-setup">step 1</a> and run the
            last IIS command in step 4 (the one for <code>$data\users</code>). The reason is also in PHP's error log.</li>
        <li><strong>An empty 401 error from the website, or from your Cloudflare address:</strong> IIS isn't letting anonymous
            visitors read the website. Follow <a href="#iis-anonymous">step 9</a>: Authentication &rarr; Anonymous Authentication
            &rarr; <strong>Application pool identity</strong>. To see IIS's own reason, look in its log
            (<code>C:\inetpub\logs\LogFiles</code>, administrator window): the numbers after <code>401</code> are the sub-status
            and Windows error. Sub-status <code>3</code> with error <code>5</code> means a folder permission (step 4 and its IIS
            commands, for the account the site really uses); <code>2</code> means anonymous access is disabled or misconfigured
            (step 9). Cloudflare's own error pages and <code>Server: cloudflare</code> alone don't tell you which side sent it.</li>
        <li><strong>IIS error 500.19, "insufficient permissions" on web.config:</strong> step 4 removed the website's access.
            In an administrator window, set the values from <a href="#server-setup">step 1</a> and run the IIS commands in step 4.
            If this page won't load, the account is <code>IIS APPPOOL\</code> followed by the application pool's name, which is
            shown in IIS Manager.</li>
        <li><strong>Permission denied (publickey):</strong> wait a minute after adding a key. Check that the task's result is 0, that your
            key is in <code>authorized_keys</code>, and that the fingerprint from <code>ssh-keygen -lf</code> matches the SSH keys page.</li>
        <li><strong>The task never runs (<code>LastTaskResult</code> stays <code>267011</code>), or fails with
            <code>2147943785</code> or a "logon type" message:</strong> the git account needs the "Log on as a batch job" right.
            Run the first two blocks of <a href="#server-setup">step 7</a>, then start the task again.
            Don't switch the task to SYSTEM or an administrator: that would run the app's code with full control of the computer.
            To see why a task failed, turn on task history with
            <code>wevtutil set-log Microsoft-Windows-TaskScheduler/Operational /enabled:true</code>, run the task, and look in
            that log.</li>
        <li><strong>"Bad owner or permissions" in the SSH log:</strong> delete <code>authorized_keys</code> from an administrator window,
            repeat the <code>icacls $ssh</code> command in step 4, and run the task again.</li>
        <li><strong>Git on the command line works, but TortoiseGit can't connect:</strong> TortoiseGit normally uses its own SSH
            program, TortoiseGitPlink. It reads PuTTY <code>.ppk</code> keys, not your <code>ssh-keygen</code> key, and it ignores
            the SSH config file, which is where the <code>cloudflared</code> entry for a
            <a href="#cloudflare-client">Cloudflare Tunnel</a> lives. Tell TortoiseGit to use Windows' own SSH instead:
            right-click in File Explorer, choose <strong>TortoiseGit &rarr; Settings &rarr; Network</strong>, and set
            <strong>SSH client</strong> to <code>C:\Windows\System32\OpenSSH\ssh.exe</code>. When cloning, leave
            <strong>Load Putty Key</strong> unchecked. This applies to all your TortoiseGit repositories, so any that use PuTTY
            keys stop working until you switch back. The steps are also on the <a href="/keys#tortoisegit">SSH keys</a> page.</li>
        <li><strong>Push refused, "Cannot create the branch ... already exists":</strong> a branch with the same name but different
            capital letters is already in the repository (for example <code>Feature</code> and <code>feature</code>). Push to the existing
            branch, or choose a different name.</li>
        <li><strong>"This key is no longer active":</strong> the key or its account was deleted. Add the key again.</li>
        <li><strong>"Repository not found":</strong> check the spelling. You can only reach your own repositories.</li>
        <li><strong>"Something went wrong on the server":</strong> see <code>ssh.log</code>. Check the git account's access from step 4.</li>
        <li><strong>Push rejected, "unstaged changes" or "uncommitted":</strong> the repository's folder on the server has edits. Commit or discard them there.</li>
    </ul>
</div>

<div class="card guide" id="remove">
    <h2>Turning SSH off and removing it</h2>
    <p>To turn it off without removing anything, in an administrator window:</p>
    <pre>Stop-Service sshd
Set-Service sshd -StartupType Disabled
Disable-ScheduledTask -TaskName 'localgit SSH keys'</pre>
    <p>Set <code>SSH_HOST</code> to <code>''</code> in <code>env.php</code>. To remove it completely:</p>
    <pre>Unregister-ScheduledTask -TaskName 'localgit SSH keys' -Confirm:$false
Remove-WindowsCapability -Online -Name OpenSSH.Server~~~~0.0.1.0
Disable-NetFirewallRule -Name 'OpenSSH-Server-In-TCP' -ErrorAction SilentlyContinue
Remove-LocalUser -Name 'git'
Remove-Item -Recurse $ssh</pre>
    <p>Keeping the tighter folder permissions from step 4 is safest. To go back to the permissions inherited from the parent folders:</p>
    <pre>icacls $app /inheritance:e
icacls $data /inheritance:e
icacls "$data\users" /inheritance:e
icacls "$data\keys" /inheritance:e</pre>
</div>
