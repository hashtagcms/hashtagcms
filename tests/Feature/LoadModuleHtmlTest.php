<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Database\Seeds\HashtagCmsDatabaseSeeder;
use HashtagCms\Testing\TestCase;
use HashtagCms\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Cache;

/**
 * load-module and load-hook answer JSON; with format=html they answer the HTML alone: the module (or the hook's modules)
 * rendered through the theme views as the website renders them. The Java edition answers the same.
 */
class LoadModuleHtmlTest extends TestCase
{
    use DatabaseMigrations;

    private string $api;

    private string $query;

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth.providers.users.model' => User::class]);
        $this->seed(HashtagCmsDatabaseSeeder::class);
        $site = $this->installSite();
        Cache::flush();
        $this->api = '/' . config('hashtagcmsapi.route_prefix', 'api/hashtagcms') . '/public/service/v1/';
        $this->query = 'site=' . $site->context . '&lang=en&platform=web&category=%2F';
    }

    /** The first module of the first hook on the home page, which the seed places. */
    private function firstHookAndModule(): array
    {
        $data = $this->getJson('/' . config('hashtagcmsapi.route_prefix', 'api/hashtagcms')
            . '/public/sites/v1/load-data?' . $this->query)->assertOk()->json();
        foreach ($data['meta']['theme']['hooks'] as $hook) {
            foreach ($hook['modules'] as $module) {
                if (($module['dataType'] ?? '') !== 'Static') {
                    return [$hook['alias'], $module['alias']];
                }
            }
        }
        $this->markTestSkipped('The seed places no rendered module on the home page.');
    }

    public function test_without_format_the_answer_is_json_only(): void
    {
        [$hook, $module] = $this->firstHookAndModule();

        $answer = $this->getJson($this->api . "load-module?name={$module}&{$this->query}")->assertOk()->json();
        $this->assertSame(['module'], array_keys($answer));

        $answer = $this->getJson($this->api . "load-hook?name={$hook}&{$this->query}")->assertOk()->json();
        $this->assertSame(['hook'], array_keys($answer));

        $answer = $this->getJson($this->api . "load-module?name={$module}&{$this->query}&format=json")->assertOk()->json();
        $this->assertArrayNotHasKey('html', $answer);
    }

    public function test_format_html_answers_the_rendered_module_alone_as_html(): void
    {
        [$hook, $module] = $this->firstHookAndModule();

        foreach (["load-module?name={$module}", "load-hook?name={$hook}"] as $endpoint) {
            $response = $this->get($this->api . "{$endpoint}&{$this->query}&format=html")->assertOk();
            $this->assertStringStartsWith('text/html', $response->headers->get('Content-Type'));
            $html = $response->getContent();
            $this->assertStringContainsString('<', $html);
            $this->assertStringNotContainsString('"module"', $html, 'no JSON around the HTML');
            $this->assertStringNotContainsString('%{cms.', $html, 'placeholders are resolved');
        }
    }

    public function test_format_html_on_a_hook_renders_each_of_its_modules(): void
    {
        [$hook, $module] = $this->firstHookAndModule();

        $hookHtml = $this->getJson($this->api . "load-hook?name={$hook}&{$this->query}&format=HTML")->assertOk()->getContent();
        $moduleHtml = $this->getJson($this->api . "load-module?name={$module}&{$this->query}&format=html")->getContent();
        $this->assertStringContainsString(trim($moduleHtml), $hookHtml);
    }

    public function test_only_the_public_module_and_hook_fields_are_answered(): void
    {
        [$hook, $module] = $this->firstHookAndModule();

        $answer = $this->getJson($this->api . "load-module?name={$module}&{$this->query}")->assertOk()->json('module');
        $this->assertSame(['id', 'name', 'alias', 'viewName', 'dataType', 'data', 'moduleProps'], array_keys($answer));
        $this->assertSame($module, $answer['alias']);

        $answer = $this->getJson($this->api . "load-hook?name={$hook}&{$this->query}")->assertOk()->json('hook');
        $this->assertSame(['id', 'name', 'alias', 'direction', 'modules'], array_keys($answer));
        foreach ($answer['modules'] as $m) {
            $this->assertSame(['id', 'name', 'alias', 'viewName', 'dataType', 'data', 'moduleProps'], array_keys($m));
        }
    }

    public function test_with_css_and_with_js_wrap_the_html_in_the_theme_and_category_assets(): void
    {
        [, $module] = $this->firstHookAndModule();
        \Illuminate\Support\Facades\DB::table('themes')->update([
            'header_content' => '<meta name="x"><link rel="stylesheet" href="/theme.css"><style>.t{}</style>',
            'footer_content' => '<script src="/theme.js"></script>',
        ]);
        \Illuminate\Support\Facades\DB::table('category_site')->update([
            'header_content' => '<link rel="stylesheet" href="/category.css">',
            'footer_content' => '<script>var c = 1;</script>',
        ]);
        Cache::flush();
        $url = $this->api . "load-module?name={$module}&{$this->query}&format=html";

        $plain = $this->getJson($url)->assertOk()->getContent();
        $both = $this->getJson($url . '&withCss=true&withJs=true')->getContent();
        $this->assertSame(
            '<link rel="stylesheet" href="/theme.css">' . "\n" . '<style>.t{}</style>' . "\n"
            . '<link rel="stylesheet" href="/category.css">' . "\n"
            . $plain
            . "\n" . '<script src="/theme.js"></script>' . "\n" . '<script>var c = 1;</script>',
            $both
        );
        $this->assertStringNotContainsString('<meta', $both, 'only stylesheets and scripts are taken');

        $cssOnly = $this->getJson($url . '&withCss=true')->getContent();
        $this->assertStringStartsWith('<link rel="stylesheet" href="/theme.css">', $cssOnly);
        $this->assertStringNotContainsString('<script', $cssOnly);
        $this->assertSame($plain, $this->getJson($url . '&withCss=false&withJs=0')->getContent());

        // Without format=html there is no html, whatever withCss and withJs say.
        $this->assertArrayNotHasKey('html', $this->getJson($this->api . "load-module?name={$module}&{$this->query}&withCss=true&withJs=true")->json());
    }

    public function test_with_css_and_with_js_add_css_and_js_nodes_to_the_json(): void
    {
        [$hook, $module] = $this->firstHookAndModule();
        \Illuminate\Support\Facades\DB::table('themes')->update([
            'header_content' => '<meta name="x"><link rel="stylesheet" href="/theme.css" media="print"><style>.t{}</style>',
            'footer_content' => "<script src='/theme.js' defer></script>",
        ]);
        \Illuminate\Support\Facades\DB::table('category_site')->update([
            'header_content' => '<link rel=stylesheet href=/category.css integrity="sha384-x">',
            'footer_content' => '<script type="module">var c = 1;</script>',
        ]);
        Cache::flush();
        $url = $this->api . "load-module?name={$module}&{$this->query}";

        $answer = $this->getJson($url . '&withCss=true&withJs=true')->assertOk()->json();
        $this->assertSame(['module', 'css', 'js'], array_keys($answer));
        $this->assertSame([
            ['href' => '/theme.css', 'media' => 'print'],
            ['inline' => '.t{}'],
            ['href' => '/category.css', 'integrity' => 'sha384-x'],
        ], $answer['css']);
        $this->assertSame([
            ['src' => '/theme.js', 'defer' => true],
            ['inline' => 'var c = 1;', 'type' => 'module'],
        ], $answer['js']);

        $this->assertSame(['module', 'css'], array_keys($this->getJson($url . '&withCss=1')->json()));
        $this->assertSame(['hook', 'js'], array_keys($this->getJson($this->api . "load-hook?name={$hook}&{$this->query}&withJs=true")->json()));
        $this->assertSame(['module'], array_keys($this->getJson($url . '&withCss=false&withJs=0')->json()));
    }

    public function test_errors_are_unchanged_with_format_html(): void
    {
        $this->getJson($this->api . "load-module?{$this->query}&format=html")->assertStatus(400);
        $this->getJson($this->api . "load-module?name=NO_SUCH_MODULE&{$this->query}&format=html")->assertNotFound();
        $this->getJson($this->api . "load-hook?name=NO_SUCH_HOOK&{$this->query}&format=html")->assertNotFound();
    }
}
