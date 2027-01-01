# Site Cloner Service

The `SiteClonerService` is a powerful administrative utility designed to replicate an entire site's configuration, modules, and theme assignments from a source site to a target site. This is particularly useful for staged rollouts or creating microsites from a base template.

## 🏗️ Architecture

The cloning process is orchestrated through a series of discrete steps, ensuring atomic operations and maintainability.

### Core Components
- **Service**: `HashtagCMS\Services\SiteCloner\SiteClonerService`
- **Steps**: Located in `src/Services/SiteCloner/Steps/`

## 🚀 Usage

Site cloning is orchestrated programmatically via the `SiteClonerService`.

### Programmatic Invocation

```php
use HashtagCMS\Services\SiteCloner\SiteClonerService;

public function replicate(SiteClonerService $cloner) {
    try {
        // Clone from Source Site ID to Target Site ID
        $results = $cloner->clone($sourceSiteId, $targetSiteId);
        // $results contains a summary of copied items
    } catch (\Exception $e) {
        // Handle validation or copy errors
    }
}
```


## 📋 Cloning Steps

The service executes the following sequence:

1.  **Attach Pivot Relations**: Replicates many-to-many relationships such as Platforms, Active Languages, and Hooks connected to the target site.
2.  **Copy Settings**: Duplicates high-level site settings including Module assignments, Themes, Categories, and (since 3.1.6) which categories have which [Category Properties](08-categories.md#category-properties).
3.  **Update Defaults**: Synchronizes the target site's default category, theme, and platform to match the source.
4.  **Copy Module by Category**: Re-associates all modules with their respective categories in the new site context.

## ⚠️ Important Considerations
- **Validation**: The source and target sites must be different.
- **Data Isolation**: This service clones *configurations* and *structural assignments*. Content within specific modules (like Static Module text) is handled based on its global/site-specific scope settings.
- **Runs on the queue**: the Site Cloner screen starts the clone with `site/cloneSiteAsync` and shows its progress by polling `site/getCloneStatus/{jobId}`. With a real queue (`QUEUE_CONNECTION=database`, `redis`, ...) the clone is a `CloneSiteJob` that a worker runs (`php artisan queue:work`; it uses the default queue, or `HASHTAGCMS_SITE_CLONER_QUEUE`), so a large site never times out the request. With `QUEUE_CONNECTION=sync`, or when no queue worker is running (seen through a heartbeat each `queue:work` loop writes to the cache), it runs during the request and the screen says why. Under the copy button the admin chooses Automatic (default), In the background or Right now; the default comes from `HASHTAGCMS_COPY_RUN_MODE` (`auto`, `queue`, `now`). The language copy follows the same rule. `site/cloneSite` still clones in the request for scripts that call it.

## Next Steps
- [Multisite Management](./05-multisite.md)
- [Architecture Overview](./04-architecture.md)
