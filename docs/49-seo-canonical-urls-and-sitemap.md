# SEO: Canonical URLs, hreflang and the Sitemap

Every page of a HashtagCMS site has **one address**. The site's default language and platform are left out of the URL,
so `/example` is the page and `/en/web/example` is the same page under another name. This page explains the rule,
what HashtagCMS prints for search engines, and how to change it.

## The URL rule

| Page | Address |
| :--- | :--- |
| Default language and platform | `/example` (no prefix) |
| Another language | `/hi/web/example` (language **and** platform) |
| Another platform | `/en/android/example` (language **and** platform) |
| The site's default category | `/` (and `/hi/web` in another language) |
| A page of a listing | `?page=2` and up; page 1 has no `?page` |

A prefix is also kept when the page's own first segment is a language or platform code (a category named `hi`), so the
address is never ambiguous.

The base of every address is:

1. the site prop **`canonical_base`** when it is set (for example `https://www.example.com`), any platform, the default
   platform's first. Use it when the site is served from another host than its Domain, such as a headless frontend or
   a CDN;
2. otherwise the request's own scheme and host, when the host is the site's Domain (a port or a leading `www.` doesn't
   count);
3. otherwise the request's scheme plus the site's Domain.

## The 301 redirect

Any other spelling of a page's prefix is answered with a **301** to the canonical address: `/en/web/example`,
`/web/example` and `/example/` go to `/example`; `/hi/example` goes to `/hi/web/example`. Only the prefix and a trailing
slash are changed; the query string is kept. It applies to GET and HEAD frontend requests only, never to a request that
chose its language or platform with an `x-lang` / `x-platform` header.

Turn it off with `HASHTAGCMS_REDIRECT_DEFAULT_PREFIX=false` (`hashtagcms.seo.redirect_default_prefix`).

## What the page prints

The layout's head (`LayoutManager::getMetaContent`) gets:

```html
<link rel='canonical' href='https://www.example.com/example'>
<link rel='alternate' hreflang='en' href='https://www.example.com/example'>
<link rel='alternate' hreflang='hi' href='https://www.example.com/hi/web/example'>
<link rel='alternate' hreflang='x-default' href='https://www.example.com/example'>
```

The hreflang links appear only when the site has more than one language. A **Meta Canonical** set on a category or page
in the admin wins (a relative value gets the base in front), and the page then has no hreflang links. Turn hreflang off
with `HASHTAGCMS_HREFLANG=false` (`hashtagcms.seo.hreflang`).

In your own views: `htcms_get_canonical_url()` gives the page's canonical URL, `htcms_get_path()` and
`htcms_get_language_url()` build links by the same rule.

## The load-data API

`sites/v1/load-data` returns the same in `meta`, so a headless frontend can print the tags itself:

```json
"meta": {
  "canonicalUrl": "https://www.example.com/example",
  "alternates": [
    {"lang": "en", "href": "https://www.example.com/example"},
    {"lang": "hi", "href": "https://www.example.com/hi/web/example"},
    {"lang": "x-default", "href": "https://www.example.com/example"}
  ]
}
```

An API on another host than the website builds these from the site's Domain; set `canonical_base` when that is not the
public address.

## The sitemap

`/sitemap.xml` lists the site's canonical URLs, one `<url>` per page and language, with `<lastmod>` and, on a site with
more than one language, the `xhtml:link` hreflang alternates.

Listed: every published category linked to the site, on each platform it is linked to, and every published page or
blog post under one of them (`/blog/my-post`). Left out:

- anything that needs a login, is deleted, unpublished, or outside its Publish at / Expire at window;
- a category or page hidden from listings (**Exclude in listing**), such as login and register;
- a category whose URL pattern needs a value (`{link_rewrite}`, without `?`): its bare address shows nothing;
- in one language, a category or page with no text in that language or whose **Meta Robots** contains `noindex`.

The list is cached for `HASHTAGCMS_SITEMAP_CACHE_TTL` minutes (default 60, `0` builds it on every request;
`php artisan cache:clear` drops it). Turn the sitemap off with `HASHTAGCMS_SITEMAP=false` (`hashtagcms.seo.sitemap`).

Tell search engines where it is in `public/robots.txt`:

```text
Sitemap: https://www.example.com/sitemap.xml
```

### Headless and external API

`GET /api/hashtagcms/public/sites/v1/sitemap?site=<context>` answers the same list as data: the site's Domain,
`canonicalBase`, default language, platform and category, its languages and platforms, and `urls`
(`[{platform, path, langs, lastmod}]`). It is cached for `HASHTAGCMS_CACHE_SITEMAP_TTL` seconds (default 3600). A
frontend on the external API (`HASHTAGCMS_ENABLE_EXTERNAL_API=true`) builds its `/sitemap.xml` from it
(`HASHTAGCMS_SITEMAP_API`), with addresses on its own host. The Java edition has the same endpoint and the same rules.

## Settings

| Env | Config key | Default | What it does |
| :--- | :--- | :--- | :--- |
| `HASHTAGCMS_REDIRECT_DEFAULT_PREFIX` | `hashtagcms.seo.redirect_default_prefix` | `true` | 301 other spellings to the canonical address. |
| `HASHTAGCMS_HREFLANG` | `hashtagcms.seo.hreflang` | `true` | hreflang links in pages, load-data and the sitemap. |
| `HASHTAGCMS_SITEMAP` | `hashtagcms.seo.sitemap` | `true` | Serve `/sitemap.xml`. |
| `HASHTAGCMS_SITEMAP_CACHE_TTL` | `hashtagcms.seo.sitemap_cache_ttl` | `60` | Minutes the frontend keeps the sitemap data. |
| `HASHTAGCMS_CACHE_SITEMAP_TTL` | `hashtagcmsapi.cache_sitemap_ttl` | `3600` | Seconds the API keeps `sites/v1/sitemap`. |
| `HASHTAGCMS_SITEMAP_API` | `hashtagcms.externals.sitemap_api` | `<external base>/api/hashtagcms/public/sites/v1/sitemap` | Where a frontend on the external API gets the sitemap. |
| *(site prop)* | `canonical_base` | *(none)* | Fixed base of every canonical URL, e.g. `https://www.example.com`. |
