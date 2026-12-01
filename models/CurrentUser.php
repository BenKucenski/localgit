<?php
declare(strict_types=1);

namespace models;

use common\users\UserAccount;
use QuickDRY\Interfaces\ICurrentUser;
use SensitiveParameter;

/**
 * Who is signed in. The session holds the email and a fingerprint of the password hash, and
 * both are checked against the account file, so deleting an account or giving it a new
 * password ends its sessions.
 */
class CurrentUser implements ICurrentUser
{
    private const string SESSION_EMAIL = 'user';
    private const string SESSION_STAMP = 'user_stamp';

    public static function Account(): ?UserAccount
    {
        $email = $_SESSION[self::SESSION_EMAIL] ?? null;
        $stamp = $_SESSION[self::SESSION_STAMP] ?? null;
        if (!is_string($email) || !is_string($stamp)) {
            return null;
        }

        $account = UserAccount::Find($email);
        return $account && hash_equals(self::Stamp($account), $stamp) ? $account : null;
    }

    /** The signed-in email address, or null. QuickDRY treats non-null as signed in. */
    public static function ID(): ?string
    {
        return self::Account()?->Email;
    }

    /** True when someone is signed in and still has to choose their own password */
    public static function MustChangePassword(): bool
    {
        return self::Account()?->MustChangePassword === true;
    }

    /**
     * After the signed-in person changes their password: keeps this session going with the new
     * password's stamp. Every other session has the old stamp, so those end.
     */
    public static function PasswordChanged(UserAccount $account): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION[self::SESSION_EMAIL] = $account->Email;
        $_SESSION[self::SESSION_STAMP] = self::Stamp($account);
        unset($_SESSION['csrf_token']);
    }

    /**
     * @return bool false when the email or password is wrong (which one isn't revealed)
     */
    public static function SignIn(string $email, #[SensitiveParameter] string $password): bool
    {
        $account = UserAccount::Authenticate($email, $password);
        if (!$account) {
            return false;
        }

        // a new session id and CSRF token, so nothing set up before sign-in carries over
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION = [
            self::SESSION_EMAIL => $account->Email,
            self::SESSION_STAMP => self::Stamp($account),
        ];
        return true;
    }

    public static function SignOut(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            $cookie = session_get_cookie_params();
            unset($cookie['lifetime']);
            setcookie(session_name(), '', ['expires' => 1] + $cookie);
            session_destroy();
        }
    }

    /**
     * Replace with your own role lookup. Generated models let ROLE_ID_ADMIN see and change every
     * row, and generated /manage pages are admin-only, so never return true for roles the signed-in
     * user doesn't have.
     */
    public static function Is(?array $role_ids): bool
    {
        return false;
    }

    private static function Stamp(UserAccount $account): string
    {
        return hash('sha256', $account->PasswordHash);
    }
}
