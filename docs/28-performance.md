# Performance Optimization

## 1. What is cached

HashtagCMS caches on the app's cache store (Redis recommended on a busy site):

-   **Site config**: each site's configuration is kept for `HASHTAGCMS_CACHE_SITE_CONFIG_TTL` minutes (30), so a page
    does not load the site, languages, platforms and categories from the database on every request.
-   **API answers**: `site-configs`, `load-data`, `load-data-mobile` and `blog/latests` are cached for 4 hours
    (`config/hashtagcmsapi.php`). Saving in the admin clears what changed.
-   **External API mode**: a frontend that reads another HashtagCMS's API caches its configs and pages
    (`HASHTAGCMS_EXTERNAL_CONFIG_CACHE_TTL`, `HASHTAGCMS_EXTERNAL_DATA_CACHE_TTL`).

Module data (Query, Service and the other types) is loaded on each request. For a slow Service module, use the
**ServiceLater** type so the browser loads it after the page; for heavy pages, put a CDN or a full-page cache in
front. For full-page API caching details, see [38-caching.md](./38-caching.md).

## Lazy loading guard

A relation on a model that was not eager loaded (`with()` or `load()`) runs one more query for every row: an N+1
query. HashtagCMS turns on Laravel's lazy-loading prevention, but its handler acts **only on HashtagCMS's own models**
(`HashtagCms\...`). Your app's models lazy-load as before. If your app turned prevention on itself (before HashtagCMS boots), its
own handler, or Laravel's exception, still applies to your models.

| Setting | Default | What it does |
|---|---|---|
| `HASHTAGCMS_PREVENT_LAZY_LOADING` | `true` | `false` turns the guard off. |
| `HASHTAGCMS_LAZY_LOADING_ACTION` | `auto` | `auto` throws in `local` and `testing`, so a new N+1 is found while you work, and in production only logs a warning, once per model and relation (the relation still loads and the page works). `throw` or `log` force one behaviour. |

The keys are `hashtagcms.lazy_loading.prevent` and `hashtagcms.lazy_loading.action`. When your own code (a Custom
module, a package) reads a relation of a HashtagCMS model in a loop, eager load it with `with()`; that is also what
the exception asks for.

## 2. CDN Configuration
To serve assets and media from a CDN:
1.  Open `config/hashtagcms.php`.
2.  Update `media.http_path` for uploaded files.
3.  Update `info.assets_path.base_url` for theme assets (CSS/JS/Images).

---

## 3. Bulk Database Operations

When reordering / sorting records, the `HasRawDatabaseOps` trait (available on all controllers) provides two methods that replace N individual `UPDATE` round-trips with a **single parameterised SQL statement**.

### `bulkUpdateIndex()` — single PK sort

```php
// N=20 sorted records → still 1 query
$table    = (new $this->dataSource)->getTable();
$affected = $this->bulkUpdateIndex($table, $rows);
// rows: [['id' => 5, 'position' => 1], ['id' => 3, 'position' => 2], ...]
```

Generated SQL:
```sql
UPDATE `cms_modules` SET `position` = CASE `id`
    WHEN 5 THEN 1  WHEN 3 THEN 2  ...
END WHERE `id` IN (5, 3, ...)
```

### `bulkRawUpdate()` — composite key sort (e.g. pivot tables)

```php
$this->bulkRawUpdate('category_site', [
    ['where' => ['category_id' => 5, 'site_id' => 1], 'data' => ['position' => 1]],
    ...
]);
```

Generated SQL: single `UPDATE ... SET position = CASE WHEN ... END WHERE (col=? AND col=?) OR ...`

**Performance gain**: For a page with 50 sortable items, this reduces 50 DB round-trips to 1.

See [24-backend-dev.md](./24-backend-dev.md#bulk-database-operations-hasrawdatabaseops-trait) for full API details.

---

## 4. Sorting — Frontend Fix

The `sorter.vue` and `menu-sorter.vue` components use `data-id` attributes stamped on each draggable `<li>` to identify records after drag. This avoids fragile DOM text-matching and ensures the correct IDs are always sent to `updateIndex`.

```html
<!-- Correct: ID is read from attribute, not text -->
<li :data-id="current.id" class="parent ...">
```

The selector used to read back order after dragging:
```js
el.querySelectorAll(":scope > li[data-id]").forEach((item, index) => {
    const id = parseInt(item.dataset.id, 10); // reliable, no text matching
    ...
});
```
