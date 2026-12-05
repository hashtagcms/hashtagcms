<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Utils\AppUserModel;
use HashtagCms\Testing\TestCase;

/** The browser installer must work on a fresh app where "php artisan cms:install" was never run. */
class BrowserInstallWithoutCliTest extends TestCase
{
    private function tempModel(string $import): string
    {
        $path = tempnam(sys_get_temp_dir(), 'user') . '.php';
        file_put_contents($path, "<?php\n\nnamespace App\\Models;\n\n{$import}\n\nclass User extends Authenticatable\n{\n}\n");
        return $path;
    }

    public function test_a_stock_user_model_is_switched_to_hashtagcms_user(): void
    {
        config(['auth.providers.users.model' => 'App\\Models\\NotLoaded']);
        $path = $this->tempModel(AppUserModel::STOCK_IMPORT);

        $this->assertSame('updated', AppUserModel::useHashtagCmsUser($path));
        $this->assertStringContainsString(AppUserModel::CMS_IMPORT, file_get_contents($path));
        $this->assertSame('already', AppUserModel::useHashtagCmsUser($path));
        unlink($path);
    }

    public function test_a_customised_user_model_is_left_alone(): void
    {
        config(['auth.providers.users.model' => 'App\\Models\\NotLoaded']);
        $path = $this->tempModel('use Some\\Other\\Base as Authenticatable;');

        $this->assertSame('manual', AppUserModel::useHashtagCmsUser($path));
        $this->assertStringContainsString('Some\\Other\\Base', file_get_contents($path));
        unlink($path);
    }

    public function test_nothing_changes_when_the_auth_model_already_is_hashtagcms_user(): void
    {
        config(['auth.providers.users.model' => \HashtagCms\User::class]);
        $path = $this->tempModel(AppUserModel::STOCK_IMPORT);

        $this->assertSame('already', AppUserModel::useHashtagCmsUser($path));
        $this->assertStringContainsString(AppUserModel::STOCK_IMPORT, file_get_contents($path));
        unlink($path);
    }

    public function test_publishing_paths_can_be_registered_outside_the_console(): void
    {
        $provider = app()->getProvider(\HashtagCms\HashtagCmsServiceProvider::class);
        $provider->registerPublishing();
        $provider->registerPublishing(); // second call is a no-op

        $paths = \Illuminate\Support\ServiceProvider::pathsToPublish(\HashtagCms\HashtagCmsServiceProvider::class, 'hashtagcms.assets');
        $this->assertContains(public_path('assets/hashtagcms'), $paths);
    }

    public function test_the_installer_script_is_served_from_the_package(): void
    {
        $installer = new \HashtagCms\Http\Controllers\Installer\InstallController();
        $response = $installer->script();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringStartsWith('application/javascript', $response->headers->get('Content-Type'));
        $this->assertStringEndsWith('public/assets/installer/js/installer.js', str_replace('\\', '/', $response->getFile()->getPathname()));
    }
}
