<?php

namespace HashtagCms\Core\Installer;

use HashtagCms\Events\HashtagCmsInstalled;
use Illuminate\Support\Facades\Artisan;

/**
 * The install steps, in the order that works with packages: core migrations, then the core seed, then the
 * packages' migrations, then {@see HashtagCmsInstalled} for packages to add their data.
 *
 * Packages load their migrations with `loadMigrationsFrom()`, so a plain `migrate` runs them together with core's.
 * A package migration that writes rows which need seeded data (such as a permission for user 1) then failed on a
 * fresh install, because the seed had not run yet. The core step therefore migrates only the app's and core's
 * migration folders.
 *
 * Every step checks the command's exit code and throws {@see InstallStepFailed} with the command's output, so the
 * caller can show the real error.
 */
class InstallSteps
{
    public const SEEDER = 'HashtagCms\\Database\\Seeds\\HashtagCmsDatabaseSeeder';

    /** The app's and core's migration folders, the ones that must run before the seed. */
    public static function coreMigrationPaths(): array
    {
        $paths = [database_path('migrations'), dirname(__DIR__, 3) . '/database/migrations'];

        return array_values(array_unique(array_filter(array_map('realpath', $paths))));
    }

    /** Creates the core tables. With $fresh every table is dropped first. */
    public function migrateCore(bool $fresh = false): void
    {
        $this->call($fresh ? 'migrate:fresh' : 'migrate', [
            '--path' => self::coreMigrationPaths(),
            '--realpath' => true,
            '--force' => true,
        ]);
    }

    /** Loads the core data: site 1, user 1, the core admin modules and the languages. */
    public function seed(): void
    {
        $this->call('db:seed', ['--class' => self::SEEDER, '--force' => true]);
    }

    /** Runs every migration that is still pending: the packages' own. */
    public function migratePackages(): void
    {
        $this->call('migrate', ['--force' => true]);
    }

    /** Tells packages the CMS is in the database, so they can add their modules and permissions. */
    public function announce(string $source): void
    {
        event(new HashtagCmsInstalled($source));
    }

    /** All of it, in order. */
    public function run(bool $fresh = false, string $source = 'console'): void
    {
        $this->migrateCore($fresh);
        $this->seed();
        $this->migratePackages();
        $this->announce($source);
    }

    private function call(string $command, array $parameters): void
    {
        try {
            $code = Artisan::call($command, $parameters);
        } catch (\Throwable $e) {
            throw new InstallStepFailed($command, $e->getMessage(), trim(Artisan::output()), $e);
        }
        if ($code !== 0) {
            throw new InstallStepFailed($command, "exit code $code", trim(Artisan::output()));
        }
    }
}
