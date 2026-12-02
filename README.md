# localgit

A [QuickDRY9](https://github.com/BenKucenski/QuickDRY9) application for working with local Git repositories through Git for Windows.

## Setup

Needs PHP 8.4+, Composer and Git for Windows (developed against Git 2.45).

```
composer install
composer test
php -S localhost:8000 -t public public/index.php
```

The website is the **`public/`** folder only: point IIS or Apache at it. (`index.php` in the project folder only keeps a site that still points there working.)

Settings that belong to one server, and anything secret, go in `env.local.php`, which Git ignores. Copy `env.local.php.example` to start. `env.php` loads it first and defines its own defaults only for settings that aren't already set, so `env.local.php` can override `SSH_HOST`, `SHOW_LOCAL_DETAILS` and the other optional ones.

`DATA_FOLDER` (in `env.local.php`) must be an existing, writable folder outside the project.
`git.exe` is found automatically; set `GIT_BINARY` to override.

## Putting it on the internet

A tunnel (such as Cloudflare Tunnel) connects from this computer, so no public IP address is needed, but its visitors look local. Check all of these first:

1. **Point the web server at `public/`.** In IIS Manager: select the site, **Basic Settings**, and set **Physical path** to the project's `public` folder. The application pool needs read access to the whole project, not only `public`. Until you do this, the project folder's own `web.config` (not in Git) must send every request to the app:

   ```xml
   <rule name="localgit everything to the app" stopProcessing="true"><match url=".*" /><action type="Rewrite" url="index.php" /></rule>
   ```
2. In `env.php`, keep `SHOW_ERRORS = 0` and `SHOW_LOCAL_DETAILS = false`. (`SHOW_NOTICES` must stay defined: QuickDRY crashes without it when errors are off.)
3. Keep `<httpErrors errorMode="Custom" ...>` in `web.config`. IIS's default shows detailed errors to "local" requests, which includes everything from a tunnel.
4. Serve the site only over HTTPS (for example, Cloudflare's **Always Use HTTPS**). The tunnel must send `X-Forwarded-Proto: https`, which marks the sign-in cookie secure and turns on HSTS.
5. The tunnel should send the visitor's address (`CF-Connecting-IP` or `X-Forwarded-For`). Without it, every visitor shares one address for sign-in rate limits.
6. The only protection on sign-in is the password and rate limits. Consider an access gate in front, such as Cloudflare Access.

### Local details

`SHOW_LOCAL_DETAILS = true` shows folder paths, your account name and the SSH server setup steps, only to requests that come straight from this computer. A request with any proxy or tunnel header is refused whatever address it claims, but a tunnel that adds no headers can't be told apart, so leave it `false` on a public site.

## User accounts

There is no web registration. Create accounts from the command line:

```
php tasks/create_user.php
```

It asks for an email address and a first password to give the person (8 characters or more, hidden as you type). Each account is a JSON file in `DATA_FOLDER/users/`, named with a SHA-256 hash of the email and holding the email, a password hash, the creation time and `"reset_password": true`. The password itself is never stored. An existing account is never overwritten; to reset one, delete its file and run the task again, which sets the flag again.

**Changing passwords.** While `reset_password` is true, the person can use only the Change Password page (and sign out) until they choose their own password; that clears the flag. Anyone can change their password later on `/password`, which needs the current one, signs them out everywhere else, and is rate limited. Accounts made before the flag existed are not forced to change. Because the website now writes account files, its account needs **modify** access to `DATA_FOLDER/users` (see step 4 of the Help page for IIS).

## Signing in

The home page (`/home`) is the sign-in form; signing in goes to `/dashboard`.

- A page is signed-in only when it uses `MASTERPAGE_USER` (set in its `Init()`). Signed-out visitors are sent to the sign-in form. The check runs after `Init()`, so don't change data there, and a page without that master page is public.
- Every form needs `Csrf::HiddenInput()`.
- The pages look like the Publisher Studio site (navy top bar, collapsible side menu, light cards) but use no files from other sites: the styles are in `masterpages/theme.css` and the few behaviours in `masterpages/app.js`, both put inside each page. Password boxes use `common\web\Form::PasswordField()`, which has a button that shows what's typed (hidden when JavaScript is off).
- After 5 failed attempts for one email, or 20 from one address, sign-in pauses for up to 15 minutes.
- Deleting an account, or recreating it with a new password, ends its sessions.
- Over plain HTTP the password isn't encrypted in transit. Keep the site on `localhost`, or put it behind HTTPS.
- `models\CurrentUser::ID()` is the signed-in email address, or null.

## SSH access

The **Help** page (`/help`) walks through setting up Windows' OpenSSH server and connecting to it. The server setup steps are visible to every signed-in user, with placeholders for this server's folders and account names. Set `SERVER_ADMIN_EMAIL` in `env.local.php` to the email of your localgit account, and signing in as that account fills in the real values, so every command can be pasted as it is, even through a tunnel. (`SHOW_LOCAL_DETAILS`, see above, does the same for any signed-in user on a direct request from the server computer.) SSH settings such as `SSH_HOST` go in `env.local.php`. SSH is off until `SSH_HOST` is set in `env.php`.

- Everyone connects as one limited account (`git`). Each line of `authorized_keys` is `restrict` plus a forced command, `tasks/git_shell.php <user hash> <key id>`, which allows only `git-upload-pack` and `git-receive-pack` on that user's repositories, opened through `UserWorkspace`. It checks on every connection that the key and account still exist.
- `tasks/sync_ssh_keys.php` writes `authorized_keys`; a scheduled task runs it as the `git` account every minute.
- The shell trusts just the requested repository (`safe.directory`), because the web server's account owns it. Git only honours that setting from a config file, so each connection writes a one-line temporary file and points `GIT_CONFIG_GLOBAL` at it (`-c` and `GIT_CONFIG_COUNT` are ignored for this setting). The SSH account's own `.gitconfig` isn't read during a connection.
- Connections are logged to `DATA_FOLDER/logs/ssh.log`.
- To reach SSH from outside without router changes, use a Cloudflare Tunnel: add an SSH route to the tunnel (service `ssh://localhost:22`), set `SSH_HOST` to its address and `SSH_CLOUDFLARE = true` in `env.local.php`, and have users install `cloudflared` and add a `ProxyCommand` to their SSH config. The Help page has the steps. The SSH server keeps listening only on this computer.
- Repositories keep their own `core.autocrlf`, so the two accounts agree on line endings.
- If the first push uses a branch other than `main`, the repository switches to it.

## SSH keys

Signed-in users add, view and delete SSH public keys on `/keys`, which also explains how to generate one, including for TortoiseGit.

- Accepted: Ed25519, ECDSA, RSA (2048 bits or more) and hardware security key (`sk-`) types. DSA and private keys are refused.
- A key can be registered only once across all users, so it will identify one account.
- Keys are saved in `DATA_FOLDER/keys/<user hash>.json` as type and key data only. The comment isn't part of the saved key line (it's used as the title if you give none).
- Deleting an account leaves its key file; its keys stop working over SSH.

## Repositories

Signed-in users create repositories from the dashboard. Each one is a normal (not bare) repository in `DATA_FOLDER/<user hash>/<name>`, where the hash is the SHA-256 of the account's email. Deleting an account leaves its repositories; recreating the account with the same email gets them back.

### Cloning

A repository's top page has clone directions. They use the SSH address once SSH is set up (see SSH access). Cloning from the folder's path also works, but only on the computer running localgit, and the path is shown only with `SHOW_LOCAL_DETAILS`.

So that pushes work, repositories get `receive.denyCurrentBranch = updateInstead`: a push to the checked-out branch also updates the folder's files, and is refused if they have uncommitted changes. New repositories get it when created; older ones when their top page is first viewed.

Click a repository to browse it. The pages don't change files or history:

| Page | Shows |
| --- | --- |
| `/repo` | Folders (with each entry's last change), files, and the folder's README as plain text, at any branch, tag or commit |
| `/repo/history` | Commits, 30 per page, for everything or one file or folder (renames aren't followed) |
| `/repo/commit` | A commit's message, changed files and diff (a merge is compared with its first parent) |
| `/repo/refs` | Local branches and tags |

Files over 512 KB and binary files aren't shown, diffs are cut off at 512 KB, and a commit lists at most 500 files. A folder entry last changed more than 5,000 commits ago has no last-change shown.

New pages under `/repo` should extend `common\web\RepoPage` and read the repository inside `Load()`, which opens it safely.

### Contributions

`/contributions` draws a GitHub-style calendar of commits per day, for the last twelve months or any calendar year with commits, and lists which repositories a clicked day's commits were in. A commit counts when its author email is the signed-in account's email (case ignored). It's counted once however many branches it's on, on the day in its own author date and time zone. Pull requests and issues don't exist here, so only commits show. The counting is `common\repos\Contributions`; what's worked out for a repository is cached in the folder below, keyed by a hash of its branches and tags, so a repository is only read again after a push.

### Last-changed times

The code browser's "last change" for each file and folder comes from `cache/<user hash>/<repository>/modified.json`, which holds it for the tip of every branch (`common\repos\LastModified`). A push over SSH updates it, reading only the new commits; a rewritten branch is read again from the start. Commits made directly in the server's folder are picked up the next time the repository is viewed. The dashboard's "last changed" time for each repository is read from this file only, without running git; a repository with no file yet says "Not recorded yet" until it's pushed to or opened. Tags and older commits aren't kept in it and are worked out from history. It's safe to delete.

### Cache

`DATA_FOLDER/cache/<user hash>/<repository>/` holds JSON for folder listings, latest commits, commit counts, path types and contribution counts. Entries are keyed by commit hash, so they can't go stale, and branches and tags are always read live. Nothing expires; you can delete the cache folder at any time. If you change the shape of cached data, raise `JsonCache::VERSION`.

Web code must get repositories only through `common\repos\UserWorkspace`:

```php
$repo = (new UserWorkspace(CurrentUser::Account()))->Open($name);
```

A request supplies a name, never a path. Don't create a `GitClient` in a page, and don't pass request data to `Run()`. `Open()` refuses folders, `.git` folders and working trees that really live elsewhere, and its Git client can't use local folders as remotes or search above the user's folder.

`Open()` checks the repository when it's called, so call it on each request. The checks don't make a repository's contents safe: its hooks and config can run programs. Nothing in the web app writes inside `.git` directly today. Before adding anything that lets users upload files, set config, or add remotes, review this: `SetConfig()` must never take a user's key, and `ssh` or `http` remotes pointing at this machine could still reach local repositories.

## Git wrapper (`common/git/`)

```php
use common\git\GitClient;

$git = new GitClient();
$repo = $git->Open('C:/web/github/localgit'); // or Init() / Clone()

$status = $repo->Status();            // Staged(), Unstaged(), Untracked(), Conflicts()
$repo->Add(['README.md']);
$commit = $repo->Commit('Update README');

$result = $repo->Merge('feature');
if ($result->HasConflicts()) {
    // fix the files, $repo->Add(...), then $repo->Continue(), or $repo->Abort()
}
```

| Area | `GitRepository` methods |
| --- | --- |
| Working tree | `Status` `Add` `AddAll` `Unstage` `UnstageAll` `DiscardChanges` `DeleteUntracked` `Move` `Remove` |
| History | `Commit` `Log` `GetCommit` `CommitDiff` `CommitFiles` `Diff` `DiffStaged` `DiffBetween` `FileContents` `Blame` `Resolve` `HasCommits` |
| Branches | `CurrentBranch` `Branches` `BranchExists` `CreateBranch` `Checkout` `CheckoutDetached` `RenameBranch` `DeleteBranch` `SetUpstream` |
| Combining | `Merge` `Rebase` `CherryPick` `Revert` `Reset` `OperationInProgress` `Continue` `Abort` |
| Tags | `Tags` `CreateTag` `DeleteTag` |
| Remotes | `Remotes` `AddRemote` `SetRemoteUrl` `RenameRemote` `RemoveRemote` `Fetch` `Pull` `Push` `DeleteRemoteBranch` |
| Stash | `Stashes` `StashPush` `StashApply` `StashPop` `StashDrop` |
| Config | `GetConfig` `SetConfig` |

`GitClient` has `Open`, `Init`, `Clone`, `IsRepository`, `Version` and `Run`. `Run()` (also on a repository) covers any other git command; unlike the methods above, it doesn't check its arguments.

Failures throw `GitException`; its `Result` has the exit code and output.

## How it behaves

- Git is started without a shell.
- Branch, revision, remote and URL arguments that look like options are refused, as are `ext::` and other remote-helper URLs. File paths are literal, with no wildcards.
- Git can't prompt. Saved credentials (Git Credential Manager, SSH keys without a passphrase or in an agent) work; anything needing typed input fails. To allow the Credential Manager sign-in window on a desktop, pass `new GitClient(Environment: ['GCM_INTERACTIVE' => 'auto'])`.
- Commands time out (60 seconds, or 600 for clone, fetch, pull and push) and the whole process tree is stopped. A stopped command can leave `.git/index.lock` behind.
- Output is held in memory, so very large diffs or files need that much PHP memory.

## Before putting a web UI on this

- A repository's own hooks and config can run programs. Only open repositories you trust, and don't let a request choose arbitrary folders, config keys or `Run()` arguments.
- Under IIS or Apache, PHP runs as a service account. It won't see your saved credentials or `.gitconfig`, and Git will refuse repositories owned by another user ("dubious ownership"). For a local tool, `php -S localhost:8000 -t public public/index.php` runs as you.

## License

Public domain, under the [Unlicense](LICENSE). This project was built with AI assistance. Everything written for it is dedicated to the public domain, so use it for any purpose without asking. The libraries it depends on (in `vendor/`) keep their own licenses.
