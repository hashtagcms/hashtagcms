<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Models\Site;
use HashtagCms\Queue\RunMode;
use HashtagCms\Testing\TestCase;
use HashtagCms\User as AuthUser;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The Site Cloner screen clones through cloneSiteAsync and polls getCloneStatus, on a real queue or in the request. */
class SiteCloneQueueTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth.providers.users.model' => AuthUser::class]);
        $this->artisan('db:seed', ['--class' => 'HashtagCms\Database\Seeds\HashtagCmsDatabaseSeeder']);
        $this->withoutMiddleware([
            \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
        ]);
        config(['hashtagcmsadmin.enable_cache' => false, 'cache.default' => 'array']);
        $this->ensureSiteInstalled();
    }

    private function asSuper()
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs(AuthUser::find(1), 'web')->withSession(['site_id' => Site::first()->id]);
    }

    private function url(string $path): string
    {
        return '/'.$this->getAdminPath().'/'.$path;
    }

    private function useDatabaseQueue(): void
    {
        if (! Schema::hasTable('jobs')) {
            Schema::create('jobs', function ($t) {
                $t->id();
                $t->string('queue')->index();
                $t->longText('payload');
                $t->unsignedTinyInteger('attempts');
                $t->unsignedInteger('reserved_at')->nullable();
                $t->unsignedInteger('available_at');
                $t->unsignedInteger('created_at');
            });
        }
        config(['queue.default' => 'database', 'queue.connections.database' => [
            'driver' => 'database', 'table' => 'jobs', 'queue' => 'default', 'retry_after' => 90, 'connection' => null,
        ]]);
    }

    private function secondSite(): int
    {
        $first = Site::first();

        return DB::table('sites')->insertGetId([
            'name' => 'Clone target', 'context' => 'clone-target', 'domain' => 'clone-target.test',
            'category_id' => $first->category_id, 'theme_id' => $first->theme_id, 'platform_id' => $first->platform_id,
            'lang_id' => $first->lang_id, 'country_id' => $first->country_id, 'currency_id' => $first->currency_id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_without_a_queue_the_clone_runs_in_the_request_and_reports_completed(): void
    {
        $target = $this->secondSite();
        $res = $this->asSuper()->postJson($this->url('site/cloneSiteAsync'), ['sourceSiteId' => Site::first()->id, 'tagetSiteId' => $target]);
        $res->assertStatus(202);
        $jobId = $res->json('job_id');
        $this->assertStringEndsWith('site/getCloneStatus/'.$jobId, $res->json('polling_url'));

        $status = $this->asSuper()->getJson($this->url('site/getCloneStatus/'.$jobId))->assertOk()->json();
        $this->assertSame('completed', $status['status']);
        $this->assertNotEmpty($status['results']);
        $this->assertGreaterThan(0, DB::table('category_site')->where('site_id', $target)->count());
    }

    public function test_on_the_database_queue_a_worker_runs_the_clone(): void
    {
        $this->useDatabaseQueue();
        RunMode::recordHeartbeat('database'); // a worker is running
        $target = $this->secondSite();

        $jobId = $this->asSuper()->postJson($this->url('site/cloneSiteAsync'), ['sourceSiteId' => Site::first()->id, 'tagetSiteId' => $target])
            ->assertStatus(202)->assertJson(['dispatch_method' => 'queue'])->json('job_id');
        $this->assertSame(1, DB::table('jobs')->where('queue', 'default')->count(), 'on the default queue, so a plain queue:work runs it');
        $this->assertSame('queued', $this->asSuper()->getJson($this->url('site/getCloneStatus/'.$jobId))->assertOk()->json('status'));
        $this->assertSame(0, DB::table('category_site')->where('site_id', $target)->count());

        $this->app['auth']->forgetGuards();
        $this->artisan('queue:work', ['--once' => true, '--stop-when-empty' => true]);

        $status = $this->asSuper()->getJson($this->url('site/getCloneStatus/'.$jobId))->assertOk()->json();
        $this->assertSame('completed', $status['status'], json_encode($status));
        $this->assertGreaterThan(0, DB::table('category_site')->where('site_id', $target)->count());
    }

    public function test_the_site_cloner_screen_endpoint_clones_in_the_request_without_a_queue(): void
    {
        $target = $this->secondSite();
        $rows = $this->asSuper()->postJson($this->url('site/cloneSite'), ['sourceSiteId' => Site::first()->id, 'tagetSiteId' => $target])
            ->assertOk()->json();
        $this->assertIsList($rows);
        $this->assertNotEmpty($rows);
        $this->assertArrayHasKey('message', $rows[0]);
        $this->assertGreaterThan(0, DB::table('category_site')->where('site_id', $target)->count());

        // Same site: the screen gets the message, as before.
        $this->asSuper()->postJson($this->url('site/cloneSite'), ['sourceSiteId' => $target, 'tagetSiteId' => $target])
            ->assertStatus(400)->assertJson(['message' => 'Source and target site cannot be the same']);
    }

    public function test_the_site_cloner_screen_endpoint_queues_the_clone_on_a_real_queue(): void
    {
        $this->useDatabaseQueue();
        RunMode::recordHeartbeat('database');
        $target = $this->secondSite();
        $rows = $this->asSuper()->postJson($this->url('site/cloneSite'), ['sourceSiteId' => Site::first()->id, 'tagetSiteId' => $target])
            ->assertOk()->json();
        $this->assertCount(1, $rows);
        $this->assertTrue($rows[0]['success']);
        $this->assertStringContainsString('in the background', $rows[0]['message']);
        $this->assertSame(1, DB::table('jobs')->count());
        // The screen follows polling_url and draws one bar per step.
        $this->assertNotEmpty($rows[0]['polling_url']);
        $this->assertSame(['waiting', 'waiting', 'waiting', 'waiting'], array_column($rows[0]['stages'], 'state'));
        $queued = $this->asSuper()->getJson($rows[0]['polling_url'])->assertOk()->json();
        $this->assertSame('queued', $queued['state']);
        $this->assertSame(0, $queued['done_steps']);

        $this->app['auth']->forgetGuards();
        $this->artisan('queue:work', ['--once' => true, '--stop-when-empty' => true]);
        $done = $this->asSuper()->getJson($this->url('site/getCloneStatus/'.$rows[0]['job_id']))->json();
        $this->assertSame('completed', $done['status']);
        $this->assertSame('completed', $done['state']);
        $this->assertSame(['done', 'done', 'done', 'done'], array_column($done['stages'], 'state'));
        $this->assertNotEmpty($done['results']);
        // Step by step: each step lists its own rows, and the step history is kept.
        $this->assertNotEmpty($done['stages'][0]['results']);
        $this->assertSame('platform', $done['stages'][0]['results'][0]['component']);
        $this->assertSame(count($done['stages'][0]['results']), $done['stages'][0]['ok'] + $done['stages'][0]['failed']);
        $this->assertArrayHasKey('steps', $done);
        $this->assertGreaterThan(0, DB::table('category_site')->where('site_id', $target)->count());
    }

    public function test_with_a_database_queue_but_no_worker_the_clone_runs_right_now_and_says_why(): void
    {
        $this->useDatabaseQueue();
        $target = $this->secondSite();
        $rows = $this->asSuper()->postJson($this->url('site/cloneSite'), ['sourceSiteId' => Site::first()->id, 'tagetSiteId' => $target])
            ->assertOk()->json();
        $this->assertStringContainsString('No queue worker is running', $rows[0]['message']);
        $this->assertGreaterThan(1, count($rows));
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertGreaterThan(0, DB::table('category_site')->where('site_id', $target)->count());
    }

    public function test_a_running_worker_is_seen_and_the_admin_can_choose_right_now(): void
    {
        $this->useDatabaseQueue();
        $this->assertFalse(RunMode::workerRunning());
        $this->artisan('queue:work', ['--stop-when-empty' => true]); // the worker loop, as `php artisan queue:work` runs
        $this->assertTrue(RunMode::workerRunning(), 'queue:work leaves a heartbeat');

        $this->assertSame('queue', RunMode::info()['resolved']);
        $target = $this->secondSite();
        // The screen sends the admin's choice with the copy; it is remembered for the next one.
        $this->asSuper()->postJson($this->url('site/cloneSite'), ['sourceSiteId' => Site::first()->id, 'tagetSiteId' => $target, 'runMode' => 'now'])
            ->assertOk()->assertSessionHas('htcms_copy_run_mode', 'now');
        $this->assertSame(0, DB::table('jobs')->count(), 'chosen "now": not queued although a worker runs');
        $this->assertGreaterThan(0, DB::table('category_site')->where('site_id', $target)->count());
    }

    public function test_the_language_copy_follows_the_same_rule(): void
    {
        $this->useDatabaseQueue();
        $src = (int) DB::table('langs')->orderBy('id')->value('id');
        $new = DB::table('langs')->insertGetId(['name' => 'Q', 'iso_code' => 'qz', 'language_code' => 'qz', 'is_rtl' => 0]);

        // No worker: copied right now, with the reason first.
        $rows = $this->asSuper()->postJson($this->url('language/translateNow'), ['sourceLang' => $src, 'targetLang' => $new, 'tables' => 'category_langs'])
            ->assertOk()->json('message');
        $this->assertStringContainsString('No queue worker is running', $rows[0]['message']);
        $this->assertSame(1, $rows[1]['status']);
        $this->assertGreaterThan(0, DB::table('category_langs')->where('lang_id', $new)->count());

        // Worker running: queued.
        RunMode::recordHeartbeat('database');
        $rows = $this->asSuper()->postJson($this->url('language/translateNow'), ['sourceLang' => $src, 'targetLang' => $new, 'tables' => 'page_langs'])
            ->assertOk()->json('message');
        $this->assertStringContainsString('background', $rows[0]['message']);
        $this->assertSame(1, DB::table('jobs')->count());
    }

    public function test_the_copy_screens_show_how_the_copy_runs(): void
    {
        $this->useDatabaseQueue();
        $this->asSuper()->get($this->url('language/translator'))->assertOk()
            ->assertSee('data-run-mode=', false)->assertSee('&quot;worker_running&quot;:false', false);
        $this->asSuper()->get($this->url('site/copysite'))->assertOk()->assertSee('data-run-mode=', false);
    }

    public function test_each_step_reports_as_it_finishes_and_the_bars_follow(): void
    {
        $target = $this->secondSite();
        $seen = [];
        $this->asSuper();
        app(\HashtagCms\Services\SiteCloner\SiteClonerService::class)->clone(Site::first()->id, $target,
            function (string $key, int $index) use (&$seen) {
                $seen[] = [$key, $index];
            });
        $this->assertSame(array_keys(\HashtagCms\Services\SiteCloner\SiteClonerService::STAGES), array_column($seen, 0));
        $this->assertSame([1, 2, 3, 4], array_column($seen, 1));

        $status = \HashtagCms\Http\Controllers\Admin\SiteController::withStages(['status' => 'in_progress', 'step_number' => 2]);
        $this->assertSame('running', $status['state']);
        $this->assertSame(['done', 'done', 'running', 'waiting'], array_column($status['stages'], 'state'));
        $failed = \HashtagCms\Http\Controllers\Admin\SiteController::withStages(['status' => 'failed', 'step_number' => 1, 'error' => 'boom']);
        $this->assertSame(['done', 'failed', 'waiting', 'waiting'], array_column($failed['stages'], 'state'));
        $this->assertSame('boom', $failed['stages'][1]['message']);

        // While running, the finished steps' rows come from the step history.
        $partial = \HashtagCms\Http\Controllers\Admin\SiteController::withStages(['status' => 'in_progress', 'step_number' => 1,
            'steps' => [['step' => 'attach_pivot_relations', 'data' => ['results' => [
                ['component' => 'platform', 'success' => true, 'message' => 'Platform copied'],
                ['component' => 'hook', 'success' => false, 'message' => 'Unable to copy hook'],
            ]]]]]);
        $this->assertSame(1, $partial['stages'][0]['ok']);
        $this->assertSame(1, $partial['stages'][0]['failed']);
        $this->assertSame([], $partial['stages'][1]['results']);
    }
}
