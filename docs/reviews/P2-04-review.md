# P2-04 Sales, share links, showcases — review

Status: **Draft for review** · 2026-11-18 · Board 19 of 19 at `79bbe6f` · Drafted by Claude Code · Branch `chunk/p2-04-sales-share`
(from `main` at `a945f35`), **not pushed** (D-R2: nothing of P2-05 is pushed before P2-04 closes).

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
| (this package) | A-S7: e2e `sales-share.spec.ts`, TD-062 re-pointed, the walk, this review and the break-reverts |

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
    is used but missing from both. Q-T: should `i18n:check` also scan `t('…')` uses? (A small tool
    change; not built.)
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

## For clearance

- Q-T (deviation 10).
- Nothing is pushed until Claude clears it and Pedram says go.
