<?php

namespace HashtagCms\Core\Utils;

/**
 * A new Laravel app's routes/web.php answers "/" with Laravel's welcome page, which hides the CMS home page.
 * The installer comments out that one stock route; a routes file that has been changed in any other way is left alone.
 */
class AppWelcomeRoute
{
    /** Laravel's stock welcome route, whatever its spacing. */
    public const PATTERN = '/Route::get\(\s*([\'"])\/\1\s*,\s*function\s*\(\s*\)\s*\{\s*return\s+view\(\s*([\'"])welcome\2\s*\)\s*;\s*\}\s*\)\s*;/';

    public const MARKER = '// HashtagCMS serves "/": Laravel\'s welcome route is commented out.';

    /**
     * @return string "none" (no active welcome route), "updated", or "manual" (could not change it: do it by hand)
     */
    public static function commentOut(?string $path = null): string
    {
        $path = $path ?? config('hashtagcms.host_app.web_routes', base_path('routes/web.php'));
        if (! is_file($path)) {
            return 'none';
        }
        $source = (string) file_get_contents($path);
        $matches = self::activeMatches($source);
        if ($matches === []) {
            return 'none';
        }
        if (count($matches) !== 1 || ! is_writable($path)) {
            return 'manual';
        }

        [$text, $offset] = $matches[0];
        $updated = substr($source, 0, $offset) . self::MARKER . "\n/* " . $text . " */" . substr($source, $offset + strlen($text));

        return @file_put_contents($path, $updated) !== false ? 'updated' : 'manual';
    }

    /**
     * Comment the route out if it can be done, and never stop the install over it.
     *
     * @return string|null null when "/" is free for the CMS, otherwise the warning to show at the end of the install
     */
    public static function commentOutOrWarning(?string $path = null): ?string
    {
        try {
            $result = self::commentOut($path);
        } catch (\Throwable $e) {
            $result = 'manual';
        }

        return $result === 'manual' ? self::manualWarning() : null;
    }

    public static function manualWarning(): string
    {
        return 'HashtagCMS could not change routes/web.php (it is customised or not writable). '
            . 'Laravel\'s welcome page will show instead of your site\'s home page until you do this by hand: '
            . 'open routes/web.php and comment out or remove the route "Route::get(\'/\', function () { return view(\'welcome\'); });".';
    }

    /**
     * The stock welcome routes that are not already inside a comment.
     *
     * @return array<int, array{0: string, 1: int}> each match's text and byte offset
     */
    private static function activeMatches(string $source): array
    {
        if (! preg_match_all(self::PATTERN, $source, $found, PREG_OFFSET_CAPTURE)) {
            return [];
        }
        $active = [];
        foreach ($found[0] as [$text, $offset]) {
            if (! self::insideComment($source, $offset)) {
                $active[] = [$text, $offset];
            }
        }

        return $active;
    }

    /** True when the offset sits inside a block comment, or after "//" or "#" on its line. */
    private static function insideComment(string $source, int $offset): bool
    {
        $before = substr($source, 0, $offset);
        $open = strrpos($before, '/*');
        if ($open !== false && strpos($before, '*/', $open) === false) {
            return true;
        }
        $lineStart = strrpos($before, "\n");
        $line = $lineStart === false ? $before : substr($before, $lineStart + 1);

        return str_contains($line, '//') || str_contains($line, '#');
    }
}
