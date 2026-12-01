<?php
declare(strict_types=1);

namespace common\web;

use QuickDRY\Web\Server;

/**
 * Whether a page may show details of the computer localgit runs on: folder paths, the
 * account name and the server setup directions.
 */
final class Visitor
{
    /** headers that proxies and tunnels add */
    private const array FORWARDING_HEADERS = [
        'HTTP_FORWARDED', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED_HOST', 'HTTP_X_FORWARDED_PROTO',
        'HTTP_X_REAL_IP', 'HTTP_VIA', 'HTTP_CF_CONNECTING_IP', 'HTTP_CF_RAY', 'HTTP_TRUE_CLIENT_IP',
    ];

    /**
     * Off unless env.php sets SHOW_LOCAL_DETAILS to true, which a public site must not do.
     *
     * The address check alone isn't enough: a tunnel connects from this computer, so its
     * visitors look local. So even when the setting is on, a request carrying any proxy or
     * tunnel header is refused, whatever address it claims. A tunnel that adds no headers
     * can't be told apart, which is why the setting is off by default.
     */
    public static function MaySeeLocalDetails(?bool $setting = null): bool
    {
        $setting ??= defined('SHOW_LOCAL_DETAILS') && constant('SHOW_LOCAL_DETAILS') === true;

        return $setting && self::IsDirectFromThisComputer($_SERVER);
    }

    public static function IsDirectFromThisComputer(array $server): bool
    {
        foreach (self::FORWARDING_HEADERS as $header) {
            if (isset($server[$header])) {
                return false;
            }
        }
        $address = Server::NormalizeIP($server['REMOTE_ADDR'] ?? null);

        return $address !== null && ($address === '::1' || Server::IPInRange($address, '127.0.0.0/8'));
    }
}
