<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Contracts\CustomModuleHandler;
use HashtagCms\Core\Main\ModuleLoader;
use HashtagCms\Testing\TestCase;

/** A handler that opts in. */
class MarkedHandler implements CustomModuleHandler
{
    public function rows($module, array $args = []): array
    {
        return [['from' => 'marked', 'args' => $args]];
    }

    public static function staticRows($module, array $args = []): array
    {
        return [['from' => 'static']];
    }

    protected function hidden($module, array $args = []): array
    {
        return [['from' => 'hidden']];
    }
}

/** A handler written before 3.1.2: no marker. */
class UnmarkedHandler
{
    public function rows($module, array $args = []): array
    {
        return [['from' => 'unmarked']];
    }
}

class CustomModuleHandlerTest extends TestCase
{
    private function module(string $handler, ?string $params = null): object
    {
        return (object) ['name' => 'custom', 'data_handler' => $handler, 'service_params' => $params];
    }

    public function test_a_marked_handler_runs_and_gets_the_service_params(): void
    {
        config(['hashtagcms.custom_module_strict' => true]);
        $data = (new ModuleLoader())->getCustomModule($this->module(MarkedHandler::class . '@rows', 'a=1&b=two'));

        $this->assertSame([['from' => 'marked', 'args' => ['a' => '1', 'b' => 'two']]], $data);
    }

    public function test_an_unmarked_handler_still_runs_when_strict_mode_is_off(): void
    {
        config(['hashtagcms.custom_module_strict' => false]);
        $data = (new ModuleLoader())->getCustomModule($this->module(UnmarkedHandler::class . '@rows'));

        $this->assertSame([['from' => 'unmarked']], $data);
    }

    public function test_an_unmarked_handler_is_refused_in_strict_mode(): void
    {
        config(['hashtagcms.custom_module_strict' => true]);
        $data = (new ModuleLoader())->getCustomModule($this->module(UnmarkedHandler::class . '@rows'));

        $this->assertSame([], $data);
    }

    public function test_static_protected_magic_and_missing_methods_are_refused_even_when_marked(): void
    {
        config(['hashtagcms.custom_module_strict' => false]);
        $loader = new ModuleLoader();
        foreach (['staticRows', 'hidden', '__construct', 'nope', ''] as $method) {
            $this->assertSame([], $loader->getCustomModule($this->module(MarkedHandler::class . '@' . $method)), $method);
        }
        $this->assertSame([], $loader->getCustomModule($this->module('No\\Such\\Class@rows')));
        $this->assertSame([], $loader->getCustomModule($this->module('')));
    }
}
