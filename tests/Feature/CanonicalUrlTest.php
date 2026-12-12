<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Utils\CanonicalUrl;
use HashtagCms\Database\Seeds\HashtagCmsDatabaseSeeder;
use HashtagCms\Models\Lang;
use HashtagCms\Testing\TestCase;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * One address per page: /example and /en/web/example are the same page, so the second is 301'd to the first, and the
 * page names /example as its canonical URL (plus hreflang links when the site has more than one language).
 */
class CanonicalUrlTest extends TestCase
{
    use DatabaseMigrations;

    /** The test app's own root (APP_URL), which the test requests go to. */
    private function base(): string
    {
        return rtrim(url('/'), '/');
    }

    private function install(): void
    {
        $this->seed(HashtagCmsDatabaseSeeder::class);
        $this->installSite(['site_domain' => 'localhost', 'site_context' => 'web']);
    }

    /** Link a second language to site 1 (seeded when missing). */
    private function addSecondLanguage(string $iso = 'hi'): void
    {
        $lang = Lang::withoutGlobalScopes()->where('iso_code', $iso)->first();
        if ($lang === null) {
            $id = DB::table('langs')->insertGetId([
                'name' => strtoupper($iso), 'iso_code' => $iso, 'language_code' => $iso, 'date_format_lite' => 'Y-m-d',
                'date_format_full' => 'Y-m-d H:i:s', 'is_rtl' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        } else {
            $id = $lang->id;
        }
        if (! DB::table('lang_site')->where(['site_id' => 1, 'lang_id' => $id])->exists()) {
            DB::table('lang_site')->insert(['site_id' => 1, 'lang_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    // ---- the URL builder ---------------------------------------------------------------------------------------

    private function builder(string $base = 'https://www.example.com'): CanonicalUrl
    {
        return new CanonicalUrl($base, 'en', 'web', ['en', 'hi'], ['web', 'android'], 'home');
    }

    public function test_the_default_language_and_platform_are_left_out(): void
    {
        $b = $this->builder();
        $this->assertSame('https://www.example.com/example', $b->url('en', 'web', 'example'));
        $this->assertSame('https://www.example.com/blog/my-post', $b->url('en', 'web', '/blog/my-post/'));
        $this->assertSame('https://www.example.com/', $b->url('en', 'web', ''));
    }

    public function test_another_language_or_platform_keeps_both_segments(): void
    {
        $b = $this->builder();
        $this->assertSame('https://www.example.com/hi/web/example', $b->url('hi', 'web', 'example'));
        $this->assertSame('https://www.example.com/en/android/example', $b->url('en', 'android', 'example'));
        $this->assertSame('https://www.example.com/hi/web', $b->url('hi', 'web', ''));
    }

    public function test_the_default_category_is_the_site_root(): void
    {
        $b = $this->builder();
        $this->assertSame('https://www.example.com/', $b->url('en', 'web', 'home'));
        $this->assertSame('https://www.example.com/hi/web', $b->url('hi', 'web', 'home'));
        $this->assertSame('https://www.example.com/home/more', $b->url('en', 'web', 'home/more'));
    }

    public function test_a_category_named_like_a_language_or_platform_keeps_the_prefix(): void
    {
        $b = $this->builder();
        $this->assertSame('https://www.example.com/en/web/hi', $b->url('en', 'web', 'hi'));
        $this->assertSame('https://www.example.com/en/web/android/apps', $b->url('en', 'web', 'android/apps'));
    }

    public function test_only_a_page_number_above_one_is_kept(): void
    {
        $b = $this->builder();
        $this->assertSame('https://www.example.com/blog?page=2', $b->url('en', 'web', 'blog', '2'));
        $this->assertSame('https://www.example.com/blog', $b->url('en', 'web', 'blog', '1'));
        $this->assertSame('https://www.example.com/blog', $b->url('en', 'web', 'blog', 'abc'));
        $this->assertSame('https://www.example.com/blog', $b->url('en', 'web', 'blog', ['2']));
    }

    public function test_alternates_list_each_language_and_x_default(): void
    {
        $links = $this->builder()->alternates('web', 'example');
        $this->assertSame([
            ['lang' => 'en', 'href' => 'https://www.example.com/example'],
            ['lang' => 'hi', 'href' => 'https://www.example.com/hi/web/example'],
            ['lang' => 'x-default', 'href' => 'https://www.example.com/example'],
        ], $links);

        $single = new CanonicalUrl('https://x.test', 'en', 'web', ['en'], ['web']);
        $this->assertSame([], $single->alternates('web', 'example'));
    }

    public function test_the_base_is_the_request_host_when_it_is_the_site_domain_otherwise_the_domain(): void
    {
        $local = Request::create('http://localhost:8082/example');
        $this->assertSame('http://localhost:8082', CanonicalUrl::baseFor('localhost', null, $local));
        $this->assertSame('http://localhost:8082', CanonicalUrl::baseFor('', null, $local));

        $other = Request::create('https://evil.test/example');
        $this->assertSame('https://www.example.com', CanonicalUrl::baseFor('www.example.com', null, $other));

        $www = Request::create('https://example.com/example');
        $this->assertSame('https://example.com', CanonicalUrl::baseFor('www.example.com', null, $www));

        $this->assertSame('https://cdn.example.org/site', CanonicalUrl::baseFor('localhost', 'https://cdn.example.org/site/', $local));
        $this->assertSame('http://shop.example.org', CanonicalUrl::baseFor('localhost', 'shop.example.org', $local));
    }

    // ---- the redirect ------------------------------------------------------------------------------------------

    public function test_the_default_prefix_is_redirected_to_the_short_url(): void
    {
        $this->install();

        $this->get('/en/web/example')->assertStatus(301)->assertHeader('Location', $this->base().'/example');
        $this->get('/en/example')->assertStatus(301)->assertHeader('Location', $this->base().'/example');
        $this->get('/web/example')->assertStatus(301)->assertHeader('Location', $this->base().'/example');
        $this->get('/en/web')->assertStatus(301)->assertHeader('Location', $this->base().'/');
        // The test client takes a trailing slash off before sending, so this one goes straight to the HTTP kernel.
        $response = $this->app->make(\Illuminate\Contracts\Http\Kernel::class)->handle(Request::create($this->base().'/example/'));
        $this->assertSame(301, $response->getStatusCode());
        $this->assertSame($this->base().'/example', $response->headers->get('Location'));
    }

    public function test_the_redirect_keeps_the_query_string(): void
    {
        $this->install();

        $this->get('/en/web/blog?page=2&utm_source=news')
            ->assertStatus(301)
            ->assertHeader('Location', $this->base().'/blog?page=2&utm_source=news');
    }

    public function test_the_short_url_is_served_and_names_itself_canonical(): void
    {
        $this->install();

        $response = $this->get('/example?utm_source=news');
        $response->assertStatus(200);
        $response->assertSee("<link rel='canonical' href='".$this->base()."/example'>", false);
        $this->get('/')->assertStatus(200)->assertSee("<link rel='canonical' href='".$this->base()."/'>", false);
    }

    public function test_a_page_number_above_one_is_part_of_the_canonical_url(): void
    {
        $this->install();

        $this->get('/blog?page=2')->assertSee("<link rel='canonical' href='".$this->base()."/blog?page=2'>", false);
        $this->get('/blog?page=1')->assertSee("<link rel='canonical' href='".$this->base()."/blog'>", false);
    }

    public function test_a_form_post_and_a_header_language_are_never_redirected(): void
    {
        $this->install();

        $this->assertNotSame(301, $this->post('/en/web/example')->getStatusCode());
        $this->assertNotSame(301, $this->get('/example', ['x-lang' => 'en'])->getStatusCode());
    }

    public function test_the_redirect_can_be_turned_off(): void
    {
        $this->install();
        config(['hashtagcms.seo.redirect_default_prefix' => false]);

        $response = $this->get('/en/web/example');
        $response->assertStatus(200);
        // Both addresses still name the same canonical URL
        $response->assertSee("<link rel='canonical' href='".$this->base()."/example'>", false);
    }

    public function test_a_language_that_is_not_the_default_keeps_its_prefix(): void
    {
        $this->install();
        $this->addSecondLanguage('hi');
        DB::table('platform_site')->insert(['platform_id' => 2, 'site_id' => 1]);
        \Illuminate\Support\Facades\Cache::flush();

        $this->assertNotSame(301, $this->get('/hi/web/example')->getStatusCode());
        $this->get('/hi/example')->assertStatus(301)->assertHeader('Location', $this->base().'/hi/web/example');
        $this->assertNotSame(301, $this->get('/en/android/example')->getStatusCode());
        $this->get('/android/example')->assertStatus(301)->assertHeader('Location', $this->base().'/en/android/example');
    }

    // ---- head tags and the API ---------------------------------------------------------------------------------

    public function test_hreflang_links_list_every_language_of_the_site(): void
    {
        $this->install();
        $this->addSecondLanguage('hi');
        \Illuminate\Support\Facades\Cache::flush();

        $response = $this->get('/example');
        $response->assertStatus(200);
        $response->assertSee("<link rel='alternate' hreflang='en' href='".$this->base()."/example'>", false);
        $response->assertSee("<link rel='alternate' hreflang='hi' href='".$this->base()."/hi/web/example'>", false);
        $response->assertSee("<link rel='alternate' hreflang='x-default' href='".$this->base()."/example'>", false);
    }

    public function test_a_one_language_site_has_no_hreflang_links(): void
    {
        $this->install();

        $this->get('/example')->assertDontSee('hreflang', false);
    }

    public function test_a_canonical_url_set_in_the_admin_wins(): void
    {
        $this->install();
        DB::table('category_langs')->where('category_id', 6)->update(['meta_canonical' => '/somewhere-else']);

        $this->get('/example')->assertSee("<link rel='canonical' href='".$this->base()."/somewhere-else'>", false);

        DB::table('category_langs')->where('category_id', 6)->update(['meta_canonical' => 'https://other.example.org/x']);
        $this->get('/example')->assertSee("<link rel='canonical' href='https://other.example.org/x'>", false);
    }

    public function test_the_canonical_base_site_prop_pins_the_base(): void
    {
        $this->install();
        DB::table('site_props')->insert([
            'site_id' => 1, 'platform_id' => 1, 'name' => 'canonical_base', 'value' => 'https://www.example.org',
            'group_name' => 'seo', 'is_public' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        \Illuminate\Support\Facades\Cache::flush();

        $this->get('/example')->assertSee("<link rel='canonical' href='https://www.example.org/example'>", false);
    }

    public function test_load_data_returns_the_canonical_url_and_alternates(): void
    {
        $this->install();
        $this->addSecondLanguage('hi');
        $prefix = config('hashtagcmsapi.route_prefix', 'api/hashtagcms');

        $json = $this->getJson("/{$prefix}/public/sites/v1/load-data?site=web&lang=en&platform=web&category=example")
            ->assertStatus(200)
            ->json();

        $this->assertSame($this->base().'/example', $json['meta']['canonicalUrl']);
        $this->assertSame([
            ['lang' => 'en', 'href' => $this->base().'/example'],
            ['lang' => 'hi', 'href' => $this->base().'/hi/web/example'],
            ['lang' => 'x-default', 'href' => $this->base().'/example'],
        ], $json['meta']['alternates']);
    }

    public function test_links_and_the_language_switcher_use_the_canonical_form(): void
    {
        $this->install();
        $this->addSecondLanguage('hi');
        \Illuminate\Support\Facades\Cache::flush();

        $html = $this->get('/example')->assertStatus(200)->getContent();
        $this->assertStringNotContainsString($this->base().'/en/web/', $html);
    }
}
