# P2-04 Sales, share links, showcases — review

Status: **Closed — approved** (walk and re-walk passed, Pedram 2026-11-18/19; push cleared by Claude, Pedram's go; CI green at `f2feacb`) · 2026-11-19 · Board 19 of 19 at `85341db` · Drafted by Claude Code, reviewed by Claude · Branch `chunk/p2-04-sales-share`
(from `main` at `a945f35`), pushed; `main` fast-forwarded (TD-008).

PROD-DATA RISK: NONE. No environment exists. Five new, empty tables (`buyers`, `pitches`,
`project_share_links`, `showcases`, `showcase_projects`). No migration writes a row; no existing
table changes.

## What we built and why

A company now sells its slate and shows it to clients outside the platform:
- **Sales** (a new item in the Slate door) has three tabs:
  - **Pipeline:** each pitch (a project to a buyer) on a board of six statuses, moved by drag, by
    keyboard or by the card's status menu; filters by project and by buyer; the pitch dialog
    (buyer, status, last contact, next step).
  - **Buyers:** the company's platforms with contact, role, territory and notes, and the number of
    pitches the person may see.
  - **Showcases:** several projects behind one link.
- **Who sees sales:**
  - owners and admins see every pitch;
  - a member sees the pitches of the projects they are on, and the whole buyer list (QA2);
  - only the company's own people pitch its own projects (QA3);
  - externals and partners get nothing of sales by any route (D-A6).
- **Share with client** on a project (owners, admins and members on it, QA4):
  - one live link per project;
  - the dialog says exactly what the client sees and never sees;
  - "Share documents" is off until turned on (C1);
  - an optional expiry date;
  - copy, preview, a new link (the old one stops at once), stop sharing;
  - a view count with the last time, and nothing about the viewer (QA8).
- **"Client-visible"** badges mark Pitch deck and Files, the only sections a client can ever see;
  the other sections say **"Internal"** (QA5).
- **The client's pages** `/share/<token>`, `/s/<token>` and `/s/<token>/<project>`:
  - outside the app: no sign-in, the company's name and logo;
  - the creative one-pager (QA1), now one component shared with the project page;
  - with documents on, the Pitch deck and Files documents (never a partner's upload), each opened
    through a 60-second link;
  - every unavailable case gives one page, "This link is no longer available" (D-A4).
- **Safety of the public pages:**
  - Tokens: 32 random bytes, kept as a SHA-256 and an encrypted copy, never logged or in activity.
  - The read: inside the owner company, read-only (setter S8), through an explicit allowlist (D-A1).
  - Limits: 60 requests a minute per IP and 20 misses per 10 minutes.
  - Not cached or indexed: `no-store` and `noindex` on every answer, plus a robots meta and a
    disallow-all `robots.txt`.
  - In a signed-in browser the client's page sends no person token and no `X-Company`, and never
    loads the company list (C3).

### Prototype coverage (as built)

| Feature or screen | Coverage | As built |
|---|---|---|
| Sales pipeline: pitches by six statuses, drag between them, filters | Partly | **Matches** the six statuses (prototype 1855–1862), the columns, cards and drag (1867–1994, 2168–2174), the filter (2365). **Differs:** visibility (QA2 = A, QA3 = B); a status menu on each card for phones and keyboards; filters by project and buyer |
| Pitch card and modal | In the prototype | 1867–1994; parity (QA12 = A): no deal value, no due date |
| Buyers list and modal | Partly | **Matches** the fields and the list (1997–2053). **Differs:** a buyer counts only the pitches the person may see; one buyer per name in a company, any case (DA-T12) |
| Deleting a buyer | Partly | **Differs (QA11 = A):** refused while it has pitches, by owners and admins only (the prototype deletes the pitches too, 2029–2035) |
| Single-project share link: enable, copy, regenerate, revoke, preview | Partly | **Matches** the modal's actions (2184–2258, 2876). **Differs:** owners, admins and members on the project (QA4 = A); optional expiry (QA7 = B, PQ1 = A); "Share documents" off by default (QA9 = B, C1); a view count (QA8 = B); the exact list of what the client sees |
| The client's page for one project | Partly | **Matches** the one-pager (2258–2265, 4057). **Differs:** no stage, origin, partners, budget, notes, comments, checklist or people (QA1 = A, D-A3); Pitch deck and Files only, only when shared, never a partner's upload; no project links (QA6 = A); 60-second document links; a language switch |
| Showcases and their client pages | Partly | **Matches** 3982–4068. **Differs:** the company's own live projects only; a member sees and edits only showcases whose projects they all see (DA-T14); expiry, views, archive and suspension as for share links |
| "Client-visible" / "Internal" badges | Partly | **Differs (QA5 = A):** "Client-visible" on Pitch deck and Files, "Internal" on Scripts, Series bible and Budget, for the project's own company only; true now, as those are the only sections a client can see. The dialog says exactly what the page shows |
| Public page safety (limits, noindex, no caching, hashed tokens, revocation at once) | Not in the prototype | D-A2, D-A4, D-A5 |
| Old share links keep working after phase 8 | Not in the prototype | The validator accepts `shr_`/`sc_` + 24 characters and the paths `/share/:token`, `/s/:token/:projectId?` (DA-T1, DA-T6) |

## Commits

| Commit | Sub-step |
|---|---|
| `84cf8c2` | A-S1: tenancy.md rows X6a, X6b and setter S8 and the pii-map rows (before their code); the five tables; models; S8 in `CurrentCompany` and `CompanyBuilder` |
| `76091cd` | A-S2: buyers and pitches API, audiences, activity, the buyer delete rule |
| `79c78bd` | A-S3: the Sales page in the web (pipeline, buyers, dialogs) |
| `4a42ba9` | A-S4: the share-link API, the public share page (S8, `PublicProjectResource`), limits, headers, the view count; 05-SECURITY (C3) |
| `2ae9d23` | A-S5: the share dialog, the badges, the client's page, `publicFetch`, noindex; `OnePager.vue` extracted |
| `d275e25` | A-S6: showcases (API, public pages, the Showcases tab); the `ui.save` key (an A-S3 bug) |
| `261663a`, `79bbe6f`, `6880ed1` | A-S7: e2e `sales-share.spec.ts`, TD-062 re-pointed, the walk, this review and the break-reverts |
| `d35a5be` | Walk fixes F1–F8 ("P2-04: walk fixes"; below) |
| `85341db` | Re-walk fixes G1, the STOP, R1–R3 ("P2-04: re-walk fixes"; below) |

**A-S2 was first committed with a failing test.** `date_format` was added to the Spanish
validation messages only, so the backend translation parity test failed. It was fixed and the
commit amended before any board ran or anything was pushed; `76091cd` is the amended commit. Since
then every sub-step commit is made only after the whole local check (API tests, Larastan, Pint,
typecheck, lint, format, unit tests, i18n, contract) says OK.

## Decisions, rulings and conditions, and how each was met

| Item | How it is met | Proof |
|---|---|---|
| QA1 A, D-A1, D-A3, DA-T10 | `PublicProjectResource`, `PublicProjectCardResource` and `PublicShowcaseResource` are explicit allowlists | `PublicPagesTest` "D-A1…", `PublicShowcaseTest` "D-A1…" (exact keys); BR2 |
| QA2 A | `Sales::pitches()` limits to `ProjectAccess::visible()` | `SalesApiTest` "QA2…"; BR5 |
| QA3 B | Pitches only for the company's own projects | `SalesApiTest` "D-A6…" (a partner's pitch on the shared project: 422) |
| QA4 A | `ProjectPolicy::share`: no partner grant, internal, sees the project; `can.share` | `ShareLinksApiTest` "QA4…", "D-A6…" |
| QA5 A | The client audience (`ProjectAccess::CLIENT`): Pitch deck and Files; badges | `PublicPagesTest` "C1, QA5, DA-T9…"; `documents.spec.ts`; BR1 |
| QA6 A | No project links on the client's pages | The allowlist has no `links` |
| QA7 B, PQ1 A | `expiresAt` optional, in the future; the web sends the end of the chosen local day | `ShareLinksApiTest` "QA7, QA9…"; `share.spec.ts` |
| QA8 B | `view_count` and `last_viewed_at` only, written after S8; one per share or showcase page, not per document or showcase project | `PublicPagesTest` "S8…", `PublicShowcaseTest`; BR18 |
| QA9 B | "Share documents" on links and showcases | as C1 |
| QA10 A | An archived project: unavailable; a showcase lists only live projects, and with none is unavailable | `PublicPagesTest` "D-A4…", `PublicShowcaseTest` |
| QA11 A | `BuyerHasPitches` 409; owners and admins only | `SalesApiTest` "QA11…"; BR10 |
| QA12 A | Pitch fields and status as the prototype | `SalesApiTest` "QA12…" |
| C1 | Columns default false; create sends false unless asked; the dialog's text | `ShareLinksApiTest` "C1…", `ShowcasesApiTest` "C1…", `PublicPagesTest` (no documents while off), `share.spec.ts`, `showcases.spec.ts`; BR13 |
| C2 | Buyers, pitches, showcases soft-deleted (`deleted_by`); a deleted showcase's token stops at once; dropping a project removes one row | `ShowcasesApiTest` "C2…", `PublicLookupTest` "C2…"; BR14 |
| C3 | `publicFetch` (no `Authorization`, no `X-Company`, credentials omitted); the guard skips the company load for `meta.public`; 05-SECURITY states 15 minutes for covers and logos, 60 seconds for documents | `publicShare.spec.ts` "C3…", `router.spec.ts` "public share pages", e2e "share…" (signed-in requests read header by header); BR16, BR17 |
| DA-T1, DA-T2, D-A2 | `ShareTokens`: 32 bytes base64url, SHA-256 lookup, encrypted copy, `shr_`/`sc_`, legacy 24-character shapes | `PublicLookupTest`; `PublicPagesTest` "D-A2…" (captured log); BR3 |
| DA-T3 | One live link per project (partial unique index); create returns the live one | `ShareLinksApiTest` "C1…" |
| DA-T4 | Setter S8, read-only | `PublicSetterTest`; BR8 |
| DA-T5 | Four public routes, in `PublicRoutesTest::PUBLIC_ROUTES` | `PublicRoutesTest` |
| DA-T6 | `/share/:token`, `/s/:token`, `/s/:token/:projectId`, `meta.public`, outside AppShell | `router.spec.ts`, e2e |
| DA-T7 | Limiter `public-share` (60/min per IP); 20 misses per 10 min per IP, keyed by IP | `PublicPagesTest` "DA-T7…"; BR7 |
| DA-T8 | `PublicPageHeaders` (errors and 429 included); robots meta; `robots.txt` | `PublicPagesTest` "DA-T8…", `noindex.spec.ts`, e2e; BR11 |
| DA-T9 | `added_as_company_id` null only | `PublicPagesTest` "C1, QA5, DA-T9…"; BR9 |
| DA-T13 | `project.share_link_*`, `showcase.*`, never the token | `ShareLinksApiTest` "DA-T13…", `ShowcasesApiTest` |
| DA-T14 | `Showcases::list()` and `choose()` | `ShowcasesApiTest` "DA-T14…"; BR12, BR15 |
| DA-T15 | TD-062 re-pointed to the first chunk that mails a project link | `docs/tech-debt.md` |
| DA-T16 | No Sícala tool | — |
| D-A4 | One 404 `link_unavailable`, one page | `PublicPagesTest` "D-A4…", `PublicShowcaseTest` "D-A4…" (identical bodies) |
| D-A6 | Externals 403; a partner company sees only its own company | `SalesApiTest`, `ShareLinksApiTest`, `ShowcasesApiTest` |

## Tests

New API tests in `api/tests/Feature/Sales/`:
- `SalesSchemaTest`, `PublicSetterTest` and `PublicLookupTest` (A-S1);
- `SalesApiTest` (A-S2);
- `ShareLinksApiTest` and `PublicPagesTest` (A-S4);
- `ShowcasesApiTest` and `PublicShowcaseTest` (A-S6).

`PublicRoutesTest` lists exactly the four new public routes. Web unit tests:
- `sales.spec.ts`, `share.spec.ts`, `showcases.spec.ts`;
- `public/publicShare.spec.ts` (C3, the client's pages), `public/noindex.spec.ts`;
- `router.spec.ts` (public pages);
- `documents.spec.ts` (badges).

e2e: `web/e2e/sales-share.spec.ts`, two tests, run on desktop (EN) and phone (ES).
- **Sales:** a buyer and two pitches, one moved by drag on desktop and by the status menu on the
  phone; a filter; the member sees only the pitch of their project.
- **Share:** a deck and a budget uploaded.
  - Signed out, the client sees the one-pager without notes or the internal strip, and no
    documents.
  - With documents on: the deck (downloaded), never the budget.
  - The owner's signed-in browser: every public request read header by header (no `authorization`,
    no `x-company`), and `/me/companies` never called.
  - A new link: the old one says "no longer available".
- **Showcase:** two projects, opened signed out, card by card, and back.
- axe on every page; no sideways scroll on the client's pages.

## Gate board

**`P2-04-gate-board.txt`, at `79bbe6f`, run at the commit with a clean tree** (the header shows the
SHA and no modified file): **19 of 19 commands exit 0** (I read every step's `exit=`).
- API: 1,003 tests (6,327 assertions), Larastan max with no errors, Pint, composer audit.
- Web: `npm ci`, typecheck, lint, format, 288 unit tests (58 files), i18n parity, the npm audit
  check (the GHSA-fc5q-39xc-vjpf exception, until 2026-12-01).
- The contract check.
- e2e: 36 passed and 4 skipped by design on the production build; the same on the dev server.
- Web and image smoke tests; actionlint.

Full logs are in `.gate-board/2026-11-18T03-18-38Z`; the e2e runs are in
`web/test-results/runs/2026-11-18T03-20-01-457Z` and `…03-24-00-782Z-dev`.

**Run 1, kept verbatim: `P2-04-gate-board-run1.txt`, at `261663a`: 17 of 19, both e2e steps red.**
`slate-people.spec.ts` (P2-02) failed on desktop and phone because my new spec had put the same
member on a project through the people panel. That sends an "added to a project" notification, and
the P2-02 spec expects exactly one (strict mode: two). Fixed in `79bbe6f` (spec only): the member
creates their own project, so nobody is notified. The two specs pass together
(`web/test-results/runs/2026-11-18T03-15-38-448Z`), then on board 2.

The full suite run before the board (`2026-11-18T02-57-01-384Z`) showed a second interaction,
fixed before run 1. My spec named a project "Shared <project> <run>", the title the P2-02 spec
filters its card by, so that spec matched two cards (4 avatars). Renamed "Client share …".

Spec-only failures while it was written, each kept whole in `web/test-results/runs/`:

| Run | Failure | Cause and change |
|---|---|---|
| `2026-11-18T02-52-43-705Z` | Phone: the pitch and share dialogs "not on top": a toast over their foot | Toasts sit above dialogs by design; the spec waits for earlier toasts to close |
| `…02-53-55-545Z` | Phone: a toast did not close in 10 s | The pointer left on Save hovered the new toast (Playwright's taps are mouse events), pausing it (W3); the helper moves the pointer away first |
| `…02-57-01-384Z` | `slate-people.spec.ts`: 4 avatars instead of 3 | The shared title, above |

## Break-reverts

`P2-04-break-reverts.md`: **18 mutations at `79bbe6f`.**
- 1–12 are the plan's list; BR13–BR18 cover C1, C2, DA-T14's list, C3 (two) and QA8.
- **All 18 made the named tests fail**, and every file reverted clean.
- Two failed by a second layer, both noted in the file. BR12 gave 404: the member's re-read of
  the new showcase. BR17 gave a TypeError: an unstubbed company-list call, the call the test forbids.

## Deviations and honest limits

1. **The public document route is one route for both kinds:**
   `POST /public/{kind}/{token}/documents/{document}/url`, with `kind` = `share` or `showcase`. The
   plan wrote it as `{share|showcase}`. So `PUBLIC_ROUTES` gains exactly four routes, as DA-T5 says.
2. **The showcase project path parameter is `{projectId}`, not `{project}`:** `{project}` would
   have used the signed-in project binding, which needs a company.
3. **A view on a showcase counts the showcase page only,** not each project page opened from it
   (QA8: once per page load of the link or showcase).
4. **A showcase whose projects are all archived is unavailable;** with some archived, those cards
   are left out (QA10 read for showcases).
5. **No request logger exists,** so there was no path to redact. Checked instead: a captured log
   while pages are served, fail and miss holds no token (`PublicPagesTest` "D-A2…"). If a request
   logger is added later, it must redact `/public/*/{token}`.
6. **Showcases have no "kept 30 days" purge:** a deleted showcase stays soft-deleted (C2), like
   buyers and pitches; nothing prunes them yet. No row grows without bound in normal use. A prune
   command is not in the plan.
7. **`updated_at` on a share link or showcase moves with each view** (Eloquent's increment). It is
   never shown; `createdAt` and `lastViewedAt` are what the owner sees.
8. **The expiry is the end of the chosen day in the person's own time zone** (the web sends that
   moment). The API takes any moment in the future.
9. **`OnePager.vue` was extracted from `ProjectPage.vue`** so the client sees the same one-pager.
   The project page renders as before, and its tests and e2e are unchanged.
10. **A-S3 bug, fixed in A-S6:** the `ui.save` key did not exist, so Save in the buyer and pitch
    dialogs showed "ui.save". The i18n check compares the two locales and does not catch a key that
    is used but missing from both. Q-T = yes: built as walk fix F7.
11. **The e2e helper waits for toasts before checking a dialog is on top.** By design toasts sit
    above dialogs, and on a phone the stack overlaps a dialog's foot. Playwright's taps are mouse
    events, so the pointer left on Save hovered the new toast and paused it (W3 pauses only for a
    real mouse). The helper moves the pointer away first. The product is unchanged (see Gate board).
12. **e2e specs share one seeded database,** so a new spec can disturb an older one's counts
    (board run 1). The new spec now avoids notifying people and uses titles of its own.

## Tech debt

- **TD-062** re-pointed (DA-T15): to the first chunk that mails a project link. Share links and
  showcases are public pages that need no company.

## Translation keys

`sales.*` (incl. `sales.tabs.showcases`), `share.*`, `showcases.*`, `publicShare.*`,
`documents.clientVisible`, `documents.internal`, `ui.save`, and the activity events `project.share_link_*` and
`showcase.*`; EN and ES, parity by `npm run i18n:check`. API: `errors.link_unavailable`, and
the validation messages and attribute names for the new fields, EN and ES (`ValidationMessagesTest`).

## Walk

`P2-04-walk.md`: tab commands, people (owner, admin, member on and off the project, external, read
and edit partner), the client's pages signed out and signed in, desktop and phone, EN and ES, the
sample files by name. No Sícala step: no tool changed (DA-T16).

## Walk fixes (Pedram's walk at `6880ed1`, desktop, EN)

Pedram passed S1–S10, L1–L17 and W1–W7. He has not yet walked phone width or Spanish; that pass
is part of the re-walk. All eight findings are fixed in one code commit, **`d35a5be` "P2-04: walk
fixes"**. The walk record is in `P2-04-walk.md`, "Findings".

PROD-DATA RISK: NONE. Web layout, one new design-system component and the i18n check. No API
change, no table, no translation key removed (the contract check is unchanged).

| # | What changed | Where | Tests |
|---|---|---|---|
| F1 | The six columns always show, each "— Empty —" until it has a card. With no pitch, a "No pitches yet" hint and **New pitch** sit above the board, never instead of it | `SalesPage.vue`, `SalesBoard.vue` | `sales.spec.ts` "F1…"; e2e "the sales board fills the viewport…" (empty) |
| F2 | The route uses `fill`; `PmTabs` gains `fill` (the open panel takes the height left). The sales board uses the project Board's layout: a shared width with `--board-col-min`, columns to the bottom, each scrolling inside, sideways only when they do not fit; on a phone, 240 px snapping columns and a status strip. The buyers and showcases tabs scroll inside the page | `router/index.ts`, `PmTabs.vue`, `SalesBoard.vue`, `SalesPage.vue` | e2e geometry at 1920, 1440, 1280 and 375 px: the board's bottom meets the viewport, the page scrolls neither way, both outer columns reach the bottom, a sideways scroll exactly when the columns' minimum widths exceed the board, 1920 fits all six, 375 scrolls and shows the strip, a 30-card column scrolls inside with its header fixed |
| F3 | The Board's filter bar frame is now one component, `FilterBar.vue`, used by `ProjectFilterBar` (its DOM and test ids unchanged) and the pipeline: side by side, one control height, each control as wide as its text, **Clear** and "N shown" | `FilterBar.vue`, `ProjectFilterBar.vue`, `SalesPage.vue` | `sales.spec.ts` "F3, F6…"; e2e: one control height (Clear included), one row at ≥1280, each narrower than a third of the window, the text never cut |
| F4 | **Position chosen: the page header's action slot (top right) on all three tabs.** Why: it is where New project sits on the Board, so the app has one place for a page's primary action; it stays put when you switch tabs (the tab row and filters move below it); and on a phone the header is always on screen. Showcases' own button moved there (`ShowcasesPanel` exposes `edit(null)`). An empty tab repeats the same button under its "No … yet" text | `SalesPage.vue`, `ShowcasesPanel.vue` | `sales.spec.ts` "F4, F5…"; e2e: the button's right edge and line are the same on the three tabs, within 2 px |
| F5 | The header count follows the tab: `sales.count`, `sales.buyersCount`, `sales.showcasesCount` (showcases from the panel's `count` event) | `SalesPage.vue` | `sales.spec.ts` "F4, F5…"; e2e |
| F6 | **`PmCombobox`**, a searchable picker (the ARIA 1.2 combobox with a listbox). Typing filters, ignoring case and accents. Up, Down, Home and End move; Enter chooses; Escape closes the list only (it never reaches a dialog around it); Tab leaves. One value (`v-model`), or several (`v-model:selected`) in the order chosen, as numbered removable chips, where Backspace in the empty input removes the last. `fit` is for filter bars. Inside a `PmField` it takes the label, hint, error and required state. Used for the showcase's projects, the pitch dialog's project and buyer, and the pipeline's two filters | `PmCombobox.vue` (+ token `--combo-list-max-h`), `ShowcaseDialog.vue`, `PitchDialog.vue`, `SalesPage.vue` | `PmCombobox.spec.ts` (4 tests, axe with the list open); `showcases.spec.ts` C1 (order chosen, axe); `sales.spec.ts`; e2e picks with it (pitch, filter, showcase) and checks the chips' order |
| F7 | `i18n:check` also scans `t(…)`, `$t(…)` and `i18n.global.t(…)` in `src/**/*.{vue,ts}` (not specs), and fails on a key missing from a locale. A key built at run time is checked by its literal part (`` `sales.status.${s}` ``, `'errors.' + code`) | `scripts/i18n-check.ts` | `i18n-check.spec.ts`: a fixture with the old case; the real code passes |
| F8 | The standing rule (Pedram, 2026-11-18) | `PROCESS.md` §3 (v1.3), `CLAUDE.md` §3 and §8 | — |

**F7 catches the old `ui.save` case.** The new check run on the tree at `2ae9d23`, the commit
before `d275e25` added the key (verbatim):

```
$ node scripts/i18n-check.ts <2ae9d23>/web/src/i18n <2ae9d23>/web/src
i18n:check failed (4 problem(s)) in <2ae9d23>/web/src/i18n, code in <2ae9d23>/web/src:
  - en: missing key "ui.save" (used in doors/slate/BuyerDialog.vue)
  - es: missing key "ui.save" (used in doors/slate/BuyerDialog.vue)
  - en: missing key "ui.save" (used in doors/slate/PitchDialog.vue)
  - es: missing key "ui.save" (used in doors/slate/PitchDialog.vue)
exit=1
```

**Found while testing these fixes, fixed in the same commit:**
1. **Inactive tab panels took a share of the height.** Reka keeps them in the page with `hidden`,
   and my first `display: flex` overrode that, so the board got a third of the height. The rule
   now matches `:not([hidden])` (BW8).
2. **The page grew with the cards' keyboard hints.** Each card's visually hidden hint is
   absolutely positioned; with no positioned ancestor inside the scrolling column, 30 cards
   pushed the document down. `.col__body` is now `position: relative` (BW9).
3. **An empty column could scroll with nothing focusable** (axe `scrollable-region-focusable` on
   a short phone board). An empty column body no longer scrolls.
4. **The first width given to a filter cut its text on the phone** ("Todos los proyect…", seen in
   the screenshot). The width now counts the input's real padding and three characters of room;
   the e2e checks that each filter's text is never cut, at every width (BW10).
5. **The e2e dragged a pitch while the list was still reloading** after the second pitch. That
   was harmless before, when the skeleton remounted the board on every reload; now the board
   stays mounted through a reload. The spec waits for both pitches before dragging, and the
   board's `dragover` sets `dropEffect` as the Board does. Both changed at once, so I cannot say
   which one the drag needed.

### R1 — the project id on the public pages

The id is in `PublicProjectResource` (`api/app/Domain/Slate/Http/Resources/PublicProjectResource.php:29`)
and `PublicProjectCardResource` (`…/PublicProjectCardResource.php:26`). In the web:
- **Showcase cards use it for the path** `/s/:token/:projectId`
  (`web/src/public/PublicShowcasePage.vue:92`), and as the list key (`:89`).
- **The single share page does not use it.** `PublicSharePage.vue` reads `projectId` from its own
  route, never from the answer. **So the id in `/public/share/{token}` is sent but unused.**
  Dropping it there would mean a separate resource or a flag, the exact-keys tests and the
  OpenAPI spec. I have not changed it; your call.

Why the id, not a position or a slug:
- **A position is not stable.** Editing a showcase reorders it, or drops a project, so `/s/…/2`
  would show a different project to a client who saved the link. The id keeps meaning the same
  project.
- **Projects have no slug.** One would be a new column (schema, outside the chunk). Titles
  change and are not unique, so a slug would also break saved links.
- **The id gives nothing away.** The server accepts it only if it is in that showcase's list
  (`PublicPages.php:90`, `in_array($projectId, $this->showcaseProjectIds($showcase), true)`).
  Another project's id gives the same 404 `link_unavailable` as a bad token
  (`PublicShowcaseTest` "a project page only for a live project in the showcase…").
- **What it reveals:** being UUIDv7, the project's creation time, to the millisecond. No other
  id is sent: not the company, the people, or the files.

### R2 — where a view is counted

- **Share page:** `PublicPages::share()`, `api/app/Domain/Slate/Services/PublicPages.php:43–47`.
  `$this->within(...)` (S8) returns first. Only then, and only if a page was built, does it run
  `ProjectShareLink::query()->withoutGlobalScope(CompanyScope::class)->whereKey($link->id)->increment('view_count', 1, ['last_viewed_at' => now()])`.
- **Showcase page:** `PublicPages::showcasePage()`, `:62–77`, the same pattern on `showcases`.
- **Outside S8:** `within()` (`:192–195`) is `CurrentCompany::asPublicReader()`, which ends S8 in a
  `finally` (`api/app/Support/Tenancy/CurrentCompany.php:188–193`) before returning. So the
  increment runs with S8 over: tenancy.md X6a, the one write. Inside S8 the same write is refused:
  `PublicPagesTest` "S8: … every write refused; the view is counted after it" saves inside
  `within()` and expects `CompanyMismatch`.
- **Not counted:** a showcase project page (`showcaseProject()`, `:83–93`) and a document URL. Each
  page load of the link or showcase counts once (QA8).

Why a failed or refused request never counts:
- **Unavailable:** `shareLink()`/`showcase()` returns null (unknown, malformed, revoked, expired,
  deleted, or a suspended company), and `share()` returns at `:40` before any write. An archived
  project, or a showcase with no live project, gives `$page === null`, and the `if` at `:44`/`:74`
  skips the write.
- **Rate-limited:**
  - `throttle:public-share` (`api/routes/api.php:70`) answers 429 before the controller runs.
  - The miss limiter throws in `refuseAfterMisses()` (`PublicShareController.php:34`, `:44`)
    before `$this->pages->share()` is called.

**Tests:** the committed tests pin two of these. "S8:…" pins two shown pages = 2, and a document
URL not counting. `PublicShowcaseTest` "D-A1…" = 1, and "a project page… not a view" = 0. **No
committed test pins "a 404 or a 429 does not count".** I ran a throwaway test to show it (in
`api/tests/Feature/Sales/`, deleted after, tree clean; the test database only). Verbatim:

```
   PASS  Tests\Feature\Sales\ZzR2ScratchTest
  ✓ R2: unavailable share links (revoked, expired, archived, suspended)… 0.64s  
  ✓ R2: a request refused by the miss limiter (429) does not count       0.05s  
  ✓ R2: a request refused by the per-minute limiter (the 61st) does not… 0.26s  
  ✓ R2: a showcase: unavailable and rate-limited requests do not count;… 0.06s  
  Tests:    4 passed (119 assertions)
  Duration: 1.04s
(exit code not captured: my redirect lost it; the run says 4 passed)
```

Its four tests:
1. Revoked, expired, archived and suspended links stay at 0.
2. A 429 from the miss limiter stays at 0.
3. 60 shown pages then a 429 from the per-minute limiter = 60.
4. A showcase: 1 after the page and a project page; still 1 after a miss-limiter 429 and after
   its only project is archived (404).

These assertions could join `PublicPagesTest`/`PublicShowcaseTest` as tests only; say if you
want them.

### R3 — `company` on the public pages

**Exactly two keys: `name` and `logo`.** `logo` is `null`, or `{sm, lg}`: two short-lived image
URLs. No id, no slug, no status, no settings.
- Built in `Companies::branding()`, `api/app/Domain/Tenancy/Services/Companies.php:59–67`
  (`['name' => …, 'logo' => CompanyLogo::urlsOf(…)?->toArray()]`).
- `logo` is `ImageUrls::toArray()`, `api/app/Domain/Platform/Services/ImageUrls.php:11–14`
  (`['sm' => …, 'lg' => …]`).
- Used as is by `PublicProjectResource` (`:48`) and `PublicShowcaseResource`.

The tests assert the whole value with `toBe` (exact keys, order and values):
- `api/tests/Feature/Sales/PublicPagesTest.php:37`:
  `->and($r->json('data.company'))->toBe(['name' => 'Gullio Films', 'logo' => null])`, in "D-A1,
  DA-T10: the page has exactly the allowlisted keys…".
- `api/tests/Feature/Sales/PublicShowcaseTest.php:32`: the same, in "D-A1: the showcase has
  exactly its keys…".

Both run with no logo, so **the logo object's own keys are not asserted in these tests.** They are
fixed by `ImageUrls::toArray()`'s typed shape and by the OpenAPI spec (contract check).

### Boards for the walk fixes

The walk-fix commit was amended twice before anything was pushed; each board ran at a clean tree.
- **Run 1, `78a59d0`: 19 of 19** (`P2-04-walk-fixes-gate-board-run1.txt`). Afterwards the phone
  screenshot showed the filter text cut; fixed by amending.
- **Run 2, `7c005d2`: 19 of 19** (`…-run2.txt`). Afterwards BW10 survived: the not-cut check ran
  only in English; the e2e now checks it on the phone in Spanish too (test only), amended.
- **Run 3, the commit to review, `d35a5be`: 18 of 19** (`P2-04-walk-fixes-gate-board.txt`, logs
  `.gate-board/2026-11-18T22-04-25Z`).
  - API: 1,003 tests. Web: 298 unit tests.
  - e2e on the build: 37 passed, 5 skipped.
  - **e2e on the dev server: 1 failed** (`web/test-results/runs/2026-11-18T22-10-08-516Z-dev`),
    `slate-coproduction.spec.ts` on the phone. It is a P2-02 spec; none of its code changed here.

### STOP — an unexplained e2e failure (TD-035)

**Explained and fixed at `85341db`: see "Re-walk fixes", "STOP — the cause, proved". The
hypothesis below was wrong.** Kept as written at the time.

**The same symptom has happened twice today, on the phone.** In the New project dialog, Create
was clicked and the project was never created. The URL stayed on `/slate`.
1. `web/test-results/runs/2026-11-18T21-58-59-791Z`: a phone-only partial run of
   `sales-share.spec.ts`, with BW10's mutation applied.
2. Board run 3 above, `slate-coproduction.spec.ts` on the dev server.

What the evidence shows:
- **Run 1:** the API log has **no `POST /api/v1/projects`** from the owner, so the form never
  submitted. Playwright's trace reports the click at (293, 767), on the button's box
  (y 747–787), after "visible, enabled and stable" and its hit check.
- **Run 2:** the failure screenshot shows the dialog fully open, the title filled, and the focus
  ring on **Formato**, not on Create.

**Hypothesis (not proven):** on the phone the dialog is a bottom sheet that slides up. Playwright
judged the button "stable" while the sheet was still moving, so the mouse landed on the form, the
Formato select, which passes that spot on its way up. Nothing in this commit touches that dialog,
the sheet's animation or the shared `newProject` helpers.

**Frequency:** it has not reproduced on demand. Two more phone-only runs passed
(`…22-01-54-327Z`, `…22-02-24-692Z`), and so did board runs 1 and 2. It does not appear in the
190 kept runs before today; the one earlier match, `2026-11-16T00-53-31-027Z-dev`, was a P2-02
break-revert. Today ran with Pedram's servers and Horizon running at the same time.

**Not done:** no re-run to turn the board green, and no spec change to wait for the sheet. Claude
to rule: A) a spec fix (wait for the dialog's animation to end before clicking, in the helpers
that create a project), as a test-only change to this commit with a new board; B) a tech-debt row
and close as is; C) investigate further first.

### Break-reverts for the walk fixes

`P2-04-break-reverts.md`, "Walk fixes": **10 mutations at `d35a5be`, all failed as expected,
each reverted clean.** BW1–BW6 are unit tests, BW7–BW10 e2e.
- BW7–BW9 fail the geometry test's own assertions ("board bottom", "the page does not scroll").
- BW10 fails "sales-filter-project text not cut" on the phone in Spanish.

### Screenshots

`docs/reviews/P2-04-screenshots/`, from `web/test-results/runs/2026-11-18T22-19-43-904Z` at `d35a5be`:
- The three Sales tabs empty: `desktop-en-66`, `-67`, `-68`.
- With data: `desktop-en-69`, `-70`, `-71`.
- The showcase dialog with the picker: `desktop-en-65`, `phone-es-65`.
- The pipeline in Spanish at 375 px: `phone-es-60`.
- The share and client pages: `60`–`64`.

## Re-walk fixes (Pedram's re-walk at `b8ffe1a`)

Pedram passed steps 1–12: desktop in English, and phone width in Spanish, including creating a
project on the phone several times by hand. One finding (G1), the STOP and R1–R3 are in one code
commit, **`85341db` "P2-04: re-walk fixes"**. The walk record is in `P2-04-walk.md`, "Re-walk".

PROD-DATA RISK: NONE. Web layout, the New project dialog, tests and one response field
(`id` leaves `PublicProjectResource`; the spec and the client are regenerated). No table, no
migration, no translation key.

| # | What changed | Where | Tests | Break-revert |
|---|---|---|---|---|
| G1 | One add button per tab on the tab row: `PmTabs` gains an `#actions` slot, a bar with the tab list at the left and the actions pushed right (`margin-left: auto`). Sales puts New pitch, New buyer or New showcase there by tab; the top bar keeps the title and the count; the "No pitches / buyers / showcases yet" texts lose their buttons. At 375 px the bar wraps and the button sits under the tabs, at the right | `PmTabs.vue`, `SalesPage.vue`, `ShowcasesPanel.vue` | `sales.spec.ts` "F1, G1…" and "G1, F5…"; `showcases.spec.ts` C1; e2e `addButtons()` in "the sales board fills the viewport…", at 1280 px (empty), 1440 px (with data) and 375 px (both) | BX1 (unit), BX2 (e2e) |
| STOP | The New project dialog waits for its lists: until `/slate/meta` has arrived it is `aria-busy` and Create is disabled (with its spinner). `PmDialog` gains `busy`; `expectOverlay` waits for a dialog to stop being busy | `NewProjectDialog.vue`, `PmDialog.vue`, `e2e/support.ts` | `new-project.spec.ts` (new); e2e `slate.spec.ts` "New project: Create pressed before the format list arrives…" (the list held back 1.5 s, Create pressed at once), both projects | BX3 (unit), BX4 (e2e) |
| R1 | `id` removed from `PublicProjectResource` | `PublicProjectResource.php`, `openapi.json`, `generated/prodmee.ts`, `publicShare.spec.ts` | `PublicPagesTest` D-A1 (exact keys; the body never contains the project's id) | BX5 |
| R2 | Committed tests (no product change) | `PublicPagesTest.php`, `PublicShowcaseTest.php` | four "R2: …" tests | BX6, BX7 |
| R3 | Committed tests; a test builder `withLogo()` | `tests/Sales.php`, both test files | two "R3: …" tests | BX8 |

### G1 — where the button is, and how it is checked

- **Desktop:** on the tab row, its right edge on the page content's right edge, its middle on the
  tab list's middle (within 2 px).
- **Phone (375 px):** the tab pills fill the width, so the button wraps to the line under them,
  still at the right. The e2e checks it is wholly on screen and the page does not scroll sideways.
- **The same place on every tab:** the same line and the same right edge on the three tabs
  (within 2 px), empty and with data.
- **One button:** exactly one `new-…` button in `main`, none in the top bar, none in the empty texts.

The e2e helper is `addButtons()` in `web/e2e/sales-share.spec.ts`. The screenshots for Claude's
check (`docs/reviews/P2-04-screenshots/`):

| Tab | Desktop, empty (1280 px) | Desktop, with data (1440 px) | Phone, empty (375 px) | Phone, with data (375 px) |
|---|---|---|---|---|
| Pipeline | `desktop-en-66-sales-pipeline-empty.png` | `desktop-en-69-sales-pipeline-data.png` | `phone-en-66-sales-pipeline-empty.png` | `phone-en-69-sales-pipeline-data.png` |
| Buyers | `desktop-en-67-sales-buyers-empty.png` | `desktop-en-70-sales-buyers-data.png` | `phone-en-67-sales-buyers-empty.png` | `phone-en-70-sales-buyers-data.png` |
| Showcases | `desktop-en-68-sales-showcases-empty.png` | `desktop-en-71-sales-showcases-data.png` | `phone-en-68-sales-showcases-empty.png` | `phone-en-71-sales-showcases-data.png` |

The phone shots are in English: this test sets the phone width inside the desktop project (it
covers every width in one test). The phone project's own Spanish pass is `phone-es-60` to `-65`.
Taken at `85341db` in run `web/test-results/runs/2026-11-19T00-20-11-658Z`.

### STOP — the cause, proved

**It was not an animation.** `PmDialog` has no opening transition at all (no `transition` or
`animation` rule; the phone sheet is placed at the bottom at once). My earlier hypothesis, a click
while the sheet was still sliding, could not be right, so slowing a transition was not possible.
I went back to the failing run's trace instead.

**What the failing trace shows** (board run 3, `…22-10-08-516Z-dev`, phone; times are the
trace's own clock, ms):
- The second New project of the test: the page loaded, and `GET /api/v1/slate/meta` (the format
  list) was sent at 230,441 and took 150, so it answered at about 230,591.
- Create was clicked at 230,508–230,537, **before the format list had arrived**.
- The first New project of the same test, which worked: the list answered at about 229,806, and
  the title was filled at 229,833, after it.
- The earlier partial run (`…21-58-59-791Z`, phone) is the same: the list was sent at 17,210 and
  took 106; Create was clicked at 17,271. In that run's other context, where it worked, the list
  answered at about 16,585 and Create was clicked at 16,677.

**The mechanism:** until `/slate/meta` arrives, the Formato select has no options, so its value
is empty. It is `required`, so the browser's own form check refuses the submit, moves focus to
Formato and shows its bubble. No request is sent. When the list arrives a moment later, Vue fills
in "Serie", which is why the failure screenshot (taken at the 10-second timeout) shows Formato
filled and focused.

**Reproduced on purpose**, on the code before the fix. A throwaway spec held `/slate/meta` back
1.5 s, opened the dialog, filled the title and clicked Create at once. It failed on **both**
projects, desktop and phone, with the same state recorded 300 ms after the click (verbatim,
`P2-04-traces/repro-output.txt`):

```
desktop: REPRO {"createBox":{"x":808.546875,"y":593.75,"width":120.453125,"height":40},"metaArrivedBeforeClick":false,"postsBeforeMeta":0,"active":"new-format","formatOptions":0,"formatValue":"","formatValueMissing":true,"formValid":false,"url":"/slate","_":"DIV"}
phone:   REPRO {"createBox":{"x":231.328125,"y":747,"width":124.671875,"height":40},"metaArrivedBeforeClick":false,"postsBeforeMeta":0,"active":"new-format","formatOptions":0,"formatValue":"","formatValueMissing":true,"formValid":false,"url":"/slate","_":"DIV"}
```

- No POST was sent.
- Focus was on `new-format`, with 0 options and the value missing, so the form was invalid.
- The URL stayed `/slate`.

Its screenshot shows the empty Formato with the browser's "Please select an item in the list".

**Why it showed on the phone, in e2e, and not for Pedram:** it needs Create pressed within about
150 ms of opening `/slate`. A person cannot do that; Playwright can. It hits whichever project
loads the list more slowly; the trace above is on the phone, and the reproduction fails on
desktop too.

**Kept** (`docs/reviews/P2-04-traces/`):
- `board3-failing-phone-trace.zip` and `board3-failing-phone.png`: the original failure.
- `repro-phone-trace.zip`, `repro-desktop-trace.zip` and `repro-phone-after-click.png`: the
  reproduction.
- `repro-create.spec.ts.txt`: the throwaway spec. It was never committed as a test, and was
  deleted from `web/e2e/` before the commit.
- `repro-output.txt`.

**The fix is in the product, and it differs from the one you described.** You cleared a fix
for the sliding-sheet cause: the sheet's content takes no pointer input while it opens. There is
no opening phase to block, so I made the equivalent fix for the real cause:
- The New project dialog is `aria-busy` and Create is disabled (with its spinner) until the
  format and genre lists are in. `create()` also returns early if called before then.
- `PmDialog` gains a `busy` prop, so any dialog can say it is not settled.
- `expectOverlay` waits for a dialog to stop being busy before its checks.

No retry was added to any spec. **Your call whether this fix stands** (a deviation from the
cleared wording).

- **Unit:** `new-project.spec.ts`. Before the list: busy, Create disabled, and a submit sends
  nothing. After it: settled, Formato `c:series` and valid, axe clean, one POST.
- **e2e:** the slowed test. It checks busy and disabled, presses Create at once, waits for the
  project page, and checks the one POST came after the list.
- **Break-revert:** Create no longer waits. The unit test fails (BX3), and so does the slowed e2e
  on both projects (BX4).

### R1 — the project id

`id` is gone from `PublicProjectResource`, so from the single share page's answer as asked.
- **Also from a showcase's project page**, the same resource. That page has the id in its own
  address (`/s/:token/:projectId`) and reads it from there, never from the answer.
- **The showcase's cards** (`PublicProjectCardResource`) keep it for that address.
- **Tests:** the exact keys, in `PUBLIC_PROJECT_KEYS`, and the D-A1 test now also checks the
  body never contains the project's id. BX5 puts it back and fails.
- **The web** never read it; only a unit fixture had it.

### R2 — a view only for a shown page

Six committed tests now pin this. Each checks `view_count` **and** `last_viewed_at`, unchanged,
compared as one row.
- `PublicPagesTest` "R2: unavailable links…": revoked, expired, an archived project, a suspended
  company. All stay at 0 and null.
- `PublicPagesTest` "R2: …the miss limiter (429)…": 20 misses, then the real token gets a 429.
  0 and null.
- `PublicPagesTest` "R2: …the per-minute limiter (the 61st)…": 60 shown pages, then a 61st gets a
  429. The row is unchanged after it.
- `PublicShowcaseTest` "R2: an unavailable showcase project page and both kinds of 429…": one
  shown page = 1. Then the row stays the same through:
  - a shown project page and an unavailable one;
  - the miss limiter's 429;
  - the per-minute limiter's 429;
  - the showcase made unavailable (its only project archived).

Break-reverts:
- BX6: count even when the page is unavailable.
- BX7: read the page before the miss limiter.

Two mistakes in my first drafts of these tests (test-side only):
- Clearing `public-share:ip:…` does nothing, because Laravel keys a named limiter by a hash, so
  the tests let the minute pass with `travel(61)` instead.
- The unavailable project page above is itself a miss, so the miss counter is cleared before the
  20.

### R3 — `company` with a logo

`withLogo()` (`api/tests/Sales.php`) gives a company a ready logo file and sets
`logo_file_id`. Two tests ("R3: …", one per page), with the time frozen so the signed URLs are
stable:
- `company` keys are exactly `name`, `logo`;
- `logo` keys are exactly `sm`, `lg`;
- the whole block is `toBe` the expected value, with `CompanyLogo::urlsOf(...)`;
- each URL points at `company-files/<company>/<file>/sm.webp` (and `lg.webp`).

The no-logo case stays asserted by the D-A1 tests. BX8 sends the logo as one URL and fails both.

### Board at `85341db`

**19 of 19** (`P2-04-rewalk-fixes-gate-board.txt`, logs `.gate-board/2026-11-19T00-04-28Z`),
clean tree:
- API: 1,009 tests (6,524 assertions). Web: 299 unit tests.
- e2e on the build: 39 passed, 5 skipped (`web/test-results/runs/2026-11-19T00-05-52-077Z`).
- e2e on the dev server: 39 passed, 5 skipped (`…2026-11-19T00-10-09-120Z-dev`).

All boards of P2-04 since the walk, the red one included:

| Commit | Board | File |
|---|---|---|
| `78a59d0` (amended away) | 19 of 19 | `P2-04-walk-fixes-gate-board-run1.txt` |
| `7c005d2` (amended away) | 19 of 19 | `P2-04-walk-fixes-gate-board-run2.txt` |
| `d35a5be` | **18 of 19**: e2e on the dev server, `slate-coproduction.spec.ts` on the phone (the STOP, now explained) | `P2-04-walk-fixes-gate-board.txt` |
| `85341db` | 19 of 19 | `P2-04-rewalk-fixes-gate-board.txt` |

### Break-reverts for the re-walk fixes

`P2-04-break-reverts.md`, "Re-walk fixes": **8 mutations at `85341db`, all failed as expected,
each reverted clean.** BX1, BX3 and BX5–BX8 are unit or API tests; BX2 and BX4 are e2e.

### An interrupted screenshot run (not a test failure)

The first screenshot run after the board (`web/test-results/runs/2026-11-19T00-18-11-438Z`)
stopped about 80 s in, during the phone "share" test. The error is Playwright's own:
- `Error: Channel closed`
- `apiRequestContext._wrapApiCall: Target page, context or browser has been closed`

What the run left:
- no `results.json` and no assertion failure;
- its own servers still running (e2e ports 5189, 8019 and 8029, not Pedram's). I stopped them.

The browser was closed from outside the test. I do not know what closed it. The rerun
(`web/test-results/runs/2026-11-19T00-20-11-658Z`) passed: 9 passed, 1 skipped. The board's two full e2e runs at the same commit passed. The
folder is kept as it is.

## For clearance

- G1: check the add button's place from the 12 screenshots named in "Re-walk fixes" and from the e2e helper `addButtons()` (no re-walk by Pedram).
- **The STOP's fix differs from the cleared wording**: the cause was a list not yet loaded, not an opening animation (there is none). Keep the busy-until-ready fix, or rule otherwise.
- R1: `id` also leaves a showcase's project page (the same resource; it has the id in its own address). Say if that page should keep it.
- R2, R3: committed tests; no product change.
- Nothing is pushed until Claude clears it and Pedram says go. Part B is not started.

## Rulings at clearance (Claude's review at `17c4f67`, 2026-11-19)

- **Approved.** Push cleared on the condition that the close commit touches only `docs/`;
  Pedram's go.
- **The STOP:** the busy-until-ready fix is accepted as built (the dialog is busy and Create
  disabled until its lists are in; `PmDialog` `busy`; `expectOverlay` waits).
- **R1:** accepted, including that the id also leaves a showcase's project page.
- **G1:** checked by Claude from `desktop-en-69-sales-pipeline-data.png`,
  `desktop-en-68-sales-showcases-empty.png` and `phone-en-66-sales-pipeline-empty.png`; accepted,
  no re-walk.

## Spot-checks performed

By Claude, read-only:
- Git state at `6880ed1`, `b8ffe1a` and `17c4f67`: clean, not pushed.
- Gate boards at `79bbe6f` and `85341db`: header clean, every command `exit=0`, counts as
  reported. The board at `d35a5be` (18 of 19) read as red and not accepted.
- `PublicProjectResource` read in full: an explicit allowlist, with no stage, origin, budget,
  notes, people or partner names.
- `CurrentCompany`: the S8 read-only flag and the `public` role read.
- The decisions-and-conditions table and the deviations read in full; break-revert headings and
  results counted (36: BR1–BR18, BW1–BW10, BX1–BX8).
- Three refreshed screenshots opened for G1.
- **Not checked:** the web diffs line by line; `ShareTokens` and the limiter code; Pedram's dev
  database.

Provenance: drafted by Claude Code, reviewed by Claude.

## CI

- Pushed `f2feacb` "P2-04: review and close": **green**, all five jobs (api, web, contract, image,
  e2e): https://github.com/pedram-kh/prodmee-platform/actions/runs/44429599709
- This close commit is docs only; `main` is fast-forwarded after CI is green at it (TD-008).

