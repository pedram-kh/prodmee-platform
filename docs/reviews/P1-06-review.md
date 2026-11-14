# P1-06 Sícala core, with usage, cost and caps — review

Status: Cleared — walk passed (2026-11-14, `P1-06-walk.md`); the paging added after the walk-fix review (`b373381`) awaits Claude's clearance before the push · 2026-11-14 · Author: Claude Code · Branch `chunk/p1-06-sicala` · Not
pushed

## What we built and why

Sícala, the assistant, now works inside Prodmee. Open the orb on any page and ask in your own
words; the answer streams in. Sícala can look up your profile and your team. It can propose two
changes, updating your profile and inviting someone, but nothing happens until you press Confirm.
Conversations are kept, titled, and can be renamed or deleted. Owners and admins choose the
company's model, set a monthly budget, turn Sícala off, see what it costs, and (owners only) use
the company's own Anthropic key.

### Prototype coverage (as built)

Lines are in `docs/reference/prodmee-slate-content-crew-ep_vJul23l.html` (vJul23).

| Feature or screen | Coverage | As built |
|---|---|---|
| Launcher (the orb) and its states | Partly | The floating orb at the bottom right (CSS 914, 1251–1306; markup 1313), drawn in CSS with tokens. `idle` breathes, `thinking` spins until the first text arrives, `responding` pulses (3270–3298). A dot shows when a reply finished while the panel was closed (`notif`, 3297) |
| Panel: header, messages, input | Partly | The prototype's panel (1314–1331): orb, "Sícala", the subtitle, bubbles, the "●●●" bubble, empty-state example prompts, Enter / Shift+Enter (3255–3268). Replies stream. Not built: voice, read-aloud, attach (P8 = A). A right-hand sheet on desktop, full screen on phones |
| Conversation history | Partly | Per person (2746–2749), but stored on the server, per company. Added: the list (☰), new, open and continue, rename, delete, and a generated title (C7) |
| Confirm or reject a proposed change | Not in the prototype | A card with the exact fields (for an invitation: email, name, role, company) and Reject / Confirm. The prototype ran writes at once (2902 onwards) |
| Read tools | Not in the prototype | `get_my_profile`, `list_team_members` (search, pages, the member-list rule). The prototype dumped the app into the prompt (2840–2872). Identity, companies and role are in the context message instead (C6) |
| Write tools | Partly | `invite_member` (`invite_user` / `add_external`, 2760–2761) never proposes an owner (C2); `update_my_profile` is new. The other prototype actions belong to later phases (inventory I3) |
| Model choice | Partly | A select (4189–4191), but per company, owners and admins only: Sonnet 5.5 (default), Opus 5.5, Haiku 5.5. The prototype's models are retired |
| API key | Partly | Settings → API Key (4171–4193), but per company, owners only, encrypted on the server, last four shown, never in the browser |
| Settings → Usage | Partly | Totals, by person, by feature, recent activity (4198–4217), but per company and month, at each model's real prices including cached tokens. "Reset counters" removed |
| Recent activity, paged | Partly (added on Pedram's walk, W9) | The prototype lists recent calls (4211–4217). Now `GET /sicala/usage/calls`, cursor-paged (20 a page, newest first), with "Load more" as on the activity page |
| Usage by model | Not in the prototype (added on Pedram's walk, W9) | Settings → Sícala → Usage: calls, input and output tokens, cache reads and writes, and cost per model for the chosen month, beside by person and by feature |
| Monthly budget and the 80% warning | Not in the prototype | $50 per company (platform key only), $5 personal; a warning in the panel and one notification to owners and admins at 80% |
| Rate limit | Not in the prototype | 10 messages a minute, 200 a day per person |
| `sicala.enabled` | Not in the prototype | Company flag, on by default; off hides the orb and refuses the API |
| Streaming | Not in the prototype | Server-Sent Events from our own writer |
| Audit of every proposed or executed change | Not in the prototype | `*_ai_tool_runs` and activity rows (tool names only) |

## What shipped

| Sub-step | Commit | What |
|---|---|---|
| Inventory and plan | `db3cef1` | `P1-06-inventory.md`, `P1-06-plan.md` |
| S1 | `38f0447` | The provider layer over `anthropic-ai/sdk` 1.8 (`AnthropicProvider`, `FakeProvider`); prices, cost, usage, keys; rulings appended (C5) |
| S2 | `5c9556c` | Conversations, messages, tool runs (C and U pairs); the `Tool` contract, the registry and four tools; the proposal state machine |
| S3 | `d51b7ae` | The turn loop, streaming, context, titles, limits, the flag, prompt safety |
| S4 | `733d61f` | The company key, the usage report, `sicala:prune` |
| S5 | `ab1618b` | The web panel and Settings → Sícala |
| S6 | `326693a` | e2e, the live test, three fixes found by e2e |
| Review fix | `7752e4a` | Costs under a cent show four decimals (BR20) |
| Docs | `e243b95` | Review, break-reverts, gate board, screenshots, docs, tech debt |
| Review fixes | `030d4e6` | F1 the test-database guard; F2 the shared stream contract; F3 this record |
| Walk fixes | `462901e` | The two walk defects, items 1–5 of the walk-fix review, usage by model, TD-044 |
| Walk addition | `b373381` | Recent activity paged |
| Walk and clearance | (this commit) | `P1-06-walk.md`, the final gate board, change log, resumption |

**Changes for clearance, all cleared in the plan's rulings:**
- the Composer package `anthropic-ai/sdk` `^1.8` (1.8.0);
- the secret `ANTHROPIC_API_KEY`, empty in `api/.env.example`;
- the test-only variables `SICALA_FAKE_SCRIPT` (e2e env) and `ANTHROPIC_API_KEY_LIVE` (the
  shell, live test only);
- the `sicala.enabled` flag;
- `sicala:prune`, scheduled daily at 03:50;
- the `sicala_usage_warning` notification type.

No image change, no CI change, no new Horizon queue, no web package.

**Migrations** (structure only; none writes a row):
- `add_ai_columns_to_company_settings`;
- `create_ai_model_prices`, `create_company_api_keys`;
- `create_{company,user}_usage_events`;
- `create_{company,user}_ai_conversations`, `create_{company,user}_ai_messages`,
  `create_{company,user}_ai_tool_runs`.

**Routes:** 13 under `/company/sicala` and 10 under `/me/sicala` (04-API-DESIGN "Sícala").

## Rulings and conditions, and how each was met

- **P1 = A.** Our layer over the official SDK, behind `ModelProvider`, with `FakeProvider`.
  `AnthropicProviderTest` drives the real adapter through a scripted PSR-18 client.
- **P2 = B.** Sonnet 5.5 by default; Opus 5.5 and Haiku 5.5 per company, through `PATCH /company`
  (owners and admins: `CompanyPolicy::update`). There is no per-conversation picker.
- **P3 = A.** In the request, with `SicalaStream`/`SseEmitter`.
- **P4 = A.** $50 a company and $5 personal (config), the warning at 80% (`UsageWatcher`, once a
  month), refusal at 100%.
- **P5 / C6.** Four tools. A test proves that "who am I / which companies" needs no tool: the
  context carries the person, their companies and roles, and no `whoami` or `list_my_companies`
  exists. The rule is in 00-MASTER-ARCHITECTURE §9.
- **P6, P7, P9, P10, P11, P12 = A.** See the plan; the system prompt is in
  `Conversations/SystemPrompt.php`.
- **P8 = A.** No attachments.
- **P13 = A.** TD-030 widened. My inventory first called this a second defect; TD-030 already
  listed the path. Corrected in the inventory.
- **C1.** Tested in `ProposalsTest` and over HTTP in `ConversationsTest` (a confirm carrying
  different arguments). Break-reverts C1a and C1b.
- **C2.** Owner is excluded in the schema, the rules and `run()`. The card shows the exact email
  and role. `PromptSafetyTest` has a hostile member name and a model that obeys it. Break-revert C2.
- **C3.** `SecrecyTest` captures every log line of a whole turn, proposal and confirm, plus a
  failing turn. It finds no text, prompt, argument value or key in the logs or activity rows.
  Break-revert C3.
- **C4.** The four findings are below, and TD-040 re-evaluates `laravel/ai` at its next major
  version.
- **C5.** The rulings are appended to the plan.
- **C7.** History, new, open and continue, rename, delete, and a title (see "Titles").

### Why `laravel/ai` was not used (C4)

`laravel/ai` v1.4.0, tested in a scratch app (inventory I1):
1. continuing a conversation does not check who owns it (`RemembersConversations.php:36-41`);
2. a new message auto-denies every pending approval (`HandlesToolApprovals.php:78-131`), so a
   proposal cannot stay open;
3. an approval may edit the tool's arguments, so what runs may not be what the person saw;
4. its tables use bigint owners with no tenancy scope, and it does not report the 5-minute /
   1-hour cache-write split our cost needs.

Owning the proposals, storage and cost (D4, D7, D9) left only a fake and the SSE glue for it to
give. TD-040 re-checks this at `laravel/ai` 2.0.

### Titles (C7): how, and what they cost

After Sícala's first complete reply, `TitleWriter` makes one call to Claude Haiku 5.5:
- the input is the first message and the first reply, each cut to 1,000 characters, as JSON
  (data);
- at most 30 output tokens and `effort: low`;
- it asks for a title of at most six words, in the conversation's language.

The call is recorded as usage (`sicala_title`). It is about 150 input and 10 output tokens:
150 × $0.10/M + 10 × $0.50/M ≈ **US$0.00002 per conversation**. When the budget is reached or the
call fails, the title is the first 60 characters of the first message. A renamed title is never
overwritten.

## Gate board (final, verbatim)

After the review fixes, on the staged tree that is the `P1-06: review fixes` commit:
`P1-06-gate-board.txt` (full output, verbatim), full logs in `.gate-board/2026-11-14T13-19-05Z`.
All 19 gates exit 0:

```
exit=0  $ git rev-parse --short HEAD && git status --short | grep -v "^[AM]  " | head; true
exit=0  $ cd api && composer test            Tests:    499 passed (2773 assertions)
exit=0  $ cd api && composer analyse         [OK] No errors (Larastan, level max)
exit=0  $ cd api && composer format:check
exit=0  $ cd api && composer audit --no-dev
exit=0  $ cd web && npm ci
exit=0  $ cd web && npm run typecheck
exit=0  $ cd web && npm run lint
exit=0  $ cd web && npm run format:check
exit=0  $ cd web && npm run test             Test Files  40 passed (40) · Tests  129 passed (129)
exit=0  $ cd web && npm run i18n:check
exit=0  $ cd web && npm audit --omit=dev
exit=0  $ scripts/check-contract.sh          Contract check passed
exit=0  $ cd web && npm run e2e              16 passed (52.0s)
exit=0  $ cd web && npm run e2e:dev          16 passed (57.3s)
exit=0  $ scripts/smoke-web.sh               Web smoke test passed
exit=0  $ docker build -t prodmee-api:local api/
exit=0  $ scripts/smoke-image.sh prodmee-api:local   Image smoke test passed
exit=0  $ docker run … rhysd/actionlint:1.7.12   actionlint-ok
```

`composer test` went from 479 to 499: the 17 `TestDatabaseGuardTest` cases and the 3
`StreamContractTest` cases. The web suite went from 126 to 129: the 3 contract specs.

Before the review fixes, at `e243b95`: `.gate-board/2026-11-14T12-45-55Z`, all 19 gates exit 0:

```
exit=0  $ git rev-parse --short HEAD && git status --short | grep -v "^[AM]  " | head; true
exit=0  $ cd api && composer test            Tests:    479 passed (2702 assertions)
exit=0  $ cd api && composer analyse         [OK] No errors (Larastan, level max)
exit=0  $ cd api && composer format:check    {"tool":"pint","result":"passed"}
exit=0  $ cd api && composer audit --no-dev
exit=0  $ cd web && npm ci
exit=0  $ cd web && npm run typecheck
exit=0  $ cd web && npm run lint
exit=0  $ cd web && npm run format:check
exit=0  $ cd web && npm run test             Test Files  40 passed (40) · Tests  126 passed (126)
exit=0  $ cd web && npm run i18n:check
exit=0  $ cd web && npm audit --omit=dev
exit=0  $ scripts/check-contract.sh          Contract check passed
exit=0  $ cd web && npm run e2e              16 passed (52.0s)
exit=0  $ cd web && npm run e2e:dev          16 passed (57.0s)
exit=0  $ scripts/smoke-web.sh               Web smoke test passed
exit=0  $ docker build -t prodmee-api:local api/
exit=0  $ scripts/smoke-image.sh prodmee-api:local   Image smoke test passed
exit=0  $ docker run … rhysd/actionlint:1.7.12   actionlint-ok
```

The live test (`--group=live-ai`) is excluded from `composer test` (phpunit.xml) and was not run:
it needs Pedram's key.

## Break-reverts

All 32 cases fail as expected (`P1-06-break-reverts.md`): the 23 built with the chunk, and the nine
for the review fixes (F1a–F1e, F2a–F2d).

Three first attempts survived, and none showed a gap in the code:
- **C1a:** `confirm()` reloads the run from the database, so request input could not reach it
  that way. It is a second guard.
- **BR18:** scoping the panel's styles does not break it, because the scope attribute does reach
  this panel's root.

- **F1c:** the in-process test called the prohibit helper itself, so removing it from
  `AppServiceProvider::boot()` went unseen. That was a gap in the test, not in the guard. The test
  now boots the provider.

All three were redone against the claim itself and now fail.

## End to end and screenshots

- `web/e2e/sicala.spec.ts`, desktop EN and phone ES, on the scripted model
  (`e2e/sicala-script.json`):
  - open the panel (`expectOverlay`, axe);
  - "who is on my team?": the status line, then the streamed reply;
  - a proposal shows the exact email and role; Reject: "Not done";
  - asked again and confirmed: "Done", and the invitation is on the Team page;
  - the history lists the conversation;
  - Settings → Sícala counts the calls.
- **Runs on the final spec, all 16 of 16, with full output kept** (TD-035 did not recur):
  - `npm run e2e` ×3: 51.9 s, 52.0 s, 51.9 s;
  - `e2e:dev`: 58.0 s;
  - both screenshot runs: 54.3 s, 53.5 s;
  - plus the gate board's runs.
- **Screenshots** in `P1-06-screenshots/`: `{desktop,phone}-{en,es}-{24-sicala-empty,25-sicala-proposal,26-sicala-confirmed,27-sicala-history,28-sicala-settings}.png`
  (20 files).

## Found while building (and fixed)

1. **Company routes inside a stream.** The stream's body runs after the company middleware has
   cleared the current company, so every company query failed closed. The stream now re-enters the
   company, membership and role that the middleware verified for that request. That is a new
   setter, S5, listed in `tenancy.md` and checked by `TenancyArchTest`.
2. **A failed turn logged content (C3).** `report($e)` wrote the exception, and a query exception
   carries its bindings: the invitee's email was in the e2e log. A failed turn now logs the
   exception's class, code and ids only, with a test.
3. **The fake's tool-call ids** repeated across PHP processes (e2e). They are now random, like
   real ids.
4. **Settings → Sícala on a direct page load** waited forever for the role: the same bug P1-05
   found on the activity page. It now loads when the role is known, with a regression spec.
5. **Scramble** inferred the transcript as `unknown[]` and `''`. It is now typed through view
   classes (`TranscriptItemView`, `TranscriptRunView`), as P1-05 did for activity.

## Code review fixes (F1–F3)

The code review accepted the chunk with two required fixes.

### F1. The test databases are guarded by structure

This was the second time an artisan command run with `--env=testing` reached Pedram's dev
database. `--env` only names the environment: without `PRODMEE_ENVIRONMENT_FILE`, Laravel still
loads `api/.env` and its database. Being careful is no longer what protects the database; the
application refuses.

- **(a)** With `APP_ENV=testing` the application refuses to boot unless the default connection's
  database is `prodmee_test`, `prodmee_smoke` or `prodmee_e2e`.
  - The check is `TestDatabases::assertTestingDatabase`, called first in
    `AppServiceProvider::register()`, before any query can run.
  - It reads `DB_URL` the way Laravel will at connect time.
  - The error names the database, for example: `Refusing to boot: APP_ENV is "testing" but the
    database is "prodmee", which is not a test database (prodmee_test, prodmee_smoke,
    prodmee_e2e).`
- **(b)** `migrate:fresh`, `migrate:refresh`, `migrate:reset` and `db:wipe` run only against those
  databases, in every environment (local, production, testing). There are two layers, because
  Laravel fires `CommandStarting` only outside unit tests:
  - every `artisan` process: a listener reads the connection the command will use (its
    `--database` option or the default) and throws `Refusing to run <command>: the database is
    "…"`;
  - in-process calls (`Artisan::call`): each command's own `prohibit()` switch, set at boot from
    the default connection.
  - The list is a constant in `app/Support/Database/TestDatabases.php`, not configuration: no
    environment variable can widen it.
- **(c)** `TestDatabaseGuardTest` has 17 cases. Most start a real `php artisan` against
  `prodmee_guard_probe`, a database that does not exist, so a missing guard fails to connect (a
  different message) and can drop nothing. The cases cover:
  - the incident itself (`migrate --env=testing`);
  - `DB_URL`;
  - all three allowed databases;
  - each destructive command in `local` and `production`;
  - the `--database` option;
  - the listener's pass-through;
  - the in-process switch through `AppServiceProvider::boot()`.

  Break-reverts F1a–F1e. The rule is in `CLAUDE.md` §8, `STANDARDS.md` §2.10 and 07-TESTING.
- **What changes for Pedram:** `php artisan migrate:fresh` (and the other three) on the dev
  database `prodmee` is now refused. Recreating the dev database is a deliberate act outside
  artisan (`dropdb`/`createdb`, then `migrate`).
- **(d) What the incident created in the dev database**, read-only (SELECTs and `pg_dump
  --schema-only`), verbatim in `P1-06-dev-database.txt`:
  - The command (11:47:36Z) applied the five S1 migrations, `2026_11_14_100001` to `100005`,
    batch 5. A check right after it found the four new tables in `prodmee` only (0 in
    `prodmee_test` and `prodmee_e2e`).
  - What exists there now:
    - the tables `ai_model_prices`, `company_api_keys`, `company_usage_events` and
      `user_usage_events`, all with 0 rows;
    - the columns `company_settings.ai_model` and `ai_monthly_cap_micros`, null on every row.
  - **The schema dump of those five tables is identical, line for line, to `prodmee_test`'s**,
    which the suite builds from this branch's migrations. The S1 migration files have not changed
    since (one commit, `38f0447`).
  - The branch migrations missing from the dev database are exactly the six `2026_11_14_2000xx`
    conversation, message and tool-run tables. No migration is in the dev table that is not on
    the branch. **So the walk's `php artisan migrate` is a no-op for the five S1 migrations and
    runs only those six.**

### F2. The streaming events are a shared contract

- `contracts/sicala-stream-events.json` lists all eight events and their exact fields: `string`,
  `string|null` or `object<string>`, with an example of each.
- **API:** `StreamContractTest` drives the real routes through every event: a read tool, a
  proposal, a confirm and a provider failure. It decodes each event with JSON objects kept as
  objects and checks:
  - no event outside the contract;
  - no field missing or added;
  - every value of its type;
  - every event of the contract sent at least once.

  It also checks the fixture's own examples and the checker itself.
- **Web:** `sicalaStream.ts` now holds the table `SICALA_STREAM_EVENTS`, the source of the
  `SicalaEventName` type. The parser accepts only an event of the contract with exactly its fields,
  and drops anything else. `sicalaStream.spec.ts` checks that:
  - the table equals the fixture;
  - every example parses exactly as sent;
  - an unknown, extended, incomplete or mistyped event is dropped.
- **A new or changed event fails one side until all three agree** (break-reverts F2a–F2d;
  F2d changes the fixture alone and fails both sides).
- **A formal schema is deferred:** TD-043. 04-API-DESIGN and 07-TESTING point at the fixture.

### F3. This record

This section, the break-reverts in `P1-06-break-reverts.md`, the dev database evidence, and the F1
trap in the resumption notes.

## CI

First CI run of the chunk branch: all five jobs green (`api`, `web`, `contract`, `image`, `e2e`) at `5a6a4c9`, https://github.com/pedram-kh/prodmee-platform/actions/runs/43623155266.

## Walk fixes (W1–W5)

Pedram's walk with a real key failed at W2: every message ended in "Something went wrong in
Sícala". It was two defects, one after the other. Neither showed in any automated gate.

### The two defects

1. **Every tool was sent `strict`** (`ToolRegistry::definitions`). Strict mode rejects
   `minLength`, `maxLength`, `minimum`, `maximum` and `maxItems`, which our schemas use, so
   Anthropic answered 400 before the model ran. The log showed only `reason: bad_request`. The
   cause was found by capturing the exact HTTP body the SDK sends and checking it against the
   API's structured-outputs rules.
2. **A tool call with no arguments went back as `"input": []`.** With strict gone, round 1 worked:
   the model called `list_team_members` with no arguments. We stored the input as an empty PHP
   array, and PHP encodes that as a JSON array. Round 2 (sending the result back) got a 400, and
   so did every later message in that conversation. Found from the database: the stored block's
   input was `array`.

### Why no gate caught them

Every automated test, and the e2e suite, uses `FakeProvider`, which accepts any request. The
adapter tests drove the real SDK through a scripted transport but checked that our fields arrived,
not that Anthropic would accept them. The live test made one call with no tools used. So nothing
ever checked a request against the API's rules, and nothing real ever sent a tool result back.
My review compounded it: deviation 2 described `strict` as off, without checking the code.

### What changed

- **W1. The defects.**
  - Tools are sent without `strict`, and `ToolsTest` fails if any offered tool is strict with a
    keyword strict mode rejects.
  - `AnthropicProvider::wireMessage` sends an empty tool input as `{}`. This happens at send time,
    so conversations already stored are fixed too.
  - `AnthropicProviderTest` checks the raw body.
- **W2. A rejected request leaves a trace (item 1).**
  - For a 4xx, `ProviderFailed` carries Anthropic's error `type` and `message`. These name the
    rejected field and are not conversation text.
  - Any `sk-ant-` string is redacted and the message is capped at 500 characters.
  - `sicala.provider.failed` and the new `sicala.title.failed` log them beside the reason and the
    status. They never log the request body or the key.
  - The exception's own message stays the code, so nothing upstream reaches `report()` or the
    error renderer.
  - `SecrecyTest` proves the line has the type and message and no text or key.
  - This changes C3's "ids, tool names, statuses and token counts only" for this one line, as
    ruled in the walk-fix review.
- **W3. Recovery (item 2).**
  - `WireTranscript::repair` runs on every history sent. A tool call without a result gets an error
    result ("No result was recorded for this call. Nothing was changed."). A result whose call the
    history window cut off is dropped. Results come first in their message, and empty text blocks
    are dropped.
  - Nothing stored is rewritten.
  - The repair closes three holes, and the contract test covers all three:
    - a turn that crashes between the model's answer and the results;
    - a proposal that **expires** (confirming it is refused and no result was ever stored, so the
      next message would have been another 400; the break-revert shows it);
    - a history window that starts after a call.
  - A round-2 provider failure was already valid (its results are stored before the call), and
    its test stays.
- **W4. The offline contract (item 4).**
  - `tests/MessagesApi.php` encodes the Messages API rules that can be checked offline, M1–M14:
    - fields;
    - model and stream;
    - system;
    - message order and roles;
    - mid-conversation `system` placement;
    - non-empty text;
    - tool_use ids, names and object inputs;
    - every call answered next, results first;
    - every result has its call;
    - thinking signatures;
    - tool schemas and strict;
    - `tool_choice`;
    - effort;
    - cache breakpoints.
  - `MessagesApiContractTest` produces every kind of request through the real routes on the fake.
    It then sends each through the real adapter (`wireBody`), with no network, and checks the
    exact bytes. The kinds of request:
    - the first round;
    - a tool round without and with arguments;
    - after a rejection, a confirm and a superseded proposal;
    - after a failed round;
    - after a crash and after an expired proposal;
    - a cut history window;
    - the title calls.
  - It also checks that the checker catches both walk defects and a missing result.
- **W5. The live group (item 3).** `--group=live-ai` now has four tests, all on Haiku 5.5:
  - the context answer with no tool;
  - a read-tool round trip: `get_my_profile` with no arguments and `list_team_members` with a
    query, the answer, then a second message in the same conversation;
  - a real proposal confirmed (the invitation exists, the model goes on, then a second message);
  - a real proposal rejected (nothing made, the model told, then a second message).

  A test that gets an `error` event fails with the logged provider error, so a 400 shows its
  field. Each test prints its own measured cost.

  **Cost of a full run:** about 15 calls (4 title calls included). Each call is about 4,000 input
  tokens (system prompt, four tools and history) at $0.10 per million, and a few hundred output
  tokens at $0.50 per million. That is about US$0.01 for the run; even with long thinking on every
  call it stays under US$0.05.

### The addition from the walk (W9): usage by model

Pedram asked for usage broken down by model as well:
- **API:** `UsageReport` adds `byModel`: calls, input and output tokens, cache reads and writes,
  and cost per model for the month, most expensive first. It is in the `@response` of
  `GET /sicala/usage`, so the OpenAPI spec and the generated client carry it.
- **Web:** a "By model" table on Settings → Sícala → Usage, between by-feature and recent
  activity. Model names come from the same labels as the model picker; EN and ES.
- **Tests:** `SicalaSettingsTest` checks `byModel` against the usage rows, with two models.
  `SicalaSettingsPage.spec` checks the table's rows, including a sub-cent cost.
- The P1-06 screenshot `28-sicala-settings` predates the table.

### The second addition from the walk: Recent activity is paged

After looking at usage by model, Pedram asked for pagination on Recent activity, which showed only
the 20 most recent calls.
- **API:** a new route, `GET /sicala/usage/calls` (company and personal, the same access as the
  usage report: owners and admins, or the person). It uses `?month=&cursor=&limit=` (default 20,
  max 100) and returns the month's calls newest first, with `meta.nextCursor`. That is the
  platform's cursor convention (04-API-DESIGN).
- The monthly report no longer carries `recent`, which the paged route replaces.
- The OpenAPI spec and the client are regenerated. Company operations go from 29 to 30.
- **Web:** Recent activity loads from that route, and "Load more" (EN/ES) adds the next page and
  disappears after the last, as on the activity page. Changing the month starts again from the
  first page.
- **Tests:** `SicalaSettingsTest` pages through the calls (limit 3: three, a cursor, then one and
  no cursor), checks the month filter, and checks that a member is refused.
  `SicalaSettingsPage.spec` checks "Load more" appends the next page and goes away. Break-revert
  W9b: "Load more" without the cursor fails the spec.
- This change came after Claude's review of the walk fixes, so it needs clearance before the
  push.

### Final gate board, at `4639cb1`

`P1-06-gate-board.txt` (full output, verbatim), full logs in `.gate-board/2026-11-14T17-33-59Z`.
All 19 gates exit 0:
- `composer test`: 508 tests (2846 assertions);
- Larastan: no errors;
- web: 130 tests;
- the contract check;
- `e2e` 16/16 (51.7 s) and `e2e:dev` 16/16 (54.2 s);
- both smoke tests and actionlint.

### An e2e failure on the gate board of `b373381`, explained and fixed

The board's `npm run e2e` failed once: phone ES, `sicala.spec.ts` ("element not found" for the
proposal card). The kept run (`web/test-results/runs/2026-11-14T17-27-18-202Z/`) shows the cause:
- The page snapshot still had "Invita a Sícala Guest" in the input, and the API log has only one
  `POST …/messages`, so the second message was never sent.
- The test waited for the Send button to be *visible*. That button is always visible and only
  disabled while a reply streams.
- The reply's text shows before its stream ends, so the test pressed Enter while `streaming` was
  still true, and `submit()` ignores that and keeps the draft.

It was a race in the test, not the product. Before this it had passed on every run by timing.
`e2e:dev` passed in the same board. The test now waits for Send to be *enabled* (nothing
streaming, draft not empty) before each message. Afterwards `npm run e2e` ran three times, 16 of
16 each (51.9 s, 53.0 s, 52.8 s). TD-035's unexplained failure is unrelated; this one is
explained.

### Gate board

On the staged walk-fix tree: `P1-06-gate-board.txt` (full output, verbatim; replaces the review-fix
run), full logs in `.gate-board/2026-11-14T17-00-29Z`. All 19 gates exit 0. `composer test` has
508 tests (2831 assertions): 499 before, plus 9 for the walk fixes. Larastan reports no errors. The
web suite has 129 tests. `e2e` and `e2e:dev` each passed 16 of 16 (51.7 s and 54.0 s). Both smoke
tests and actionlint pass. The live group is excluded from this run.

### Break-reverts

W1a, W1b, W2a and W3 (in `P1-06-break-reverts.md`) all fail as expected; none survived.

### Not covered

- An offline checker covers only rules written down. The live group is the only proof that
  Anthropic accepts these requests, and it runs only when Pedram runs it.
- The model's choices in the live tests (which tool it calls, with which arguments) vary between
  runs. A live test can fail because the model chose differently, not because a request was
  rejected. Its failure message says which.

## Deviations and honest limits

1. **No server-side refusal fallback** (the plan had it on; TD-041). When it acts, part of a reply
   comes from another model with usage split per model, which per-call pricing does not handle. A
   refusal shows "Sícala could not answer that".
2. **Tools are sent without `strict: true`, since the walk fixes.** This item first said so while
   the code did the opposite: `ToolRegistry` marked every tool `strict`, which was walk defect 1
   below. The stated reason was also wrong. Strict mode does allow optional properties; what it
   rejects are the length and range limits our schemas carry. The server validates every input
   with the API's own rules either way (`ToolRegistry::validate`).
3. **The panel is a modal dialog on desktop too** (the plan and the prototype have it beside the
   page). Focus stays in the panel while it is open; Escape and ✕ close it. A decision open with
   Pedram: TD-044, due by P1-07 at the latest.
4. **The SSE events are not in the OpenAPI spec** (the plan had a `SicalaStreamEvent` schema).
   Since review fix F2 they are a shared contract checked from both sides; a formal schema is
   TD-043.
5. **Export and erasure are stated, not built** (TD-042). The platform has no export or erasure
   command yet; the rules are in `pii-map.md`.
6. **Personal usage has no screen yet** (TD-038, P1-07); the person's own cap still applies.
7. **One write per reply.** A second write proposed in the same reply fails with
   `one_change_at_a_time`, and the model is told.
8. **A key is not tested when saved.** A wrong key shows `sicala_key_invalid` on the next message.
9. **A database change outside the tests.** Early in S1, one `php artisan migrate --env=testing`,
   run without the test environment file, applied the S1 migrations to Pedram's local dev
   database: four new empty tables and two nullable columns, no rows. These are the migrations the
   walk applies anyway, so nothing was rolled back. Laravel also loaded `api/.env` for that command
   and one `route:list` (I did not open the file). Review fix F1(d) confirms the dev database
   matches this branch exactly, and F1 makes a repeat impossible.
10. **The floating orb** sits over the bottom-right corner of long pages, as a floating button does
    (see the Settings → Sícala screenshot); it moves out of the way when the panel opens.
11. **Costs under a cent** were first shown as $0.00. They now show four decimals (BR20).
12. **Costs are list-price estimates** (TD-039); the invoice is the source of truth (stated on the
    screen).

## Tech debt opened

- TD-036: a stream cannot be resumed after a container restart.
- TD-037: stream capacity at Staging.
- TD-038: no platform-wide usage view.
- TD-039: prices are loaded from config.
- TD-040: re-evaluate `laravel/ai` (C4).
- TD-041: no refusal fallback.
- TD-042: export and erasure.
- TD-043: the stream events have no formal schema (review fix F2).
- TD-044: the panel is modal on desktop; a decision open with Pedram (walk).
- TD-030 widened (P13).

## For Pedram's walk

Setup (Docker running). The migrations add the Sícala tables and write no rows; on your dev
database they run only the six conversation tables (F1(d)):

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform && git switch chunk/p1-06-sicala
```

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && composer install && php artisan migrate && php artisan sicala:prices
```

**The one line to add to your own `api/.env`** (I never read or edit that file), with your Anthropic
key from console.anthropic.com:

```
ANTHROPIC_API_KEY=sk-ant-…your key…
```

Then three terminals (the API must be on 8010; the worker is Horizon):

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan serve --port=8010
```

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan horizon
```

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/web && nvm use && npm ci && npm run dev
```

These are real calls to Anthropic on your key. The whole walk costs a few US cents on Sonnet 5.5.

| # | Step | Expect |
|---|---|---|
| W1 | Sign in, choose a company you own; the orb is at the bottom right | Click it: the panel opens with example prompts |
| W2 | Ask "Who is on my team?" | A "Looked up the team" line, then the answer streams in, with names from your team |
| W3 | Ask "Which companies am I in, and what is my role?" | Answered with no tool line (from the context, C6) |
| W4 | Ask it to invite an address you control in Mailpit, as a member | A "Proposed change" card with that exact email and role; nothing sent yet |
| W5 | Reject it; then ask again and Confirm | Reject: "Not done", no mail. Confirm: "Done", the invitation mail in Mailpit, and the invitation on the Team page |
| W6 | Ask it to invite someone as **owner** | It cannot: it says owners are invited on the Team page, and no card can make an owner (C2) |
| W7 | Ask it to update your profile headline; Confirm | Your profile shows the new headline |
| W8 | ☰: the conversation has a short title; rename it; start a new one; delete the old one | All as expected; the deleted one disappears |
| W9 | Sidebar → Sícala: change the model to Haiku 5.5, set the budget to 1, save; ask something | Usage shows the calls and their cost; at 80% of $1 the panel warns, at $1 it refuses until next month |
| W10 | Untick "Sícala is on", save | The orb disappears; tick it again |
| W11 | Phone width (375px): open the panel | Full screen, one header row, readable cards |
| W12 | Activity page | "Sícala proposed / confirmed / did" rows, with the tool name only |

Optional, your own key on the company: Settings → Sícala → Company API key (owners). The usage
then shows that key, and the budget no longer applies. The opt-in live test:

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && ANTHROPIC_API_KEY_LIVE=sk-ant-… php vendor/bin/pest --group=live-ai
```

## Deploy-log entry

deploy-log entry: none (no environment yet). At the Staging chunk:
- `ANTHROPIC_API_KEY` in Secrets Manager;
- `php artisan sicala:prices` after migrating;
- the load balancer's idle timeout (60 s or more) and no buffering for `text/event-stream`
  (TD-037).
