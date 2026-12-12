# Multi-Language & Localization

HashtagCMS treats language as a first-class citizen. Almost every primary database table (Categories, Pages, Sites) has a corresponding `_langs` table (e.g., `category_langs`).

## Supported Features
- **URL Prefixes**: the site's default language and platform have none (`/about`); any other language keeps the language and platform (`/es/web/about`). `/en/web/about` answers a 301 to `/about`. Pages carry hreflang links, and `/sitemap.xml` lists each language. See [SEO: Canonical URLs, hreflang and the Sitemap](49-seo-canonical-urls-and-sitemap.md).
- **Domain-based Language**: `es.example.com` (requires custom routing config).
- **RTL Support**: Built-in flags for Right-To-Left languages (Arabic, Hebrew).

## Setup
1.  **Admin Panel**: Go to **Languages**.
2.  **Add New**:
    - Name: "Spanish"
    - Code: `es`
    - ISO Code: `es_ES`
    - Direction: LTR
3.  **Assign to Site**: Go to **Sites**, configure your site, and check "Spanish" for the languages you want to enable for that site.

## Content Translation
When you edit a Page or Category:
- You will see tabs for each active language (e.g., "English", "Spanish").
- You **must** populate the "Link Rewrite" (slug) for each language.
  - EN: `about-us`
  - ES: `about-us`

## Developer Usage

### Getting Current Language
```php
$lang = htcms_get_lang_info();              // the current language: id, name, isoCode...
$isoCode = htcms_get_lang_info('isoCode');  // e.g. 'en'
$langId = htcms_get_language_id();
```

### Translation Helper
Use `htcms_trans()` instead of Laravel's `trans()` to leverage CMS-managed translations (if configured), though standard Laravel language files are also fully supported.

```php
// In Blade
{{ htcms_trans('messages.welcome') }}
```

### Switching Languages
Every public API call takes the language as `lang` (or the `x-lang` header), by its ISO code:
```
GET /api/hashtagcms/public/sites/v1/load-data?site=<context>&platform=web&category=blog&lang=es
```
It returns the titles, content and module data in Spanish. A language starts as a copy of the first language's
content, so anything not translated yet shows that copied text. See the guide
[A blog in two languages](guides/multi-language-blog.md).
