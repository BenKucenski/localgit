<?php
declare(strict_types=1);

use common\web\PasswordGate;
use models\CurrentUser;
use QuickDRY\Utilities\Dates;
use QuickDRY\Utilities\HTTP;
use QuickDRY\Utilities\Log;
use QuickDRY\Utilities\Metrics;
use QuickDRY\Web\Web;

// PHP's own web server sends every request here: let it serve the real files in this folder
// (IIS and Apache do that through web.config and .htaccess).
if (PHP_SAPI === 'cli-server') {
    $file = realpath(__DIR__ . rawurldecode((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)));
    if ($file && is_file($file) && str_starts_with($file, __DIR__ . DIRECTORY_SEPARATOR) && strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'php'
        && realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? '')) === __DIR__) {
        return false;
    }
}

$__page_start_time = microtime(true);

/**
 * @return void
 */
function shutdown(): void
{
    global $__page_start_time;
    $page_view = new stdClass();
    $page_view->host = $_SERVER['HTTP_HOST'];
    $page_view->path = $_SERVER['REQUEST_URI'];
    $page_view->remote_addr = $_SERVER['REMOTE_ADDR'];
    $page_view->created_at = Dates::Timestamp();
    $page_view->user = $_SESSION['user'] ?? '';
    $page_view->time_to_render = microtime(true) - $__page_start_time;
    $page_view->metrics = Metrics::ToString();
    Log::Insert($page_view); // or store it in a database
}

register_shutdown_function('shutdown');

// Only this folder is the website. The app lives one level up, and pages are found relative to it.
$root = dirname(__DIR__);
chdir($root);
require_once $root . '/modules.php';

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';

// Session cookie: not readable by JavaScript, not sent on cross-site POSTs, HTTPS-only over HTTPS
// (X-Forwarded-Proto covers a TLS-terminating proxy or tunnel in front of the site).
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $https,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_name(SESSION_NAME);
session_start();

global $web;

$web = new Web();

$web->Init(
    '/home',
    '/home',
    $root
);

// Who may open what (see "Page access" in the QuickDRY README): pages on the user master page
// need a sign-in, and signed-out visitors are sent to the sign-in form on /home.
$web->SetSecureMasterPages([MASTERPAGE_USER]);
$web->SignInPage = '/home';

// Someone who must choose a new password (an account made on the command line) can't use
// anything else until they have: this is the one place that enforces it.
if (PasswordGate::MustRedirect($web->CurrentPage ?? '/', CurrentUser::MustChangePassword())) {
    HTTP::Redirect(PasswordGate::CHANGE_PAGE);
}

// Everything that can change data needs the CSRF token: put Csrf::HiddenInput() in each form.
$web->RequireCSRFToken = true;

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
if ($https) {
    // browsers that have visited over HTTPS won't try plain HTTP for 30 days
    header('Strict-Transport-Security: max-age=2592000');
}
header_remove('X-Powered-By');

$web->Exec();
