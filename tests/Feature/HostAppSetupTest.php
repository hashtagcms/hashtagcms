<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Installer\InstallClaim;
use HashtagCms\Core\Installer\InstallSteps;
use HashtagCms\Core\Utils\AppUserModel;
use HashtagCms\Core\Utils\AppWelcomeRoute;
use HashtagCms\Testing\TestCase;
use Illuminate\Support\Facades\DB;

/**
 * When app/Models/User.php cannot be switched to HashtagCms\User (customised, missing or not writable), the install
 * still finishes, and both install paths show the manual step at the very end: the last lines of cms:install, and the
 * last page of the browser installer.
 */
class HostAppSetupTest extends TestCase
{
    private string $appDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->appDir = sys_get_temp_dir() . '/htcms-app-' . bin2hex(random_bytes(4));
        mkdir($this->appDir . '/Models', 0777, true);
        mkdir($this->appDir . '/routes', 0777, true);
        // Point the installer at a throwaway app, never at the test app's own files.
        config([
            'hashtagcms.host_app.user_model' => $this->appDir . '/Models/User.php',
            'hashtagcms.host_app.web_routes' => $this->appDir . '/routes/web.php',
            // The configured model is not a HashtagCms\User yet, as in a new Laravel app.
            'auth.providers.users.model' => 'App\\Models\\NotLoaded',
        ]);
        InstallClaim::make()->release();
    }

    protected function tearDown(): void
    {
        InstallClaim::make()->release();
        @unlink($this->appDir . '/Models/User.php');
        @unlink($this->appDir . '/routes/web.php');
        @rmdir($this->appDir . '/Models');
        @rmdir($this->appDir . '/routes');
        @rmdir($this->appDir);
        parent::tearDown();
    }

    private function writeModel(string $import): string
    {
        $path = $this->appDir . '/Models/User.php';
        file_put_contents($path, "<?php\n\nnamespace App\\Models;\n\n{$import}\n\nclass User extends Authenticatable\n{\n}\n");

        return $path;
    }

    private function freshData(): void
    {
        $steps = app(InstallSteps::class);
        $steps->migrateCore(true);
        $steps->seed();
    }

    public function test_the_warning_spells_out_the_manual_step(): void
    {
        $warning = AppUserModel::manualWarning();
        $this->assertStringContainsString('app/Models/User.php', $warning);
        $this->assertStringContainsString(AppUserModel::STOCK_IMPORT, $warning);
        $this->assertStringContainsString(AppUserModel::CMS_IMPORT, $warning);
    }

    public function test_switch_or_warning_switches_a_stock_model_and_warns_otherwise(): void
    {
        $path = $this->writeModel(AppUserModel::STOCK_IMPORT);
        $this->assertNull(AppUserModel::switchOrWarning());
        $this->assertStringContainsString(AppUserModel::CMS_IMPORT, file_get_contents($path));

        $this->writeModel('use Some\\Other\\Base as Authenticatable;');
        $this->assertSame(AppUserModel::manualWarning(), AppUserModel::switchOrWarning());

        unlink($path);
        $this->assertSame(AppUserModel::manualWarning(), AppUserModel::switchOrWarning(), 'A missing file warns too.');
    }

    public function test_switch_or_warning_never_throws(): void
    {
        // A directory where the file should be: reading it fails, and the install must not stop over it.
        mkdir($this->appDir . '/Models/User.php');
        try {
            $this->assertSame(AppUserModel::manualWarning(), AppUserModel::switchOrWarning());
        } finally {
            rmdir($this->appDir . '/Models/User.php');
        }
    }

    public function test_cms_install_finishes_and_ends_with_the_warning(): void
    {
        $this->freshData();
        $this->writeModel('use Some\\Other\\Base as Authenticatable;');

        $this->artisan('cms:install', ['--admin-email' => 'owner@example.com', '--admin-password' => 'Long-enough-1'])
            ->expectsOutputToContain('Sign in at')
            ->expectsOutputToContain(AppUserModel::CMS_IMPORT)
            ->assertSuccessful();

        $this->assertSame('1', (string) DB::table('site_props')->where('name', 'site_installed')->value('value'));
    }

    public function test_cms_install_switches_the_model_on_the_tables_already_installed_path(): void
    {
        // freshData leaves the tables and data in but the site unconfigured: the path that used to skip the switch.
        $this->freshData();
        $path = $this->writeModel(AppUserModel::STOCK_IMPORT);

        $this->artisan('cms:install')
            ->expectsOutputToContain('The tables and data are already installed.')
            ->doesntExpectOutputToContain('HashtagCMS could not change')
            ->assertSuccessful();

        $this->assertStringContainsString(AppUserModel::CMS_IMPORT, file_get_contents($path));
    }

    public function test_cms_install_shows_the_warning_without_an_admin_email(): void
    {
        $this->freshData();
        $this->writeModel('use Some\\Other\\Base as Authenticatable;');

        $this->artisan('cms:install')
            ->expectsOutputToContain('/install to configure your site')
            ->expectsOutputToContain('The admin will not load until you do this by hand')
            ->assertSuccessful();
    }

    public function test_the_browser_installer_finishes_and_its_last_page_gets_the_warning(): void
    {
        $this->freshData();
        $this->writeModel('use Some\\Other\\Base as Authenticatable;');

        $token = $this->get('/install')->assertStatus(200)->getCookie(InstallClaim::COOKIE)?->getValue();
        $this->assertNotEmpty($token);

        $this->withCredentials()->withCookie(InstallClaim::COOKIE, $token)->postJson('/install/save', [
            'site_name' => 'My Site',
            'site_title' => 'My Site',
            'site_context' => 'web',
            'site_domain' => 'localhost',
            'name' => 'Admin',
            'user_email' => 'admin@example.com',
            'user_password' => 'secret123',
        ])
            ->assertStatus(200)
            ->assertJson(['isInstalled' => 1, 'setupWarnings' => [AppUserModel::manualWarning()]]);

        $this->assertSame('1', (string) DB::table('site_props')->where('name', 'site_installed')->value('value'));
    }

    public function test_the_browser_installer_sends_no_warning_when_the_model_was_switched(): void
    {
        $this->freshData();
        $path = $this->writeModel(AppUserModel::STOCK_IMPORT);

        $token = $this->get('/install')->assertStatus(200)->getCookie(InstallClaim::COOKIE)?->getValue();

        $this->withCredentials()->withCookie(InstallClaim::COOKIE, $token)->postJson('/install/save', [
            'site_name' => 'My Site',
            'site_title' => 'My Site',
            'site_context' => 'web',
            'site_domain' => 'localhost',
            'name' => 'Admin',
            'user_email' => 'admin@example.com',
            'user_password' => 'secret123',
        ])
            ->assertStatus(200)
            ->assertJson(['isInstalled' => 1, 'setupWarnings' => []]);

        $this->assertStringContainsString(AppUserModel::CMS_IMPORT, file_get_contents($path));
    }

    private const STOCK_ROUTES = "<?php\n\nuse Illuminate\\Support\\Facades\\Route;\n\nRoute::get('/', function () {\n    return view('welcome');\n});\n";

    private function writeRoutes(string $source): string
    {
        $path = $this->appDir . '/routes/web.php';
        file_put_contents($path, $source);

        return $path;
    }

    public function test_the_stock_welcome_route_is_commented_out_once(): void
    {
        $path = $this->writeRoutes(self::STOCK_ROUTES);

        $this->assertSame('updated', AppWelcomeRoute::commentOut());
        $source = file_get_contents($path);
        $this->assertStringContainsString(AppWelcomeRoute::MARKER, $source);
        $this->assertStringContainsString("/* Route::get('/', function () {\n    return view('welcome');\n}); */", $source);
        $this->assertStringContainsString('use Illuminate\\Support\\Facades\\Route;', $source);

        // Run again (both installers run it, and a re-install runs it again): nothing more changes.
        $this->assertSame('none', AppWelcomeRoute::commentOut());
        $this->assertSame($source, file_get_contents($path));
    }

    public function test_other_routes_and_missing_files_are_left_alone(): void
    {
        $custom = "<?php\n\nuse Illuminate\\Support\\Facades\\Route;\n\nRoute::get('/', fn () => view('home'));\nRoute::get('/about', function () {\n    return view('welcome');\n});\n";
        $path = $this->writeRoutes($custom);
        $this->assertSame('none', AppWelcomeRoute::commentOut());
        $this->assertSame($custom, file_get_contents($path));
        $this->assertNull(AppWelcomeRoute::commentOutOrWarning());

        // Already commented out by hand.
        $commented = "<?php\n// Route::get('/', function () { return view('welcome'); });\n/*\nRoute::get('/', function () {\n    return view('welcome');\n});\n*/\n";
        $this->writeRoutes($commented);
        $this->assertSame('none', AppWelcomeRoute::commentOut());
        $this->assertSame($commented, file_get_contents($path));

        unlink($path);
        $this->assertSame('none', AppWelcomeRoute::commentOut());
    }

    public function test_two_welcome_routes_need_the_manual_step(): void
    {
        $twice = self::STOCK_ROUTES . "\nRoute::get('/', function () {\n    return view('welcome');\n});\n";
        $path = $this->writeRoutes($twice);

        $this->assertSame(AppWelcomeRoute::manualWarning(), AppWelcomeRoute::commentOutOrWarning());
        $this->assertSame($twice, file_get_contents($path));
    }

    public function test_cms_install_comments_out_the_welcome_route(): void
    {
        $this->freshData();
        $this->writeModel(AppUserModel::STOCK_IMPORT);
        $path = $this->writeRoutes(self::STOCK_ROUTES);

        $this->artisan('cms:install', ['--admin-email' => 'owner@example.com', '--admin-password' => 'Long-enough-1'])
            ->doesntExpectOutputToContain('HashtagCMS could not change')
            ->assertSuccessful();

        $this->assertStringContainsString(AppWelcomeRoute::MARKER, file_get_contents($path));
    }

    public function test_the_browser_installer_lists_every_step_left(): void
    {
        $this->freshData();
        $this->writeModel('use Some\\Other\\Base as Authenticatable;');
        $this->writeRoutes(self::STOCK_ROUTES . "\nRoute::get('/', function () {\n    return view('welcome');\n});\n");

        $token = $this->get('/install')->assertStatus(200)->getCookie(InstallClaim::COOKIE)?->getValue();

        $this->withCredentials()->withCookie(InstallClaim::COOKIE, $token)->postJson('/install/save', [
            'site_name' => 'My Site',
            'site_title' => 'My Site',
            'site_context' => 'web',
            'site_domain' => 'localhost',
            'name' => 'Admin',
            'user_email' => 'admin@example.com',
            'user_password' => 'secret123',
        ])
            ->assertStatus(200)
            ->assertJson(['isInstalled' => 1, 'setupWarnings' => [AppUserModel::manualWarning(), AppWelcomeRoute::manualWarning()]]);
    }
}
