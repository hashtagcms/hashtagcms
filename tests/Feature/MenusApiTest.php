<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Main\MenuLoader;
use HashtagCms\Core\Policies\AdminAccess;
use HashtagCms\Models\Lang;
use HashtagCms\Models\MenuManager;
use HashtagCms\Models\Platform;
use HashtagCms\Models\Role;
use HashtagCms\Models\Site;
use HashtagCms\Testing\TestCase;
use HashtagCms\User as AuthUser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** The menus API (sites/v1/menus), its cache, and htcms_get_menu() on a frontend that loads from the external API. */
class MenusApiTest extends TestCase
{
    private const API = '/api/hashtagcms/public/sites/v1/menus';

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth.providers.users.model' => AuthUser::class]);
        $this->artisan('migrate', ['--force' => true]);
        $this->seedCmsDataIfEmpty();
        $this->withoutMiddleware([
            \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
        ]);
        DB::beginTransaction();
        $this->installSite(['site_domain' => 'localhost', 'site_context' => 'web']);
        Cache::flush();
        config(['hashtagcmsapi.api_cache_enabled' => true]);
        htcms_set_siteId_for_admin(1);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Cache::flush();
        parent::tearDown();
    }

    private function item(string $name, ?string $link = null, array $values = []): MenuManager
    {
        $item = MenuManager::create($values + ['site_id' => 1, 'menu_group' => 'header', 'link_rewrite' => $link,
            'position' => MenuManager::max('position') + 1, 'publish_status' => 1, 'menu_type' => 'link']);
        $item->translate((int) Site::find(1)->lang_id, $name);

        return $item;
    }

    private function menus(string $query = ''): array
    {
        return $this->getJson(self::API.'?site=web'.$query)->assertOk()->json('data');
    }

    private function names(string $query = '', string $group = 'header'): array
    {
        return array_column($this->menus($query)[$group] ?? [], 'name');
    }

    private function asAdmin(): void
    {
        AuthUser::whereKey(1)->update(['user_type' => 'Staff']);
        $admin = AuthUser::find(1);
        $admin->roles()->syncWithoutDetaching([Role::where('name', 'super-admin')->firstOrFail()->id]);
        AdminAccess::flush();
        $this->actingAs($admin->refresh(), 'web');
    }

    private function adminUrl(string $path): string
    {
        return '/'.trim(config('hashtagcmsadmin.cmsInfo.base_path'), '/').'/menumanager'.$path;
    }

    public function test_the_answer(): void
    {
        $this->assertSame('{"data":{}}', $this->getJson(self::API.'?site=web')->assertOk()->getContent());

        $products = $this->item('Products');
        $this->item('Phones', '/phones', ['parent_id' => $products->id, 'icon' => 'menumanager/phone.png']);
        $this->item('Members', '/members', ['login_required' => 1]);
        $this->item('Docs', 'https://docs.example.org/x');
        $this->item('Offers', null, ['menu_type' => 'module', 'module_alias' => 'MODULE_OFFERS']);
        $this->item('Nothing in it');
        $this->item('Draft', '/draft', ['publish_status' => 0]);
        $this->item('Terms', '/terms', ['menu_group' => 'footer']);

        $data = $this->menus();
        $this->assertSame(['header', 'footer'], array_keys($data));
        $this->assertSame(['Products', 'Members', 'Docs', 'Offers'], array_column($data['header'], 'name'));
        $base = rtrim(url('/'), '/');
        [$first, $members, $docs, $offers] = $data['header'];
        $this->assertSame(['', false], [$first['url'], $first['loginRequired']]);
        $this->assertSame([$base.'/phones', '/phones', $base.config('hashtagcmsadmin.cmsInfo.media_path').'/menumanager/phone.png'],
            [$first['child'][0]['url'], $first['child'][0]['link'], $first['child'][0]['icon']]);
        $this->assertArrayNotHasKey('path', $first);
        $this->assertSame([true, []], [$members['loginRequired'], $members['child']]);
        $this->assertSame('https://docs.example.org/x', $docs['url']);
        $this->assertSame(['module', 'MODULE_OFFERS'], [$offers['type'], $offers['moduleAlias']]);

        $this->assertSame(['footer'], array_keys($this->menus('&group=footer')));
        $this->assertSame(['nope' => []], $this->menus('&group=nope'));
        $this->withHeaders(['x-site' => 'web'])->getJson(self::API)->assertOk()->assertJsonPath('data.footer.0.name', 'Terms');
    }

    public function test_language_platform_and_page(): void
    {
        $hindi = Lang::firstOrCreate(['iso_code' => 'hi'], ['name' => 'Hindi', 'language_code' => 'hi']);
        $kiosk = Platform::create(['name' => 'Kiosk', 'link_rewrite' => 'kiosk']);
        $this->item('Home', '/')->translate($hindi->id, 'घर');
        $this->item('Blog', '/blog', ['page' => 'blog']);
        $this->item('Kiosk', '/kiosk-only', ['platform_id' => $kiosk->id]);

        $this->assertSame(['Home', 'Blog'], $this->names());
        $this->assertSame(['Home', 'Blog'], $this->names('&page=blog'));
        $this->assertSame(['Home'], $this->names('&page=other'));
        $this->assertSame(['Home', 'Blog', 'Kiosk'], $this->names('&platform=kiosk'));

        $header = $this->menus('&lang=hi')['header'];
        $platform = Platform::find(Site::find(1)->platform_id)->link_rewrite;
        $this->assertSame(['घर', 'Blog'], array_column($header, 'name')); // no Hindi name: the default language's
        $this->assertSame([url("/hi/$platform"), url("/hi/$platform/blog")], array_map(fn ($i) => rtrim($i['url'], '/'), $header));
    }

    public function test_errors(): void
    {
        $this->getJson(self::API)->assertStatus(400)->assertJsonPath('status', 400);
        $this->getJson(self::API.'?site[]=web')->assertStatus(400);
        foreach (['?site=nope', '?site=web&lang=zz', '?site=web&platform=nope'] as $query) {
            $this->getJson(self::API.$query)->assertNotFound()->assertJsonPath('status', 404);
        }
    }

    public function test_the_answer_is_cached_until_an_item_changes(): void
    {
        $home = $this->item('Home', '/');
        $blog = $this->item('Blog', '/blog');
        $this->assertSame(['Home', 'Blog'], $this->names());

        DB::table('menu_manager_langs')->where('menu_manager_id', $home->id)->update(['name' => 'Behind its back']);
        $this->assertSame(['Home', 'Blog'], $this->names()); // from the cache
        MenuLoader::clearCache(1);
        $this->assertSame(['Behind its back', 'Blog'], $this->names());

        $this->asAdmin();
        $values = ['actionPerformed' => 'edit', 'id' => $home->id, 'name' => 'Start', 'menu_group' => 'header', 'parent_id' => null,
            'link_rewrite' => '/', 'publish_status' => 1];
        $this->postJson($this->adminUrl('/store'), $values)->assertOk();
        $this->assertSame(['Start', 'Blog'], $this->names());

        $this->postJson($this->adminUrl('/updateIndex'), ['data' => [['id' => $home->id, 'position' => 2], ['id' => $blog->id, 'position' => 1]]])
            ->assertOk();
        $this->assertSame(['Blog', 'Start'], $this->names());

        $this->postJson($this->adminUrl("/publish/{$home->id}/1"))->assertOk();
        $this->assertSame(['Blog'], $this->names());

        $this->deleteJson($this->adminUrl("/destroy/{$blog->id}"))->assertOk();
        $this->assertSame([], $this->menus());
    }

    public function test_a_frontend_on_the_external_api(): void
    {
        $this->get('/')->assertOk(); // the site, language and platform of the page
        config(['hashtagcms.externals.menus_api' => 'https://cms.example.org/menus', 'hashtagcms.enable_cache' => true]);
        $item = ['id' => 1, 'type' => 'link', 'page' => '', 'icon' => 'https://cms.example.org/storage/a.png', 'linkTagImage' => '',
            'loginRequired' => false, 'child' => []];
        $answer = ['data' => ['header' => [
            ['name' => 'Blog', 'link' => '/blog', 'url' => 'https://cms.example.org/blog'] + $item,
            ['name' => 'Members', 'link' => '/members', 'url' => '', 'loginRequired' => true] + $item,
        ]]];
        $calls = 0;
        $isUp = true;
        Http::fake(function () use ($answer, &$calls, &$isUp) {
            $calls++;

            return $isUp ? Http::response($answer) : Http::response('Not found', 404);
        });
        config(['hashtagcms.externals.enable_external_api' => true]);
        $this->app['auth']->forgetGuards();

        $menu = htcms_get_menu('header');
        $this->assertSame(['Blog'], array_column($menu, 'name'));
        $this->assertSame([htcms_get_path('/blog'), 'https://cms.example.org/storage/a.png'], [$menu[0]['url'], $menu[0]['icon']]);
        $this->assertSame([], htcms_get_menu('footer'));
        $this->assertSame(1, $calls);
        Http::assertSent(fn ($request) => $request['site'] === 'web' && $request['lang'] !== '' && $request['platform'] !== '');

        // A server without the endpoint, or one that is down: no menu, and not a call on every page.
        Cache::flush();
        $isUp = false;
        foreach ([1, 2] as $visit) {
            $this->app->instance('request', request()->duplicate(attributes: []));
            $this->assertSame([], htcms_get_menu('header'));
        }
        $this->assertSame(2, $calls);
    }
}
