# A blog in two languages, in 10 minutes

You will add French to a fresh HashtagCMS site, translate the blog, and publish a post in both languages. At the
end, `/blog/hello-world` is in English, `/fr/blog/hello-world` is in French, and the site menu has a language
switcher. You write no code.

> **Needs HashtagCMS 3.1.4 or later.** In 3.1.3 and earlier, a new language starts empty, and editing a category in
> it fails with "Trying to access array offset on null".

Start from a fresh install: see [Before you start](README.md#before-you-start-a-local-install-in-two-minutes).
Sign in at <http://localhost:8000/admin>.

## How languages work

Every piece of content, such as a category's name or a post's body, is stored once for each language. When you add
a language, HashtagCMS copies the content of your first language into it, so that the new language works at once and
you translate it piece by piece, instead of starting from empty pages.

A language is only shown on a site that has it switched on. The site then serves it under a URL prefix: English, the
site's default, at `/blog`, and French at `/fr/blog`.

## 1. Add French

1. Go to **Localization → Language** and click **Add New**.
2. Fill in:
   - **Language Name**: `French`
   - **ISO Code**: `fr`. This becomes the URL prefix, `/fr/...`.
   - **Language Code**: `fr-fr`
   - **Lite Date Format**: `d/m/Y`
   - **Full Date Format**: `l j F Y`
   - Leave **right-to-left (RTL)** unticked. Tick it for Arabic, Hebrew or Urdu.
3. Click **Save**.

French now exists, with a copy of all your English content.

## 2. Switch French on for your site

1. Go to **Sites**. In your site's row, click **Site Settings** (the cogs icon).
2. Open the **Languages** tab.
3. Under **Available Languages**, tick **French** and click **Add Selected**.

French moves to **Attached Languages**. Open <http://localhost:8000/fr/blog>: the blog is served in French already,
still with the English text, and the site menu now has a language switcher.

## 3. Translate the blog category

The admin edits one language at a time. The language picker is at the top of every list, next to **Add New**.

1. Go to **Categories** and pick **French** in the language picker.
2. Click **Blog** to edit it.
3. Change **Name** to `Le blog` and **Title** to `Nos derniers articles`. Leave **Link Rewrite** as `blog`: the URL
   path is the same in every language, and the `/fr` prefix picks the language.
4. Click **Save**.

<http://localhost:8000/fr/blog> now has the title "Nos derniers articles", and <http://localhost:8000/blog> keeps
"Find our latest blog".

## 4. Write a post in English

1. Go to **Blogs** and pick **English** in the language picker.
2. Click **Add New** and fill in:
   - **Name**: `Hello world`. **Title** and **Link Rewrite** fill themselves in (`Hello world`, `hello-world`).
   - **Content Category**: `Blog`
   - **Target Platform**: `Desktop`
   - **Full Page Body Content**: `Our first post, in English.`
   - Switch on **Launch Status**, so the post is published.
3. Click **Save**.

The post is at <http://localhost:8000/blog/hello-world>. HashtagCMS also saved it in French, with the same English
text, so `/fr/blog/hello-world` works too.

## 5. Translate the post

1. Still in **Blogs**, pick **French** in the language picker.
2. Click **Hello world** to edit it.
3. Change **Name** and **Title** to `Bonjour le monde`, and **Full Page Body Content** to
   `Notre premier article, en français.` Leave **Link Rewrite** as `hello-world`.
4. Click **Save**.

## Check it

| Open | You see |
|------|---------|
| <http://localhost:8000/blog> | "Find our latest blog", with **Hello world** in the list |
| <http://localhost:8000/blog/hello-world> | "Our first post, in English." |
| <http://localhost:8000/fr/blog> | "Nos derniers articles", with **Bonjour le monde** in the list |
| <http://localhost:8000/fr/blog/hello-world> | "Notre premier article, en français." |

The language switcher in the menu moves between the two. The page's `<html lang>` follows too: `en` on `/blog`,
`fr` on `/fr/blog`.

The same content is in the API, so a mobile app or a JavaScript frontend gets the translation by adding `lang=fr`:

```bash
curl "http://localhost:8000/api/hashtagcms/public/sites/v1/blog/story?site=YOUR-SITE-CONTEXT&lang=fr&category=blog&link_rewrite=hello-world"
```

Your site context is in the **Context** column of **Sites**. The next guide builds a whole frontend on this API.

## Good to know

- **Untranslated content shows the copy.** Anything you have not translated yet shows the text it was copied with,
  in your first language. Nothing breaks while you translate.
- **New content goes to every language.** A category or post you create is saved in all the site's languages, with
  the text you typed. Switch the language picker and edit it to translate.
- **Menus and module titles** are translated the same way: pick the language, then edit the category, page, static
  module (**Layout → Static Modules**) or module property.
- **Right-to-left languages** get `dir="rtl"` on the page when you tick RTL on the language.

## Next

- [A headless blog frontend](headless-blog-frontend.md): show these posts from a frontend in one HTML file.
- [A second site on its own domain](second-site.md): run another site, with these languages, from the same admin.
- [Multi-language reference](../07-multilanguage.md).
