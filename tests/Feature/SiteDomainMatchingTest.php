<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Context\Resolvers\SiteConfigResolver;
use HashtagCms\Core\Main\InfoLoader;
use HashtagCms\Core\Utils\SiteHosts;
use HashtagCms\Models\Site;
use HashtagCms\Testing\TestCase;
use Illuminate\Support\Facades\DB;

/** A site is found by its domain ignoring port and "www.", one site is always served, and a miss gets a clear page. */
class SiteDomainMatchingTest extends TestCase
{
    public function test_hosts_compare_without_scheme_port_and_www(): void
    {
        $this->assertSame('example.com', SiteHosts::normalize('https://www.Example.com:8443/path?x'));
        $this->assertSame('localhost', SiteHosts::normalize('http://localhost:8000'));
        $this->assertSame('[::1]', SiteHosts::normalize('http://[::1]:8080/'));
        $this->assertSame('', SiteHosts::normalize(null));
        $this->assertTrue(SiteHosts::same('www.example.com', 'example.com:443'));
        $this->assertFalse(SiteHosts::same('shop.example.com', 'example.com'));

        $map = ['dev.hashtagcms.com' => 'htcms', 'www.shop.test:8000' => 'shop'];
        $this->assertSame('htcms', SiteHosts::contextFor($map, 'dev.hashtagcms.com'));
        $this->assertSame('htcms', SiteHosts::contextFor($map, 'www.dev.hashtagcms.com'));
        $this->assertSame('shop', SiteHosts::contextFor($map, 'shop.test'));
        $this->assertSame('', SiteHosts::contextFor($map, 'other.test'));
    }

    public function test_domain_ignoring_port_and_www_then_only_site(): void
    {
        $this->artisan('db:seed', ['--class' => 'HashtagCms\Database\Seeds\HashtagCmsDatabaseSeeder']);
        $loader = app(InfoLoader::class);
        $first = Site::first();
        DB::table('sites')->where('id', $first->id)->update(['domain' => 'https://www.main.test']);

        // One site: any domain gets it.
        $this->assertSame($first->id, $loader->geSiteInfoByContextAndDomain('', 'nowhere.test', 'http://nowhere.test')->id);

        $secondId = DB::table('sites')->insertGetId([
            'name' => 'Shop', 'context' => 'shop-match', 'domain' => 'shop-match.test',
            'category_id' => $first->category_id, 'theme_id' => $first->theme_id, 'platform_id' => $first->platform_id,
            'lang_id' => $first->lang_id, 'country_id' => $first->country_id, 'currency_id' => $first->currency_id,
        ]);
        try {
            $this->assertSame($first->id, $loader->geSiteInfoByContextAndDomain('', 'main.test', 'http://main.test:8000')->id);
            $this->assertSame($secondId, $loader->geSiteInfoByContextAndDomain('', 'www.shop-match.test', 'https://www.shop-match.test:8443')->id);
            // Several sites, no domain and no context: no site.
            $this->assertNull($loader->geSiteInfoByContextAndDomain('', 'nowhere.test', 'http://nowhere.test'));
            $this->assertSame($secondId, $loader->geSiteInfoByContextAndDomain('shop-match', 'nowhere.test', 'http://nowhere.test')->id);
        } finally {
            DB::table('sites')->where('id', $secondId)->delete();
        }
    }

    public function test_no_site_page_is_clear_and_escaped(): void
    {
        $response = SiteConfigResolver::noSiteResponse('<b>bad.test</b>');
        $this->assertSame(404, $response->getStatusCode());
        $this->assertStringContainsString('No site matches this domain (&lt;b&gt;bad.test&lt;/b&gt;)', $response->getContent());
    }
}
