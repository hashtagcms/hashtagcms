# HashtagCMS Developer Documentation

Documentation for HashtagCMS, the Laravel edition. New here? Read **Key terms** below, then
[Installation](02-installation.md) and [Quick Start](03-quick-start.md).

The Java edition ([hashtagcms-java](https://github.com/hashtagcms/hashtagcms-java)) uses the same data model, so the
concept pages here apply to it too.

## Key terms

HashtagCMS reuses a few everyday words with a precise meaning. These are the ones that trip people up.

| Term | What it means |
|---|---|
| **Site** | One website: its domain, languages, platforms, theme, categories and content. One install can run many sites. |
| **Context** | A site's short unique key (for example `myshop`). API calls name the site by it (`site=` or the `x-site` header). A request finds its site by the site's **Domain** first, then by the `domains` map in `config/hashtagcms.php`, then falls back to `CONTEXT` from `.env`. |
| **Platform** | A delivery target inside a site: `web`, `android`, `ios` and so on. The same category can show different modules on each platform (`platform=` or `x-platform`). |
| **Microsite** | An optional variant inside a site with its own module placement (`microsite=` or `x-microsite`). `0` means the site itself; none exist until you add one. |
| **Category** | A section of the site with its own URL (`/blog`, `/about`). It is what a URL resolves to, and each category picks a theme. |
| **Page** | A piece of content (an article, a blog post) inside a category, edited under **Admin > Contents** or **Blogs**. |
| **Theme** | The page skeleton (HTML) for a category, with **hook** placeholders such as `%{cms.hook.HOOK_HEADER}%`. |
| **Hook** | A named slot in a theme where modules go: header, body, sidebar, footer. Managed under **Admin > Layout > Hooks**. |
| **Module** (frontend module) | A block of the page placed in a hook: a menu, a list of posts, a banner. Managed under **Admin > Layout > Frontend Modules**. Each module has a type, below. |
| **Module type** | Where a module gets its data: **Static** (content typed in the admin), **Query** (SQL), **Service** (an external URL), **Custom** (your PHP class), **QueryService** (SQL, then a URL), **UrlService** (a URL built from the page URL), **ServiceLater** (loaded by the browser after the page). See [Module Types](35-module-types.md). |
| **Pages Manager** | **Admin > Pages Manager**: where you drag modules into the hooks of a category, per platform. (Page *content* is under **Contents**.) |
| **CMS module** | An *admin* screen (Sites, Categories, Authors...) listed under **Admin > Settings > CMS Modules**. Nothing to do with frontend modules. |
| **Zone** | A group of countries (Europe, Asia...) used for localisation, under **Admin > Localization > Zones**. Not a page slot: that is a hook. |
| **Author** | Any user account, staff or visitor, under **Admin > Authors**. |

## Documentation

### Getting started
1. [Introduction](01-introduction.md) - What HashtagCMS is and its key features
2. [Installation](02-installation.md) - The `hashtagcms/create-app` starter kit, or add it to a Laravel app; install from the terminal or the browser
3. [Quick Start](03-quick-start.md) - First category, module and page
- [Guides](guides/README.md) - Hands-on, 10 minutes each: a blog in two languages, a headless blog frontend, a second site
- [Quick Reference](quick-reference.md) - One-page cheat sheet
- [Feature List](features.md) - Everything HashtagCMS does

### Core concepts
4. [Architecture Overview](04-architecture.md) - How a request becomes a page
5. [Multi-Site](05-multisite.md) - Several sites in one install
6. [Multi-Platform](06-multiplatform.md) - Web, mobile and other platforms
7. [Multi-Language](07-multilanguage.md) - Languages and translations
41. [CMS Conventions and Placeholders](41-cms-conventions.md) - Naming rules and `%{...}%` placeholders

### Content
8. [Categories](08-categories.md)
9. [Pages & Blog Posts](09-pages-blogs.md)
10. [Modules](10-modules.md)
35. [Module Types](35-module-types.md) - The seven module types in depth
11. [Themes](11-themes.md)
12. [Media](12-media.md) - Uploads, galleries and allowed file types
34. [Festivals](34-festivals.md) - Seasonal theming
51. [Menu Manager](51-menu-manager.md) - The header, footer and other menus of the website
39. [Content Scheduling](39-content-scheduling.md) - Publish and unpublish on a date

### Headless and API
13. [API & Headless CMS](13-api-headless.md)
30. [API Reference](30-api-reference.md) - Every endpoint
36. [External API Loading](36-external-api-loading.md) - A frontend that reads another install's API
37. [Zero-Database Authentication](37-zero-db-auth.md) - Sign-in through the API
49. [SEO: Canonical URLs, hreflang and the Sitemap](49-seo-canonical-urls-and-sitemap.md) - One address per page, 301s, `/sitemap.xml`

### Extending
50. [Building on HashtagCMS](50-building-on-hashtagcms.md) - Start here to build a product or an in-house feature: every extension point, one package from start to Packagist, selling and licences
14. [Custom Modules](14-custom-modules.md)
15. [Hooks & Events](15-hooks-events.md) - Theme hooks and Laravel events
44. [Creating a Package](44-creating-a-package.md) - A distributable add-on (admin modules, routes, views, API)
46. [Install Order and Package Migrations](46-install-order-and-package-migrations.md)
23. [Frontend Development](23-frontend-dev.md)
24. [Backend Development](24-backend-dev.md) - Admin panel customisation
22. [Console Commands](22-console-commands.md) - Every `cms:*` command

### Users and security
16. [Users & Permissions](16-users-permissions.md)
40. [Permissions Architecture](40-permissions-architecture.md) - How admin checks work
47. [Adding Your Own Permission](47-adding-your-own-permission.md) - `#[AdminAction]`, `can()`, `@can`
48. [Events and Webhooks](48-events-and-webhooks.md) - `CmsDataChanged` on every admin save; signed webhooks
25. [Middleware & Security](25-middleware-security.md)

### Data
17. [Database & Models](17-database-models.md)
42. [Site Cloner](42-site-cloner.md) - Copy a site's setup to another site

### Running it
26. [Configuration](26-configuration.md)
32. [Configuration Reference](32-config-reference.md) - Every setting
27. [Deployment](27-deployment.md)
28. [Performance](28-performance.md)
38. [Caching](38-caching.md) - What is cached and how to clear it ([deep dive](cache-deep.md))
43. [Analytics & Logging](43-analytics-logging.md)
45. [External Log Export](45-log-export.md) - Graylog, Last9 or any OTLP backend
- [Testing](testing.md) - Running the test suite
29. [Troubleshooting](29-troubleshooting.md)

### Reference
31. [Helper Functions](31-helper-functions.md)
33. [FAQ](33-faq.md)

### Extended package (separate)
18. [Feature Guide](18-feature-guide.md) - What is free and what the Extended package adds
19. [MongoDB Support](19-mongodb.md)
20. [SSO Integration](20-sso.md) - In development
21. [Figma Integration](21-figma.md) - In development

The numbers are file names, kept stable so links don't break; the order above is the reading order.

## Getting help

- [FAQ](33-faq.md) and [Troubleshooting](29-troubleshooting.md)
- Repository: https://github.com/hashtagcms/hashtagcms
- Contact: hashtagcms.org@gmail.com

## License

HashtagCMS is released under the MIT License. What changed in each release is in the [changelog](../changelog.md).
