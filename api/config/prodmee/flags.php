<?php

use App\Domain\Identity\Mail\LoginCodeMail;
use App\Domain\Identity\Mail\SignupMail;

/*
| Feature flags (P1-05, D7; docs/feature-flags.md is the register, enforced by FeatureFlagsTest).
| Laravel Pennant, database store. `scope`: 'global' (one value for the platform) or 'company'.
*/
return [
    'flags' => [
        // Every outbound email except sign-in codes. Default (P5 = A): on only when APP_ENV=local
        // (Mailpit); off in every other environment until `feature:set mail.outbound on`.
        'mail.outbound' => ['scope' => 'global', 'default_on_in' => ['local']],
        // Sícala per company (P1-06, D11): on by default in every environment. Off: the panel is hidden
        // and the API answers sicala_disabled. Owners and admins switch it in Settings → Sícala.
        'sicala.enabled' => ['scope' => 'company', 'default_on_in' => ['*']],
        // Sícala's money amounts per company (CH-007 F7, Pedram 2026-11-30): off by default in every
        // environment; only a platform admin switches it (console or feature:set), never PATCH /company.
        // Off: the company's people get no amount (CostDisplay), only percentages of the allowance.
        'sicala.show_costs' => ['scope' => 'company', 'default_on_in' => []],
        // Writer self sign-up (P4, Clearance P1): off by default in every environment, production
        // included. Staging turns it on with `feature:set signup.open on` (deploy log).
        'signup.open' => ['scope' => 'global', 'default_on_in' => []],
        // The content marketplace (CH-012, H1; P1 = C): off by default in every environment. One global
        // value; a company can be kept out (its own value off). A company's value = global AND not kept
        // out. Off: the marketplace does not exist for that context (ContentGate, EnsureContentEnabled).
        // Only a platform admin switches it (console or feature:set).
        'content.enabled' => ['scope' => 'global_company', 'default_on_in' => []],
    ],

    // Mailables that are sent whatever mail.outbound says. Exempt only when the message carries
    // the X-Prodmee-Mail header the mailable sets in code AND Laravel's record of the mailable
    // class matches (C2). The header is removed from every message before it is sent.
    'mail_exempt' => [
        LoginCodeMail::class => 'login-code',
        SignupMail::class => 'signup',
    ],
];
