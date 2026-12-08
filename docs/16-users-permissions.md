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

## Module grants and read-only

A user who is not an admin sees only the modules granted to them (Admin > Authors > Permissions).
A grant can be marked **read-only**: the user can then look (`read`, and `download` by default) but not
edit, delete, publish or approve, whatever their role allows. The actions a read-only grant still allows
are set in `hashtagcmsadmin.permissions.readonly_actions`.

To add permissions of your own (such as `export`), see [Adding Your Own Permission](47-adding-your-own-permission.md).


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

## Passwords
- **Password reset** (`/password/forgot` and the API's `password/forgot`) always gives the same answer, whether or not
  an account uses the e-mail, so the form does not show who is registered. The link is mailed; if mail is not set up,
  see `mail_fallback` in the [Configuration Reference](32-config-reference.md).
- A new password signs the user out of their other sessions and revokes their API tokens.
- To change a staff password, use **Admin > Authors**; an empty password field there keeps the current one.
