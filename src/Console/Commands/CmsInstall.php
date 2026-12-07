<?php

namespace HashtagCms\Console\Commands;

use HashtagCms\Core\Installer\InstallStepFailed;
use HashtagCms\Core\Installer\InstallSteps;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use HashtagCms\Models\SiteProp;

class CmsInstall extends Command
{
    protected $composer;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cms:install
        {--langs=en : Languages to install (comma-separated ISO codes)}
        {--admin-email= : Finish the install here: the admin\'s e-mail (no need to open /install)}
        {--admin-password= : The admin\'s password (a random one is printed once when left out)}
        {--admin-name=Admin : The admin\'s name}
        {--site-name= : Site name (default: the APP_NAME)}
        {--site-title= : Site title (default: the site name)}
        {--site-domain= : Site domain (default: the APP_URL scheme, host and port)}
        {--site-context= : Site context (default: a new UUID)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '[#CMS]: Install Hashtag CMS';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        // Only a failure to reach the database gets the ".env" hint; anything later shows its own error.
        try {
            DB::connection()->getPdo();
        } catch (\Throwable $exception) {
            $this->error("\nUnable to connect to the database. Check the DB_* settings in your .env file.\n");
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        try {
            if (DB::connection()->getDatabaseName()) {

                $langs = $this->option('langs');
                $langsArray = explode(',', $langs);
                $validatedLangs = [];
                $unsupportedLangs = [];

                foreach ($langsArray as $lang) {
                    $lang = trim($lang);
                    $path = __DIR__ . "/../../Database/Seeds/Translations/{$lang}";
                    if (is_dir($path)) {
                        $validatedLangs[] = $lang;
                    } else {
                        $unsupportedLangs[] = $lang;
                    }
                }

                if (empty($validatedLangs)) {
                    $this->error('No valid languages provided. Defaulting to English (en).');
                    $validatedLangs = ['en'];
                }

                if (!empty($unsupportedLangs)) {
                    $this->warn('The following languages are not supported and will be skipped: ' . implode(', ', $unsupportedLangs));
                }

                // Store validated languages in config for seeders to access
                config(['hashtagcms.install_languages' => $validatedLangs]);

                $hasTable = Schema::hasTable('migrations');
                $hasPropsTable = Schema::hasTable('site_props');

                if (! $hasTable || ! $hasPropsTable) {

                    $this->installNow(false);

                    //export some js too
                    foreach (['hashtagcms.assets', 'hashtagcms.views.frontend', 'hashtagcms.views.admincommon'] as $tag) {
                        if (Artisan::call('vendor:publish', ['--tag' => $tag]) !== 0) {
                            $this->warn("Publishing $tag failed: " . trim(Artisan::output()));
                        }
                    }

                    $this->finishOrShowInstallationInfo();

                } elseif ($hasPropsTable) {

                    $installInfo = SiteProp::where('name', 'site_installed')->first();
                    if ($installInfo == null) {
                        $this->info('Tables are empty!');
                        $this->askQuestionAndInstall('Would you like to try again? [Y/N]');
                    } elseif ($installInfo && $installInfo->value == 1) {

                        $this->askQuestionAndInstall('Looks like site is already configured. Would you like to fresh install? [Y/N]');

                    } else {
                        //If it's been in database
                        // Tables and data are in, the site is not configured yet: finish it here, or point to /install.
                        $this->info('The tables and data are already installed.');
                        $this->finishOrShowInstallationInfo();
                    }
                }
            } else {
                $this->error('No database is selected. Set DB_DATABASE in your .env file.');

                return self::FAILURE;
            }
        } catch (InstallStepFailed $exception) {
            $this->error("\nInstallation failed while running " . $exception->command . ':');
            $this->error($exception->reason);
            if ($exception->output !== '' && ! str_contains($exception->reason, $exception->output)) {
                $this->line($exception->output);
            }

            return self::FAILURE;
        } catch (\Throwable $exception) {
            $this->error("\nInstallation failed: " . $exception->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function askQuestionAndInstall($question)
    {
        $fresh = $this->ask($question);
        $fresh = (strtolower($fresh) == 'y' || strtolower($fresh) == 'yes') ? 'yes' : 'no';

        if ($fresh == 'yes') {
            $this->installNow(true);
            $this->finishOrShowInstallationInfo();
        } else {
            $this->error('Installation cancelled.');
        }
    }

    /**
     * Core tables, then the core data, then the packages' migrations (which may need that data), then the
     * HashtagCmsInstalled event for packages. Throws InstallStepFailed with the real error.
     */
    private function installNow(bool $fresh)
    {
        $this->alert('Installing HashtagCMS. Please wait...');
        $steps = app(InstallSteps::class);

        $this->info('> Creating Tables...');
        $steps->migrateCore($fresh);

        $this->info('> Seeding Tables...');
        $steps->seed();

        $this->info('> Running package migrations...');
        $steps->migratePackages();

        $steps->announce('console');
    }

    /**
     * With --admin-email the install is finished here, as the browser installer's last page would; without it
     * the command points to /install for that step. Either way works: the terminal, the browser, or both.
     */
    private function finishOrShowInstallationInfo(): void
    {
        $this->finishSite();

        // Every install path ends here. The changes to the Laravel app never stop the install; what could not be
        // done is printed last, so it is not lost in the output above.
        $warnings = \HashtagCms\Core\Utils\HostAppSetup::apply();
        foreach ($warnings as $warning) {
            $this->newLine();
            $this->warn($warning);
        }
    }

    private function finishSite(): void
    {
        $email = trim((string) $this->option('admin-email'));
        if ($email === '') {
            $this->showInstallationInfo();

            return;
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException("--admin-email is not a valid e-mail address: $email");
        }

        $password = (string) $this->option('admin-password');
        $generated = $password === '';
        if ($generated) {
            $password = \Illuminate\Support\Str::password(16);
        } elseif (strlen($password) < 8) {
            throw new \InvalidArgumentException('--admin-password needs at least 8 characters.');
        }

        $appUrl = rtrim((string) config('app.url'), '/');
        // Stored as the browser installer stores it (scheme, host and port, like request()->schemeAndHttpHost()):
        // the frontend looks a site up by the bare host or by that full form, so "host:port" matched neither.
        $scheme = parse_url($appUrl, PHP_URL_SCHEME) ?: 'http';
        $host = parse_url($appUrl, PHP_URL_HOST) ?: 'localhost';
        $port = parse_url($appUrl, PHP_URL_PORT);
        $defaultDomain = $scheme . '://' . $host . ($port ? ":$port" : '');
        $siteName = trim((string) $this->option('site-name')) ?: (string) config('app.name', 'HashtagCMS');

        $done = app(InstallSteps::class)->configureSite([
            'site_name' => $siteName,
            'site_title' => trim((string) $this->option('site-title')) ?: $siteName,
            'site_context' => trim((string) $this->option('site-context')) ?: (string) \Illuminate\Support\Str::uuid(),
            'site_domain' => trim((string) $this->option('site-domain')) ?: $defaultDomain,
            'name' => trim((string) $this->option('admin-name')) ?: 'Admin',
            'user_email' => $email,
            'user_password' => $password,
        ]);

        if (! $done) {
            $this->warn('The site was already configured, so the admin and site details were left as they are.');

            return;
        }

        $this->info("Installed. Sign in at $appUrl/admin as $email.");
        if ($generated) {
            $this->warn("Admin password (shown only once): $password");
        }
        $this->line('The browser installer (/install) is now closed.');
    }

    private function showInstallationInfo()
    {

        $siteInstall = config('app.url').'/install';
        $this->alert("Please visit $siteInstall to configure your site and create the admin.");
        $this->line('Or finish here instead: php artisan cms:install --admin-email=you@example.com');
    }
}
