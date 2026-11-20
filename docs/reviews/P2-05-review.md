# P2-05 A project's depth — review

Status: **Closed — approved** (walk passed, Pedram 2026-11-20; push cleared by Claude, Pedram's go; CI green at `f11bd47`) · 2026-11-20 · Board 19 of 19 at `44d4df4` · Drafted by Claude Code, reviewed by Claude ·
Branch `chunk/p2-05-depth` (from `baf1a18`, the P2-04 close), pushed.

PROD-DATA RISK: NONE. No environment exists. Six new, empty tables (`budget_plans`,
`budget_categories`, `budget_items`, `talent_candidates`, `prepro_items`, `distribution_contacts`);
nullable columns on `project_documents` (`pinned_at`), `project_links` (`collection`) and
`companies` (`storage_quota_bytes`); `project_documents.collection`'s check widened with eight
codes. No migration writes a row; every existing row stays valid.

## Before this chunk: P2-04's close and `main`

P2-04 was pushed and closed: `f2feacb` green, then `baf1a18` "P2-04: CI green and close" (docs only).
CI at `baf1a18` first came back **cancelled** (the e2e job hit its 15-minute limit after an
8.5-minute package install; the other four jobs passed). Pedram re-ran it: **attempt 2 is green, all
five jobs** (https://github.com/pedram-kh/prodmee-platform/actions/runs/44431018142). `main` and `origin/main` were then fast-forwarded to `baf1a18` (TD-008);
`git rev-list --left-right --count origin/main...main` = `0 0`. P2-05 is built on `baf1a18`.

## What we built and why

A project now carries its production depth, each part its own section of the project page after
the checklist, in the prototype's order (QB9 = A):
- **Budget:** departments and lines with budgeted and spent amounts in the plan's currency (any of
  the company's nine; changing it converts nothing). "Load standard departments" adds the eleven of
  the prototype; Cast, Crew, Locations and Equipment count their pre-production costs as spent. The
  server sums every figure in minor units (CLP has none).
- **Talent shortlist:** directors, cast and producers being approached, each with a role, a note and
  a status picked from a menu.
- **Pre-production:** cast, crew, locations and equipment lists (with costs), and four document
  folders: breakdown, schedule, permits and releases, contracts and insurance.
- **Production:** daily reports (a dated list) and shooting plans (one current: the pinned one, else
  the newest; the others superseded).
- **Post-production and Delivery:** viewing links, documents, and **video screeners** (MP4 and MOV up
  to 5 GB) uploaded in parts straight to storage and played in the page.
- **Distribution list and "Notify cast and crew":** contacts by group; notify opens a draft in the
  person's own mail program with the group in BCC. Prodmee sends nothing.
- **Storage:** every company has a quota (50 GB unless a platform admin sets another on the
  console); uploads past it are refused before anything is signed; owners and admins see the use and
  what deleted files will free, and when.

Who sees what (D-B1):

| Section | Owner company | Read partner | Edit partner | External |
|---|---|---|---|---|
| Budget plan | edit | read | read (QB2 = B) | none |
| Shortlist | edit | read | edit (S7; removes its own) | none (QB1 = B) |
| Pre-production lists | edit | read, with costs | edit, never a cost (C4) | read, no costs (QB3 = B) |
| Contracts & insurance folder | edit | read | edit | none (QB3 = B) |
| Other pre-production folders, dailies, shooting plans | edit | read | edit | read |
| Production documents removal | owners and admins only (QB5 = C) | — | — | — |
| Post and delivery (videos, links) | edit | read, plays | edit, plays | none (QB8 = B) |
| Distribution list and notify | edit, notify | none | none (DB-7 = A) | none |

### Prototype coverage (as built)

| Feature or screen | Coverage | As built |
|---|---|---|
| Budget tracker (vJul23 3936–3975) | Partly | **Matches:** departments, spent against budget with a bar, "% used · … left/over", "Load standard departments" (the eleven of 3938, linked lists), linked pre-production costs. **Differs:** a department's figures are the sums of its lines, each line with a budgeted and a spent amount (the cleared schema; the prototype has one budget per department and lines as "what closed"); any of nine currencies (QB10 = A); minor units summed by the server (DB-3); links by a fixed list key, not by name (DB-2 = B); one department's new-line form opens at a time |
| Talent shortlist (3624–3649) | Partly | **Matches:** the three categories, name, role, note, five statuses, "AI suggestion" badge. **Differs:** the status is a menu (QB12 = B); externals never see it (QB1 = B); the badge has no writer until P2-06 |
| Pre-production (3666–3719, 3755) | Partly | **Matches:** the four lists with costs and the four folders. **Differs:** externals see no costs and no contracts (QB3 = B); a partner never sets a cost (C4); `.xls` refused, DOCX added for breakdown and contracts (DB-9) |
| Production documents (3760–3851) | Partly | **Matches:** dailies and shooting plans, CURRENT and SUPERSEDED for plans. **Differs (QB4 = B):** dailies are a dated list with no current; one pinned plan, else the newest; removal by owners and admins only (QB5 = C) |
| Distribution and notify (3773–3796) | Partly | **Matches:** the list by group and the draft in the person's own mail program with BCC (QB6 = C). **Differs:** email optional (DB-8); the owner company only (DB-7); more than 100 addresses: copy them; the draft names the project and claims no attachment; "Import cast & crew" not built |
| Post and delivery (3863–3896, 2596–2597) | Partly | **Matches:** viewing links and inline playback. **Differs (QB7 = B, QB8 = B, D-B6):** MP4 and MOV up to 5 GB in parts, not transcoded; company and partners only; full masters out (TD-063) |
| Storage quota | Not in the prototype | D-B6, C5, TD-059 closed: the quota, the settings card, the console setting |
| Audiences per section | Not in the prototype | D-B1: the prototype shows externals everything |

## Commits

| Commit | Sub-step |
|---|---|
| `39893b5` | B-S1: tenancy.md v2.6 and pii-map v2.1 first; the migrations (structure only); the models; `DepthSchemaTest` |
| `d505e85` | B-S2: the budget plan (API, audiences, money, the web section) |
| `a526619` | B-S3: the talent shortlist |
| `2bf0080` | B-S4: pre-production lists and folders (C4; document sections) |
| `baf4ede` | B-S5: production documents (dated lists, the current plan, pinning, QB5) |
| `c4f3ffb` | B-S6: video in parts, playback, storage quota, post and delivery, CORS, CSP, prune |
| `1c76b36` | B-S7: distribution list and notify |
| `7937c61` | B-S8: the depth e2e and the sample screener (amended once before any push: the script's formatting) |
| `44d4df4` | P2-05: walk fixes — F1, F2, R1, R3 (amended once before any push: an e2e locale fix, below) |

Each sub-step was committed only after the whole local check (API tests, Larastan, Pint, typecheck,
lint, format, unit tests, i18n, contract) passed.

## Walk and walk fixes (2026-11-20)

Pedram walked P2-05 at `03f464a`: **passed** (B1–B6, T1–T3, R1–R4, D1–D3, V1–V6, N1–N3, Q1–Q2,
P1–P2; desktop in English, phone width in Spanish). Two findings and Claude's review items, all in
one code commit, `44d4df4` "P2-05: walk fixes". PROD-DATA RISK: NONE (web layout, one access rule
made stricter, CI; no table, no migration).

**F1 — the filter bars on one line.** As written ("fits one line at 1280 px; the search box may
shrink") it could not be met: at 1280 px the content is 984 px, and the list's nine controls with
Clear and "N shown" measured about 1,140 px in English and 1,350 px in Spanish even with compact
controls (the option labels are the bulk: "Cualquier presupuesto" alone is 177 px). Asked; the
ruling (Pedram and Claude, 2026-11-20): a **More filters** menu. As built:
- The Projects list uses the Board's content width (route meta `wide`, `AppShell.vue`).
- Both bars keep Search, Format, Genre, People, and **Stage on the list** (it fits in Spanish at
  1280 px, so it stays); Origin, Budget, Co-production and Archived are in the **More filters**
  popover (`ProjectFilterBar.vue`), each with a visible label. The button reads "More filters · N"
  when N of them are set; Clear resets every filter; the address keeps every filter as before. An
  external's menu has Co-production (and Archived on the list) only, as before.
- Compact controls in the bar: 13 px text above phone width (phones keep 16 px, so iOS does not
  zoom), narrower side padding, each select sized to its choice (`field-sizing: content`), a 6 px
  gap; the search box shrinks to `--filter-search-min-w` (140 px). In Spanish at 1280 px it is at
  that minimum and its placeholder is cut ("Buscar por título o").
- The frame (`FilterBar.vue`) is shared with the sales pipeline, which gets the same 6 px gap and
  the narrower Clear.
- e2e `slate-filters.spec.ts`: one row at 1280, 1440 and 1920 px, owner and member, list and Board,
  in EN and ES (both language orders run); the list's left edge and width equal the Board's; no
  sideways scroll at 1024 px; a filter set in the menu is counted on the button and cleared by
  Clear; Escape closes the menu and returns focus to its button; axe with it open; at 375 px the
  menu works on both pages. Unit: the count (stage in the bar not counted), the external's menu.

**F2 — the shortlist's rows.** One compact line per name on desktop: the name and role on the left
(the role beside the name), the status menu as wide as its content and the remove button on the
right; Add at normal size beside its two fields; at 375 px the row and the form wrap. No behaviour
change. e2e: the name and status share a middle, the status narrower than a third of the row, Add
beside its fields, no sideways scroll, for the owner (desktop and phone) and the read partner
(desktop and 375 px).

**R1 — `seesDocuments` is an allowlist.** `ProjectAccess::DOCUMENT_COLLECTIONS` lists the collections
for each of `internal`, `partner_read`, `partner_edit`, `external` and `client`; an audience not
listed or a collection not listed for it gives false (`ProjectAccess.php`). The other helpers
(`seesNotes`, `seesBudget`, `seesMoney`, `seesShortlist`, `seesVideo`, `seesComments`,
`seesDistribution`) were already `in_array` allowlists or `===` comparisons, false for an unknown
audience; unchanged, and now tested. `AudienceAllowlistTest`: six unknown audiences (`partner`,
`viewer`, `INTERNAL`, `internal `, empty, `guest`) see no collection, no section and none of the
seven; a made-up collection (`casting_tapes`) is hidden from all five audiences; the five audiences'
lists equal the rulings. Break-reverts R1a and R1b.

**R2 — B12c re-run with its exit code: 1** (`P2-05-break-reverts.md`, walk fixes).

**R3 — CI's e2e job** (`.github/workflows/ci.yml`):

| | Before | After |
|---|---|---|
| e2e job time limit | 15 minutes (at `baf1a18` the suite step alone took 11 min 40 s; attempt 1 was cancelled at the limit) | **30 minutes** |
| Chromium's system packages | downloaded every run: the "Install Chromium system dependencies" step took 24 s at `baf1a18` (Chromium itself was already cached by Playwright version) | apt's `.deb` files cached (`actions/cache`, the pinned v6.1.0 already used; key `playwright-apt-<os>-<playwright version>`); the step's time after is **not measured yet**: it shows on the first two runs after the push (the first fills the cache) |

No new action or service. The cache directory is set by an apt config file written in the job.

**R4 — deviation 13 cannot happen in a running server.** One request, one application, one guard:
- `api/docker/Caddyfile:15`: `php_server` with no `worker` directive, so FrankenPHP runs PHP in
  classic mode: every request runs `public/index.php` afresh.
- `api/public/index.php:18-20`: each request builds a new application and handles one request.
- The cache is per application: `AuthManager::guard()` keeps each guard in `$this->guards`
  (`api/vendor/laravel/framework/src/Illuminate/Auth/AuthManager.php:74`), and the guard keeps its
  user for the rest of that application's life (`.../Illuminate/Auth/RequestGuard.php:47-58`).
- In a Pest test one application serves every request of the test, so the second person's request
  meets the first person's cached guard. `php artisan serve` (the dev API) is PHP's built-in server:
  one script run per request too. No Octane, Swoole, RoadRunner or FrankenPHP worker package is
  installed (`api/composer.json`). Horizon's workers are long-running, but no job reads the request
  guard (`grep -rn "Auth::\|auth()" api/app`: no match; `CurrentCompany` is `scoped()`, forgotten
  before every job, `api/app/Support/Tenancy/CurrentCompany.php:12`).
- **TD-065** records it, triggered by any long-running server mode.

**R5 — TD-066:** "Import cast & crew into the distribution list" (not built).

**Also fixed (found while taking the screenshots):** `slate-depth.spec.ts`'s audience test chose
Acme in English whatever the project's language, so in the Spanish desktop run (the screenshot
swap) it waited for "Acme Films · Owner" and timed out (150 s). The cause was read from the run's
`results.json` and page snapshot (the picker showed "Acme Films · Propietario") before the fix; the
test now uses the project's language. Amended into the code commit before any push; the Spanish run
then passed (9 passed, 1 skipped). The board above is at the amended commit.

**Walk-fix deviations and limits:**
- W1. F1 as written could not be met; the More filters menu is Pedram's and Claude's ruling.
- W2. In Spanish at 1280 px the search box is at its 140 px minimum, its placeholder cut.
- W3. `field-sizing: content` is in Chrome and Safari; elsewhere a select is as wide as its longest
  option (as before) and the bar wraps.
- W4. The sales pipeline's bar shares the frame: a 6 px gap and a narrower Clear there too.
- W5. R3's "after" time for the system packages is measured only after the push.

New translation keys (EN and ES): `slate.filters.more`, `slate.filters.moreCount`.

## Decisions, rulings and conditions, and how each was met

| Item | How |
|---|---|
| QB1 = B, QB3 = B, QB8 = B, DB-7 = A, DB-10 (D-B1) | `ProjectAccess::seesMoney`, `seesShortlist`, `seesDistribution`, `seesVideo`; `seesDocuments` hides budget, contracts, post and delivery from externals. Hidden: absent from lists and 404 singly (`BudgetTest`, `ShortlistTest`, `PreproTest`, `VideoTest`, `DistributionTest`) |
| QB2 = B | `ProjectPolicy::editBudget`: the owner company only; partners 403 |
| QB4 = B, DB-4 | Dated collections newest first; `pinned_at` with a partial unique index; `ProjectDocuments::currentPlan` (`ProductionTest`, `DepthSchemaTest`) |
| QB5 = C | `removeDocument`: production documents by the owner company's owners and admins only |
| QB6 = C, DB-5 = A, D-B4 | Addresses for one draft, capped at 100, only to the owner company's people on the project; `project.notify_opened` with the group and count; `Mail::fake` nothing sent (`DistributionTest`); TD-064 |
| QB7 = B, D-B6, PQ3, PQ4, CQ1 | Multipart video (16 MiB parts, three at a time, resume), the `ftyp` check, 15-minute playback URLs renewed with the access check, MP4 and MOV (`VideoTest`, `video.spec.ts`, the e2e) |
| QB9 = A | The sections after the checklist in the prototype's order |
| QB10 = A, DB-3 | `Currency::exponent()`; money in minor units; sums by the database; no conversion |
| QB11 = A | "Load standard departments", again after a removal, named in the person's language |
| QB12 = B | The status menu |
| DB-1 = A | One plan per project, made on the first write under a lock on the project row |
| DB-2 = B | `linked_list`, one per plan (partial unique index); the read sums live costs once |
| DB-6 | Post and delivery collections, video, and `project_links.collection` |
| DB-8 = A | Optional email, `email:rfc`, unique per project ignoring case |
| DB-9 = A | The budget set plus DOCX for breakdown and contracts; `.xls` refused |
| DB-12 | Activity: `project.budget_changed`, `shortlist_changed`, `prepro_changed`, `distribution_changed`, `notify_opened`, `document_pinned`, `media_link_added/removed`, `company.storage_quota_changed`; kinds, lists, collections and counts only, never a name, email or amount (each test asserts it) |
| DB-13 | Every depth write on an archived project is 409 |
| DB-14 | No Sícala tool; `source` (`person`, `ai`) and the badge built; auto-fill unchanged |
| D-B5 | pii-map v2.1: the outside-people rule applied to the new columns |
| **C4** | A partner's request with `costMinor` (even null) is 403 (`setPreproCost`); the partner sees costs; break-revert B13 |
| **C5** | The quota is counted inside the owner company; a partner's upload under S7 is the owner's file (`VideoTest`); company settings show the use and "… freed on <deletion + 30 days>" |
| PQ2 = A, CQ2 = A | 50 GB default; pending uploads counted at their declared size |
| Clearance 5–10 | CORS `PUT` and `ETag` (`storage:cors`, `StorageContractTest`); CSP `media-src` (`csp.spec.ts`, `smoke-web.sh`); MP4 and MOV, 5 GB, 16 MiB parts; the quota column and console setting; `files:prune` aborts multipart uploads after 24 hours; tenancy rows for partner writes (S7) |

## Tests

- **API (Pest):** `tests/Feature/Depth/` — `DepthSchemaTest` (4), `BudgetTest` (11), `ShortlistTest` (7),
  `PreproTest` (6), `ProductionTest` (3), `VideoTest` (9), `DistributionTest` (4); plus the updated
  exact-key tests of the project page (`can`), `OpenApiTest`, `StorageContractTest`,
  `ValidationMessagesTest`.
- **Web (Vitest):** `money.spec.ts`, `budget.spec.ts`, `shortlist.spec.ts`, `prepro.spec.ts`,
  `production.spec.ts`, `video.spec.ts` (parts, resume, a full quota, the player's renewal, the
  storage card), `distribution.spec.ts`, `csp.spec.ts`, axe in each.
- **e2e:** `slate-depth.spec.ts` — the owner's full pass on desktop (EN) and phone (ES), a real MP4
  through the multipart path and played (readyState, duration), the notify draft checked never
  opened; an external's and a read partner's views; axe and the CSP guard.

## Gate board

**Walk fixes: 19 of 19 at `44d4df4`**, clean tree (`P2-05-gate-board.txt`, logs `.gate-board/2026-11-20T01-29-18Z`):
- API: 1,060 tests (7,312 assertions). Web: 323 unit tests.
- e2e on the build: 44 passed, 6 skipped (`web/test-results/runs/2026-11-20T01-30-52-699Z`).
- e2e on the dev server: 44 passed, 6 skipped (`…2026-11-20T01-35-53-929Z-dev`).

Before the walk: **19 of 19 at `7937c61`**, clean tree (`P2-05-gate-board.txt`, logs `.gate-board/2026-11-19T01-58-02Z`):
- API: 1,052 tests (7,152 assertions). Web: 322 unit tests.
- e2e on the build: 42 passed, 6 skipped (`web/test-results/runs/2026-11-19T01-59-37-985Z`).
- e2e on the dev server: 42 passed, 6 skipped (`…2026-11-19T02-04-33-744Z-dev`).

## Break-reverts

**Walk fixes:** R1a (an unknown audience given the full list) and R1b (the deny-list shape back) fail `AudienceAllowlistTest`, exit 1 each; **B12c re-run (R2): exit code 1**, the external's playback answered 200 instead of 404. All reverted clean.

Before the walk: `P2-05-break-reverts.md`: **15 mutations, every file reverted clean.** The 13 planned (B13 is C4)
plus B4b, B12b and B12c. B1–B3, B5–B11 and B13 failed at once. **B4 and B12 survived**, each
because a second layer still refused (the documents' audience rule; the project binding and the
section check). B4's mutation fails the viewing-links test (B4b). For playback, B12b (the other
layer alone) also survived, and B12c (both section checks removed) fails. B12c's exit code was not
captured; the runner's lines say 1 failed.

## Deviations and honest limits

1. **`project_id` on `budget_categories` and `budget_items`** (the plan had it on the plan only):
   a partner reads a shared project's children by `project_id` (tenancy.md X5b, `PartnerAccess::rows`).
2. **Shortlist `source` is `person` or `ai`** (the plan said `sicala`): P2-06's C8 stores `ai`.
3. **A budget department has no budget of its own:** its figures are its lines' sums (the cleared
   schema). The prototype's single department budget becomes a line.
4. **Video brands:** the allowlist adds `iso4`, `iso5` and `iso6` (fragmented MP4, what Chrome
   records) to the plan's seven.
5. **A video is ready at completion**, with no worker step: the parts go straight to the file's
   `original` key and only its first 64 KiB are read. No checksum is computed for a video.
6. **The e2e screener is one part** (6.8 KB): the several-part path (two parts of 5 MiB and 1 MiB),
   resume and a missing part are proven in `VideoTest` on the local store.
7. **Pinning** is a `pinned` field on the document update, not new routes. **Viewing links** have
   their own `media-links` routes; the project's own links never show or remove them.
8. **The documents list takes `?section=`** (documents, prepro, production, post, delivery); the
   default is unchanged, so Sícala, auto-fill and the public pages read only the five original
   collections.
9. **Pre-production costs** are in the project's budget currency (the plan's, else the company's
   default); changing it converts nothing, as for the plan.
10. **Not built:** "Import cast & crew" into the distribution list (a plan candidate, not cleared).
11. **The CORS rule on your dev bucket** is a setting of your bucket, so the walk asks you to run
    `storage:cors` yourself (the standing rule covers services, the migration and the servers).
12. **The project page's `can`** gains `seeBudget`, `editBudget`, `seeShortlist`, `editShortlist`,
    `editPrepro`, `seeMedia`, `manageDistribution`; the exact-key tests were updated.
13. **Found while testing:** `tests/Feature/Depth` was missing from the `RefreshDatabase` list, so
    the first schema test committed rows into the test database; added before B-S1 was committed.
    And headers built for one person and reused after another person's request act as the other
    person (the auth guard caches); the depth tests build headers per request.

## Tech debt

- **TD-065** (new, walk R4): the auth guard's cached user under a long-running server mode.
- **TD-066** (new, walk R5): import cast & crew into the distribution list.
- **TD-059 closed** (the storage quota).
- **TD-027 extended:** `files:prune` aborts multipart uploads after 24 hours; the bucket's lifecycle
  rule stays the Staging phase's.
- **TD-063** (new): no full masters.
- **TD-064** (new): notify opens a draft; server sending waits for the Staging phase.

## Translation keys

`budget.*`, `shortlist.*`, `prepro.*`, `production.*`, `media.*`, `video.*`, `distribution.*`,
`storage.*`, `admin.company.quota*`, `documents.collections.*` (eight), `documents.empty.*` (eight),
`documents.errors.storageFull|notVideo`, `documents.kinds.video`, `documents.current|superseded|pin|unpin`,
the activity sentences and names of the new events; EN and ES, parity by `npm run i18n:check`.
API: `errors.storage_full`, `errors.upload_not_video`, the standard departments
(`slate.budget.departments.*`), validation messages and attribute names, EN and ES.

## Screenshots

**Walk fixes, for Claude's check of F1 and F2** (`docs/reviews/P2-05-screenshots/`, from the e2e on the production build with the walk-fix code, both language orders):
- F1, the Projects list at 1280 px: `desktop-en-80-filters-list-1280.png`, `desktop-es-80-filters-list-1280.png`; with More filters open: `desktop-en-81-filters-more-1280.png`, `desktop-es-81-filters-more-1280.png`; the Board at 1280 px: `desktop-en-82-filters-board-1280.png`, `desktop-es-82-filters-board-1280.png`; at 375 px with More filters open: `phone-es-80-filters-more.png`, `phone-en-80-filters-more.png`.
- F2, the shortlist's Cast group: owner `desktop-en-75-shortlist-owner.png`, `desktop-es-75-shortlist-owner.png`, `phone-es-75-shortlist-owner.png`, `phone-en-75-shortlist-owner.png`; read partner `desktop-en-76-shortlist-read-partner.png` and at 375 px `desktop-en-76-shortlist-read-partner-375.png`.
- Refreshed full pages: `desktop-en-72-project-depth.png`, `phone-es-72-project-depth.png`, `desktop-en-73-depth-read-partner.png`, `desktop-en-74-depth-external.png` (and the ES/EN swap: `desktop-es-72-…`, `phone-en-72-…`).

Before the walk: `docs/reviews/P2-05-screenshots/` (from the e2e run before the budget form opened on demand; the walk shows the final form): the owner's full page `desktop-en-72-project-depth.png` and `phone-es-72-project-depth.png`; the read partner `desktop-en-73-depth-read-partner.png`; the external `desktop-en-74-depth-external.png`.

## Walk

`P2-05-walk.md`: Budget (B), Shortlist (T), Pre-production (R), Production (D), Post and delivery
(V), Distribution (N), Storage (Q), phone and languages (P), and the Sícala check. Sample files
named there (the screener `web/e2e/fixtures/screener.mp4`; a MOV of your own; a renamed text file).

## For clearance

- Deviations 1–13 above, and the walk fixes' W1–W5.
- F1 and F2 on the screenshots named above (no re-walk by Pedram).
- Nothing is pushed until Claude clears it and Pedram says go.

## Rulings at clearance (Claude's review at `a31627d`, 2026-11-20)

- **Approved.** Push cleared on the condition that the close commit touches only `docs/`;
  Pedram's go.
- **F1 and F2:** checked by Claude from `desktop-es-80-filters-list-1280.png`,
  `desktop-en-81-filters-more-1280.png` and `desktop-en-75-shortlist-owner.png`; accepted, no
  re-walk.
- **R1:** read in `ProjectAccess` (allowlists per audience); accepted.
- The two read-only artisan commands run against the dev environment without the test environment
  file (`horizon:status`, `migrate:status`) are noted; no action.
- **For P2-06's walk fixes:** in Spanish at 1280 px the search placeholder is cut ("Buscar por título
  o"); use a shorter hint when the box is at its minimum width.

## Spot-checks performed

By Claude, read-only:
- Git state at `3abf778`, `03f464a` and `a31627d`: clean, not pushed; `main` = `origin/main` =
  `baf1a18` confirmed after the fast-forward.
- Gate boards at `7937c61` and `44d4df4`: header clean, every command `exit=0`, counts as reported.
- `ProjectAccess`: the `sees…` helpers before (a deny-list for externals, R1 raised from it) and
  after (allowlists per audience) read.
- The deviations and tech-debt sections read in full; break-revert headings read (B4 and B12 with
  their second runs; B12c's exit code now recorded).
- Three refreshed screenshots opened for F1 and F2.
- **Not checked:** the video upload and playback code line by line; the quota code; the web diffs;
  the CI change's effect (measured on the first runs); Pedram's dev database.

Provenance: drafted by Claude Code, reviewed by Claude.

## CI

- Pushed `f11bd47` "P2-05: review and close": **green**, all five jobs (api, web, contract, image,
  e2e): https://github.com/pedram-kh/prodmee-platform/actions/runs/44660801255
- R3, measured: the e2e job took **17 min 8 s** (02:26:26–02:43:34), the suite step 14 min 18 s, so
  the old 15-minute limit would have cancelled it; the new limit is 30. "Install Chromium system
  dependencies" took **36 s** on this run, the first, which fills the apt cache (24 s at `baf1a18`
  without one); the cached time shows from the next run.
- This close commit is docs only; `main` is fast-forwarded after CI is green at it (TD-008).
