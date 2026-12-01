<?php
declare(strict_types=1);

/**
 * Run by the SSH server for every connection, never by hand. See common\ssh\GitShell.
 *
 *   php tasks/git_shell.php <user hash> <key id>
 */

use common\ssh\GitShell;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// standard output carries git's protocol: a single stray byte breaks the connection
ob_start();
require_once __DIR__ . '/../modules.php';
ini_set('display_errors', 'stderr');
ob_end_clean();

exit(GitShell::Main($argv));
