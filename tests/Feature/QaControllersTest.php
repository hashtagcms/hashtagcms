<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Installer\InstallState;
use HashtagCms\Models\SiteProp;
use HashtagCms\Models\Site;
use HashtagCms\Testing\TestCase;
use HashtagCms\User as AuthUser;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;

/**
 * User-level QA of every controller (2026-12-07): the installer reopened by deleting site_installed, Site settings
 * "Remove selected" deleting what a site cannot run without, the API answering HTML for a wrong method, comments
 * without a category, GET /logout, and the dashboard tiles.
 */
// Named to run after AdminPanelBrowserTest: DatabaseMigrations rolls the shared SQLite back.
class QaControllersTest extends TestCase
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
        $this->installSite(['user_email' => 'owner@test.com', 'user_password' => 'Owner#12345']);
        SiteProp::withoutGlobalScopes()->updateOrCreate(
            ['name' => 'site_installed', 'site_id' => 1, 'platform_id' => 1],
            ['value' => '1', 'group_name' => 'site']
        );
        InstallState::markInstalled();
    }

    protected function tearDown(): void
    {
        InstallState::clearMarker();
        parent::tearDown();
    }

    private function admin(): AuthUser
    {
        return AuthUser::find(1);
    }

    private function url(string $path): string
    {
        return '/' . $this->getAdminPath() . '/' . $path;
    }

    public function test_site_installed_cannot_be_deleted_from_the_admin(): void
    {
        $prop = SiteProp::withoutGlobalScopes()->where('name', 'site_installed')->first();

        $this->assertFalse($prop->delete());
        $this->assertNotNull(SiteProp::withoutGlobalScopes()->where('name', 'site_installed')->first());
    }

    public function test_the_installer_stays_closed_when_site_installed_is_gone(): void
    {
        // Even removed straight from the database, the installer must not reopen and hand out user 1.
        DB::table('site_props')->where('name', 'site_installed')->delete();

        $this->assertTrue(InstallState::isInstalled());
        $this->get('/install')->assertRedirect();
        $this->postJson('/install/save', ['user_email' => 'attacker@evil.test', 'user_password' => 'x12345678'])
            ->assertStatus(403);
        $this->assertSame('owner@test.com', AuthUser::find(1)->email);
    }

    public function test_remove_selected_keeps_the_default_theme_and_system_props(): void
    {
        $site = Site::find(1);
        $installed = SiteProp::withoutGlobalScopes()->where('name', 'site_installed')->first();
        $other = SiteProp::withoutGlobalScopes()->create([
            'name' => 'qa_prop', 'value' => '1', 'site_id' => 1, 'platform_id' => 1, 'group_name' => 'site',
        ]);

        $this->actingAs($this->admin(), 'web')
            ->postJson($this->url('site/removeSettings'), ['site_id' => 1, 'ids' => [$site->theme_id], 'type' => 'themes'])
            ->assertOk()
            ->assertJsonCount(0, 'deleted')
            ->assertJsonPath('skipped.0.id', $site->theme_id);

        $this->actingAs($this->admin(), 'web')
            ->postJson($this->url('site/removeSettings'), ['site_id' => 1, 'ids' => [$installed->id, $other->id], 'type' => 'siteproperties'])
            ->assertOk()
            ->assertJsonCount(1, 'deleted')
            ->assertJsonPath('skipped.0.id', $installed->id);

        $this->assertNotNull(SiteProp::withoutGlobalScopes()->find($installed->id));
        $this->assertNull(SiteProp::withoutGlobalScopes()->withTrashed()->find($other->id));
    }

    public function test_site_settings_endpoints_answer_422_for_bad_input(): void
    {
        $this->actingAs($this->admin(), 'web')
            ->postJson($this->url('site/removeSettings'), ['site_id' => 1, 'ids' => [1]])
            ->assertStatus(422);
        $this->actingAs($this->admin(), 'web')
            ->postJson($this->url('site/saveSettings'), ['site_id' => 1, 'key' => 'Hacked', 'ids' => [1], 'action' => 'add'])
            ->assertStatus(422);
    }

    public function test_a_wrong_method_on_an_api_path_is_a_json_405(): void
    {
        $prefix = config('hashtagcmsapi.route_prefix', 'api/hashtagcms');

        $this->getJson("/{$prefix}/private/cache/v1/clear-all")
            ->assertStatus(405)
            ->assertHeader('Allow', 'POST');
        $this->getJson("/{$prefix}/no/such/route")->assertStatus(404)->assertJsonPath('status', 404);
    }

    public function test_a_comment_without_a_category_says_why(): void
    {
        $prefix = config('hashtagcmsapi.route_prefix', 'api/hashtagcms');

        $this->postJson("/{$prefix}/public/common/v1/comment", [
            'site' => Site::find(1)->context, 'name' => 'QA', 'email' => 'qa@test.com', 'comment' => 'Hello',
        ])->assertStatus(400)->assertJsonStructure(['message' => ['category_id']]);
    }

    public function test_get_logout_does_not_sign_anyone_out(): void
    {
        $user = $this->admin();

        $this->actingAs($user, 'web')->get('/logout');
        $this->assertAuthenticatedAs($user, 'web');
    }
}
