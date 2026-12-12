<?php

namespace HashtagCms\Core\Main;

use HashtagCms\Core\Utils\CanonicalUrl;
use HashtagCms\Models\Lang;
use HashtagCms\Models\Platform;
use HashtagCms\Models\Site;
use HashtagCms\Models\SiteProp;
use Illuminate\Support\Facades\DB;

/**
 * What a site's sitemap lists, as plain data: the API answers it as JSON (sites/v1/sitemap), and the frontend turns it
 * into /sitemap.xml with {@see \HashtagCms\Core\Utils\SitemapXml}, building every address with {@see CanonicalUrl}.
 *
 * Listed: every published category linked to the site, on each platform it is linked to, and every published page
 * (category/page) under one of them. Left out: anything that needs a login, is hidden from listings
 * (exclude_in_listing), is outside its publish_at/expire_at window, or is deleted; a category whose URL pattern needs a
 * value ({link_rewrite} without "?"), since its bare address has nothing to show; and, per language, a row with no text
 * in that language or whose meta robots says noindex.
 */
class SitemapLoader
{
    /** The sitemap protocol's limit for one file. */
    public const MAX_URLS = 50000;

    /**
     * @return array{domain: ?string, canonicalBase: ?string, defaultLang: string, defaultPlatform: string,
     *     defaultCategory: string, langs: array<int, string>, platforms: array<int, string>,
     *     urls: array<int, array{platform: string, path: string, langs: array<int, string>, lastmod: ?string}>}
     */
    public function load(Site $site): array
    {
        $langRows = $site->language()->orderBy('langs.id')->get(['langs.id', 'langs.iso_code']);
        $langs = $langRows->pluck('iso_code', 'id')->all();          // id => iso
        $platformRows = $site->platform()->get(['platforms.id', 'platforms.link_rewrite']);
        $platforms = $platformRows->pluck('link_rewrite', 'id')->all(); // id => link_rewrite
        $defaultLang = (string) Lang::where('id', $site->lang_id)->value('iso_code');
        $defaultPlatform = (string) Platform::where('id', $site->platform_id)->value('link_rewrite');
        $defaultCategory = (string) DB::table('categories')->where('id', $site->category_id)->value('link_rewrite');
        $canonicalBase = SiteProp::where('site_id', $site->id)->where('name', CanonicalUrl::BASE_PROP)
            ->orderByRaw('CASE WHEN platform_id = ? THEN 0 ELSE 1 END', [$site->platform_id])->value('value');

        $now = now();
        $live = function ($q, string $table) use ($now) {
            $q->where("$table.publish_status", 1)
                ->where("$table.required_login", 0)
                ->whereNull("$table.deleted_at")
                ->where(fn ($w) => $w->whereNull("$table.publish_at")->orWhere("$table.publish_at", '<=', $now))
                ->where(fn ($w) => $w->whereNull("$table.expire_at")->orWhere("$table.expire_at", '>', $now));
        };

        // Categories on each platform they are linked to.
        $categoryQuery = DB::table('category_site')
            ->join('categories', 'categories.id', '=', 'category_site.category_id')
            ->where('category_site.site_id', $site->id)
            ->whereNull('category_site.deleted_at')
            ->whereIn('category_site.platform_id', array_keys($platforms) ?: [0])
            ->select('categories.id', 'categories.link_rewrite', 'categories.link_rewrite_pattern', 'categories.updated_at',
                'category_site.platform_id', 'category_site.exclude_in_listing')
            ->orderBy('category_site.position')->orderBy('categories.id');
        $live($categoryQuery, 'categories');
        $categories = $categoryQuery->get();

        $categoryLangs = $this->indexableLangs('category_langs', 'category_id', $categories->pluck('id')->unique()->all(), $langs);

        $urls = [];
        $platformsOfCategory = [];   // category id => [platform id => link_rewrite], for its pages
        foreach ($categories as $c) {
            $platformsOfCategory[$c->id][$c->platform_id] = $c->link_rewrite;
            if ((int) $c->exclude_in_listing === 1 || self::needsValue($c->link_rewrite_pattern)) {
                continue;
            }
            $this->add($urls, $platforms[$c->platform_id] ?? null, $c->link_rewrite, $categoryLangs[$c->id] ?? [], $c->updated_at);
        }

        // Pages (category/page), on the page's own platform or else every platform of its category.
        if ($platformsOfCategory) {
            $pageQuery = DB::table('pages')
                ->where('site_id', $site->id)
                ->whereIn('category_id', array_keys($platformsOfCategory))
                ->where(fn ($w) => $w->whereNull('exclude_in_listing')->orWhere('exclude_in_listing', 0))
                ->whereNotNull('link_rewrite')->where('link_rewrite', '<>', '')
                ->select('id', 'category_id', 'platform_id', 'link_rewrite', 'updated_at')
                ->orderBy('category_id')->orderBy('position')->orderBy('id');
            $live($pageQuery, 'pages');
            $pages = $pageQuery->get();
            $pageLangs = $this->indexableLangs('page_langs', 'page_id', $pages->pluck('id')->all(), $langs);
            foreach ($pages as $p) {
                $onPlatforms = $platformsOfCategory[$p->category_id];
                if ($p->platform_id !== null) {
                    $onPlatforms = array_intersect_key($onPlatforms, [$p->platform_id => true]);
                }
                foreach ($onPlatforms as $platformId => $categoryPath) {
                    $this->add($urls, $platforms[$platformId] ?? null, trim($categoryPath, '/').'/'.$p->link_rewrite,
                        $pageLangs[$p->id] ?? [], $p->updated_at);
                }
            }
        }

        return [
            'domain' => $site->domain,
            'canonicalBase' => $canonicalBase,
            'defaultLang' => $defaultLang,
            'defaultPlatform' => $defaultPlatform,
            'defaultCategory' => $defaultCategory,
            'langs' => array_values($langs),
            'platforms' => array_values($platforms),
            'urls' => array_slice(array_values($urls), 0, self::MAX_URLS),
        ];
    }

    /** True for a URL pattern with a required value, such as "{link_rewrite}" (but not "{link_rewrite?}"). */
    public static function needsValue(?string $pattern): bool
    {
        return $pattern !== null && preg_match('/\{[^}?]+\}/', $pattern) === 1;
    }

    /** @param  array<int, string>  $langs  lang id => iso, in order */
    private function indexableLangs(string $table, string $key, array $ids, array $langs): array
    {
        if (! $ids || ! $langs) {
            return [];
        }
        $rows = DB::table($table)->whereIn($key, $ids)->whereIn('lang_id', array_keys($langs))->whereNull('deleted_at')
            ->get([$key, 'lang_id', 'meta_robots']);
        $out = [];
        foreach ($rows as $r) {
            if (stripos((string) $r->meta_robots, 'noindex') !== false) {
                continue;
            }
            $out[$r->{$key}][$r->lang_id] = $langs[$r->lang_id];
        }
        // Keep the site's language order.
        foreach ($out as $id => $byLang) {
            $out[$id] = array_values(array_intersect_key($langs, $byLang));
        }

        return $out;
    }

    private function add(array &$urls, ?string $platform, ?string $path, array $langs, mixed $updatedAt): void
    {
        if ($platform === null || $langs === [] || count($urls) >= self::MAX_URLS) {
            return;
        }
        $path = trim(preg_replace('#/{2,}#', '/', (string) $path), '/');
        $key = $platform.'|'.$path;
        $lastmod = $updatedAt ? substr((string) $updatedAt, 0, 10) : null;
        if (isset($urls[$key])) {   // the same address twice (a category on two rows): merge
            $urls[$key]['langs'] = array_values(array_unique(array_merge($urls[$key]['langs'], $langs)));
            $urls[$key]['lastmod'] = max((string) $urls[$key]['lastmod'], (string) $lastmod) ?: null;

            return;
        }
        $urls[$key] = ['platform' => $platform, 'path' => $path, 'langs' => array_values($langs), 'lastmod' => $lastmod];
    }
}
