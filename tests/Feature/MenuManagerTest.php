<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Policies\AdminAccess;
use HashtagCms\Core\Scopes\SiteScope;
use HashtagCms\Events\CmsDataChanged;
use HashtagCms\Models\CmsModule;
use HashtagCms\Models\Lang;
use HashtagCms\Models\MenuManager;
use HashtagCms\Models\Module;
use HashtagCms\Models\Platform;
use HashtagCms\Models\Role;
use HashtagCms\Models\Site;
use HashtagCms\Testing\TestCase;
use HashtagCms\User as AuthUser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** Menu Manager: the admin list, form and sort page, and the menus on the website. */
class MenuManagerTest extends TestCase
{
    private AuthUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth.providers.users.model' => AuthUser::class]);
        $this->artisan('migrate', ['--force' => true]);
        $this->seedCmsDataIfEmpty();
        $this->withoutMiddleware([
            \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
        ]);
        DB::beginTransaction();

        $this->installSite(['site_domain' => 'localhost', 'site_context' => 'web']);
        AuthUser::whereKey(1)->update(['user_type' => 'Staff']); // an earlier test may have left user 1 a visitor
        DB::table('categories')->where('id', 1)->update(['publish_status' => 1]); // or the home page unpublished
        $this->admin = AuthUser::find(1);
        $this->admin->roles()->syncWithoutDetaching([Role::where('name', 'super-admin')->firstOrFail()->id]);
        AdminAccess::flush();
        $this->admin->refresh();
        htcms_set_siteId_for_admin(1);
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
        return '/'.trim(config('hashtagcmsadmin.cmsInfo.base_path'), '/').'/menumanager'.$path;
    }

    private function save(array $values)
    {
        return $this->actingAs($this->admin, 'web')->postJson($this->url('/store'), $values + [
            'actionPerformed' => 'add', 'id' => 0, 'name' => 'Item', 'menu_group' => 'header', 'parent_id' => null,
            'link_rewrite' => null, 'publish_status' => 1,
        ]);
    }

    /** Adds an item through the form. */
    private function item(string $name, ?string $link = null, ?MenuManager $parent = null, array $values = []): MenuManager
    {
        $this->save($values + ['name' => $name, 'link_rewrite' => $link, 'parent_id' => $parent?->id])->assertOk();

        return MenuManager::with('lang')->orderByDesc('id')->firstOrFail();
    }

    private function edit(MenuManager $item, array $values)
    {
        return $this->save($values + ['actionPerformed' => 'edit', 'id' => $item->id, 'name' => $item->lang->name,
            'menu_group' => $item->menu_group, 'parent_id' => $item->parent_id, 'link_rewrite' => $item->link_rewrite]);
    }

    private function names(string $group = 'header'): array
    {
        return array_column(MenuManager::tree($group, 1, (int) htcms_get_language_id_for_admin()), 'name');
    }

    public function test_add_edit_list_and_search(): void
    {
        $products = $this->item('Products');
        $builder = $this->item('Website builder', '/products/website', $products, ['menu_group' => 'ignored']);
        $this->assertSame('header', $builder->menu_group); // the section's menu
        $this->assertSame([1, 1], [(int) $products->position, (int) $builder->position]);
        $this->assertSame(2, (int) $this->item('Blog', '/blog')->position);

        $this->actingAs($this->admin, 'web')->get($this->url())->assertOk()->assertSee('Website builder');
        $query = http_build_query(['q' => json_encode(['q' => 'builder', 'f' => 'lang.name', 'o' => '%like%'])]);
        $this->actingAs($this->admin, 'web')->get($this->url('/search?'.$query))->assertOk()->assertSee('Website builder')->assertDontSee('\/blog');
        $query = http_build_query(['q' => json_encode(['q' => 'Products', 'f' => 'section.name', 'o' => '='])]);
        $list = $this->actingAs($this->admin, 'web')->get($this->url('/search?asJson=true&'.$query))->assertOk()->json('paginator.data');
        $this->assertSame([['Website builder', 'Products']], array_map(fn ($row) => [$row['lang']['name'], $row['section']['name']], $list));
        $this->actingAs($this->admin, 'web')->get($this->url('/create'))->assertOk()->assertSee('header: Products');
        $this->actingAs($this->admin, 'web')->get($this->url('/edit/'.$builder->id))->assertOk()
            ->assertSee('/products/website')->assertSee("<option selected='selected' value='{$products->id}'>", false);

        $this->edit($builder, ['name' => 'Site builder', 'link_rewrite' => '/builder'])->assertOk();
        $this->assertSame(['Site builder', '/builder'], [$builder->fresh()->lang->name, $builder->fresh()->link_rewrite]);
    }

    public function test_what_the_form_refuses(): void
    {
        $products = $this->item('Products');
        $child = $this->item('Child', '/child', $products);

        $this->save(['name' => ''])->assertJsonValidationErrorFor('name');
        $this->save(['menu_group' => ''])->assertJsonValidationErrorFor('menu_group');
        $this->save(['menu_group' => 'my menu'])->assertJsonValidationErrorFor('menu_group');
        foreach (['blog', 'javascript:alert(1)', '//evil.test'] as $link) {
            $this->save(['link_rewrite' => $link])->assertJsonValidationErrorFor('link_rewrite');
        }
        $this->save(['parent_id' => $products->id])->assertJsonValidationErrorFor('link_rewrite');
        $this->save(['parent_id' => $child->id, 'link_rewrite' => '/x'])->assertJsonValidationErrorFor('parent_id'); // two levels
        $this->edit($products, ['parent_id' => $products->id, 'link_rewrite' => '/x'])->assertJsonValidationErrorFor('parent_id');
        $blog = $this->item('Blog', '/blog');
        $this->edit($products, ['parent_id' => $blog->id, 'link_rewrite' => '/x'])->assertJsonValidationErrorFor('parent_id'); // still has a child
        $this->assertSame(3, MenuManager::count());
    }

    public function test_a_section_takes_its_items_to_another_menu(): void
    {
        $products = $this->item('Products');
        $this->item('Child', '/child', $products);
        $this->edit($products, ['menu_group' => 'footer'])->assertOk();

        $this->assertSame([], $this->names());
        $this->assertSame(['Child'], array_column(MenuManager::tree('footer', 1, (int) htcms_get_language_id_for_admin())[0]['child'], 'name'));
    }

    public function test_delete_and_publish(): void
    {
        $products = $this->item('Products');
        $child = $this->item('Child', '/child', $products);
        $destroy = fn (MenuManager $item) => $this->actingAs($this->admin, 'web')->deleteJson($this->url('/destroy/'.$item->id))->json();

        $this->assertStringContainsString('still has items inside it', $destroy($products)['message']['message']);
        $this->actingAs($this->admin, 'web')->postJson($this->url('/publish/'.$products->id.'/1'))->assertOk();
        $this->assertSame([], $this->names());
        $this->assertEquals(1, $destroy($child)['success']);
        $this->assertEquals(1, $destroy($products)['success']);
        $this->assertSame(0, MenuManager::count());
    }

    public function test_sort(): void
    {
        $home = $this->item('Home', '/');
        $blog = $this->item('Blog', '/blog');
        $this->item('Terms', '/terms', null, ['menu_group' => 'footer']);

        $this->actingAs($this->admin, 'web')->get($this->url('/sort'))->assertOk()->assertSee('Terms');
        $this->actingAs($this->admin, 'web')->get($this->url('/sort/header'))->assertOk()->assertSee('Blog')->assertDontSee('Terms');

        $this->actingAs($this->admin, 'web')->postJson($this->url('/updateIndex'), ['data' => [
            ['id' => $blog->id, 'position' => 1], ['id' => $home->id, 'position' => 2],
        ]])->assertOk()->assertJson(['isSaved' => true]);
        $this->assertSame(['Blog', 'Home'], $this->names());

        // An edit keeps the place, a new item goes last, and so does one that comes from another menu.
        $this->edit($blog->refresh(), ['name' => 'News', 'position' => 9])->assertOk();
        $about = $this->item('About', '/about');
        $this->edit(MenuManager::where('menu_group', 'footer')->firstOrFail(), ['menu_group' => 'header'])->assertOk();
        $this->assertSame(['News', 'Home', 'About', 'Terms'], $this->names());
        $this->assertSame(3, (int) $about->position);
        $this->get($this->url('/edit/'.$about->id))->assertOk()->assertDontSee('name="position"', false)->assertDontSee("name='position'", false);
    }

    public function test_another_sites_items_are_out_of_reach(): void
    {
        $first = Site::find(1);
        $other = Site::create(['name' => 'Other', 'context' => 'other-menu', 'domain' => 'other-menu.test',
            'category_id' => $first->category_id, 'theme_id' => $first->theme_id, 'platform_id' => $first->platform_id,
            'lang_id' => $first->lang_id, 'country_id' => $first->country_id, 'currency_id' => $first->currency_id]);
        $theirs = MenuManager::create(['site_id' => $other->id, 'menu_group' => 'header', 'link_rewrite' => '/theirs', 'position' => 5]);
        $theirs->translate((int) $first->lang_id, 'Theirs');

        $this->actingAs($this->admin, 'web')->get($this->url())->assertOk()->assertDontSee('Theirs');
        $this->actingAs($this->admin, 'web')->get($this->url('/edit/'.$theirs->id))->assertNotFound();
        $this->edit($theirs->load('lang'), ['name' => 'Mine'])->assertNotFound();
        $this->save(['parent_id' => $theirs->id, 'link_rewrite' => '/x'])->assertJsonValidationErrorFor('parent_id');
        $this->actingAs($this->admin, 'web')->deleteJson($this->url('/destroy/'.$theirs->id));
        $this->actingAs($this->admin, 'web')->postJson($this->url('/updateIndex'), ['data' => [['id' => $theirs->id, 'position' => 1]]]);
        $row = MenuManager::withoutGlobalScope(SiteScope::class)->findOrFail($theirs->id);
        $this->assertSame(['Theirs', 5], [$row->nameIn((int) $first->lang_id), (int) $row->position]);
    }

    public function test_names_per_language(): void
    {
        $first = (int) htcms_get_language_id_for_admin();
        $second = (int) Lang::create(['name' => 'French', 'iso_code' => 'fr', 'language_code' => 'fr-FR', 'date_format_lite' => 'd-m-Y', 'date_format_full' => 'd-m-Y H:i:s', 'is_rtl' => 0])->id;
        $before = $this->item('Before', '/before'); // added when the site had one language
        Site::find(1)->language()->sync([$first, $second]);
        $home = $this->item('Home', '/');
        $this->assertSame('Home', $home->nameIn($second)); // a new item starts with the same name in every language

        $home->translate($second, 'Accueil');
        $names = fn (int $lang) => array_column(MenuManager::tree('header', 1, $lang, $first), 'name');
        $this->assertSame(['Before', 'Home'], $names($first));
        $this->assertSame(['Before', 'Accueil'], $names($second)); // not translated: the default language
        $before->translate($second, 'Avant');
        $this->assertSame(['Avant', 'Accueil'], $names($second));
    }

    /** The header of the home page. */
    private function nav(): string
    {
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertSame(1, preg_match('#<nav.*?</nav>#s', $html, $match));

        return $match[0];
    }

    public function test_every_field_is_saved_and_shown_on_the_form(): void
    {
        Storage::fake(config('filesystems.default'));
        $values = ['page' => 'home', 'menu_category' => 'Main', 'mobile_action' => 'open:home', 'icons_css' => 'fa fa-home',
            'target_version' => '2.4', 'menu_type' => 'module', 'module_alias' => 'MODULE_X', 'module_tag' => 'x-tag', 'login_required' => 1];
        $platform = (int) Site::getSupportedPlatforms()->first()->id;
        $item = $this->item('Home', '/', null, $values + ['platform_id' => $platform]);

        $this->assertEquals($values, array_intersect_key($item->getAttributes(), $values));
        $this->assertTrue($item->platform->is(Platform::find($platform)));
        $form = $this->actingAs($this->admin, 'web')->get($this->url('/edit/'.$item->id))->assertOk()
            ->assertSee("<option selected='selected' value='{$platform}'>", false)
            ->assertSee("<option selected='selected' value='module'>", false);
        foreach (['home', 'Main', 'open:home', 'fa fa-home', '2.4', 'MODULE_X', 'x-tag'] as $text) {
            $form->assertSee($text);
        }

        // A form with the fields empty clears them
        $this->edit($item, [])->assertOk();
        $item->refresh();
        $this->assertSame(['link', null, null, 0], [$item->menu_type, $item->page, $item->icons_css, (int) $item->login_required]);
        $this->assertNull($item->platform_id);
    }

    public function test_images(): void
    {
        $this->save(['icon' => UploadedFile::fake()->create('icon.svg', 1, 'image/svg+xml')])->assertJsonValidationErrorFor('icon');
        $png = fn () => UploadedFile::fake()->createWithContent('new.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        Storage::fake(config('filesystems.default'));
        Storage::fake('public');
        $item = $this->item('Offers', '/offers', null, ['icon' => $png(), 'link_tag_image' => $png()]);
        $this->assertStringEndsWith('.png', $item->icon);
        $this->assertStringEndsWith('.png', $item->link_tag_image);
        $this->assertStringContainsString(htcms_get_media($item->icon), $this->nav());

        $this->edit($item, ['icon_deleted' => $item->icon, 'link_tag_image_deleted' => '0'])->assertOk();
        $this->assertNull($item->fresh()->icon);
        $this->assertSame($item->link_tag_image, $item->fresh()->link_tag_image); // kept
    }

    public function test_what_the_new_fields_refuse(): void
    {
        $this->save(['menu_type' => 'other'])->assertJsonValidationErrorFor('menu_type');
        $this->save(['menu_type' => 'module'])->assertJsonValidationErrorFor('module_alias');
        $unused = Platform::create(['name' => 'Kiosk', 'link_rewrite' => 'kiosk']);
        $this->save(['platform_id' => $unused->id])->assertJsonValidationErrorFor('platform_id'); // not a platform of the site
        $products = $this->item('Products');
        $this->item('Tagged', null, $products, ['menu_type' => 'module', 'module_tag' => 'tag']); // needs no path
        $this->assertSame(2, MenuManager::count());
    }

    public function test_page_platform_and_login_decide_who_sees_an_item(): void
    {
        $unused = Platform::create(['name' => 'Kiosk', 'link_rewrite' => 'kiosk']);
        $this->item('Everywhere', '/every');
        $this->item('Blog only', '/blog-only', null, ['page' => 'blog']);
        $this->item('Members', '/members', null, ['login_required' => 1]);
        $this->item('Kiosk', '/kiosk')->update(['platform_id' => $unused->id]);
        $this->item('This platform', '/this')->update(['platform_id' => Site::find(1)->platform_id]);

        $this->app['auth']->forgetGuards();
        $nav = $this->nav();
        $this->assertStringContainsString('Everywhere', $nav);
        $this->assertStringNotContainsString('Members', $nav);
        $this->assertStringNotContainsString('Kiosk', $nav);
        $this->assertSame(['Everywhere', 'Blog only', 'This platform'], array_column(htcms_get_menu('header'), 'name'));
        $this->assertSame(['Everywhere', 'This platform'], array_column(htcms_get_menu('header', 'home'), 'name'));

        $this->actingAs($this->admin, 'web');
        $this->assertStringContainsString('Members', $this->nav());
    }

    public function test_a_module_item_shows_its_module(): void
    {
        $module = Module::withoutGlobalScopes()->where('site_id', 1)->where('data_type', 'Static')->firstOrFail();
        DB::table('static_module_content_langs')
            ->whereIn('static_module_content_id', DB::table('static_module_contents')->where('alias', $module->data_handler)->pluck('id'))
            ->update(['content' => '<b>From the module</b>']);
        $this->item('Offers', null, null, ['menu_type' => 'module', 'module_alias' => $module->alias, 'icons_css' => 'fa fa-gift']);
        $this->item('Gone', null, null, ['menu_type' => 'module', 'module_alias' => 'NO_SUCH_MODULE']);
        $products = $this->item('Products');
        $this->item('Inside', null, $products, ['menu_type' => 'module', 'module_alias' => $module->alias]);

        $nav = $this->nav();
        $this->assertSame(2, substr_count($nav, '<b>From the module</b>'), $nav);
        $this->assertStringContainsString('fa fa-gift', $nav);
        $this->assertStringNotContainsString('Gone', $nav); // nothing to open or link to
        $this->assertSame('', htcms_get_module_html('NO_SUCH_MODULE'));
    }

    public function test_the_migration_keeps_columns_that_hold_data(): void
    {
        $this->item('Home', '/', null, ['page' => 'home']);
        $migration = require __DIR__.'/../../database/migrations/2026_12_29_000000_add_fields_to_menu_managers_table.php';
        $migration->up(); // everything is there already
        $this->assertSame('home', MenuManager::firstOrFail()->page);

        // The platform is a link to the platforms table, with that table's type of id.
        $type = fn (string $table, string $name) => collect(Schema::getColumns($table))->firstWhere('name', $name)['type'];
        $this->assertSame($type('platforms', 'id'), $type('menu_managers', 'platform_id'));
        $keys = collect(Schema::getForeignKeys('menu_managers'))->where('columns', ['platform_id']);
        $this->assertSame(['platforms'], $keys->pluck('foreign_table')->all());
    }

    public function test_download_when_the_first_item_has_no_section(): void
    {
        $products = $this->item('Products');
        $this->item('Builder', '/builder', $products);

        ob_start();
        try {
            $this->actingAs($this->admin, 'web')->get($this->url('/download'))->assertOk();
        } finally {
            $csv = (string) ob_get_clean();
        }
        $rows = array_map(fn ($line) => str_getcsv($line, ',', '"', ''), explode("\n", trim($csv)));
        $section = array_search('section.name', $rows[0], true);
        $this->assertNotFalse($section, $csv);
        $this->assertSame(['', 'Products'], [$rows[1][$section], $rows[2][$section]]);
    }

    public function test_the_change_event_of_an_edit_has_the_site_and_the_name(): void
    {
        $home = $this->item('Home', '/');
        DB::commit(); // events wait for the commit; the item is removed below
        $events = [];
        Event::listen(CmsDataChanged::class, function (CmsDataChanged $event) use (&$events) {
            $events[] = $event;
        });
        try {
            $this->edit($home, ['name' => 'Start'])->assertOk();
        } finally {
            MenuManager::withoutGlobalScopes()->whereKey($home->id)->forceDelete();
        }

        $this->assertCount(1, $events);
        $this->assertSame([1, 'Start'], [$events[0]->siteId, $events[0]->data['lang']['name']]);
    }

    public function test_a_read_only_user_can_look_but_not_change(): void
    {
        $item = $this->item('Home', '/');
        $reader = AuthUser::create(['name' => 'Reader', 'email' => 'reader-menu@test.com', 'password' => bcrypt('password'), 'user_type' => 'Staff']);
        $reader->roles()->attach(Role::where('name', 'editor')->firstOrFail());
        $reader->sites()->attach(1);
        DB::table('cms_permissions')->insert([
            'module_id' => CmsModule::getInfoByName('menumanager')->id, 'user_id' => $reader->id, 'readonly' => 1,
        ]);
        $this->app['auth']->forgetGuards();
        $this->admin = $reader->refresh();

        $this->actingAs($reader, 'web')->withSession(['site_id' => 1])->get($this->url())->assertOk()->assertSee('Home');
        $this->edit($item, ['name' => 'Hacked']);
        $this->actingAs($reader, 'web')->postJson($this->url('/updateIndex'), ['data' => [['id' => $item->id, 'position' => 9]]]);
        $this->actingAs($reader, 'web')->deleteJson($this->url('/destroy/'.$item->id));
        $item = MenuManager::with('lang')->findOrFail($item->id);
        $this->assertSame(['Home', 1], [$item->lang->name, (int) $item->position]);
    }

    public function test_the_website_shows_the_menus_and_the_categories_without_one(): void
    {
        $nav = function (): string {
            $html = $this->get('/')->assertOk()->getContent();
            $this->assertSame(1, preg_match('#<nav.*?</nav>#s', $html, $match));

            return $match[0];
        };
        $categories = $nav();
        $this->assertStringContainsString('/blog', $categories);

        $products = $this->item('Products <b>');
        $this->item('Builder', '/products/website', $products);
        $this->item('Docs', 'https://docs.example.com');
        $this->item('Empty dropdown');
        $this->item('Hidden', '/hidden', null, ['publish_status' => 0]);
        $this->item('Our terms', '/terms', null, ['menu_group' => 'footer']);

        $menu = $nav();
        foreach (['Products &lt;b&gt;', 'href="http://localhost/products/website"', 'href="https://docs.example.com"'] as $text) {
            $this->assertStringContainsString($text, $menu);
        }
        foreach (['Empty dropdown', 'Hidden', '/blog'] as $text) {
            $this->assertStringNotContainsString($text, $menu);
        }
        $this->get('/')->assertSee('Our terms');
    }

    public function test_the_menu_item_on_new_and_existing_installs(): void
    {
        $layout = CmsModule::getInfoByName('layout');
        $this->assertSame($layout->id, (int) CmsModule::getInfoByName('menumanager')->parent_id);

        $migration = require __DIR__.'/../../database/migrations/2026_12_28_000000_add_menu_manager_cms_module.php';
        $migration->down();
        $this->assertNull(CmsModule::getInfoByName('menumanager'));

        $migration->up();
        $migration->up();
        $rows = CmsModule::where('controller_name', 'menumanager')->get();
        $this->assertCount(1, $rows);
        $this->assertSame([$layout->id, 'HashtagCMS'], [(int) $rows[0]->parent_id, $rows[0]->menu_group]);

        // A site with its own row keeps it as it is, also when the migration is rolled back
        $rows[0]->update(['name' => 'Our menus', 'sub_title' => 'Ours', 'parent_id' => 0]);
        $migration->up();
        $migration->down();
        $this->assertSame([['Our menus', 0]], CmsModule::where('controller_name', 'menumanager')->get()->map(fn ($row) => [$row->name, (int) $row->parent_id])->all());
    }
}
