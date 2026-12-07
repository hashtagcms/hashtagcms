<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Installer\InstallState;
use HashtagCms\Core\Utils\AppStorageLink;
use HashtagCms\Models\SiteProp;
use HashtagCms\Testing\TestCase;
use HashtagCms\User as AuthUser;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * QA round 2 (2026-12-07): the storage link the installers never made, the register form answering raw JSON, the bare
 * 404 page, /create on the menu-only modules, and a staff user nobody granted a module to.
 */
// Named to run after AdminPanelBrowserTest: DatabaseMigrations rolls the shared SQLite back.
class QaRound2Test extends TestCase
{
    use DatabaseMigrations;

    private string $tmp;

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

        $this->tmp = sys_get_temp_dir() . '/htcms-qa2-' . uniqid();
        mkdir($this->tmp . '/public', 0755, true);
    }

    protected function tearDown(): void
    {
        InstallState::clearMarker();
        foreach (['/public/storage', '/public/storage/keep.txt'] as $path) {
            if (is_link($this->tmp . $path) || is_file($this->tmp . $path)) {
                @unlink($this->tmp . $path);
            }
        }
        @rmdir($this->tmp . '/public/storage');
        @rmdir($this->tmp . '/public');
        @rmdir($this->tmp . '/storage/app/public');
        @rmdir($this->tmp . '/storage/app');
        @rmdir($this->tmp . '/storage');
        @rmdir($this->tmp . '/elsewhere');
        @rmdir($this->tmp);
        parent::tearDown();
    }

    private function url(string $path): string
    {
        return '/' . $this->getAdminPath() . '/' . $path;
    }

    public function test_the_storage_link_is_made_when_it_is_missing(): void
    {
        $link = $this->tmp . '/public/storage';
        $target = $this->tmp . '/storage/app/public';

        $this->assertSame('linked', AppStorageLink::ensure([$link => $target]));
        $this->assertTrue(is_link($link));
        $this->assertSame($target, readlink($link));
        $this->assertNull(AppStorageLink::ensureOrWarning([$link => $target]));
    }

    public function test_an_existing_storage_link_is_left_alone(): void
    {
        $link = $this->tmp . '/public/storage';
        mkdir($this->tmp . '/elsewhere');
        symlink($this->tmp . '/elsewhere', $link);

        // storage:link was already run (here to another target): nothing is touched and nothing fails.
        $this->assertSame('none', AppStorageLink::ensure([$link => $this->tmp . '/storage/app/public']));
        $this->assertSame($this->tmp . '/elsewhere', readlink($link));
    }

    public function test_a_real_public_storage_folder_is_left_alone(): void
    {
        $link = $this->tmp . '/public/storage';
        mkdir($link);
        file_put_contents($link . '/keep.txt', 'x');

        $this->assertSame('none', AppStorageLink::ensure([$link => $this->tmp . '/storage/app/public']));
        $this->assertFalse(is_link($link));
        $this->assertFileExists($link . '/keep.txt');
    }

    public function test_a_link_that_cannot_be_made_is_a_warning_not_an_error(): void
    {
        $warning = AppStorageLink::ensureOrWarning([$this->tmp . '/no-such-folder/storage' => $this->tmp . '/storage/app/public']);

        $this->assertNotNull($warning);
        $this->assertStringContainsString('php artisan storage:link', $warning);
    }

    public function test_create_on_a_menu_only_module_goes_to_the_module(): void
    {
        foreach (['setting', 'layout', 'localization'] as $module) {
            $this->actingAs(AuthUser::find(1))
                ->get($this->url($module . '/create'))
                ->assertRedirect($this->url($module));
        }
    }

    public function test_a_staff_user_with_no_module_is_told_what_is_missing(): void
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'No Modules', 'email' => 'nomodules@test.com', 'password' => Hash::make('Secret#12345'),
            'user_type' => 'Staff', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('site_user')->insert(['user_id' => $id, 'site_id' => 1]);

        $response = $this->actingAs(AuthUser::find($id))->get($this->url('category'));

        $response->assertStatus(403);
        $response->assertSee('has not been given access to any admin module', false);
    }

    public function test_an_unknown_page_gets_the_themed_404(): void
    {
        $response = $this->get('/no-such-page-qa/at/all/really');

        $response->assertStatus(404);
        $response->assertSee('home page', false);
    }
}
