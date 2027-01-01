<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Policies\AdminAccess;
use HashtagCms\Core\Scopes\SiteScope;
use HashtagCms\Models\Category;
use HashtagCms\Models\CategoryCategoryProp;
use HashtagCms\Models\CategoryProp;
use HashtagCms\Models\CmsModule;
use HashtagCms\Models\Platform;
use HashtagCms\Models\Role;
use HashtagCms\Models\Site;
use HashtagCms\Testing\TestCase;
use HashtagCms\User as AuthUser;
use Illuminate\Support\Facades\DB;

/** Category Property Mapping: which category has which property on which platform, one row each, for the current site. */
class CategoryPropertyMappingTest extends TestCase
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
        return '/'.trim(config('hashtagcmsadmin.cmsInfo.base_path'), '/').'/categorypropertymapping'.$path;
    }

    private function save(array $values)
    {
        return $this->actingAs($this->admin, 'web')->postJson($this->url('/store'), $values + [
            'actionPerformed' => 'add', 'id' => 0, 'category_id' => $this->categories[0], 'platform_id' => $this->platform]);
    }

    private function open(string $path = '')
    {
        return $this->actingAs($this->admin, 'web')->get($this->url($path));
    }

    private function otherSite(string $name): Site
    {
        $first = Site::find(1);

        return Site::create(['name' => $name, 'context' => $name, 'domain' => $name.'.test',
            'category_id' => $first->category_id, 'theme_id' => $first->theme_id, 'platform_id' => $first->platform_id,
            'lang_id' => $first->lang_id, 'country_id' => $first->country_id, 'currency_id' => $first->currency_id]);
    }

    public function test_add_list_edit_and_delete(): void
    {
        $red = CategoryProp::create(['name' => 'bannerColor', 'value' => 'very-red']);
        $size = CategoryProp::create(['name' => 'bannerSize', 'value' => 'big']);
        $this->open('/create')->assertOk()->assertSee('bannerColor = very-red');

        $this->save(['category_prop_id' => $red->id])->assertOk();
        $row = CategoryCategoryProp::where('category_prop_id', $red->id)->firstOrFail();
        $this->assertSame([$this->categories[0], 1, $this->platform], [(int) $row->category_id, (int) $row->site_id, (int) $row->platform_id]);

        $link = Category::find($this->categories[1])->link_rewrite;
        $this->save(['actionPerformed' => 'edit', 'id' => $row->id, 'category_prop_id' => $size->id, 'category_id' => $this->categories[1]])->assertOk();
        $this->assertSame([$size->id, $this->categories[1]], [(int) $row->refresh()->category_prop_id, (int) $row->category_id]);
        $this->open()->assertOk()->assertSee('bannerSize')->assertSee('big')->assertSee($link)->assertDontSee('very-red');
        $this->open('/edit/'.$row->id)->assertOk()->assertDontSee('<select', false)
            ->assertSee('bannerSize')->assertSee('big')->assertSee('/categoryproperty/edit/'.$size->id, false);

        $q = urlencode(json_encode(['q' => 'bannerS', 'o' => 'like%', 'f' => 'property.name']));
        $this->open('/search?q='.$q)->assertOk()->assertSee('bannerSize');

        $this->actingAs($this->admin, 'web')->deleteJson($this->url('/destroy/'.$row->id))->assertOk();
        $this->assertNull(CategoryCategoryProp::find($row->id));
        $this->assertNotNull(CategoryProp::find($size->id)); // only the mapping goes
    }

    public function test_bad_input_and_a_second_property_of_the_same_name_are_refused(): void
    {
        $red = CategoryProp::create(['name' => 'bannerColor', 'value' => 'red']);
        $blue = CategoryProp::create(['name' => 'bannerColor', 'value' => 'blue']);
        $this->save(['category_id' => null, 'platform_id' => null])->assertStatus(422)
            ->assertJsonValidationErrors(['category_id', 'category_prop_id', 'platform_id']);
        $this->save(['category_prop_id' => 999999])->assertStatus(422)->assertJsonValidationErrors('category_prop_id');

        $this->save(['category_prop_id' => $red->id])->assertOk();
        $this->save(['category_prop_id' => $red->id])->assertStatus(422)->assertJsonValidationErrors('category_prop_id');
        $this->save(['category_prop_id' => $blue->id])->assertStatus(422)->assertJsonValidationErrors('category_prop_id');
        $this->save(['category_prop_id' => $blue->id, 'category_id' => $this->categories[1]])->assertOk();

        // Older data may have both on one category: such a row can still be saved as it is.
        $row = CategoryCategoryProp::create(['category_id' => $this->categories[0], 'category_prop_id' => $blue->id, 'site_id' => 1, 'platform_id' => $this->platform]);
        $this->save(['actionPerformed' => 'edit', 'id' => $row->id, 'category_prop_id' => $blue->id])->assertOk();
    }

    public function test_map_properties_works_like_site_settings(): void
    {
        [$category, $second] = $this->categories;
        $red = CategoryProp::create(['name' => 'bannerColor', 'value' => 'very-red']);
        $blue = CategoryProp::create(['name' => 'bannerColor', 'value' => 'very-blue']);
        $size = CategoryProp::create(['name' => 'bannerSize', 'value' => 'big']);
        $send = fn (string $action, array $ids, $of = null) => $this->actingAs($this->admin, 'web')->postJson($this->url('/saveSettings'),
            ['key' => ($of ?? $category).'-'.$this->platform, 'ids' => $ids, 'site_id' => 1, 'action' => $action]);
        $has = fn (int $of) => CategoryCategoryProp::where('category_id', $of)->where('platform_id', $this->platform)
            ->whereIn('category_prop_id', [$red->id, $blue->id, $size->id])->orderBy('category_prop_id')->pluck('category_prop_id')->all();

        $this->open()->assertOk()->assertSee('categorypropertymapping\/settings');
        $this->open('/settings')->assertOk()->assertSee('very-blue');
        $page = $this->open("/settings/$category/$this->platform")->assertOk()->assertViewHas('allData', fn ($all) => count($all['data']) >= 3);
        $this->assertNotContains($red->id, $page->viewData('attached')->pluck('id'));

        $send('add', [$red->id, $size->id])->assertOk()->assertJson(['isSaved' => 1]);
        $send('add', [$red->id])->assertOk(); // again: no second row
        $this->assertSame([$red->id, $size->id], $has($category));
        $this->assertSame([], $has($second));
        $this->assertContains($red->id, $this->open("/settings/$category/$this->platform")->viewData('attached')->pluck('id'));

        // One property of a name: with the attached one, or two selected together. Nothing is added then.
        $send('add', [$blue->id])->assertStatus(422)->assertJsonFragment(['error' => true])->assertSee('bannerColor');
        $send('add', [$red->id, $blue->id, $size->id], $second)->assertStatus(422);
        $this->assertSame([], $has($second));

        $send('remove', [$red->id])->assertOk();
        $send('add', [$blue->id])->assertOk();
        $this->assertSame([$blue->id, $size->id], $has($category));
    }

    public function test_map_properties_refuses_bad_requests_and_other_sites(): void
    {
        $other = $this->otherSite('settings-other');
        $theirs = (int) Category::create(['site_id' => $other->id, 'link_rewrite' => 'theirs-only', 'publish_status' => 1, 'insert_by' => 1, 'update_by' => 1])->id;
        $prop = CategoryProp::create(['name' => 'bannerColor', 'value' => 'red']);
        $prop->assignTo($other->id, [$theirs], [$this->platform]);
        $send = fn (array $values) => $this->actingAs($this->admin, 'web')->postJson($this->url('/saveSettings'),
            $values + ['key' => $this->categories[0].'-'.$this->platform, 'ids' => [$prop->id], 'action' => 'add']);

        $this->open('/settings')->assertOk()->assertDontSee('theirs-only');
        $this->open("/settings/$theirs")->assertNotFound();
        $this->open('/settings/'.$this->categories[0].'/999999')->assertNotFound();
        foreach (['add', 'remove'] as $action) {
            $send(['key' => $theirs.'-'.$this->platform, 'action' => $action])->assertStatus(422);
        }
        $this->assertSame(1, CategoryCategoryProp::withoutGlobalScope(SiteScope::class)->where('site_id', $other->id)->count());

        foreach ([['key' => ''], ['key' => ['x']], ['key' => $this->categories[0]], ['key' => $this->categories[0].'-999999'], ['ids' => []], ['ids' => 'x'],
            ['ids' => [999999]], ['ids' => [[1]]], ['action' => 'drop'], ['action' => ['add']]] as $bad) {
            $send($bad)->assertStatus(422);
        }
        $this->open('/saveSettings')->assertStatus(405);

        // Without a role that may edit, nothing is saved.
        $this->admin->roles()->detach();
        AdminAccess::flush();
        $status = $this->actingAs($this->admin->fresh(), 'web')->postJson($this->url('/saveSettings'),
            ['key' => $this->categories[0].'-'.$this->platform, 'ids' => [$prop->id], 'action' => 'add'])->status();
        $this->assertContains($status, [401, 403]);
        $this->assertSame(0, CategoryCategoryProp::where('category_prop_id', $prop->id)->count());
    }

    public function test_back_goes_one_step_at_a_time_after_edit_property(): void
    {
        $prop = CategoryProp::create(['name' => 'bannerColor', 'value' => 'red']);
        $prop->assignTo(1, [$this->categories[0]], [$this->platform]);
        $id = CategoryCategoryProp::where('category_prop_id', $prop->id)->value('id');
        $list = url(htcms_admin_path('categorypropertymapping'));
        $view = url(htcms_admin_path('categorypropertymapping/edit/'.$id));
        $form = url(htcms_admin_path('categoryproperty/edit/'.$prop->id));
        $back = fn (string $url, string $from) => $this->actingAs($this->admin, 'web')->get($url, ['referer' => $from])->assertOk()->viewData('backURL');

        $this->assertSame(htcms_admin_path('categorypropertymapping'), $back($view, $form)); // opened without the list
        $this->assertSame($list.'?page=2&id='.$id, $back($view, $list.'?page=2'));
        $this->assertStringStartsWith($view, $toView = $back($form, $view));
        // Back from the form, or the page after saving it: the view still goes to the list, not to the form.
        $this->assertSame($list.'?page=2&id='.$id, $back($toView, $form));
        $this->assertSame($list.'?page=2&id='.$id, $back($toView, url(htcms_admin_path('categoryproperty/store'))));

        // A failed save keeps where the form was opened from.
        $this->actingAs($this->admin, 'web')->from($form)->post(htcms_admin_path('categoryproperty/store'),
            ['actionPerformed' => 'edit', 'id' => $prop->id, 'name' => '', 'backURL' => $toView])->assertRedirect($form);
        $this->actingAs($this->admin, 'web')->get($form, ['referer' => $form])->assertOk()->assertSee('data-back-url="'.e($toView).'"', false);
    }

    public function test_the_site_settings_tab_lists_copies_and_removes(): void
    {
        $other = $this->otherSite('tab-other');
        $link = Category::find($this->categories[0])->link_rewrite;
        foreach ([$link, 'theirs-only'] as $rewrite) {
            $theirs[] = (int) Category::create(['site_id' => $other->id, 'link_rewrite' => $rewrite, 'publish_status' => 1, 'insert_by' => 1, 'update_by' => 1])->id;
        }
        $red = CategoryProp::create(['name' => 'bannerColor', 'value' => 'very-red']);
        $red->assignTo($other->id, $theirs, [$this->platform]);
        $rows = fn (int $site) => CategoryCategoryProp::withoutGlobalScope(SiteScope::class)->where('site_id', $site)->where('category_prop_id', $red->id)->get();
        $admin = '/'.trim(config('hashtagcmsadmin.cmsInfo.base_path'), '/').'/site/';
        $post = fn (string $path, array $data) => $this->actingAs($this->admin, 'web')->postJson($admin.$path, $data);

        // The tab shows the site in the address, not the one the admin works on.
        $this->actingAs($this->admin, 'web')->get($admin.'settings/'.$other->id.'/categoryproperties')->assertOk()
            ->assertSee('Category Properties')->assertSee('theirs-only \/ ')->assertSee('bannerColor = very-red');
        $this->actingAs($this->admin, 'web')->get($admin.'settings/1/categoryproperties')->assertOk()->assertDontSee('very-red');

        $list = $this->actingAs($this->admin, 'web')->getJson($admin.'getBySite/'.$other->id.'/categoryproperties')->assertOk()->assertJsonCount(2)->json();
        $copy = ['fromSite' => ['site_id' => $other->id, 'data' => $list], 'toSite' => ['site_id' => 1], 'type' => 'categoryproperties'];
        // This site has only one of the two categories.
        $post('copySettings', $copy)->assertOk()->assertJson(['inserted' => true])->assertJsonCount(1, 'copied')->assertJsonCount(1, 'ignored');
        $this->assertSame([[$this->categories[0], $this->platform]], $rows(1)->map(fn ($row) => [(int) $row->category_id, (int) $row->platform_id])->all());
        $post('copySettings', $copy)->assertOk()->assertJson(['inserted' => false])->assertJsonCount(0, 'copied');
        $post('copySettings', ['fromSite' => ['site_id' => $other->id, 'data' => []]] + $copy)->assertOk()->assertJson(['inserted' => false]);

        // Remove takes only the site's own rows, and leaves the property.
        $mine = $rows(1)->first()->id;
        $post('removeSettings', ['site_id' => 1, 'type' => 'categoryproperties', 'ids' => [$mine, $list[0]['id']]])
            ->assertOk()->assertJsonCount(1, 'deleted')->assertJsonMissing(['id' => $list[0]['id']]);
        $this->assertCount(0, $rows(1));
        $this->assertCount(2, $rows($other->id));
        $this->assertNotNull(CategoryProp::find($red->id));
    }

    public function test_only_the_current_sites_mappings_are_reached(): void
    {
        $other = $this->otherSite('mapping-other');
        $category = (int) Category::create(['site_id' => $other->id, 'link_rewrite' => 'theirs-only', 'publish_status' => 1, 'insert_by' => 1, 'update_by' => 1])->id;
        $prop = CategoryProp::create(['name' => 'bannerColor', 'value' => 'red']);
        $prop->assignTo($other->id, [$category], [$this->platform]);
        $id = CategoryCategoryProp::withoutGlobalScope(SiteScope::class)->where('site_id', $other->id)->value('id');

        $this->open()->assertOk()->assertDontSee('theirs-only');
        $this->open('/edit/'.$id)->assertNotFound();
        $this->save(['actionPerformed' => 'edit', 'id' => $id, 'category_prop_id' => $prop->id])->assertStatus(422)->assertJsonValidationErrors('id');
        $this->save(['category_id' => $category, 'category_prop_id' => $prop->id])->assertStatus(422)->assertJsonValidationErrors('category_id');
        $this->actingAs($this->admin, 'web')->deleteJson($this->url('/destroy/'.$id));
        $this->assertNotNull(CategoryCategoryProp::withoutGlobalScope(SiteScope::class)->find($id));
    }

    public function test_a_deleted_propertys_mappings_go_with_it(): void
    {
        $prop = CategoryProp::create(['name' => 'gone', 'value' => 'x']);
        $prop->assignTo(1, $this->categories, [$this->platform]);
        $prop->delete();
        $this->assertSame(0, CategoryCategoryProp::where('category_prop_id', $prop->id)->count());

        // A table from before may still have one: it is listed, so that it can be deleted.
        $row = CategoryCategoryProp::create(['category_id' => $this->categories[0], 'category_prop_id' => $prop->id, 'site_id' => 1, 'platform_id' => $this->platform]);
        $this->open()->assertOk();
        $this->open('/edit/'.$row->id)->assertOk()->assertSee('Deleted property');
        $this->actingAs($this->admin, 'web')->deleteJson($this->url('/destroy/'.$row->id))->assertOk();
        $this->assertNull(CategoryCategoryProp::find($row->id));
    }

    public function test_the_menu_item_on_new_and_existing_installs(): void
    {
        $category = CmsModule::getInfoByName('category');
        $this->assertSame($category->id, (int) CmsModule::getInfoByName('categorypropertymapping')->parent_id);

        $migration = require __DIR__.'/../../database/migrations/2026_12_23_000004_add_category_property_mapping_cms_module.php';
        $migration->down();
        $this->assertNull(CmsModule::getInfoByName('categorypropertymapping'));
        $this->assertNotNull(CmsModule::getInfoByName('categoryproperty'));
        $migration->up();
        $migration->up();
        $this->assertSame([(int) $category->id], CmsModule::where('controller_name', 'categorypropertymapping')->pluck('parent_id')->map('intval')->all());
    }
}
