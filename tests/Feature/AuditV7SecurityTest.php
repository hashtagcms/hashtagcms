<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Policies\AdminAccess;
use HashtagCms\Core\Policies\StaffRules;
use HashtagCms\Core\Traits\Admin\Searcher;
use HashtagCms\Core\Utils\ServiceUrlGuard;
use HashtagCms\Models\Gallery;
use HashtagCms\Models\Role;
use HashtagCms\Models\Site;
use HashtagCms\Models\User as UserModel;
use HashtagCms\Queue\SyncQueueBuffer;
use HashtagCms\Testing\TestCase;
use HashtagCms\User as AuthUser;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Audit v7 (2026-12-08): Page Manager filters and site access, author and role escalation, gallery site access,
 * hidden-column search, the login page's error message, service URL checks, gallery sorting and the sync queue.
 */
// Named to run after AdminPanelBrowserTest: DatabaseMigrations rolls the shared SQLite back.
class AuditV7SecurityTest extends TestCase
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

    private function as(AuthUser $user)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web')->withSession(['site_id' => Site::first()->id]);
    }

    private function url(string $path): string
    {
        return '/' . $this->getAdminPath() . '/' . $path;
    }

    private function pageManagerWhere(array $extra = []): array
    {
        $site = Site::first();

        return array_merge(['site_id' => $site->id, 'microsite_id' => 0, 'platform_id' => $site->platform_id,
            'category_id' => $site->category_id], $extra);
    }

    public function test_page_manager_refuses_other_sites_unknown_columns_and_open_deletes(): void
    {
        $admin = $this->siteOneAdmin();
        $site = Site::first();
        $rows = DB::table('module_site')->where('site_id', $site->id)->count();
        $this->assertGreaterThan(0, $rows);

        // another site
        $this->as($admin)->postJson($this->url('homepage/removeModules'), [
            'where' => ['site_id' => $this->otherSiteId, 'platform_id' => 1, 'category_id' => 1],
            'applicableForAllPlatforms' => false,
        ])->assertForbidden();
        $this->as($admin)->postJson($this->url('homepage/copyData'), [
            'fromData' => $this->pageManagerWhere(), 'toData' => ['site_id' => $this->otherSiteId, 'platform_id' => 1, 'category_id' => 1],
        ])->assertForbidden();

        // no category, or a filter that is not a number: refused, nothing deleted
        $this->as($admin)->postJson($this->url('homepage/removeModules'), [
            'where' => ['site_id' => $site->id, 'platform_id' => $site->platform_id], 'applicableForAllPlatforms' => false,
        ])->assertStatus(422);
        $this->as($admin)->postJson($this->url('homepage/removeModules'), [
            'where' => $this->pageManagerWhere(['module_id' => 'hcms_1']), 'applicableForAllPlatforms' => false,
        ])->assertStatus(422);
        $this->assertSame($rows, DB::table('module_site')->where('site_id', $site->id)->count());

        // a column name that is not a module_site filter never reaches the query
        $row = DB::table('module_site')->where($this->pageManagerWhere())->first();
        $this->assertNotNull($row);
        $this->as($admin)->postJson($this->url('homepage/removeModules'), [
            'where' => $this->pageManagerWhere(['module_id' => $row->module_id, 'hook_id' => $row->hook_id, '1 = 1 or site_id' => 1]),
            'applicableForAllPlatforms' => false,
        ])->assertOk();
        $this->assertSame(0, DB::table('module_site')->where($this->pageManagerWhere(['module_id' => $row->module_id, 'hook_id' => $row->hook_id]))->count());
        $this->assertGreaterThan(0, DB::table('module_site')->where('site_id', $site->id)->count());
    }

    public function test_only_a_super_admin_grants_admin_roles_or_edits_admins(): void
    {
        $admin = $this->siteOneAdmin();
        $adminRole = Role::where('name', 'admin')->first();

        $this->as($admin)->post($this->url('author/store'), [
            'name' => 'New admin', 'email' => 'newadmin@test.com', 'password' => 'password123', 'user_type' => 'Staff',
            'roles' => [$adminRole->id], 'updateRoles' => 1, 'actionPerformed' => 'add', 'id' => 0,
        ])->assertSee('Only a super admin can give admin roles.');
        $this->assertNull(UserModel::where('email', 'newadmin@test.com')->first());

        // their own roles and sites: no; their own name: yes
        $this->as($admin)->post($this->url('author/store'), [
            'name' => 'Renamed', 'email' => $admin->email, 'user_type' => 'Staff', 'actionPerformed' => 'edit', 'id' => $admin->id,
            'sites' => [Site::first()->id, $this->otherSiteId], 'updateSites' => 1,
        ])->assertSee('You cannot change your own roles, sites or user type.');
        $this->as($admin)->post($this->url('author/store'), [
            'name' => 'Renamed', 'email' => $admin->email, 'user_type' => 'Staff', 'actionPerformed' => 'edit', 'id' => $admin->id,
        ])->assertOk();
        $this->assertSame('Renamed', $admin->fresh()->name);

        // another admin's account
        $this->as($admin)->post($this->url('author/store'), [
            'name' => 'Hacked', 'email' => AuthUser::find(1)->email, 'user_type' => 'Staff', 'actionPerformed' => 'edit', 'id' => 1,
            'password' => 'newpassword1',
        ])->assertSee('Only a super admin can manage an admin.');
        $this->assertNotSame('Hacked', AuthUser::find(1)->name);

        // module grants for themselves
        $this->as($admin)->postJson($this->url('author/saveModulePermissions'), ['userId' => $admin->id, 'cmsModuleData' => []])
            ->assertForbidden();
    }

    public function test_a_super_admin_edits_their_own_account_but_the_last_one_stays_super_admin(): void
    {
        $super = AuthUser::find(1);
        $superRole = Role::where('name', 'super-admin')->first();
        $editorRole = Role::where('name', 'editor')->first();
        $this->assertSame(StaffRules::RANK_SUPER, StaffRules::userRank($super));
        DB::table('role_user')->where('user_id', '<>', $super->id)->where('role_id', $superRole->id)->delete();

        // own sites and module permissions: yes
        $this->as($super)->post($this->url('author/store'), [
            'name' => $super->name, 'email' => $super->email, 'user_type' => 'Staff', 'actionPerformed' => 'edit', 'id' => $super->id,
            'sites' => [Site::first()->id, $this->otherSiteId], 'updateSites' => 1,
        ])->assertOk()->assertDontSee('You cannot change your own');
        $this->assertSame(2, $super->fresh()->sites()->count());
        $this->assertNull(StaffRules::modulePermissionsDenied($super, $super));

        // the last super admin can't drop the role or become a visitor
        $this->assertStringStartsWith('You are the only super admin', (string) StaffRules::userSaveDenied($super, $super, [$editorRole->id], null));
        $this->assertStringStartsWith('You are the only super admin', (string) StaffRules::userSaveDenied($super, $super, null, null, 'Visitor'));
        $this->assertNull(StaffRules::userSaveDenied($super, $super, [$superRole->id, $editorRole->id], null));

        // with a second super admin, they can
        $other = AuthUser::create(['name' => 'Second super', 'email' => 'super2@test.com', 'password' => bcrypt('password'), 'user_type' => 'Staff']);
        $other->roles()->attach($superRole);
        $this->assertNull(StaffRules::userSaveDenied($super, $super, [$editorRole->id], null));
        $this->assertSame('You cannot delete your own account.', StaffRules::userDeleteDenied($super, $super));
    }

    public function test_only_a_super_admin_creates_or_renames_admin_roles(): void
    {
        $admin = $this->siteOneAdmin();
        $editor = Role::where('name', 'editor')->first();

        $this->as($admin)->post($this->url('role/store'), [
            'name' => 'super-admin', 'label' => 'x', 'actionPerformed' => 'edit', 'id' => $editor->id,
        ])->assertSee('Only a super admin can create or rename a role to super-admin.');
        $this->assertSame('editor', $editor->fresh()->name);

        $this->as($admin)->post($this->url('role/store'), [
            'name' => 'admin2', 'label' => 'x', 'actionPerformed' => 'edit', 'id' => Role::where('name', 'admin')->first()->id,
        ])->assertSee('Only a super admin can edit an admin role.');

        $this->as($admin)->post($this->url('role/store'), ['name' => 'Admin', 'label' => 'x', 'actionPerformed' => 'add'])
            ->assertSee('Only a super admin can create or rename a role to Admin.');
        $this->assertSame(0, Role::where('name', 'Admin')->count());
    }

    public function test_people_and_roles_can_only_be_managed_below_your_rank(): void
    {
        $admin = $this->siteOneAdmin();
        $editorRole = Role::where('name', 'editor')->first();
        $siteOne = Site::first();

        // An admin deletes neither themselves, another admin nor the super admin, nor an admin role...
        $this->assertStringContainsString('You cannot delete your own account.', $this->as($admin)->delete($this->url('author/destroy/' . $admin->id))->getContent());
        $this->assertStringContainsString('Only a super admin can manage an admin.', $this->as($admin)->delete($this->url('author/destroy/1'))->getContent());
        $this->assertNotNull(AuthUser::find(1));
        $adminRole = Role::where('name', 'admin')->first();
        $this->assertStringContainsString('Only a super admin can delete an admin role.', $this->as($admin)->delete($this->url('role/destroy/' . $adminRole->id))->getContent());
        $this->assertNotNull($adminRole->fresh());

        // ...but manages an editor on their own site, and not one who also works on another site.
        $editor = AuthUser::create(['name' => 'Ed', 'email' => 'ed@test.com', 'password' => bcrypt('password'), 'user_type' => 'Staff']);
        $editor->roles()->attach($editorRole);
        $editor->sites()->attach($siteOne);
        $wide = AuthUser::create(['name' => 'Wide', 'email' => 'wide@test.com', 'password' => bcrypt('password'), 'user_type' => 'Staff']);
        $wide->roles()->attach($editorRole);
        $wide->sites()->attach([$siteOne->id, $this->otherSiteId]);
        $this->assertStringContainsString('sites you do not manage', $this->as($admin)->delete($this->url('author/destroy/' . $wide->id))->getContent());
        $this->assertNotNull(UserModel::find($wide->id));
        $this->as($admin)->delete($this->url('author/destroy/' . $editor->id));
        $this->assertNull(UserModel::find($editor->id));

        // An editor (rank staff) manages neither another editor nor the editor role.
        $ed2 = AuthUser::create(['name' => 'Ed2', 'email' => 'ed2@test.com', 'password' => bcrypt('password'), 'user_type' => 'Staff']);
        $ed2->roles()->attach($editorRole);
        $this->assertSame('You can only manage people ranked below you.', StaffRules::userDeleteDenied($ed2->refresh(), $wide->refresh()));
        $this->assertSame('You can only change roles ranked below your own.', StaffRules::roleSaveDenied($ed2, $editorRole, 'editor'));
        $this->assertSame('You can only give roles ranked below your own.', StaffRules::userSaveDenied($ed2, null, [$editorRole->id], null, 'Staff'));
        $this->assertNull(StaffRules::userSaveDenied($ed2, null, [], null, 'Visitor'));

        // Even a super admin cannot delete or rename the super admin role, or delete themselves.
        $super = AuthUser::find(1);
        $superRole = Role::where('name', 'super-admin')->first();
        $this->assertSame('The super admin role cannot be deleted.', StaffRules::roleDeleteDenied($super, $superRole));
        $this->assertSame('The super admin role cannot be renamed.', StaffRules::roleSaveDenied($super, $superRole, 'boss'));
        $this->assertNull(StaffRules::roleSaveDenied($super, $superRole, 'super-admin'));
        $this->assertSame('You cannot delete your own account.', StaffRules::userDeleteDenied($super, $super));
        $this->assertNull(StaffRules::userDeleteDenied($super, $admin));
    }

    public function test_modules_without_a_form_send_create_and_edit_to_their_list(): void
    {
        $super = AuthUser::find(1);
        foreach (['cmslog', 'contact', 'subscriber', 'comment'] as $module) {
            $this->as($super)->get($this->url($module . '/create'))->assertRedirect();
            $this->as($super)->get($this->url($module . '/edit/1'))->assertRedirect();
        }
        $this->as($super)->get($this->url('page/create'))->assertOk();
    }

    public function test_gallery_lookups_and_sorting_stay_on_the_users_sites(): void
    {
        $admin = $this->siteOneAdmin();
        $this->as($admin)->getJson($this->url('gallery/getGalleryGroup?site_id=' . $this->otherSiteId . '&q=a'))->assertForbidden();
        $this->as($admin)->getJson($this->url('gallery/getGalleryGroup?q=a'))->assertOk();

        $mine = DB::table('galleries')->insertGetId(['site_id' => Site::first()->id, 'media_type' => 'image', 'path' => 'a.png', 'position' => 1]);
        $theirs = DB::table('galleries')->insertGetId(['site_id' => $this->otherSiteId, 'media_type' => 'image', 'path' => 'b.png', 'position' => 1]);
        $this->as($admin)->postJson($this->url('gallery/updateIndex'), ['data' => [
            ['id' => $mine, 'position' => 7], ['id' => $theirs, 'position' => 9],
        ]])->assertOk()->assertJson(['isSaved' => true]);
        $this->assertSame(7, (int) DB::table('galleries')->where('id', $mine)->value('position'));
        $this->assertSame(1, (int) DB::table('galleries')->where('id', $theirs)->value('position'));
    }

    public function test_hidden_columns_cannot_be_searched(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UserModel::searchData('', 'password', 'like%', '$2y');
    }

    public function test_search_accepts_only_listed_columns(): void
    {
        $searcher = new class {
            use Searcher;

            public static function check(string $f, array $fields): bool
            {
                return self::isSearchableField($f, $fields);
            }
        };
        $fields = ['id', 'name', ['label' => 'Roles', 'key' => 'roles.name'], 'email'];
        $this->assertTrue($searcher::check('name', $fields));
        $this->assertTrue($searcher::check('roles.name', $fields));
        $this->assertTrue($searcher::check('id', $fields));
        $this->assertFalse($searcher::check('password', $fields));
        $this->assertFalse($searcher::check('remember_token', $fields));
    }

    public function test_login_page_escapes_the_error_message(): void
    {
        // The frontend login page needs a seeded "login" category; render its module view directly instead.
        $this->app->instance('request', \Illuminate\Http\Request::create('/login', 'GET', [
            'error_code' => 1, 'error_message' => '<script>alert(1)</script>',
        ]));
        $html = view('hashtagcms::fe.modern.auth.login', ['errors' => new \Illuminate\Support\ViewErrorBag])->render();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function test_service_urls_never_reach_metadata_or_link_local_addresses(): void
    {
        $this->assertNotNull(ServiceUrlGuard::refusal('http://169.254.169.254/latest/meta-data/'));
        $this->assertNotNull(ServiceUrlGuard::refusal('http://[fe80::1]/x'));
        $this->assertNotNull(ServiceUrlGuard::refusal('http://[::ffff:169.254.169.254]/x'));
        $this->assertNotNull(ServiceUrlGuard::refusal('http://metadata.google.internal/x'));
        $this->assertNotNull(ServiceUrlGuard::refusal('file:///etc/passwd'));
        $this->assertNull(ServiceUrlGuard::refusal('http://127.0.0.1:8000/api/x'));

        config(['hashtagcms.service_urls.block_private' => true]);
        $this->assertNotNull(ServiceUrlGuard::refusal('http://127.0.0.1:8000/api/x'));
        $this->assertNotNull(ServiceUrlGuard::refusal('http://10.0.0.5/x'));
        $this->assertNotNull(ServiceUrlGuard::refusal('http://[fd00::5]/x'));

        config(['hashtagcms.service_urls.block_private' => false, 'hashtagcms.service_urls.allowed_hosts' => 'api.example.com, *.cdn.example.com']);
        $this->assertNull(ServiceUrlGuard::refusal('https://api.example.com/x'));
        $this->assertNull(ServiceUrlGuard::refusal('https://eu.cdn.example.com/x'));
        $this->assertNotNull(ServiceUrlGuard::refusal('https://evil.example.org/x'));
    }

    public function test_sync_queue_runs_retries_and_survives_a_job_that_cannot_be_built(): void
    {
        if (! Schema::hasTable('sync_queue_jobs')) {
            $this->markTestSkipped('sync_queue_jobs table not migrated.');
        }
        // A missing class: its constructor never runs, which used to end in method_exists(null, 'failed').
        SyncQueueBuffer::push('HashtagCms\\Tests\\DoesNotExistJob', [], 'job-missing-class');
        $status = SyncQueueBuffer::getJobStatus('job-missing-class');
        $this->assertSame('failed', $status['status']);
        $this->assertSame(3, (int) DB::table('sync_queue_jobs')->where('id', 'job-missing-class')->value('attempts') + 1);
    }
}
