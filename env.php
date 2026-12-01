<?php
declare(strict_types=1);
// put your global constants in here

const SESSION_NAME = 'localgit';

// REQUIRED: absolute path of an existing, writable folder OUTSIDE the web
// root. QuickDRY writes error logs (and anything your app stores) there,
// and refuses to run with a missing, relative or unwritable path.
// e.g. 'C:/inetpub/myapp-data' or '/var/lib/myapp'
// const DATA_FOLDER = 'C:/web/data/data_git';

require_once 'env.local.php';

// Shows PHP's error details to whoever is browsing. Keep it 0 if anyone else can reach the site.
const SHOW_ERRORS = 0;
// QuickDRY's logger reads this whenever SHOW_ERRORS is 0, and crashes if it isn't defined.
const SHOW_NOTICES = 0;

// true shows folder paths, your account name and the SSH server setup steps, to browsers
// connecting directly from this computer. Keep it false on a site reachable through a
// tunnel or proxy.
const SHOW_LOCAL_DETAILS = false;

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
const GIT_BINARY = '';

// SSH access (see the Help page). Leave SSH_HOST empty until the SSH server is set up;
// after that it's the name people connect to, such as 'localhost'.
const SSH_HOST = '';
const SSH_USER = 'git';
const SSH_PORT = 22;
const SSH_FOLDER = 'C:/ProgramData/localgit-ssh';
