<?php

return [
    'enabled' => env('COURSE_BASIC_ENABLED', false),

    'thumbnail_disk' => env('COURSE_THUMBNAIL_DISK', 'local'),

    'thumbnail_max_kb' => 512,

    'thumbnail_delivery' => env('COURSE_THUMBNAIL_DELIVERY', 'stream'),

    'thumbnail_url_ttl_seconds' => env('COURSE_THUMBNAIL_URL_TTL_SECONDS'),

    'lesson_asset_disk' => env('LESSON_ASSET_DISK', 'local'),

    'lesson_video_max_kb' => (int) env('LESSON_VIDEO_MAX_KB', 512000),

    'lesson_document_max_kb' => (int) env('LESSON_DOCUMENT_MAX_KB', 20480),

    'lesson_video_url_ttl_seconds' => max(60, (int) env('LESSON_VIDEO_URL_TTL_SECONDS', 900)),

    'lesson_document_url_ttl_seconds' => max(60, (int) env('LESSON_DOCUMENT_URL_TTL_SECONDS', 300)),

    'lesson_progress_heartbeat_seconds' => max(5, (int) env('LESSON_PROGRESS_HEARTBEAT_SECONDS', 15)),
];
