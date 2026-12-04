<?php

namespace App\Services\Media;

use RuntimeException;

/**
 * Reads an uploaded video with ffprobe (no shell: the path is passed as an argument array). Returns real values read from the file
 * or throws; it never guesses. If ffprobe cannot run, cannot read the file, or times out, the caller must refuse the upload.
 */
class VideoProbe
{
    /** Container names ffprobe reports, per accepted MIME type. */
    private const CONTAINERS = [
        'video/mp4' => ['mp4'], 'video/quicktime' => ['mov'], 'video/webm' => ['webm'],
    ];

    /** @return array{duration_ms:int,width:int,height:int,codec:string} */
    public static function probe(string $path, string $mime): array
    {
        $json = self::run($path);
        $data = json_decode($json, true);
        if (! is_array($data)) {
            throw new RuntimeException(__('This file could not be read as a video.'));
        }

        $names = explode(',', (string) ($data['format']['format_name'] ?? ''));
        if (! array_intersect($names, self::CONTAINERS[$mime] ?? [])) {
            throw new RuntimeException(__('This file is not a real video of the type it claims to be.'));
        }

        $video = collect($data['streams'] ?? [])->first(fn ($s) => ($s['codec_type'] ?? '') === 'video' && (int) ($s['width'] ?? 0) > 0 && (int) ($s['height'] ?? 0) > 0
            && ! (($s['disposition']['attached_pic'] ?? 0) == 1));
        if (! $video) {
            throw new RuntimeException(__('This file has no video track.'));
        }

        $seconds = (float) ($data['format']['duration'] ?? $video['duration'] ?? 0);
        if (! is_finite($seconds) || $seconds <= 0) {
            throw new RuntimeException(__('This video has no readable length.'));
        }
        $max = (int) config('media.video_max_seconds');
        if ($seconds > $max) {
            throw new RuntimeException(__('A video can be at most :seconds seconds long.', ['seconds' => $max]));
        }

        $w = (int) $video['width']; $h = (int) $video['height'];
        $long = (int) config('media.video_max_width'); $short = (int) config('media.video_max_short_side');
        if (max($w, $h) > $long || min($w, $h) > $short) {
            throw new RuntimeException(__('A video can be at most :w by :h pixels.', ['w' => $long, 'h' => $short]));
        }

        return ['duration_ms' => (int) round($seconds * 1000), 'width' => $w, 'height' => $h, 'codec' => (string) ($video['codec_name'] ?? '')];
    }

    private static function run(string $path): string
    {
        $bin = (string) config('media.ffprobe_path');
        $proc = @proc_open([$bin, '-v', 'error', '-print_format', 'json', '-show_format', '-show_streams', '--', $path],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($proc)) {
            throw new RuntimeException(__('Video uploads are unavailable right now because the video checker is not installed.'));
        }
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $out = '';
        $deadline = microtime(true) + (int) config('media.ffprobe_timeout_seconds');
        while (true) {
            $out .= (string) stream_get_contents($pipes[1]);
            stream_get_contents($pipes[2]);
            $status = proc_get_status($proc);
            if (! $status['running']) { break; }
            if (microtime(true) > $deadline) {
                proc_terminate($proc, 9);
                foreach ($pipes as $p) { fclose($p); }
                proc_close($proc);
                throw new RuntimeException(__('This video took too long to check and was refused.'));
            }
            usleep(20000);
        }
        $out .= (string) stream_get_contents($pipes[1]);
        foreach ($pipes as $p) { fclose($p); }
        $code = $status['exitcode'];
        proc_close($proc);
        if ($code !== 0) {
            // exit 127/126 means the binary is missing or not executable; anything else means ffprobe could not parse the file
            throw new RuntimeException($code === 127 || $code === 126 || $code === -1
                ? __('Video uploads are unavailable right now because the video checker is not installed.')
                : __('This file could not be read as a video.'));
        }

        return $out;
    }
}
