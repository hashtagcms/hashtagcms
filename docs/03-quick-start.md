# Quick Start Guide

This guide will help you get started with HashtagCMS quickly by walking through common tasks.

Not installed yet? The fastest way is the starter kit: `composer create-project hashtagcms/create-app mysite`, set
the database in `.env`, then `php artisan cms:install --admin-email=you@example.com`. See the
[Installation Guide](02-installation.md) for the other ways.

## First Login

After installation, access the admin panel:

```
http://your-app-url/admin
```

Use the credentials you created during installation.

## Understanding the Dashboard

The admin dashboard provides:

- **Quick Stats**: Overview of content, users, and activity
- **Recent Activity**: Latest changes and updates
- **Quick Actions**: Common tasks and shortcuts
- **System Status**: Health checks and notifications

## Creating Your First Content

New to the words used here (category, hook, module, Pages Manager)? See **Key terms** in the
[documentation index](00-index.md#key-terms).

### Step 1: Create a Category

Categories organize your content and define URL structure.

1. Navigate to **Admin → Categories**
2. Click **Add New Category**
3. Fill in the details:
   - **Name**: Your category name (e.g., "Blog")
   - **Link Rewrite**: URL-friendly slug (e.g., "blog")
   - **Parent Category**: Select if this is a sub-category
   - **Publish Status**: Set to "Published"
4. Click **Save**

### Step 2: Assign a Theme to Category

1. In the category edit page, choose the **Platform** if you have more than one platforms enabled. 
2. Choose a theme
3. Set the position if needed(order)
4. Click **Save**

You can also do this from the category list: choose **Settings** in the action bar.

### Step 3: Create a Module

Modules are the blocks of a page (a menu, a list of posts, a banner). They are *frontend* modules, not the admin's
CMS Modules.

1. Navigate to **Admin → Layout → Frontend Modules**
2. Click **Add New**
3. Configure the module:
   - **Name**: Module name (e.g., "Blog List")
   - **Alias**: Unique identifier, in capitals by convention (e.g., `MODULE_BLOG_LIST`)
   - **Data Type**: where the data comes from:
     - **Static**: content you type in the admin (Layout → Static Modules)
     - **Query**: an SQL query
     - **Service**: an external URL
     - **Custom**: your own PHP class
     - **QueryService**: an SQL query whose result is sent to a URL
     - **UrlService**: a URL built from the page's URL
     - **ServiceLater**: a URL the browser loads after the page
     See [Module Types](35-module-types.md) for each one.
   - **View Name**: the Blade template that renders it (create the view yourself)
4. Click **Save**

### Step 4: Place the Module on the Category

1. Navigate to **Admin → Pages Manager**
2. Select the **Category** and **Platform**
3. Drag your module into one of the theme's hooks (Header, Body, Footer...)
4. Click **Save**

### Step 5: Create Content (Page/Blog)

1. Navigate to **Admin → Contents** (pages) or **Admin → Blogs**
2. Click **Add New**
3. Fill in the content:
   - **Title**: Content title
   - **Link Rewrite**: URL slug
   - **Category**: Select category
   - **Content**: Your content (supports HTML)
   - **Meta Description**: SEO description
   - **Publish Status**: Set to "Published"
4. Click **Save**

### Step 6: View Your Content

Visit your frontend:
```
http://your-app-url/blog
```

## Common Tasks

### Adding a New Language

The common languages are already in **Admin → Localization → Language**. To switch one on for a site:

1. Navigate to **Admin → Sites** and click **Site Settings** (the cogs icon) in your site's row
2. Open the **Languages** tab, tick the language under **Available Languages** and click **Add Selected**
3. The language starts with a copy of your content; translate it with the language picker next to **Add New**

Or from the terminal: `php artisan cms:language-install es --site-id=1`. A language that is not in the list can be
added under **Admin → Localization → Language → Add New**. The full walkthrough is the guide
[A blog in two languages](guides/multi-language-blog.md).

### Creating a New User

1. Navigate to **Admin → Authors** (users)
2. Click **Add New User**
3. Fill in user details:
   - **Name**: User's full name
   - **Email**: User's email
   - **Password**: Secure password
   - **Role**: Select user role
4. Click **Save**

### Managing Roles & Permissions

1. Navigate to **Admin → Settings → Roles**
2. Click **Add New Role** or edit existing
3. Set role name and description
4. Navigate to **Admin → Settings → Roles Rights**
5. Assign permissions to the role

### Uploading Media

1. Navigate to **Admin → Galleries**
2. Click **Upload**
3. Select files to upload
4. Add tags and descriptions
5. Click **Save**

### Creating a Gallery

1. Navigate to **Admin → Galleries**
2. Click **Create Gallery**
3. Name your gallery
4. Add images to the gallery
5. Assign gallery to pages or categories

## Working with Themes

### Understanding Theme Structure

Themes are located in:
```
resources/views/vendor/hashtagcms/fe/{theme-name}/
```

The bundled theme, `modern`, looks like this:
```
fe/
└── modern/
    ├── _layout_/                # Page skeleton
    ├── _services_/              # Views for service modules
    ├── auth/                    # Login, register, password reset
    ├── header.blade.php         # One view per module (MODULE_HEADER)
    ├── footer.blade.php
    ├── blog.blade.php
    ├── story.blade.php
    └── ...
```

### Customizing a Theme

1. Publish views:
```bash
php artisan vendor:publish --tag=hashtagcms.views.frontend
```

2. Edit theme files in:
```
resources/views/vendor/hashtagcms/fe/default/
```

3. Clear view cache:
```bash
php artisan view:clear
```

## Using the API

### Getting Site Configuration

```bash
curl -X GET "http://your-app-url/api/hashtagcms/public/configs/v1/site-configs?site=htcms"
```

### Loading Page Data

```bash
curl -X GET "http://your-app-url/api/hashtagcms/public/sites/v1/load-data?site=htcms&lang=en&platform=web&category=blog"
```

### User Registration

```bash
curl -X POST "http://your-app-url/api/hashtagcms/public/user/v1/register" \
  -H "Content-Type: application/json" \
  -d '{
    "name": "John Doe",
    "email": "john@example.com",
    "password": "secure_password"
  }'
```

### User Login

```bash
curl -X POST "http://your-app-url/api/hashtagcms/public/user/v1/login" \
  -H "Content-Type: application/json" \
  -d '{
    "email": "john@example.com",
    "password": "secure_password"
  }'
```

## Multi-Site Setup

### Creating a Second Site

1. Navigate to **Admin → Sites**
2. Click **Add New Site**
3. Configure site:
   - **Name**: Site name
   - **Domain**: Domain name
   - **Context**: Unique context key
   - **Active**: Yes
4. Click **Save**

You can copy another site's setup into it with the Site Cloner (the copy button in the site's row); see
[Site Cloner](42-site-cloner.md) and the guide [A second site on its own domain](guides/second-site.md).

### Configure Domain Mapping without new installation

A request finds its site by the site's **Domain** first. For extra domains (or a local test name), edit
`config/hashtagcms.php`:

```php
'domains' => [
    'site1.com' => 'context',
    'site2.com' => 'context',
],
```

## Console Commands

### Export Data (not for mongo)

```bash
php artisan cms:exportdata
```

### Import Data

```bash
php artisan cms:importdata (not for mongo)
```

### Check Version

```bash
php artisan cms:version
```

### Generate Module Controller

```bash
php artisan cms:controller ModuleName
```

### Generate Module Model

```bash
php artisan cms:model ModelName
```

## Blade Helpers in Templates

These helpers are available in your Blade views. First retrieve the Layout Manager instance, then call its methods:

```blade
@php
    $layoutManager = app('HashtagCmsLayoutManager');
@endphp
```

### Get Header Menu

```blade
{!! $layoutManager->getHeaderContent() !!}
```

### Get Body Content

```blade
{!! $layoutManager->getBodyContent() !!}
```

### Get Footer Content

```blade
{!! $layoutManager->getFooterContent() !!}
```

### Get Meta Tags

```blade
{!! $layoutManager->getMetaContent() !!}
```

### Get Page Title

```blade
<title>{!! $layoutManager->getTitle() !!}</title>
```


## Layout Manager in Views

All rendering in HashtagCMS themes goes through the **Layout Manager**, retrieved via:

```blade
@php
    $layoutManager = app('HashtagCmsLayoutManager');
@endphp
```

This is typically done once at the top of your `index.blade.php` layout file.

### Common Layout Manager Methods

```blade
{{-- Page title --}}
<title>{!! $layoutManager->getTitle() !!}</title>

{{-- Head: CSS links, meta tags etc. --}}
{!! $layoutManager->getHeaderContent() !!}

{{-- All SEO meta tags (title, description, OG, etc.) --}}
{!! $layoutManager->getMetaContent() !!}

{{-- Rendered CSS stack (collected via @push('styles')) --}}
{!! $layoutManager->renderStack('styles') !!}

{{-- All body/module content --}}
{!! $layoutManager->getBodyContent() !!}

{{-- Footer scripts / content --}}
{!! $layoutManager->getFooterContent() !!}

{{-- Rendered JS stack (collected via @push('scripts')) --}}
{!! $layoutManager->renderStack('scripts') !!}
```

### Additional Helpers

```blade
{{-- Festival/event CSS class for <body> --}}
@php $bodyCss = $layoutManager->getFestivalCss(); @endphp
<body class="{!! $bodyCss !!}">

{{-- Body background image (if configured) --}}
@php $bodyBg = $layoutManager->getBodyBackgroundImage(); @endphp

{{-- RTL direction for <html> tag --}}
<html dir="{{ $layoutManager->isRtl() }}">

{{-- Current theme view folder (for @include paths) --}}
@php $themeFolder = $layoutManager->getViewThemeFolder(); @endphp
```

### Push to a Stack

```blade
@push('scripts')
    <script src="/js/custom.js"></script>
@endpush

@push('styles')
    <link rel="stylesheet" href="/css/custom.css">
@endpush
```

## Configuration Tips

### Set Default Language

Edit `.env`:
```env
APP_LOCALE=en
APP_FALLBACK_LOCALE=en
```

### Set Timezone

Edit `.env`:
```env
APP_TIMEZONE=UTC
```

### Configure Media Path

Edit `config/hashtagcms.php`:
```php
'media' => [
    'upload_path' => 'public/media',
    'http_path' => '/storage/media',
],
```

### Set Records Per Page

Edit `config/hashtagcmsadmin.php`:
```php
'cmsInfo' => [
    'records_per_page' => 20,
],
```

## Best Practices

### 1. URL Structure

Use SEO-friendly URLs:
- Good: `/blog/my-first-post`
- Bad: `/page?id=123`

### 2. Category Organization

Plan your category structure:
```
Home
├── Blog
│   ├── Technology
│   └── Lifestyle
├── About
└── Contact
```

### 3. Module Naming

Use descriptive, unique aliases:
- Good: `blog-list`, `featured-posts`, `contact-form`
- Bad: `module1`, `test`, `new`

### 4. Content Management

- Use drafts for work in progress
- Set proper meta descriptions for SEO
- Use categories to organize content
- Tag content for better discovery

### 5. Performance

- Enable caching in production
- Optimize images before upload
- Use CDN for static assets
- Monitor query performance

## Next Steps

Now that you're familiar with the basics:

- [Architecture Overview](04-architecture.md) - Understand the system
- [Modules](10-modules.md) - Deep dive into modules
- [API & Headless CMS](13-api-headless.md) - Use as headless CMS
- [Custom Modules](14-custom-modules.md) - Create custom functionality

## Quick Reference

### Admin URLs

- Dashboard: `/admin`
- Categories: `/admin/category`
- Pages: `/admin/page`
- Modules: `/admin/module`
- Users: `/admin/author`
- Settings: `/admin/site`

### API Endpoints

- Health Check: `/api/hashtagcms/health-check`
- Site Config: `/api/hashtagcms/public/configs/v1/site-configs`
- Load Data: `/api/hashtagcms/public/sites/v1/load-data`
- Register: `/api/hashtagcms/public/user/v1/register`
- Login: `/api/hashtagcms/public/user/v1/login`

### Important Files

- Main Config: `config/hashtagcms.php`
- Admin Config: `config/hashtagcmsadmin.php`
- Common Config: `config/hashtagcmscommon.php`
- Routes: `vendor/hashtagcms/hashtagcms/src/routes/`
- Views: `resources/views/vendor/hashtagcms/`

## Getting Help

- [FAQ](33-faq.md) - Common questions
- [Troubleshooting](29-troubleshooting.md) - Problem solving
- [API Reference](30-api-reference.md) - Complete API docs
