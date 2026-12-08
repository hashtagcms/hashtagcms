# Multi-Platform Support

In today's world, content needs to be everywhere: Desktop, Mobile, Smart Watch, or Kiosk. HashtagCMS handles this via **Platforms**.

## What is a Platform?
A "Platform" is a delivery target. The install seeds three, each with a link rewrite that API calls and URLs use:
1.  **Desktop** (`web`): the website, the site's default platform
2.  **Android** (`android`)
3.  **iOS** (`ios`)

Add more under **Admin > Platforms** and attach them to a site in **Site Settings**.

## Why differentiate?
You might want your "Home Page" to look completely different on a Mobile App versus the Website.
- **Website**: Uses a robust "Mega Menu" module.
- **Mobile App**: Uses a lightweight "Hamburger API" module.

In HashtagCMS, you assign modules to a **(Site, Category, Platform)** tuple.
This means for the **Same Category** (e.g., "Home"), you can have:
- **Web Platform**: Assigned Modules A, B, C.
- **iOS Platform**: Assigned Modules X, Y, Z.

## How Detection Works

On the website, the frontend picks the platform from:
1.  **Header**: `x-platform: android`
2.  **URL**: the first part of the path, when it is a platform's link rewrite (`/android/blog`)
3.  **Default**: the site's default platform

The API takes it as `platform=` (or the `x-platform` header). There is no user-agent detection.

## Developing for Platforms
When calling the API:
```
GET /api/hashtagcms/public/sites/v1/load-data-mobile?site=<context>&lang=en&platform=android&category=home
```
The system will strictly return the modules assigned to the "Android" platform for that page. This keeps your mobile payloads small and relevant, avoiding the "over-fetching" problem common in other headless CMSs.
