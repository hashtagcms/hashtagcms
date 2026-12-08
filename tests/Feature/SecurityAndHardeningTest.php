<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Main\QueryModuleLoader;
use HashtagCms\Core\Middleware\Api\Etag;
use HashtagCms\Core\Middleware\Api\EnsureAdminApiAccess;
use HashtagCms\Core\Middleware\EnsureNotInstalled;
use HashtagCms\Http\Controllers\Admin\DashboardController;
use HashtagCms\Http\Controllers\Api\ServiceController;
use HashtagCms\Models\Site;
use HashtagCms\Models\SiteProp;
use HashtagCms\Testing\TestCase;
use HashtagCms\User;
use Illuminate\Http\Request;
use InvalidArgumentException;
use ReflectionMethod;

class SecurityAndHardeningTest extends TestCase
{
    public function test_ensure_not_installed_blocks_all_install_endpoints_when_installed(): void
    {
        $this->seedCmsDataIfEmpty();
        $prop = SiteProp::where('name', 'site_installed')->first();
        if (!$prop) {
            $this->markTestSkipped('site_installed prop not seeded in test DB.');
        }

        $originalValue = $prop->value;
        $prop->value = 1;
        $prop->save();

        try {
            $this->get('/install')->assertRedirect('/');
            $this->getJson('/install/status')->assertStatus(403);
            $this->postJson('/install/migrate')->assertStatus(403);
            $this->postJson('/install/seed')->assertStatus(403);
            $this->postJson('/install/publish')->assertStatus(403);
            $this->postJson('/install/save', [
                'site_name' => 'Hack',
                'site_title' => 'Hack',
                'site_context' => 'hack',
                'site_domain' => 'hack.local',
                'name' => 'Attacker',
                'user_email' => 'attacker@example.com',
                'user_password' => 'password123',
            ])->assertStatus(403);
        } finally {
            $prop->value = $originalValue;
            $prop->save();
        }
    }

    public function test_internal_admin_crud_and_upload_helpers_are_protected(): void
    {
        foreach (['rawInsert', 'rawDelete', 'rawUpdate', 'bulkUpdateIndex', 'bulkRawUpdate', 'upload'] as $method) {
            $ref = new ReflectionMethod(DashboardController::class, $method);
            $this->assertTrue($ref->isProtected(), "Expected {$method}() to be protected on admin controllers.");
        }

        $downloadRef = new ReflectionMethod(DashboardController::class, 'download');
        $this->assertCount(0, $downloadRef->getParameters(), 'download() must not expose a checkPolicy URL parameter.');
    }

    public function test_api_health_check_and_service_controller_error_responses(): void
    {
        $prefix = config('hashtagcmsapi.route_prefix', 'api/hashtagcms');

        $this->getJson("/{$prefix}/health-check")
            ->assertStatus(200)
            ->assertExactJson(['result' => 'okay']);

        // Previously threw TypeError because siteConfigs() was typed `: array|string`
        $this->getJson("/{$prefix}/public/configs/v1/site-configs")
            ->assertStatus(400)
            ->assertJsonStructure(['message', 'status']);
    }

    public function test_ensure_admin_api_access_blocks_visitors(): void
    {
        $middleware = new EnsureAdminApiAccess();
        $visitor = new User(['user_type' => 'Visitor']);

        $request = Request::create('/api/hashtagcms/private/cache/v1/clear-all', 'POST');
        $request->setUserResolver(fn () => $visitor);

        $response = $middleware->handle($request, fn () => response()->json(['ok' => true]));
        $this->assertSame(403, $response->getStatusCode());
    }

    public function test_query_module_loader_initializes_result_array(): void
    {
        $loader = new QueryModuleLoader(null);
        $this->assertSame([], $loader->getResult());
    }

    public function test_admin_base_model_search_rejects_invalid_operator_and_column(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Site::searchData('', 'name', 'INVALID_OP', 'test');
    }

    public function test_admin_base_model_search_rejects_sql_injection_column_name(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Site::searchData('', 'id; DROP TABLE users;--', '=', '1');
    }

    public function test_etag_middleware_class_casing_and_external_api_config_urls(): void
    {
        $this->assertTrue(class_exists(Etag::class));
        $this->assertStringEndsWith('/api/hashtagcms/public/user/v1/login', config('hashtagcms.externals.login_api'));
        $this->assertStringEndsWith('/api/hashtagcms/user/v1/logout', config('hashtagcms.externals.logout_api'));
    }

    public function test_site_all_info_and_category_lang_site_relation_do_not_require_category_langs_site_id(): void
    {
        $this->seedCmsDataIfEmpty();
        $site = Site::allInfo(1);
        $this->assertNotNull($site);
        $this->assertGreaterThan(0, $site->category->count());
        $this->assertEquals(1, $site->category->first()->site_id);
        $this->assertNotNull($site->staticmodule);

        $categoryLang = \HashtagCms\Models\CategoryLang::withoutGlobalScopes()->first();
        $this->assertNotNull($categoryLang);
        $this->assertNotNull($categoryLang->site);
        $this->assertEquals(1, $categoryLang->site->id);
        $this->assertNotNull($categoryLang->prefered);
        // Ensure theme() relation executes cleanly via category_site without unknown-column SQL error
        $categoryLang->theme;

        $category = \HashtagCms\Models\Category::withoutGlobalScopes()->first();
        $this->assertNotNull($category);
        $category->theme;
    }

    public function test_newsletter_endpoint_and_blog_latests_404_and_admin_edit_404(): void
    {
        $prefix = config('hashtagcmsapi.route_prefix', 'api/hashtagcms');

        // Bug 1: newsletter endpoint must resolve to subscribe() rather than throwing 500 BadMethodCallException
        $this->postJson("/{$prefix}/public/common/v1/newsletter", ['email' => 'qa_test@example.com'])
            ->assertStatus(400)
            ->assertJson(['success' => false]);

        // Bug 2: blog/latests must return 404 (not 200) for nonexistent site
        $this->getJson("/{$prefix}/public/sites/v1/blog/latests?site=nonexistent_qa_site")
            ->assertStatus(404)
            ->assertJson(['status' => 404]);

        // Bug 3: admin edit on nonexistent ID must return 404 (not 200/500)
        $admin = User::where('user_type', 'Staff')->first();
        if ($admin) {
            $this->actingAs($admin)
                ->get('/admin/site/edit/999999')
                ->assertStatus(404);
        }
    }

    public function test_password_reset_form_does_not_reveal_registered_emails(): void
    {
        $this->seedCmsDataIfEmpty();
        if (Site::find(1) === null) {
            $this->markTestSkipped('Site 1 is not seeded in the test DB.');
        }
        // The frontend answers only an installed site on its own domain.
        $this->installSite(['site_domain' => 'localhost', 'site_context' => 'web']);
        \Illuminate\Support\Facades\Notification::fake();
        $user = User::firstOrCreate(['email' => 'reset-form@example.com'], ['name' => 'Reset Form',
            'password' => \Illuminate\Support\Facades\Hash::make('old-password')]);
        $message = \HashtagCms\Http\Controllers\PasswordController::RESET_LINK_MAYBE_SENT;

        foreach ([$user->email, 'nobody-here@example.com', $user->email /* throttled now */] as $email) {
            $this->from('/password/reset')->post('/password/email', ['email' => $email])
                ->assertRedirect('/password/reset')
                ->assertSessionHas('status', $message)
                ->assertSessionHasNoErrors();
        }

        // The reset form answers an unknown e-mail like a bad token.
        $this->from('/password/reset/t')->post('/password/update', ['email' => 'nobody-here@example.com', 'token' => 't',
            'password' => 'new-password', 'password_confirmation' => 'new-password'])
            ->assertSessionHasErrors(['email' => trans(\Illuminate\Support\Facades\Password::INVALID_TOKEN)]);
    }
}
