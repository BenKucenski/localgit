<?php
declare(strict_types=1);

namespace pages\password;

use common\users\UserAccount;
use InvalidArgumentException;
use models\CurrentUser;
use QuickDRY\Utilities\HTTP;
use QuickDRY\Utilities\RateLimit;
use QuickDRY\Web\BasePage;
use RuntimeException;

/**
 * Change your password. Anyone signed in can use it whenever they like; someone whose account
 * is marked "reset_password" (made on the command line) can use nothing else until they have
 * (see common\web\PasswordGate).
 */
class password extends BasePage
{
    private const int WINDOW_SECONDS = 900;
    /** wrong "current password" guesses allowed per window, for one account and for one address */
    private const int MAX_PER_ACCOUNT = 5;
    private const int MAX_PER_IP = 20;

    /** true while the person has to choose a new password before using anything else */
    public static bool $Forced = false;

    public static function Init(): void
    {
        parent::Init();
        self::setMasterPage(MASTERPAGE_USER);
        self::setMetaTitle('Change password');
    }

    public static function Get(): void
    {
        self::$Forced = CurrentUser::MustChangePassword();
    }

    public static function Post(): void
    {
        $account = CurrentUser::Account();
        if (!$account) {
            HTTP::Redirect('/home');
        }

        $field = static fn(string $name): string => is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
        $current = $field('current_password');
        $new = $field('new_password');
        $confirm = $field('confirm_password');

        // a stolen session shouldn't be able to guess the password and so lock the owner out
        $ip = RateLimit::IP();
        if (RateLimit::TooMany('password_account', $account->Email, self::MAX_PER_ACCOUNT, self::WINDOW_SECONDS)
            || RateLimit::TooMany('password_ip', $ip, self::MAX_PER_IP, self::WINDOW_SECONDS)) {
            self::Fail(RateLimit::MESSAGE);
        }

        if ($current === '' || $new === '' || $confirm === '') {
            self::Fail('Fill in all three boxes.');
        }
        if (!UserAccount::Authenticate($account->Email, $current)) {
            RateLimit::Hit('password_account', $account->Email, self::WINDOW_SECONDS);
            RateLimit::Hit('password_ip', $ip, self::WINDOW_SECONDS);
            self::Fail('Your current password is incorrect.');
        }
        if ($new !== $confirm) {
            self::Fail('The new password and its confirmation don\'t match.');
        }
        if ($problem = UserAccount::PasswordProblem($new)) {
            self::Fail($problem);
        }
        if ($new === $current) {
            self::Fail('Choose a password that is different from your current one.');
        }

        try {
            $changed = UserAccount::ChangePassword($account->Email, $new);
        } catch (InvalidArgumentException $e) {
            self::Fail($e->getMessage());
        } catch (RuntimeException $e) {
            error_log($e->getMessage());
            self::Fail('Your password couldn\'t be saved. Nothing was changed.');
        }

        RateLimit::Clear('password_account', $account->Email);
        CurrentUser::PasswordChanged($changed);
        HTTP::RedirectNotice('Your password was changed. Anywhere else you were signed in has been signed out.', '/dashboard');
    }

    /** Redirect rather than render, so reloading doesn't resend the passwords */
    private static function Fail(string $message): never
    {
        HTTP::RedirectError($message, '/password');
        exit; // RedirectError only returns on the command line
    }
}
