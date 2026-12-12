<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Database\Seeds\HashtagCmsDatabaseSeeder;
use HashtagCms\Models\Lang;
use HashtagCms\Testing\TestCase;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Page rendering fixes found by comparing the PHP and Java frontends (2026-12-09).
 */
class RenderParityTest extends TestCase
{
    use DatabaseMigrations;

    private function install(): void
    {
        $this->seed(HashtagCmsDatabaseSeeder::class);
        $this->installSite(['site_domain' => 'localhost', 'site_context' => 'web']);
    }

    public function test_the_flash_message_is_escaped(): void
    {
        $this->install();

        $html = $this->followingRedirects()
            ->get('/common/test?message='.urlencode('<img src=x onerror=alert(1)>'))
            ->getContent();

        $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
    }

    public function test_the_language_switcher_keeps_the_page_being_viewed(): void
    {
        $this->install();
        $hi = Lang::withoutGlobalScopes()->where('iso_code', 'hi')->value('id')
            ?? DB::table('langs')->insertGetId([
                'name' => 'Hindi', 'iso_code' => 'hi', 'language_code' => 'hi', 'date_format_lite' => 'Y-m-d',
                'date_format_full' => 'Y-m-d H:i:s', 'is_rtl' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        DB::table('lang_site')->insertOrIgnore(['site_id' => 1, 'lang_id' => $hi, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('sites')->where('id', 1)->update(['lang_count' => 2]);
        Cache::flush();

        $html = $this->get('/blog/test-blog')->assertStatus(200)->getContent();

        // The switcher's link (double quotes; the hreflang links in the head use single quotes).
        $this->assertStringContainsString('href="'.rtrim(url('/'), '/').'/hi/web/blog/test-blog"', $html);
    }

    public function test_the_theme_body_class_is_on_the_body(): void
    {
        $this->install();
        DB::table('themes')->update(['body_class' => 'my-theme-class']);
        Cache::flush();

        $this->get('/')->assertStatus(200)->assertSee('<body class="my-theme-class"', false);
    }

    public function test_a_page_without_a_date_shows_no_date(): void
    {
        $this->install();

        $html = $this->get('/support/tnc')->assertStatus(200)->getContent();
        $this->assertStringNotContainsString('seconds ago', $html);
    }
}
