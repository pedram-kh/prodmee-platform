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
    // CH-006 (TD-037): how long one turn may stream. PHP's web limit is 30 s; a Sícala stream may run
    // this long (a 4,096-token reply takes about a minute, and a turn may make up to six calls), then
    // ends itself with sicala_too_long; PHP's own limit for the stream's request is this plus 30 s,
    // so the turn always saves and closes the stream first. Silent gaps stay short (a ping at least
    // every 15 s while it waits), so the load balancer's 120 s idle timeout does not apply to the total.
    'stream_seconds' => 240,
    // A `: ping` comment after this many seconds of silence on a stream (CloudFront allows 60 s
    // between bytes; the load balancer 120 s).
    'heartbeat_seconds' => 15,
    'history_messages' => 40,
    'message_max_chars' => 8000,
    'proposal_minutes' => 30,

    'rate' => ['per_minute' => 10, 'per_day' => 200],

    // Documents sent to the model (P2-03 C1), well inside Anthropic's limits read 2026-11-16 and
    // 2026-11-17 (128 MB a request; 600 PDF pages, Sonnet 5.5 having a 1M-token context; 10 MB base64
    // and 8,000 px an image) and the worker's 256 MB: per Sícala turn and per auto-fill run. A
    // document over a budget is skipped, except a long text document, sent up to `text_max_chars`
    // with a line saying so (re-walk fix X4). Worst case a turn: 120 pages (about 540k tokens) and
    // 400,000 characters of text (about 160k tokens) under the 1M context, with the history.
    'documents' => [
        'turn_blocks' => 5,
        'autofill_blocks' => 3,
        'max_bytes' => 24 * 1024 * 1024,
        // Re-walk fix X5: a 120-page feature script fits (about 4.5k tokens a page at most).
        'max_pages' => 120,
        'image_max_bytes' => 7_864_320,
        'image_max_side' => 8000,
        // Re-walk fix X4: one document's text, and all text documents of a turn. P2-06 (DC-8 = A,
        // verified): 400,000 characters a document (about 160k tokens; a PDF with text is read
        // whole as text, beyond 120 pages) and 500,000 a turn (about 200k tokens) under the 1M context.
        'text_max_chars' => 400_000,
        'turn_text_chars' => 500_000,
        // A PDF whose page count could not be read counts as the whole page budget (C1).
        'unknown_pages' => 120,
        // P2-06 C-S4 (QC10 = A, TD-061): the cost note before a read over 30 pages or 50,000
        // characters. Estimates: about 4 characters a token; about 2,000 tokens a PDF page read as
        // pages (text and picture), 1,600 an image.
        'note_pages' => 30,
        'note_chars' => 50_000,
        'chars_per_token' => 4,
        'tokens_per_page' => 2_000,
        'tokens_per_image' => 1_600,
    ],

    // P2-06 C-S4 (QC9 = A, DC-6 = A, CQ5 = A): a scanned PDF transcribed by the company's main model,
    // 12 pages a batch as a PDF `document` block, at most 16,000 output tokens a batch. The estimate
    // shown first counts about 2,000 input and 800 output tokens a page.
    'transcription' => [
        'batch_pages' => 12,
        'max_tokens' => 16_000,
        'input_tokens_per_page' => 2_000,
        'output_tokens_per_page' => 800,
        'max_pages' => 600,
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
