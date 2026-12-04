<?php

return [
    // Uploaded video is probed with ffprobe. If ffprobe is missing or fails, the upload is refused (fail closed).
    'ffprobe_path' => env('FFPROBE_PATH', 'ffprobe'),
    'ffprobe_timeout_seconds' => 10,
    'video_max_seconds' => 120,       // 2 minutes
    'video_max_width' => 1920,        // longest side; the shortest side may be up to video_max_short_side
    'video_max_short_side' => 1080,   // so 1920x1080 in either orientation is the largest accepted frame
];
