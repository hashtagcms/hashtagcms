<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Http\Controllers\Admin\CategoryController;
use HashtagCms\Testing\TestCase;
use Illuminate\Http\Request;
use ReflectionMethod;

/**
 * The category settings screen sends column names in the request (where / data). Only known columns may reach the
 * SQL, and the bulk update refuses anything that is not a plain column name. No database needed.
 */
class CategorySettingsColumnsTest extends TestCase
{
    private function only(mixed $values, array $allowed): array
    {
        $m = new ReflectionMethod(CategoryController::class, 'onlyColumns');

        return $m->invoke(null, $values, $allowed);
    }

    public function test_only_known_columns_are_kept(): void
    {
        $posted = ['theme_id' => 3, 'cache_category' => '', 'site_id' => 9, 'publish_status`=1,`x' => 1, 'icon' => ['nested']];
        $this->assertSame(['theme_id' => 3, 'cache_category' => ''], $this->only($posted, CategoryController::CATEGORY_SITE_COLUMNS));
        $this->assertSame([], $this->only('not an array', ['theme_id']));
    }

    public function test_bulk_update_refuses_a_column_name_that_is_not_an_identifier(): void
    {
        $controller = new CategoryController(new Request());
        $m = new ReflectionMethod($controller, 'bulkRawUpdate');

        $this->expectException(\InvalidArgumentException::class);
        $m->invoke($controller, 'category_site', [
            ['where' => ['category_id' => 1], 'data' => ['position` = 1, `site_id' => 2]],
        ]);
    }

    public function test_bulk_update_refuses_items_of_different_shapes(): void
    {
        $controller = new CategoryController(new Request());
        $m = new ReflectionMethod($controller, 'bulkRawUpdate');

        $this->expectException(\InvalidArgumentException::class);
        $m->invoke($controller, 'category_site', [
            ['where' => ['category_id' => 1], 'data' => ['position' => 1]],
            ['where' => ['category_id' => 2], 'data' => ['position' => 2, 'theme_id' => 5]],
        ]);
    }
}
