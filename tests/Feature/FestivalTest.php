<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Utils\CacheKeys;
use HashtagCms\Core\Utils\RedisCacheManager;
use HashtagCms\Http\Resources\FestivalResource;
use HashtagCms\Models\Festival;
use HashtagCms\Models\Site;
use HashtagCms\Testing\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Festivals: the cached site config is dropped on every change (so the frontend shows it at once), flags read the
 * same from every database, and the Lottie player is rendered only for festivals that have a Lottie file.
 */
class FestivalTest extends TestCase
{
    private ?Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCmsDataIfEmpty();
        $this->site = Site::first();
        if ($this->site === null) {
            $this->markTestSkipped('No site seeded in the test database.');
        }
        htcms_set_siteId_for_admin($this->site->id);
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function configKey(): string
    {
        return RedisCacheManager::getDatabasePrefix().CacheKeys::SITE_CONFIG."_{$this->site->context}";
    }

    private function festival(array $values = []): Festival
    {
        return Festival::create(array_merge([
            'site_id' => $this->site->id,
            'name' => 'Diwali',
            'body_css' => 'diwali',
            'start_date' => date('Y-m-d'),
            'end_date' => date('Y-m-d', strtotime('+10 days')),
            'publish_status' => 1,
        ], $values));
    }

    public function test_adding_editing_and_deleting_a_festival_drops_the_cached_site_config(): void
    {
        Cache::put($this->configKey(), ['stale' => true], 600);
        $festival = $this->festival();
        $this->assertFalse(Cache::has($this->configKey()), 'add');

        Cache::put($this->configKey(), ['stale' => true], 600);
        $festival->update(['body_css' => 'diwali-2']);
        $this->assertFalse(Cache::has($this->configKey()), 'edit / publish toggle');

        Cache::put($this->configKey(), ['stale' => true], 600);
        $festival->delete();
        $this->assertFalse(Cache::has($this->configKey()), 'delete');
    }

    public function test_flags_read_the_same_whatever_the_database_returns(): void
    {
        // PostgreSQL gives booleans, MySQL/SQLite give 1/0 or "1"/"0".
        foreach ([true, 1, '1'] as $on) {
            $festival = new Festival(['autoplay' => $on, 'loop' => $on, 'hover' => $on, 'controls' => $on, 'hide_on_complete' => $on]);
            $view = (new FestivalResource($festival))->toArray(request());
            $this->assertTrue($view['lottieAttributes']['autoplay']);
            $this->assertTrue($view['lottieAttributes']['loop']);
            $this->assertTrue($view['lottieAttributes']['hover']);
            $this->assertTrue($view['lottieAttributes']['controls']);
            $this->assertTrue($view['lottieHideOnComplete']);
        }
        foreach ([false, 0, '0', null] as $off) {
            $festival = new Festival(['autoplay' => $off, 'hide_on_complete' => $off]);
            $view = (new FestivalResource($festival))->toArray(request());
            $this->assertFalse($view['lottieAttributes']['autoplay']);
            $this->assertFalse($view['lottieHideOnComplete']);
        }
    }

    public function test_a_removed_background_image_sets_no_background(): void
    {
        $layoutManager = app('HashtagCmsLayoutManager');
        $layoutManager->setFestivalObject([['bodyCss' => 'holi', 'image' => '']]);
        $this->assertSame('', $layoutManager->getBodyBackgroundImage());
        $this->assertSame('holi', $layoutManager->getFestivalCss());
    }

    public function test_lottie_player_only_for_festivals_with_a_lottie_file_and_with_valid_css(): void
    {
        $withLottie = (new FestivalResource($this->festival([
            'lottie' => 'festival/a.json', 'width' => '300px', 'z_index' => 500, 'autoplay' => 1, 'loop' => 0,
        ])))->toArray(request());
        $imageOnly = (new FestivalResource($this->festival(['name' => 'Holi', 'lottie' => null])))->toArray(request());

        app('HashtagCmsLayoutManager')->setFestivalObject([$withLottie, $imageOnly]);
        $html = view('hashtagcms::fe.modern._layout_.lottie')->render();

        $this->assertSame(1, substr_count($html, '<dotlottie-player'));
        $this->assertStringContainsString('id="lottiePlayer_'.$withLottie['id'].'"', $html);
        $this->assertStringNotContainsString('lottiePlayer_'.$imageOnly['id'].'"', $html);
        $this->assertStringContainsString('z-index:500;', $html);
        $this->assertStringContainsString('style="width:300px;', $html);
        $this->assertMatchesRegularExpression('/\sautoplay\s/', $html);
        $this->assertDoesNotMatchRegularExpression('/\sloop[\s=]/', $html);
    }
}
