# Building on HashtagCMS

This page is for a developer who wants to build something on top of HashtagCMS: a product to sell, or a feature for
their own organisation. It lists the places where your code plugs in, then walks through one small package from an
empty folder to Packagist. Everything here works without changing HashtagCMS code.

The Java edition has the same page: `docs/22-building-on-hashtagcms.md` in
[hashtagcms-java](https://github.com/hashtagcms/hashtagcms-java).

## Before you start

You need a working install to develop against. The quickest is the starter kit:

```bash
composer create-project hashtagcms/create-app my-site
cd my-site
php artisan cms:install --admin-email=you@example.com
```

See [Installation](02-installation.md) for the other ways. Read [Key terms](00-index.md#key-terms) once: site, category,
theme, hook and module have a precise meaning here.

The examples need HashtagCMS 3.1.4 or later (`CmsDataChanged` arrived in 3.1.4; `HashtagCmsInstalled`,
`cms:packages-register` and `#[AdminAction]` in 3.1.3).

## Where your code plugs in

Pick the row that matches what you want to build. Most products use two or three of them.

| You want to | Use | Read |
|---|---|---|
| Show a new block on pages (a widget, a list, a banner) | A frontend **module**. Static, Query and Service modules need no code; a **Custom** module calls your PHP class | [Modules](10-modules.md), [Module Types](35-module-types.md), [Custom Modules](14-custom-modules.md) |
| Change how pages look | A **theme**: a skeleton with hook placeholders, plus one view per module | [Themes](11-themes.md) |
| Add a slot to a page | A **hook** (Admin > Layout > Hooks) and its placeholder in the theme | [Hooks & Events](15-hooks-events.md) |
| Add an admin screen to your own app | An `App\Http\Controllers\Admin\{Name}Controller` and a `cms_modules` row. Core's admin router finds it by name | [Backend Development](24-backend-dev.md), [Console Commands](22-console-commands.md) |
| Ship admin screens, tables and modules as one install | A **package** (Composer library with a Laravel service provider) | [Creating a Package](44-creating-a-package.md) |
| Add an action such as `export` that only some roles may use | A permission row, then `#[AdminAction('export')]` or `$this->can('export')` | [Adding Your Own Permission](47-adding-your-own-permission.md) |
| React when admin data changes (clear a CDN, sync a search index) | Listen to `CmsDataChanged`, or set a webhook | [Events and Webhooks](48-events-and-webhooks.md) |
| React to page rendering | `ModuleLoaded`, `PageLoaded`, `UserVisit` events | [Hooks & Events](15-hooks-events.md) |
| Add your admin menu items when the CMS is installed | Listen to `HashtagCmsInstalled` | [Install Order](46-install-order-and-package-migrations.md) |
| Build a frontend in another stack (React, a mobile app) | The headless API (`/api/hashtagcms/public/...`) | [API & Headless](13-api-headless.md), [API Reference](30-api-reference.md) |

Two first-party packages use these points and are good code to read:
[`hashtagcms/workflows`](https://github.com/hashtagcms/workflows) (admin screens, an API, a Playground page)
and [`hashtagcms/invoice`](https://github.com/hashtagcms/invoice) (admin screens, settings, PDF output).

### Things to know before you design

- **Your admin controllers need their own routes in a package.** Core's admin router only looks for controllers in
  `App\Http\Controllers\Admin` and `HashtagCms\Http\Controllers\Admin`. A package registers explicit routes for its
  own namespace ([Creating a Package, section 6](44-creating-a-package.md#6-admin-routes--self-owned-explicit-named)).
- **`#[AdminAction]` is checked by core's admin router only.** On a package's own routes, check inside the method with
  `$this->can('export')` or `$this->authorize('export')`. The CRUD actions you inherit from `BaseAdminController`
  (`index`, `edit`, `store`, `destroy`, `publish`, `search`) already check `read`, `edit`, `delete` and `publish`
  themselves, and the `cmsModuleInfo` middleware refuses users who were not granted the module.
- **A Custom module may call a class in any namespace**, as long as the class implements
  `HashtagCms\Core\Contracts\CustomModuleHandler`. Service discovery by Data Type name only looks in `App\Services`,
  so a package uses the Custom type.
- **Frontend module views live in the theme folder.** A module with View Name `notice-board` is rendered from
  `hashtagcms::fe.{theme directory}.notice-board`, which Laravel finds at
  `resources/views/vendor/hashtagcms/fe/{theme}/notice-board.blade.php`. A package publishes its module view there.
- **Modules belong to a site.** A frontend module is created in the site you are working on. To use it on another
  site, copy it in **Admin > Sites > Site Settings > Modules**. Hooks and themes are switched on per site in the
  same Site Settings tabs.

## Walkthrough: a "Notice board" package

We build `acme/notice-board`. When it is done:

- the admin has a **Notices** screen to add, edit and delete notices;
- any page can show the latest notices through a frontend module;
- a listener logs each change to a notice;
- it installs with `composer require` and one command, and is published on Packagist.

Names used below (change `acme` and `notice-board` to your own):

| What | Value |
|---|---|
| Composer name | `acme/notice-board` |
| PHP namespace | `Acme\NoticeBoard` |
| View namespace and `cms_modules.package` | `notice-board` (they must be equal) |
| Admin module (`cms_modules.controller_name`) | `notice-board/notices` |
| Admin URL | `/admin/notice-board/notices` |
| Table | `notices` |

### Step 1: create the package

Make the folder next to your dev site, not inside it:

```
notice-board/
├── composer.json
├── routes/web.php
├── resources/views/
│   ├── notices/addedit.blade.php        # admin form
│   └── modules/notice-board.blade.php   # frontend module view (published into the theme)
└── src/
    ├── NoticeBoardServiceProvider.php
    ├── Database/Migrations/2026_12_18_000000_create_notices_table.php
    ├── Models/Notice.php
    ├── Http/Controllers/Admin/NoticeController.php
    ├── Modules/NoticeHandler.php
    └── Support/ModuleInstaller.php
```

`composer.json`:

```json
{
    "name": "acme/notice-board",
    "description": "A notice board for HashtagCMS",
    "type": "library",
    "license": "MIT",
    "require": {
        "php": "^8.3",
        "hashtagcms/hashtagcms": "^3.1.4"
    },
    "autoload": {
        "psr-4": { "Acme\\NoticeBoard\\": "src/" }
    },
    "extra": {
        "laravel": {
            "providers": ["Acme\\NoticeBoard\\NoticeBoardServiceProvider"]
        }
    }
}
```

Pick your own licence; it does not have to be MIT (see [Selling it or keeping it private](#selling-it-or-keeping-it-private)).

To work on it from your dev site, add a Composer path repository there and require it:

```bash
cd my-site
composer config repositories.notice-board path ../notice-board
composer require acme/notice-board:@dev
```

### Step 2: the table and the model

Migrations create schema only. Rows that need the seeded CMS (menu items, permissions) go in step 5.

```php
// src/Database/Migrations/2026_12_18_000000_create_notices_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notices', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('body')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notices');
    }
};
```

```php
// src/Models/Notice.php
namespace Acme\NoticeBoard\Models;

use HashtagCms\Models\AdminBaseModel;

class Notice extends AdminBaseModel
{
    protected $table = 'notices';
    protected $guarded = [];
}
```

**Shortcut with the generators.** In your dev site, after running the migration, the generators read the live table
and write a starting point into the *app*: `php artisan cms:model Notice`, `php artisan cms:controller Notice`
(it asks for the list fields and the model) and `php artisan cms:validator Notice`, or `php artisan cms:module` for
all of them through a wizard. They write `App\...` classes and a form view under
`resources/views/vendor/hashtagcms/be/...`. Move what you keep into the package, change the namespace to
`Acme\NoticeBoard\...`, and delete the copies from the app. See [Console Commands](22-console-commands.md).

### Step 3: the admin controller and its routes

```php
// src/Http/Controllers/Admin/NoticeController.php
namespace Acme\NoticeBoard\Http\Controllers\Admin;

use Acme\NoticeBoard\Models\Notice;
use HashtagCms\Core\Helpers\Message;
use HashtagCms\Http\Controllers\Admin\BaseAdminController;
use Illuminate\Http\Request;

class NoticeController extends BaseAdminController
{
    protected $dataFields = ['id', 'title', 'updated_at'];   // listing columns
    protected $dataSource = Notice::class;
    protected $actionFields = ['edit', 'delete'];

    public function store(Request $request)
    {
        if (! $this->checkPolicy('edit')) {
            return htcms_admin_view('common.error', Message::getWriteError());
        }

        $request->validate([
            'title' => 'required|max:255|string',
            'body' => 'nullable|string',
        ]);

        $data = $request->all();
        $isEdit = ($data['actionPerformed'] ?? '') === 'edit';

        $saveData = [
            'title' => $data['title'],
            'body' => $data['body'] ?? null,
            'updated_at' => htcms_get_current_date(),
        ];
        if (! $isEdit) {
            $saveData['created_at'] = htcms_get_current_date();
        }

        // saveData() checks the policy again, saves, and fires CmsDataChanged after the commit.
        $saved = $this->saveData(['model' => $this->dataSource, 'data' => $saveData], $isEdit ? $data['id'] : null);

        return htcms_admin_view('common.saveinfo', [
            'id' => $saved['id'],
            'saveData' => $data,
            'backURL' => $data['backURL'] ?? null,
            'isSaved' => $saved['isSaved'],
        ]);
    }
}
```

The admin UI builds its links as `{admin}/{controller_name}/{action}/{id}`, so the routes follow that shape:

```php
// routes/web.php
use Acme\NoticeBoard\Http\Controllers\Admin\NoticeController;
use Illuminate\Support\Facades\Route;

$admin = trim(config('hashtagcmsadmin.cmsInfo.base_path', 'admin'), '/');

Route::prefix($admin . '/notice-board')
    ->middleware(['web', 'auth:sanctum', 'cmsModuleInfo', 'cmsInterceptor'])
    ->name('notice-board.')
    ->group(function () {
        Route::controller(NoticeController::class)->prefix('notices')->name('notices.')->group(function () {
            Route::match(['get', 'post'], '/', 'index')->name('index');
            Route::match(['get', 'post'], 'search', 'search')->name('search');
            Route::match(['get', 'post'], 'create', 'create')->name('create');
            Route::match(['get', 'post'], 'edit/{id?}/{param1?}', 'edit')->name('edit');
            Route::post('store', 'store')->name('store');
            Route::match(['get', 'post', 'delete'], 'destroy/{id}', 'destroy')->name('destroy');
        });
    });
```

`cmsModuleInfo` loads the module's `cms_modules` row into `request()->module_info` and refuses a user who was not
granted it; the CRUD actions and the views need that row.

### Step 4: the admin form

The listing needs no view: with no `list_view_name`, core falls back to its generic listing. The form is
`resources/views/notices/addedit.blade.php`, found as `notice-board::notices.addedit` because the module row says
`edit_view_name = notices/addedit` and `package = notice-board`. Start from core's
`resources/views/be/modern/zone/addedit.blade.php` (one text field) or from the form `cms:controller` wrote, and give it
a `title` input and a `body` textarea. The parts the base controller relies on:

```blade
@extends(htcms_admin_config('theme').'.index')

@section('content')
    @php
        $id = 0; $title = old('title', ''); $body = old('body', '');
        if (isset($results)) { extract($results); }
    @endphp

    <form action="{{ htcms_get_save_path(request()->module_info->controller_name) }}" method="post" id="addEditForm">
        {{ csrf_field() }}
        {!! FormHelper::input('hidden', 'id', $id) !!}
        {!! FormHelper::input('hidden', 'backURL', $backURL) !!}
        {!! FormHelper::input('hidden', 'actionPerformed', $actionPerformed) !!}

        {!! FormHelper::label('title', 'Title') !!}
        {!! FormHelper::input('text', 'title', $title, ['class' => 'form-control', 'required' => 'required']) !!}

        <label for="body">Body</label>
        <textarea name="body" id="body" class="form-control">{{ $body }}</textarea>

        <button type="submit" name="submit">Save</button>
    </form>

    @include(htcms_admin_get_view_path('common.validationerror-js'))
@endsection
```

`htcms_get_save_path()` posts to `/admin/notice-board/notices/store`. The admin's Tailwind build only has the classes
core uses, so copy class names from core views (see [Creating a Package, section 8](44-creating-a-package.md#8-views--resolved-through-core)).

### Step 5: put the screen in the admin menu

Menu items are `cms_modules` rows. Add them when HashtagCMS says it is installed, not in a migration: the
`HashtagCmsInstalled` event fires after the seed on `cms:install` and the browser installer, and again on
`php artisan cms:packages-register` for a site that was installed before your package arrived. It can fire more than
once, so look rows up by `controller_name` and never hardcode an id.

```php
// src/Support/ModuleInstaller.php
namespace Acme\NoticeBoard\Support;

use Illuminate\Support\Facades\DB;

class ModuleInstaller
{
    public const PACKAGE = 'notice-board';   // equals the view namespace

    public static function install(): void
    {
        self::upsert([
            'name' => 'Notices',
            'controller_name' => 'notice-board/notices',
            'parent_id' => 0,
            'icon_css' => 'fa fa-bullhorn',
            'menu_group' => 'Notice Board',          // its own heading in the left menu
            'edit_view_name' => 'notices/addedit',
            'position' => 80,
        ]);
    }

    private static function upsert(array $module): int
    {
        $row = $module + ['display_name' => $module['name'], 'package' => self::PACKAGE, 'updated_at' => now()];
        $id = DB::table('cms_modules')->where('controller_name', $module['controller_name'])->value('id');
        if ($id) {
            DB::table('cms_modules')->where('id', $id)->update($row);

            return (int) $id;
        }

        return (int) DB::table('cms_modules')->insertGetId($row + ['created_at' => now()]);
    }
}
```

Admins see every module. Other staff see it once it is granted under **Admin > Authors > Permissions**.

### Step 6: a frontend module

A Custom module calls `Class@method` with the module row and its **Service Params** parsed into an array, and passes
what the method returns to the view as `$data`.

```php
// src/Modules/NoticeHandler.php
namespace Acme\NoticeBoard\Modules;

use Acme\NoticeBoard\Models\Notice;
use HashtagCms\Core\Contracts\CustomModuleHandler;

class NoticeHandler implements CustomModuleHandler
{
    public function latest($module, $args = []): array
    {
        $limit = min((int) ($args['limit'] ?? 5), 20);

        return ['items' => Notice::query()->latest()->limit($limit)->get(['id', 'title', 'body'])->toArray()];
    }
}
```

```blade
{{-- resources/views/modules/notice-board.blade.php --}}
<section class="notice-board">
    @foreach(($data['items'] ?? []) as $notice)
        <article>
            <h3>{{ $notice['title'] }}</h3>
            <p>{{ $notice['body'] }}</p>
        </article>
    @endforeach
</section>
```

The view also gets `$moduleInfo` (the module row) and `$infoKeeper` (the page's site, language, category...).

### Step 7: the service provider

```php
// src/NoticeBoardServiceProvider.php
namespace Acme\NoticeBoard;

use Acme\NoticeBoard\Support\ModuleInstaller;
use HashtagCms\Events\CmsDataChanged;
use HashtagCms\Events\HashtagCmsInstalled;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class NoticeBoardServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/Database/Migrations');
        $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');
        $this->loadViewsFrom(__DIR__ . '/../resources/views', ModuleInstaller::PACKAGE);

        // Step 5: menu items once the CMS is installed (or on cms:packages-register).
        Event::listen(HashtagCmsInstalled::class, fn () => ModuleInstaller::install());

        // React to admin changes of notices. The resource is the module's controller_name.
        Event::listen(function (CmsDataChanged $event) {
            if ($event->is('notice-board/notices')) {
                logger()->info("Notice {$event->id} was {$event->action} by " . ($event->user['name'] ?? 'someone'));
            }
        });

        if ($this->app->runningInConsole()) {
            // Step 6: copy the module view into a theme. The default theme directory is "modern".
            $this->publishes([
                __DIR__ . '/../resources/views/modules/notice-board.blade.php'
                    => resource_path('views/vendor/hashtagcms/fe/modern/notice-board.blade.php'),
            ], 'notice-board-views');
        }
    }
}
```

The `CmsDataChanged` listener is where a real product clears a cache or calls another system. To send changes to
another service without code, set a webhook instead ([Events and Webhooks](48-events-and-webhooks.md)).

### Step 8: install it and try it

On a site that is already installed:

```bash
composer require acme/notice-board
php artisan cms:packages-register        # runs the package migrations, then fires HashtagCmsInstalled
php artisan vendor:publish --tag=notice-board-views
```

On a new site, plain `php artisan cms:install` does both: it runs core's migrations, the seed, then package
migrations, then fires `HashtagCmsInstalled`.

Then, in the admin:

1. **Notices** is in the left menu. Add two notices.
2. **Admin > Layout > Frontend Modules > Add New**: Data Type **Custom**, Data Handler
   `Acme\NoticeBoard\Modules\NoticeHandler@latest`, View Name `notice-board`, Service Params `limit=5`, and an alias
   such as `NOTICE_BOARD`.
3. **Admin > Pages Manager**: pick the category and platform, drag the module into a hook, save.
4. Open the category on the website. The notices are there.
5. The same data comes through the headless API, with no extra code:
   `GET /api/hashtagcms/public/service/v1/load-module?name=NOTICE_BOARD` with the same `site`, `lang`, `platform` and
   `category` as load-data (the module must be placed on that category; before 3.1.4 this endpoint only answered
   "will be available in later version"), or as part of
   `GET /api/hashtagcms/public/sites/v1/load-data` for the category. Add `format=html` to load-module to get the
   notice board rendered through your view instead of JSON, and `withCss=true&withJs=true` to include the theme's
   stylesheets and scripts ([Headless API](13-api-headless.md#4a-load-one-module-or-one-hook)).

To show it on another site, copy the module in **Admin > Sites > Site Settings > Modules**.

### Optional: an action only some roles may use

Say notices get an **Export** button for some roles only:

1. Add a permission named `export` in **Admin > Permissions** and tick it for those roles in **Admin > Roles rights**
   (or add the row from your `HashtagCmsInstalled` listener).
2. Add the method and its route. On a package route, check inside the method:

```php
public function export()
{
    if (! $this->can('export')) {
        abort(403);
    }
    // ...build and return the file
}
```

```php
Route::get('export', 'export')->name('export');   // inside the notices route group
```

3. In the view, show the button only when allowed: `@can('export') ... @endcan`.

In an app controller under `App\Http\Controllers\Admin` you can put `#[AdminAction('export')]` on the method instead;
core's router checks it. See [Adding Your Own Permission](47-adding-your-own-permission.md).

### Step 9: publish on Packagist

1. Push the package to its own public Git repository (GitHub, GitLab, Bitbucket).
2. Add a `README.md`, a `LICENSE` file and a `CHANGELOG.md`; keep `vendor/` and `composer.lock` out of Git.
3. Tag a version: `git tag v1.0.0 && git push --tags`. Composer reads versions from tags.
4. Sign in at [packagist.org](https://packagist.org), choose **Submit** and paste the repository URL.
5. Turn on Packagist's auto-update hook for the repository, so each new tag shows up by itself.

Anyone can then run `composer require acme/notice-board` and step 8.

Before you tag, check the [package checklist](44-creating-a-package.md#checklist): routes named and self-owned, view
namespace equal to `cms_modules.package`, menu rows by `controller_name`, tests with `orchestra/testbench`.

## Selling it or keeping it private

**You may.** HashtagCMS is released under the MIT licence ([license.md](../license.md)). You can build on it, sell
what you build, and keep your own code closed. Keep HashtagCMS's copyright and licence notice with any copy of
HashtagCMS you hand over. The Java edition is Apache 2.0, which also allows commercial use.

**For your own organisation**, you do not have to publish anything. Keep the package in a private Git repository and
point Composer at it:

```bash
composer config repositories.notice-board vcs git@github.com:acme/notice-board.git
composer require acme/notice-board
```

**To sell it**, give customers access to that private repository, or use a private Composer registry such as Private
Packagist or Satis.

**To check a licence key at runtime (optional).** `hashtagcms/license-client` verifies a signed licence key (RS256
JWT) offline, checks that it names your package, has not expired, matches the site's domain, and (online, cached) has
not been revoked. Gate your service provider with it:

```php
use HashtagCms\LicenseClient\LicenseGate;

public function boot(): void
{
    $gate = LicenseGate::for('notice-board');
    if ($gate->fails()) {
        logger()->warning('[notice-board] disabled: ' . $gate->reason());

        return;   // register nothing
    }
    // ...the rest of boot()
}
```

What to know first:

- By default the client reads the key from `HTCMS_LICENSE_KEY` (client 1.1.0 and later; 1.0.0 reads
  `HASHTAGCMS_PRO_LICENSE_KEY`) and checks it against the public key of the HashtagCMS licence server
  (`https://hashtagcms.org`). That is the right setup for add-ons whose keys that server issues.
- To issue keys yourself, run your own licence server (`hashtagcms/license-server`) and pass your own values, so your
  package does not share the site's `HTCMS_LICENSE_KEY` with other add-ons:
  `LicenseGate::for('notice-board', ['license_key' => env('ACME_NOTICE_BOARD_KEY'), 'public_key' => $yourPublicKeyPem, 'server_url' => 'https://licences.acme.example'])`.
  Ship only the public key; never the private one.
- `fail_open` (default `true`) keeps a genuine key working when the licence server cannot be reached.

The client's README has the full list of options and failure reasons.

## See also

- [Creating a Package](44-creating-a-package.md): the reference for every pattern above
- [Install Order and Package Migrations](46-install-order-and-package-migrations.md)
- [Custom Modules](14-custom-modules.md) and [Module Types](35-module-types.md)
- [Events and Webhooks](48-events-and-webhooks.md)
- [API & Headless](13-api-headless.md) and the guide [A headless blog frontend](guides/headless-blog-frontend.md)

---

**Previous:** [Creating a Package](44-creating-a-package.md) · **Index:** [Documentation Home](00-index.md)
