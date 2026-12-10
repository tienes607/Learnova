<?php

return [
    'enabled' => env('COURSE_BASIC_ENABLED', false),

    'thumbnail_disk' => env('COURSE_THUMBNAIL_DISK', 'local'),

    'thumbnail_max_kb' => 512,

    'thumbnail_delivery' => env('COURSE_THUMBNAIL_DELIVERY', 'stream'),

    'thumbnail_url_ttl_seconds' => env('COURSE_THUMBNAIL_URL_TTL_SECONDS'),
];
