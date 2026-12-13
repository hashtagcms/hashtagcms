<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Upgrade\UpgradeCheck;
use HashtagCms\Testing\TestCase;
use Illuminate\Support\Facades\File;

/**
 * cms:upgrade-check: each check against a fake package folder and a fake app folder.
 */
class UpgradeCheckTest extends TestCase
{
    private string $root;
    private string $package;
    private string $appDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/htcms-upgrade-' . uniqid();
        $this->package = $this->root . '/package';
        $this->appDir = $this->root . '/app';

        $this->write($this->package . '/public/assets/be/modern/js/app.js', 'new admin');
        $this->write($this->package . '/public/assets/installer/js/installer.js', 'installer');
        $this->write($this->package . '/resources/views/be/modern/common/sidebar.blade.php', 'sidebar');
        $this->write($this->package . '/package.json', json_encode(['dependencies' => [UpgradeCheck::KIT => '2.1.3']]));
        $this->write($this->package . '/config/hashtagcmsadmin.php', "<?php return ['version' => env('BE_RESOURCE_VERSION', '131220261300')];");
        File::makeDirectory($this->package . '/database/migrations', 0777, true);

        // An app that is up to date.
        $this->write($this->appDir . '/public/assets/hashtagcms/be/modern/js/app.js', 'new admin');
        $this->write($this->appDir . '/public/assets/hashtagcms/installer/js/installer.js', 'installer');
        File::makeDirectory($this->appDir . '/public/storage', 0777, true);
        config(['hashtagcmsadmin.cmsInfo.version' => '131220261300', 'filesystems.links' => [$this->appDir . '/public/storage' => '/x']]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function write(string $file, string $content): void
    {
        File::ensureDirectoryExists(dirname($file));
        file_put_contents($file, $content);
    }

    private function check(): UpgradeCheck
    {
        return new UpgradeCheck(null, $this->package, $this->appDir, $this->appDir . '/public', $this->appDir . '/resources/views/vendor/hashtagcms');
    }

    private function statuses(): array
    {
        return array_column($this->check()->run(), 'status', 'key');
    }

    public function test_an_app_that_is_up_to_date_has_nothing_to_do(): void
    {
        $this->artisan('migrate')->run();
        $statuses = $this->statuses();

        $this->assertNotContains(UpgradeCheck::TODO, $statuses);
        $this->assertSame(UpgradeCheck::OK, $statuses['admin_assets']);
        $this->assertSame(UpgradeCheck::SKIP, $statuses['admin_ui_kit']);
    }

    public function test_an_old_admin_script_is_found_with_the_copy_command(): void
    {
        $this->write($this->appDir . '/public/assets/hashtagcms/be/modern/js/app.js', 'old admin');

        $result = $this->check()->adminAssets();

        $this->assertSame(UpgradeCheck::TODO, $result['status']);
        $this->assertStringContainsString('modern/js/app.js', $result['detail']);
        $this->assertStringContainsString('cp -R', $result['fix']);
    }

    public function test_unpublished_assets_are_reported(): void
    {
        File::deleteDirectory($this->appDir . '/public/assets/hashtagcms/installer');

        $this->assertSame(UpgradeCheck::TODO, $this->check()->publishedAssets('installer', 'Installer assets')['status']);
    }

    public function test_an_app_that_builds_its_own_admin_is_checked_by_kit_version(): void
    {
        $this->write($this->appDir . '/package.json', json_encode(['devDependencies' => [UpgradeCheck::KIT => '^2.1.2']]));
        $this->write($this->appDir . '/public/assets/hashtagcms/be/modern/js/app.js', 'their own build');

        $statuses = $this->statuses();
        $this->assertSame(UpgradeCheck::SKIP, $statuses['admin_assets']);
        $this->assertSame(UpgradeCheck::TODO, $statuses['admin_ui_kit']);
        $this->assertSame('npm install @hashtagcms/admin-ui-kit@2.1.3 && npm run build', $this->check()->adminUiKit()['fix']);

        $this->write($this->appDir . '/package.json', json_encode(['dependencies' => [UpgradeCheck::KIT => '2.1.3']]));
        $this->assertSame(UpgradeCheck::OK, $this->check()->adminUiKit()['status']);
    }

    public function test_an_older_asset_version_must_be_bumped(): void
    {
        config(['hashtagcmsadmin.cmsInfo.version' => '101220261300']);
        $this->assertSame(UpgradeCheck::TODO, $this->check()->assetVersion()['status']);
        $this->assertSame('php artisan cms:version-bump --be', $this->check()->assetVersion()['fix']);

        // A newer one (cms:version-bump writes the current date and time, sometimes with seconds) is fine.
        config(['hashtagcmsadmin.cmsInfo.version' => '01012027093015']);
        $this->assertSame(UpgradeCheck::OK, $this->check()->assetVersion()['status']);

        // A custom value can't be compared: a warning only.
        config(['hashtagcmsadmin.cmsInfo.version' => 'release-7']);
        $this->assertSame(UpgradeCheck::WARN, $this->check()->assetVersion()['status']);
    }

    public function test_a_missing_storage_link_is_reported_only_when_the_app_links_it(): void
    {
        File::deleteDirectory($this->appDir . '/public/storage');
        $this->assertSame(UpgradeCheck::TODO, $this->check()->storageLink()['status']);

        config(['filesystems.links' => ['/somewhere/else' => '/x']]);
        $this->assertSame(UpgradeCheck::SKIP, $this->check()->storageLink()['status']);
    }

    public function test_published_admin_views_that_differ_are_only_a_warning(): void
    {
        $this->write($this->appDir . '/resources/views/vendor/hashtagcms/be/modern/common/sidebar.blade.php', 'sidebar');
        $this->assertSame(UpgradeCheck::OK, $this->check()->publishedViews()['status']);

        $this->write($this->appDir . '/resources/views/vendor/hashtagcms/be/modern/common/sidebar.blade.php', 'my sidebar');
        $result = $this->check()->publishedViews();
        $this->assertSame(UpgradeCheck::WARN, $result['status']);
        $this->assertStringContainsString('modern/common/sidebar.blade.php', $result['detail']);
    }

    public function test_pending_migrations_are_listed(): void
    {
        $this->artisan('migrate')->run();
        $this->write($this->package . '/database/migrations/2099_01_01_000000_add_something.php', '<?php return new class extends Illuminate\Database\Migrations\Migration {};');

        $result = $this->check()->migrations();

        $this->assertSame(UpgradeCheck::TODO, $result['status']);
        $this->assertStringContainsString('2099_01_01_000000_add_something', $result['detail']);
        $this->assertSame('php artisan migrate', $result['fix']);
    }

    public function test_the_command_prints_each_check_and_fails_when_something_is_to_do(): void
    {
        $this->artisan('migrate')->run();
        $this->app->instance(UpgradeCheck::class, $this->check());
        $this->artisan('cms:upgrade-check')->expectsOutputToContain('Admin assets')->assertExitCode(0);

        $this->write($this->appDir . '/public/assets/hashtagcms/be/modern/js/app.js', 'old admin');
        $this->app->instance(UpgradeCheck::class, $this->check());
        $this->artisan('cms:upgrade-check')->expectsOutputToContain('1 thing to do.')->assertExitCode(1);
    }
}
