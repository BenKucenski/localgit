<?php
declare(strict_types=1);

namespace common\web;

use common\users\UserAccount;

/**
 * Who runs this server. env.local.php can name one localgit account (SERVER_ADMIN_EMAIL);
 * signed in as it, the Help page shows this server's real folders and names, wherever the
 * request came from, tunnel included. Nothing else about the account is special.
 */
final class ServerAdmin
{
    /**
     * @param string|null $email the signed-in account's email, or null when signed out
     * @param string|null $configured the setting; default: the SERVER_ADMIN_EMAIL constant
     */
    public static function Is(?string $email, ?string $configured = null): bool
    {
        $configured ??= defined('SERVER_ADMIN_EMAIL') ? (string)constant('SERVER_ADMIN_EMAIL') : '';
        $configured = UserAccount::NormalizeEmail($configured);
        if ($configured === '' || $email === null || $email === '') {
            return false;
        }

        return hash_equals($configured, UserAccount::NormalizeEmail($email));
    }
}
