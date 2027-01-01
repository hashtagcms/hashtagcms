<?php

namespace HashtagCms\Tests\Unit;

use HashtagCms\Models\AdminBaseModel;
use HashtagCms\Models\CategoryLang;
use HashtagCms\Models\CategoryPropLang;
use HashtagCms\Models\CountryLang;
use HashtagCms\Models\MenuManagerLang;
use HashtagCms\Models\ModulePropLang;
use HashtagCms\Models\PageLang;
use HashtagCms\Models\SiteLang;
use HashtagCms\Models\StaticModuleContentLang;
use HashtagCms\Testing\TestCase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The *_langs tables have no id column. An incrementing model makes PostgreSQL run `insert ... returning "id"`, which
 * fails there: a category, page, module property etc. could not be added, and Site Cloner copied none.
 */
class LangModelInsertTest extends TestCase
{
    /** @return array<string, array{class-string<AdminBaseModel>}> */
    public static function langModels(): array
    {
        return [
            'category' => [CategoryLang::class],
            'category property' => [CategoryPropLang::class],
            'country' => [CountryLang::class],
            'menu item' => [MenuManagerLang::class],
            'module property' => [ModulePropLang::class],
            'page' => [PageLang::class],
            'site' => [SiteLang::class],
            'static module' => [StaticModuleContentLang::class],
        ];
    }

    #[DataProvider('langModels')]
    public function test_an_insert_does_not_ask_for_an_id(string $class): void
    {
        $model = new $class;
        $this->assertFalse(Schema::hasColumn($model->getTable(), 'id'), $model->getTable());
        $this->assertFalse($model->getIncrementing(), $class);
    }

    public function test_every_langs_table_is_covered(): void
    {
        $tables = array_map(fn (array $row) => (new $row[0])->getTable(), array_values(self::langModels()));
        $all = array_filter(array_column(Schema::getTables(), 'name'), fn ($name) => str_ends_with($name, '_langs'));
        $this->assertSame([], array_values(array_diff($all, $tables)));
    }
}
