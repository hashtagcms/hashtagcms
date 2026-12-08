<?php

namespace HashtagCms\Core\Utils;

/**
 * Checks the URL of a module's service call (data_handler) before the server requests it, so a module cannot be
 * used to reach cloud metadata or other hosts the server should not call (SSRF).
 *
 * Always refused: a scheme other than http/https, link-local addresses (169.254.0.0/16 and fe80::/10, which hold
 * the cloud metadata endpoints), unspecified and multicast addresses, and the known metadata host names.
 * Configurable (config hashtagcms.service_urls):
 *  - allowed_hosts: when not empty, only these hosts (a leading "*." also allows subdomains);
 *  - block_private: also refuse loopback and private networks (127/8, 10/8, 172.16/12, 192.168/16, 100.64/10,
 *    ::1, fc00::/7). Off by default, because service modules often call the site's own API or internal services.
 */
final class ServiceUrlGuard
{
    private const METADATA_HOSTS = ['metadata.google.internal', 'metadata', 'instance-data', 'instance-data.ec2.internal'];

    /** Why the URL is refused, or null when it may be called. */
    public static function refusal(?string $url): ?string
    {
        $parts = is_string($url) ? parse_url(trim($url)) : false;
        if ($parts === false || empty($parts['host'])) {
            return 'Service URL is not a valid absolute URL.';
        }
        $scheme = strtolower($parts['scheme'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true)) {
            return 'Service URL must use http or https.';
        }
        $host = strtolower(trim($parts['host'], '[]'));
        if (in_array($host, self::METADATA_HOSTS, true)) {
            return 'Service URL host is not allowed.';
        }

        $allowed = config('hashtagcms.service_urls.allowed_hosts', []);
        if (is_string($allowed)) {
            $allowed = array_filter(array_map('trim', explode(',', $allowed)));
        }
        if (!empty($allowed) && !self::hostListed($host, (array) $allowed)) {
            return 'Service URL host is not in hashtagcms.service_urls.allowed_hosts.';
        }

        $blockPrivate = (bool) config('hashtagcms.service_urls.block_private', false);
        foreach (self::addresses($host) as $ip) {
            if (self::alwaysBlocked($ip) || ($blockPrivate && self::isPrivate($ip))) {
                return 'Service URL points to an address the server may not call.';
            }
        }

        return null;
    }

    /** @throws \InvalidArgumentException when the URL is refused. */
    public static function check(?string $url): void
    {
        if (($reason = self::refusal($url)) !== null) {
            throw new \InvalidArgumentException($reason);
        }
    }

    /** Guzzle options that check every redirect target too. */
    public static function httpOptions(): array
    {
        return ['allow_redirects' => [
            'max' => 5,
            'protocols' => ['http', 'https'],
            'on_redirect' => function ($request, $response, $uri) {
                self::check((string) $uri);
            },
        ]];
    }

    private static function hostListed(string $host, array $allowed): bool
    {
        foreach ($allowed as $entry) {
            $entry = strtolower(trim((string) $entry));
            if ($entry === '') {
                continue;
            }
            if ($entry === $host || (str_starts_with($entry, '*.') && str_ends_with($host, substr($entry, 1)))) {
                return true;
            }
        }

        return false;
    }

    /** @return string[] the IPs the host resolves to (the host itself when it is an IP). */
    private static function addresses(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }
        $ips = gethostbynamel($host) ?: [];
        if (function_exists('dns_get_record')) {
            $records = @dns_get_record($host, DNS_AAAA) ?: [];
            foreach ($records as $record) {
                if (!empty($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }

        return $ips;
    }

    private static function alwaysBlocked(string $ip): bool
    {
        $ip = self::unmapIpv4($ip);
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return self::inCidr4($ip, '169.254.0.0/16') || self::inCidr4($ip, '0.0.0.0/8')
                || self::inCidr4($ip, '224.0.0.0/4') || self::inCidr4($ip, '240.0.0.0/4')
                || $ip === '100.100.100.200';
        }

        return self::inCidr6($ip, 'fe80::/10') || self::inCidr6($ip, 'ff00::/8') || self::inCidr6($ip, '::/128')
            || self::inCidr6($ip, 'fd00:ec2::254/128');
    }

    private static function isPrivate(string $ip): bool
    {
        $ip = self::unmapIpv4($ip);
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            foreach (['127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '100.64.0.0/10'] as $cidr) {
                if (self::inCidr4($ip, $cidr)) {
                    return true;
                }
            }

            return false;
        }

        return self::inCidr6($ip, '::1/128') || self::inCidr6($ip, 'fc00::/7');
    }

    /** ::ffff:a.b.c.d is checked as a.b.c.d. */
    private static function unmapIpv4(string $ip): string
    {
        if (stripos($ip, '::ffff:') === 0 && filter_var(substr($ip, 7), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return substr($ip, 7);
        }

        return $ip;
    }

    private static function inCidr4(string $ip, string $cidr): bool
    {
        [$net, $bits] = explode('/', $cidr);
        $mask = $bits == 0 ? 0 : (-1 << (32 - (int) $bits)) & 0xFFFFFFFF;

        return (ip2long($ip) & $mask) === (ip2long($net) & $mask);
    }

    private static function inCidr6(string $ip, string $cidr): bool
    {
        [$net, $bits] = explode('/', $cidr);
        $a = @inet_pton($ip);
        $b = @inet_pton($net);
        if ($a === false || $b === false || strlen($a) !== 16) {
            return false;
        }
        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        if (substr($a, 0, $bytes) !== substr($b, 0, $bytes)) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($a[$bytes]) & $mask) === (ord($b[$bytes]) & $mask);
    }
}
