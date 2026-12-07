# A second site on its own domain, in 10 minutes

You will run a second website, "My Shop", from the same HashtagCMS install, the same database and the same admin.
It gets its own address, its own posts and its own settings, and starts as a copy of your first site's structure.
On your machine it runs at `http://shop.localhost:8000` next to `http://localhost:8000`.

Start from a running install: see [Before you start](README.md#before-you-start-a-local-install-in-two-minutes).
Sign in at <http://localhost:8000/admin> as the admin you created at install: an admin manages every site.

## How HashtagCMS picks the site

Each site has a **Domain**. For every request, HashtagCMS looks for the site whose domain is the request's host
(`shop.example.com`), or its full address (`https://shop.example.com`), and serves that site. Content, categories,
modules, themes and settings all belong to one site, so the two sites never see each other's posts.

API calls do not use the domain: they name the site with its **Context** (`site=shop`).

## 1. Create the site

1. Go to **Sites** and click **Add New**.
2. Fill in:
   - **Site Branding Name**: `Shop`
   - **Title**: `My Shop`
   - **Primary Domain**: `shop.localhost`. In production this is the real host name, such as `shop.example.com`.
   - **Application Context**: `shop`. A short, unique name; the API uses it.
3. Click **Save**.

## 2. Copy the first site into it

A new site is empty. The site copier gives it the same platforms, languages, theme, categories and modules as an
existing site, so it works at once. Posts and pages are not copied: the new site starts with no content.

1. Go to **Sites** and click the copy button in the toolbar, next to **Add New** (it opens the **Site Copier**,
   `/admin/site/copysite`).
2. **Copy from (source)**: your first site. **Copy to (destination)**: `Shop`.
3. Click **Initialize Copy**.

The page lists what was copied, such as "9 categories copied" and "27 modules copied".

Open <http://shop.localhost:8000/blog>. It is the shop's own blog, with no posts yet. Browsers send any
`*.localhost` address to your own machine, so no hosts-file change is needed; with `curl`, use
`curl -H "Host: shop.localhost" http://localhost:8000/blog` if your `curl` does not resolve it.

## 3. Switch the admin to the shop

The admin works on one site at a time. The site switcher is at the top of the admin, next to your name.

> **admin-ui-kit 2.0.7 and earlier:** the switcher first shows the list of sites it saved in your browser, and
> refreshes it when you click it. If **Shop** is missing the first time you open it, close it and open it again.

## 4. Write a post on the shop

With the admin on **Shop**:

1. Go to **Blogs** and click **Add New**.
2. Fill in **Name** `Shop news`, **Content Category** `Blog`, **Target Platform** `Desktop`, **Full Page Body
   Content** `Only on the shop.`, and switch on **Launch Status**.
3. Click **Save**.

## Check it

| Open | You see |
|------|---------|
| <http://shop.localhost:8000/blog> | **Shop news**, and none of the first site's posts |
| <http://shop.localhost:8000/blog/shop-news> | "Only on the shop." |
| <http://localhost:8000/blog> | The first site's posts, without **Shop news** |
| <http://localhost:8000/blog/shop-news> | 404: the post belongs to the shop |

The API shows the same split:

```bash
curl "http://localhost:8000/api/hashtagcms/public/sites/v1/blog/latests?site=shop"
```

If you did the [multi-language guide](multi-language-blog.md) first, the shop has French too, with the translated
category names: try <http://shop.localhost:8000/fr/blog>.

## Going to production

- Point each domain's DNS at the same server, and add each domain to your web server (an nginx `server_name`, or
  one virtual host each). HashtagCMS does the rest.
- **One site on several domains**, such as `www.example.com` and `example.com`: add the extra domains to `domains`
  in `config/hashtagcms.php`, each pointing at the site's context:

  ```php
  'domains' => [
      'example.com' => 'shop',
  ],
  ```

- **Each site can look different.** Themes, categories and modules belong to the site, so change the shop's theme
  in its **Site Settings → Themes** without touching the first site.

## Next

- [A headless blog frontend](headless-blog-frontend.md): one frontend per site, each with its own `SITE`.
- [Multi-site reference](../05-multisite.md) and [Site cloner](../42-site-cloner.md).
