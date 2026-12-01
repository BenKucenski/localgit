<?php
declare(strict_types=1);

/**
 * Copies the saved SSH keys to the SSH server's authorized_keys file.
 *
 * Run it as the SSH account (a scheduled task, every minute; see the Help page). The server
 * refuses an authorized_keys file that other accounts can change, so don't run it as the
 * web server's account against the real folder.
 *
 *   php tasks/sync_ssh_keys.php [folder]     the folder defaults to SSH_FOLDER
 */

use common\ssh\AuthorizedKeys;
use common\ssh\SshSettings;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../modules.php';

$folder = rtrim(str_replace('/', '\\', $argv[1] ?? SshSettings::Folder()), '\\');

try {
    if (!is_dir($folder)) {
        throw new RuntimeException('The SSH folder doesn\'t exist: ' . $folder);
    }

    $launcher = $folder . '\\git-shell.cmd';
    AuthorizedKeys::WriteIfChanged($launcher, AuthorizedKeys::Launcher(PHP_BINARY, __DIR__ . '/git_shell.php'));

    $built = AuthorizedKeys::Build($launcher);
    $changed = AuthorizedKeys::WriteIfChanged($folder . '\\authorized_keys', $built['content']);
} catch (InvalidArgumentException|RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}

foreach ($built['problems'] as $problem) {
    fwrite(STDERR, 'Skipped keys for ' . $problem . PHP_EOL);
}
echo $built['count'] . ' key(s), ' . ($changed ? 'updated' : 'no change') . PHP_EOL;
exit($built['problems'] ? 2 : 0);
