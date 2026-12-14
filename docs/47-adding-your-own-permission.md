# Adding Your Own Permission

The admin panel ships with seven permissions: `read`, `edit`, `delete`, `approve`, `publish`, `download` and
`clear-cache`.
You can add your own, such as `export`, `duplicate` or `assign`, without changing any HashtagCMS code.
This page shows how. The Java edition works the same way; see its `docs/17-admin-permissions.md`.

## How a permission check works

Every check in the admin panel goes through one place, `HashtagCms\Core\Policies\AdminAccess::allows()`.
`checkPolicy()`, `$this->can()`, `$this->authorize()`, `@can` in Blade, `$user->can()` and the
`#[AdminAction]` mark all end there, so they always agree. A check runs in this order:

1. No signed-in user: refused.
2. A super admin or admin: allowed.
3. The module must be granted to the user (Admin > Authors > Permissions, table `cms_permissions`).
4. A **read-only** grant allows only the actions in `hashtagcmsadmin.permissions.readonly_actions`
   (default `read` and `download`). Everything else is refused, whatever the role allows.
5. The user's role must hold the permission (Admin > Roles rights, table `permission_role`).
6. When a record is checked, a contributor must own it (`insert_by`, else `user_id`).

Steps 5 and 6 are the policy for `CmsPermission` (`CmsPolicy`, built on `BaseCmsPolicy`). Its `__call()`
handles any permission name, so a new permission needs no new policy method.

## Step 1: add the permission

In **Admin > Permissions**, add a row with the name you will use in code, such as `export`.
Then tick it for the roles that should have it in **Admin > Roles rights**.

A package can add it from a listener of `HashtagCms\Events\HashtagCmsInstalled` instead
(see [Creating a Package](44-creating-a-package.md)).

Permission names are read once when the app boots. After adding one while the app runs, clear the
permission cache if you turned it on (`hashtagcmsadmin.permissions.cache_ttl`), or restart PHP-FPM.

## Step 2: protect the controller method

Mark the method with the permission it needs. The admin router checks it before the method runs and
answers a refusal with a 403:

```php
use HashtagCms\Core\Attributes\AdminAction;

class ReportController extends BaseAdminController
{
    #[AdminAction('export')]
    public function export()
    {
        // only users who may export in this module get here
    }
}
```

The mark is inherited: if you override a marked method in a subclass, the check still runs.
A method without the mark is not checked by the router, so check it in the method itself.

## Step 3: check inside code, when you need to

```php
if ($this->can('export')) { ... }              // true or false
if ($this->can('edit', $page)) { ... }         // for one record (contributor ownership)
$this->authorize('export');                    // Laravel's own: throws, answered with a 403
$this->checkPolicy('export', $record);         // the older name, same answer
auth()->user()->can('export');                 // anywhere in an admin request
```

Inside the admin panel, a permission name asked through Laravel's Gate (`can()`, `authorize()`, `@can`)
is answered for the module the request is for. Abilities that are not permission names, and checks
outside the admin panel, are left to Laravel, so your app's own Gates are not affected.

## Step 4: show or hide things in Blade

```blade
@can('export')
    <a href="{{ htcms_admin_path('report/export') }}">Export</a>
@endcan

@can('edit', $page)
    <button>Edit</button>
@endcan
```

The listing's Download button already works this way: it shows only when `show_download_button` is on
and the user may `download` in the module.

## Read-only grants

A module granted read-only lets the user look and nothing more. To let read-only users use one of your
actions too, add it to the list:

```php
// config/hashtagcmsadmin.php
'permissions' => [
    'readonly_actions' => ['read', 'download', 'export'],
],
```

## Your own rules for a module

Steps 5 and 6 come from the policy registered for `CmsPermission`. To change them, extend
`BaseCmsPolicy` (see `src/Core/Policies/CustomModulePolicy.php.example`), register it for
`CmsPermission` in your `AuthServiceProvider`, and call `$this->canPerform()` for the standard answer.
Admins pass before the policy is asked.

## The built-in Download

Download (the listing's CSV export) needs the `download` permission since 3.1.3; it used to need `read`.
The seed gives `download` to every role that has `read`, and the migration
`2026_12_06_000000_add_download_permission` does the same on an installed site, so nobody loses it.
To stop a role from downloading, untick `download` for it in Roles rights.

## Clearing the cache over the API

`clear-cache` (since 3.1.5) is not an admin-module action: it lets a Staff user who is not an admin call the
private cache API (`/api/hashtagcms/private/cache/v1/*`, Sanctum token). Admins can always call it. The seed and the
migration `2026_12_14_000000_add_clear_cache_permission` give it to no role, so nobody gains access until you tick
`clear-cache` for a role in Roles rights.
