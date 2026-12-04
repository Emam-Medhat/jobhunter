<?php

namespace App\Services\Media;

use App\Models\Post;
use App\Models\PostMedia;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Phase M1: media on posts, on the local `public` disk.
 * This is not a managed media service: no CDN, no transcoding, no resizing.
 * Files are validated by their real content, stored under a random name, and removed with their post.
 */
class PostMediaStore
{
    public const MAX_IMAGE_BYTES = 5 * 1024 * 1024;
    public const MAX_VIDEO_BYTES = 25 * 1024 * 1024;
    public const MAX_IMAGES = 4;
    public const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    public const VIDEO_MIMES = ['video/mp4', 'video/webm', 'video/quicktime'];

    public static function usedBytes(int $userId): int
    {
        return (int) PostMedia::where('user_id', $userId)->sum('size_bytes');
    }

    public static function quotaBytes(User $user): int
    {
        $mb = (int) (\App\Services\Billing\Billing::planFor($user)->storage_mb ?? 100);

        return max(0, $mb) * 1024 * 1024;
    }

    /** The real MIME type, read from the file's content rather than its name. */
    public static function realMime(UploadedFile $file): ?string
    {
        $path = $file->getRealPath();
        if (! $path || ! is_readable($path)) {
            return null;
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($path);

        return is_string($mime) ? strtolower($mime) : null;
    }

    /** @param array<int, UploadedFile> $files */
    public static function attach(Post $post, User $user, array $files): int
    {
        $files = array_values(array_filter($files));
        if ($files === []) {
            return 0;
        }

        $images = 0;
        $videos = 0;
        $total = 0;
        $checked = [];

        foreach ($files as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }
            $mime = self::realMime($file);
            $size = (int) $file->getSize();

            if (in_array($mime, self::IMAGE_MIMES, true)) {
                $images++;
                if ($size > self::MAX_IMAGE_BYTES) {
                    throw ValidationException::withMessages(['media' => 'Each image must be 5 MB or smaller.']);
                }
            } elseif (in_array($mime, self::VIDEO_MIMES, true)) {
                $videos++;
                if ($size > self::MAX_VIDEO_BYTES) {
                    throw ValidationException::withMessages(['media' => 'A video must be 25 MB or smaller.']);
                }
            } else {
                throw ValidationException::withMessages(['media' => 'Only JPEG, PNG, WebP, GIF images or MP4, WebM, MOV video are accepted.']);
            }

            $checked[] = ['file' => $file, 'mime' => $mime, 'size' => $size, 'kind' => in_array($mime, self::IMAGE_MIMES, true) ? 'image' : 'video'];
            $total += $size;
        }

        if ($images > self::MAX_IMAGES) {
            throw ValidationException::withMessages(['media' => 'A post can carry up to '.self::MAX_IMAGES.' images.']);
        }
        if ($videos > 1) {
            throw ValidationException::withMessages(['media' => 'A post can carry one video.']);
        }
        if ($images > 0 && $videos > 0) {
            throw ValidationException::withMessages(['media' => 'A post carries images or one video, not both.']);
        }

        // Real video check: probe every video before anything is stored. Any probe failure refuses the post's media (fail closed).
        foreach ($checked as $i => $item) {
            if ($item['kind'] !== 'video') { continue; }
            try {
                $checked[$i]['probe'] = VideoProbe::probe($item['file']->getRealPath(), $item['mime']);
            } catch (\RuntimeException $e) {
                throw ValidationException::withMessages(['media' => $e->getMessage()]);
            }
        }

        $quota = self::quotaBytes($user);
        if (self::usedBytes($user->id) + $total > $quota) {
            throw ValidationException::withMessages(['media' => 'This would go over your plan storage of '.round($quota / 1048576).' MB. Delete something first or upgrade.']);
        }

        $position = (int) PostMedia::where('post_id', $post->id)->max('position');
        foreach ($checked as $item) {
            $ext = match ($item['mime']) {
                'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif',
                'video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov', default => 'bin',
            };
            $name = 'posts/'.$user->id.'/'.\Illuminate\Support\Str::random(40).'.'.$ext;
            Storage::disk('public')->put($name, file_get_contents($item['file']->getRealPath()));

            PostMedia::create([
                'post_id' => $post->id, 'user_id' => $user->id, 'kind' => $item['kind'],
                'path' => $name, 'mime' => $item['mime'], 'size_bytes' => $item['size'], 'position' => ++$position,
                'duration_ms' => $item['probe']['duration_ms'] ?? null, 'width' => $item['probe']['width'] ?? null, 'height' => $item['probe']['height'] ?? null,
            ]);
        }

        return count($checked);
    }

    public static function purge(Post $post): void
    {
        foreach (PostMedia::where('post_id', $post->id)->get() as $media) {
            Storage::disk('public')->delete($media->path);
        }
        PostMedia::where('post_id', $post->id)->delete();
    }
}
