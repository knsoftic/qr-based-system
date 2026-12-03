<?php

namespace App\Support;

/**
 * Prevents server-side request forgery through merchant callback URLs:
 * only http(s) URLs whose host resolves to public IP addresses are allowed.
 */
class UrlGuard
{
    /** @var (\Closure(string): list<string>)|null DNS lookup override (tests). */
    private static ?\Closure $resolver = null;

    /**
     * Replace the DNS lookup (host => IPs). Tests use it so they never depend
     * on the network; null restores the real lookup.
     *
     * @param  (callable(string): list<string>)|null  $resolver
     */
    public static function resolveUsing(?callable $resolver): void
    {
        self::$resolver = $resolver ? \Closure::fromCallable($resolver) : null;
    }

    /** Validation rule: the value must be a public http(s) URL. */
    public static function rule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            if (! self::isAllowed((string) $value)) {
                $fail('The callback URL must be a public http(s) address.');
            }
        };
    }

    public static function isAllowed(string $url): bool
    {
        $parts = parse_url($url);

        if (! $parts || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])) {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        if (config('gateway.allow_private_callbacks')) {
            return true;
        }

        $host = trim($parts['host'], '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP)
            ? [$host]
            : (self::$resolver ? (self::$resolver)($host) : (gethostbynamel($host) ?: []));

        if ($ips === []) {
            return false;
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }

        return true;
    }
}
