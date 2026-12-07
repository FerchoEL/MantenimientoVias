<?php

return [
    'image_disk' => env('MAINTENANCE_IMAGE_DISK', 'gcs'),

    'evidence' => [
        'disk' => env('MAINTENANCE_EVIDENCE_DISK', 'local'),
        'max_upload_kilobytes' => (int) env('MAINTENANCE_EVIDENCE_MAX_UPLOAD_KILOBYTES', 10240),
        'max_pixels' => (int) env('MAINTENANCE_EVIDENCE_MAX_PIXELS', 24000000),
        'main_max_side' => (int) env('MAINTENANCE_EVIDENCE_MAIN_MAX_SIDE', 1920),
        'main_webp_quality' => (int) env('MAINTENANCE_EVIDENCE_MAIN_WEBP_QUALITY', 82),
        'thumbnail_max_side' => (int) env('MAINTENANCE_EVIDENCE_THUMBNAIL_MAX_SIDE', 320),
        'thumbnail_webp_quality' => (int) env('MAINTENANCE_EVIDENCE_THUMBNAIL_WEBP_QUALITY', 75),
    ],

    'finding_evidence' => [
        'disk' => env('MAINTENANCE_FINDING_EVIDENCE_DISK', 'local'),
        'max_files' => (int) env('MAINTENANCE_FINDING_EVIDENCE_MAX_FILES', 2),
    ],

    'sketch' => [
        'directory' => 'mantenimiento-vias/croquis/vias',
        'max_upload_kilobytes' => (int) env('MAINTENANCE_SKETCH_MAX_UPLOAD_KILOBYTES', 10240),
        'max_pixels' => (int) env('MAINTENANCE_SKETCH_MAX_PIXELS', 40000000),
    ],
];
