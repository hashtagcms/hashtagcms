<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Context\Resolvers\SiteConfigResolver;
use HashtagCms\Core\Policies\AdminAccess;
use HashtagCms\Models\CmsModule;
use HashtagCms\Models\Role;
use HashtagCms\Models\Site;
use HashtagCms\Testing\TestCase;
use HashtagCms\User as AuthUser;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Audit v5 (2026-12-06): admin endpoints that take a site id from the request, file uploads, the category placement
 * endpoints, the language copier and the helpers the admin router must not run.
 */
// Named to run after AdminPanelBrowserTest, like AdminRbacCustomActionTest: DatabaseMigrations rolls the shared SQLite back.
class AdminSiteAccessAndUploadsTest extends TestCase
{
    use DatabaseMigrations;

    private int $otherSiteId;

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
        Storage::fake();
        // Media goes to the public disk (served from /storage); Laravel 11's default "local" disk is private.
        Storage::fake('public');

        $first = Site::first();
        $this->otherSiteId = DB::table('sites')->insertGetId([
            'name' => 'Other site', 'context' => 'other-site', 'domain' => 'other.test',
            'category_id' => $first->category_id, 'theme_id' => $first->theme_id, 'platform_id' => $first->platform_id,
            'lang_id' => $first->lang_id, 'country_id' => $first->country_id, 'currency_id' => $first->currency_id,
        ]);
        AdminAccess::flush();
    }

    /** An admin (role "admin", not super admin) assigned to the first site only. */
    private function siteOneAdmin(): AuthUser
    {
        $user = AuthUser::create(['name' => 'Site one admin', 'email' => 'site1@test.com', 'password' => bcrypt('password'), 'user_type' => 'Staff']);
        $user->roles()->attach(Role::where('name', 'admin')->first());
        $user->sites()->attach(Site::first());

        return $user->refresh();
    }

    /** A staff user with a read-only grant on one module. */
    private function readOnly(string $module): AuthUser
    {
        $user = AuthUser::create(['name' => 'Reader', 'email' => "reader-$module@test.com", 'password' => bcrypt('password'), 'user_type' => 'Staff']);
        $user->roles()->attach(Role::where('name', 'editor')->first());
        $user->sites()->attach(Site::first());
        DB::table('cms_permissions')->insert([
            'module_id' => CmsModule::where('controller_name', $module)->first()->id,
            'user_id' => $user->id,
            'readonly' => 1,
        ]);

        return $user->refresh();
    }

    private function as(AuthUser $user)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web')->withSession(['site_id' => Site::first()->id]);
    }

    private function url(string $path): string
    {
        return '/' . $this->getAdminPath() . '/' . $path;
    }

    public function test_site_endpoints_refuse_a_site_the_user_does_not_manage(): void
    {
        $admin = $this->siteOneAdmin();
        $mine = Site::first()->id;
        $other = $this->otherSiteId;

        $this->as($admin)->getJson($this->url("site/getBySite/$other/siteproperties"))->assertForbidden();
        $this->as($admin)->getJson($this->url("site/getBySite/$mine/siteproperties"))->assertOk();
        $this->as($admin)->get($this->url("site/settings/$other"))->assertForbidden();

        $this->as($admin)->postJson($this->url('site/saveSettings'), ['site_id' => $other, 'key' => 'platform', 'ids' => [1], 'action' => 'add'])
            ->assertForbidden();
        $this->as($admin)->postJson($this->url('site/removeSettings'), ['site_id' => $other, 'ids' => [1], 'type' => 'themes'])
            ->assertForbidden();
        $this->as($admin)->postJson($this->url('site/copySettings'), [
            'fromSite' => ['site_id' => $mine, 'data' => []], 'toSite' => ['site_id' => $other], 'type' => 'themes',
        ])->assertForbidden();
        $this->as($admin)->postJson($this->url('site/cloneSite'), ['sourceSiteId' => $mine, 'tagetSiteId' => $other])
            ->assertForbidden();

        // The site lists hold only the user's own sites.
        $ids = collect($this->as($admin)->getJson($this->url('site/getAllSite'))->assertOk()->json())->pluck('id')->all();
        $this->assertSame([$mine], $ids);
    }

    public function test_category_placement_is_limited_to_the_users_sites(): void
    {
        $admin = $this->siteOneAdmin();
        $category = DB::table('category_site')->where('site_id', Site::first()->id)->first();

        $this->as($admin)->postJson($this->url('category/insertCategory'), [
            'data' => ['category_id' => $category->category_id, 'site_id' => $this->otherSiteId, 'platform_id' => 1],
            'applicableForAllPlatforms' => false,
        ])->assertForbidden();
        $this->assertSame(0, DB::table('category_site')->where('site_id', $this->otherSiteId)->count());
    }

    public function test_delete_category_never_deletes_from_an_empty_where(): void
    {
        $before = DB::table('category_site')->count();
        $this->assertGreaterThan(1, $before);
        $superAdmin = AuthUser::find(1);

        $this->as($superAdmin)->postJson($this->url('category/deleteCategory'), ['where' => []])->assertStatus(422);
        $this->as($superAdmin)->postJson($this->url('category/deleteCategory'), ['where' => ['publish_status' => 1]])->assertStatus(422);
        $this->assertSame($before, DB::table('category_site')->count());

        // What the category settings screen sends: the category (and platform), no site. Only that category goes.
        $row = DB::table('category_site')->first();
        $this->as($superAdmin)->postJson($this->url('category/deleteCategory'), [
            'where' => ['category_id' => $row->category_id, 'platform_id' => $row->platform_id, 'microsite_id' => 0],
        ])->assertOk();
        $this->assertSame(0, DB::table('category_site')->where(['category_id' => $row->category_id, 'platform_id' => $row->platform_id])->count());
        $this->assertGreaterThan(0, DB::table('category_site')->count());
    }

    /** Everything written to either disk, so a file that landed on the wrong one still fails the test. */
    private function storedFiles(): array
    {
        return array_merge(Storage::allFiles(), Storage::disk('public')->allFiles());
    }

    public function test_uploads_refuse_file_types_outside_the_allow_list(): void
    {
        $superAdmin = AuthUser::find(1);

        $this->as($superAdmin)->post($this->url('gallery/uploadFiles'), [
            'images' => [UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1;')],
            'mediaType' => 'image', 'groupName' => '', 'tags' => '',
        ], ['Accept' => 'application/json'])->assertStatus(422);
        $this->assertSame([], array_filter($this->storedFiles(), fn ($f) => str_ends_with($f, '.php')));

        $this->as($superAdmin)->post($this->url('gallery/uploadFiles'), [
            'images' => [UploadedFile::fake()->image('photo.png')],
            'mediaType' => 'image', 'groupName' => '', 'tags' => '',
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('status', true);
        $stored = $this->storedFiles();
        $this->assertCount(1, $stored);
        $this->assertStringEndsWith('.png', $stored[0]);
    }

    public function test_allow_list_can_be_configured(): void
    {
        config(['hashtagcmsadmin.media.allowed_extensions' => 'png, .WEBP']);
        $this->assertSame(['png', 'webp'], \HashtagCms\Http\Controllers\Admin\BaseAdminController::allowedUploadExtensions());
        config(['hashtagcmsadmin.media.allowed_extensions' => '']);
        $this->assertContains('pdf', \HashtagCms\Http\Controllers\Admin\BaseAdminController::allowedUploadExtensions());
        $this->assertNotContains('svg', \HashtagCms\Http\Controllers\Admin\BaseAdminController::allowedUploadExtensions());
    }

    public function test_read_only_gallery_grant_cannot_upload(): void
    {
        $this->as($this->readOnly('gallery'))->post($this->url('gallery/uploadFiles'), [
            'images' => [UploadedFile::fake()->image('photo.png')], 'mediaType' => 'image', 'tags' => '',
        ], ['Accept' => 'application/json'])->assertForbidden();
        $this->assertSame([], $this->storedFiles());
    }

    public function test_language_copier_needs_a_post_the_edit_right_and_lang_tables(): void
    {
        $query = '?sourceLang=1&targetLang=2&tables=page_langs';
        $this->as(AuthUser::find(1))->get($this->url('language/translateNow' . $query))->assertStatus(405);

        $this->as($this->readOnly('language'))->postJson($this->url('language/translateNow'), [
            'sourceLang' => 1, 'targetLang' => 2, 'tables' => ['page_langs'],
        ])->assertForbidden();

        $this->as(AuthUser::find(1))->postJson($this->url('language/translateNow'), [
            'sourceLang' => 1, 'targetLang' => 2, 'tables' => ['users'],
        ])->assertStatus(400);
    }

    public function test_router_refuses_trait_helpers_in_any_spelling(): void
    {
        $admin = AuthUser::find(1);
        $other = $this->otherSiteId;

        $this->as($admin)->get($this->url("page/getSupportedSiteLang/$other"))->assertForbidden();
        $this->as($admin)->get($this->url('page/infoLog/x'))->assertForbidden();
        $this->as($admin)->get($this->url('page/INFOLOG/x'))->assertForbidden();
        $this->as($admin)->get($this->url('page/viewNow/common.error'))->assertForbidden();
        $this->as($admin)->get($this->url('page/Middleware'))->assertForbidden();
    }

    public function test_seeded_social_modules_use_single_quotes(): void
    {
        foreach (DB::table('modules')->whereIn('alias', ['MODULE_SOCIAL', 'MODULE_EXAMPLE_QUERYSERVICE'])->get() as $module) {
            $sql = $module->alias === 'MODULE_SOCIAL' ? $module->data_handler : $module->query_statement;
            $this->assertStringContainsString("group_name='SocialLinks'", $sql);
            $this->assertStringNotContainsString('"', $sql);
        }
    }

    public function test_quote_fix_migration_rewrites_old_rows_only(): void
    {
        DB::table('modules')->where('alias', 'MODULE_SOCIAL')
            ->update(['data_handler' => 'select * from site_props where group_name="SocialLinks"']);
        $migration = require __DIR__ . '/../../database/migrations/2026_12_06_000001_fix_social_module_quotes.php';
        $migration->up();
        $this->assertSame("select * from site_props where group_name='SocialLinks'",
            DB::table('modules')->where('alias', 'MODULE_SOCIAL')->value('data_handler'));
    }

    public function test_clear_cache_is_only_for_debug_or_staff(): void
    {
        config(['app.debug' => false]);
        $this->app['auth']->forgetGuards();
        $this->assertFalse(SiteConfigResolver::mayClearCache());

        $visitor = AuthUser::create(['name' => 'V', 'email' => 'v@test.com', 'password' => bcrypt('x'), 'user_type' => 'Visitor']);
        $this->actingAs($visitor, 'web');
        $this->assertFalse(SiteConfigResolver::mayClearCache());

        $this->app['auth']->forgetGuards();
        $this->actingAs(AuthUser::find(1), 'web');
        $this->assertTrue(SiteConfigResolver::mayClearCache());

        $this->app['auth']->forgetGuards();
        config(['app.debug' => true]);
        $this->assertTrue(SiteConfigResolver::mayClearCache());
    }

    public function test_validation_rules_are_built_off_mysql(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $command = new class {
            use \HashtagCms\Console\Commands\Common;

            public function rules(string $table): array
            {
                return $this->getFormattedFieldsValue($table);
            }
        };
        $rules = $command->rules('countries');
        $this->assertNotEmpty($rules);
        $this->assertArrayHasKey('iso_code', $rules);
        $this->assertStringContainsString('string', $rules['iso_code']);
    }
}
