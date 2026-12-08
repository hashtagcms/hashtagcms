# Media Management

HashtagCMS includes a Gallery/Media Manager for handling file uploads.

## Storage Location
By default, admin uploads are saved on Laravel's `public` disk, in `storage/app/public/media`, and served at
`/storage/media/...` through the `public/storage` link to `storage/app/public`. Both installers make that link
(`php artisan storage:link`); if the server does not allow it, the install still finishes and its last step tells
you to run the command, or to create the link by hand.

- **Disk**: `HASHTAGCMS_MEDIA_DISK` (`hashtagcmsadmin.media.disk`) names the disk uploads go to. Empty means the app's
  default disk, except that Laravel's private `local` disk is replaced by `public`, since uploads must be reachable
  at `/storage/media`. Set it to `s3` (or any disk in `config/filesystems.php`) to keep uploads elsewhere.
- **Folder**: `hashtagcmsadmin.media.upload_path` (`media`).
- **Public path**: `media_path` in `config/hashtagcmsadmin.php` and `config/hashtagcms.php` (`/storage/media`).
- **CDN**: You can change the `http_path` to point to an S3 bucket or CloudFront URL if you offload media.

### Upgrading from 3.1.3 or earlier
On Laravel 11 and later, the default `local` disk is private (`storage/app/private`), so images uploaded before 3.1.4
sit in `storage/app/private/media` and answer 403. Move that folder to `storage/app/public/media`, and run
`php artisan storage:link` if `public/storage` does not exist yet. New installs need neither step.

## The Gallery Concept
Instead of just "uploading an image to a post", HashtagCMS uses **Galleries**.
- You create a gallery (e.g., "Summer Event 2024").
- You upload 20 photos to it, depends on the memory limit.
- You assign this Gallery to a **Page** or **Category**.

This makes it easy to manage reusable assets (like Logo packs, Banner sets).

## Helper Functions

### `htcms_get_image_resource($path)`
Pass the relative DB path, get the full absolute URL.
```php
<img src="{{ htcms_get_image_resource($page->image) }}" />
```
It automatically handles checking if the URL is local or remote (http/https).

## Allowed file types
Uploads land in public storage, so the admin accepts only known file types. Anything else, such as `.php`, `.html` or `.svg`, is refused with "File type not allowed". The file is saved under a random name that ends in its checked extension, never one guessed from its content. A Lottie upload on a festival must be JSON (an object or an array).

The default list matches the Java edition:

- Images: jpg, jpeg, png, gif, webp, avif, bmp, ico, tif, tiff
- Video and audio: mp4, webm, mov, m4v, ogv, mp3, wav, ogg, m4a, aac, flac
- Documents: pdf, doc, docx, xls, xlsx, ppt, pptx, odt, ods, odp, rtf, txt, csv, zip
- Fonts: woff, woff2, ttf, otf

To change it, set `HASHTAGCMS_UPLOAD_ALLOWED_EXTENSIONS=jpg,png,webp` (or `media.allowed_extensions` in `config/hashtagcmsadmin.php`). SVG is left out on purpose: an SVG can carry script that runs on your domain. Add it only if you trust everyone who can upload.

## Image Resizing
HashtagCMS does not resize images or make thumbnails on upload (to preserve quality), but it is recommended to use an image processing service (like Cloudinary or a custom Intervention Image middleware) if you need dynamic thumbnails on the frontend.
