# localgit

A [QuickDRY9](https://github.com/BenKucenski/QuickDRY9) application for working with local Git repositories through Git for Windows.

## Setup

Needs PHP 8.4+, Composer and Git for Windows (developed against Git 2.45).

```
composer install
composer test
php -S localhost:8000 index.php
```

`DATA_FOLDER` in `env.php` must be an existing, writable folder outside the web root.
`git.exe` is found automatically; set `GIT_BINARY` to override.

## User accounts

There is no web registration. Create accounts from the command line:

```
php tasks/create_user.php
```

It asks for an email address and a password (8 characters or more, hidden as you type). Each account is a JSON file in `DATA_FOLDER/users/`, named with a SHA-256 hash of the email and holding the email, a password hash and the creation time. The password itself is never stored. An existing account is never overwritten; to reset one, delete its file and run the task again.

## Signing in

The home page (`/home`) is the sign-in form; signing in goes to `/dashboard`.

- A page is signed-in only when it uses `MASTERPAGE_USER` (set in its `Init()`). Signed-out visitors are sent to the sign-in form. The check runs after `Init()`, so don't change data there, and a page without that master page is public.
- Every form needs `Csrf::HiddenInput()`.
- After 5 failed attempts for one email, or 20 from one address, sign-in pauses for up to 15 minutes.
- Deleting an account, or recreating it with a new password, ends its sessions.
- Over plain HTTP the password isn't encrypted in transit. Keep the site on `localhost`, or put it behind HTTPS.
- `models\CurrentUser::ID()` is the signed-in email address, or null.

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
- Under IIS or Apache, PHP runs as a service account. It won't see your saved credentials or `.gitconfig`, and Git will refuse repositories owned by another user ("dubious ownership"). For a local tool, `php -S localhost:8000 index.php` runs as you.
