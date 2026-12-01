<?php
declare(strict_types=1);

namespace common\git;

use QuickDRY\Utilities\DataFolder;
use RuntimeException;

/**
 * Runs Git for Windows. Use it to create, clone and open repositories:
 *
 *   $git = new GitClient();
 *   $repo = $git->Open('C:/web/github/localgit');
 *   $status = $repo->Status();
 *
 * Commands are started without a shell (proc_open with an argument array), so nothing in a
 * file name, branch name or commit message is ever interpreted by cmd.exe.
 *
 * Git never gets to prompt: there is no terminal, editor or pager. A command that needs a
 * password that no credential helper already has fails instead of hanging.
 */
class GitClient
{
    /** Absolute path of git.exe */
    public readonly string $Binary;

    /**
     * @param string|null $binary path of git.exe; default: the GIT_BINARY constant, else the usual
     *                            Git for Windows install folders, else the PATH
     * @param int $Timeout seconds a command may run
     * @param int $NetworkTimeout seconds clone, fetch, pull and push may run
     * @param array<string,string> $Environment extra environment variables for git, e.g.
     *                            ['GCM_INTERACTIVE' => 'auto'] to let Git Credential Manager show
     *                            its sign-in window, or ['HOME' => ...] under a service account
     * @throws GitException when git can't be found
     */
    public function __construct(
        ?string       $binary = null,
        public int    $Timeout = 60,
        public int    $NetworkTimeout = 600,
        public array  $Environment = []
    )
    {
        $this->Binary = self::FindBinary($binary);
    }

    /**
     * @throws GitException
     */
    public static function FindBinary(?string $binary = null): string
    {
        $binary = $binary ?: (defined('GIT_BINARY') ? (string)constant('GIT_BINARY') : '');
        if ($binary !== '') {
            if (!is_file($binary)) {
                throw new GitException('Git was not found at "' . $binary . '"');
            }
            return $binary;
        }

        $windows = PHP_OS_FAMILY === 'Windows';
        $name = $windows ? 'git.exe' : 'git';
        $candidates = [];

        if ($windows) {
            foreach (['ProgramW6432', 'ProgramFiles', 'ProgramFiles(x86)'] as $var) {
                if ($dir = getenv($var)) {
                    $candidates[] = $dir . '\\Git\\cmd\\git.exe';
                }
            }
            if ($dir = getenv('LOCALAPPDATA')) {
                $candidates[] = $dir . '\\Programs\\Git\\cmd\\git.exe';
            }
        }

        // Only absolute PATH entries: "." would let a git.exe in the current folder run.
        foreach (explode(PATH_SEPARATOR, (string)getenv('PATH')) as $dir) {
            $dir = trim($dir, " \"");
            if (self::IsAbsolutePath($dir)) {
                $candidates[] = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $name;
            }
        }

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        throw new GitException('Git for Windows was not found. Install it or set GIT_BINARY to the path of git.exe.');
    }

    public static function IsAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\\\')
            || (bool)preg_match('#^[A-Za-z]:[\\\\/]#', $path);
    }

    /** e.g. "2.45.1.windows.1" */
    public function Version(): string
    {
        return trim(str_replace('git version', '', $this->Run(['--version'])->Output));
    }

    /**
     * An existing repository. A folder inside a working tree opens that working tree.
     *
     * @throws GitException when the folder isn't in a repository
     */
    public function Open(string $path): GitRepository
    {
        if (!is_dir($path)) {
            throw new GitException('Folder does not exist: ' . $path);
        }

        // one call for the usual case. In a bare repository --show-toplevel fails, after "true" is printed.
        $result = $this->Run(['rev-parse', '--is-bare-repository', '--show-toplevel'], $path, check: false);
        $lines = $result->Lines();
        $bare = ($lines[0] ?? '') === 'true';
        if (!$bare && !$result->Succeeded()) {
            throw new GitException('Not a git repository: ' . $path . ': ' . trim($result->ErrorOutput), $result);
        }
        $root = $bare ? $this->Run(['rev-parse', '--absolute-git-dir'], $path)->Text() : $lines[1];

        return new GitRepository($this, $root, $bare);
    }

    public function IsRepository(string $path): bool
    {
        return is_dir($path) && $this->Run(['rev-parse', '--git-dir'], $path, check: false)->Succeeded();
    }

    /**
     * git init. Creates the folder if needed.
     */
    public function Init(string $path, bool $bare = false, string $initialBranch = 'main'): GitRepository
    {
        self::RequireAbsolute($path);
        self::RequireName($initialBranch, 'branch name');

        $args = ['init', '--quiet', '--initial-branch=' . $initialBranch];
        if ($bare) {
            $args[] = '--bare';
        }
        array_push($args, '--', $path);
        $this->Run($args);

        return $this->Open($path);
    }

    /**
     * @param string $url URL or path of the repository to copy
     * @param string $destination absolute path of a new or empty folder
     * @param string|null $branch branch or tag to check out instead of the default
     * @param int|null $depth shallow clone with this many commits (ignored by git for plain local paths)
     */
    public function Clone(string $url, string $destination, ?string $branch = null, ?int $depth = null, bool $bare = false): GitRepository
    {
        self::RequireUrl($url);
        self::RequireAbsolute($destination);

        $args = ['clone', '--quiet'];
        if ($branch !== null) {
            self::RequireName($branch, 'branch name');
            $args[] = '--branch=' . $branch;
        }
        if ($depth !== null) {
            $args[] = '--depth=' . max(1, $depth);
        }
        if ($bare) {
            $args[] = '--bare';
        }
        array_push($args, '--', $url, $destination);
        $this->Run($args, timeout: $this->NetworkTimeout);

        return $this->Open($destination);
    }

    /**
     * Run any git command. This is the escape hatch for anything GitRepository doesn't cover.
     * Arguments are passed to git as they are: don't put user input where git could read it as
     * an option (see RequireName()).
     * Pathspecs here have git's usual meaning, wildcards included.
     *
     * @param string[] $args arguments after "git"
     * @param string|null $cwd folder to run in
     * @param string|null $input text for stdin
     * @param int|null $timeout seconds; default $this->Timeout
     * @param bool $check throw when the exit code isn't 0
     * @param int|null $maxOutput keep at most this many bytes of stdout; to detect cut-off output,
     *                           ask for one byte more than you'll use
     * @throws GitException
     */
    public function Run(array $args, ?string $cwd = null, ?string $input = null, ?int $timeout = null, bool $check = true, ?int $maxOutput = null): GitResult
    {
        $args = array_values($args);
        foreach ($args as $arg) {
            if (str_contains($arg, "\0")) {
                throw new GitException('Arguments may not contain NUL bytes');
            }
        }

        $command = array_merge([
            $this->Binary,
            '--no-pager',
            '-c', 'core.quotepath=false',
            '-c', 'color.ui=false',
            // repositories in deep folders exceed Windows' 260 character path limit
            '-c', 'core.longpaths=true',
            // repository config must not be able to start a program just because we looked at it
            '-c', 'core.fsmonitor=false',
            // "ext::<command>" remotes run arbitrary commands
            '-c', 'protocol.ext.allow=never',
        ], $args);

        // stdin, stdout and stderr go through temporary files. PHP can't wait on pipes without
        // blocking on Windows, so pipes would deadlock on large output and defeat the timeout.
        $files = [];
        try {
            foreach (['in', 'out', 'err'] as $key) {
                $files[$key] = self::TempFile();
            }
            if ($input !== null && file_put_contents($files['in'], $input) === false) {
                throw new GitException('Could not write the input for git');
            }

            $pipes = [];
            $process = @proc_open(
                $command,
                [0 => ['file', $files['in'], 'r'], 1 => ['file', $files['out'], 'w'], 2 => ['file', $files['err'], 'w']],
                $pipes,
                $cwd,
                $this->BuildEnvironment(),
                ['bypass_shell' => true]
            );
            if (!is_resource($process)) {
                throw new GitException('Could not start git: ' . (error_get_last()['message'] ?? 'unknown error'));
            }

            $limit = $timeout ?? $this->Timeout;
            $deadline = microtime(true) + $limit;
            $wait = 1000; // microseconds, backing off to 20ms
            while (true) {
                $status = proc_get_status($process);
                if (!$status['running']) {
                    break;
                }
                if (microtime(true) >= $deadline) {
                    self::Kill($process, $status['pid']);
                    throw new GitException('Git timed out after ' . $limit . ' seconds: git ' . self::Describe($args));
                }
                usleep($wait);
                $wait = min($wait * 2, 20000);
            }
            proc_close($process);

            $result = new GitResult(
                $args,
                $status['exitcode'],
                (string)file_get_contents($files['out'], length: $maxOutput),
                (string)file_get_contents($files['err'])
            );
        } finally {
            foreach ($files as $file) {
                @unlink($file);
            }
        }

        if ($check && !$result->Succeeded()) {
            $message = trim($result->ErrorOutput) ?: trim($result->Output) ?: 'exit code ' . $result->ExitCode;
            throw new GitException(self::HideCredentials('git ' . self::Describe($args) . ' failed: ' . $message), $result);
        }

        return $result;
    }

    /**
     * A service account, such as the one SSH connections use, may have no temporary folder it
     * can write to. Then DATA_FOLDER/tmp is used.
     *
     * @throws GitException
     */
    private static function TempFile(): string
    {
        // @: when the folder can't be used, tempnam() falls back elsewhere with a notice, or fails
        $file = @tempnam(sys_get_temp_dir(), 'git');
        if ($file === false && defined('DATA_FOLDER')) {
            try {
                $file = @tempnam(DataFolder::Folder('tmp'), 'git');
            } catch (RuntimeException) {
                $file = false;
            }
        }
        if ($file === false) {
            throw new GitException('Could not create a temporary file');
        }
        return $file;
    }

    /**
     * Rejects values git could mistake for an option, such as a "branch" named "--force".
     *
     * @throws GitException
     */
    public static function RequireName(string $value, string $what): void
    {
        if ($value === '' || $value[0] === '-' || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            throw new GitException('Invalid ' . $what . ': "' . $value . '"');
        }
    }

    /**
     * @throws GitException
     */
    public static function RequireUrl(string $url): void
    {
        self::RequireName($url, 'repository URL');
        // "<helper>::<address>" runs the program git-remote-<helper>
        if (preg_match('/^[A-Za-z0-9+.-]+::/', $url)) {
            throw new GitException('Remote helper URLs are not allowed: "' . self::HideCredentials($url) . '"');
        }
    }

    private static function RequireAbsolute(string $path): void
    {
        if (!self::IsAbsolutePath($path)) {
            throw new GitException('An absolute path is required: "' . $path . '"');
        }
    }

    /** Removes user:password@ from URLs before they reach error messages and logs */
    public static function HideCredentials(string $text): string
    {
        return (string)preg_replace('#\b([a-z][a-z0-9+.-]*://)[^/\s\'"@]+@#i', '$1***@', $text);
    }

    private static function Describe(array $args): string
    {
        return implode(' ', $args);
    }

    /**
     * @return array<string,string>
     */
    private function BuildEnvironment(): array
    {
        $env = getenv();
        // inherited from a hook or a parent git process, these would point git at another repository
        foreach (['GIT_DIR', 'GIT_WORK_TREE', 'GIT_INDEX_FILE', 'GIT_NAMESPACE', 'GIT_OBJECT_DIRECTORY', 'GIT_COMMON_DIR',
            'GIT_LITERAL_PATHSPECS', 'GIT_GLOB_PATHSPECS', 'GIT_NOGLOB_PATHSPECS', 'GIT_ICASE_PATHSPECS'] as $name) {
            unset($env[$name]);
        }

        return array_merge($env, [
            'GIT_TERMINAL_PROMPT' => '0',
            'GCM_INTERACTIVE' => 'never',
            'SSH_ASKPASS_REQUIRE' => 'never',
            'GIT_EDITOR' => 'true',
            'GIT_SEQUENCE_EDITOR' => 'true',
            'GIT_MERGE_AUTOEDIT' => 'no',
        ], $this->Environment);
    }

    /**
     * git.exe in Git\cmd is a launcher, and network commands start more processes, so the whole
     * tree has to go.
     *
     * @param resource $process
     */
    private static function Kill($process, int $pid): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $taskkill = (getenv('SystemRoot') ?: 'C:\\Windows') . '\\System32\\taskkill.exe';
            $pipes = [];
            $killer = proc_open([$taskkill, '/F', '/T', '/PID', (string)$pid], [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes);
            if (is_resource($killer)) {
                proc_close($killer);
            }
        }
        proc_terminate($process);
        proc_close($process);
    }
}
