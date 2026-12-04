<?php

// Display names and the upload-failure message. Laravel merges this over the framework's own validation messages.
// Livewire names an upload error after the raw field ("post_media.0"), so the attachment inputs get a readable name.
return [
    // Raised by PHP itself when the file is bigger than upload_max_filesize or post_max_size: the app never sees it.
    // Written with the live setting so the message names the real limit of this server.
    'uploaded' => 'The :attribute failed to upload. This server refuses files over '.ini_get('upload_max_filesize').' (PHP upload_max_filesize), or larger than '.ini_get('post_max_size').' in one request (post_max_size).',

    'attributes' => [
        'post_media' => 'attachments',
        'post_media.0' => 'attachment',
        'post_media.1' => 'attachment',
        'post_media.2' => 'attachment',
        'post_media.3' => 'attachment',
    ],
];
