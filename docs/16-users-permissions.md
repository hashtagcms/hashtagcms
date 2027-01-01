# User Management & Permissions

HashtagCMS comes with a robust RBAC (Role-Based Access Control) system.

## Roles

HashtagCMS uses a predefined set of roles to manage administrative access:

- **Super-admin**: Has absolute access to every part of the system, including all sites, global configurations, and license management.
- **Admin**: Has full access (Read, Edit, Delete, Approve, Publish, Download) to all enabled cms modules within their assigned sites.
- **Editor**: Can manage content (Read, Edit, Delete, Approve, Publish, Download) created by **any user** within their assigned sites and cms modules.
- **Contributor**: Can manage content (Read, Edit, Delete, Approve, Publish, Download) but **only their own content**.
- **Approver**: Focused on the publication workflow; has Read, Approve, Publish and Download permissions.
- **ReadOnly**: Has view-only (Read, Download) access to the cms modules they are authorized to see.

## Who can manage whom

One rule covers people and roles: **you can only manage people and roles ranked below you.** It lives in one class,
`HashtagCms\Core\Policies\StaffRules` (Java: `org.hashtagcms.admin.service.StaffRules`, same rules).

| Rank | Who |
|---|---|
| 3 Super admin | role `super-admin` or `super-duper-admin` |
| 2 Admin | role `admin` |
| 1 Staff | any other role (editor, approver, contributor, ReadOnly, your own), or user type Staff |
| 0 Visitor | everyone else |

A role has the rank of its name in the same way: the super admin roles 3, `admin` 2, every other role 1.

| | Super admin | Admin | Staff with the Authors or Roles module |
|---|---|---|---|
| Create, edit, delete a person | anyone | staff and visitors, only on sites the admin manages | visitors only |
| Give roles | any role | staff roles only | none |
| Give sites | any site | only sites the admin manages | only sites they manage |
| Change module permissions | anyone else | staff on their sites | visitors only |
| Create, edit, delete a role | any, but see below | staff roles only | none |
| Their own name, e-mail, password | yes | yes | yes |
| Their own roles, sites, user type, module permissions | yes, but see below | no | no |
| Delete their own account | no | no | no |

So an admin can never become a super admin, or make someone else an admin: only a super admin gives the admin roles.
A super admin may change their own roles, sites, user type and module permissions. The last super admin cannot
remove their own super admin role or Staff type (make someone else a super admin first), so the panel never
locks everyone out. Nobody can delete their own account. The
super admin roles cannot be deleted or renamed, not even by a super admin.

A person who also works on a site you do not manage is out of your reach: ask a super admin. These rules only narrow
the usual checks: you still need the Authors or Roles module, and its edit or delete right, first.

## Module grants and read-only

A user who is not an admin sees only the modules granted to them (Admin > Authors > Permissions).
A grant can be marked **read-only**: the user can then look (`read`, and `download` by default) but not
edit, delete, publish or approve, whatever their role allows. The actions a read-only grant still allows
are set in `hashtagcmsadmin.permissions.readonly_actions`.

To add permissions of your own (such as `export`), see [Adding Your Own Permission](47-adding-your-own-permission.md).

The `clear-cache` permission (since 3.1.5) lets a Staff user who is not an admin use the private cache API; no role
has it by default. See [Clearing the cache over the API](47-adding-your-own-permission.md#clearing-the-cache-over-the-api).


## Managing Users
1.  **Users** (table `users`): The authentication record.
2.  **Profiles** (table `user_profiles`): Extended data (avatar, bio).

## Site-Specific Access
A user can be assigned to **Site A** but blocked from **Site B**.
This is controlled in the `site_user` pivot table.

## Frontend Members vs Backend Authors
HashtagCMS keeps everyone in the same `users` table and tells them apart by `user_type`:
1.  **Staff**: people who sign in to `/admin`. Created in **Admin > Authors** (or by the installer, for the first
    admin). What they can do comes from their role, their module grants and their sites.
2.  **Visitor**: people who register on the website (`/register`) or through the API
    (`POST /api/hashtagcms/public/user/v1/register`). They get no role and cannot open `/admin` (`403`) or the private
    API. A visitor account cannot be turned into staff from the frontend.

## Admin sign-in
Staff sign in at `{admin}/login` (default `/admin/login`; the prefix is `hashtagcmsadmin.cmsInfo.base_path`). A guest
who opens any admin page is sent there with `?redirect=` and comes back to that page after signing in (only a path on
the same site is followed); an AJAX or JSON call gets `401` instead. Only `Staff` accounts can sign in there, with 5
tries a minute per e-mail and address. **Forgot password?** (`{admin}/password/forgot`) mails a reset link to
`{admin}/password/reset/{token}` for Staff only, with the same answer for every e-mail. Sign out posts to
`{admin}/logout`. The page is `resources/views/be/modern/auth/index.blade.php`; publish the admin views to change it.

## Passwords
- **Password reset** (`/password/forgot` and the API's `password/forgot`) always gives the same answer, whether or not
  an account uses the e-mail, so the form does not show who is registered. The link is mailed; if mail is not set up,
  see `mail_fallback` in the [Configuration Reference](32-config-reference.md).
- A new password signs the user out of their other sessions and revokes their API tokens.
- To change a staff password, use **Admin > Authors**; an empty password field there keeps the current one.

## Records that can't be deleted

Some records hold HashtagCMS together, so the admin refuses to delete them and says why (same rules in the PHP and Java editions). This applies to the module's delete button and to Site Settings' "Remove selected".

| What | Why |
|------|-----|
| Site 1, user 1, language 1, platform 1 | The installer, the `cms` commands and the fallbacks use them. |
| A site's default language, platform, theme and category | The site can't render without them. Choose another default for the site first. |
| A theme that a category still uses | Give those categories another theme first. |
| A hook that a module placement or a theme's skeleton still uses | Remove it from those first. |
| A menu item that still has items inside it | Move or delete those first. |
| A category property that categories of another site have | All sites share the properties. Edit it to take it from this site only. |
| The core admin modules (Dashboard, Sites, CMS Modules, Authors, Roles, Roles Rights) and the menus that hold them | Without them you could lock yourself out of the admin. |
| The site property `site_installed` | It keeps the installer closed. |

The "keep at least N records" rule (`minResults`) still applies on top of this. Editing these records is not affected.
