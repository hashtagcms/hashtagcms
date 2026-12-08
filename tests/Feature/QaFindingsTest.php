<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Http\Controllers\LoginController;
use HashtagCms\Models\Contact;
use HashtagCms\Models\Site;
use HashtagCms\Testing\TestCase;
use HashtagCms\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;

/**
 * Bugs found by a QA pass: markup from public forms reaching the admin lists, one throttle counter shared by every
 * API route, 500s for an unknown platform or an array parameter, GET on the cache clear routes, admin saves without
 * backURL, and staff landing on the home page after signing in.
 */
class QaFindingsTest extends TestCase
{
    private string $prefix;

    private ?Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prefix = config('hashtagcmsapi.route_prefix', 'api/hashtagcms');
        $this->seedCmsDataIfEmpty(); // the shared SQLite may have been emptied by a test run before this one
        $this->site = Site::first();
        if ($this->site === null) {
            $this->markTestSkipped('No site seeded in the test database.');
        }
        Cache::flush();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Cache::flush();
        parent::tearDown();
    }

    private function url(string $path): string
    {
        return "/{$this->prefix}/public/{$path}";
    }

    public function test_the_contact_form_keeps_plain_text_only(): void
    {
        $this->postJson($this->url('common/v1/contact'), [
            'site' => $this->site->context,
            'name' => '<a href="https://evil.example/login" style="position:fixed;inset:0">Session expired</a>',
            'email' => 'qa@example.test',
            'comment' => 'Hello <img src=x onerror="alert(1)"><script>alert(2)</script>there',
        ])->assertOk();

        $contact = Contact::withoutGlobalScopes()->where('email', 'qa@example.test')->latest('id')->first();
        $this->assertNotNull($contact);
        $this->assertSame('Session expired', $contact->name);
        $this->assertSame('Hello there', $contact->comment);
    }

    public function test_each_api_rule_has_its_own_counter(): void
    {
        // Analytics pings used to use up the contact form's two a minute.
        for ($i = 0; $i < 3; $i++) {
            $this->postJson($this->url('kpi/v1/publish'), ['site' => $this->site->context]);
        }
        $response = $this->postJson($this->url('common/v1/contact'), [
            'site' => $this->site->context, 'name' => 'QA', 'email' => 'qa2@example.test', 'comment' => 'hi',
        ]);
        $this->assertNotSame(429, $response->getStatusCode());
    }

    public function test_an_unknown_platform_is_a_404_not_a_500(): void
    {
        $lang = DB::table('langs')->value('iso_code');
        $this->getJson($this->url('sites/v1/load-data') . "?site={$this->site->context}&lang={$lang}&platform=zz-none&category=home")
            ->assertStatus(404)->assertJsonPath('message', 'Platform not found');
    }

    public function test_an_unknown_site_or_lang_is_a_404(): void
    {
        $this->getJson($this->url('sites/v1/load-data') . '?site=nope-none&lang=en&platform=web&category=home')
            ->assertStatus(404)->assertJsonPath('message', 'Site not found');
        $this->getJson($this->url('sites/v1/load-data') . "?site={$this->site->context}&lang=zz&platform=web&category=home")
            ->assertStatus(404)->assertJsonPath('message', 'Lang not found');
    }

    public function test_an_array_parameter_is_a_json_400(): void
    {
        $this->getJson($this->url('sites/v1/load-data') . '?site[]=x&lang=en&platform=web&category=home')
            ->assertStatus(400)->assertJsonPath('status', 400);
    }

    public function test_cache_clear_routes_refuse_get(): void
    {
        $route = app('router')->getRoutes()->match(
            Request::create("/{$this->prefix}/private/cache/v1/clear-all", 'POST'));
        $this->assertSame(['POST'], $route->methods());
    }

    public function test_staff_go_to_the_admin_after_signing_in_and_visitors_go_home(): void
    {
        $controller = new LoginController(Request::create('/login'));
        $method = new ReflectionMethod($controller, 'redirectTo');

        $staff = $this->getStaffUser();
        if ($staff === null) {
            $this->markTestSkipped('No staff user seeded.');
        }
        $this->actingAs($staff);
        $this->assertSame(htcms_admin_path(), $method->invoke($controller));

        $visitor = new User(['name' => 'V', 'email' => 'v@example.test']);
        $visitor->user_type = 'Visitor';
        $this->actingAs($visitor);
        $this->assertSame('/', $method->invoke($controller));
    }

    public function test_an_admin_save_without_back_url_and_an_empty_json_save(): void
    {
        $this->getStaffUser(); // seeds the shared SQLite if a run before emptied it, and keeps user 1 staff
        $admin = User::find(1);
        if ($admin === null || ($admin->user_type ?? null) !== 'Staff') {
            $this->markTestSkipped('No seeded admin.');
        }
        $adminPath = $this->getAdminPath();
        $as = $this->actingAs($admin, 'web')->withSession(['site_id' => $this->site->id]);

        // Saved, then answered with an "Undefined array key backURL" error.
        $response = $as->post("/{$adminPath}/zone/store", ['name' => 'QA zone', 'actionPerformed' => 'add']);
        $response->assertOk();
        $this->assertStringNotContainsString('Undefined array key', $response->getContent());
        $this->assertDatabaseHas('zones', ['name' => 'QA zone']);

        // A JSON caller gets the validation errors, not a redirect.
        $as->postJson("/{$adminPath}/zone/store", [])->assertStatus(422)->assertJsonValidationErrors('name');
    }
}
