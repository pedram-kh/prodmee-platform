<?php

/*
| File collections (P1-04, D6): what may be uploaded where, and how it is processed. Read by
| App\Domain\Platform\Services\FileCollections. Images only in P1-04: JPEG, PNG and WebP (no SVG).
| P2-03 (D3, D5): documents, kept as uploaded after a content check by type; never HTML, SVG or XML.
*/

$images = ['image/jpeg', 'image/png', 'image/webp'];

// Document types (P2-03, D3). `check` is how the worker proves the content; `inline` whether it may
// open in the browser (D5: only PDF and images, everything else downloads); `zip_parts` the parts an
// Office or Keynote package must contain.
$documentTypes = [
    'application/pdf' => ['check' => 'pdf', 'inline' => true, 'extension' => 'pdf'],
    'image/jpeg' => ['check' => 'image', 'inline' => true, 'extension' => 'jpg'],
    'image/png' => ['check' => 'image', 'inline' => true, 'extension' => 'png'],
    'image/webp' => ['check' => 'image', 'inline' => true, 'extension' => 'webp'],
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['check' => 'zip', 'inline' => false, 'extension' => 'docx', 'zip_parts' => ['[Content_Types].xml', 'word/document.xml']],
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['check' => 'zip', 'inline' => false, 'extension' => 'xlsx', 'zip_parts' => ['[Content_Types].xml', 'xl/workbook.xml']],
    'application/vnd.openxmlformats-officedocument.presentationml.presentation' => ['check' => 'zip', 'inline' => false, 'extension' => 'pptx', 'zip_parts' => ['[Content_Types].xml', 'ppt/presentation.xml']],
    'application/vnd.apple.keynote' => ['check' => 'zip', 'inline' => false, 'extension' => 'key', 'zip_parts' => ['Index/Document.iwa']],
    'text/csv' => ['check' => 'csv', 'inline' => false, 'extension' => 'csv'],
    // P2-05 (D-B6): screeners. Uploaded in parts (never the form), checked at completion by their
    // first bytes (an ISO base media `ftyp` box with an allowed brand), never decoded or transcoded.
    'video/mp4' => ['check' => 'video', 'inline' => true, 'extension' => 'mp4'],
    'video/quicktime' => ['check' => 'video', 'inline' => true, 'extension' => 'mov'],
];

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
        // A project's cover (Slate, P2-03 D8, P9 = A): `sm` the card's 640 × 280 strip (cropped), `lg`
        // the one-pager's hero within 1,600 × 900. 20 MB.
        'project_cover' => [
            'owner' => 'company',
            'types' => $images,
            'max_bytes' => 20 * 1024 * 1024,
            'max_pixels' => 40_000_000,
            'max_side' => 8000,
            'variants' => ['lg' => [1600, 'fit', 900], 'sm' => [640, 'cover', 280]],
        ],
        // A project's documents (Slate, P2-03 D2, D3; P1 = A: one storage collection, the kind on
        // the link). 500 MB a document (LEGACY-01 Q6; 50 MB until then), 20 MB an image, 5 GB a
        // video; kept as uploaded (P6 = A). The worker checks a document from a file on disk, never
        // from memory (Q6), so the limit is not bound by the worker's memory.
        'project_document' => [
            'owner' => 'company',
            'kind' => 'document',
            'types' => array_keys($documentTypes),
            'max_bytes' => 500 * 1024 * 1024,
            'type_max_bytes' => ['image/jpeg' => 20 * 1024 * 1024, 'image/png' => 20 * 1024 * 1024, 'image/webp' => 20 * 1024 * 1024, 'video/mp4' => 5 * 1024 * 1024 * 1024, 'video/quicktime' => 5 * 1024 * 1024 * 1024],
            'max_pixels' => 40_000_000,
            'max_side' => 8000,
            'variants' => [],
        ],
        // P2-06 C-S5 (D-C3, QC1 = A): a file dropped into a company Sícala conversation, checked as a
        // project document is (types, sizes, magic bytes, the worker), never a video. Private to the
        // conversation's owner; filed into a project by place_file; removed after 30 days if not.
        // Stays 50 MB (LEGACY-01 Q6: the Sícala attachment limits do not change).
        'sicala_attachment' => [
            'owner' => 'company',
            'kind' => 'document',
            'types' => array_values(array_filter(array_keys($documentTypes), fn (string $t) => ! str_starts_with($t, 'video/'))),
            'max_bytes' => 50 * 1024 * 1024,
            'type_max_bytes' => ['image/jpeg' => 20 * 1024 * 1024, 'image/png' => 20 * 1024 * 1024, 'image/webp' => 20 * 1024 * 1024],
            'max_pixels' => 40_000_000,
            'max_side' => 8000,
            'variants' => [],
        ],
        // P4 (content, run 1): a writer's story materials. The writer's own files (scope U); the
        // document types plus MP4 and MOV (videos uploaded in parts, as a project's). Counted against
        // the writer's own cap (`user_quota_bytes`). A producer reaches one only through tenancy X13.
        // 500 MB a document (LEGACY-01 Q6, as a project's).
        'story_document' => [
            'owner' => 'user',
            'kind' => 'document',
            'types' => array_keys($documentTypes),
            'max_bytes' => 500 * 1024 * 1024,
            'type_max_bytes' => ['image/jpeg' => 20 * 1024 * 1024, 'image/png' => 20 * 1024 * 1024, 'image/webp' => 20 * 1024 * 1024, 'video/mp4' => 5 * 1024 * 1024 * 1024, 'video/quicktime' => 5 * 1024 * 1024 * 1024],
            'max_pixels' => 40_000_000,
            'max_side' => 8000,
            'variants' => [],
        ],
    ],

    'document_types' => $documentTypes,

    // A document's download URL (P2-03 P7 = A): issued on Open or Download, valid this long.
    'document_url_ttl_seconds' => 60,

    // The ZIP reader refuses an archive with more entries than this (C7).
    'zip_max_entries' => 10_000,

    // Word, PowerPoint and Excel read as text for AI (P2-03 walk fix W1, R1; OfficeText): each part
    // and all parts together once inflated, slides or sheets, XML depth, time per file.
    'office_text' => [
        'part_max_bytes' => 8 * 1024 * 1024,
        'total_max_bytes' => 32 * 1024 * 1024,
        'max_parts' => 300,
        'max_depth' => 64,
        'max_milliseconds' => 3_000,
        // LEGACY-01 Q6: a Word, Excel, PowerPoint or CSV file is read for AI only up to this size (it
        // is read in memory, in a Sícala turn); a larger one is stored and opens, but AI does not read it.
        'file_max_bytes' => 50 * 1024 * 1024,
    ],

    // P2-05 (D-B6, CQ1 = A): videos go up in parts of this size, three at a time from the browser;
    // part URLs are signed in batches and live upload_ttl_seconds; the first bytes read at completion;
    // the brands an MP4 or MOV may declare; a video's playback URL lives 15 minutes (PQ3 = A) and the
    // page asks for a new one (access checked again).
    'video' => [
        'types' => ['video/mp4', 'video/quicktime'],
        'part_bytes' => 16 * 1024 * 1024,
        'part_batch' => 100,
        'head_bytes' => 64 * 1024,
        'brands' => ['isom', 'iso2', 'iso4', 'iso5', 'iso6', 'mp41', 'mp42', 'avc1', 'M4V ', 'qt  '],
        'playback_ttl_seconds' => 900,
    ],

    // P2-05 (D-B6, PQ2 = A, CQ2 = A, TD-059): a company's storage, unless a platform admin set its own.
    // Counted: ready, processing and pending files (pending at their declared size) and deleted files
    // until pruned.
    'company_quota_bytes' => 50 * 1024 * 1024 * 1024,

    // P4 (P4 = A): a writer's own storage for story materials, a fixed cap until a quota design
    // (tech debt). Counted as a company's: pending at the declared size, deleted until pruned.
    'user_quota_bytes' => 2 * 1024 * 1024 * 1024,
    'user_quota_collections' => ['story_document'],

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
    // P2-06 C-S3 (D-C4, DC-1, DC-11, CQ3 = A, CQ4 = A): poppler-utils in the worker. The binaries are
    // found in /usr/bin (the image, CI) or Homebrew's; `bin_dir` is set only by tests (stand-ins).
    'pdf' => [
        'bin_dir' => null,
        'timeout_seconds' => 60,
        // prlimit's address-space and CPU limits, where /usr/bin/prlimit exists (Linux).
        'prlimit' => true,
        'memory_bytes' => 512 * 1024 * 1024,
        // pdftotext's output is read up to this; one byte more and the text is refused (too long).
        'text_max_bytes' => 2_000_000,
        // A page has text with at least this many non-space characters; a PDF is "scanned" when
        // fewer than this share of its pages have text, "mixed" when some do not.
        'page_text_min_chars' => 200,
        'scanned_below' => 0.2,
    ],

    'retention' => [
        'pending_hours' => 24,
        'rejected_hours' => 24,
        'deleted_days' => 30,
        // P2-05 (TD-027): multipart uploads never completed are aborted after this long.
        'multipart_hours' => 24,
    ],
];
