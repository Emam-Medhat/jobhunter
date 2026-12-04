<?php

// Only the display names. Laravel merges this over the framework's own validation messages.
// Livewire names an upload error after the raw field ("post_media.0"), so the attachment inputs get a readable name.
return [
    'attributes' => [
        'post_media' => 'attachments',
        'post_media.0' => 'attachment',
        'post_media.1' => 'attachment',
        'post_media.2' => 'attachment',
        'post_media.3' => 'attachment',
    ],
];
