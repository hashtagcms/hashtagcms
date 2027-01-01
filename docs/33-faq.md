# Frequently Asked Questions (FAQ)

## General Questions

### What is HashtagCMS?

HashtagCMS is a powerful, flexible Content Management System built on Laravel that can function as both a traditional CMS and a headless CMS. It supports multi-site, multi-platform, and multi-language architectures out of the box.

### Is HashtagCMS free?

Yes, the core HashtagCMS is free and open-source under the MIT license. MongoDB support, SSO login and the Figma integration come with the separate `hashtagcms-extended` package.

### What are the system requirements?

- Laravel 13+
- PHP 8.3+ (8.4+ for the `create-app` starter kit)
- MySQL 5.7+, MariaDB 10.3+, PostgreSQL or SQLite (MongoDB with the Extended package)
- Node.js 22.22.3+ or 24.15+ (only to rebuild assets)

### Can I use HashtagCMS for commercial projects?

Yes, HashtagCMS is released under the MIT license, which allows commercial use.

---

## Installation & Setup

### How do I install HashtagCMS?

The fastest way is the starter kit, a Laravel app with HashtagCMS already added. Set the database in `.env`, then:

```bash
composer create-project hashtagcms/create-app mysite
cd mysite
php artisan cms:install --admin-email=you@example.com
```

Or add it to a Laravel app (new or existing):

```bash
composer create-project laravel/laravel mysite
cd mysite
composer require hashtagcms/hashtagcms
php artisan cms:install
```

Plain `cms:install` (no `--admin-email`) leaves the site details and your admin to the wizard at `/install`.

See the [Installation Guide](02-installation.md) for detailed instructions.

### The installation fails with "database connection error"

Check your `.env` file and ensure:
1. Database credentials are correct
2. Database exists
3. Database server is running
4. PHP PDO extension is installed

### Installation fails with "Table 'cache' doesn't exist" or similar table error
During installation or first run, if you see an error like `Table 'packagestesting.cache' doesn't exist`, this is often due to a circular dependency where the application tries to use the database cache before the tables are created.

**Solution:**
Temporarily change the cache driver to `file` in your `.env` file:
```env
CACHE_STORE=file
```
After the install, you can switch it back to `database` if desired. (The browser installer already uses the `file`
session driver until the tables exist.)

### "Installation in progress" when I open /install

Only the first browser that opened `/install` can finish it. If that browser is closed or on another machine, run
`php artisan cms:install-unlock`, then open `/install` again. An unused claim also lapses after 30 minutes
(`HTCMS_INSTALLER_CLAIM_MINUTES`). You can also finish from the terminal:
`php artisan cms:install --admin-email=you@example.com`.

### How do I reset the admin password?

Sign in as another admin and change it in **Admin > Authors**, or use **Forgot password** on `/login` (it needs
working mail). Or use Laravel Tinker:
```bash
php artisan tinker
```

Then run:
```php
$user = \App\Models\User::where('email', 'you@example.com')->first(); // the admin e-mail you chose at install
$user->password = bcrypt('new_password');
$user->save();
```

### Can I install HashtagCMS on shared hosting?

Yes, but ensure your hosting meets the system requirements. You may need to configure the web server to point to the `public` directory.

---

## Features & Functionality

### What is the difference between categories and pages?

- **Categories**: Organize content and define URL structure. They can contain multiple modules and pages.
- **Pages**: Individual content items (blog posts, articles, etc.) that belong to categories.

### How many module types are available?

Seven module types:
1. **Static**: Content from CMS database
2. **Query**: Custom database queries
3. **Service**: External API calls
4. **Custom**: Custom logic
5. **QueryService**: Combination of query and service
6. **UrlService**: Dynamic service calls
7. **ServiceLater**: Gives the view the service URL, so the browser loads the data after the page

See [Module Types](35-module-types.md) for details.

### Can I create custom module types?

Yes, you can extend the module system by creating custom module loaders. See [Custom Modules](14-custom-modules.md).

### How do I add a new language?

1. Add the language to the site in **Admin > Sites > Site Settings > Languages** (the languages list is under
   **Admin > Localization > Language**), or run `php artisan cms:language-install fr --site-id=1`
2. The new language starts with a copy of the existing content; translate it in each record's language tab

See the guide [A blog in two languages](guides/multi-language-blog.md).

### How do I create a multi-site setup?

1. Create a new site in **Admin > Sites** with its own **Domain** (a request finds its site by domain)
2. Point the domain at the same app; use the `domains` map in `config/hashtagcms.php` only for extra domains
3. Copy the first site's setup with the Site Cloner, or add categories, modules and content

See the guide [A second site on its own domain](guides/second-site.md) and the

[Multi-Site Guide](05-multisite.md).

---

## API & Headless CMS

### Can I use HashtagCMS as a headless CMS?

Yes! HashtagCMS has a complete RESTful API. See [API & Headless CMS Guide](13-api-headless.md).

### Do public APIs require an API secret?

No. Public APIs (like `/configs/v1/site-configs` and `/sites/v1/load-data`) do not require an API secret key. Access is open and resolved via the site context parameter (`site`).

### What authentication method does the API use?

Laravel Sanctum for token-based authentication.

### Can I use HashtagCMS with React/Vue/Angular?

Yes! The API is framework-agnostic. See examples in the [API Guide](13-api-headless.md).

### How do I handle CORS for API requests?

Configure CORS in `config/cors.php`:

```php
'paths' => ['api/*'],
'allowed_origins' => ['https://your-frontend.com'],
```

---

## Themes & Templates

### Where are theme files located?

```
resources/views/vendor/hashtagcms/fe/{theme-name}/
```

### How do I create a custom theme?

1. Publish views: `php artisan vendor:publish --tag=hashtagcms.views.frontend`
2. Copy the default theme folder
3. Customize the templates
4. Register the theme in the database

See [Themes Guide](11-themes.md).

### Can I use my own CSS framework?

Yes, you can use any CSS framework (Bootstrap, Tailwind, etc.) in your theme templates.

### How do I override a specific view?

Publish the views and edit the files in:
```
resources/views/vendor/hashtagcms/
```

---

## Content Management

### How do I upload images?

1. Go to **Admin → Galleries**
2. Click **Upload**
3. Select images
4. Add tags and descriptions

### What image formats are supported?

JPG, JPEG, PNG, GIF, WebP, AVIF, BMP, ICO and TIFF (plus video, audio, PDF, office and font files). SVG is refused
by default, because an SVG can carry script; see [Media](12-media.md#allowed-file-types).

### How do I create a blog?

1. Create a "Blog" category
2. Assign a theme to the category
3. Create a blog list module
4. Create blog posts in **Admin > Blogs**

### Can I schedule posts for future publication?

Yes. Set **Publish At** (and optionally **Expire At**) on the page or category. See [Content Scheduling](39-content-scheduling.md).

### How do I add a contact form?

The default theme has a contact module, and the API has `POST /api/hashtagcms/public/common/v1/contact`
(`name`, `email`, `comment`). Submissions show under **Admin > Contacts**. For your own form, post to that endpoint.

---

## Users & Permissions

### How do I create user roles?

1. Go to **Admin > Roles** and add the role
2. Tick its permissions in **Admin > Roles Rights**
3. Give users the role, and grant them modules (optionally read-only) in **Admin > Authors > Permissions**

See [Users & Permissions](16-users-permissions.md).

### Can users have different permissions per site?

A user is limited to the sites assigned to them (`site_user`); within those sites, their role and module grants
apply. A super-admin has every site.

### How do I restrict access to specific content?

Tick **Required Login** on a category (members only), or add middleware with `additional_middleware` in
`config/hashtagcms.php`.

---

## Performance & Optimization

### How do I enable caching?

Caching is on by default (`HASHTAGCMS_ENABLE_CACHE`, `HASHTAGCMS_API_CACHE_ENABLED`). Use Redis as the cache store,
and run `php artisan config:cache` and `php artisan route:cache` in production. See [Caching](38-caching.md).

### My site is slow. How can I optimize it?

1. Enable caching
2. Optimize database queries
3. Use a CDN for assets
4. Enable OPcache
5. Use queue workers for heavy tasks
6. Optimize images

See [Performance Optimization](28-performance.md).

### How do I clear all caches?

```bash
php artisan cache:clear
php artisan config:clear
php artisan route:clear
php artisan view:clear
```

---

## Database & Data

### Can I use PostgreSQL instead of MySQL?

Yes. MySQL, MariaDB, PostgreSQL and SQLite all work: set `DB_CONNECTION` to `mysql`, `mariadb`, `pgsql` or
`sqlite`. SQLite needs no database server and suits a demo or a small site.

### How do I backup my data?

```bash
php artisan cms:exportdata
```

This exports all data to **PHP Seeder files** in `database/seeders/`.

### How do I restore from backup?

```bash
php artisan cms:importdata
```

This acts as a wrapper for `db:seed` to populate your database from the generated seeders.

### Can I use MongoDB?

Yes, with the **Extended** version. See [MongoDB Support](19-mongodb.md).

---

## Advanced Features

### Is HashtagCMS free?

Yes. Everything in this repository is open source (MIT), with no limit on users or sites.

### How do I get MongoDB, SSO or the Figma integration?

They come with the separate `hashtagcms-extended` package; install it and follow its own README. See the [Feature Guide](18-feature-guide.md).

---

## Troubleshooting

### I get a 404 error on all pages

1. Check `.htaccess` file exists in public directory
2. Enable `mod_rewrite` for Apache
3. Clear route cache: `php artisan route:clear`
4. Check web server configuration

### Assets (CSS/JS) are not loading

1. Publish assets: `php artisan vendor:publish --tag=hashtagcms.assets`
2. For uploaded images that answer 403, run `php artisan storage:link`
3. Check `APP_URL` in `.env`
4. Clear browser cache

### I can't login to admin panel

1. Clear browser cookies
2. Check database connection
3. Verify user exists in database
4. Reset password using Tinker

### Module data is not displaying

1. Check module is published
2. Verify module assignment to category
3. Check view file exists
4. Clear view cache: `php artisan view:clear`

### API returns 401 Unauthorized

1. For protected endpoints (`/user/...`, `/private/...`), include the Bearer token from login
2. Send `Accept: application/json`, so a missing token answers JSON 401 instead of a redirect
3. Verify token hasn't expired
4. Check CORS configuration

---

## Development

### How do I create a custom controller?

```bash
php artisan cms:controller MyController
```

### How do I create a custom model?

```bash
php artisan cms:model MyModel
```

### Can I extend the admin panel?

Yes. Run `php artisan cms:module` to create an admin module (controller, model, views and its menu entry). See
[Backend Development](24-backend-dev.md) and [Creating a Package](44-creating-a-package.md).

### How do I add custom routes?

Add routes to `routes/web.php` or `routes/api.php` as usual in Laravel.

### Can I use HashtagCMS with Livewire?

Yes, HashtagCMS is compatible with Livewire.

---

## Deployment

### How do I deploy to production?

1. Set `APP_ENV=production` in `.env`
2. Set `APP_DEBUG=false`
3. Run `php artisan config:cache`
4. Run `php artisan route:cache`
5. Run `php artisan view:cache`
6. Run `npm run build`
7. Set proper file permissions

See [Deployment Guide](27-deployment.md).

### What are the recommended server settings?

- PHP memory_limit: 256M or higher
- PHP max_execution_time: 60 or higher
- PHP upload_max_filesize: 20M or higher
- Enable OPcache
- Use PHP-FPM for better performance

### Can I use HashtagCMS with Docker?

Yes. The [create-app](https://github.com/hashtagcms/create-app) starter kit comes with a Docker setup
(`./cms build`). See [Installation](02-installation.md).

---

## Migration & Updates

### How do I update HashtagCMS?

Read the **Upgrading** notes in the [changelog](../changelog.md) for each version you skip, then:

```bash
# Backup data first
php artisan cms:exportdata

# Update package
composer update hashtagcms/hashtagcms

# See what this version needs, with the command for each step (changes nothing)
php artisan cms:upgrade-check

# Run migrations
php artisan migrate

# Publish new assets and bump their version
php artisan vendor:publish --tag=hashtagcms.assets --force
php artisan cms:version-bump

# Clear caches
php artisan cache:clear
php artisan config:clear
php artisan view:clear
```

### Will updates break my customizations?

Published views and configs won't be overwritten unless you use `--force`. Always backup before updating.

### How do I migrate from another CMS?

Create custom import scripts using the `cms:importdata` command as a reference.

---

## Security

### Is HashtagCMS secure?

HashtagCMS follows Laravel security best practices including:
- CSRF protection
- XSS prevention
- SQL injection protection
- Password hashing
- Secure authentication

### How do I secure the admin panel?

1. Use strong passwords
2. Enable 2FA (custom implementation)
3. Restrict admin access by IP
4. Use HTTPS
5. Keep software updated

### How do I report security vulnerabilities?

Email security issues to hashtagcms.org@gmail.com instead of using the issue tracker.

---

## Support

### Where can I get help?

1. Check this FAQ
2. Review [Troubleshooting Guide](29-troubleshooting.md)
3. Check GitHub issues
4. Contact support: hashtagcms.org@gmail.com

### Is there a community forum?

Check the GitHub repository for discussions and community support.

### Do you offer advanced support?

Yes, reach out via email for advanced support options.

---

## Contributing

### Can I contribute to HashtagCMS?

Yes! Contributions are welcome. See [contributing.md](../contributing.md) for guidelines.

### How do I report bugs?

Open an issue on GitHub: https://github.com/hashtagcms/hashtagcms/issues

### How do I suggest new features?

Open a feature request on GitHub or email hashtagcms.org@gmail.com.

---

## Additional Resources

- [Installation Guide](02-installation.md)
- [Quick Start](03-quick-start.md)
- [API Documentation](13-api-headless.md)
- [Troubleshooting](29-troubleshooting.md)
- [GitHub Repository](https://github.com/hashtagcms/hashtagcms)
