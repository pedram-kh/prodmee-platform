<?php

/*
| The Slate's fixed lists (P2-01, P1 = A, C7). Codes are English and stored; labels are translation
| keys on the web (slate.stage.*, slate.format.*, slate.genre.*, slate.checklist.*) and in
| lang/<locale>/slate.php for Sícala. Sources: the vJul23 prototype (STAGES 1342–1350, FMT_LABELS
| 1363, GENRES 1373, BUDGETS 1384, CHECKLIST 3481–3498) and the old platform's config/slate.php,
| which agree. "other" is new in both lists (C7). The database repeats each list as a check
| constraint; SlateConfigTest keeps the two equal.
*/

return [
    // Board order. The colour is a design token on the web (--stage-<code>).
    'stages' => ['idea', 'development', 'packaging', 'financing', 'preproduction', 'production', 'postproduction', 'delivered'],

    'formats' => ['series', 'film', 'vertical', 'reality', 'docuseries', 'docufollow', 'documentary', 'other'],

    'genres' => [
        'action', 'adventure', 'animation', 'anthology', 'biopic', 'comedy', 'coming_of_age', 'crime',
        'documentary', 'drama', 'family', 'fantasy', 'historical', 'horror', 'musical', 'mystery',
        'romance', 'sci_fi', 'sports', 'suspense', 'thriller', 'war', 'western', 'other',
    ],

    // Shown as written ($0–1M …); not translated.
    'budget_tiers' => ['0_1m', '1_3m', '3_5m', '5_10m', '10_20m', '20m_plus'],

    'origins' => ['internal', 'external'],

    // The default production checklist: 27 items in six phases (the same keys as the old platform,
    // so the phase 8 import maps project_checklist.item_id one to one).
    'checklist' => [
        'development' => ['dev_deck', 'dev_bible', 'dev_script', 'dev_rights', 'dev_pkg'],
        'financing' => ['fin_topsheet', 'fin_budget', 'fin_plan', 'fin_deal', 'fin_green'],
        'preproduction' => ['pre_cast', 'pre_crew', 'pre_loc', 'pre_equip', 'pre_sched', 'pre_legal'],
        'production' => ['prod_shoot', 'prod_dailies'],
        'postproduction' => ['post_edit', 'post_sound', 'post_music', 'post_color', 'post_vfx', 'post_deliver', 'post_mkt'],
        'delivery' => ['del_screen', 'del_dist'],
    ],

    // Limits (P2-01 plan, addendum A2).
    'links_per_project' => 50,

    // A project's documents (P2-03, D2, D3, Q2 = B): the five collections in their order on the page,
    // and the types each accepts (all stored in the `project_document` file collection, P1 = A).
    // Keynote is stored but never read by AI; Word, PowerPoint and Excel are read as text (D3, walk fix W1, R1).
    'documents' => [
        'per_collection' => 20,
        'collections' => [
            'pitch_deck' => ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/vnd.apple.keynote'],
            'scripts' => ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'bible' => ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'budget' => ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv'],
            // LEGACY-01 Q5 (Pedram, 2026-12-09): Files also takes Word, Excel and videos, under the
            // limits those types have elsewhere (500 MB a document, 5 GB a video, uploaded in parts).
            'general' => ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'video/mp4', 'video/quicktime'],
            // P2-05 (DB-9 = A): pre-production's four folders take the budget set (PDF, images, XLSX,
            // CSV); breakdown and contracts also DOCX. `.xls` stays refused (P2-03 P3 = A).
            'prepro_breakdown' => ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'prepro_schedule' => ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv'],
            'prepro_permits' => ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv'],
            'prepro_contracts' => ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            // P2-05 (QB4 = B, DB-4): production's daily reports (a dated list, up to 200) and shooting
            // plans (one current: the pinned one, else the newest).
            'dailies' => ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'shooting_plans' => ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            // P2-05 (DB-6, QB7 = B, QB8 = B): post-production and delivery take documents (QC reports,
            // delivery schedules) and videos (MP4 and MOV screeners, uploaded in parts).
            'post' => ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'video/mp4', 'video/quicktime'],
            'delivery' => ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'video/mp4', 'video/quicktime'],
            // P3 (P6 = A): the files attached to a greenlight pipeline's quadrants; internal only,
            // shown on the pipeline and nowhere else.
            'greenlight' => ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.openxmlformats-officedocument.presentationml.presentation'],
        ],
        // P2-05: which section of the project page shows which collections. `documents` is the
        // Documents section (and what Sícala, auto-fill and the public pages list by default).
        'sections' => [
            'documents' => ['pitch_deck', 'scripts', 'bible', 'budget', 'general'],
            'prepro' => ['prepro_breakdown', 'prepro_schedule', 'prepro_permits', 'prepro_contracts'],
            'production' => ['dailies', 'shooting_plans'],
            'post' => ['post'],
            'delivery' => ['delivery'],
            'greenlight' => ['greenlight'],
        ],
        // Production collections: listed newest first, removed by owners and admins only (QB5 = C).
        'dated' => ['dailies', 'shooting_plans'],
        // A collection's own limit, where it differs from per_collection.
        'limits' => ['dailies' => 200],
    ],
    // P2-05: a budget plan's limits (departments per plan, lines per department).
    'budget' => [
        'categories_per_plan' => 50,
        'items_per_category' => 200,
        // The largest amount accepted, in minor units (a sanity bound, well inside bigint).
        'max_minor' => 100_000_000_000_000,
    ],
    // P2-05: names on a project's talent shortlist; items per pre-production list.
    'prepro_per_list' => 200,
    // P2-05 (DB-5): a distribution list's contacts, and the addresses one mail draft takes (more: copy them).
    'distribution_per_project' => 500,
    'notify_max_addresses' => 100,
    'shortlist_per_project' => 200,
    'options_per_kind' => 50,
    'board_limit' => 500,
];
