<?php

namespace App\Support;

/**
 * Links to static files under public/ with a version that changes when the file does.
 *
 * The host serves css and js with a 30-day max-age, so a stylesheet replaced in place kept
 * being served from the browser's cache and the page rendered with the old layout. The
 * version is the file's own modification time: replacing the file on the host changes it,
 * so no deploy step and no git checkout on the server is needed to bust the cache.
 */
class Assets
{
    public static function url(string $path): string
    {
        $path = ltrim($path, '/');
        $file = public_path($path);

        // A missing file still gets a link, so a wrong path fails as a 404 in the browser
        // instead of disappearing from the page.
        return asset($path).(is_file($file) ? '?v='.filemtime($file) : '');
    }
}
