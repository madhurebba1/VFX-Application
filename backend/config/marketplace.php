<?php

return [

    'media_disk' => env('MEDIA_DISK', 'local'),

    'upload_max_kb' => (int) env('UPLOAD_MAX_KB', 51200),

    'image_max_kb' => (int) env('IMAGE_MAX_KB', 5120),

    'video_max_kb' => (int) env('VIDEO_MAX_KB', 512000),

    'media_retention_days' => (int) env('MEDIA_RETENTION_DAYS', 30),

    'media_terms_version' => env('MEDIA_TERMS_VERSION', '2026-12'),

    'bunny' => [
        'api_key' => env('BUNNY_STREAM_API_KEY'),
        'library_id' => env('BUNNY_STREAM_LIBRARY_ID'),
        'token_key' => env('BUNNY_STREAM_TOKEN_KEY'),
        'cdn_hostname' => env('BUNNY_STREAM_CDN_HOSTNAME'),
    ],

    'livekit' => [
        'url' => env('LIVEKIT_URL'),
        'api_key' => env('LIVEKIT_API_KEY'),
        'api_secret' => env('LIVEKIT_API_SECRET'),
    ],

];
