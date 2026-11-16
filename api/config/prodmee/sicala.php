<?php

/*
| Sícala (P1-06). Models offered and the default (P2 = B: Sonnet 5.5; chosen per company by owners
| and admins), limits per call and turn (P12 = A), rate limits (P6 = A), caps (P4 = A) and the price
| table that `sicala:prices` loads. Prices: USD micros per million tokens, from Anthropic's pricing
| page (https://platform.claude.com/docs/en/about-claude/pricing), fetched 2026-11-14.
*/
return [
    // The e2e suite's scripted model (D13): a JSON file of rules. Set only by web/e2e/env.ts; when it
    // is set, Sícala never calls a real provider. Tests bind the fake without it (APP_ENV testing).
    'fake_script' => env('SICALA_FAKE_SCRIPT'),

    'models' => [
        'claude-sonnet-5-5' => ['label' => 'Claude Sonnet 5.5'],
        'claude-opus-5-5' => ['label' => 'Claude Opus 5.5'],
        'claude-haiku-5-5' => ['label' => 'Claude Haiku 5.5'],
    ],
    'default_model' => 'claude-sonnet-5-5',

    // Titles of conversations are written by the cheapest model, in one short call (C7).
    'title_model' => 'claude-haiku-5-5',
    'title_max_tokens' => 30,

    'effort' => 'medium',
    'max_tokens' => 4096,
    'max_tool_rounds' => 6,
    'history_messages' => 40,
    'message_max_chars' => 8000,
    'proposal_minutes' => 30,

    'rate' => ['per_minute' => 10, 'per_day' => 200],

    // Documents sent to the model (P2-03 C1), well inside Anthropic's limits read 2026-11-16 (128 MB
    // a request; 600 PDF pages; 10 MB base64 and 8,000 px an image) and the worker's 256 MB:
    // per Sícala turn and per auto-fill run. A document over a budget is skipped, never cut.
    'documents' => [
        'turn_blocks' => 5,
        'autofill_blocks' => 3,
        'max_bytes' => 24 * 1024 * 1024,
        'max_pages' => 100,
        'image_max_bytes' => 7_864_320,
        'image_max_side' => 8000,
        'text_max_chars' => 60_000,
        // A PDF whose page count could not be read counts as the whole page budget (C1).
        'unknown_pages' => 100,
    ],

    // Auto-fill (P2-03 D9): one short answer, a JSON object.
    'autofill_max_tokens' => 2000,

    // Monthly caps in USD micros (P4 = A, confirmed by Pedram): $50 per company (platform key only;
    // a company's own key does not count), $5 for a person's own conversations. Warning at 80%.
    'company_cap_micros' => 50_000_000,
    'personal_cap_micros' => 5_000_000,
    'warning_percent' => 80,

    'prices' => [
        'valid_from' => '2026-11-14 00:00:00',
        'currency' => 'USD',
        'models' => [
            'claude-opus-5-5' => ['input' => 4_000_000, 'output' => 20_000_000, 'cache_read' => 200_000, 'cache_write_5m' => 5_000_000, 'cache_write_1h' => 8_000_000],
            'claude-sonnet-5-5' => ['input' => 2_000_000, 'output' => 10_000_000, 'cache_read' => 100_000, 'cache_write_5m' => 2_500_000, 'cache_write_1h' => 4_000_000],
            'claude-haiku-5-5' => [
                'input' => 100_000, 'output' => 500_000, 'cache_read' => 10_000, 'cache_write_5m' => 125_000, 'cache_write_1h' => 200_000,
                // A prompt over 100K tokens is billed at these prices for the whole call.
                'long_prompt_threshold' => 100_000,
                'long' => ['input' => 500_000, 'output' => 2_500_000, 'cache_read' => 50_000, 'cache_write_5m' => 625_000, 'cache_write_1h' => 1_000_000],
            ],
        ],
    ],
];
