<?php

namespace HashtagCms\Http\Controllers\Installer;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use HashtagCms\Http\Controllers\Controller;
use HashtagCms\Models\Site;
use HashtagCms\Models\SiteProp;
use HashtagCms\User;
use HashtagCms\Core\Utils\CacheKeys;
use HashtagCms\Core\Installer\InstallClaim;

class InstallController extends Controller
{
    /**
     * Render the installer page.
     *
     * If required tables / seed data are missing the view receives
     * needsDbSetup=true and the Vue component will call POST /install/run
     * before showing the configuration form.
     */
    public function index(Request $request)
    {
        // If the DB hasn't been migrated yet, skip the model queries entirely.
        if (! $this->tablesExist()) {
            return view('hashtagcms::installer/index', [
                'siteInfo'     => (object) ['context' => Str::uuid(), 'domain' => '', 'name' => '', 'lang' => null],
                'isInstalled'  => false,
                'needsDbSetup' => true,
            ]);
        }

        $data = $this->getInfo();

        if ($data['isInstalled'] === true) {
            return redirect('/')->with(CacheKeys::CMS_MESSAGE, 'Site is already configured');
        }

        $data['siteInfo']->context = Str::uuid();
        $data['needsDbSetup'] = false;

        return view('hashtagcms::installer/index', $data);
    }

    /**
     * Serve the installer's JavaScript from the package (GET /install/installer.js).
     * Used until "hashtagcms.assets" is published, so the browser installer works on a fresh app
     * without running "php artisan cms:install" first.
     */
    public function script()
    {
        $path = __DIR__ . '/../../../../public/assets/installer/js/installer.js';
        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    // -----------------------------------------------------------------------
    // Status endpoint  –  GET /install/status
    // -----------------------------------------------------------------------

    /**
     * Return the current installation state as JSON.
     * Safe to call even before migrations have run.
     */
    public function status()
    {
        $tablesExist = $this->tablesExist();
        $isInstalled = false;

        if ($tablesExist) {
            $isInstalled = $this->isInstalled();
        }

        return response()->json([
            'tablesExist' => $tablesExist,
            'isInstalled' => $isInstalled,
        ]);
    }

    // -----------------------------------------------------------------------
    // Individual granular install steps (migrate → seed → publish)
    // -----------------------------------------------------------------------

    /**
     * Step 1: Create the core tables. The packages' migrations wait for step 2, after the seed, because they may
     * need seeded rows (see InstallSteps).
     */
    public function runMigrate(Request $request) {
        return $this->runStep(function() {
            app(\HashtagCms\Core\Installer\InstallSteps::class)->migrateCore();
        }, 'migrate');
    }

    /**
     * Step 2: Seed the DB
     */
    public function runSeed(Request $request) {
        $seeded = $this->tablesExist() && Site::count() > 0;

        return $this->runStep(function() use ($seeded) {
            $steps = app(\HashtagCms\Core\Installer\InstallSteps::class);
            if (! $seeded) {
                $steps->seed();
            }
            // Then the packages' migrations and their data, which need the seeded site and user.
            $steps->migratePackages();
            $steps->announce('browser');
        }, 'seed', $seeded ? 'Database is already seeded.' : null);
    }

    /**
     * Step 3: Publish assets
     */
    public function runPublish(Request $request) {
        return $this->runStep(function() {
            // vendor:publish only knows the package's paths on the command line; register them for this web request.
            app()->getProvider(\HashtagCms\HashtagCmsServiceProvider::class)?->registerPublishing();
            Artisan::call('vendor:publish', ['--tag' => 'hashtagcms.assets', '--force' => true]);
            Artisan::call('vendor:publish', ['--tag' => 'hashtagcms.views.frontend', '--force' => true]);
            Artisan::call('vendor:publish', ['--tag' => 'hashtagcms.views.admincommon', '--force' => true]);
            $userModel = \HashtagCms\Core\Utils\AppUserModel::useHashtagCmsUser();
            if ($userModel === 'manual') {
                \Illuminate\Support\Facades\Log::warning('HashtagCms installer: make app/Models/User.php extend HashtagCms\\User (use HashtagCms\\User as Authenticatable;), or the admin cannot load.');
            }
        }, 'publish');
    }

    /**
     * Helper to run an Artisan command safely with output buffering.
     */
    protected function runStep(callable $callback, string $stepName, ?string $message = null) {
        // Clear all buffers and start fresh
        while (ob_get_level() > 0) ob_end_clean();
        ob_start();

        try {
            $callback();
            $strayOutput = ob_get_clean();
            if (!empty($strayOutput)) {
                \Illuminate\Support\Facades\Log::debug("HashtagCms Step $stepName Stray Output:", ['output' => $strayOutput]);
            }

            $siteInfo = ($stepName === 'publish' && $this->tablesExist()) ? Site::with('lang')->find(1) : null;

            if($siteInfo){
                $siteInfo->context = Str::uuid();
                $siteInfo->domain = request()->schemeAndHttpHost();
            }
            
            $body = [
                'success'  => true,
                'step'     => $stepName,
                'siteInfo' => $siteInfo
            ];
            if ($message !== null) {
                $body['message'] = $message;
            }

            return response()->json($body);

        } catch (\Exception $e) {
            $strayOutput = ob_get_clean();
            $error = $e->getMessage() . ' | ' . Artisan::output();
            if (!empty($strayOutput)) {
                $error .= " | Stray: $strayOutput";
            }
            return response()->json([
                'success' => false,
                'step'    => $stepName,
                'error'   => $error
            ], 500);
        }
    }

    /**
     * Keep the old endpoint for compatibility if needed, but it's likely unused now.
     */
    public function runInstall(Request $request)
    {
        // ... (This can be kept or removed once frontend is updated. Let's keep it simple for now).
        return response()->json(['message' => 'Please use step-by-step endpoints.']);
    }

    // -----------------------------------------------------------------------
    // Save endpoint  –  POST /install/save  (unchanged logic, hardened)
    // -----------------------------------------------------------------------

    public function save(Request $request)
    {
        $rules = [
            'site_name'     => 'required|max:100|string',
            'site_title'    => 'required|max:255|string',
            'site_context'  => 'required|max:40|string',
            'site_domain'   => 'required|max:255|string',
            'name'          => 'required|max:255|string',
            'user_email'    => 'required|max:255|email',
            'user_password' => 'required|string',
        ];

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            if ($request->ajax()) {
                return response()->json([
                    'errors' => $validator->getMessageBag()->toArray(),
                ], 400);
            }
            return redirect()->back()->withErrors($validator)->withInput();
        }

        $data = $request->all();

        $result = DB::transaction(function () use ($data) {
            $siteInstalled = SiteProp::where('name', '=', 'site_installed')->lockForUpdate()->first();

            if ($siteInstalled !== null && (string) $siteInstalled->value === '1') {
                return null;
            }

            $user = User::find(1);
            if ($user) {
                $user->email    = $data['user_email'];
                $user->name     = $data['name'];
                $user->password = Hash::make($data['user_password']);
                $user->save();
            }

            $site = Site::with('lang')->find(1);
            if ($site) {
                $site->name    = $data['site_name'];
                $site->context = $data['site_context'];
                $site->domain  = $data['site_domain'];
                $site->save();

                $site->lang()->update(['title' => $data['site_title']]);
            }

            if ($siteInstalled) {
                $siteInstalled->value = 1;
                $siteInstalled->save();
            }

            $info = $this->getInfo();
            $info['isInstalled'] = 1;

            return $info;
        });

        if ($result !== null) {
            // Installed: the claim is no longer needed (the installer is closed from now on).
            InstallClaim::make()->release();
        }

        if ($result === null) {
            return response()->json([
                'isInstalled' => true,
                'error'       => 'Unable to make the changes. Site is already installed.',
                'title'       => 'Error!',
            ], 403);
        }

        return $result;
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    /**
     * True when both the sites table and site_props table exist,
     * meaning cms:install (or equivalent) has already been run.
     */
    private function tablesExist(): bool
    {
        return Schema::hasTable('sites') && Schema::hasTable('site_props');
    }

    private function getInfo(): array
    {
        $site = Site::with('lang')->find(1);

        return [
            'siteInfo'    => $site,
            'isInstalled' => $this->isInstalled(),
        ];
    }

    /**
     * True when site_props has `site_installed` = 1.
     */
    private function isInstalled(): bool
    {
        $siteInstalled = SiteProp::where('name', '=', 'site_installed')->first();

        return ($siteInstalled !== null && (string) $siteInstalled->value === '1');
    }
}
