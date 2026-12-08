<?php

namespace HashtagCms\Core\Utils;

/**
 * How a request's host is compared with a site's domain and with config('hashtagcms.domains'): the scheme, any path,
 * the port and a leading "www." don't count, and case doesn't either. So "https://www.example.com:8443/" and
 * "example.com" are the same site.
 */
class SiteHosts
{
    /** The bare host ("example.com"), or '' when there is none. */
    public static function normalize(?string $value): string
    {
        $s = strtolower(trim((string) $value));
        if ($s === '') {
            return '';
        }
        if (($p = strpos($s, '://')) !== false) {
            $s = substr($s, $p + 3);
        }
        $s = preg_split('/[\/?#]/', $s, 2)[0];
        if (($at = strrpos($s, '@')) !== false) {
            $s = substr($s, $at + 1);
        }
        if (str_starts_with($s, '[')) { // IPv6 literal: [::1]:8080
            $end = strpos($s, ']');
            $s = $end !== false ? substr($s, 0, $end + 1) : $s;
        } elseif (($colon = strpos($s, ':')) !== false) {
            $s = substr($s, 0, $colon);
        }
        $s = rtrim($s, '.');
        if (str_starts_with($s, 'www.')) {
            $s = substr($s, 4);
        }

        return $s;
    }

    /** Whether two hosts or domains name the same site. */
    public static function same(?string $a, ?string $b): bool
    {
        $na = self::normalize($a);

        return $na !== '' && $na === self::normalize($b);
    }

    /** The context config('hashtagcms.domains') gives $host (port and "www." ignored), or ''. */
    public static function contextFor(?array $domains, ?string $host): string
    {
        if (empty($domains) || $host === null || $host === '') {
            return '';
        }
        if (isset($domains[$host]) && $domains[$host] !== '') {
            return (string) $domains[$host];
        }
        foreach ($domains as $domain => $context) {
            if ($context !== null && $context !== '' && self::same((string) $domain, $host)) {
                return (string) $context;
            }
        }

        return '';
    }
}
