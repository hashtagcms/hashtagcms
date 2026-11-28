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
}
