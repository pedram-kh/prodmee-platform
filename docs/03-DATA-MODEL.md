# 03 — Data Model

Status: Draft v2.7 · 2026-12-07 (P4 run 2: `story_access_requests`, `story_interest`, `offers`, `offer_messages` and `projects.story_id` as built, §9) · v2.6 · 2026-12-06 (P4 run 1: `writer_profiles`, `stories`, `story_documents` and the `user_files` documents columns as built, §9) · v2.5 · 2026-12-06 (CH-010 tasks and the calendar as built, added late; CH-011 X3 `task_assignees`) · v2.4 · 2026-11-30 (CH-008: groups, group_members, project_groups as built; CH-009: projects.production_type) · v2.3 · 2026-11-27 (P3: the greenlight as built, §8) · v2.2 · 2026-11-20 (P2-06: Sícala's stored cards, chat files, document text as built) · v2.1 · 2026-11-19 (P2-05: a project's depth as built) · v2.0 2026-11-18 (P2-04: buyers, pitches, share links, showcases as built) · v1.9 2026-11-17 (P2-03 walk, R1: what AI reads) · v1.8 2026-11-16 (P2-03: project documents and the cover) · v1.7 2026-11-16 (P2-02 half 2: the co-production tables as built) · v1.6 2026-11-15 (P2-02 half 1: `project_members` as built) · v1.5 2026-11-15 (P2-01: the Slate's first tables as built) · v1.4 2026-11-14 (P1-07) · Owner: Claude (CTO / architect) · Decision-maker: Pedram

The complete schema for the final platform (vJul23), grouped by domain. Phases build only their own
tables, but every table is designed here first so later phases never force a breaking change.
Read with `00-MASTER-ARCHITECTURE.md`.

---

## 1. Conventions

| Rule | Detail | Why |
|---|---|---|
| Primary keys | `id uuid` (UUIDv7) on every table | Safe in URLs, time-ordered for indexes, no clashes when importing old data |
| Tenancy | `company_id uuid not null` on every company-owned table, indexed, first column of composite indexes | Enforced by a global scope that fails closed (architecture §6) |
| Scope column in this doc | **C** = company-owned · **P** = platform-level (no company) · **U** = owned by a user | Shows which tables tenancy guards and which policies guard |
| Timestamps | `created_at`, `updated_at` on every table | |
| Soft delete | `deleted_at` on user-facing content (projects, stories, posts, files, offers, postings) | No casual deletion (STANDARDS) |
| Money | `amount_minor bigint` + `currency char(3)` | No floating-point money |
| Enums | `varchar` with a check constraint, values listed here | Easier to extend than Postgres enum types |
| Flexible data | `jsonb` only for: AI outputs, form answers that vary by template, user-defined columns | Everything we query or join on is a real column |
| Ordering | `position integer` where users reorder lists | |
| Authors | `created_by uuid null references users on delete set null` where relevant | History survives user deletion |
| Personal data | Every column holding personal data is registered in `docs/security/pii-map.md` | Erasure and export depend on it |
| Legacy ids | `legacy_id_map(company_id, legacy_table, legacy_id, new_table, new_id, source_export)` | Import traceability, idempotent re-runs, old showcase deep links (M5) |

Notation below: `→ table` is a foreign key. `?` means nullable. Indexes are listed only where not obvious.

---

## 2. Identity (phase 1)

| Table | Scope | Columns | Notes |
|---|---|---|---|
| `users` | P | email (unique, lowercased), name, platform_role (`none`, `admin`), status (`invited`, `active`, `disabled`), locale (`en`, `es`, `pt`, `fr`), last_login_at?, email_verified_at? | One account per person. No password |
| `login_codes` | P | email, code_hash, attempts, expires_at, consumed_at? | Ported from current build |
| `personal_access_tokens` | P | Sanctum standard | |
| `profiles` | U | user_id (unique) → users, display_name, headline?, photo_file_id? → files, bio?, availability_note?, languages text[], skills text[], links jsonb (`imdb`, `linkedin`, `website`, `instagram`, `vimeo`), visibility (`public`, `connections`, `private`) | The shared public profile used by feed, DMs and mini cards |
| `profile_roles` | U | profile_id, label, position | Up to 5 roles ("DP", "Producer") |
| `profile_locations` | U | profile_id, country, city?, position | Up to 3 |
| `profile_credits` | U | profile_id, title, role, year?, source (`manual`, `imdb`), verified boolean, position | |
| `notification_preferences` | U | user_id, event_type, in_app boolean, email boolean | |

**As built in P1-04** (rulings P7–P10 = A):
- `profiles`: no row until the person saves (or a photo becomes ready); `visibility` defaults to
  `private`, and `connections` is refused by validation until phase 5 (the column allows it).
  `languages` (at most 6, ISO 639-1) and `skills` (at most 20) are `text[]` with check constraints.
  `links` keys: `imdb`, `linkedin`, `instagram`, `facebook`, `vimeo`, `website` (https; the known
  networks on their own host). `photo_file_id` → `user_files`.
- `profile_roles` (at most 5), `profile_locations` (at most 3, ISO 3166-1 alpha-2 country) and
  `profile_credits` (at most 50; `source` always `manual`, `verified` always false) are replaced
  whole on save. No `notification_preferences` yet (P1-05).

**As built in P1-07** (D5, D6; rulings P1, P4, P6–P8):
- `personal_access_tokens` gains `device_label?` (browser and system family, at most 64
  characters, never the raw User-Agent), `country_code?` (two letters, only from a trusted edge
  header; empty locally) and `second_factor_at?` (when this token last passed the platform admin's
  second factor). No IP address.
- `user_second_factors` (U): `user_id` (unique, cascade), `secret_encrypted?` (an encrypted cast,
  never returned after enrolment), `confirmed_at?`, `enrolment_open_until?` (set only by an
  operator's command), `last_step?` (the last accepted TOTP step: no replay), `failed_attempts`,
  `locked_until?`.
- `user_recovery_codes` (U): `user_id` (cascade), `code_hmac` (HMAC-SHA256 with `APP_KEY`),
  `used_at?`, `created_at`; unique (user_id, code_hmac).
- No change to `companies`: `status` (`active`, `suspended`) existed since P1-02; the console
  writes it.

## 3. Tenancy (phase 1)

| Table | Scope | Columns | Notes |
|---|---|---|---|
| `companies` | P | name, slug (unique), logo_file_id?, status (`active`, `suspended`), plan?, created_by | |
| `company_user` | C | company_id, user_id, role (`owner`, `admin`, `member`, `external`), job_title?, status (`invited`, `active`, `disabled`), unique(company_id, user_id) | A user may belong to many companies |
| `invitations` | C | company_id, email, role, invited_by → users, accepted_at?, expires_at, token_hash | Audit of who invited whom |
| `company_settings` | C | company_id (unique), ai_model, ai_monthly_token_cap?, default_currency, default_locale, branding jsonb (colors) | |
| `company_api_keys` | C | company_id, provider (`anthropic`, `openai`), key_encrypted, last4, created_by | Optional own key; otherwise the platform key is used |

**As built in P1-02** (plan P3–P5 = A):
- `companies`: no `logo_file_id` yet (added with `files`, P1-04) and no `plan` (billing).
- `company_settings`: only `default_locale` and `default_currency`; `ai_model`,
  `ai_monthly_token_cap` and `branding` are added by the chunks that use them.
- `invitations`: also `revoked_at?`, `last_sent_at?`, `send_count`; `token_hash` (SHA-256) is null
  until the mail job generates the token; one live invitation per (company, email).
- `company_user.status = invited` is allowed but unused: the membership row is created at
  acceptance; pending state lives in `invitations`.
- No cascades: foreign keys to `companies` and `users` restrict deletion.
- P1-04: `companies.logo_file_id` → `company_files` (set only when a logo is ready).

## 4. Platform (phase 1)

| Table | Scope | Columns | Notes |
|---|---|---|---|
| `files` | C or P | company_id?, owner_type, owner_id, collection, name, label?, mime_type, size_bytes, s3_key, checksum?, visibility (`private`, `company`, `public`, `gated`), is_current boolean, version integer, uploaded_by, processed_at?, meta jsonb (page_count, duration, dimensions) | One table for every file. `company_id` null for platform-owned files (story docs, profile photos, crew showreels) |
| `notifications` | U | user_id, company_id?, type, data jsonb, read_at?, emailed_at? | Laravel database notifications. The company a notification concerns becomes a named reference (for example `about_company_id`) or a value in `data`, never `company_id` (rule below) |
| `activity_log` | C or P | company_id?, actor_id?, subject_type, subject_id, event, properties jsonb, created_at | Append-only; no updates or deletes |
| `usage_events` | C or P | company_id?, user_id?, feature (`sicala`, `autofill`, `breakdown`, `image`), model, input_tokens, output_tokens, cache_read_tokens, cost_minor, currency, subject_type?, subject_id?, created_at | Indexed (company_id, created_at) |
| `ai_model_prices` | P | model, input_per_mtok_minor, output_per_mtok_minor, cache_read_per_mtok_minor, currency, valid_from | Cost per model, history kept |
| `features` | P | Pennant standard | Feature flags |
| `legacy_id_map` | C | company_id, legacy_table, legacy_id, new_table, new_id, source_export, created_at, unique(company_id, legacy_table, legacy_id), index(company_id, new_table, new_id) | Built in LEGACY-01: one row per old row the import wrote or matched; read by the import (re-run, resume) and at runtime by the public showcase page for an old deep link (M5). Ids and table names only |

**The C-or-P rule (P1-04, P1 = A; `docs/security/tenancy.md` contract 8).** A row is owned by a
company (scope C: `company_id` not null, `BelongsToCompany`) or by a person (scope U: `user_id` not
null), never optionally both. A domain that needs both gets two tables sharing one implementation:
- `files` → **`company_files`** (C) and **`user_files`** (U), built in P1-04.
- `activity_log` → `company_activity` (C) and `account_activity` (U), in P1-05.
- `usage_events` → `company_usage_events` (C) and `user_usage_events` (U), built in P1-06.
- `ai_conversations` (and messages, tool runs) → company (C) and personal (U) pairs, built in P1-06.
- `checklist_templates` → platform defaults (P) and a company's own copies (C), in phase 2.
- `notifications` is U only (above).

A column that refers to a company without owning the row is named for its role (`as_company_id`,
`about_company_id`) and never scopes.

**As built in P1-04: `user_files` and `company_files`** share these columns: `id`, the owner
(`user_id` or `company_id`), `collection` (`profile_photo`, `company_logo`), `status` (`pending`,
`processing`, `ready`, `rejected`), `rejection_reason?`, `declared_type`, `declared_bytes`, `s3_key`
(server-built: `<user|company>-files/<owner>/<file>`; no client input), `mime_type?` (detected),
`size_bytes?`, `meta` (width, height, variants), `uploaded_by?`, `processed_at?`, `purged_at?`
(`files:prune` removed the objects), `deleted_at?`. Not built yet: `owner_type`/`owner_id`, `name`,
`label`, `checksum`, `visibility`, `is_current`, `version`; they arrive with the first document
collection (phase 2).

**As built in P1-05: activity.** Three append-only tables, one recorder
(`Platform\Services\Activity`, called inside the action's transaction):
- `company_activity` (C): `id`, `company_id`, `actor_id?` (null for the system), `event`,
  `subject_type?`, `subject_id?`, `properties` jsonb, `created_at`. Indexes (company_id,
  created_at), (company_id, event), (company_id, actor_id).
- `account_activity` (U): `id`, `user_id`, `actor_id?`, `event`, `properties`, `created_at`;
  sign-ins and account events. Index (user_id, created_at).
- `platform_activity` (P): `id`, `actor_id?`, `event`, `subject_type?`, `subject_id?`, `properties`,
  `created_at`; global flag changes. Index (created_at).

No `updated_at`; foreign keys have no `ON DELETE` action. Triggers refuse UPDATE and DELETE (per
row) and TRUNCATE (per statement) with SQLSTATE 42501, and the models refuse them before any SQL.
`properties` hold only what the event's schema in `ActivityEvent` allows (ids, enums, counts,
booleans, field names): never a name, an email or free text. Names are resolved when read.
Retention: kept for now (TD-033).

**As built in P1-05: notifications.**
- `notifications` (U): `id`, `user_id`, `about_company_id?`, `actor_id?`, `type`, `data` jsonb,
  `read_at?`, `emailed_at?`, `created_at`. Our own table, not Laravel's database notifications.
  Index (user_id, created_at) and a partial index on unread rows. Pruned: read after 90 days,
  unread after 365.
- `notification_preferences` (U): `id`, `user_id`, `type`, `in_app`, `email`, timestamps;
  unique (user_id, type). No row means the type's default (`config/prodmee/notifications.php`).
- `features` (P): Pennant's standard table; the flags are listed in `docs/feature-flags.md`.
- `failed_jobs`: Laravel's standard table (pruned after 7 days).

## 5. Sícala (phase 1 core)

**As built in P1-06.** The design's `ai_conversations`, `ai_messages` and `ai_tool_runs` (scope U
with an optional `company_id`) broke the C-or-P rule, so each is a pair sharing one implementation:

| Table | Scope | Columns |
|---|---|---|
| `company_ai_conversations` / `user_ai_conversations` | C / U | (`company_id`), `user_id` (the owner, the only reader, in both), `door` (`slate`; P4 run 3: `content` in `user_ai_conversations`, the writer's own), `title?`, `title_source?` (`generated`, `fallback`, `renamed`), `status` (`idle`, `responding`, `awaiting_confirmation`), `last_message_at?`, timestamps, `deleted_at?` |
| `company_ai_messages` / `user_ai_messages` | C / U | (`company_id` / `user_id`), `conversation_id`, `role` (`user`, `assistant`, `context`, `tool_results`), `content` jsonb (the blocks exactly as sent and received, thinking signatures included), `model?`, `stop_reason?`, `created_at` |
| `sicala_conversation_files` | C | P2-06 C-S5 (D-C3): `company_id`, `conversation_id` → `company_ai_conversations(company_id, id)` (cascade; the conversations table gains unique (`company_id`, `id`)), `file_id` → `company_files(company_id, id)` (collection `sicala_attachment`, added to the check), `added_by?` → users (set null), `filed_at?` (filed into a project by place_file), `created_at`; unique (`conversation_id`, `file_id`). Read only for the conversation's owner; never filed and older than 30 days: removed by `sicala:prune` |
| `company_ai_tool_runs` / `user_ai_tool_runs` | C / U | (`company_id` / `user_id`), `conversation_id`, `message_id`, `tool_use_id` (unique per conversation), `tool`, `risk` (`read`, `write`), `arguments` jsonb (frozen), `summary?` jsonb (P2-06 C6: the card as the server rendered it when proposed, label → value, a change as old → new; null for runs before P2-06), `status` (`proposed`, `confirmed`, `executed`, `rejected`, `failed`), `reason?` (`person`, `superseded`, `expired`, `policy`, `invalid`, `error`), `result?`, `error_code?`, `decided_by?`, `decided_at?`, `executed_at?`, timestamps |
| `company_usage_events` / `user_usage_events` | C / U | (`company_id`), `user_id` (who; the owner in the U table), `feature` (`sicala`, `sicala_title`; P2-03 `autofill`; P2-06 `transcription`), `model`, `conversation_id?`, `document_id?` (company rows; P2-06 DC-7: the document a transcription read), `key_source` (`platform`, `company`), `input_tokens`, `output_tokens`, `cache_read_tokens`, `cache_write_5m_tokens`, `cache_write_1h_tokens`, `cost_micros`, `currency` (`USD`), `created_at` |
| `ai_model_prices` | P | `model`, `currency`, five prices per million tokens in micros (`input`, `output`, `cache_read`, `cache_write_5m`, `cache_write_1h`), `long_prompt_threshold?` with five `long_*` prices (Haiku 5.5 over 100K), `valid_from`; unique (model, valid_from). Loaded by `sicala:prices` |
| `company_api_keys` | C | `company_id`, `provider` (`anthropic`), `key_encrypted` (APP_KEY), `last4`, `created_by`, timestamps; unique (company_id, provider) |

- **`company_settings`** gains `ai_model?` (null = the platform default, Sonnet 5.5) and
  `ai_monthly_cap_micros?` (null = $50). The design's `ai_monthly_token_cap` became a cost: a
  token's price varies 40 times between models.
- **Cost** is the sum of the five token kinds at the price valid at the call, each rounded up, in
  USD micros (Q6).
- **Attachments** are not built: they move to phase 2 with document collections (P8 = A).

## 6. Slate (phase 2)

| Table | Scope | Columns | Notes |
|---|---|---|---|
| `projects` | C | company_id, title, format, genre?, stage (`idea`, `development`, `packaging`, `financing`, `preproduction`, `production`, `postproduction`, `delivered`), origin (`internal`, `external`, `content`), production_type (`proprietary` default, `coproduction`, `service`; CH-009), budget_tier?, language?, episodes?, territory?, logline?, tagline?, concept?, why_now?, references_text?, participants?, packaging?, notes?, cover_file_id?, story_id? → stories, created_by | Stage ids are English now; the importer maps the old Spanish ids |
| `project_companies` | C | project_id, company_id, relation (`owner`, `coproducer`), access (`read`, `edit`) | Co-productions; owner row is always present |
| `project_members` | C | company_id, project_id, user_id → users, added_by? → users, unique(project_id, user_id) | Who can see the project inside the company. **As built (P2-02):** no `relation` column; the membership's role decides (P1 = A) |
| `groups` | C | company_id, name (≤ 80), created_by? → users, deleted_at?; unique (company_id, lower(name)) among live rows; unique (company_id, id) | **CH-008 (G1):** a company's groups of people. Removed = soft-deleted: its rows stay and give nothing |
| `group_members` | C | company_id, group_id, user_id, added_by? → users; unique (group_id, user_id); (company_id, group_id) → groups; (company_id, user_id) → company_user (cascade) | **CH-008 (G2):** owners, admins and members only (the action; the access rule reads the role too) |
| `project_groups` | C | company_id, project_id, group_id, added_by? → users; unique (project_id, group_id); (company_id, project_id) → projects; (company_id, group_id) → groups | **CH-008 (G3):** a group on a project gives its people the same access as being on it one by one (`OnProject`, the one definition) |
| `checklist_templates` | C | company_id?, name, is_default | Default production checklist; companies may customise later |
| `checklist_template_items` | C | template_id, phase, item_key, label, position | The 27 items of the current build seed the default |
| `project_checklist_items` | C | company_id, project_id, item_key, done boolean, done_by?, done_at? | |
| `project_comments` | C | company_id, project_id, author_id?, author_name, body | Internal only, never in shares |
| `project_links` | C | company_id, project_id, label?, url, position | |
| `buyers` | C | company_id, platform, contact?, contact_role?, territory?, notes? | |
| `pitches` | C | company_id, project_id, buyer_id, status (`preparing`, `sent`, `in_review`, `negotiation`, `closed`, `passed`), last_contact_on?, next_step? | |
| `project_share_links` | C | company_id, project_id (unique), token (unique), created_by, revoked_at? | Single-project read-only share |
| `showcases` | C | company_id, token (unique), title, note?, share_docs boolean, created_by | |
| `showcase_projects` | C | company_id, showcase_id, project_id, position, unique(showcase_id, project_id) | |

Files on projects use `files` with collections: `cover`, `script`, `bible`, `budget_doc`, `deck`,
`media`, `general`.

**As built in P2-01** (rulings P1–P14, C7 and its addendum; `docs/reviews/P2-01-plan.md`):
- `projects` (C): as above, except
  - `format` / `format_option_id`: a built-in code (`series`, `film`, `vertical`, `reality`,
    `docuseries`, `docufollow`, `documentary`, `other`) **or** a company option, exactly one
    (`num_nonnulls(…) = 1`); `genre` / `genre_option_id`: 24 built-in codes or a company option, at
    most one. Never free text (check constraints). The option keys are (`company_id`,
    `*_option_id`) → the option's (`company_id`, `id`), **on delete restrict**;
  - `stage_changed_at` added: a column's order (P3 = A); `stage` changes only through
    `MoveProjectStage` (`UPDATE … WHERE stage = :from`, D4);
  - `budget_tier` codes `0_1m`, `1_3m`, `3_5m`, `5_10m`, `10_20m`, `20m_plus`; `origin`
    `internal`, `external`, `content` (the API accepts the first two);
  - `language`, `episodes`, `territory` free text (≤ 120); `logline` ≤ 600, `tagline` ≤ 300; the
    long fields text (≤ 10,000 by validation); `created_by?`; `deleted_at` = archived (P5 = A);
  - not built: `cover_file_id` (P2-03); `story_id` built in P4 run 2 (nullable, → stories, restrict,
    indexed); unique (`company_id`, `id`) for the
    child keys.
- `company_project_formats`, `company_project_genres` (C): `name` (≤ 60, unique per company in any
  case), `hidden_at?`, `created_by?` (C7).
- `project_checklist_items` (C): sparse; `item_key` in the 27 keys (check), `done`, `done_by?`,
  `done_at?`; unique (`project_id`, `item_key`). **The template tables are not built** (P1 = A): the
  default checklist is `config/prodmee/slate.php`; a company's own copy will be a C table.
- `project_comments` (C): `author_id?`, `author_name?` (import only, P8 = A), `body`, `deleted_at?`,
  `deleted_by?`.
- `project_links` (C): `label?` (≤ 120), `url` (http or https, ≤ 2048, check), `position`,
  `created_by?`, `deleted_at?`.
- Every child refers to its project by (`company_id`, `project_id`) → `projects(company_id, id)`.
- `project_members` (C, P2-02 half 1): `user_id` → `users` (restrict), `added_by?` → `users` (set
  null), timestamps; unique (`project_id`, `user_id`); index (`company_id`, `user_id`,
  `project_id`); (`company_id`, `project_id`) → `projects(company_id, id)`. **No `relation` column**
  (P1 = A): member or external is read from the person's membership role. **No key to
  `company_user`** (C6): memberships are deleted when someone leaves, so the rows stay and give
  nothing while the person cannot enter the company; the add action allows only an active
  membership of this company. Removing a person deletes the row (P2 = A); the activity log keeps
  who and when.
- **Co-productions (P2-02 half 2; D7–D9, C2, C5, C8, P16 = B).** The design's `project_companies`
  row with an always-present `owner` row and a `relation` column is **not** what was built: the
  owner is the project's own `company_id`, and only partners have rows.
  - `company_partner_codes` (C): `company_id` (unique) → `companies`, `code_hmac` (64, unique; the
    lookup), `code_encrypted` (APP_KEY; shown again to the company's owners and admins),
    `rotated_by?` → `users` (set null), timestamps. One code per company; rotating replaces it.
  - `project_companies` (C, the **owner** company's row): `company_id` → `companies`, `project_id`,
    `partner_company_id` → `companies`, `access` (`read`, `edit`; check), `status` (`invited`,
    `active`, `declined`, `removed`; check), `ended_by?` (`owner`, `partner`; check), `invited_by?`,
    `decided_by?` → `users` (set null), `decided_at?`, `ended_at?`, timestamps. (`company_id`,
    `project_id`) → `projects(company_id, id)` (restrict); check `partner_company_id <> company_id`;
    partial unique (`project_id`, `partner_company_id`) where status is invited or active (one open
    partnership per pair); unique (`id`, `partner_company_id`) for the partner's own key; indexes
    (`company_id`, `project_id`) and (`partner_company_id`, `status`). Rows are never deleted: a
    removal or a leave sets `status = removed` with `ended_by` and `ended_at`; archiving the project
    keeps them (C5).
  - `partner_project_members` (C, the **partner** company's row): `company_id` (the partner) →
    `companies`, `partnership_id`, `user_id` → `users` (restrict), `added_by?` → `users` (set null),
    timestamps; unique (`partnership_id`, `user_id`); index (`company_id`, `user_id`);
    (`partnership_id`, `company_id`) → `project_companies(id, partner_company_id)` (restrict), so a
    row can only name its own company's partnership. Members only (P16 = B; the action refuses
    externals). Removing a person deletes the row.
  - Reading across the two companies is only through `PartnerAccess` (tenancy.md X5a–X5f); a
    partner's writes run inside setter S7 (`PartnerWrite`).
- **Documents and the cover (P2-03; D13, P1, P16).** The §6 note "files with collections `cover`,
  `script`, `bible`, `budget_doc`, `deck`, `media`, `general`" became:
  - `company_files` (C): collections `company_logo`, `project_cover`, `project_document` (check);
    `original_name?` (200) and `checksum?` (SHA-256 hex) added; `declared_type` and `mime_type`
    widened from 32 to 100 characters (Office MIME types are up to 73); unique (`company_id`, `id`)
    for composite keys. `meta.pages` holds a PDF's page count (P2-06: from `pdfinfo`, with
    `meta.pdf` `ok`, `protected` or `unreadable`, `meta.text` `text`, `mixed`, `scanned`, `too_long`
    or `unreadable`, `meta.text_pages`, `meta.text_chars`, and `meta.text_object` when the whole
    text is kept as the object `<key>/text`; C-S6: `meta.thumbs`, the number of page thumbnails kept as
    `<key>/page-N.jpg`, the first 24, rendered on demand to choose a cover). `visibility` is **not** a column: the
    audience rule per collection is in code (TD-050 closed).
  - `project_documents` (C, new): `company_id`, `project_id` → `projects(company_id, id)`,
    `file_id` → `company_files(company_id, id)` (unique), `collection` (`pitch_deck`, `scripts`,
    `bible`, `budget`, `general`; check), `label?` (120), `position`, `added_by?` → users (set null),
    `added_as_company_id?` → companies (the partner that added it; never scopes), `deleted_at?`,
    `deleted_by?` → users (set null), timestamps; index (`company_id`, `project_id`, `collection`,
    `position`). No versions (P2-05).
  - `projects.cover_file_id?` → `company_files(company_id, id)` (restrict; cleared by the action
    before its file is removed).
  - The unified `files` design at the top of §4 (owner_type/owner_id) is superseded.
  - What AI reads (R1, 2026-11-17): PDF and images as document and image blocks; CSV, Word (DOCX),
    PowerPoint (PPTX) and Excel (XLSX, every sheet) as text, extracted when a Sícala turn or an
    auto-fill run is sent (`OfficeText`). The text is never stored: no column holds it. Keynote and
    encrypted PDFs are stored only.
- **Sales and share links (P2-04; plan `P2-04-06-plan.md` Part A, rulings QA1–QA12, DA-T1–T16,
  conditions C1, C2).** The §6 rows above, as built:
  - `buyers`: as designed, plus `created_by`, `deleted_by`, soft delete (STANDARDS §2.5, C2);
    unique (`company_id`, `lower(platform)`) where `deleted_at is null` (DA-T12); `notes` ≤ 2,000;
    unique (`company_id`, `id`) for composite keys.
  - `pitches`: as designed; (`company_id`, `project_id`) → projects and (`company_id`, `buyer_id`)
    → buyers, both restrict; the six statuses as a check; `status_changed_at`, `created_by`,
    `deleted_by`, soft delete; no uniqueness on (project, buyer) (DA-T11).
  - `project_share_links`: **the token is not stored**: `token_hash` (SHA-256, unique) for lookup
    and `token_encrypted` to show the link again (DA-T1); one row per token, at most one live per
    project (partial unique on `project_id` where `revoked_at is null`, replacing the design's
    `project_id unique`, DA-T3); `share_documents` default **false** (QA9, C1), `expires_at?`
    (QA7), `view_count`, `last_viewed_at?` (QA8), `revoked_by?`. Revoked, never deleted.
  - `showcases`: `token_hash` and `token_encrypted` as above; `share_docs` named
    `share_documents`, default **false** (C1); `expires_at?`, `view_count`, `last_viewed_at?`,
    `deleted_by`, soft delete (C2).
  - `showcase_projects`: as designed; composite keys to showcases (cascade) and projects
    (restrict); removed outright (an association, C2).
- **Tasks and the calendar (CH-010; CH-011 X3).** Added 2026-12-06: CH-010 built these tables
  without this section; written here as built. All scope C (tenancy.md).
  - `tasks` (C): `company_id`, `title` (200), `description?`, `project_id?` → `projects(company_id,
    id)` (restrict), `due_on?` (date), `priority` (`high`, `medium`, `low`; check; default medium),
    `status` (`todo`, `in_progress`, `review`, `done`; check; default todo), `completed_at?`,
    `created_by?` → users (set null), timestamps, soft delete; unique (`company_id`, `id`); indexes
    (`company_id`, `project_id`, `status`) and (`company_id`, `due_on`) where not deleted.
    **No longer read or written since CH-011:** `assignee_id?` (→ `company_user(company_id, user_id)`,
    set null), `due_notice_sent_on?`, `assignee_access_lost_notified_on?` and the index (`company_id`,
    `assignee_id`, `status`, `due_on`); left in place, dropped by TD-103.
  - `task_assignees` (C, CH-011 X3): the task's people, one row per task and person. `company_id`,
    `task_id` → `tasks(company_id, id)` (cascade), `user_id` → `company_user(company_id, user_id)`
    (cascade: a person who leaves the company leaves their tasks), `due_notice_sent_on?` (the due date
    this person was last told "due tomorrow" about), `access_lost_notified_on?` (when the task's
    creator was told this person no longer sees its project), `created_at`; unique (`task_id`,
    `user_id`); indexes (`company_id`, `user_id`, `task_id`) and (`company_id`, `task_id`).
    Filled once from `tasks.assignee_id` by `tasks:copy-assignees` (`--dry-run`, `--limit`,
    idempotent).
  - `task_comments` (C): `company_id`, `task_id` → `tasks(company_id, id)` (restrict), `author_id?`
    → users (set null), `body`, timestamps, soft delete with `deleted_by?`; index (`company_id`,
    `task_id`, `created_at`).
  - `events` (C): `company_id`, `title` (200), `type` (`meeting`, `shoot`, `deadline`, `delivery`,
    `callback`, `other`; check), `project_id?` → `projects(company_id, id)` (restrict), `all_day`,
    `starts_on?`/`ends_on?` (all-day) or `starts_at`/`ends_at?` (timed) (one kind per row and the order
    as checks), `created_by?` → users (set null), timestamps, soft delete; unique (`company_id`,
    `id`); indexes (`company_id`, `starts_at`), (`company_id`, `starts_on`), (`company_id`,
    `project_id`).
  - `event_invitees` (C): `company_id`, `event_id` → `events(company_id, id)` (cascade), `user_id`
    → `company_user(company_id, user_id)` (cascade), `invited_by?` → users (set null),
    `created_at`; unique (`event_id`, `user_id`); index (`company_id`, `user_id`, `event_id`).
  - `calendar_feeds` (C): a person's subscribe link. `company_id`, `user_id` →
    `company_user(company_id, user_id)` (cascade), `token_hash` (SHA-256, unique), `token_encrypted`,
    `include_tasks`, `last_used_at?`, timestamps; unique (`company_id`, `user_id`).
  - `company_settings.calendar_feeds_allowed` (default true).

## 7. Project depth (phase 2)

| Table | Scope | Columns | Notes |
|---|---|---|---|
| `budget_plans` | C | company_id, project_id (unique), currency | |
| `budget_categories` | C | company_id, budget_plan_id, name, budget_minor, position | The 11 default categories seed a new plan |
| `budget_items` | C | company_id, category_id, label, amount_minor, source_type?, source_id?, spent_on? | `source` links an item to a prepro cost, an engagement fee, etc. ("linked entries" in the prototype) |
| `talent_shortlist` | C | company_id, project_id, category (`director`, `cast`, `producer`), name, profile_id? → profiles, note?, status (`potential`, `contacted`, `interested`, `attached`, `passed`), source (`manual`, `sicala`), position | |
| `prepro_items` | C | company_id, project_id, list (`cast`, `crew`, `locations`, `equipment`), name, detail?, cost_minor?, position | Document buckets use `files` (`breakdown`, `schedule`, `dood`, `contracts`) |
| `distribution_contacts` | C | company_id, project_id, name, email, group (`cast`, `crew`, `other`), role?, unique(project_id, email) | Recipients for "notify cast and crew" |
| `project_notifications_sent` | C | company_id, project_id, group, subject, file_id?, sent_by, recipient_count, sent_at | Record of every bulk email |

Production docs (`dailies`, `shooting_plan`) use `files` with `is_current` to pin the current version.

**As built in P2-05** (DB-1–DB-14; tenancy.md v2.6, pii-map v2.1):
- `budget_plans`: as designed, created on the first write (no row for a project without one); a
  currency check (`^[A-Z]{3}$`); `unique(company_id, id)` for the composite keys below.
- `budget_categories`: company_id, **project_id**, plan_id, name, position, **linked_list?** (`cast`,
  `crew`, `locations`, `equipment`; one per plan among live rows), created_by, deleted_by, soft delete.
  **No `budget_minor`**: a department's figures are its lines' sums. The eleven standard departments
  are offered by a button, never seeded (QB11 = A).
- `budget_items`: company_id, **project_id**, category_id, label, **budget_minor**, **spent_minor**
  (both ≥ 0), position, soft delete. **No `source_type` / `source_id`** (DB-2 = B: linked costs are
  read from `prepro_items` by `linked_list`, never copied).
- `talent_candidates` (the design's `talent_shortlist`): company_id, project_id, category, name,
  role?, status, note? (≤ 2,000), **source** (`person`, `ai`), position, added_as_company_id? (a
  partner's addition), soft delete. No `profile_id` yet.
- `prepro_items`: as designed, plus added_as_company_id? and soft delete; `cost_minor` ≥ 0 in the
  project's budget currency.
- `distribution_contacts`: company_id, project_id, name, **email?**, **audience_group** (`group` is a
  reserved word), soft delete; unique (project_id, lower(email)) among live rows with an email. No
  `role`.
- `project_notifications_sent`: **not built** (DB-5 = A: notify opens a draft; TD-064).
- Documents: the pre-production, production, post and delivery documents are `project_documents`
  collections (`prepro_breakdown`, `prepro_schedule`, `prepro_permits`, `prepro_contracts`,
  `dailies`, `shooting_plans`, `post`, `delivery`), not `files`; **`pinned_at`** (one pinned live
  document per project and collection) replaces `is_current`.
- `project_links.collection?` (`post`, `delivery`; null = the project's own links).
- `companies.storage_quota_bytes?` (null = the platform default, 50 GB).
- Videos (MP4, MOV) are `company_files` rows of the `project_document` collection, uploaded in parts
  (`meta.multipart` while pending).
Post and delivery use `files` and `project_links` with collections `post` and `delivery`.

## 8. Greenlight (phase 3)

As built in P3 (2026-11-27; `docs/reviews/P3-plan.md` "Data model", differences 1–14). Every table is
scope C. Children refer to their pipeline by (`company_id`, `greenlight_id`) → `greenlights(company_id, id)`;
a seat and an approver to the person's membership by (`company_id`, `user_id`) → `company_user`.

| Table | Scope | Columns | Notes |
|---|---|---|---|
| `greenlight_committee_members` | C | company_id, user_id, added_by?, created_at; unique(company_id, user_id) | Committee per company; no seed (the prototype seeded three) |
| `greenlights` | C | company_id, project_id (unique), stage (`submission`, `initial`, `gutcheck`, `quadrant`, `ready`, `committee`), status (`open`, `greenlit`, `passed`), round ≥ 1, dev_loops ≥ 0, manager_id?, created_by?, submitted_at?, sent_at?, decided_at?, dropped_at_stage? (set exactly when passed, equal to stage; greenlit only at committee) | One pipeline per project; "in committee" is read from the stage (no `committee` status); `passed` is shown "Not approved". Only `Greenlight\Actions\Transitions` writes stage, status and round, each a conditional UPDATE |
| `greenlight_intake` | C | company_id, greenlight_id (unique), fields jsonb (an object; keys in config), documents_provided jsonb (a list of the 17 codes), completed_at?, updated_by? | The six required keys are config, checked in code |
| `greenlight_approvers` | C | company_id, greenlight_id, stage (`initial`, `gutcheck`), user_id, added_by?; unique(greenlight_id, stage, user_id) | An active owner, admin or member |
| `greenlight_votes` | C | company_id, greenlight_id, stage (the four voting stages), round, user_id? (null on erasure: "Deleted user"), value (`yes`, `no`, `abstain`); unique(greenlight_id, stage, round, user_id) | A vote changes until the stage is decided; `round` increases on reopen and reconsider, old votes are kept |
| `greenlight_quadrant_scores` | C | company_id, greenlight_id, quadrant (`creative`, `finance`, `production`, `business`), user_id? (null on erasure: "Deleted user"), score (`strong`, `ok`, `weak`)?, note? (≤ 5000); unique(greenlight_id, quadrant, user_id) | P3 walk D1: each person's own score and note (insiders and committee members score); the Quadrant vote opens when each quadrant has a score by someone who still counts (D4). Replaces the shared `greenlight_quadrants` (dropped) |
| `greenlight_quadrant_documents` | C | company_id, greenlight_id, quadrant, project_document_id → `project_documents(company_id, id)`, added_by? | Files are project documents of the internal-only `greenlight` collection (P6 = A) |
| `greenlight_checklist` | C | company_id, greenlight_id, item_no (1–22), received (`yes`, `no`, `na`)?, result (`pass`, `flag`, `na`)?, note? (≤ 2000), updated_by?; unique(greenlight_id, item_no) | The 22 items are config, not rows; one manager per pipeline, none per item (P5 = A) |
| `greenlight_notes` | C | company_id, greenlight_id, author_id?, body (≤ 2000), edited_at?, deleted_by?, deleted_at? | Soft delete, as project comments |
| `greenlight_events` | C | company_id, greenlight_id, stage, round, event (`submitted`, `approved`, `rejected`, `sent_to_committee`, `needs_dev`, `greenlit`, `reopened`, `reconsidered`), tally jsonb? (`yes`, `no`, `abstain`, `pool`, `closed_early`), note?, actor_id?, created_at | The decision log everyone who views the pipeline reads (P10 = A); append-only (a trigger; the one change allowed is an erased actor set to null). Every action also writes `company_activity` |

## 9. Content marketplace (phase 4)

| Table | Scope | Columns | Notes |
|---|---|---|---|
| `writer_profiles` | U | user_id (unique), pen_name?, representation?, status (`active`, `paused`) | Persona that unlocks the Content door |
| `stories` | P | writer_id → writer_profiles, title, format, genre?, language?, logline, tagline?, concept?, why_now?, references_text?, production_stage (`concept`, `script`, `packaged`, `proof`, `pilot`, `partial`, `completed`), status (`draft`, `available`, `negotiating`, `optioned`, `withdrawn`), published_at?, search tsvector | Indexed for full-text search |
| `story_co_writers` | P | story_id, profile_id? or name, role | |
| `story_documents` | P | story_id, file_id → files, kind (`one_pager`, `deck`, `bible`, `script`, `treatment`, `sample`, `video`, `other`), visibility (`public`, `gated`), position | |
| `story_access_requests` | C | company_id, story_id, document_id?, requested_by, status (`pending`, `granted`, `declined`), decided_at? | A company asks to see gated material |
| `story_access_grants` | C | company_id, story_id, document_id?, granted_by, expires_at? | |
| `story_interest` | C | company_id, story_id, user_id, created_at | Powers the "producers interested" count |
| `offers` | C | company_id, story_id, created_by, deal_type (`option`, `buyout`, `shopping`, `development`, `writing_fee`, `profit_share`), exclusive boolean, term_months?, status (`draft`, `awaiting_writer`, `awaiting_producer`, `accepted`, `declined`, `withdrawn`, `frozen`), accepted_at?, project_id? → projects | `frozen` when another exclusive deal on the same story is accepted |
| `offer_messages` | C | company_id, offer_id, side (`producer`, `writer`), author_id?, kind (`offer`, `counter`, `revised`, `message`, `accept`, `decline`), terms jsonb?, note? | The negotiation thread. `terms` is a list of label/value pairs per deal type |

### 9.1 As built (P4 run 1, 2026-12-06)

- **`writer_profiles`** (U): `id`, `user_id` unique → users (restrict), `pen_name` varchar(80) **required**
  (the planned column was optional: a writer is shown by pen name only, P2), `representation` varchar(200)?,
  `status` (`active`, `paused`; check), timestamps. Made by sign-up, "Become a writer" or `writer:create`.
- **`stories`** (P): `id`, `writer_id` → writer_profiles (restrict), `title` varchar(200), `format`
  varchar(24) (the Slate's fixed list; check, **dropped in P4 run 3**: the content lists), `genre` varchar(24)? (the Slate's list; the content lists since P4 run 3), `language`
  varchar(8) **required** (ISO 639-1), `logline` varchar(500) (empty while a draft; publishing needs it),
  `tagline` varchar(200)?, `concept` text? (≤ 5000; check), `why_now` text? (≤ 2000; check),
  `references_text` varchar(500)?, `production_stage` (seven; check; default `concept`), `status` (five;
  check; default `draft`), `published_at`? (check: set unless a draft), **added:** `withdrawn_at`?,
  `withdrawn_by`? → users (set null; the writer, or the platform admin who unpublished it: the story is then
  locked for its writer), `withdraw_reason` varchar(500)? (an admin's reason, shown to the writer),
  timestamps. `search` is a **generated** tsvector (`simple`) over title, logline, tagline, format, genre
  and language only (Clearance Q4: never the concept, never a document's name or text), folded by the
  immutable SQL function `content_fold` (lower case, accents removed); GIN index. Indexes
  (`writer_id`, `created_at`), (`status`, `published_at`).
- **`story_documents`** (P): `id`, `story_id` → stories (cascade), `file_id` unique → **`user_files`**
  (the writer's file, restrict), `kind` (eight; check), `name` varchar(120) (the writer's label),
  `visibility` (`public`, `gated`; check; default `gated`), `position` integer, timestamps. Index
  (`story_id`, `position`). At most 20 a story (application).
- **`user_files`** (as company files took documents in P2-01): the collection check gains
  `story_document`; `declared_type` and `mime_type` widen to 100; **added** `original_name` varchar(200)?
  and `checksum` char(64)?. A writer's story documents count against 2 GB per writer
  (`prodmee.files.user_quota_bytes`).
- `story_co_writers` is not built (tech debt, TD-106).

As built in P4 run 2 (scope C; composite keys with `company_id`, `BelongsToCompany`; the writer reads
them only through tenancy X1 and X2, and writes them only inside setter S10):

- **`story_access_requests`**: `id`, `company_id`, `story_id` → stories (restrict), `requested_by`? →
  users (set null), `status` (`pending`, `granted`, `declined`, `revoked`; check), `acknowledged_at`
  (required: the confidentiality note), `decided_at`?, timestamps. Partial unique (`company_id`,
  `story_id`) where status in (`pending`, `granted`); indexes (`company_id`, `story_id`), (`story_id`,
  `status`). **One table for
  requests and grants**, for the whole story: `story_access_grants` and `document_id` are not built.
- **`story_interest`**: `id`, `company_id`, `story_id` (restrict), `user_id`? → users (set null),
  `created_at`; unique (`company_id`, `story_id`), index (`story_id`): the count is companies. Written by a request or an
  offer.
- **`offers`**: `id`, `company_id`, `story_id` (restrict), `created_by`? → users (set null),
  `deal_type` (six; check), `exclusive`, `term_months` (1–36; check), `terms` jsonb (the current terms:
  1–10 of {label ≤ 60, value ≤ 120}), `status` (`awaiting_writer`, `awaiting_producer`, `accepted`,
  `declined`, `withdrawn`, `frozen`; check; no `draft`), **added** `frozen_from`? (the state to return
  to: one of the two awaiting states), `frozen_reason`? (`optioned`, `unpublished`, `withdrawn`),
  `frozen_by_offer_id`? (the exclusive deal that paused it); check: `frozen_from` and `frozen_reason`
  set exactly when `frozen`; `accepted_at`? (check: set when `accepted`), `project_id`? → projects
  (`company_id`, `id`); timestamps. Partial unique `offers_live` (`company_id`, `story_id`) where status
  in the two awaiting states or `accepted`; indexes (`company_id`, `status`, `updated_at`), (`story_id`,
  `status`).
- **`offer_messages`**: `id`, `company_id`, `offer_id` → offers (`company_id`, `id`, cascade), `side`
  (`producer`, `writer`, **`prodmee`**), `author_id`? → users (set null; null for Prodmee's notes),
  `kind` (`offer`, `counter`, `revised`, `accept`, `decline`, `withdraw`, `freeze`, **`resume`**; no
  `message`, phase 5), `reason`? (the pause's reason), `terms` jsonb?, `note`? (≤ 2000; check),
  `created_at`. Index (`company_id`, `offer_id`, `created_at`).

Accepting an offer runs in one transaction: the story row is locked first (every deal write takes the
story, then the offer), the offer re-read and checked; then, in the offer's company only (S10): the
offer becomes `accepted`, one project is created (`development`, `origin = content`, `proprietary`,
`story_id` set) with its one person, and `offers.project_id` is set. An **exclusive** accept makes the
story `optioned` and pauses every other open offer on it (`frozen`, reason `optioned`), each in its own
company. Prodmee's unpublish and the writer's withdraw pause the open offers too (reasons
`unpublished`, `withdrawn`); the republish and the new publish return them to `frozen_from`. A story's
status follows its offers: `negotiating` while any is open, else `available`, until an exclusive
accept.

As built in P4 run 3 (2026-12-07; V4, Pedram's run 2 walk):

- **`content_list_options`** (P, platform vocabulary; no company): `id`, `kind` (`format`, `genre`;
  check), `code` varchar(24) (unique with `kind`; a built-in's code, or one made from the English name
  for an added option), `builtin` boolean, `name_en` and `name_es` varchar(60)? (null on a built-in =
  its translated label), `position` integer, `hidden_at`? (hidden: not offered for a new choice, kept
  on the stories that have it), `created_by`? and `updated_by`? → users (set null; platform admins),
  timestamps. **No row until the admin changes a list**: the built-ins come from the Slate's config;
  the first change of a kind writes that kind's built-ins as rows, in the admin's own transaction
  (never a migration). Nothing is deleted. At most 40 options a kind (application); names unique per
  kind and language, case-insensitive (application). Migration
  `2026_12_09_100001_create_content_list_options_table` (structure only).
- **`stories.format`**: the check `stories_format_check` (the eight built-in codes) is dropped
  (`2026_12_09_100002_drop_stories_format_check`); the column stays varchar(24). The application
  accepts a visible option, or the story's own current value (`StoryRequest`).
- **Deal → project** (V4e, decided by Pedram, "Use 'Other'"): a format or genre that is one of the
  Slate's built-in codes goes to the project as it is; otherwise the project's format is `other` and
  its genre empty, and the story's own names are added to the project's `notes` line ("Format in
  Content: …", "Genre in Content: …"). The project tables and their checks are unchanged; S10 writes
  the same one project row.
- **Sícala's Content door**: `user_ai_conversations.door` takes the value **`content`** (the writer's
  own Sícala; no database check, as `slate`). The content door lists and opens only those; the
  personal door never those. A company's conversations never have it.

## 10. Social (phase 5)

| Table | Scope | Columns | Notes |
|---|---|---|---|
| `posts` | P | author_id → users, as_company_id? → companies, door (`slate`, `content`, `crew`), body?, link_url?, link_title?, media_file_id?, repost_of_id? → posts, project_ref_id?, kind (`user`, `system`), visibility (`public`, `connections`) | System posts: greenlit, new casting call, story published |
| `post_likes` | P | post_id, user_id, unique | |
| `post_comments` | P | post_id, author_id, body | |
| `connections` | P | requester_id, addressee_id, status (`pending`, `accepted`, `ignored`), responded_at?, unique pair | |
| `follows` | P | follower_id, followee_id, unique pair | |
| `conversations` | P | kind (`direct`, `group`, `offer`), subject_type?, subject_id?, last_message_at | `offer` links a thread to a deal |
| `conversation_participants` | P | conversation_id, user_id, last_read_at? | |
| `messages` | P | conversation_id, sender_id?, body, attachments uuid[] | |

## 11. Executive Producer (phase 6)

| Table | Scope | Columns | Notes |
|---|---|---|---|
| `scripts` | C | company_id, project_id, file_id → files, label?, page_count?, text_extracted_at?, language? | Extracted text stored in S3, not the database |
| `script_breakdowns` | C | company_id, script_id, kind (`summary`, `overview`, `casting`, `crew`, `locations`, `equipment`, `placement`), status (`queued`, `running`, `done`, `failed`), model, data jsonb, locale, version, generated_by, generated_at? | AI output; regenerating creates a new version |
| `script_characters` | C | company_id, script_id, name, gender?, age_range?, nationality?, languages?, physical?, description?, relationships?, nudity?, role_size?, scene_count?, image_file_id? | Normalised from the casting breakdown so casting can link to characters |
| `booking_slots` | C | company_id, project_id, department (`casting`, `crew`, `locations`, `equipment`, `placement`), title, detail?, quantity_needed, source (`manual`, `sicala`), breakdown_ref?, position | |
| `booking_candidates` | C | company_id, slot_id, profile_id?, name, contact?, fee_text?, status (`contacted`, `negotiating`, `booked`, `passed`) | |
| `engagements` | C | company_id, project_id, kind (`cast`, `crew`), role, talent_type?, profile_id?, talent_name?, manager_name?, status (`pending`, `in_progress`, `closed`, `hired`), budget_minor?, cost_minor?, offer jsonb?, signed_at?, extra jsonb | The cast table and crew table. `extra` holds user-defined columns |
| `engagement_columns` | C | company_id, project_id, kind, key, label, position | User-defined columns for the tables above |
| `engagement_requirements` | C | company_id, project_id, kind, requirement_type (`document`, `info`), label | "Needed documents / info" lists |
| `engagement_comments` | C | company_id, engagement_id, author_id?, body | Files (legal docs, drafts, signed) via `files` |
| `job_postings` | C | company_id, project_id, kind (`cast`, `crew`), department?, title, talent_type?, description?, location?, dates_text?, rate_text?, status (`draft`, `open`, `filled`, `closed`), published_at?, filled_by_profile_id? | Shared with the Crew door: an open crew posting is visible to crew users |
| `application_columns` | C | company_id, posting_id, label, position | Kanban columns per posting (customisable) |
| `applications` | C | company_id, posting_id, applicant_user_id?, applicant_name, profile_id?, column_id?, status (`new`, `reviewing`, `shortlisted`, `selected`, `rejected`, `withdrawn`), rating smallint (0–5), starred boolean, review_by_manager boolean, has_selftape, has_photos, has_resume | Up to 15,000 per posting: indexed (posting_id, column_id), paged server-side |
| `application_notes` | C | company_id, application_id, author_id?, body | |
| `ep_permissions` | C | company_id, project_id, user_id, tabs text[] (`summary`, `overview`, `casting`, `crew`, `locations`, `equipment`, `placement`, `chat`), chat_scope (`all`, `casting`, `crew`, `locations`, `equipment`, `placement`, `summary`) | Per-user tab access inside the EP module |

## 12. Crew (phase 7)

| Table | Scope | Columns | Notes |
|---|---|---|---|
| `crew_profiles` | U | user_id (unique), primary_department, departments text[], day_rate_min_minor?, day_rate_max_minor?, currency?, union_member boolean, availability_status (`available`, `busy`, `unavailable`), verified (`none`, `email`, `credits`, `imdb`), search tsvector | Persona that unlocks the Crew door |
| `crew_availability` | U | crew_profile_id, starts_on, ends_on, status (`available`, `booked`, `hold`) | |
| `crew_reels` | U | crew_profile_id, file_id? or url, title, position | |
| `crew_invitations` | C | company_id, posting_id?, project_id, crew_user_id, invited_by, message?, status (`sent`, `accepted`, `declined`), responded_at? | A producer invites a crew member to apply or join |

Applications made from the Crew door are rows in `applications` (§11). One posting, one application,
two views.

---

## 13. Relationships at a glance

```
users ─┬─ profiles ─ profile_roles / locations / credits
       ├─ company_user ─ companies ─ company_settings
       ├─ writer_profiles ─ stories ─ story_documents ─ files
       │                         └─ offers ─ offer_messages      (offers belong to a company)
       └─ crew_profiles ─ crew_availability / crew_reels
                                └─ applications ─ job_postings ─ projects

companies ─ projects ─┬─ project_members, project_companies
                      ├─ checklist, comments, links, files, pitches ─ buyers
                      ├─ budget_plans ─ categories ─ items
                      ├─ talent_shortlist, prepro_items, distribution_contacts
                      ├─ greenlights ─ intake / approvers / votes / quadrants / checklist / notes / events
                      ├─ scripts ─ breakdowns, characters
                      ├─ booking_slots ─ candidates
                      ├─ engagements, job_postings ─ applications
                      └─ (story_id) ← stories           (when created from a deal)
```

## 14. Legacy mapping (old platform → new)

Used by `legacy:import` (LEGACY-01, rulings of 2026-12-09). Full procedure in `MIGRATION-PLAN.md`.

| Old table | New table(s) | Notes |
|---|---|---|
| `users` | `users`, `company_user` | Every user joins the one import company. The active admin on the most projects → `owner`, other admins → `admin`, `member` → `member` (Q7). Never signed in → invited account, active membership (Q9). An existing account with the same email is matched, not changed. No `profiles` row (made when first needed); `platform_role` never set |
| `invitations` | not imported | Counted in the report (Q8) |
| `projects` | `projects`, `project_share_links`, `company_project_formats`, `company_project_genres` | Stage ids mapped (`desarrollo` → `development`, …); `origin` `interno`/`externo` → `internal`/`external` (empty → internal); budget tier `$0–1M` … `$20M+` → `0_1m` … `20m_plus`; `share_token` kept (hash and encrypted copy; `share_documents` false). Format and genre: a built-in code when the old value matches one, otherwise one of the import company's own options (P2-01, C7; Q3). Logline over 600: cut, the whole text in the notes (Q4). `stage_changed_at` from the old `updated_at` |
| `project_user` | `project_members` | The old relation is not imported: the person's role in the imported company decides (P2-02, P1 = A). The old platform has no partner companies, so nothing maps to `project_companies` |
| `project_files` | `company_files` + `project_documents`; a cover → `company_files` (collection `project_cover`) | `pending` until run 2 copies the object; `file` → `general`, `script` → `scripts`, `bible` → `bible`, `budget` → `budget`; the current cover (equal to `projects.cover_key`) becomes the project's cover when processed; a type not taken is left out (Q5) |
| `project_links` | `project_links` | Project-level links (no collection); position follows the old ids |
| `project_checklist` | `project_checklist_items` | Same item keys; `done_by` null, `done_at` the old `updated_at` |
| `comments` | `project_comments` | `author_id` from the old `user_id`; `author_name` only when that user is gone (P2-01, P8 = A) |
| `buyers`, `pitches` | `buyers`, `pitches` | Buyer `role` → `contact_role`; pitch status ids mapped (`preparando` → `preparing`, …); `next` → `next_step`, `last_contact` → `last_contact_on`; `status_changed_at` the old `updated_at` |
| `showcases`, `showcase_project` | `showcases`, `showcase_projects` | Tokens kept; `share_docs` → `share_documents` |
| `usage_events` | `company_usage_events` | `key_source` `legacy` (never counted toward a cap, Q11); cost converted exactly to `cost_micros` (USD); `project_id` dropped (Q10); `user_usage_events` not filled |
| `app_settings`, `login_codes`, `personal_access_tokens`, `sessions`, `password_reset_tokens` | never read | The import refuses an export that holds them (Q1). The Anthropic key is re-entered by an admin; users sign in again |
| every imported row | `legacy_id_map` | The old table and id, the new table and id, the export's suffix |

## 15. Open questions

| # | Question | Default if not ruled |
|---|---|---|
| Q1 | Can writers and crew sign up on their own, or only by invitation? | Open sign-up, behind a flag, off until launch |
| Q2 | Should companies be able to customise the production checklist and the greenlight checklist? | Not in v1; the tables allow it later |
| Q3 | Is a story visible to every company, or can a writer limit it to selected companies? | Visible to all companies; per-company limits later |
| Q4 | Does a company pay for AI usage on its own key, or does Prodmee bill it? | **Resolved (P1-06):** the platform key by default, usage tracked per company within a monthly cap; an own key is optional (owners only), and its usage does not count toward the cap |
| Q5 | Currency: one per company, or per project? | Per budget plan, defaulting to the company currency |
| Q6 | Usage cost unit: whole minor units (cents) lose precision, because a typical AI call costs a fraction of a cent and the old platform stores `decimal(12,6)` USD (P0-01 inventory, premise 5). Which unit do `usage_events` and `ai_model_prices` use? | **Resolved (P1-06):** micro-units of the currency (`cost_micros`, 1 USD = 1,000,000), converted exactly from the old `decimal(12,6)` |
