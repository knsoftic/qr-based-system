<?php

namespace App\Support;

/**
 * Cloudflare's published edge ranges (https://www.cloudflare.com/ips/).
 * TRUSTED_PROXIES=cloudflare trusts forwarded headers only from these, so a
 * request that reaches the server directly cannot fake its client IP (and
 * slip past a merchant's IP allowlist) with an X-Forwarded-For header.
 */
final class CloudflareIps
{
    public const RANGES = [
        // IPv4
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        // IPv6
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
        '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    /**
     * Expand a TRUSTED_PROXIES value: "*", or a comma list of IPs / CIDRs
     * where the word "cloudflare" stands for the ranges above.
     *
     * @return string|list<string>
     */
    public static function expand(string $value): string|array
    {
        if (trim($value) === '*') {
            return '*';
        }

        $list = [];
        foreach (array_filter(array_map('trim', explode(',', $value))) as $item) {
            array_push($list, ...(strtolower($item) === 'cloudflare' ? self::RANGES : [$item]));
        }

        return array_values(array_unique($list));
    }
}
