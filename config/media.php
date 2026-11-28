<?php

return [
    'ingest_token' => env('MEDIA_INGEST_TOKEN', ''),
    'max_bytes' => 8 * 1024 * 1024,
    'max_edge' => 8192,
    'max_pixels' => 8000000,
    'quality' => (int) env('MEDIA_WEBP_QUALITY', 82),
];
