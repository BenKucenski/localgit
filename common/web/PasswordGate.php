<?php
declare(strict_types=1);

namespace common\web;

/**
 * Someone who still has to choose a password of their own can open the Change Password page
 * and sign out, and nothing else.
 */
final class PasswordGate
{
    /** pages open to someone who must change their password */
    private const array ALLOWED = ['/password', '/signout'];

    public const string CHANGE_PAGE = '/password';

    /**
     * @param string $page the page being opened, as Web::$CurrentPage has it
     * @param bool $mustChangePassword whether the signed-in person has to choose a new password
     */
    public static function MustRedirect(string $page, bool $mustChangePassword): bool
    {
        if (!$mustChangePassword) {
            return false;
        }
        $page = strtolower(rtrim($page, '/'));

        return !in_array($page === '' ? '/' : $page, self::ALLOWED, true);
    }
}
