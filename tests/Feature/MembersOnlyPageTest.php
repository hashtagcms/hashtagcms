<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Main\ModuleLoader;
use HashtagCms\Testing\TestCase;

/** Test data handler for a custom module: returns the rows it is given. */
class FakeRows implements \HashtagCms\Core\Contracts\CustomModuleHandler
{
    public static array $rows = [];

    public function rows($module, array $args = []): array
    {
        return self::$rows[$module->alias] ?? [];
    }
}

/**
 * Only the page's main (SEO) module decides whether a page is members-only. A list module on a public page may hold a
 * members-only row (the newest blog post, say); that must not send guests to the login page. No database needed.
 */
class MembersOnlyPageTest extends TestCase
{
    private function module(string $alias, int $seo): object
    {
        return (object) [
            'alias' => $alias, 'name' => $alias, 'data_type' => 'Custom', 'data_handler' => FakeRows::class . '@rows',
            'method_type' => 'GET', 'is_seo_module' => $seo, 'is_mandatory' => 0, 'shared' => 0,
            'service_params' => null, 'headers' => null, 'site_id' => 1, 'view_name' => $alias,
        ];
    }

    public function test_a_members_only_row_in_a_list_module_does_not_lock_a_public_page(): void
    {
        FakeRows::$rows = [
            'LATEST' => [['id' => 9, 'name' => 'Secret post', 'required_login' => 1]],
            'STORY' => [['id' => 1, 'name' => 'About us', 'required_login' => 0]],
        ];
        $loader = new ModuleLoader();
        $loader->getModuleData($this->module('LATEST', 0));
        $loader->getModuleData($this->module('STORY', 1));

        $this->assertFalse($loader->isLoginRequired());
    }

    public function test_a_members_only_page_still_needs_a_login(): void
    {
        FakeRows::$rows = [
            'LATEST' => [['id' => 2, 'name' => 'Public post', 'required_login' => 0]],
            'STORY' => [['id' => 9, 'name' => 'Secret post', 'required_login' => 1]],
        ];
        $loader = new ModuleLoader();
        $loader->getModuleData($this->module('LATEST', 0));
        $loader->getModuleData($this->module('STORY', 1));

        $this->assertTrue($loader->isLoginRequired());
    }
}
