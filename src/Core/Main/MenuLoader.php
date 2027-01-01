<?php

namespace HashtagCms\Core\Main;

use HashtagCms\Core\Utils\CacheKeys;
use HashtagCms\Core\Utils\CanonicalUrl;
use HashtagCms\Core\Utils\RedisCacheManager;
use HashtagCms\Models\Lang;
use HashtagCms\Models\MenuManager;
use HashtagCms\Models\Platform;
use HashtagCms\Models\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * The menus made in Menu Manager, as the API answers them (sites/v1/menus) and as htcms_get_menu() reads them.
 */
class MenuLoader
{
    /** Seconds until a frontend on the external API asks again after the API failed. */
    private const RETRY_AFTER = 60;

    /**
     * What the menus API needs, without anything that depends on the request, so that it can be cached. `path` is an
     * item's link with the /{lang}/{platform} prefix it needs ('' for an item without a path of this site).
     *
     * @param  string|null  $lang  a language's iso code; null = the site's default
     * @param  string|null  $platform  a platform's link rewrite; null = the site's default
     * @return array<string, mixed> menus, domain and canonicalBase; or message and status when something is unknown
     */
    public function load(string $context, ?string $lang = null, ?string $platform = null): array
    {
        $site = Site::where('context', $context)->first();
        if ($site === null) {
            return ['message' => 'Site not found.', 'status' => 404];
        }
        $langRow = empty($lang) ? Lang::find($site->lang_id) : Lang::where('iso_code', $lang)->first();
        if ($langRow === null) {
            return ['message' => 'Lang not found.', 'status' => 404];
        }
        $platformRow = empty($platform) ? Platform::find($site->platform_id) : Platform::where('link_rewrite', $platform)->first();
        if ($platformRow === null) {
            return ['message' => 'Platform not found.', 'status' => 404];
        }

        $canonical = CanonicalUrl::forSite($site);
        $withPath = fn (array $item): array => $item + ['path' => str_starts_with($item['link'], '/')
            ? '/'.ltrim($canonical->prefix((string) $langRow->iso_code, (string) $platformRow->link_rewrite, $item['link']).$item['link'], '/')
            : ''];
        $menus = [];
        foreach (MenuManager::trees((int) $site->id, (int) $langRow->id, (int) $site->lang_id, platformId: (int) $platformRow->id) as $group => $tree) {
            $menus[$group] = array_map(fn (array $item): array => ['child' => array_map($withPath, $item['child'])] + $withPath($item), $tree);
        }

        return ['menus' => $menus, 'domain' => $site->domain, 'canonicalBase' => CanonicalUrl::baseProp($site)];
    }

    /**
     * The answer of the menus API: every menu by name (or only $group), its items with full addresses. An item that
     * needs a login is in it, with loginRequired true: whoever shows the menu knows if the visitor is signed in.
     *
     * @param  array<string, mixed>  $loaded  from load()
     * @return array<array-key, array<int, array<string, mixed>>>
     */
    public function answer(array $loaded, Request $request, ?string $group = null, ?string $page = null): array
    {
        $base = CanonicalUrl::baseFor($loaded['domain'], $loaded['canonicalBase'], $request);
        $image = fn (string $file): string => $file === '' ? '' : url(htcms_get_media($file));
        $withUrl = function (array $item) use ($base, $image): array {
            $url = $item['path'] !== '' ? $base.$item['path'] : $item['link'];
            unset($item['path']);

            return array_merge($item, ['url' => $url, 'icon' => $image($item['icon']), 'linkTagImage' => $image($item['linkTagImage'])]);
        };

        $menus = $group === null ? $loaded['menus'] : [$group => $loaded['menus'][$group] ?? []];

        return array_map(fn (array $tree): array => self::shown($tree, $withUrl, $page), $menus);
    }

    /**
     * The items of a menu that a visitor sees: those for $page and for every page (null = whatever the page), those
     * $isAllowed says yes to, and no dropdown that has nothing in it.
     *
     * @param  array<int, array<string, mixed>>  $tree
     * @param  \Closure(array<string, mixed>): array<string, mixed>  $format  called for every item
     * @param  (\Closure(array<string, mixed>): bool)|null  $isAllowed
     * @return array<int, array<string, mixed>>
     */
    public static function shown(array $tree, \Closure $format, ?string $page = null, ?\Closure $isAllowed = null): array
    {
        $isAllowed ??= fn (array $item): bool => true;
        $menu = [];
        foreach ($tree as $item) {
            if (! $isAllowed($item) || ($page !== null && $item['page'] !== '' && $item['page'] !== $page)) {
                continue;
            }
            $child = array_values(array_filter($item['child'], $isAllowed));
            if ($item['link'] !== '' || $child !== [] || $item['type'] === 'module') {
                unset($item['child']);
                $menu[] = $format($item) + ['child' => array_map($format, $child)];
            }
        }

        return $menu;
    }

    /**
     * The cache key of load(). It has a part that changes with every change of the site's menus, because most cache
     * stores can't find the keys of a site to delete them.
     */
    public static function cacheKey(string $context, ?string $lang, ?string $platform): string
    {
        $version = RedisCacheManager::get(self::versionKey($context)) ?? '0';

        return RedisCacheManager::getApiPrefix().CacheKeys::MENUS.'_'.$version.'_'.hash('xxh128', (string) json_encode([$context, $lang, $platform]));
    }

    /**
     * The menus API reads this site's menus again. Done when an item is saved or deleted; call it after changing the
     * tables without the models. Inside a transaction it is done once more after the commit, because another request
     * can cache the old menus until then.
     */
    public static function clearCache(?int $siteId): void
    {
        $context = $siteId === null ? null : Site::withoutGlobalScopes()->whereKey($siteId)->value('context');
        if (empty($context)) {
            return;
        }
        $clear = function () use ($context): void {
            try {
                Cache::forever(self::versionKey($context), bin2hex(random_bytes(6)));
            } catch (\Throwable $e) {
                logger()->error('MenuLoader: menus cache not cleared: '.$e->getMessage());
            }
        };
        $clear();
        if (DB::transactionLevel() > 0) {
            DB::afterCommit($clear);
        }
    }

    private static function versionKey(string $context): string
    {
        return RedisCacheManager::getApiPrefix().CacheKeys::MENUS.'_version_'.hash('xxh128', $context);
    }

    /**
     * The site's menus from the menus API, for a frontend on the external API. Kept as long as the site config is.
     * Empty when the API can't be reached or doesn't have the endpoint (before 3.1.6): the page must still open.
     *
     * @return array<array-key, array<int, array<string, mixed>>>
     */
    public function fromApi(string $context, string $lang, string $platform): array
    {
        $key = RedisCacheManager::getExternalSourcePrefix().CacheKeys::EXTERNAL_MENUS.'_'.hash('xxh128', (string) json_encode([$context, $lang, $platform]));
        $kept = request()->attributes->get($key); // the header and the footer ask one after the other
        if (is_array($kept)) {
            return $kept;
        }
        $useCache = config('hashtagcms.enable_cache') !== false;
        $menus = $useCache ? Cache::get($key) : null;
        if (! is_array($menus)) {
            $menus = $this->fetch(['site' => $context, 'lang' => $lang, 'platform' => $platform]);
            if ($useCache) {
                Cache::put($key, $menus ?? [], $menus === null ? self::RETRY_AFTER
                    : now()->addMinutes((int) config('hashtagcms.externals.external_config_cache_ttl', 60)));
            }
            $menus ??= [];
        }
        request()->attributes->set($key, $menus);

        return $menus;
    }

    /**
     * @param  array<string, string>  $query
     * @return array<array-key, array<int, array<string, mixed>>>|null null when it failed; the reason is in the log
     */
    private function fetch(array $query): ?array
    {
        try {
            $response = Http::timeout((int) config('hashtagcms.externals.external_service_timeout', 5))
                ->acceptJson()->get((string) config('hashtagcms.externals.menus_api'), array_filter($query));
            if ($response->successful() && is_array($response->json('data'))) {
                return $response->json('data');
            }
            logger()->error('Menus not loaded from the API: '.$response->status());
        } catch (\Throwable $e) {
            logger()->error('Menus not loaded from the API: '.$e->getMessage());
        }

        return null;
    }
}
