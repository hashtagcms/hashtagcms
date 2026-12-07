# HashtagCMS guides

Short, hands-on guides. Each one starts from a fresh install and ends with something working that you can see in
the browser. Every step was run on HashtagCMS 3.1.3 before it was written down.

| Guide | You build | Time |
|-------|-----------|------|
| [A blog in two languages](multi-language-blog.md) | An English and French blog with a language switcher, at `/blog` and `/fr/blog` | 10 minutes |
| [A headless blog frontend](headless-blog-frontend.md) | A frontend in one HTML file that reads posts from the HashtagCMS API | 10 minutes |
| [A second site on its own domain](second-site.md) | Two sites with their own content, run from one install and one admin | 10 minutes |

The guides build on each other: the headless guide reads the posts from the first guide, and the second-site guide
copies its languages. Each one also works on its own.

## Before you start: a local install in two minutes

You need PHP 8.4 and Composer. SQLite is enough, so you do not need a database server.

```bash
composer create-project hashtagcms/create-app my-site
cd my-site
```

Open `.env` and change three things:

```dotenv
APP_URL=http://localhost:8000

DB_CONNECTION=sqlite
# DB_HOST=db
# DB_PORT=3306
# DB_DATABASE=hashtagcms
# DB_USERNAME=hashtagcms
# DB_PASSWORD=root
```

Comment out the other `DB_` lines as shown: with `DB_DATABASE` left set, SQLite looks for a file of that name. Without
it, the database is `database/database.sqlite`, which the starter kit already has.

`APP_URL` matters: the installer gives your first site the address in `APP_URL`, and HashtagCMS finds the site for
each request by its address. Use the address you will open in the browser.

Install, then start the server:

```bash
php artisan cms:install --admin-email=you@example.com --admin-password='Choose-a-strong-one1!'
php artisan serve
```

Open <http://localhost:8000> for the site and <http://localhost:8000/admin> for the admin. The full installation
guide, with MySQL, PostgreSQL and Docker, is [docs/02-installation.md](../02-installation.md).

## Three words to know

- **Category**: a section of the site with its own URL, such as `/blog`. The modules placed on it decide what the
  page shows.
- **Page** (or **blog post**): one item inside a category, such as `/blog/hello-world`.
- **Site context**: the short, unique name of a site, shown in **Admin → Sites**. API calls name the site with it.

The rest are in [Key terms](../00-index.md#key-terms).
