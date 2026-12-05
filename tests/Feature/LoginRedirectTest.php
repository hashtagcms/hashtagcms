<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Http\Controllers\LoginController;
use HashtagCms\Testing\TestCase;
use Illuminate\Http\Request;
use ReflectionMethod;

/**
 * A signed-in user who opens the login page is sent on, never back to the login page (that looped until the
 * browser stopped with "too many redirects"), and the redirect parameter cannot send anyone to another site.
 *
 * No database needed: the decision is made on the address alone.
 */
class LoginRedirectTest extends TestCase
{
    private function target(?string $redirect, string $host = 'example.test'): string
    {
        $request = Request::create("http://{$host}/login");
        $controller = new LoginController($request);
        $method = new ReflectionMethod($controller, 'safeRedirect');

        return $method->invoke($controller, $redirect, $request);
    }

    public function test_the_login_route_is_answered_by_the_frontend_router_so_the_guest_middleware_never_runs(): void
    {
        // This is why LoginController::index() must handle a signed-in user itself.
        $route = app('router')->getRoutes()->match(Request::create('/login'));
        $this->assertNotSame('login', $route->uri(), 'if this changes, the guest middleware takes over and this note can go');
    }

    public function test_the_login_page_is_never_the_target(): void
    {
        foreach (['/login', '/login/', '/login?redirect=/login', 'http://example.test/login', '/en/web/login', 'http://example.test/login?x=1'] as $target) {
            $this->assertSame('/', $this->target($target), $target);
        }
    }

    public function test_other_sites_and_odd_addresses_go_home(): void
    {
        foreach (['https://evil.test/', '//evil.test/x', '/\\evil.test', 'javascript:alert(1)', 'evil.test/x', "/x\r\nSet-Cookie: a=b", 'ftp://example.test/x', '', null] as $target) {
            $this->assertSame('/', $this->target($target), var_export($target, true));
        }
    }

    public function test_pages_on_this_site_are_kept(): void
    {
        $this->assertSame('/profile', $this->target('/profile'));
        $this->assertSame('/blog/post?a=1#c', $this->target('/blog/post?a=1#c'));
        $this->assertSame('/admin', $this->target('http://example.test/admin'));
        $this->assertSame('/blog/how-to-login', $this->target('/blog/how-to-login'));
    }
}
