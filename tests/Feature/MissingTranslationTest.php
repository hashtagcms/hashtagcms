<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Models\Lang;
use HashtagCms\Models\Site;
use HashtagCms\Testing\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** A category, country or site without text in the requested language shows its default language text, not a 500. */
class MissingTranslationTest extends TestCase
{
    private int $default;

    private int $french;

    private int $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCmsDataIfEmpty();
        DB::beginTransaction();
        $this->installSite(['site_domain' => 'localhost', 'site_context' => 'web']);

        $this->default = (int) Site::find(1)->lang_id;
        $this->french = (int) Lang::create(['name' => 'French', 'iso_code' => 'fr', 'language_code' => 'fr-FR',
            'date_format_lite' => 'd-m-Y', 'date_format_full' => 'd-m-Y H:i:s', 'is_rtl' => 0])->id;
        Site::find(1)->language()->sync([$this->default, $this->french]);
        $this->category = (int) DB::table('categories')->where(['site_id' => 1, 'link_rewrite' => 'example'])->value('id');
        DB::table('category_langs')->where(['category_id' => $this->category, 'lang_id' => $this->default])
            ->update(['name' => 'English name', 'title' => 'English title', 'meta_title' => null]);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function api(string $path, string $lang): array
    {
        Cache::flush();

        return $this->getJson("/api/hashtagcms/public/{$path}site=web&lang={$lang}&platform=web")->assertOk()->json();
    }

    public function test_load_data_uses_the_default_language_text(): void
    {
        $data = $this->api('sites/v1/load-data?category=example&', 'fr');
        $this->assertSame('English name', $data['meta']['category']['name']);
        $this->assertSame('English title', $data['html']['head']['title']);
        $this->assertSame('fr', $data['meta']['lang']['isoCode']); // still the French page
    }

    public function test_the_website_page_opens(): void
    {
        Cache::flush();
        $this->get('/fr/web/example')->assertOk()->assertSee('English title');
    }

    public function test_translated_text_is_shown_as_before(): void
    {
        DB::table('category_langs')->insert(['category_id' => $this->category, 'lang_id' => $this->french,
            'name' => 'Nom', 'title' => 'Titre']);

        $this->assertSame('Nom', $this->api('sites/v1/load-data?category=example&', 'fr')['meta']['category']['name']);
        $this->assertSame('English name', $this->api('sites/v1/load-data?category=example&', 'en')['meta']['category']['name']);
    }

    public function test_text_in_another_language_is_used_when_the_default_has_none(): void
    {
        DB::table('category_langs')->where('category_id', $this->category)->update(['lang_id' => $this->french]);

        $this->assertSame('English name', $this->api('sites/v1/load-data?category=example&', 'en')['meta']['category']['name']);
    }

    public function test_a_category_without_any_text_still_answers(): void
    {
        DB::table('category_langs')->where('category_id', $this->category)->delete();

        $this->assertNull($this->api('sites/v1/load-data?category=example&', 'en')['meta']['category']['name']);
    }

    public function test_site_configs_answers_for_a_language_without_text(): void
    {
        $data = $this->api('configs/v1/site-configs?', 'fr');
        $this->assertNotEmpty($data['categories']);
        $this->assertNotEmpty($data['countries']);
        $this->assertContains('English name', array_column($data['categories'], 'name'));
        $this->assertNotContains(null, array_column($data['countries'], 'name'));
        $this->assertNotEmpty($data['defaultData']['category']['name']);
    }
}
