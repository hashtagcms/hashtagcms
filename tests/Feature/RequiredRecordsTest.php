<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Installer\InstallState;
use HashtagCms\Core\Policies\RequiredRecords;
use HashtagCms\Models\SiteProp;
use HashtagCms\Testing\TestCase;
use HashtagCms\User as AuthUser;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;

/**
 * Records HashtagCMS can't run without can't be deleted from the admin: record 1 of sites, users, langs and
 * platforms, a site's default language/platform/theme/category, themes and hooks still in use, and the core
 * admin modules. Same rules as Java's RequiredRecords.
 */
class RequiredRecordsTest extends TestCase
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

    private function destroy(string $module, int $id): array
    {
        $answer = $this->actingAs(AuthUser::find(1), 'web')
            ->post('/' . $this->getAdminPath() . "/{$module}/destroy/{$id}")->getContent();

        return json_decode($answer, true) ?? [];
    }

    public function test_record_one_and_site_defaults_are_refused(): void
    {
        $this->assertStringContainsString('Site 1', RequiredRecords::deleteDeniedFor('sites', 1));
        $this->assertStringContainsString('User 1', RequiredRecords::deleteDeniedFor('users', 1));
        $this->assertStringContainsString('Language 1', RequiredRecords::deleteDeniedFor('langs', 1));
        $this->assertStringContainsString('Platform 1', RequiredRecords::deleteDeniedFor('platforms', 1));

        $site = DB::table('sites')->where('id', 1)->first();
        $this->assertStringContainsString('default theme of', RequiredRecords::deleteDeniedFor('themes', $site->theme_id));
        $this->assertStringContainsString('default category of', RequiredRecords::deleteDeniedFor('categories', $site->category_id));
        $this->assertNull(RequiredRecords::deleteDeniedFor('users', 999));
        $this->assertNull(RequiredRecords::deleteDeniedFor('pages', 1));
    }

    public function test_hooks_in_use_and_core_admin_modules_are_refused(): void
    {
        // The seeded theme's skeleton places HOOK_HEADER.
        $header = DB::table('hooks')->where('alias', 'HOOK_HEADER')->value('id');
        $this->assertStringContainsString('This hook is still used by', RequiredRecords::deleteDeniedFor('hooks', $header));
        $spare = DB::table('hooks')->insertGetId(['name' => 'Spare', 'alias' => 'HOOK_SPARE_QA', 'direction' => 'vertical']);
        $this->assertNull(RequiredRecords::deleteDeniedFor('hooks', $spare));

        $siteModule = DB::table('cms_modules')->where('controller_name', 'site')->value('id');
        $this->assertStringContainsString('part of HashtagCMS itself', RequiredRecords::deleteDeniedFor('cms_modules', $siteModule));
        $festival = DB::table('cms_modules')->where('controller_name', 'festival')->value('id');
        $this->assertNull(RequiredRecords::deleteDeniedFor('cms_modules', $festival));
    }

    public function test_the_admin_delete_refuses_and_keeps_the_record(): void
    {
        $answer = $this->destroy('site', 1);
        $this->assertSame(0, $answer['success']);
        $this->assertStringContainsString('Site 1 is the main site', $answer['message']['message']);
        $this->assertNotNull(DB::table('sites')->where('id', 1)->whereNull('deleted_at')->first());

        $spare = DB::table('hooks')->insertGetId(['name' => 'Spare', 'alias' => 'HOOK_SPARE_QA', 'direction' => 'vertical']);
        $this->assertTrue((bool) $this->destroy('hook', $spare)['success']);
    }
}
