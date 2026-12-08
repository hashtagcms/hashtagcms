# Multi-Site & Multi-Tenancy

HashtagCMS is designed from the ground up to be a true multi-tenant system. You can host unlimited different websites, for different clients, on different domains, all from a single Laravel installation and a single database. You can also create a new site by cloning an existing site.

## How it Works

### Site Context
The system identifies the "current site" by checking the incoming **Domain Name**.
- If a user visits `example.com`, the system looks up the `sites` table for that domain (with or without a port).
- Then the same domain ignoring the scheme, the port and a leading `www.` (`www.example.com:8080` finds `example.com`).
- If no site has it, the `domains` map in `config/hashtagcms.php` is tried (also ignoring port and `www.`), then
  `CONTEXT` from `.env`.
- If the install has only one site, an unknown domain gets that site, with a warning in the log.
- Otherwise the page answers 404 "No site matches this domain (host)".
- It sets the global `site_id` to that record's ID.
- All subsequent database queries are automatically filtered by `where site_id = ?`.

### Shared vs. Isolated Data
- **Users (Authors)**: Can be shared or specific. A user can be an Admin on Site A but have no access to Site B
  (`site_user`): site settings, cloning and categories of another site answer `403`. A super-admin has every site.
- **Modules**: Modules are always site specific. But you can update things in all sites at once if needed. 
- **Themes**: Each site and category can have a completely different theme folder.

## Configuration

To add a new site:
1.  **Admin Panel**: Go to **Sites** -> **Add New**.
2.  **Domain**: Enter the domain (e.g., `myshop.com`).
3.  **Context**: Give it a unique short code (e.g., `myshop`).

See the guide [A second site on its own domain](guides/second-site.md) for a worked example.

### Domain Mapping (Localhost)
If you are developing locally, you can map domains in `config/hashtagcms.php`:

```php
'domains' => [
    'localhost' => 'htcms', // Main site context
    'shop.test' => 'myshop', // Second site context
],
```

## Cross-Origin Resource Sharing (CORS)
Since you are serving multiple domains, you must ensure your API allows requests from them. Update `config/cors.php`:
```php
'allowed_origins' => ['http://example.com', 'http://myshop.com'],
```

## Best Practices
- **Media Separation**: By default, media is stored in `storage/app/public/media` and served at `/storage/media`, shared by all sites. For stricter separation, use another disk (`HASHTAGCMS_MEDIA_DISK`) or customise `upload_path`.
- **API requests name their site**: every API call says which site it wants (`site` or `x-site`, the site's context), so one install serves each site its own data.
