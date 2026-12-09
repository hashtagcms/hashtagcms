<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Events\CmsDataChanged;
use HashtagCms\Jobs\DeliverCmsWebhook;
use HashtagCms\Listeners\SendCmsWebhooks;
use HashtagCms\Models\Site;
use HashtagCms\Testing\TestCase;
use HashtagCms\User as AuthUser;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

/** CmsDataChanged fires after admin create, update, delete, publish and sort; webhooks get it signed (Java parity). */
class CmsDataChangedTest extends TestCase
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
        config(['hashtagcmsadmin.enable_cache' => false]);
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

    public function test_admin_changes_fire_the_event_with_action_resource_and_data(): void
    {
        Event::fake([CmsDataChanged::class]);
        $country = DB::table('countries')->value('id');

        $this->asSuper()->post($this->url('city/store'), [
            'name' => 'Eventville', 'country_id' => $country, 'airport_code' => 'EVT', 'iso_code' => '', 'tax_behavior' => 0, 'airport_name' => '', 'latitude' => '', 'longitude' => '', 'actionPerformed' => 'add',
        ]);
        $id = DB::table('cities')->where('name', 'Eventville')->value('id');
        $this->assertNotNull($id);
        Event::assertDispatched(CmsDataChanged::class, fn (CmsDataChanged $e) => $e->is('city', 'created')
            && $e->id == $id && $e->data['name'] === 'Eventville' && $e->before === null && $e->user['id'] === 1);

        $this->asSuper()->post($this->url('city/store'), [
            'id' => $id, 'name' => 'Event City', 'country_id' => $country, 'airport_code' => 'EVT', 'iso_code' => '', 'tax_behavior' => 0, 'airport_name' => '', 'latitude' => '', 'longitude' => '', 'actionPerformed' => 'edit',
        ]);
        Event::assertDispatched(CmsDataChanged::class, fn (CmsDataChanged $e) => $e->is('city', 'updated')
            && $e->before === ['name' => 'Eventville'] && $e->data['name'] === 'Event City');

        $this->asSuper()->post($this->url('city/destroy/'.$id));
        Event::assertDispatched(CmsDataChanged::class, fn (CmsDataChanged $e) => $e->is('city', 'deleted')
            && $e->data === null && $e->before['name'] === 'Event City');

        $page = DB::table('pages')->first();
        $this->asSuper()->post($this->url('page/publish/'.$page->id.'/'.($page->publish_status ? 1 : 0)));
        $expected = $page->publish_status ? 'unpublished' : 'published';
        Event::assertDispatched(CmsDataChanged::class, fn (CmsDataChanged $e) => $e->is('page', $expected)
            && array_key_exists('publish_status', $e->data));

        $this->asSuper()->postJson($this->url('cmsmodule/updateIndex'), ['data' => [['id' => 1, 'position' => 1]]]);
        Event::assertDispatched(CmsDataChanged::class, fn (CmsDataChanged $e) => $e->is('cmsmodule', 'sorted') && $e->id === null);
    }

    public function test_hidden_fields_never_go_out(): void
    {
        $e = null;
        Event::listen(CmsDataChanged::class, function (CmsDataChanged $event) use (&$e) {
            $e = $event;
        });
        CmsDataChanged::fireAdmin('updated', 'author', 5, ['name' => 'A', 'password' => 'x', '_token' => 't', 'remember_token' => 'r'],
            ['name' => 'B', 'password' => 'old'], new AuthUser());
        $this->assertSame(['name' => 'A'], $e->data);
        $this->assertSame(['name' => 'B'], $e->before);
        $this->assertSame('cms.data.changed', $e->toPayload()['event']);
    }

    public function test_webhooks_get_matching_events_signed(): void
    {
        config(['hashtagcms.events.webhooks' => [
            ['url' => 'https://hooks.example.test/cms', 'resources' => 'page,city', 'actions' => 'created,deleted', 'secret' => 's3cret'],
        ], 'queue.default' => 'sync']);
        Http::fake(['hooks.example.test/*' => Http::response('', 200)]);
        $listener = new SendCmsWebhooks();

        $listener->handle(new CmsDataChanged('updated', 'city', 1, ['name' => 'x']));
        $listener->handle(new CmsDataChanged('created', 'blog', 1, ['name' => 'x']));
        Http::assertNothingSent();

        $listener->handle(new CmsDataChanged('created', 'city', 9, ['name' => 'Pune'], null, null, 1));
        Http::assertSent(function (HttpRequest $r) {
            $body = $r->body();

            return $r->url() === 'https://hooks.example.test/cms'
                && $r->header('X-HashtagCMS-Signature')[0] === 'sha256='.DeliverCmsWebhook::sign('s3cret', $body)
                && json_decode($body, true)['resource'] === 'city'
                && json_decode($body, true)['site_id'] === 1;
        });
    }

    public function test_a_server_error_is_retried_and_a_client_error_is_not(): void
    {
        config(['hashtagcms.events.webhooks' => [['url' => 'https://hooks.example.test/cms', 'secret' => 's']]]);
        Http::fake(['hooks.example.test/*' => Http::sequence()->push('', 503)->push('', 404)]);
        $job = new DeliverCmsWebhook(0, 'https://hooks.example.test/cms', ['event' => 'cms.data.changed']);
        try {
            $job->handle();
            $this->fail('503 should throw so the queue retries');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('503', $e->getMessage());
        }
        $job->handle(); // 404: fails without throwing (no retry)
        $this->assertTrue(true);
    }
}
