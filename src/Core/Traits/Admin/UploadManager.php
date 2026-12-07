<?php

namespace HashtagCms\Core\Traits\Admin;

use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

trait UploadManager
{
    /**
     * @param  array  $files  // request()->file("key") or request()->allFiles()
     * @param  null  $path
     * @param  bool  $asJson
     * @return array|mixed|null
     */
    protected function upload(string $module = '', $files = [], $path = null, $asJson = false)
    {

        $imageSaved = null;
        $allFiles = $files;

        $hasFiles = ((isset($allFiles) && is_array($allFiles) && count($allFiles) > 0) || ! empty($allFiles)) ? true : false;

        //Save all - when passed data as request()->allFiles()
        if (is_array($files) && $hasFiles) {

            $imageSaved = [];

            //save multiple
            foreach ($allFiles as $key => $images) {

                //Save if multiple
                if (is_array($images)) {

                    foreach ($images as $imgKey => $imgFile) {
                        $imageSaved[$key][] = $this->saveNow($module, $imgFile, $path, $asJson);
                    }

                } else {
                    //Save single image
                    $imageSaved[$key] = $this->saveNow($module, request()->file($key), $path, $asJson);
                }
            }

        } elseif ($hasFiles) {

            //save one - when pass data as file object request()->file('html_input_name')
            $imageSaved = $this->saveNow($module, $files, $path, $asJson);
        }

        return $imageSaved;

    }

    /**
     * @param  null  $path
     * @param  bool  $asJson
     * @return mixed
     */
    private function saveNow(string $module = '', ?UploadedFile $file = null, $path = null, $asJson = false)
    {
        $storedName = '';
        if ($file == null || ($module == '' && $path == null)) {
            return $storedName;
        }
        if ($asJson) {
            self::assertJsonFile($file);
        } else {
            self::assertAllowedFile($file);
        }
        $folder = ($module != '') ? $this->getFolder($module) : $path;
        // The stored name ends in the checked extension, never one guessed from the content.
        $name = $asJson ? Str::uuid().'.json' : Str::random(40).'.'.strtolower($file->getClientOriginalExtension());
        $storedName = Storage::disk(self::mediaDisk())->putFileAs($folder, new File($file->getRealPath()), $name);

        //remove basepath and save only folder and filename
        return str_replace(config('hashtagcmsadmin.media.upload_path').'/', '', $storedName);
    }

    /**
     * The disk uploads are saved on. They are served from /storage/media, which is the `public` disk
     * (storage/app/public, linked by storage:link). A new Laravel app's default disk is `local`, whose root is the
     * private storage/app/private since Laravel 11, so an upload saved there answered 403 for ever.
     *
     * config hashtagcmsadmin.media.disk (env HASHTAGCMS_MEDIA_DISK) names the disk. When it is empty: the app's
     * default disk, except that the default `local` disk becomes `public`. An upload_path that itself starts with
     * "public/" (the older storage/app layout) keeps the default disk, so existing sites save where they always did.
     */
    public static function mediaDisk(): string
    {
        $configured = trim((string) config('hashtagcmsadmin.media.disk', ''));
        if ($configured !== '') {
            return $configured;
        }
        $default = (string) config('filesystems.default', 'local');
        $uploadPath = ltrim((string) config('hashtagcmsadmin.media.upload_path', 'media'), '/');
        if ($default === 'local' && ! str_starts_with($uploadPath, 'public/') && config('filesystems.disks.public') !== null) {
            return 'public';
        }

        return $default;
    }

    /**
     * Extensions an admin upload may have (config hashtagcmsadmin.media.allowed_extensions). Anything else, a .php
     * file above all, is refused: uploads land in public storage, where a server could run or serve them.
     *
     * @return string[]
     */
    public static function allowedUploadExtensions(): array
    {
        $configured = config('hashtagcmsadmin.media.allowed_extensions');
        $list = is_string($configured) ? explode(',', $configured) : (array) $configured;
        $list = array_values(array_filter(array_map(fn ($e) => strtolower(trim((string) $e, " .\t")), $list)));

        return $list ?: self::DEFAULT_UPLOAD_EXTENSIONS;
    }

    /** The same list as the Java edition's MediaStorageService. */
    public const DEFAULT_UPLOAD_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp', 'ico', 'tif', 'tiff',
        'mp4', 'webm', 'mov', 'm4v', 'ogv', 'mp3', 'wav', 'ogg', 'm4a', 'aac', 'flac',
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf',
        'txt', 'csv', 'zip', 'woff', 'woff2', 'ttf', 'otf',
    ];

    /**
     * @throws ValidationException when the file's extension is missing or not allowed
     */
    public static function assertAllowedFile(UploadedFile $file): void
    {
        $ext = strtolower((string) $file->getClientOriginalExtension());
        if ($ext === '' || !in_array($ext, self::allowedUploadExtensions(), true)) {
            throw ValidationException::withMessages([
                'file' => 'File type not allowed: ' . ($ext === '' ? '(none)' : '.' . $ext),
            ]);
        }
    }

    /**
     * A Lottie upload must be a JSON object or array, so a file named .json cannot carry a page.
     *
     * @throws ValidationException
     */
    public static function assertJsonFile(UploadedFile $file): void
    {
        $head = ltrim((string) @file_get_contents($file->getRealPath(), false, null, 0, 1024), "\xEF\xBB\xBF \t\r\n");
        if ($head === '' || ($head[0] !== '{' && $head[0] !== '[')) {
            throw ValidationException::withMessages(['file' => 'File type not allowed: the file is not JSON']);
        }
    }

    /**
     * Get folder for upload
     *
     * @return string
     */
    private function getFolder(string $path, bool $withMonthYear = true, bool $makeIfNotExist = false)
    {
        $month = '';
        $year = '';
        $upload_path = config('hashtagcmsadmin.media.upload_path');
        if ($withMonthYear == true) {
            $time = mktime(0, 0, 0);
            $year = '/'.date('Y', $time).'/';
            $month = strtolower(date('F', $time));
        }
        $path = strtolower($path);
        $folderPath = $upload_path.'/'.$path.$year.$month;

        return $folderPath;
    }
}
