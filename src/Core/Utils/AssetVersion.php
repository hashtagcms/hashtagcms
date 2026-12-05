<?php

namespace HashtagCms\Core\Utils;

/**
 * The frontend asset version (FE_RESOURCE_VERSION): the "?v=" added to theme CSS, JS and image addresses so that
 * browsers and CDNs fetch new files after a release. Bump it with `php artisan cms:version-bump`.
 *
 * In theme and category header/footer content write it as %{version}%, e.g. %{css_path}%/app.css?v=%{version}%.
 * When no version is set, "?v=%{version}%" (or "&v=", "version=") is removed, so the address stays clean.
 */
class AssetVersion
{
    public const PLACEHOLDER = '%{version}%';

    /** The configured frontend asset version, or '' when none is set. */
    public static function current(): string
    {
        $version = trim((string) config('hashtagcms.info.version', ''));

        return $version !== '' ? $version : trim((string) config('hashtagcms.fe_resource_version', ''));
    }

    /** Replaces %{version}% in $str; with no version, drops the whole "?v=%{version}%" parameter. */
    public static function replace(?string $str, ?string $version = null): ?string
    {
        if ($str === null || $str === '' || !str_contains($str, self::PLACEHOLDER)) {
            return $str;
        }
        $version = $version ?? self::current();
        if ($version === '') {
            // "a.css?v=%{version}%&x=1" -> "a.css?x=1"; "a.css?v=%{version}%" -> "a.css"; "a.css?x=1&v=%{version}%" -> "a.css?x=1"
            $str = preg_replace('/\?(?:v|version)=%\{version\}%&/', '?', $str);
            $str = preg_replace('/[?&](?:v|version)=%\{version\}%/', '', $str);
        }

        return str_replace(self::PLACEHOLDER, rawurlencode($version), $str);
    }

    /** Adds "?v=<version>" (or "&v=") to $url; leaves it alone when no version is set. */
    public static function append(string $url, ?string $version = null): string
    {
        $version = $version ?? self::current();
        if ($version === '' || $url === '') {
            return $url;
        }
        $fragment = '';
        if (($hash = strpos($url, '#')) !== false) {
            $fragment = substr($url, $hash);
            $url = substr($url, 0, $hash);
        }

        return $url . (str_contains($url, '?') ? '&' : '?') . 'v=' . rawurlencode($version) . $fragment;
    }
}
