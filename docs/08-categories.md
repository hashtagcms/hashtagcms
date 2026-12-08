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

## API Response
`/load-data` (see [API & Headless](13-api-headless.md#3-load-page-data)) returns the category under `meta.category`
(`id`, `name`, `title`, `linkRewrite`, `linkRewritePattern`, `requiredLogin`, the meta tags and more), the page under
`meta.page`, and the modules placed for the current platform under `meta.theme.hooks[].modules`.
