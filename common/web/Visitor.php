<?php
declare(strict_types=1);

namespace common\web;

use QuickDRY\Web\Server;

final class Visitor
{
    /**
     * Whether the browser is on this computer. Server::REMOTE_ADDR() sees through a proxy on
     * this computer, as long as it sends X-Forwarded-For.
     */
    public static function IsLocal(): bool
    {
        $address = (string)Server::REMOTE_ADDR();
        return $address === '::1' || Server::IPInRange($address, '127.0.0.0/8');
    }
}
