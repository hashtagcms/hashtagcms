<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Models\Lang;
use HashtagCms\Testing\TestCase;
use Illuminate\Support\Facades\DB;

/** A new language starts as a copy of the first language's content, so it can be translated in the admin. */
class LanguageCopyTest extends TestCase
{
    public function test_copy_lang_data_copies_every_lang_table_row(): void
    {
        $this->artisan('db:seed', ['--class' => 'HashtagCms\Database\Seeds\HashtagCmsDatabaseSeeder']);
        $source = Lang::withoutGlobalScopes()->first();
        $targetId = DB::table('langs')->insertGetId([
            'name' => 'French', 'iso_code' => 'fr-copy-test', 'language_code' => 'fr-fr',
            'date_format_lite' => 'd/m/Y', 'date_format_full' => 'l j F Y', 'is_rtl' => 0,
        ]);

        $result = (new Lang())->copyLangData($source->id, $targetId, ['category_langs', 'page_langs']);

        $this->assertSame([1, 1], array_column($result, 'status'), json_encode($result));
        foreach (['category_langs', 'page_langs'] as $table) {
            $this->assertSame(
                DB::table($table)->where('lang_id', $source->id)->count(),
                DB::table($table)->where('lang_id', $targetId)->count(),
                $table
            );
        }
        // A second copy into the same language is refused, not duplicated.
        $again = (new Lang())->copyLangData($source->id, $targetId, ['category_langs']);
        $this->assertSame(0, $again[0]['status']);
    }
}
