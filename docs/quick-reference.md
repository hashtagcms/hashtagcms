# HashtagCMS Quick Reference Card

Quick reference for the most commonly used features, commands, and functions.

## 🚀 Installation

Starter kit (fastest; set the database in `.env` first):

```bash
composer create-project hashtagcms/create-app mysite
cd mysite
php artisan cms:install --admin-email=you@example.com
```

Or add it to a Laravel app:

```bash
composer create-project laravel/laravel mysite
cd mysite
composer require hashtagcms/hashtagcms
php artisan cms:install
```

Without `--admin-email`, finish at: `http://your-domain/install`

## 📁 Directory Structure

```
vendor/hashtagcms/hashtagcms/
├── config/
│   ├── hashtagcms.php          # Main config
│   ├── hashtagcmsadmin.php     # Admin config
│   ├── hashtagcmsapi.php       # API prefix, cache, throttles
│   └── hashtagcmslog.php       # External log export
├── src/
│   ├── Models/                 # Eloquent models
│   ├── Http/Controllers/       # Controllers
│   ├── Core/                   # Core functionality
│   └── routes/                 # Routes
└── resources/views/
    ├── fe/                     # Frontend theme (modern)
    └── be/                     # Admin theme (modern)

your-app/
├── resources/views/vendor/hashtagcms/   # Views you published to change
└── public/assets/hashtagcms/            # Published assets (fe, be)
```

## 🎯 Console Commands

```bash
# Installation
php artisan cms:install --admin-email=you@example.com
php artisan cms:install-unlock            # free the browser installer
php artisan cms:start                     # development server on the host and port in APP_URL
php artisan cms:packages-register         # a package added after the install
php artisan cms:language-install fr,de

# Version
php artisan cms:version
php artisan cms:version-bump              # new ?v= for CSS/JS after a release
php artisan cms:upgrade-check             # after composer update: what to migrate, copy or bump

# Generate code
php artisan cms:module                    # interactive admin module wizard
php artisan cms:controller MyController
php artisan cms:model MyModel
php artisan cms:validator my_table
php artisan cms:auth

# Data management
php artisan cms:exportdata
php artisan cms:importdata

# Publishing
php artisan vendor:publish --tag=hashtagcms.assets
php artisan vendor:publish --tag=hashtagcms.views.frontend
php artisan vendor:publish --tag=hashtagcms.views.admincommon
php artisan vendor:publish --tag=hashtagcms.config

# Cache management
php artisan cache:clear
php artisan config:clear
php artisan route:clear
php artisan view:clear
```

All commands: [Console Commands](22-console-commands.md).

## 🔧 Helper Functions

### Frontend Helpers
```php
// Menu
htcms_get_header_menu($active)
htcms_get_header_menu_html($menuData, $maxLimit, $css)

// Content
htcms_get_body_content()
htcms_get_header_content($reverse)
htcms_get_footer_content($reverse)
htcms_get_header_title()
htcms_get_all_meta_tags()

// Info
htcms_get_site_info($key)
htcms_get_lang_info($key)
htcms_get_platform_info($key)
```

### Admin Helpers
```php
htcms_admin_config($key)
htcms_admin_path($path)        // URL inside /admin
htcms_admin_asset($path)       // admin asset URL with ?v=
htcms_get_siteId_for_admin()
htcms_get_language_id_for_admin()
```

### Utility Helpers
```php
htcms_get_css_resource($path)    // theme CSS URL with ?v=
htcms_get_js_resource($path)
htcms_get_image_resource($path)
htcms_get_media($file)           // uploaded file URL
htcms_get_category_info($key)
htcms_get_menu('header')         // a menu made in Menu Manager
htcms_get_category_prop($name)   // category property value
htcms_get_page_info($key)
htcms_get_site_props()
htcms_trans($key)
sanitize($string)                // strips script tags
```

All helpers: [Helper Functions](31-helper-functions.md).

## 🌐 API Endpoints

### Public Endpoints
```bash
# Health check
GET /api/hashtagcms/health-check

# Site config
GET /api/hashtagcms/public/configs/v1/site-configs
    ?site=htcms

# Load data (site, lang, platform and category are required)
GET /api/hashtagcms/public/sites/v1/load-data
    ?site=htcms&lang=en&platform=web&category=about

# Mobile data (no html)
GET /api/hashtagcms/public/sites/v1/load-data-mobile
    ?site=htcms&lang=en&platform=web&category=about

# Blog
GET /api/hashtagcms/public/sites/v1/blog/latests?site=htcms&category=blog&limit=10

# Register
POST /api/hashtagcms/public/user/v1/register
    {"name":"John","email":"john@example.com","password":"secret1"}

# Login
POST /api/hashtagcms/public/user/v1/login
    {"email":"john@example.com","password":"secret1"}
```

### Protected Endpoints
```bash
# User profile
GET /api/hashtagcms/user/v1/me
    Authorization: Bearer YOUR_TOKEN
```

## 📦 Module Types

| Type | Purpose | Example Use Case |
|------|---------|------------------|
| **Static** | CMS content | About page, Terms |
| **Query** | Database query | Blog list, Products |
| **Service** | External API | Weather, Stock prices |
| **Custom** | Custom logic | Interactive widgets |
| **QueryService** | Query + API | Enriched product data |
| **UrlService** | Dynamic API | User-specific data |
| **ServiceLater** | Loaded by the browser after the page | Slow or personal widgets |

## 🎨 Blade Helpers

```blade
{{-- Menu --}}
{!! HashtagCms::getHeaderMenuHTML(10, 'nav-class') !!}

{{-- Content --}}
{!! HashtagCms::getBodyContent() !!}
{!! HashtagCms::getHeaderContent() !!}
{!! HashtagCms::getFooterContent() !!}

{{-- Meta --}}
{!! HashtagCms::getAllMetaTags() !!}
<title>{{ HashtagCms::getHeaderTitle() }}</title>

{{-- Assets --}}
<link rel="stylesheet" href="{{ htcms_get_css_resource('app.css') }}">
<script src="{{ htcms_get_js_resource('app.js') }}"></script>

{{-- Media --}}
<img src="{{ htcms_get_image_resource('logo.png') }}">

{{-- Layout Manager --}}
{!! app()->HashtagCms->layoutManager()->renderStack('scripts') !!}
```

## 🔐 Configuration

### .env File
```env
APP_URL=http://localhost
CONTEXT=hashtagcms

DB_CONNECTION=mysql
DB_DATABASE=your_database
DB_USERNAME=your_username
DB_PASSWORD=your_password

# Optional
HASHTAGCMS_MEDIA_DISK=                 # empty: the public disk
HASHTAGCMS_PREVENT_LAZY_LOADING=true   # N+1 guard for HashtagCMS models
FE_RESOURCE_VERSION=                   # set by cms:version-bump

```

### config/hashtagcms.php
```php
'context' => env('CONTEXT', 'hashtagcms'),
'domains' => [
    'site1.com' => 'site1',
    'site2.com' => 'site2',
],
```

## 📊 Database Tables

### Core Tables
- `sites` - Sites
- `categories` - Categories
- `pages` - Pages/Blog posts
- `modules` - Modules
- `static_module_contents` - Static content
- `langs` - Languages
- `themes` - Themes
- `platforms` - Platforms
- `users` - Users
- `roles` - Roles
- `permissions` - Permissions

### Relationship Tables
- `category_site` - Category-Site
- `module_site` - Module assignments
- `site_user` - Site-User
- `category_gallery` - Category-Gallery
- `gallery_page` - Gallery-Page

## 🎯 Common Tasks

### Create Category
1. Admin → Categories → Add New
2. Fill name, link rewrite, theme
3. Save; it is added to the current site

### Create Module
1. Admin → Layout → Frontend Modules → Add New
2. Set name, alias, module type and its settings
3. Save

### Assign Module
1. Admin → Pages Manager
2. Pick the category and the platform
3. Drag the module into a hook
4. Save

### Create Page
1. Admin → Contents (or Blogs) → Add New
2. Fill title, content, link rewrite
3. Select category
4. Set publish status
5. Save

## 🚨 Troubleshooting

### Clear All Caches
```bash
php artisan cache:clear
php artisan config:clear
php artisan route:clear
php artisan view:clear
php artisan clear-compiled
composer dump-autoload
```

### Reset Database
```bash
# WARNING: Deletes all data. Answer "y" when it asks for a fresh install.
php artisan cms:install --admin-email=you@example.com
```

### Fix Permissions
```bash
chmod -R 775 storage bootstrap/cache
sudo chown -R www-data:www-data storage bootstrap/cache
```

### Uploaded Images Answer 403
The installer makes the `public/storage` link; if it could not, run:
```bash
php artisan storage:link
```

## 📱 Quick API Example

### JavaScript/Fetch
```javascript
// Get page data
fetch('http://api.example.com/api/hashtagcms/public/sites/v1/load-data?site=htcms&lang=en&platform=web&category=about')
    .then(r => r.json())
    .then(data => console.log(data));

// Login
fetch('http://api.example.com/api/hashtagcms/public/user/v1/login', {
    method: 'POST',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify({email: 'user@example.com', password: 'pass'})
})
    .then(r => r.json())
    .then(data => localStorage.setItem('token', data.token.access_token));
```

## 🎓 Free and Extended

Everything in this repository is free under MIT, with no limit on users or sites. MongoDB, SSO and the Figma
integration come with the separate `hashtagcms-extended` package. See
[Feature Guide](18-feature-guide.md).

## 📚 Documentation Links
- **Full Docs**: `00-index.md`
- **Installation**: `02-installation.md`
- **Quick Start**: `03-quick-start.md`
- **Modules**: `10-modules.md`
- **API**: `13-api-headless.md`
- **Commands**: `22-console-commands.md`
- **Helpers**: `31-helper-functions.md`
- **FAQ**: `33-faq.md`
- **Features**: `features.md`

## 🆘 Getting Help

- **Email**: hashtagcms.org@gmail.com
- **GitHub**: https://github.com/hashtagcms/hashtagcms
- **Docs**: the `docs/` folder of the repository

---

**Version**: 3.1.4 | **PHP**: 8.3+ | **Laravel**: 13
