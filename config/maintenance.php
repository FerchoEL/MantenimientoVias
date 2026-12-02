<?php

return [
    'image_disk' => env('MAINTENANCE_IMAGE_DISK', 'gcs'),

    'evidence' => [
        'disk' => env('MAINTENANCE_EVIDENCE_DISK', 'local'),
        'max_upload_kilobytes' => (int) env('MAINTENANCE_EVIDENCE_MAX_UPLOAD_KILOBYTES', 10240),
        'max_pixels' => (int) env('MAINTENANCE_EVIDENCE_MAX_PIXELS', 24000000),
    ],

    'sketch' => [
        'directory' => 'mantenimiento-vias/croquis/vias',
        'max_upload_kilobytes' => (int) env('MAINTENANCE_SKETCH_MAX_UPLOAD_KILOBYTES', 10240),
        'max_pixels' => (int) env('MAINTENANCE_SKETCH_MAX_PIXELS', 40000000),
    ],
];
