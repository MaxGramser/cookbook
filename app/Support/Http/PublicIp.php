<?php

namespace App\Support\Http;

use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Tells whether an IP address is an ordinary public one.
 *
 * Everything this server can reach but an outsider cannot is refused:
 * loopback, private networks, link-local (which holds the cloud metadata
 * address 169.254.169.254), carrier NAT, and IPv6 forms that carry an IPv4
 * address inside them.
 */
final class PublicIp
{
    /**
     * @var list<string>
     */
    private const BLOCKED_IPV4 = [
        '0.0.0.0/8',
        '10.0.0.0/8',
        '100.64.0.0/10',
        '127.0.0.0/8',
        '169.254.0.0/16',
        '172.16.0.0/12',
        '192.0.0.0/24',
        '192.0.2.0/24',
        '192.88.99.0/24',
        '192.168.0.0/16',
        '198.18.0.0/15',
        '198.51.100.0/24',
        '203.0.113.0/24',
        '224.0.0.0/4',
        '240.0.0.0/4',
    ];

    /**
     * Public IPv6 lives in 2000::/3. These parts of it are tunnels,
     * documentation or protocol ranges, so they are refused as well.
     *
     * @var list<string>
     */
    private const BLOCKED_IPV6 = [
        '2001::/23',
        '2001:db8::/32',
        '2002::/16',
        '3fff::/20',
    ];

    public static function isPublic(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return ! IpUtils::checkIp($ip, self::BLOCKED_IPV4);
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            return IpUtils::checkIp($ip, '2000::/3') && ! IpUtils::checkIp($ip, self::BLOCKED_IPV6);
        }

        return false;
    }
}
