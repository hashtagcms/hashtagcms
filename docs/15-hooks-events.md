# Hooks & Events

HashtagCMS has two things called "hooks" in other systems; here they are kept apart: **theme hooks** (slots in a
page where modules go) and **Laravel events** (code that runs when something happens).

## Theme Hooks

A hook is a named slot in a theme where modules can be placed, such as `HOOK_HEADER`, `HOOK_ONE_COLUMN` or
`HOOK_FOOTER`.

-   **Management**: **Admin > Layout > Hooks** creates or edits hooks.
-   **Usage**: a theme's skeleton marks where each hook goes with a placeholder such as `%{cms.hook.HOOK_HEADER}%`.
-   **Placing modules**: **Admin > Pages Manager**: pick the category and platform, then drag modules into its hooks.

Hooks are not **Zones**: in HashtagCMS a zone is a group of countries (**Admin > Localization > Zones**).

---

## System Events (Laravel Events)

HashtagCMS fires standard Laravel events during its execution lifecycle. You can define listeners in your `EventServiceProvider` to execute custom logic (e.g., logging, analytics, data modification).

### Available Events

| Event Class | Description | Payload Data |
| :--- | :--- | :--- |
| `HashtagCms\Events\ModuleLoaded` | Fired immediately after a module's data is loaded/processed. | `$module` (Module Object), `$data` (Processed Data) |
| `HashtagCms\Events\PageLoaded` | Fired after the entire page content (all modules) is resolved and ready. | `$data` (Full API Response Array) |
| `HashtagCms\Events\UserVisit` | Fired when a user visits a page (useful for tracking). | `$type` (string: e.g. `'page'`, `'category'`), `$id` (int: the visited record ID) |
| `HashtagCms\Events\HashtagCmsInstalled` | Fired after the seed and the package migrations, by `cms:install`, the browser installer and `cms:packages-register`. Packages add their admin modules and permissions here. | `$source` (`'console'`, `'browser'` or `'packages-register'`) |
| `HashtagCms\Events\CopyLangData` | Fired when language content is copied from one language to another (**Admin > Localization > Language**, translate). | `$sourceLang`, `$targetLang`, `$tables` |
| `HashtagCms\Events\SiteCloner\SiteCloningStarted`, `...Progress`, `...Completed`, `...Failed` | Fired while a site is cloned (see [Site Cloner](42-site-cloner.md)). | The source and target sites and the progress |

### Example: Listening to ModuleLoaded

1.  **Create a Listener**:
    ```bash
    php artisan make:listener LogModuleData
    ```

2.  **Implement Logic**:
    ```php
    namespace App\Listeners;
    
    use HashtagCms\Events\ModuleLoaded;
    use Illuminate\Support\Facades\Log;
    
    class LogModuleData
    {
        public function handle(ModuleLoaded $event)
        {
            $moduleName = $event->module->alias;
            // Log specific module data
            if ($moduleName === 'featured-products') {
                Log::info("Featured Products Loaded: " . count($event->data));
            }
        }
    }
    ```

3.  **Register Listener**:
    In `app/Providers/EventServiceProvider.php`:
    ```php
    use HashtagCms\Events\ModuleLoaded;
    use App\Listeners\LogModuleData;
    
    protected $listen = [
        ModuleLoaded::class => [
            LogModuleData::class,
        ],
    ];
    ```

---

## Interceptors (Middleware)

You can key into the request lifecycle *before* the CMS processes data by using Middleware.

### Global Middleware
Register in `app/Http/Kernel.php` to affect all routes.

### CMS-Specific Middleware
Register in `config/hashtagcms.php`:
```php
'additional_middleware' => [
    \App\Http\Middleware\MyCustomLogic::class,
],
```

### Example: modifying Site Context
```php
public function handle($request, Closure $next)
{
    // Force a specific language based on IP
    if ($request->ip() === '127.0.0.1') {
        $request->merge(['lang' => 'fr']);
    }
    return $next($request);
}
```
