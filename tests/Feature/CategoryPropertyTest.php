<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Policies\AdminAccess;
use HashtagCms\Core\Scopes\SiteScope;
use HashtagCms\Core\Utils\CacheKeys;
use HashtagCms\Models\Category;
use HashtagCms\Models\CategoryCategoryProp;
use HashtagCms\Models\CategoryProp;
use HashtagCms\Models\CmsModule;
use HashtagCms\Models\Lang;
use HashtagCms\Models\Platform;
use HashtagCms\Models\Role;
use HashtagCms\Models\Site;
use HashtagCms\Services\SiteCloner\CategoryPropertyCopier;
use HashtagCms\Services\SiteCloner\SiteClonerService;
use HashtagCms\Testing\TestCase;
use HashtagCms\User as AuthUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Category Properties: the admin form, sites and languages, Site Cloner, and the menu item on new and existing installs. */
class CategoryPropertyTest extends TestCase
{
    private AuthUser $admin;

    /** @var array<int> */
    private array $categories;

    private int $platform;

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth.providers.users.model' => AuthUser::class]);
        $this->artisan('migrate', ['--force' => true]); // a test database from before these tables
        $this->seedCmsDataIfEmpty();
        $this->withoutMiddleware([
            \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
        ]);
        DB::beginTransaction();

        $this->installSite();
        AuthUser::whereKey(1)->update(['user_type' => 'Staff']); // an earlier test may have left user 1 a visitor
        $this->admin = AuthUser::find(1);
        $this->admin->roles()->syncWithoutDetaching([Role::where('name', 'super-admin')->firstOrFail()->id]);
        AdminAccess::flush();
        $this->admin->refresh();
        htcms_set_siteId_for_admin(1);
        $this->categories = Category::withoutGlobalScopes()->where('site_id', 1)->orderBy('id')->take(2)->pluck('id')->all();
        Category::whereKey($this->categories)->update(['publish_status' => 1]); // an earlier test may have unpublished one
        $this->platform = (int) Platform::first()->id;
        $this->assertCount(2, $this->categories);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function url(string $path = ''): string
    {
        return '/'.trim(config('hashtagcmsadmin.cmsInfo.base_path'), '/').'/categoryproperty'.$path;
    }

    private function save(array $values)
    {
        return $this->actingAs($this->admin, 'web')->postJson($this->url('/store'), $values + [
            'actionPerformed' => 'add',
            'id' => 0,
            'name' => 'banner color',
            'value' => 'red',
            'description' => null,
            'convert_camelcase' => 1,
            'category_id' => $this->categories,
            'platform_id' => [$this->platform],
        ]);
    }

    private function assigned(CategoryProp $prop): array
    {
        return CategoryCategoryProp::withoutGlobalScope(SiteScope::class)->where('category_prop_id', $prop->id)
            ->orderBy('category_id')->pluck('category_id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return array<int, string> value per language id */
    private function values(CategoryProp $prop): array
    {
        return $prop->langs()->orderBy('lang_id')->pluck('value', 'lang_id')->all();
    }

    /** Site 1 with two languages; returns their ids, the admin's current one first. */
    private function twoLanguages(): array
    {
        $first = (int) htcms_get_language_id_for_admin();
        $second = (int) Lang::create(['name' => 'French', 'iso_code' => 'fr', 'language_code' => 'fr-FR', 'date_format_lite' => 'd-m-Y', 'date_format_full' => 'd-m-Y H:i:s', 'is_rtl' => 0])->id;
        Site::find(1)->language()->sync([$first, $second]);

        return [$first, $second];
    }

    private function otherSite(string $name): Site
    {
        $first = Site::find(1);

        return Site::create(['name' => $name, 'context' => $name, 'domain' => $name.'.test',
            'category_id' => $first->category_id, 'theme_id' => $first->theme_id, 'platform_id' => $first->platform_id,
            'lang_id' => $first->lang_id, 'country_id' => $first->country_id, 'currency_id' => $first->currency_id]);
    }

    private function category(Site $site, string $linkRewrite): int
    {
        return (int) Category::create(['site_id' => $site->id, 'link_rewrite' => $linkRewrite, 'publish_status' => 1,
            'insert_by' => 1, 'update_by' => 1])->id;
    }

    public function test_add_edit_and_delete_from_the_admin(): void
    {
        $this->save([])->assertOk();
        $prop = CategoryProp::where('name', 'bannerColor')->firstOrFail();
        $this->assertSame(['red', ''], [$prop->value, $prop->description]);
        $this->assertSame([], $this->values($prop)); // no translation needed
        $this->assertSame($this->categories, $this->assigned($prop));

        $this->actingAs($this->admin, 'web')->get($this->url())->assertOk()->assertSee('bannerColor');
        $html = $this->actingAs($this->admin, 'web')->get($this->url('/edit/'.$prop->id))->assertOk()
            ->assertSee('bannerColor')->getContent();
        foreach ($this->categories as $id) {
            $this->assertStringContainsString("<option selected='selected' value='{$id}'>", $html);
        }

        $kept = CategoryCategoryProp::where('category_prop_id', $prop->id)->where('category_id', $this->categories[1])->value('id');
        $this->save(['actionPerformed' => 'edit', 'id' => $prop->id, 'name' => 'bannerColor', 'value' => 'blue',
            'category_id' => [$this->categories[1]]])->assertOk();
        $this->assertSame('blue', $prop->refresh()->value);
        $this->assertSame([$this->categories[1]], $this->assigned($prop));
        $this->assertSame($kept, CategoryCategoryProp::where('category_prop_id', $prop->id)->value('id'));

        $this->actingAs($this->admin, 'web')->deleteJson($this->url('/destroy/'.$prop->id))->assertOk();
        $this->assertNull(CategoryProp::find($prop->id));
    }

    public function test_the_create_form_opens(): void
    {
        $this->actingAs($this->admin, 'web')->get($this->url('/create'))->assertOk()
            ->assertSee('name=\'category_id[]\'', false)->assertSee('name=\'platform_id[]\'', false);
    }

    public function test_a_property_can_be_saved_without_categories(): void
    {
        $this->save(['category_id' => null, 'platform_id' => null])->assertOk();
        $this->assertSame([], $this->assigned(CategoryProp::where('name', 'bannerColor')->firstOrFail()));
    }

    public function test_bad_input_is_refused(): void
    {
        $this->save(['name' => ''])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->save(['value' => str_repeat('x', 301)])->assertStatus(422)->assertJsonValidationErrors('value');
        $this->save(['platform_id' => null])->assertStatus(422)->assertJsonValidationErrors('platform_id');
        $this->save(['category_id' => null])->assertStatus(422)->assertJsonValidationErrors('category_id');
        $this->save(['actionPerformed' => 'edit', 'id' => 999999])->assertStatus(422)->assertJsonValidationErrors('id');
        $this->assertSame(0, CategoryProp::where('name', 'bannerColor')->count());
    }

    public function test_a_category_has_one_property_per_name_and_platform(): void
    {
        $this->save(['category_id' => [$this->categories[0]]])->assertOk();
        $this->save(['value' => 'green'])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->save(['value' => 'green', 'category_id' => [$this->categories[1]]])->assertOk();

        // A deleted property gives its name free.
        CategoryProp::where('value', 'red')->firstOrFail()->delete();
        $this->save(['value' => 'white', 'category_id' => [$this->categories[0]]])->assertOk();
    }

    public function test_a_translation_is_optional(): void
    {
        $this->save([])->assertOk();
        $prop = CategoryProp::where('name', 'bannerColor')->firstOrFail();
        $this->actingAs($this->admin, 'web')->get($this->url('/edit/'.$prop->id))->assertOk()->assertDontSee('lang_value');

        [$first, $second] = $this->twoLanguages();
        $edit = ['actionPerformed' => 'edit', 'id' => $prop->id];
        $this->withSession([CacheKeys::CMS_LANG_ID => $second]);
        $this->actingAs($this->admin, 'web')->get($this->url('/edit/'.$prop->id))->assertOk()
            ->assertSee('lang_value')->assertSee('Translation: French');

        $this->save($edit + ['lang_value' => 'rouge', 'lang_description' => null])->assertOk();
        $this->assertSame([$second => 'rouge'], $this->values($prop));
        $this->assertSame('red', $prop->refresh()->value);
        $this->actingAs($this->admin, 'web')->get($this->url('/edit/'.$prop->id))->assertOk()->assertSee('rouge');

        $this->save($edit + ['lang_value' => 'vert', 'lang_description' => null])->assertOk();
        $this->assertSame([$second => 'vert'], $this->values($prop));
        $this->save($edit + ['value' => 'blue'])->assertOk(); // a form without the translation fields leaves it alone
        $this->assertSame([$second => 'vert'], $this->values($prop));
        $this->save($edit + ['lang_value' => null, 'lang_description' => null])->assertOk();
        $this->assertSame([], $this->values($prop));
    }

    public function test_sites_share_properties_but_not_where_they_are_used(): void
    {
        $other = $this->otherSite('other-props');
        $foreign = $this->category($other, 'other-props');
        $prop = CategoryProp::create(['name' => 'bannerColor', 'value' => 'red']);
        $prop->assignTo($other->id, [$foreign], [$this->platform]);

        // Listed here too, and the form says that the other site uses it.
        $this->actingAs($this->admin, 'web')->get($this->url())->assertOk()->assertSee('bannerColor');
        $this->actingAs($this->admin, 'web')->get($this->url('/edit/'.$prop->id))->assertOk()->assertSee('other-props.');

        // Giving it to this site's categories, and taking it back, leaves the other site's alone.
        $edit = ['actionPerformed' => 'edit', 'id' => $prop->id];
        $this->save($edit)->assertOk();
        $this->assertSame([...$this->categories, $foreign], $this->assigned($prop));
        $this->save($edit + ['category_id' => null, 'platform_id' => null])->assertOk();
        $this->assertSame([$foreign], $this->assigned($prop));
        $this->save(['category_id' => [$foreign]])->assertStatus(422)->assertJsonValidationErrors('category_id.0');

        // It can't be deleted from under the other site.
        $answer = $this->actingAs($this->admin, 'web')->deleteJson($this->url('/destroy/'.$prop->id));
        $this->assertStringContainsString('also used on other-props', $answer->getContent());
        $this->assertNotNull(CategoryProp::find($prop->id));

        // The same name with another value is free on this site.
        $this->save([])->assertOk();
        $this->assertSame(2, CategoryProp::where('name', 'bannerColor')->count());
    }

    public function test_the_site_cloner_copies_where_properties_are_used(): void
    {
        $source = $this->otherSite('clone-from');
        $target = $this->otherSite('clone-to');
        $news = $this->category($source, 'news');
        $shop = $this->category($source, 'shop');
        $only = $this->category($source, 'only-in-source');
        $newNews = $this->category($target, 'news');
        $newShop = $this->category($target, 'shop');

        $color = CategoryProp::create(['name' => 'color', 'value' => 'red']);
        $color->assignTo($source->id, [$news, $shop, $only], [$this->platform]);
        $deleted = CategoryProp::create(['name' => 'deleted', 'value' => 'x']);
        $deleted->assignTo($source->id, [$news], [$this->platform]);
        $deleted->delete();

        // The target's news already has its own color.
        $own = CategoryProp::create(['name' => 'color', 'value' => 'own']);
        $own->assignTo($target->id, [$newNews], [$this->platform]);
        $props = CategoryProp::count();

        $copier = new CategoryPropertyCopier();
        $this->assertSame(['copied' => 1, 'ignored' => 2], $copier->copy($source->id, $target->id));
        $this->assertSame([$news, $shop, $only, $newShop], $this->assigned($color));
        $this->assertSame([$newNews], $this->assigned($own));
        $this->assertSame($props, CategoryProp::count());

        // A second run adds nothing.
        $this->assertSame(['copied' => 0, 'ignored' => 3], $copier->copy($source->id, $target->id));
    }

    public function test_the_whole_site_clone_reports_category_properties(): void
    {
        $this->save([])->assertOk();
        $target = $this->otherSite('whole-clone');
        $this->actingAs($this->admin, 'web');
        $results = app(SiteClonerService::class)->clone(1, $target->id);

        $row = collect($results)->firstWhere('component', 'categoryproperties');
        $this->assertSame(['2 categoryproperties copied and 0 categoryproperties ignored', true], [$row['message'], $row['success']]);
        $used = CategoryCategoryProp::withoutGlobalScope(SiteScope::class)->where('site_id', $target->id)->pluck('category_id');
        $this->assertSame(
            Category::withoutGlobalScopes()->whereIn('id', $this->categories)->orderBy('id')->pluck('link_rewrite')->all(),
            Category::withoutGlobalScopes()->whereIn('id', $used)->orderBy('id')->pluck('link_rewrite')->all()
        );
    }

    public function test_a_read_only_user_can_look_but_not_change(): void
    {
        $this->save([])->assertOk();
        $prop = CategoryProp::where('name', 'bannerColor')->firstOrFail();

        $reader = AuthUser::create(['name' => 'Reader', 'email' => 'reader-props@test.com', 'password' => bcrypt('password'), 'user_type' => 'Staff']);
        $reader->roles()->attach(Role::where('name', 'editor')->firstOrFail());
        $reader->sites()->attach(1);
        DB::table('cms_permissions')->insert([
            'module_id' => CmsModule::getInfoByName('categoryproperty')->id, 'user_id' => $reader->id, 'readonly' => 1,
        ]);
        $this->app['auth']->forgetGuards();
        $this->admin = $reader->refresh();

        $this->actingAs($reader, 'web')->withSession(['site_id' => 1])->get($this->url())->assertOk()->assertSee('bannerColor');
        $this->save(['actionPerformed' => 'edit', 'id' => $prop->id, 'value' => 'hacked']);
        $this->actingAs($reader, 'web')->deleteJson($this->url('/destroy/'.$prop->id));
        $this->assertSame('red', CategoryProp::findOrFail($prop->id)->value);
    }

    public function test_the_menu_item_on_new_and_existing_installs(): void
    {
        $category = CmsModule::getInfoByName('category');
        $this->assertSame($category->id, (int) CmsModule::getInfoByName('categoryproperty')->parent_id);

        $migration = require __DIR__.'/../../database/migrations/2026_12_23_000002_add_category_property_cms_module.php';
        $migration->down();
        $this->assertNull(CmsModule::getInfoByName('categoryproperty'));

        $migration->up();
        $migration->up();
        $rows = CmsModule::where('controller_name', 'categoryproperty')->get();
        $this->assertCount(1, $rows);
        $this->assertSame($category->id, (int) $rows[0]->parent_id);
        $this->assertSame('HashtagCMS', $rows[0]->menu_group);
    }

    private function loadData(string $lang): array
    {
        Cache::flush(); // the API keeps its answers for a while

        return $this->getJson('/api/hashtagcms/public/sites/v1/load-data?'.http_build_query([
            'site' => Site::find(1)->context, 'lang' => $lang, 'platform' => Platform::find($this->platform)->link_rewrite,
            'category' => Category::withoutGlobalScopes()->find($this->categories[0])->link_rewrite,
        ]))->assertOk()->json();
    }

    private function siteConfigs(array $params = []): array
    {
        Cache::flush();

        return $this->getJson('/api/hashtagcms/public/configs/v1/site-configs?'.http_build_query($params + [
            'site' => Site::find(1)->context, 'platform' => Platform::find($this->platform)->link_rewrite]))->assertOk()->json();
    }

    public function test_site_configs_returns_the_properties_once_and_who_has_them(): void
    {
        [$first, $second] = $this->twoLanguages();
        [$one, $two] = $this->categories;
        $before = $this->siteConfigs();
        $this->assertSame([[], []], [$before['categoryProps'], $before['categoryPropsMapping']]);

        $mobile = Platform::create(['name' => 'Other', 'link_rewrite' => 'other-platform']);
        $make = fn (string $name, string $value, array $categories, int $platform, int $site = 1) => tap(
            CategoryProp::create(['name' => $name, 'value' => $value, 'description' => 'about '.$name]),
            fn (CategoryProp $prop) => $prop->assignTo($site, $categories, [$platform])
        );
        $red = $make('bannerColor', 'red', [$one, $two], $this->platform);
        $red->translate($second, 'rouge');
        $size = $make('size', 'big', [$two], $this->platform);
        $phone = $make('mobileOnly', 'x', [$one], (int) $mobile->id);
        $make('unused', 'secret', [], $this->platform);
        $deleted = $make('deleted', 'secret', [$one], $this->platform);
        CategoryProp::whereKey($deleted->id)->delete(); // the mapping is still there
        $other = Site::find(1)->replicate();
        $other->fill(['name' => 'props-other', 'context' => 'props-other', 'domain' => 'props-other.test'])->save();
        $theirs = Category::create(['site_id' => $other->id, 'link_rewrite' => 'theirs', 'publish_status' => 1, 'insert_by' => 1, 'update_by' => 1]);
        $make('otherSite', 'secret', [(int) $theirs->id], $this->platform, (int) $other->id);
        CategoryCategoryProp::create(['category_id' => $one, 'category_prop_id' => $red->id, 'site_id' => 1, 'platform_id' => $this->platform]); // twice

        $iso = Lang::find($first)->iso_code;
        $after = $this->siteConfigs(['lang' => $iso]);
        $this->assertSame([
            ['id' => $red->id, 'name' => 'bannerColor', 'value' => 'red', 'description' => 'about bannerColor'],
            ['id' => $size->id, 'name' => 'size', 'value' => 'big', 'description' => 'about size'],
        ], $after['categoryProps']);
        $this->assertSame([
            ['categoryId' => $one, 'propIds' => [$red->id]],
            ['categoryId' => $two, 'propIds' => [$red->id, $size->id]],
        ], $after['categoryPropsMapping']);
        $this->assertSame(['rouge', 'big'], array_column($this->siteConfigs(['lang' => 'fr'])['categoryProps'], 'value'));
        $onPhone = $this->siteConfigs(['platform' => 'other-platform']);
        $this->assertSame([['categoryId' => $one, 'propIds' => [$phone->id]]], $onPhone['categoryPropsMapping']);
        $this->assertSame(['mobileOnly'], array_column($onPhone['categoryProps'], 'name'));

        // Nothing else in the answer changes.
        $without = fn (array $config) => array_diff_key($config, ['categoryProps' => 0, 'categoryPropsMapping' => 0]);
        $this->assertSame($without($before), $without($this->siteConfigs()));
        $this->assertArrayNotHasKey('categoryProps', $after['categories'][0]);
        $this->assertArrayNotHasKey('categoryProps', $after['defaultData']['category']);
    }

    public function test_site_configs_runs_the_same_queries_however_many_properties_there_are(): void
    {
        $all = Category::withoutGlobalScopes()->where('site_id', 1)->pluck('id')->all();
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->siteConfigs();

            return count(DB::getQueryLog());
        };
        $none = $count();
        CategoryProp::create(['name' => 'p0', 'value' => 'x'])->assignTo(1, [$all[0]], [$this->platform]);
        $one = $count();
        for ($i = 1; $i <= 40; $i++) {
            CategoryProp::create(['name' => 'p'.$i, 'value' => 'x'])->assignTo(1, $all, [$this->platform]);
        }
        $this->assertSame($one, $count());
        $this->assertSame($none + 2, $one);
        $this->assertCount(3, array_filter(DB::getQueryLog(), fn ($query) => preg_match('/category_(category_)?props?\b|category_prop_langs/', $query['query'])));
    }

    public function test_load_data_returns_the_categorys_properties(): void
    {
        [$first, $second] = $this->twoLanguages();
        $iso = Lang::find($first)->iso_code;
        $text = (array) DB::table('category_langs')->where(['category_id' => $this->categories[0], 'lang_id' => $first])->first();
        DB::table('category_langs')->insert(['lang_id' => $second] + $text);
        $before = $this->loadData($iso);
        $this->assertSame([], $before['meta']['category']['categoryProps']);

        $make = fn (string $name, string $value, array $categories, int $platform) => tap(
            CategoryProp::create(['name' => $name, 'value' => $value]),
            fn (CategoryProp $prop) => $prop->assignTo(1, $categories, [$platform])
        );
        $mobile = (int) Platform::create(['name' => 'Other', 'link_rewrite' => 'other-platform'])->id;
        $make('bannerColor', 'red', $this->categories, $this->platform)->translate($second, 'rouge');
        $make('untranslated', 'same', [$this->categories[0]], $this->platform)->translate($second, null, 'only a description');
        $make('otherCategory', 'x', [$this->categories[1]], $this->platform);
        $make('otherPlatform', 'x', [$this->categories[0]], $mobile);
        $make('unused', 'x', [], $this->platform);
        $make('removed', 'x', [$this->categories[0]], $this->platform)->delete();
        $make('takenAway', 'x', [$this->categories[0]], $this->platform)->assignTo(1, [], []);

        $after = $this->loadData($iso);
        $this->assertSame(['bannerColor' => 'red', 'untranslated' => 'same'], $after['meta']['category']['categoryProps']);
        $this->assertSame(['bannerColor' => 'rouge', 'untranslated' => 'same'], $this->loadData('fr')['meta']['category']['categoryProps']);
        $this->assertSame(array_keys($before['meta']['category']), array_keys($after['meta']['category']));
    }

    public function test_pages_open_before_the_tables_are_migrated(): void
    {
        Schema::drop('category_category_props');
        Schema::drop('category_prop_langs');
        Schema::drop('category_props');

        $category = $this->loadData(Lang::find(htcms_get_language_id_for_admin())->iso_code)['meta']['category'];
        $this->assertSame([], $category['categoryProps']);
        $config = $this->siteConfigs();
        $this->assertSame([[], []], [$config['categoryProps'], $config['categoryPropsMapping']]);
    }

    /** The tables as some sites already have them, made by their own migration, with data. */
    private function originalTables(): void
    {
        Schema::drop('category_category_props');
        Schema::drop('category_prop_langs');
        Schema::drop('category_props');

        Schema::create('category_props', function (Blueprint $table) {
            $table->id();
            $table->string('name')->default('');
            $table->string('description')->default('');
            $table->string('value', 300)->default('');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
            $table->softDeletes();
        });
        Schema::create('category_category_props', function (Blueprint $table) {
            $table->id();
            foreach (['category_id' => 'categories', 'category_prop_id' => 'category_props', 'site_id' => 'sites', 'platform_id' => 'platforms'] as $column => $on) {
                $table->bigInteger($column, false, true);
                $table->foreign($column)->references('id')->on($on)->onDelete('cascade');
            }
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
            $table->softDeletes();
            $table->index(['id', 'category_id'], 'id_category_id_idx');
            $table->index(['site_id'], 'site_idx');
            $table->index(['platform_id'], 'platform_idx');
        });
    }

    /** @return array<int, \Illuminate\Database\Migrations\Migration> */
    private function migrations(): array
    {
        return array_map(fn ($file) => require $file, glob(__DIR__.'/../../database/migrations/2026_12_23_*.php'));
    }

    public function test_a_site_that_already_has_the_tables_keeps_its_data_and_uses_it_at_once(): void
    {
        $this->originalTables();
        [$first, $second] = $this->categories;
        $mobile = (int) Platform::create(['name' => 'Other', 'link_rewrite' => 'other-platform'])->id;
        DB::table('category_props')->insert([
            ['id' => 5, 'name' => 'Banner Color', 'description' => 'note', 'value' => 'red'],
            ['id' => 6, 'name' => 'Banner Color', 'description' => '', 'value' => 'blue'],
            ['id' => 7, 'name' => 'flag', 'description' => '', 'value' => ''],
        ]);
        $give = fn (int $category, int $prop, int $platform) => DB::table('category_category_props')->insert([
            'category_id' => $category, 'category_prop_id' => $prop, 'site_id' => 1, 'platform_id' => $platform]);
        // Not every category on every platform, one row twice, and two properties of one name on one category.
        $give($first, 5, $this->platform);
        $give($first, 5, $this->platform);
        $give($second, 5, $mobile);
        $give($second, 6, $mobile);
        $give($first, 7, $this->platform);
        $rows = fn () => [DB::table('category_props')->orderBy('id')->get()->map(fn ($row) => [$row->id, $row->name, $row->value, $row->description])->all(),
            DB::table('category_category_props')->orderBy('id')->whereNull('deleted_at')->get()->map(fn ($row) => [$row->id, $row->category_id, $row->category_prop_id, $row->platform_id])->all()];
        $before = $rows();

        foreach ($this->migrations() as $migration) {
            $migration->up();
        }
        $this->assertEquals($before, $rows());
        $this->assertTrue(Schema::hasTable('category_prop_langs'));

        $iso = Lang::find(htcms_get_language_id_for_admin())->iso_code;
        $this->assertSame(['Banner Color' => 'red', 'flag' => ''], $this->loadData($iso)['meta']['category']['categoryProps']);

        // Saving from the admin without changing anything changes nothing.
        $this->actingAs($this->admin, 'web')->get($this->url())->assertOk()->assertSee('Banner Color');
        foreach (CategoryProp::orderBy('id')->get() as $prop) {
            $this->actingAs($this->admin, 'web')->get($this->url('/edit/'.$prop->id))->assertOk();
            $used = $prop->assignments()->get();
            $this->save(['actionPerformed' => 'edit', 'id' => $prop->id, 'name' => $prop->name, 'value' => $prop->value ?: null,
                'description' => $prop->description ?: null, 'convert_camelcase' => 0,
                'category_id' => $used->pluck('category_id')->unique()->values()->all(),
                'platform_id' => $used->pluck('platform_id')->unique()->values()->all()])->assertOk();
        }
        $this->assertEquals($before, $rows());

        // Going back a version doesn't drop the data either.
        foreach (array_reverse($this->migrations()) as $migration) {
            $migration->down();
        }
        $this->assertEquals($before, $rows());
        $this->assertFalse(Schema::hasTable('category_prop_langs'));
    }

    public function test_a_rollback_drops_the_tables_when_they_are_empty(): void
    {
        foreach (array_reverse($this->migrations()) as $migration) {
            $migration->down();
        }
        $this->assertFalse(Schema::hasTable('category_category_props') || Schema::hasTable('category_props'));
    }

    public function test_a_website_page_passes_them_to_views_and_scripts(): void
    {
        CategoryProp::create(['name' => 'bannerColor', 'value' => 'very-red'])->assignTo(1, [$this->categories[0]], [$this->platform]);
        $site = Site::find(1);
        $site->update(['platform_id' => $this->platform, 'category_id' => $this->categories[0], 'domain' => 'localhost']);
        Cache::flush();

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertSame(1, preg_match('/_siteProps_ = (\{.*\});/', $html, $found));
        $this->assertSame(['bannerColor' => 'very-red'], json_decode($found[1], true)['categoryProps']);
        $this->assertSame('very-red', htcms_get_category_prop('bannerColor'));
        $this->assertSame(['bannerColor' => 'very-red'], htcms_get_site_props()['categoryProps']);
        $this->assertSame(['very-red'], array_column(htcms_get_config_data('categoryProps'), 'value'));

        // The page data of an external API that is older than 3.1.6 has none.
        app('HashtagCmsInfoLoader')->setCategoryData(array_diff_key(htcms_get_category_info(), ['categoryProps' => 0]));
        $this->assertSame([], htcms_get_site_props()['categoryProps']);
    }

    public function test_theme_views_read_a_property_of_the_pages_category(): void
    {
        $this->assertSame('fallback', htcms_get_category_prop('bannerColor', 'fallback'));

        app('HashtagCmsInfoLoader')->setCategoryData(['id' => 1, 'categoryProps' => ['bannerColor' => 'red', 'untranslated' => null]]);
        $this->assertSame('red', htcms_get_category_prop('bannerColor', 'fallback'));
        $this->assertSame('fallback', htcms_get_category_prop('untranslated', 'fallback'));
        $this->assertNull(htcms_get_category_prop('missing'));

        // Data from an external API that is older than 3.1.6 has no categoryProps.
        app('HashtagCmsInfoLoader')->setCategoryData(['id' => 1]);
        $this->assertSame('fallback', htcms_get_category_prop('bannerColor', 'fallback'));
    }
}
