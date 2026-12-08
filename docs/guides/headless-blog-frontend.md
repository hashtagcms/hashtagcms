# A headless blog frontend, in 10 minutes

You will build a blog frontend in one HTML file, with no framework and no build step, that reads its posts from the
HashtagCMS API. Editors keep writing in the HashtagCMS admin; the frontend can live anywhere, on another server, a
CDN, or inside a React, Vue or mobile app.

Start from a running install with a published blog post: the default install has one ("Test Blog"), and the
[multi-language guide](multi-language-blog.md) adds more.

## The four API calls you need

All public endpoints are under `/api/hashtagcms/public`, answer JSON, need no key, and allow calls from any origin
(CORS), so a page on another address can call them. Every call names the site with `site=<context>`.

| Call | Returns |
|------|---------|
| `GET configs/v1/site-configs?site=…` | The site: name, languages, platforms, categories |
| `GET sites/v1/blog/latests?site=…&category=blog&limit=10` | The newest posts of a category |
| `GET sites/v1/blog/story?site=…&category=blog&link_rewrite=hello-world` | One post |
| `GET sites/v1/load-data?site=…&lang=en&platform=web&category=blog` | A whole page: its modules and their data, as the admin placed them |

Add `lang=fr` to any of them for another language (`load-data` always needs `lang`). You can send the values as headers instead (`x-site`, `x-lang`,
`x-platform`).

## 1. Find your site context

In the admin, open **Sites**. The **Context** column is your site's context: an installer-made one looks like
`6b4d95db-55fa-4660-a9ac-4fb2efadb374`. Try it:

```bash
curl "http://localhost:8000/api/hashtagcms/public/configs/v1/site-configs?site=YOUR-SITE-CONTEXT"
```

You get JSON with `site`, `langs`, `categories` and more. A wrong context answers `404` with a message.

## 2. Write the frontend

Make a folder outside your HashtagCMS app, and save this as `index.html` in it. Put your context in `SITE`.

```html
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>My headless blog</title>
  <style>
    body { font-family: system-ui, sans-serif; max-width: 46rem; margin: 2rem auto; padding: 0 1rem; line-height: 1.6; }
    header { display: flex; justify-content: space-between; align-items: center; }
    article { border-bottom: 1px solid #eee; padding: 1rem 0; }
    a { color: #1d4ed8; }
  </style>
</head>
<body>
  <header>
    <h1 id="site-title">Loading…</h1>
    <select id="lang"></select>
  </header>
  <main id="app"></main>

  <script>
    // 1. Point these at your HashtagCMS install.
    const API = 'http://localhost:8000/api/hashtagcms/public';
    const SITE = 'YOUR-SITE-CONTEXT';   // Admin → Sites → the Context column
    const BLOG = 'blog';                // the blog category's link rewrite

    const app = document.getElementById('app');
    const langSelect = document.getElementById('lang');
    let lang = localStorage.getItem('lang') || '';

    async function get(path, params = {}) {
      const query = new URLSearchParams({ site: SITE, ...params });
      if (lang) query.set('lang', lang);
      const res = await fetch(`${API}/${path}?${query}`);
      if (!res.ok) throw new Error(`${res.status} from ${path}`);
      return res.json();
    }

    // 2. Site name and languages come from site-configs.
    async function loadSite() {
      const config = await get('configs/v1/site-configs');
      document.getElementById('site-title').textContent = config.site.title || config.site.name;
      langSelect.innerHTML = '';
      for (const l of config.langs) {
        langSelect.add(new Option(l.name, l.isoCode, false, l.isoCode === lang));
      }
      if (!lang) lang = langSelect.value;
    }

    // 3. The newest posts.
    async function showList() {
      const posts = await get('sites/v1/blog/latests', { category: BLOG, limit: 10 });
      app.innerHTML = '';
      for (const post of posts) {
        const el = document.createElement('article');
        el.innerHTML = '<h2><a></a></h2><small></small>';
        el.querySelector('a').textContent = post.title;
        el.querySelector('a').href = `#/${post.linkRewrite}`;
        el.querySelector('small').textContent = `${post.author ?? ''} · ${post.createdAt}`;
        app.append(el);
      }
      if (!posts.length) app.textContent = 'No posts yet.';
    }

    // 4. One post.
    async function showPost(slug) {
      const post = await get('sites/v1/blog/story', { category: BLOG, link_rewrite: slug });
      app.innerHTML = '<p><a href="#/">← All posts</a></p><h2></h2><div class="body"></div>';
      app.querySelector('h2').textContent = post.title;
      app.querySelector('.body').innerHTML = post.pageContent; // HTML written by your editors in the admin
    }

    async function route() {
      const slug = location.hash.replace(/^#\/?/, '');
      try { slug ? await showPost(slug) : await showList(); }
      catch (e) { app.textContent = 'Could not load: ' + e.message; }
    }

    langSelect.addEventListener('change', () => { lang = langSelect.value; localStorage.setItem('lang', lang); route(); });
    window.addEventListener('hashchange', route);
    loadSite().then(route);
  </script>
</body>
</html>
```

The same file is in [examples/headless-blog/index.html](examples/headless-blog/index.html).

What it does:

- **site-configs** gives the site's title and its languages, which fill the language picker.
- **blog/latests** lists the newest posts. Each post has `title`, `linkRewrite`, `author`, `createdAt`,
  `description` and `pageContent`.
- **blog/story** loads one post when the address is `#/hello-world`.
- The language picker adds `lang=` to every call, so the same page shows the French posts.

## 3. Run it

Serve the folder on another port, so it is a separate site from HashtagCMS:

```bash
python3 -m http.server 5173     # or: npx serve -l 5173
```

Open <http://localhost:5173>. You see your posts; click one to read it, and pick **French** to switch language (if
you did the multi-language guide). Publish a new post in the admin and reload: it appears.

## Going further

- **Whole pages, not only posts.** `load-data` returns a page as the admin built it: the category, its theme, and
  every module placed in each hook, with the module's data (for example `MODULE_HEADER` holds the menu). Your
  frontend decides how to draw each module, by its `alias`. This is how a mobile app or a JavaScript frontend can
  follow layout changes made in **Pages Manager** without a release. `load-data` needs `lang`, `platform` (`web`
  for the default **Desktop** platform) and `category`, which can include the post: `category=blog/hello-world`.
- **Caching.** API answers are cached by HashtagCMS, and saving in the admin clears the cache of what changed. In
  front of the API, a CDN with a short cache time works well.
- **A HashtagCMS frontend that has no database.** The Laravel frontend can itself run from another HashtagCMS's API
  (`HASHTAGCMS_ENABLE_EXTERNAL_API=true`); the Java edition does the same with `htcms.frontend.data.mode=api`. See
  [External API loading](../36-external-api-loading.md).
- **Signing users in** from your frontend: `POST user/v1/register` and `POST user/v1/login` return a token for the
  `/api/hashtagcms/user/...` endpoints. See [API & Headless](../13-api-headless.md).

## Next

- [A second site on its own domain](second-site.md): the same API serves every site; change `SITE` to read another.
- [API reference](../30-api-reference.md).
