<?php

namespace HashtagCms\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class CmsLanguageInstall extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cms:language-install {langs? : Languages to install (comma-separated ISO codes)} {--langs= : Languages to install (comma-separated ISO codes)} {--site-id=1 : Site to add the languages to}';

    /**
     * The console command aliases.
     *
     * @var array
     */

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '[#CMS]: Install additional languages';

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
        $langs = $this->argument('langs') ?: $this->option('langs');
        
        if (empty($langs)) {
            $this->error('Please provide at least one language ISO code.');
            return;
        }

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
            $this->error('No valid languages provided.');
            return;
        }

        if (!empty($unsupportedLangs)) {
            $this->warn('The following languages are not supported and will be skipped: ' . implode(', ', $unsupportedLangs));
        }

        $this->alert('Installing languages: ' . implode(', ', $validatedLangs));

        // Store validated languages in config for seeders to access
        config(['hashtagcms.install_languages' => $validatedLangs]);

        $this->info('> Seeding Tables...');

        // We run the seeders that support multi-language
        $seeders = [
            'LangsTableSeeder',
            'CountryLangsTableSeeder',
            'SitesTableSeeder',
            'CategoriesTableSeeder',
            'PagesTableSeeder',
            'StaticModuleContentsTableSeeder',
        ];

        foreach ($seeders as $seeder) {
            $this->info(">> Running $seeder...");
            Artisan::call('db:seed', [
                '--class' => "HashtagCms\\Database\\Seeds\\$seeder",
            ]);
        }

        // Add the languages to the site (lang_site), as the Java edition does, so they can be used straight away.
        $siteId = (int) $this->option('site-id');
        if (DB::table('sites')->where('id', $siteId)->exists()) {
            foreach ($validatedLangs as $iso) {
                $langId = DB::table('langs')->where('iso_code', $iso)->value('id');
                if ($langId === null || DB::table('lang_site')->where('site_id', $siteId)->where('lang_id', $langId)->exists()) {
                    continue;
                }
                $position = (int) DB::table('lang_site')->where('site_id', $siteId)->max('position') + 1;
                $now = now();
                DB::table('lang_site')->insert(['site_id' => $siteId, 'lang_id' => $langId, 'position' => $position, 'created_at' => $now, 'updated_at' => $now]);
                $this->info(">> Added $iso to site $siteId");
            }
            DB::table('sites')->where('id', $siteId)->update(['lang_count' => DB::table('lang_site')->where('site_id', $siteId)->count()]);
        } else {
            $this->warn("Site $siteId not found: the languages were not added to a site.");
        }

        $this->info('Languages installed successfully.');
    }
}
