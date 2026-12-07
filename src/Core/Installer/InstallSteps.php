<?php

namespace HashtagCms\Core\Installer;

use HashtagCms\Events\HashtagCmsInstalled;
use HashtagCms\Models\Site;
use HashtagCms\Models\SiteProp;
use HashtagCms\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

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
        if ($fresh) {
            InstallState::clearMarker();
        }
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

    /**
     * The last step, shared by the browser installer's save and `cms:install --admin-email`: sets the admin
     * (user 1), the site's name, title, context and domain, and marks the site installed, which closes the
     * browser installer. Returns false when the site was already installed (nothing is changed then).
     *
     * @param  array{site_name:string, site_title:string, site_context:string, site_domain:string, name:string, user_email:string, user_password:string}  $data
     */
    public function configureSite(array $data): bool
    {
        return DB::transaction(function () use ($data) {
            $siteInstalled = SiteProp::withoutGlobalScopes()->where('name', '=', 'site_installed')->lockForUpdate()->first();
            // InstallState also says "installed" when the site_installed row was deleted on a live site, so a lost
            // row can never reopen the installer to reset the admin.
            if (InstallState::isInstalled()) {
                return false;
            }

            $user = User::find(1);
            if ($user) {
                $user->email = $data['user_email'];
                $user->name = $data['name'];
                $user->password = Hash::make($data['user_password']);
                $user->save();
            }

            $site = Site::with('lang')->find(1);
            if ($site) {
                $site->name = $data['site_name'];
                $site->context = $data['site_context'];
                $site->domain = $data['site_domain'];
                $site->save();
                $site->lang()->update(['title' => $data['site_title']]);
            }

            if ($siteInstalled) {
                $siteInstalled->value = 1;
                $siteInstalled->save();
            } else {
                SiteProp::withoutGlobalScopes()->create([
                    'site_id' => 1, 'platform_id' => 1, 'name' => 'site_installed', 'value' => '1', 'is_public' => 0,
                ]);
            }
            InstallState::markInstalled();

            return true;
        });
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
