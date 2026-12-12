<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Main\SitemapLoader;
use HashtagCms\Database\Seeds\HashtagCmsDatabaseSeeder;
use HashtagCms\Testing\TestCase;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;

/** /sitemap.xml lists the site's canonical URLs: published, public pages only, with hreflang alternates. */
class SitemapTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(HashtagCmsDatabaseSeeder::class);
        $this->installSite(['site_domain' => 'localhost', 'site_context' => 'web']);
        config(['hashtagcms.seo.sitemap_cache_ttl' => 0]);
    }

    private function base(): string
    {
        return rtrim(url('/'), '/');
    }

    private function locs(string $xml): array
    {
        preg_match_all('#<loc>([^<]+)</loc>#', $xml, $m);

        return $m[1];
    }

    public function test_it_lists_the_canonical_urls_of_public_pages(): void
    {
        $res = $this->get('/sitemap.xml');
        $res->assertOk();
        $this->assertStringContainsString('application/xml', $res->headers->get('Content-Type'));
        $locs = $this->locs($res->getContent());
        $b = $this->base();

        $this->assertContains($b.'/', $locs);                  // the default category is the site root
        $this->assertContains($b.'/example', $locs);
        $this->assertContains($b.'/blog', $locs);
        $this->assertNotContains($b.'/en/web/example', $locs);  // no default prefix
        $this->assertNotContains($b.'/login', $locs);           // hidden from listings
        $this->assertNotContains($b.'/profile', $locs);         // needs a login
        $this->assertNotContains($b.'/support', $locs);         // its pattern needs a value
        $this->assertSame(count($locs), count(array_unique($locs)));
    }

    public function test_pages_unpublished_or_noindex_are_left_out(): void
    {
        $catId = DB::table('categories')->where('link_rewrite', 'example')->value('id');
        $pageId = DB::table('pages')->insertGetId(['site_id' => 1, 'category_id' => $catId, 'alias' => 'P1', 'link_rewrite' => 'hello',
            'publish_status' => 1, 'required_login' => 0, 'content_type' => 'page', 'insert_by' => 1, 'update_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('page_langs')->insert(['page_id' => $pageId, 'lang_id' => 1, 'name' => 'Hello', 'title' => 'Hello', 'page_content' => 'Hi']);
        $this->assertContains($this->base().'/example/hello', $this->locs($this->get('/sitemap.xml')->getContent()));

        DB::table('page_langs')->where('page_id', $pageId)->update(['meta_robots' => 'noindex, follow']);
        $this->assertNotContains($this->base().'/example/hello', $this->locs($this->get('/sitemap.xml')->getContent()));

        DB::table('page_langs')->where('page_id', $pageId)->update(['meta_robots' => null]);
        DB::table('pages')->where('id', $pageId)->update(['publish_status' => 0]);
        $this->assertNotContains($this->base().'/example/hello', $this->locs($this->get('/sitemap.xml')->getContent()));

        DB::table('pages')->where('id', $pageId)->update(['publish_status' => 1, 'expire_at' => now()->subDay()]);
        $this->assertNotContains($this->base().'/example/hello', $this->locs($this->get('/sitemap.xml')->getContent()));
    }

    public function test_a_second_language_adds_its_urls_and_hreflang_alternates(): void
    {
        $hi = DB::table('langs')->where('iso_code', 'hi')->value('id') ?? DB::table('langs')->insertGetId([
            'name' => 'Hindi', 'iso_code' => 'hi', 'language_code' => 'hi', 'date_format_lite' => 'Y-m-d',
            'date_format_full' => 'Y-m-d H:i:s', 'is_rtl' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('lang_site')->insert(['site_id' => 1, 'lang_id' => $hi, 'created_at' => now(), 'updated_at' => now()]);
        $catId = DB::table('categories')->where('link_rewrite', 'example')->value('id');
        if (! DB::table('category_langs')->where(['category_id' => $catId, 'lang_id' => $hi])->exists()) {
            DB::table('category_langs')->insert(['category_id' => $catId, 'lang_id' => $hi, 'name' => 'Example', 'title' => 'Example']);
        }
        $xml = $this->get('/sitemap.xml')->getContent();
        $b = $this->base();
        $this->assertContains($b.'/hi/web/example', $this->locs($xml));
        $this->assertStringContainsString('<xhtml:link rel="alternate" hreflang="hi" href="'.$b.'/hi/web/example"/>', $xml);
        $this->assertStringContainsString('<xhtml:link rel="alternate" hreflang="x-default" href="'.$b.'/example"/>', $xml);
    }

    public function test_it_can_be_turned_off(): void
    {
        config(['hashtagcms.seo.sitemap' => false]);
        $this->get('/sitemap.xml')->assertNotFound();
    }

    public function test_the_api_answers_the_same_data(): void
    {
        $res = $this->getJson('/api/hashtagcms/public/sites/v1/sitemap?site=web');
        $res->assertOk()->assertJsonPath('defaultLang', 'en')->assertJsonPath('defaultPlatform', 'web');
        $paths = array_column($res->json('urls'), 'path');
        $this->assertContains('example', $paths);
        $this->assertContains('', $paths);
        $this->getJson('/api/hashtagcms/public/sites/v1/sitemap')->assertStatus(400);
        $this->getJson('/api/hashtagcms/public/sites/v1/sitemap?site=nope')->assertNotFound();
    }

    public function test_a_url_pattern_needs_a_value_only_without_a_question_mark(): void
    {
        $this->assertTrue(SitemapLoader::needsValue('{link_rewrite}'));
        $this->assertFalse(SitemapLoader::needsValue('{link_rewrite?}'));
        $this->assertFalse(SitemapLoader::needsValue(null));
    }
}
