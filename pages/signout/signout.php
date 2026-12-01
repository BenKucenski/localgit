<?php
declare(strict_types=1);

namespace pages\signout;

use models\CurrentUser;
use QuickDRY\Utilities\HTTP;
use QuickDRY\Web\BasePage;

/**
 * Signing out takes a POST with the CSRF token, so another site can't sign you out.
 */
class signout extends BasePage
{
    public static function Get(): void
    {
        HTTP::Redirect('/home');
    }

    public static function Post(): void
    {
        CurrentUser::SignOut();
        HTTP::Redirect('/home');
    }
}
