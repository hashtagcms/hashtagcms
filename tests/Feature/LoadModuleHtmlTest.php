<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Database\Seeds\HashtagCmsDatabaseSeeder;
use HashtagCms\Testing\TestCase;
use HashtagCms\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Cache;

/**
 * load-module and load-hook answer JSON; with format=html they also carry "html", the module (or the hook's modules)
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
        $this->assertSame(['meta', 'module'], array_keys($answer));

        $answer = $this->getJson($this->api . "load-hook?name={$hook}&{$this->query}")->assertOk()->json();
        $this->assertSame(['meta', 'hook'], array_keys($answer));

        $answer = $this->getJson($this->api . "load-module?name={$module}&{$this->query}&format=json")->assertOk()->json();
        $this->assertArrayNotHasKey('html', $answer);
    }

    public function test_format_html_adds_the_rendered_module_and_keeps_the_json(): void
    {
        [, $module] = $this->firstHookAndModule();

        $answer = $this->getJson($this->api . "load-module?name={$module}&{$this->query}&format=html")->assertOk()->json();
        $this->assertSame($module, $answer['module']['alias']);
        $this->assertIsString($answer['html']);
        $this->assertStringContainsString('<', $answer['html']);
        $this->assertStringNotContainsString('%{cms.', $answer['html'], 'placeholders are resolved');
    }

    public function test_format_html_on_a_hook_renders_each_of_its_modules(): void
    {
        [$hook, $module] = $this->firstHookAndModule();

        $hookHtml = $this->getJson($this->api . "load-hook?name={$hook}&{$this->query}&format=HTML")->assertOk()->json('html');
        $moduleHtml = $this->getJson($this->api . "load-module?name={$module}&{$this->query}&format=html")->json('html');
        $this->assertStringContainsString(trim($moduleHtml), $hookHtml);
    }

    public function test_errors_are_unchanged_with_format_html(): void
    {
        $this->getJson($this->api . "load-module?{$this->query}&format=html")->assertStatus(400);
        $this->getJson($this->api . "load-module?name=NO_SUCH_MODULE&{$this->query}&format=html")->assertNotFound();
        $this->getJson($this->api . "load-hook?name=NO_SUCH_HOOK&{$this->query}&format=html")->assertNotFound();
    }
}
