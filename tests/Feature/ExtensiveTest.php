<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use HashtagCms\Models\Site;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use HashtagCms\Database\Seeds\HashtagCmsDatabaseSeeder;
use HashtagCms\User;
use HashtagCms\Models\SiteProp;

class ExtensiveTest extends TestCase
{
    use DatabaseMigrations;
    /**
     * Set up the test - explicitly seed for extensive tests.
     */
    protected function setUp(): void
    {
        parent::setUp();
        config(['auth.providers.users.model' => User::class]); // what the installer switches the host app to
        // Extensive tests need the database seeded
        $this->seed(HashtagCmsDatabaseSeeder::class);
    }

    /**
     * Test the full installation flow.
     */
    public function test_full_installation_flow()
    {
        // Check if already installed and skip
        if ($this->isSiteInstalled()) {
            $this->markTestSkipped('Site is already installed. Cannot test installation flow.');
        }

        $overrides = [
            'site_name' => 'My Awesome Site',
            'site_domain' => 'my-site.com',
            'user_email' => 'dev@hashtagcms.org'
        ];

        $site = $this->installSite($overrides);

        $this->assertEquals('My Awesome Site', $site->name);
        $this->assertEquals('my-site.com', $site->domain);
        
        $user = User::find(1);
        $this->assertEquals('dev@hashtagcms.org', $user->email);
        
        $siteInstalled = SiteProp::where('name', 'site_installed')->first();
        $this->assertEquals(1, $siteInstalled->value);
    }

    /** The config and load-data APIs answer for an installed site, and the home page renders. */
    public function test_api_config_and_frontend_integration()
    {
        $site = $this->installSite();
        $api = '/' . config('hashtagcmsapi.route_prefix', 'api/hashtagcms') . '/public/';

        $configs = $this->getJson($api . 'configs/v1/site-configs?site=' . $site->context)->assertOk()->json();
        $this->assertNotEmpty($configs);
        $this->getJson($api . 'configs/v1/site-configs')->assertStatus(400);

        $data = $this->getJson($api . 'sites/v1/load-data?site=' . $site->context . '&lang=en&platform=web&category=%2F')
            ->assertOk()->json();
        $this->assertSame($site->context, $data['meta']['site']['context'] ?? null, 'load-data answers for the asked site');
        $this->assertArrayHasKey('html', $data);
        $this->getJson($api . 'sites/v1/load-data?site=no-such-site&lang=en&platform=web&category=%2F')->assertNotFound();

        $html = $this->get('http://' . $site->domain . '/')->assertOk()->getContent();
        $this->assertStringContainsString('</html>', $html);
    }

    /** A second site (cloned from the first) answers for its own context and domain, the first for its own. */
    public function test_multisite_context_switching()
    {
        $first = $this->installSite();
        $secondId = DB::table('sites')->insertGetId([
            'name' => 'Second site', 'context' => 'second-site', 'domain' => 'second.test',
            'category_id' => $first->category_id, 'theme_id' => $first->theme_id, 'platform_id' => $first->platform_id,
            'lang_id' => $first->lang_id, 'country_id' => $first->country_id, 'currency_id' => $first->currency_id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        // As a queue worker runs it: no signed-in user (the job acts as the user who asked, here user 1).
        $this->assertNull(auth()->user());
        (new \HashtagCms\Jobs\CloneSiteJob((int) $first->id, (int) $secondId, 1))
            ->handle(app(\HashtagCms\Services\SiteCloner\SiteClonerService::class));
        $this->assertNull(auth()->user(), 'the job does not leave a user signed in');
        $this->assertGreaterThan(0, DB::table('category_site')->where('site_id', $secondId)->count(), 'categories were cloned');
        $this->assertGreaterThan(0, DB::table('platform_site')->where('site_id', $secondId)->count(), 'platforms were cloned');

        $api = '/' . config('hashtagcmsapi.route_prefix', 'api/hashtagcms') . '/public/';
        foreach ([[$first->context, $first->name], ['second-site', 'Second site']] as [$context, $name]) {
            \Illuminate\Support\Facades\Cache::flush();
            $data = $this->getJson($api . "sites/v1/load-data?site={$context}&lang=en&platform=web&category=%2F")
                ->assertOk()->json();
            $this->assertSame($context, $data['meta']['site']['context'] ?? null);
        }

        \Illuminate\Support\Facades\Cache::flush();
        $this->get('http://second.test/')->assertOk();
        $this->get('http://' . $first->domain . '/')->assertOk();
    }
}
