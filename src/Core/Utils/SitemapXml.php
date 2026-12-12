<?php

namespace HashtagCms\Core\Utils;

use Illuminate\Http\Request;

/**
 * Turns {@see \HashtagCms\Core\Main\SitemapLoader} data into a sitemap.xml document. Each address comes from
 * {@see CanonicalUrl}, so the sitemap lists exactly the URLs the pages name as canonical; with more than one language,
 * each entry also carries its xhtml:link hreflang alternates and an x-default.
 */
class SitemapXml
{
    public static function render(array $data, ?Request $request = null, bool $hreflang = true): string
    {
        $builder = new CanonicalUrl(
            CanonicalUrl::baseFor($data['domain'] ?? null, $data['canonicalBase'] ?? null, $request ?? request()),
            (string) ($data['defaultLang'] ?? ''), (string) ($data['defaultPlatform'] ?? ''),
            (array) ($data['langs'] ?? []), (array) ($data['platforms'] ?? []), (string) ($data['defaultCategory'] ?? '')
        );
        $defaultLang = $builder->defaultLang();

        $out = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n";
        foreach ((array) ($data['urls'] ?? []) as $entry) {
            $langs = array_values((array) ($entry['langs'] ?? []));
            $platform = (string) ($entry['platform'] ?? '');
            $path = (string) ($entry['path'] ?? '');
            $alternates = [];
            if ($hreflang && count($langs) > 1) {
                foreach ($langs as $l) {
                    $alternates[$l] = $builder->url($l, $platform, $path);
                }
                $alternates['x-default'] = $builder->url(in_array($defaultLang, $langs, true) ? $defaultLang : $langs[0], $platform, $path);
            }
            foreach ($langs as $lang) {
                $out .= "  <url>\n    <loc>".self::e($builder->url($lang, $platform, $path))."</loc>\n";
                if (! empty($entry['lastmod'])) {
                    $out .= '    <lastmod>'.self::e((string) $entry['lastmod'])."</lastmod>\n";
                }
                foreach ($alternates as $hl => $href) {
                    $out .= '    <xhtml:link rel="alternate" hreflang="'.self::e((string) $hl).'" href="'.self::e($href)."\"/>\n";
                }
                $out .= "  </url>\n";
            }
        }

        return $out."</urlset>\n";
    }

    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
