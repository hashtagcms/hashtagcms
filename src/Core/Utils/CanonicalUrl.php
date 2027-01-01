<?php

namespace HashtagCms\Core\Utils;

use HashtagCms\Models\Category;
use HashtagCms\Models\Lang;
use HashtagCms\Models\Platform;
use HashtagCms\Models\Site;
use HashtagCms\Models\SiteProp;
use Illuminate\Http\Request;

/**
 * One address per page. The canonical link, the hreflang links, the sitemap, the load-data API and the redirect from a
 * default /{lang}/{platform} prefix are all built here, so they always agree.
 *
 * - The default language and platform are left out: /blog, not /en/web/blog.
 * - When either one is not the default, both stay (/hi/web/blog, /en/android/blog), so a URL is never ambiguous.
 * - Both also stay when the page's first segment is itself a language code or a platform (a category named "hi"),
 *   because the short form would be read as that language.
 * - The site's default category is the site root: / (or /hi/web for another language).
 * - ?page=N is kept only above page 1. Every other query parameter (utm_*, sorting, ...) is dropped.
 *
 * The address starts with the site's base: the site prop "canonical_base" when it is set (for a headless frontend
 * on another domain, or to pin the scheme), else the request's own scheme, host and port when the request host is the
 * site's Domain (www and port ignored), else the site's Domain.
 */
final class CanonicalUrl
{
    /** Site prop that pins the base of every canonical URL, such as https://www.example.com */
    public const BASE_PROP = 'canonical_base';

    /** @var string[] */
    private array $langCodes;

    /** @var string[] */
    private array $platformCodes;

    /**
     * @param  string  $base  scheme, host, optional port and path, no trailing slash: https://www.example.com
     * @param  string[]  $langCodes  the site's language ISO codes
     * @param  string[]  $platformCodes  the site's platform link rewrites
     * @param  string  $defaultCategory  link rewrite of the site's default category (its page is the site root)
     */
    public function __construct(
        private string $base,
        private string $defaultLang,
        private string $defaultPlatform,
        array $langCodes = [],
        array $platformCodes = [],
        private string $defaultCategory = '',
    ) {
        $this->base = rtrim($base, '/');
        $this->langCodes = array_values(array_filter(array_map('strval', $langCodes), fn ($c) => $c !== ''));
        $this->platformCodes = array_values(array_filter(array_map('strval', $platformCodes), fn ($c) => $c !== ''));
        $this->defaultCategory = trim($defaultCategory, '/');
    }

    /**
     * From the site config the frontend loads (site-configs API shape: site, defaultData, langs, platforms, props).
     */
    public static function fromConfig(array $config, ?Request $request = null): ?self
    {
        $site = $config['site'] ?? null;
        $defaults = $config['defaultData'] ?? null;
        if (! is_array($site) || ! is_array($defaults)) {
            return null;
        }
        $langs = $config['langs'] ?? $config['lang'] ?? [];
        $platforms = $config['platforms'] ?? $config['platformData'] ?? [];

        $defaultLang = '';
        foreach ($langs as $lang) {
            if (($lang['id'] ?? null) == ($defaults['langId'] ?? null)) {
                $defaultLang = (string) ($lang['isoCode'] ?? '');
            }
        }
        $defaultPlatform = '';
        foreach ($platforms as $platform) {
            if (($platform['id'] ?? null) == ($defaults['platformId'] ?? null)) {
                $defaultPlatform = (string) ($platform['linkRewrite'] ?? '');
            }
        }
        $defaultCategory = (string) ($defaults['category']['linkRewrite'] ?? '');
        if ($defaultCategory === '' && isset($defaults['categoryId'])) {
            foreach ($config['categories'] ?? [] as $category) {
                if (($category['id'] ?? null) == $defaults['categoryId']) {
                    $defaultCategory = (string) ($category['linkRewrite'] ?? '');
                }
            }
        }

        return new self(
            self::baseFor($site['domain'] ?? null, self::propValue($config['props'] ?? [], self::BASE_PROP), $request),
            $defaultLang,
            $defaultPlatform,
            array_map(fn ($l) => $l['isoCode'] ?? '', $langs),
            array_map(fn ($p) => $p['linkRewrite'] ?? '', $platforms),
            $defaultCategory,
        );
    }

    /** From the database. */
    public static function forSite(Site $site, ?Request $request = null): self
    {
        return new self(
            self::baseFor($site->domain, self::baseProp($site), $request),
            (string) Lang::where('id', $site->lang_id)->value('iso_code'),
            (string) Platform::where('id', $site->platform_id)->value('link_rewrite'),
            $site->language()->orderBy('langs.id')->pluck('langs.iso_code')->all(),
            $site->platform()->pluck('platforms.link_rewrite')->all(),
            (string) Category::withoutGlobalScopes()->where('id', $site->category_id)->value('link_rewrite'),
        );
    }

    /** The site prop "canonical_base", the default platform's first. */
    public static function baseProp(Site $site): ?string
    {
        return SiteProp::where('site_id', $site->id)->where('name', self::BASE_PROP)
            ->orderByRaw('CASE WHEN platform_id = ? THEN 0 ELSE 1 END', [$site->platform_id])->value('value');
    }

    /**
     * The base every canonical URL starts with (see the class comment), without a trailing slash.
     */
    public static function baseFor(?string $siteDomain, ?string $canonicalBase = null, ?Request $request = null): string
    {
        $request ??= request();
        $scheme = $request->getScheme() ?: 'https';

        $canonicalBase = trim((string) $canonicalBase);
        if ($canonicalBase !== '') {
            return rtrim(str_contains($canonicalBase, '://') ? $canonicalBase : $scheme.'://'.ltrim($canonicalBase, '/'), '/');
        }

        $requestRoot = rtrim($request->getSchemeAndHttpHost().$request->getBaseUrl(), '/');
        $domain = trim((string) $siteDomain);
        if ($domain === '' || SiteHosts::same($domain, $request->getHost())) {
            return $requestRoot;
        }
        $host = preg_split('/[\/?#]/', preg_replace('#^[a-z][a-z0-9+.-]*://#i', '', $domain), 2)[0];

        return rtrim($scheme.'://'.$host.$request->getBaseUrl(), '/');
    }

    /** A prop's value from a site-configs "props" list ([name, value, groupName]), or null. */
    public static function propValue(array $props, string $name): ?string
    {
        foreach ($props as $prop) {
            if (($prop['name'] ?? null) === $name) {
                return isset($prop['value']) ? (string) $prop['value'] : null;
            }
        }

        return null;
    }

    public function base(): string
    {
        return $this->base;
    }

    public function defaultLang(): string
    {
        return $this->defaultLang;
    }

    public function defaultPlatform(): string
    {
        return $this->defaultPlatform;
    }

    /** @return string[] */
    public function langCodes(): array
    {
        return $this->langCodes;
    }

    /**
     * The canonical path (without the base): "/", "/blog/my-post", "/hi/web/blog/my-post".
     */
    public function path(string $lang, string $platform, ?string $pagePath): string
    {
        $pagePath = $this->pagePath($pagePath);
        $path = $this->prefix($lang, $platform, $pagePath).($pagePath === '' ? '' : '/'.$pagePath);

        return $path === '' ? '/' : $path;
    }

    /**
     * The full canonical URL, with ?page=N only above page 1.
     */
    public function url(string $lang, string $platform, ?string $pagePath, mixed $page = null): string
    {
        $path = $this->path($lang, $platform, $pagePath);
        $url = $this->base.($path === '/' && $this->base !== '' ? '/' : $path);
        $pageNumber = self::pageNumber($page);
        if ($pageNumber > 1) {
            $url .= '?page='.$pageNumber;
        }

        return $url;
    }

    /**
     * hreflang links: one per language of the site, plus x-default (the default language), each the canonical URL of
     * this page in that language. Empty when the site has only one language.
     *
     * @return array<int, array{lang: string, href: string}>
     */
    public function alternates(string $platform, ?string $pagePath, mixed $page = null): array
    {
        if (count($this->langCodes) < 2) {
            return [];
        }
        $links = [];
        foreach ($this->langCodes as $code) {
            $links[] = ['lang' => $code, 'href' => $this->url($code, $platform, $pagePath, $page)];
        }
        if ($this->defaultLang !== '') {
            $links[] = ['lang' => 'x-default', 'href' => $this->url($this->defaultLang, $platform, $pagePath, $page)];
        }

        return $links;
    }

    /**
     * The page's path without the language and platform: trimmed of slashes, and '' for the default category.
     */
    public function pagePath(?string $pagePath): string
    {
        $pagePath = trim(preg_replace('#/{2,}#', '/', (string) $pagePath), '/');
        if ($pagePath !== '' && $this->defaultCategory !== '' && $pagePath === $this->defaultCategory) {
            return '';
        }

        return $pagePath;
    }

    /**
     * "/{lang}/{platform}" when the URL of this page needs it, else "". $pagePath is used as given (no default
     * category handling), so the redirect can fix only the prefix and keep the rest of the URL.
     */
    public function prefix(string $lang, string $platform, string $pagePath): string
    {
        $lang = $lang !== '' ? $lang : $this->defaultLang;
        $platform = $platform !== '' ? $platform : $this->defaultPlatform;
        $pagePath = trim($pagePath, '/');
        $needed = $lang !== $this->defaultLang || $platform !== $this->defaultPlatform;
        if (! $needed && $pagePath !== '') {
            $first = explode('/', $pagePath, 2)[0];
            $needed = in_array($first, $this->langCodes, true) || in_array($first, $this->platformCodes, true);
        }

        return $needed ? '/'.$lang.'/'.$platform : '';
    }

    /** A page number from ?page (1 when it is missing or not a whole number). */
    public static function pageNumber(mixed $page): int
    {
        if (is_int($page)) {
            return max(1, $page);
        }
        if (is_string($page) && ctype_digit($page)) {
            return max(1, (int) $page);
        }

        return 1;
    }
}
