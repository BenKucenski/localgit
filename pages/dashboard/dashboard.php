<?php
declare(strict_types=1);

namespace pages\dashboard;

use QuickDRY\Web\BasePage;

/**
 * Signed-in users only: MASTERPAGE_USER is listed as a secure master page in index.php.
 */
class dashboard extends BasePage
{
    public static function Init(): void
    {
        parent::Init();
        self::setMasterPage(MASTERPAGE_USER);
        self::setMetaTitle('Dashboard');
    }
}
