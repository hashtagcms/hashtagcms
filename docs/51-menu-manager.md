# Menu Manager

Since 3.1.6. Menu Manager keeps the menus of a website: its header, its footer or any other you name. Open it in the admin
under **Layout > Menu Manager**. (The left menu of the admin itself is **Settings > CMS Modules**.)

## Add a menu
A menu is the items that have the same **Menu Group**. There is nothing to create first: add an item, and type the name.

| Field | What it is |
|---|---|
| **Page** | The page the item is for, as a name of your own. Empty is every page. See [Items for one page](#items-for-one-page). |
| **Choose Existing Group** | Fills in Menu Group with a menu you already have. |
| **Menu Group** | `header`, `footer` or a name of your own (letters, numbers, `-` and `_`). |
| **Parent** | The item this one is inside. *None* puts it at the top level. Menus have two levels. |
| **Name** | The text of the link. |
| **Choose Platform** | Shows the item on this platform only, or on *Every platform*. |
| **Link Rewrite** | `/blog` for a page of this site, or `https://...` for another site. Leave it empty for a dropdown or a heading. |
| **Mobile Action** | What a mobile app does when the item is tapped. The website does not use it. |
| **Icon CSS/Appearance** | CSS classes, such as `fa fa-home`, for an icon before the name. |
| **Icon** | A jpg or png shown before the name, instead of the icon CSS. |
| **Link Tag Image** | A small jpg or png shown after the name, such as a "New" tag. |
| **Menu Type** | *Link*, or *Module* to show one of the site's modules in the item. |
| **Module Alias** | The module to show. Type two letters to search the site's modules. |
| **Module Tag** | For a theme or an app that looks modules up by a tag instead of the alias. A module item needs one of the two. |
| **Menu Category** | A name of your own to group items by. |
| **Target Version** | The app version the item is for. The website does not use it. |
| **Login Required** | Only visitors who are signed in see the item, and the items inside it. It does not protect the page itself. |
| **Published** | An unpublished item is not shown, and neither are the items inside it. |

A new item goes last in its menu, or in the section it is inside. The **sort** icon opens a page where you drag the items of one
menu into order.

An item that has items inside it can't be deleted: move or delete those first.

**Sites.** Each site has its own menus. [Site Cloner](42-site-cloner.md) does not copy them.

**Languages.** A new item gets its name in every language of the site. To translate it, switch the admin's language and edit
the item. An item without a name in the page's language shows the one in the site's default language.

## Show a menu in a theme
The bundled theme's header shows the menu `header`, and its footer the menu `footer`. Without a `header` menu the header
lists the site's categories, as before 3.1.6.

In your own views, `htcms_get_menu()` returns the published items in order:

```php
@foreach (htcms_get_menu('header') as $item)
    @if (count($item['child']) > 0)
        <span>{{ $item['name'] }}</span>
        @foreach ($item['child'] as $child)
            <a href="{{ $child['url'] }}">{{ $child['name'] }}</a>
        @endforeach
    @else
        <a href="{{ $item['url'] }}">{{ $item['name'] }}</a>
    @endif
@endforeach
```

`url` is the address to link to, in the page's language and platform. `link` is the path as it was typed. Items for other
platforms, and items that need a login while the visitor has none, are left out. Each item also has:

| Key | Field |
|---|---|
| `icon`, `linkTagImage` | The address of the image, or an empty text |
| `iconCss` | Icon CSS/Appearance |
| `type` | `link` or `module` |
| `moduleAlias`, `moduleTag` | Module Alias, Module Tag |
| `page`, `category` | Page, Menu Category |
| `mobileAction`, `targetVersion` | Mobile Action, Target Version |
| `loginRequired` | `true` or `false` |

The bundled header and footer show the icons and tag images. An item of the type Module opens its module in the header's
dropdown, and shows it under the item's name in the footer. In your own view:

```php
@if ($item['type'] === 'module')
    {!! htcms_get_module_html($item['moduleAlias']) !!}
@endif
```

### Items for one page
`htcms_get_menu('header', 'offers')` returns the top-level items whose Page is `offers` and those without a page. Without
the second argument it returns the items of every page, which is what the bundled theme does.

A menu that doesn't exist is an empty array.

Elsewhere in your code, use `MenuManager::tree($group, $siteId, $langId)`.

## Read the menus from an app or a headless frontend
`GET /api/hashtagcms/public/sites/v1/menus?site=web` returns every menu of the site by name, with the keys above:

```json
{
    "data": {
        "header": [
            { "id": 1, "name": "Blog", "link": "/blog", "type": "link", "loginRequired": false, "url": "https://www.example.com/blog", "child": [] }
        ],
        "footer": []
    }
}
```

`lang`, `platform`, `group` and `page` are optional. Unlike `htcms_get_menu()`, the API also returns the items that need a
login, with `loginRequired: true`: your frontend knows if the visitor is signed in, and leaves them out if not. See the
[API Reference](30-api-reference.md#get-apihashtagcmspublicsitesv1menus).

A HashtagCMS frontend that [loads from an external API](36-external-api-loading.md) needs no code for this:
`htcms_get_menu()` gets the menus from there. An item of the type Module shows nothing on such a frontend.

If your own code changes the tables without the models, call `HashtagCms\Core\Main\MenuLoader::clearCache($siteId)`
afterwards, or the API keeps the old menus for up to an hour.

## Tables
`menu_managers` has the items and `menu_manager_langs` their names. Both have been in every install since the first versions; rows
you already have there show in Menu Manager. 3.1.6 adds the columns `page`, `menu_category`, `mobile_action`, `icons_css`,
`icon`, `link_tag_image`, `target_version`, `login_required` and `platform_id` (the `id` of a row in `platforms`; empty is every
platform). An item for one platform is deleted with it. A column that a site already has under that name is used as it is.

## Next Steps
- [Themes](11-themes.md)
- [Helper Functions](31-helper-functions.md)
