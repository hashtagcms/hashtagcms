<?php

namespace HashtagCms\Http\Controllers;

use HashtagCms\Core\Main\SitemapLoader;
use HashtagCms\Core\Utils\CacheKeys;
use HashtagCms\Core\Utils\SiteHosts;
use HashtagCms\Core\Utils\SitemapXml;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * /sitemap.xml for the site on the request's domain: its canonical URLs, from the database or, when the frontend runs
 * on the external API, from the API's sites/v1/sitemap. Turned off with config hashtagcms.seo.sitemap.
 */
class SitemapController extends Controller
{
    public function index(Request $request): Response
    {
        if (! config('hashtagcms.seo.sitemap', true)) {
            abort(404);
        }
        $infoLoader = app()->HashtagCms->infoLoader();
        $domain = $request->getHost();
        $context = SiteHosts::contextFor((array) config('hashtagcms.domains'), $domain);
        $external = app()->HashtagCms->useExternalApi();

        if ($external) {
            if (empty($context)) {
                $context = (string) config('hashtagcms.context');
            }
            $load = fn () => $this->fromApi($context);
        } else {
            if (! $infoLoader->isSiteInstalled()) {
                abort(503);
            }
            $site = $infoLoader->geSiteInfoByContextAndDomain($context ?: (string) config('hashtagcms.context'), $domain, htcms_get_domain_path());
            if ($site === null) {
                abort(404);
            }
            $context = $site->context;
            $load = fn () => (new SitemapLoader())->load($site);
        }

        $minutes = (int) config('hashtagcms.seo.sitemap_cache_ttl', 60);
        $key = ($external ? CacheKeys::EXTERNAL_SITEMAP : CacheKeys::SITEMAP).'_'.$context;
        $data = $minutes > 0 && config('hashtagcms.enable_cache') !== false
            ? Cache::remember($key, now()->addMinutes($minutes), $load)
            : $load();

        $xml = SitemapXml::render($data, $request, (bool) config('hashtagcms.seo.hreflang', true));

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    private function fromApi(string $context): array
    {
        $response = Http::timeout((int) config('hashtagcms.externals.external_service_timeout', 5))
            ->acceptJson()->get((string) config('hashtagcms.externals.sitemap_api'), ['site' => $context]);
        if (! $response->successful() || ! is_array($response->json('urls'))) {
            logger()->error('Sitemap not loaded from the API: '.$response->status());
            abort(503);
        }

        return $response->json();
    }
}
