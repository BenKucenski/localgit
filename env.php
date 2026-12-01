<?php
declare(strict_types=1);
// put your global constants in here

const SESSION_NAME = 'localgit';

// REQUIRED: absolute path of an existing, writable folder OUTSIDE the web
// root. QuickDRY writes error logs (and anything your app stores) there,
// and refuses to run with a missing, relative or unwritable path.
// e.g. 'C:/inetpub/myapp-data' or '/var/lib/myapp'
// const DATA_FOLDER = 'C:/web/data/data_git';

// Settings that belong to this server, and anything secret. Not kept in Git: copy
// env.local.php.example to env.local.php. The settings below can be overridden there, because
// they are only defined if env.local.php hasn't already.
require_once 'env.local.php';

// Shows PHP's error details to whoever is browsing. Keep it 0 if anyone else can reach the site.
defined('SHOW_ERRORS') || define('SHOW_ERRORS', 0);
// QuickDRY's logger reads this whenever SHOW_ERRORS is 0, and crashes if it isn't defined.
defined('SHOW_NOTICES') || define('SHOW_NOTICES', 0);

// true shows folder paths, your account name and the SSH server setup steps, to browsers
// connecting directly from this computer. Keep it false on a site reachable through a
// tunnel or proxy.
defined('SHOW_LOCAL_DETAILS') || define('SHOW_LOCAL_DETAILS', false);

// REQUIRED: QuickDRY reads this whenever it fills a strongType object
// (query results, API replies). true stops with an error that lists any
// fields the class doesn't declare, ready to paste in as properties.
// false ignores unknown fields.
const CONST_HALT_ON_MISSING_PARAMS = true;

// Error logs replace the value of every string constant with its name, so
// passwords and keys don't leak. List constants that are safe to show here
// ('APP_*' matches a prefix, '*' turns redaction off entirely).
// const DEBUG_REDACT_SKIP = ['SESSION_NAME', 'JS_VERSION'];

const JS_VERSION = 1;

const MASTER_SECRET_KEY = null;
const URL_SECRET_KEY = null;

const WKHTMLTOPDF = 'path to wkhtmltopdf';
// Full path to git.exe. Leave empty to find Git for Windows automatically.
defined('GIT_BINARY') || define('GIT_BINARY', '');

// SSH access (see the Help page). Leave SSH_HOST empty until the SSH server is set up;
// after that it's the name people connect to, such as 'localhost'.
defined('SSH_HOST') || define('SSH_HOST', '');
defined('SSH_USER') || define('SSH_USER', 'git');
defined('SSH_PORT') || define('SSH_PORT', 22);
defined('SSH_FOLDER') || define('SSH_FOLDER', 'C:/ProgramData/localgit-ssh');
// true when SSH is reached through a Cloudflare Tunnel (see the Help page)
defined('SSH_CLOUDFLARE') || define('SSH_CLOUDFLARE', false);
