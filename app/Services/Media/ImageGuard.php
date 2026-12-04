<?php

namespace App\Services\Media;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** Avatars, covers and logos: the real bytes must be JPEG, PNG or WebP. A name, a client MIME type or an extension proves nothing. SVG is never accepted. */
class ImageGuard
{
    public const MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public static function assertSafe(UploadedFile $file, string $field): void
    {
        $mime = PostMediaStore::realMime($file);
        $head = (string) @file_get_contents((string) $file->getRealPath(), false, null, 0, 2048);
        $scripty = (bool) preg_match('/<\s*(\?php|script|svg)\b/i', $head);
        if (! in_array($mime, self::MIMES, true) || $scripty) {
            throw ValidationException::withMessages([$field => __('Only JPEG, PNG or WebP images are accepted.')]);
        }
    }
}
