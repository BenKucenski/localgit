<?php
declare(strict_types=1);

namespace common\ssh;

use common\git\GitClient;
use common\git\GitRepository;
use common\keys\SshKeyStore;
use common\repos\LastModified;
use common\repos\UserWorkspace;
use common\users\UserAccount;
use InvalidArgumentException;
use QuickDRY\Utilities\DataFolder;
use RuntimeException;
use Throwable;

/**
 * The only thing an SSH key can do. The SSH server runs tasks/git_shell.php for every
 * connection (a "forced command"), whatever the client asked for. The key's line in
 * authorized_keys says whose key it is; what the client asked for arrives in
 * SSH_ORIGINAL_COMMAND and is untrusted.
 *
 * Only fetching (which includes cloning) and pushing the user's own repositories is allowed.
 * Standard output belongs to git's protocol: messages go to standard error.
 */
final class GitShell
{
    /** what git clients send; nothing else is accepted */
    private const string REQUEST = "#^(git-upload-pack|git-receive-pack) '/?([A-Za-z0-9._-]+)'\\z#";

    /**
     * @return array{service:string,name:string}|null "upload-pack" or "receive-pack" and a
     *         valid repository name; null for anything else
     */
    public static function ParseCommand(string $command): ?array
    {
        if (!preg_match(self::REQUEST, $command, $match)) {
            return null;
        }
        $name = str_ends_with(strtolower($match[2]), '.git') ? substr($match[2], 0, -4) : $match[2];
        if (UserWorkspace::NameProblem($name) !== null) {
            return null;
        }

        return ['service' => substr($match[1], strlen('git-')), 'name' => $name];
    }

    /**
     * The account a key still belongs to. Checked on every connection, so a deleted key or
     * account stops working at once, even before authorized_keys is rewritten.
     */
    public static function Account(string $userHash, string $keyId): ?UserAccount
    {
        $account = UserAccount::FindByHash($userHash);
        if (!$account) {
            return null;
        }

        return in_array($keyId, array_column((new SshKeyStore($account))->All(), 'id'), true) ? $account : null;
    }

    /**
     * @param string[] $argv the script's arguments: user hash and key id
     * @return int exit code
     */
    public static function Main(array $argv): int
    {
        $userHash = $argv[1] ?? '';
        $command = getenv('SSH_ORIGINAL_COMMAND');

        try {
            $account = self::Account($userHash, $argv[2] ?? '');
            if (!$account) {
                self::Log($userHash, (string)$command, 'refused: key or account removed');
                return self::Say('This key is no longer active.');
            }

            if ($command === false || $command === '') {
                self::Say('Hi ' . $account->Email . '! Your key works. localgit only allows git clone, fetch, pull and push.');
                return 0;
            }

            $request = self::ParseCommand($command);
            if (!$request) {
                self::Log($userHash, $command, 'refused: not allowed');
                return self::Say('Only git clone, fetch, pull and push are allowed, as in: git clone <address>:RepositoryName');
            }

            $workspace = new UserWorkspace($account);
            try {
                $repo = self::OpenTrusted($workspace, $request['name']);
            } catch (InvalidArgumentException|RuntimeException $e) {
                self::Log($userHash, $command, 'failed: ' . $e->getMessage());
                return self::Say('Repository not found.');
            }

            if ($request['service'] === 'receive-pack') {
                $workspace->AcceptPushes($repo);
            }

            self::Log($userHash, $command, 'allowed');
            $refused = null;
            $code = $request['service'] === 'receive-pack'
                ? self::ServePush($repo, $refused)
                : self::Serve($request['service'], $repo);
            if ($refused !== null) {
                self::Log($userHash, $command, 'refused: ' . $refused);
                return $code;
            }
            if ($code === 0 && $request['service'] === 'receive-pack') {
                // the push has already succeeded, so a problem here is only logged
                try {
                    $workspace->AdoptBranch($repo);
                } catch (RuntimeException $e) {
                    self::Log($userHash, $command, 'pushed, but could not check out the branch: ' . $e->getMessage());
                }
                try {
                    (new LastModified(UserWorkspace::HashFor($account->Email) . '/' . strtolower($request['name'])))->Update($repo);
                } catch (Throwable $e) {
                    self::Log($userHash, $command, 'pushed, but could not record last-changed times: ' . $e->getMessage());
                }
            }
            return $code;
        } catch (Throwable $e) {
            // details could include server paths, so the client only gets the short version
            self::Log($userHash, (string)$command, 'error: ' . $e->getMessage());
            return self::Say('Something went wrong on the server.');
        }
    }

    /**
     * The repositories were made by the web server's account, so git, running as the SSH
     * account, would refuse them as "dubious ownership". This trusts just the one asked for.
     * Git only honours safe.directory from a config file (system or global), not from -c or
     * GIT_CONFIG_COUNT. So a one-line global config is written for this connection and
     * GIT_CONFIG_GLOBAL points to it. The environment is inherited by git's child processes.
     */
    private static function OpenTrusted(UserWorkspace $workspace, string $name): GitRepository
    {
        $path = $workspace->Root() . '/' . $name;

        // inherited values could point git somewhere else
        foreach (['GIT_DIR', 'GIT_WORK_TREE', 'GIT_INDEX_FILE', 'GIT_NAMESPACE', 'GIT_OBJECT_DIRECTORY', 'GIT_COMMON_DIR', 'GIT_CONFIG_PARAMETERS', 'GIT_CONFIG_COUNT'] as $variable) {
            putenv($variable);
        }

        $quote = static fn(string $value) => '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
        $file = @tempnam(sys_get_temp_dir(), 'lgc');
        if ($file === false) {
            $file = @tempnam(DataFolder::Folder('tmp'), 'lgc');
        }
        if ($file === false || @file_put_contents($file, "[safe]\n\tdirectory = " . $quote($path) . "\n\tdirectory = " . $quote($path . '/.git') . "\n") === false) {
            throw new RuntimeException('Could not write the trust setting for ' . $name);
        }
        register_shutdown_function(static function () use ($file): void {
            @unlink($file);
        });
        putenv('GIT_CONFIG_GLOBAL=' . $file);

        return $workspace->Open($name);
    }

    /** Hands the connection to git, which reads and writes it directly */
    private static function Serve(string $service, GitRepository $repo): int
    {
        $pipes = [];
        $process = proc_open(
            [$repo->Git->Binary, '-c', 'core.longpaths=true', '-c', 'core.fsmonitor=false', $service, $repo->Path],
            [0 => STDIN, 1 => STDOUT, 2 => STDERR],
            $pipes,
            null,
            null,
            ['bypass_shell' => true]
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Could not start git ' . $service);
        }

        return proc_close($process);
    }

    /**
     * Like Serve, but looks at the push's ref updates first and refuses one that would create a
     * branch whose name differs from an existing branch only by capital letters. Everything
     * else is passed to git unchanged.
     *
     * @param string|null $refused set to the reason when the push was refused
     */
    private static function ServePush(GitRepository $repo, ?string &$refused): int
    {
        $pipes = [];
        $process = proc_open(
            [$repo->Git->Binary, '-c', 'core.longpaths=true', '-c', 'core.fsmonitor=false', 'receive-pack', $repo->Path],
            [0 => ['pipe', 'r'], 1 => STDOUT, 2 => STDERR],
            $pipes,
            null,
            null,
            ['bypass_shell' => true]
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Could not start git receive-pack');
        }

        // git has already sent its list of branches; the client answers with what it wants to change
        $head = PushGuard::ReadCommands(STDIN);
        $existing = array_map(
            static fn($branch) => $branch->Name,
            array_filter($repo->Branches(), static fn($branch) => !$branch->IsRemote)
        );
        $conflict = PushGuard::CaseConflict(PushGuard::NewBranches(PushGuard::ParseCommands($head)), $existing);
        if ($conflict !== null) {
            $refused = $conflict;
            proc_terminate($process);
            fclose($pipes[0]);
            proc_close($process);
            return self::Say($conflict);
        }

        // the rest, including the pack data, goes through untouched
        self::WriteAll($pipes[0], $head);
        while (!feof(STDIN)) {
            $chunk = fread(STDIN, 65536);
            if ($chunk === false || $chunk === '') {
                break;
            }
            if (!self::WriteAll($pipes[0], $chunk)) {
                break; // git stopped listening (it is finished or has failed)
            }
        }
        fclose($pipes[0]);

        return proc_close($process);
    }

    /** @param resource $stream */
    private static function WriteAll($stream, string $data): bool
    {
        while ($data !== '') {
            $written = @fwrite($stream, $data);
            if ($written === false || $written === 0) {
                return false;
            }
            $data = substr($data, $written);
        }
        return true;
    }

    private static function Say(string $message): int
    {
        fwrite(STDERR, 'localgit: ' . $message . PHP_EOL);
        return 1;
    }

    /** DATA_FOLDER/logs/ssh.log. Failing to log never stops a request. */
    private static function Log(string $userHash, string $command, string $outcome): void
    {
        $clean = static fn(string $text) => substr((string)preg_replace('/[^\x20-\x7e]/', '?', $text), 0, 300);
        try {
            @file_put_contents(
                DataFolder::File('logs/ssh.log'),
                gmdate('c') . ' user=' . substr($clean($userHash), 0, 12) . ' command="' . $clean($command) . '" ' . $clean($outcome) . PHP_EOL,
                FILE_APPEND | LOCK_EX
            );
        } catch (RuntimeException $e) {
            error_log($e->getMessage());
        }
    }
}
