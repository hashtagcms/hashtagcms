<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Policies\AdminAccess;
use HashtagCms\Core\Providers\Admin\AdminServiceProvider;
use HashtagCms\Models\CmsModule;
use HashtagCms\Models\Role;
use HashtagCms\Models\Site;
use HashtagCms\Testing\TestCase;
use HashtagCms\User as AuthUser;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../Support/ReportdemoController.php';

/**
 * Custom admin permissions (docs: "Adding your own permission"): a permission row, #[AdminAction] on a method,
 * $this->can() / authorize() in a controller, @can in Blade, and the built-in Download on its own `download` right.
 */
// Named to run after AdminPanelBrowserTest: DatabaseMigrations rolls the shared SQLite back at the end, and that test
// relies on the seeded database the earlier tests leave behind (AdminRbacTest runs after it for the same reason).
class AdminRbacCustomActionTest extends TestCase
{
    use DatabaseMigrations;

    private int $exportId;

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

        // The app's own permission and module, added as a developer would.
        $this->exportId = DB::table('permissions')->insertGetId(['id' => 100, 'name' => 'export', 'label' => 'Export']);
        CmsModule::create(['name' => 'Report demo', 'controller_name' => 'reportdemo']);
        Role::create(['id' => 50, 'name' => 'exporter', 'label' => 'Exporter']);
        Role::create(['id' => 51, 'name' => 'viewer', 'label' => 'Viewer']);
        $read = DB::table('permissions')->where('name', 'read')->value('id');
        DB::table('permission_role')->insert([
            ['permission_id' => $read, 'role_id' => 50],
            ['permission_id' => $this->exportId, 'role_id' => 50],
            ['permission_id' => $read, 'role_id' => 51],
        ]);

        AdminAccess::flush();
        // Gates are defined at boot from the permissions table: define them again with the rows above.
        (new AdminServiceProvider($this->app))->boot();
    }

    private function staff(string $email, string $role, string $module, int $readonly = 0): AuthUser
    {
        $user = AuthUser::create(['name' => $role, 'email' => $email, 'password' => bcrypt('password'), 'user_type' => 'Staff']);
        $user->roles()->attach(Role::where('name', $role)->first());
        $user->sites()->attach(Site::first());
        DB::table('cms_permissions')->insert([
            'module_id' => CmsModule::where('controller_name', $module)->first()->id,
            'user_id' => $user->id,
            'readonly' => $readonly,
        ]);

        return $user->refresh();
    }

    private function as(AuthUser $user)
    {
        // Guards keep the user of the previous request inside one test; real requests start fresh.
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web')->withSession(['site_id' => Site::first()->id]);
    }

    private function url(string $path): string
    {
        return '/' . $this->getAdminPath() . '/' . $path;
    }

    public function test_admin_action_attribute_needs_the_permission()
    {
        $this->as($this->staff('exporter@test.com', 'exporter', 'reportdemo'))
            ->get($this->url('reportdemo/export'))->assertOk()->assertSee('exported');

        $this->as($this->staff('viewer@test.com', 'viewer', 'reportdemo'))
            ->get($this->url('reportdemo/export'))->assertForbidden();
    }

    public function test_read_only_grant_refuses_a_custom_action()
    {
        $this->as($this->staff('exporter-ro@test.com', 'exporter', 'reportdemo', 1))
            ->get($this->url('reportdemo/export'))->assertForbidden();
    }

    public function test_readonly_actions_config_can_allow_a_custom_action()
    {
        config(['hashtagcmsadmin.permissions.readonly_actions' => ['read', 'download', 'export']]);
        $this->as($this->staff('exporter-ro2@test.com', 'exporter', 'reportdemo', 1))
            ->get($this->url('reportdemo/export'))->assertOk();
    }

    public function test_controller_can_and_authorize_use_the_policy()
    {
        $exporter = $this->staff('exporter2@test.com', 'exporter', 'reportdemo');
        $viewer = $this->staff('viewer2@test.com', 'viewer', 'reportdemo');

        $this->as($exporter)->get($this->url('reportdemo'))->assertSee('can export');
        $this->as($viewer)->get($this->url('reportdemo'))->assertSee('cannot export');

        $this->as($exporter)->get($this->url('reportdemo/authorized'))->assertOk();
        $this->as($viewer)->get($this->url('reportdemo/authorized'))->assertForbidden();
    }

    public function test_blade_can_uses_the_module_policy()
    {
        $exporter = $this->staff('exporter3@test.com', 'exporter', 'reportdemo', 1);
        $this->actingAs($exporter, 'web');
        $module = CmsModule::where('controller_name', 'reportdemo')->first();
        $module->permission = \HashtagCms\Models\CmsPermission::has($module->id, $exporter->id);
        request()->attributes->set('module_info', $module);
        request()->module_info = $module;

        $view = '@can("read") R @endcan @can("export") E @endcan @can("edit") W @endcan';
        // A read-only grant: read yes, export and edit no, even though the role holds export.
        $this->assertSame('R', trim(preg_replace('/\s+/', ' ', Blade::render($view))));
    }

    public function test_download_needs_the_download_right()
    {
        $page = CmsModule::where('controller_name', 'page')->first();
        $this->as($this->staff('viewer3@test.com', 'viewer', 'page'))
            ->get($this->url('page/download'))->assertForbidden();

        DB::table('permission_role')->insert(['permission_id' => DB::table('permissions')->where('name', 'download')->value('id'), 'role_id' => 51]);
        (new AdminServiceProvider($this->app))->boot();
        $this->as($this->staff('viewer4@test.com', 'viewer', 'page'))
            ->get($this->url('page/download'))->assertOk();
    }

    public function test_seeded_roles_keep_download()
    {
        $download = DB::table('permissions')->where('name', 'download')->value('id');
        $this->assertNotNull($download);
        foreach (['admin', 'editor', 'approver', 'contributor', 'ReadOnly'] as $role) {
            $this->assertTrue(DB::table('permission_role')->where('permission_id', $download)
                ->where('role_id', Role::where('name', $role)->value('id'))->exists(), "$role should have download");
        }
    }
}
