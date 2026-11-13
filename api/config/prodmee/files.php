<?php

/*
| File collections (P1-04, D6): what may be uploaded where, and how it is processed. Read by
| App\Domain\Platform\Services\FileCollections. Images only in P1-04: JPEG, PNG and WebP (no SVG).
*/

$images = ['image/jpeg', 'image/png', 'image/webp'];

return [
    'collections' => [
        // A person's profile photo (Identity). P4 = A: 8 MB.
        'profile_photo' => [
            'owner' => 'user',
            'types' => $images,
            'max_bytes' => 8 * 1024 * 1024,
            'max_pixels' => 40_000_000,
            'max_side' => 8000,
            'variants' => ['lg' => [512, 'cover'], 'sm' => [128, 'cover']],
        ],
        // A company's logo (Tenancy). P4 = A: 2 MB. The logo keeps its aspect ratio.
        'company_logo' => [
            'owner' => 'company',
            'types' => $images,
            'max_bytes' => 2 * 1024 * 1024,
            'max_pixels' => 40_000_000,
            'max_side' => 8000,
            'variants' => ['lg' => [512, 'fit'], 'sm' => [128, 'fit']],
        ],
    ],

    // The signed upload form is valid this long (P2 = A).
    'upload_ttl_seconds' => 300,

    // Upload requests per user per hour per collection (P16 = A).
    'uploads_per_hour' => 20,

    // Image URLs (P6 = A): signed from the start of a 5-minute window, valid 15 minutes from it.
    'url_window_seconds' => 300,
    'url_ttl_seconds' => 900,

    // Variants are WebP at this quality.
    'webp_quality' => 82,

    // files:prune retention (P1-04 C2 addendum).
    'retention' => [
        'pending_hours' => 24,
        'rejected_hours' => 24,
        'deleted_days' => 30,
    ],
];
