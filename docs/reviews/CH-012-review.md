# CH-012 — A flag that hides the content marketplace (review)

Status: **Landed** (deployed; Pedram's look owed) · Branch `chunk/ch-012-content-flag` · Plan `CH-012-plan.md` (short, Mode A) · Rulings
H1–H5 (Pedram, 2026-12-08); **P1 = C** (Pedram, before building: the company override only switches
off) · "This prompt is the go": board, push, CI, `main` through the guard, deploy to staging, H5.

PROD-DATA RISK: none, as declared. No migration; no row changed or deleted. The flag's values are
Pennant rows in `features`, written only by `feature:set` or the console (H5 writes two on staging,
read back in the deploy log).

## What we built and why

Phase 4's marketplace is on staging, but Pedram does not want it visible yet. One flag,
`content.enabled`, off by default everywhere. While it is off for a person's context the marketplace
does not exist for them: no menu item, no pages, no notices, no Sícala tools, and the server answers
404. Nothing is deleted: on again, everything is back as it was. With P1 = C a company can be kept out
after the platform turns it on; no company is on before the platform.

### PROTOTYPE COVERAGE (as built)

| # | Feature | Prototype (`prodmee-6doors_vJul23hh.html`) | As built |
|---|---|---|---|
| H1 | `content.enabled`, global with a company override | **Not in the prototype** (no flags, no console) | A new flag kind `global_company`: the global value, and a company **kept out** (its own value off). Company value = global AND not kept out. Admin → Flags (global, and each company: Follows global / Kept out), a company's page, `feature:set` |
| H2a | Producers without Content | **Not in the prototype** (Content always shown) | No Content nav item, no counts fetched; `/content*` leads home; every `/content/*` route 404 (`content:company`); producer content notices hidden |
| H2b | Writers without the Content door | **Not in the prototype** | No door switch, no Become a writer; sign-up 404 and no link (even with `signup.open` on); writer routes 404 (`content:writers`); a writer-only person sees "The Content door is not available yet" with Sign out (EN and ES) |
| H2c | Sícala without content | **Not in the prototype** | The nine content tools gated (offered and at confirm); the company prompt without its Content section |
| H2d | No content work while off | **Not in the prototype** | No scheduled content work exists; the queued notice mail checks the gate when it runs |
| H2e | Kept as they are | — | Every row; projects from deals (no story link exists on a project today, so no dead link); Admin → Stories and Content lists (ungated, listed in the arch test) |
| H4 | Off and on restores everything | — | A test compares what a producer and a writer get before, while off, and after |

## What shipped

| Commit | What |
|---|---|
| `8526d40` | Plan (P1 = C recorded) |
| `b814db2` | The gate (API, notices, Sícala, console, `feature:set`), the web, the e2e spec |
| `e55fb55` | This review, break-reverts, 05-SECURITY, DESIGN-SYSTEM §12, change log, TD-114, deploy-log PENDING (feature-flags in `b814db2`) |
| `8194ca8` | The unavailable page's sign-out test: a router with the sign-in page (the first board's web gate) |
| `5081397` | The board and the screenshots |

- **One gate.** `Content\Services\ContentGate`: `writers()` (the global value), `forCompany(id)` (global
  AND not kept out), `forNotice(type, company)`, `visibleNotices(query, user)`. Fails closed: a read
  error is off, logged `flags.read_failed`. `Content\Http\Middleware\EnsureContentEnabled`, alias
  `content:writers` / `content:company`, throws 404. `ContentRoutesArchTest`: every route whose name or
  address is the marketplace's is behind it, `api/v1/content/*` by the company, the rest by the global
  value; exceptions `GET /content-lists` (P2) and `admin/*` (H2e).
- **Flags.** `global_company` in `Flags`: `active(flag, company)` = global AND not kept out; the
  company's own setting read straight from the `features` table (never resolved through Pennant, which
  would store a default). `set(flag, on, company)`: on removes the company's own value, off stores it.
  `feature:set` prints the setting and, with `--company`, the value in effect. `flag.changed` gains
  `content.enabled` (the console's switch answered 500 without it: found by `ContentFlagTest`).
- **What the web reads.** `contentEnabled` on `GET /me` (global), on the company (`GET /company`) and on
  each `GET /me/companies` item. Sign-in options: `signup` = `signup.open` AND content.
- **Notices.** The bell's list, count and read-all go through `visibleNotices` (read-all leaves hidden
  ones unread, so they come back unread); preferences leave the content types out when content is off
  everywhere for the person; `SendNotificationMail` returns early when `forNotice` is off.
- **Sícala.** `Sicala\Services\GatedTool` (an interface) and `Content\Sicala\GatedByContent` (the
  trait the nine tools use): the company door by the company's value, the Content door by the global
  value. `ToolRegistry::usable()` checks it, so a tool is neither offered nor confirmed while off.
  `SystemPrompt::BASE` and `CONTENT` (`TEXT` = both, byte-identical to before); `TurnRunner` picks.
- **Web.** `writerOf` only when `contentEnabled`; `UserMenu` (Become a writer), `NavMenu` (Content item),
  `AppShell` (counts not fetched); the router guard (writer-only and off → `/unavailable`; writing pages
  and `/content*` → home); `ContentUnavailablePage.vue`; the console's hint and per-company switches.

### Deviations and findings

- **The personal door's Sícala prompt** (a conversation without a company) now gets `BASE`: the gate has
  no company to read, so it is off (fails closed). Before, it had the Content section, though it never had
  content tools.
- **Names as built:** the plan's `ContentTool` marker is `GatedTool` (in Sícala, so the registry needs
  nothing from Content) with the `GatedByContent` trait; the round trip (H4) is a test in
  `ContentFlagTest`, not its own file; the translation keys are `admin.flags.companyHint` and
  `admin.flags.scope.global_company` (the console's existing on/off switch, with a hint, instead of new
  `followsGlobal`/`keptOut` labels).
- **e2e:** the owner has two companies, so the spec chooses Acme Films first and checks its Content item
  is there while on (otherwise "no Content item" would pass for want of a company). The seed turns
  `content.enabled` on (the e2e database only); the spec turns it off and back on in `finally`.
- **TD-114:** an open page keeps the value it loaded until it reloads; the server's 404 is the control.
- **Contract changes by ruling** (each test says so): `MeTest`, `Tenancy/CompanyTest` (`contentEnabled`),
  `AdminCompaniesTest` (flags carry their scope, `content.enabled` listed), `ContentArchTest` (the
  middleware reads `CurrentCompany`), `ConcurrentAcceptTest` (content on after `migrate:fresh`). Every
  other API test runs with content on (`tests/Pest.php`, one `beforeEach`).

## Tests and break-reverts

- API: `ContentFlagTest` (13: registered off; 404s for writer and company routes while off; sign-up
  closed; `contentEnabled` on `/me`, `/company`, `/me/companies`; a company kept out; fails closed;
  notices hidden and back unread; preferences; mail not sent; no content tool offered, refused at confirm;
  the prompt without Content; the H4 round trip; console and `feature:set`), `ContentRoutesArchTest` (2).
- Web: `ContentUnavailablePage.spec` (3, with axe), `writerGuard.spec` (3), `doors.spec` (3), `admin.spec`
  (1); fixtures carry `contentEnabled`.
- e2e: `content-flag.spec.ts` (desktop English, phone Spanish, and the other projects): the producer's
  menu off, `/content` home, Discover 404 on the server, no sign-up link with `signup.open` on, the
  writer-only page (axe), on again: the writer's door and the producer's Content back.
- Break-reverts BR1a, BR1b, BR2, BR3, BR4 (API) and BR5, BR6 (web), all caught: `CH-012-break-reverts.md`.

## Gate board

`CH-012-gate-board.txt`: **19 of 19** at `8194ca8` (every gate `exit=0`; API 1701 tests; web 616 tests in
100 files, no errors; end to end 79 passed in each run, 19.0 and 19.8 minutes). Full logs in
`.gate-board/2026-12-08T15-10-32Z` (local).

The first board, at `e55fb55`, was **red** at `npm run test`: 616 passed with **1 error**, unhandled,
from `ContentUnavailablePage.spec.ts` (sign out's `router.replace({ name: 'login' })` on the shared test
router, which has no route of that name). The page was right; the spec now mounts a router with the
sign-in page and checks it lands there (`8194ca8`). That board was stopped after the web gates;
its output is `CH-012-gate-board-e55fb55-web-failed.txt`.

## Screenshots

`CH-012-screenshots/` (from the board's run; desktop English, phone Spanish): the producer's menu with the
flag off `ch012-producer-menu-off` (Acme Films' owner: Home, Slate, Tasks, Calendar, Sales, Team, Activity,
Sícala; no Content, no door switch) and on again `ch012-producer-menu-on`; the writer-only page
`ch012-writer-unavailable`.

**Q1 — ruled B (Pedram, 2026-12-08):** the page's line said "we will let you know when it opens" ("te
avisaremos cuando abra"), and nothing sends that notice. The half-sentence is dropped: "Your account and
your stories are kept." / "Tu cuenta y tus historias se conservan." The shots above are from before the
change (the title and the button are unchanged).

## CI, main, deploy, H5

- CI green at `5081397`: https://github.com/pedram-kh/prodmee-platform/actions/runs/48099573643 (api,
  web, contract, image, e2e, terraform).
- `main` through the guard: `scripts/fast-forward-main.sh 508139720f1a7ac1cd6f01cf9282ea42700628c6` →
  "CI run 48099573643 at 508139720f1a7ac1cd6f01cf9282ea42700628c6: success. Fast-forwarding main."
  (`cf9304e..5081397`); the main checkout `git fetch origin main:main`: `0 0`.
- Deployed: https://github.com/pedram-kh/prodmee-platform/actions/runs/48106207733, revision 17, "Nothing
  to migrate.", 12 of 12 smoke checks.
- H5 (one-off tasks on revision 17, exit 0): `content.enabled` "currently off" → "Read-back:
  content.enabled globally is now off."; `signup.open` "currently on" → "Read-back: signup.open globally
  is now off.". From outside: `GET /auth/options` → `"signup":false`; `POST /auth/signup` → 404
  (deploy log).

## Look list (Pedram)

1. Sign in as Olivia on staging: no Content item in the menu, no door switch; `/content` leads home.
2. Sign in as a writer-only account: one page, "The Content door is not available yet", and Sign out.
3. As the platform admin: Admin → Flags → Content marketplace on: Olivia's Content and the writer's door
   are back (after a reload); off again: hidden again. Optionally keep one company out on its page.
