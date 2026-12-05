<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Auth\ExternalApiUserProvider;
use HashtagCms\Core\Utils\CacheKeys;
use HashtagCms\HashtagCmsServiceProvider;
use HashtagCms\Testing\TestCase;
use Illuminate\Support\Facades\Auth;
use ReflectionMethod;

/**
 * With the external API on, a user signed in through it lives only in the session. The web guard must read them back
 * from there on the next request, not look them up in a database that does not have them. No database needed.
 */
class ExternalApiLoginTest extends TestCase
{
    private function switchProvider(): void
    {
        $m = new ReflectionMethod(HashtagCmsServiceProvider::class, 'useSessionUserProviderForExternalApi');
        $m->invoke(new HashtagCmsServiceProvider($this->app));
        Auth::forgetGuards();
    }

    public function test_the_web_guard_reads_external_users_from_the_session(): void
    {
        config(['hashtagcms.externals.enable_external_api' => true, 'auth.guards.web.provider' => 'users', 'auth.providers.users.driver' => 'eloquent']);
        $this->switchProvider();

        $this->assertSame('hashtagcms_external_api', config('auth.providers.users.driver'));
        $this->assertInstanceOf(ExternalApiUserProvider::class, Auth::guard('web')->getProvider());

        // "the next request": only the session knows the user
        session([CacheKeys::CMS_API_USER => ['id' => 42, 'name' => 'Remote User', 'email' => 'remote@example.test']]);
        $user = Auth::guard('web')->getProvider()->retrieveById(42);
        $this->assertNotNull($user);
        $this->assertSame(42, $user->id);
    }

    public function test_nothing_changes_without_the_external_api_or_with_a_custom_provider(): void
    {
        config(['hashtagcms.externals.enable_external_api' => false, 'auth.guards.web.provider' => 'users', 'auth.providers.users.driver' => 'eloquent']);
        $this->switchProvider();
        $this->assertSame('eloquent', config('auth.providers.users.driver'));

        config(['hashtagcms.externals.enable_external_api' => true, 'auth.providers.users.driver' => 'my_own']);
        $this->switchProvider();
        $this->assertSame('my_own', config('auth.providers.users.driver'));

        config(['hashtagcms.externals.session_user_provider' => false, 'auth.providers.users.driver' => 'eloquent']);
        $this->switchProvider();
        $this->assertSame('eloquent', config('auth.providers.users.driver'));
    }
}
