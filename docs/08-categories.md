# Category Management

Categories are the backbone of your site's structure in HashtagCMS. Unlike simple "blog tags", Categories here represent the **Site Map** and **Page Hierarchy**.

## Concept
A Category acts as a container for:
1.  **Modules**: Which widgets appear on this URL?
2.  **Theme**: Which layout should be used?
3.  **Pages**: Is this a listing of articles (e.g., /blog)?

## Creating a Category
1.  **Name**: "Services"
2.  **Parent**: "Home" (Root) or null
3.  **Link Rewrite**: `services` (The URL slug)
4.  **Template/Theme**: Choose `modern` (or your custom theme).

## Important Properties
-   **Is New/Open in New Tab**: Menu properties.
-   **Show in Menu**: Toggle visibility in `htcms_get_header_menu()`.
-   **Publish Status**: Draft/Published.
-   **Required Login?**: Restrict access to logged in users (e.g., "Members Only" section).


## Dynamic Pattern (URL parameters)
A category's **Dynamic Pattern** (`link_rewrite_pattern`) lets one category answer URLs with extra parts. For a
category `news` with the pattern `{year}/{slug?}`:

| URL | Result |
|---|---|
| `/news` | the category, with no variables set |
| `/news/2026` | `:year` = `2026` |
| `/news/2026/new-office` | `:year` = `2026`, `:slug` = `new-office` |
| `/news/2026/new-office/extra` | `404`: more parts than the pattern has placeholders |

A `?` marks a placeholder as optional; only too many parts is refused. The values become context variables, named with a colon (`:year`, `:slug`),
that a **Query** module's SQL can use, for example `... where link_rewrite = :slug`. A pattern made only of optional
placeholders takes any number of parts, joined with `/` into one value.

## Category Properties
Since 3.1.6. A category property is a name with a value (for example `bannerColor` = `#0f172a`). Manage them in the
admin under **Categories > Category Properties**:

1.  Enter the **name** (converted to camelCase unless you untick it), the **value** (up to 300 characters) and an
    optional description.
2.  Select the **categories** and the **platforms**. Every selected category gets the property on every selected
    platform. Leave both empty to save the property without using it yet.

A category can have only one property with a given name per platform. To give two categories different values, add two
properties with the same name.

When you edit a property, only what you change in the selection changes: a newly selected category or platform gets the
property, an unselected one loses it, and the rest stays as it was.

**Category Property Mapping** (in the same menu) shows the same assignments one by one: a row for each category, property
and platform of the current site. Use it to see or search which category has what, or to add or delete one row without
touching the others. A saved row opens as read-only text, with a link to edit the property itself.

**Map Properties** (the cog icon on that page) works like Site Settings. Select a category and a platform: all properties are on the left,
the ones the category has are on the right. Tick properties and use **Add Selected** or **Remove Selected**. Each click is
saved at once, for that category and platform only.

**Site Settings > Category Properties** lists which category of that site has which property, copies them from another site
and removes them. Copying matches categories by their link. A category that this site doesn't have is skipped, and one that
already has a property of that name on the platform keeps its own.

**Sites.** All sites share the properties (`category_props`): a new value shows on every site that uses the property, and
the form names those sites. Which categories have a property is kept per site and platform
(`category_category_props`), so your selection never changes another site. A property that another site uses can't be
deleted.

**Languages.** A translation is optional. On a site with more than one language, the form also has a value and a
description for the admin's current language (`category_prop_langs`). Where they are blank, the property's own value and
description are used.

**If you already have these tables.** The migrations leave an existing `category_props` or `category_category_props`
table and its rows as they are, and your properties show in the admin, on the website and in the API at once. A rollback
keeps the tables too, as long as they have rows. The columns HashtagCMS needs are `id`, `name`, `description`, `value` in
`category_props`, `id`, `category_id`, `category_prop_id`, `site_id`, `platform_id` in `category_category_props`, and
`created_at`, `updated_at`, `deleted_at` in both.

[Site Cloner](42-site-cloner.md) gives the same properties to the same categories of the new site. A category that
already has a property of that name keeps its own.

Read them in a theme view, for the page being shown. The value is in the page's language if it is translated; the
second argument is used when the category doesn't have the property:

```php
<section style="background: {{ htcms_get_category_prop('bannerColor', '#ffffff') }}">
```

`htcms_get_category_info('categoryProps')` gives all of them. In the page's JavaScript they are in
`_siteProps_.categoryProps` (from `htcms_get_site_props()`). Elsewhere in your code, use
`CategoryProp::valuesFor($categoryId, $siteId, $platformId)`. The `/load-data` and `/site-configs` APIs
return them too, so don't keep anything secret in a category property.

## API Response
`/load-data` (see [API & Headless](13-api-headless.md#3-load-page-data)) returns the category under `meta.category`
(`id`, `name`, `title`, `linkRewrite`, `linkRewritePattern`, `requiredLogin`, the meta tags, `categoryProps` and more), the page under
`meta.page`, and the modules placed for the current platform under `meta.theme.hooks[].modules`.
