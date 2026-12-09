<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Events\CopyLangData;
use HashtagCms\Http\Controllers\Admin\LanguageController;
use HashtagCms\Listeners\ProcessLangCopy;
use HashtagCms\Models\Lang;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\Queue;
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

    public function test_a_new_language_copies_from_the_site_default_language(): void
    {
        $this->artisan('db:seed', ['--class' => 'HashtagCms\Database\Seeds\HashtagCmsDatabaseSeeder']);
        $siteId = DB::table('sites')->value('id');
        $first = (int) DB::table('langs')->orderBy('id')->value('id');
        $other = (int) DB::table('langs')->where('id', '!=', $first)->orderBy('id')->value('id');
        $newId = DB::table('langs')->insertGetId([
            'name' => 'German', 'iso_code' => 'de-src-test', 'language_code' => 'de-de', 'is_rtl' => 0,
        ]);

        DB::table('sites')->where('id', $siteId)->update(['lang_id' => $other]);
        $this->assertSame($other, LanguageController::copySourceLangId($siteId, $newId));

        // A missing default language, or no site, falls back to the first language.
        DB::table('sites')->where('id', $siteId)->update(['lang_id' => 99999]);
        $this->assertSame($first, LanguageController::copySourceLangId($siteId, $newId));
        $this->assertSame($first, LanguageController::copySourceLangId(null, $newId));
    }

    public function test_the_copy_runs_on_the_queue(): void
    {
        Queue::fake();
        event(new CopyLangData(1, 2, ['category_langs']));

        Queue::assertPushed(CallQueuedListener::class, fn ($job) => $job->class === ProcessLangCopy::class);
    }
}
