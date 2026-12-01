<?php
declare(strict_types=1);

namespace pages\home;

use common\web\PasswordGate;
use models\CurrentUser;
use QuickDRY\Utilities\HTTP;
use QuickDRY\Utilities\RateLimit;
use QuickDRY\Web\BasePage;
use QuickDRY\Web\Session;

/**
 * The home page is the sign-in form. There is deliberately no registration.
 */
class home extends BasePage
{
    private const int WINDOW_SECONDS = 900;
    /** failed attempts allowed per window, for one address trying one email, and for one address */
    private const int MAX_PER_EMAIL = 5;
    private const int MAX_PER_IP = 20;

    /** what was typed, to refill the form after a failed attempt */
    public static string $Email = '';

    public static function Init(): void
    {
        parent::Init();
        self::setMasterPage(MASTERPAGE_PUBLIC);
        self::setMetaTitle('Sign in');
    }

    public static function Get(): void
    {
        if (CurrentUser::ID()) {
            HTTP::Redirect(CurrentUser::MustChangePassword() ? PasswordGate::CHANGE_PAGE : '/dashboard');
        }

        self::$Email = (string)Session::Get('signin_email');
        Session::Set('signin_email', null);
    }

    public static function Post(): void
    {
        $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

        $ip = RateLimit::IP();
        $pair = $ip . ' ' . $email;
        if (RateLimit::TooMany('signin_email', $pair, self::MAX_PER_EMAIL, self::WINDOW_SECONDS)
            || RateLimit::TooMany('signin_ip', $ip, self::MAX_PER_IP, self::WINDOW_SECONDS)) {
            self::Fail($email, RateLimit::MESSAGE);
        }

        if ($email === '' || $password === '') {
            self::Fail($email, 'Enter your email address and password.');
        }

        if (!CurrentUser::SignIn($email, $password)) {
            RateLimit::Hit('signin_email', $pair, self::WINDOW_SECONDS);
            RateLimit::Hit('signin_ip', $ip, self::WINDOW_SECONDS);
            self::Fail($email, 'The email address or password is incorrect.');
        }

        RateLimit::Clear('signin_email', $pair);
        // an account made on the command line has to choose its own password first
        HTTP::Redirect(CurrentUser::MustChangePassword() ? PasswordGate::CHANGE_PAGE : '/dashboard');
    }

    /** Redirect rather than render, so reloading doesn't resend the password */
    private static function Fail(string $email, string $message): never
    {
        Session::Set('signin_email', mb_substr($email, 0, 254));
        HTTP::RedirectError($message, '/home');
        exit; // RedirectError only returns on the command line
    }
}
