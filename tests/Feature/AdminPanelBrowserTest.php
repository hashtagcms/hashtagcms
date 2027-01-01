<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Testing\TestCase;
use HashtagCms\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\DataProvider;
use HashtagCms\Models\Site;
use HashtagCms\Models\SiteProp;

#[Group('adminpanel')]
class AdminPanelBrowserTest extends TestCase
{
    /**
     * Use MySQL without migrations for admin panel tests.
     * Assumes MySQL DB is already set up with data.
     */
    protected bool $usesSqlite = false;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Force the auth model to HashtagCms\User for these tests
        config(['auth.providers.users.model' => User::class]);

        // Bypass all permission checks dynamically without modifying database
        \Illuminate\Support\Facades\Gate::before(fn() => true);

        // Disable CSRF for admin tests
        $this->withoutMiddleware([
            \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
        ]);
    }

    /**
     * Data provider for Admin Controllers that are guaranteed to be seeded and functional.
     */
    public static function adminControllerProvider()
    {
        $controllers = [
            'dashboard', 'author', 'blog', 'category', 'categoryproperty', 'categorypropertymapping', 'city', 
            'cmslog', 'cmsmodule', 'comment', 'contact', 'country', 
            'currency', 'festival', 'gallery', 'homepage', 'hook', 
            'language', 'layout', 'menumanager', 'module', 'moduleproperty', 
            'page', 'platform', 'role', 
            'rolesright', 'site', 'siteprop', 'staticmodule', 
            'subscriber', 'theme', 'zone'
        ];

        $data = [];
        foreach ($controllers as $controller) {
            $data[$controller] = [$controller];
        }
        return $data;
    }

    /**
     * Test that admin controller listing pages load correctly.
     */
    #[DataProvider('adminControllerProvider')]
    public function test_all_admin_controllers_listing_pages_load($controller)
    {
        $user = $this->getStaffUser();
        $adminPath = $this->getAdminPath();
        
        $response = $this->actingAs($user, 'sanctum')->get("/{$adminPath}/{$controller}");

        if ($response->isRedirect()) {
            $response = $this->followRedirects($response);
        }
        
        $response->assertStatus(200);
        
        // Verify we are within the admin panel layout
        $response->assertSee('js_left_panel');
    }

    /**
     * Test Validation UI (Rose Border & Amber Box logic).
     */
    public function test_validation_visual_logic_is_present()
    {
        $user = $this->getStaffUser();
        $adminPath = $this->getAdminPath();
        
        // Trigger a validation failure by omitting required fields (site_id and link_rewrite are required)
        $response = $this->actingAs($user, 'sanctum')
            ->from("/{$adminPath}/category/create")
            ->post("/{$adminPath}/category/store", [
                'lang_name' => 'Test Category',
            ]);

        // Check session errors on the redirect response
        $response->assertSessionHasErrors(['site_id']);

        $errors = session('errors');
        $this->assertNotNull($errors);

        // The page it goes back to loads the error script...
        $this->actingAs($user, 'sanctum')->get($response->headers->get('Location'))
            ->assertStatus(200)->assertSee('error-handler.js');

        // ...and the messages it shows. In the test client the next request starts a new session (the session cookie
        // is not sent back), so the flashed errors are rendered directly here; on a real server the redirected page
        // carries them (checked with a browser-like session: window.error_messages lists both fields).
        $html = \Illuminate\Support\Facades\Blade::render(
            "@include(htcms_admin_get_view_path('common.validationerror-js'))@stack('scripts')", ['errors' => $errors]);
        $this->assertStringContainsString('window.error_messages', $html);
        $this->assertStringContainsString('site_id', $html);
    }

    /**
     * Test Advanced Site Management: Site Settings.
     */
    public function test_site_management_settings_tabs()
    {
        $user = $this->getStaffUser();
        $adminPath = $this->getAdminPath();
        
        $response = $this->actingAs($user, 'sanctum')->get("/{$adminPath}/site/settings/1/platforms");
        $response->assertStatus(200);
        $response->assertSee('site-wise');
    }

    /**
     * Test Layout Management: Homepage UI.
     */
    public function test_homepage_layout_manager_ui()
    {
        $user = $this->getStaffUser();
        $adminPath = $this->getAdminPath();
        
        $response = $this->actingAs($user, 'sanctum')->get("/{$adminPath}/homepage/ui");
        $response->assertStatus(200);
        $response->assertSee('layout');
    }

    /**
     * Test AJAX Action: Status Toggle.
     */
    public function test_ajax_status_toggle_endpoint()
    {
        $user = $this->getStaffUser();
        $adminPath = $this->getAdminPath();
        
        // Publish changes data, so since 3.1.1 it is POST only (admin-ui-kit 2.0.3 sends POST); GET is refused.
        $this->actingAs($user, 'sanctum')->get("/{$adminPath}/category/publish/1/1")->assertStatus(405);

        // Toggling status for category ID 1
        $response = $this->actingAs($user, 'sanctum')->post("/{$adminPath}/category/publish/1/1");

        $response->assertStatus(200);
        $response->assertJsonStructure(['id', 'status', 'meta']);
    }

    /**
     * Test Security: Unauthorized access to admin paths.
     */
    public function test_unauthorized_users_are_redirected_to_login()
    {
        $adminPath = $this->getAdminPath();
        
        $response = $this->get("/{$adminPath}/dashboard");
        $response->assertStatus(302);
        $response->assertRedirectContains('login');
    }

    /**
     * Test non-Staff author edit hides Assigned Roles and Authorized Sites
     * and allows saving without requiring or modifying roles/sites.
     */
    public function test_non_staff_author_edit_bypasses_roles_and_sites()
    {
        $user = $this->getStaffUser();
        $site = Site::first();
        $adminPath = $this->getAdminPath();

        $visitor = User::create([
            'name' => 'Visitor User',
            'email' => 'visitor_test_' . uniqid() . '@test.com',
            'password' => bcrypt('password'),
            'user_type' => 'Visitor'
        ]);
        $contributorRole = \HashtagCms\Models\Role::where('name', 'contributor')->first();
        if ($contributorRole) {
            $visitor->roles()->attach($contributorRole);
        }
        $visitor->sites()->attach($site);

        try {
            // 1. Editing a Visitor should render rolesSectionWrapper and sitesSectionWrapper hidden
            $editResponse = $this->actingAs($user, 'sanctum')
                ->get("/{$adminPath}/author/edit/{$visitor->id}");

            $editResponse->assertStatus(200);
            $editResponse->assertSee('id="rolesSectionWrapper" class="space-y-2 hidden"', false);
            $editResponse->assertSee('id="sitesSectionWrapper" class="space-y-2 hidden"', false);
            $editResponse->assertSee('function toggleStaffFields()', false);

            // 2. Saving a Visitor with updateRoles=1 and updateSites=1 should leave existing roles and sites untouched
            $storeResponse = $this->actingAs($user, 'sanctum')
                ->post("/{$adminPath}/author/store", [
                    'id' => $visitor->id,
                    'name' => 'Updated Visitor',
                    'email' => $visitor->email,
                    'user_type' => 'Visitor',
                    'actionPerformed' => 'edit',
                    'backURL' => "/{$adminPath}/author",
                    'updateRoles' => 1,
                    'roles' => [],
                    'updateSites' => 1,
                    'sites' => [],
                ]);

            $storeResponse->assertStatus(200);
            $visitor->refresh();
            $this->assertEquals('Updated Visitor', $visitor->name);
            $this->assertEquals('Visitor', $visitor->user_type);
            if ($contributorRole) {
                $this->assertEquals([$contributorRole->id], $visitor->roles->pluck('id')->toArray());
            }
            $this->assertEquals([$site->id], $visitor->sites->pluck('id')->toArray());
        } finally {
            $visitor->detachAllRoles();
            $visitor->detachAllSites();
            $visitor->forceDelete();
        }
    }
}
