<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Installer\InstallStepFailed;
use HashtagCms\Core\Installer\InstallSteps;
use HashtagCms\Events\HashtagCmsInstalled;
use HashtagCms\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;

/**
 * A fresh install with a package whose migration writes data that needs the core seed (a module and a permission
 * for user 1). Core migrations, then the seed, then the package migrations, then HashtagCmsInstalled.
 *
 * These tests rebuild the test database, as InstallationTest does.
 */
class InstallOrderTest extends TestCase
{
    private const SAMPLE = __DIR__ . '/../Fixtures/SamplePackage/migrations';
    private const BROKEN = __DIR__ . '/../Fixtures/BrokenPackage/migrations';

    private function usePackageMigrations(string $dir): void
    {
        $this->app['migrator']->path(realpath($dir));
    }

    public function test_a_fresh_install_with_a_data_writing_package_migration_succeeds(): void
    {
        $this->usePackageMigrations(self::SAMPLE);
        $events = [];
        Event::listen(HashtagCmsInstalled::class, function (HashtagCmsInstalled $e) use (&$events) {
            // What a package listener does: it can rely on the seeded user and site.
            $events[] = [$e->source, DB::table('users')->where('id', 1)->exists(), DB::table('sites')->where('id', 1)->exists()];
        });

        $steps = app(InstallSteps::class);

        $steps->migrateCore(true);
        $this->assertTrue(Schema::hasTable('cms_modules'));
        $this->assertFalse(DB::table('migrations')->where('migration', '2099_01_01_000000_sample_package_adds_its_module')->exists(),
            'The core step must not run package migrations.');

        $steps->seed();
        $steps->migratePackages();
        $steps->announce('console');

        $moduleId = DB::table('cms_modules')->where('controller_name', 'sample-package/things')->value('id');
        $this->assertNotNull($moduleId);
        $this->assertTrue(DB::table('cms_permissions')->where(['module_id' => $moduleId, 'user_id' => 1])->exists());
        $this->assertSame([['console', true, true]], $events);
    }

    public function test_install_steps_report_the_real_error_of_a_failing_step(): void
    {
        $this->usePackageMigrations(self::BROKEN);
        $steps = app(InstallSteps::class);
        $steps->migrateCore(true);
        $steps->seed();

        try {
            $steps->migratePackages();
            $this->fail('The broken package migration should have failed.');
        } catch (InstallStepFailed $e) {
            $this->assertSame('migrate', $e->command);
            $this->assertStringContainsString('Broken sample package: this migration always fails.', $e->getMessage());
        }
    }

    public function test_cms_install_shows_the_real_error_and_fails(): void
    {
        $this->usePackageMigrations(self::BROKEN);
        $this->artisan('db:wipe', ['--force' => true]);

        $this->artisan('cms:install')
            ->expectsOutputToContain('Broken sample package: this migration always fails.')
            ->doesntExpectOutputToContain('.env')
            ->assertExitCode(1);
    }

    public function test_cms_install_gives_the_env_hint_only_when_the_database_cannot_be_reached(): void
    {
        config([
            'database.connections.unreachable' => [
                'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'nothing',
                'username' => 'nobody', 'password' => '', 'options' => [\PDO::ATTR_TIMEOUT => 2],
            ],
            'database.default' => 'unreachable',
        ]);
        DB::purge('unreachable');

        $this->artisan('cms:install')
            ->expectsOutputToContain('Unable to connect to the database')
            ->assertExitCode(1);
    }
}
