# CH-002 + CH-003 — sign-out fix and the client showcase carousel — review

Status: Open (built; Q1 ruled; F1–F3 and Pedram's look L1–L2 fixed; waiting for his next look) · Tip: see the docs commit after `ae0b96d` · CI: not
pushed

PROD-DATA RISK: NONE — web and docs only. No file under `api/` changed, no migration, no new API
field or route. Nothing was created, changed or deleted in Pedram's dev database.

Plan: `CH-002-003-plan.md` (Claude's prompt as the cleared plan, verbatim). Branch
`chunk/ch-002-003-signout-showcase` from `main` = `1fabe17`.

| Commit | What |
|---|---|
| `6eb4d65` | CH-002: sign out on a 401 only (TD-074) |
| `3ebd610` | CH-003: the client showcase as a carousel; Show all as before |
| `ae0b96d` | The plan record; housekeeping C1, C2; TD-074 closed (docs) |
| (this docs commit) | Review, break-reverts, gate boards, screenshots, change log, resumption |

## What shipped

### CH-002 — sign out on a 401 only

`authStore.loadMe()` forgets the token on a 401 only. Status 0 (a page left while `/me` was in
flight, a dropped network) and any other answer (a 5xx) keep the token and the stored company and
answer null; the next call asks again. A1 met.

**A2, every caller of `loadMe()` and what it does now** (`grep loadMe web/src`: one caller):

| Caller | Before | Now |
|---|---|---|
| `web/src/router/index.ts` guard (`beforeEach`) | "Signed in" = `loadMe()` returned a user; a null sent a protected page to Sign in | It calls `loadMe()` when a token is stored, then reads "signed in" from the stored token (`auth.isSignedIn`). A 401 has forgotten it (Sign in, as before). A check with no answer keeps it: the page opens signed in, `/login` goes home, the company list is loaded (a failed load leaves `loaded` false and does not throw; the next page tries again). No retry inside the guard, so no loop: `/login` → home runs the guard twice and stops (`router.spec.ts` counts the calls) |
| Readers of `auth.user` (`App.vue` locale, `UserMenu.vue` name, `NavMenu.vue` admin link) | — | Unchanged; each already reads `auth.user?.…`. After a check with no answer the user is null until the next navigation loads it: the user menu shows no name and the admin link is hidden for that page only |
| `http.ts` (every request) | A 401 with a token forgets the session | Unchanged |

**A3.** Tests: `authStore.spec.ts` (200, 401, 0, 503, 500: what each does to the token and the
company, and the next call asking again); `router.spec.ts` (0 and 503: the page opens signed in,
`/login` goes home, the next page loads the user; 401: Sign in); e2e `session.spec.ts` (desktop and
phone): leaves a page while `/me` is held in flight (the browser cancels it: the run
2026-11-25T10-14-04-530Z case), then a dropped check (`route.abort`) and a 503, each still signed in
with the same token, then a check that loads. The workaround wait in `slate-tabs.spec.ts` (the board
waited for before leaving it) is removed; that test passes without it.

**A4.** With the old `loadMe()` restored: 5 unit tests fail and the e2e test fails on both projects
at its first step (leaving mid-check), so the TD-074 case reproduces (`CH-002-003-break-reverts.md`).
**A5.** TD-074 closed, moved to `tech-debt-closed.md` (tech debt v3.6).

### CH-003 — the client showcase as a carousel

`PublicShowcasePage.vue` (the page) and `ShowcaseCarousel.vue` (new, beside it). Outside the shell,
no token, no X-Company: unchanged (the unit test of the page's requests passes unchanged).

| Item | Built |
|---|---|
| B1 | A two-button switch above the list, on the right (`role="group"`, `aria-pressed`): Carousel (default), Show all. Show all renders the grid's original markup and CSS, untouched. `?view=all`, by `router.replace` (the unit test checks `push` is not called; e2e checks `history.length` is unchanged) |
| B2 | Vue and CSS 3D (`perspective`, `translateX/Z`, `rotateY`); no WebGL, canvas, dependency or third-party code. Centre faces the viewer; ±1 at 0.78 card widths aside, 160 back, 40°, opacity 0.8; ±2 at 1.38, 320 back, 55°, 0.45; further cards `visibility: hidden` and `inert`. Card 300 × 410 (min height; a long hook makes all cards taller, never cut), the card style with the 2px accent line. No wrap; every project once; no automatic movement |
| B3 | Drag or swipe (pointer events; past 8 px the stage takes the pointer and the click that ends the drag is swallowed); round Previous and Next (disabled at the ends); ←/→ while focus is inside (a focused card hands focus to the new centre card); a side card's click centres it; the centre card's click opens `/s/:token/:projectId` (today's link). Native link dragging is off (`draggable="false"`) |
| B4 | Small cards 44 × 60, centred, the cover or the neutral fill; the current one has the accent border and `aria-current`; a click centres it; "3 of 8" and the centre's title beside them (they wrap under it on a phone) in a polite live region; the row scrolls with `edgeFade.ts` and keeps the current one in view |
| B5 | A blurred (56), enlarged (1.2) copy of each cover at 0.35 under the centre card, one layer per project, so it cross-fades as the centre changes; no cover: accent-subtle (`--red-glow2`). CSS only |
| B6 | One project: one card, no arrows, small cards or switch (also with `?view=all`). Two or three: the carousel |
| B7 | At 760 and below: the card `min(300, 100vw − 96)`, the neighbours peek at the screen's edges (the carousel reaches past the page padding), the round buttons under the stage's corners, the small cards below; no sideways page scroll (e2e at 375) |
| B8 | 480 ms (`--t-carousel`), transform and opacity only (and visibility for the far cards); none under reduced motion; DESIGN-SYSTEM.md §8 records the one exception |
| B9 | No static inline style; the cover and the drag offset go through `--pm-cover` and `--pm-drag` via `:style`; every other value is a token (`tokens.css`, the `--carousel-*` block). Stylelint and the CSP check pass (e2e `guard`) |
| B10 | Nine keys `publicShare.showcase.*`, EN and ES (deviation 1) |
| B11 | DESIGN-SYSTEM.md §11 "Client showcase", §12 the move (2026-11-26), §8 the exception |

**Rule 0.** Each carousel card shows the grid card's fields (cover or neutral fill, format · genre,
title, tagline or else logline) and links to the same page (unit test, field by field, including the
card with only a logline and the one with none). The company bar, "Shared by", title, note, footer
and the loading, unavailable, busy and error states are the same code. The move is in §12.

### Prototype coverage, as built

| Feature or screen | Coverage |
|---|---|
| The showcase page and its grid | In the prototype 3982–4068 (`shw-grid`); it is the Show all view, unchanged |
| The carousel, the switch, `?view=all`, the small cards and position, the one-project card | Not in the prototype; Pedram's request (mockup approved 2026-11-26) |
| CH-002 | Not a screen |

### Housekeeping

C1: the phase 0 and phase 1 entries moved byte for byte to `change-log-history.md` (checked with
`diff` against the old file: identical), a pointer left, KB-INDEX updated. C2: PROCESS.md §3 (v1.5),
used for this run's board.

## Tests

- Unit: 72 files, 365 tests (CH-001's close: 349). New: `showcaseCarousel.spec.ts` (8), the
  `loadMe` answers in `authStore.spec.ts` (4), the guard in `router.spec.ts` (3).
- E2E: 59 passed, 11 skipped (CH-001: 55): `session.spec.ts` and `visitor-showcase.spec.ts` on
  desktop and phone. The swipe on the phone is a real touch sequence (Chrome DevTools
  `Input.dispatchTouchEvent`), on desktop a mouse drag; both end on the next project with the
  address unchanged.
- **Assertions changed:** `sales-share.spec.ts`, the showcase step: the grid's `li` count (2) is now
  the small cards' count (2); the click on the second project's card is now two clicks (the first
  centres it, the data-index is 1; the second opens it); "back" now expects the carousel instead of
  the grid; its axe call is the carousel's (below). `slate-tabs.spec.ts`: the board wait removed
  (A3). No other assertion changed.
- `expectAccessibleCarousel` (`support.ts`): the same axe run as `expectAccessible` (WCAG 2.1 A and
  AA), with one tolerance: colour contrast inside the ±1 and ±2 side cards. Every other rule, and
  contrast anywhere else, must pass. It is Q1.

## Break-reverts

`CH-002-003-break-reverts.md`, verbatim. Each failed as expected:

| Revert | Unit | E2E |
|---|---|---|
| CH-002: the old `loadMe()` | 5 failed (`authStore` 0/503/500, `router` 0/503) | `session.spec.ts` failed on both projects at step 1 (leaving mid-check): Sign in |
| No-wrap rule undone | 1 failed (the arrow keys wrap 0 → 4) | failed on both: data-index "0", expected "4" |
| Centre-only link undone | 1 failed (a side click opened the page) | failed on both: the side click left the showcase |
| Show all undone | 2 failed (Show all, `?view=all`) | failed on both: grid count 0, expected 5 |

## Gate board (PROCESS.md §3, C2)

- Normal order, every gate: **19 of 19 at `ae0b96d`**, clean tree (`CH-002-003-gate-board.txt`; full
  logs `.gate-board/2026-11-26T01-00-23Z`): API 1122 passed (7965 assertions); web unit 365 passed
  (72 files); e2e on the build 59 passed, 11 skipped (15.0 m), on the dev server 59 passed, 11
  skipped (15.6 m); contract, image and web smoke tests passed.
- Swapped order, end-to-end only, same commit, clean tree (`CH-002-003-gate-board-swapped-e2e.txt`):
  build 59 passed, 11 skipped (15.9 m); dev server 59 passed, 11 skipped (15.7 m). The file's
  `exit=0` lines are my wrapper's and report the output filter, not the suite: the suite's own line
  is `e2e: exit 0` for both, which is the one to read.

### The final gate board, after Pedram's look (2026-11-26)

- **First run, at `01f277f`** (clean tree). The normal order passed 19 of 19 (API 1122, web unit 368,
  e2e 59 passed ×2). The swapped order failed: 58 passed and 1 failed on the build and on the dev
  server (`e2e: exit 1` both; `CH-002-003-01f277f-swapped-e2e-failed.txt`). The failing test was
  `visitor-showcase.spec.ts:361` on desktop, which runs in Spanish in that order:
  `Expected substring: "3 de 5"`, `Received string: "3 of 5…"`.
- **Cause.** The new L2 check (1280 by 720) loads the showcase again with `client.goto`. The public
  pages forget the visitor's language when a page loads (known limit 10). Every other load in that
  spec picks Spanish again with `spanish()`; this one did not. The error was in the test. The app is
  unchanged, and so is what the test expects.
- **Fix, `cf85978`.** `await spanish()` added after that `goto`. Before the board ran again, the spec
  passed 6 of 6 in each language order.
- **Final run, at `cf85978`** (clean tree):
  - Normal order, every gate: **19 of 19** (`CH-002-003-final-gate-board.txt`; full logs
    `.gate-board/2026-11-26T03-51-25Z`). API 1122 passed (7965 assertions). Web unit 368 passed
    (72 files). E2e on the build: 59 passed, 11 skipped (16.0 m). E2e on the dev server: 59 passed,
    11 skipped (15.6 m). The contract, image and web smoke tests passed.
  - Swapped order, end to end only (`CH-002-003-final-gate-board-swapped-e2e.txt`). Build: 59
    passed, 11 skipped (15.9 m), `e2e: exit 0`. Dev server: 59 passed, 11 skipped (15.7 m),
    `e2e: exit 0`.
- The board at `ae0b96d` above is kept as the record of that commit. The final board is the one at
  `cf85978`.

## Screenshots

`docs/reviews/CH-003-screenshots/` (the build, run `web/test-results/runs/2026-11-26T02-06-07-066Z`,
6 passed): desktop EN and phone ES, `*-c3-01-carousel-first`, `*-c3-02-carousel-middle`,
`*-c3-03-carousel-last`, `*-c3-04-show-all`, `*-c3-05-one-project`. Projects 1 and 3 have a cover
(the fixture photo), the others the neutral fill. In the middle and last shots the centre card shows
its focus ring: the test used the keyboard on it just before.

## Questions

**Q1 — contrast on the faded side cards (a CLAUDE.md §4 condition: the plan cannot be met as
written).** B2's opacities (about 0.8 and 0.45) put the side cards' text below WCAG AA (axe:
`color-contrast` on the ±1 card's format line and on all of the ±2 card's text), and B12 asks for
axe on both views. Built: side cards are `aria-hidden` previews out of the tab order (the centre
card, the small cards and the buttons name and reach every project), and the carousel's axe check
tolerates contrast inside them only. Options:
A) Keep it as built: the side cards count as decorative previews (WCAG 1.4.3's exception for
   decoration); the tolerance stays, written in `support.ts` and here.
B) Side cards show their cover and accent line only; their text appears when they reach the centre.
   Full axe, no tolerance; the look changes from the mockup (the side cards lose their titles).
C) Raise the side cards' text to AA (dim the card, not its text): full axe, no tolerance; the
   neighbours look less faded than the mockup.

## Q1 ruling and three fixes (Claude's prompt "CH-003 — Ruling on Q1 and three fixes", 2026-11-26)

Commit `cc2d752`. PROD-DATA RISK: none (web only).

- **Q1: A, as built.** Recorded in DESIGN-SYSTEM.md §11 as an approved exception, with its reason
  (the same text is at full contrast on the centre card and in Show all); `expectAccessibleCarousel`
  says so. One wording note: the ruling calls the side cards "inert". They are `aria-hidden` and out
  of the tab order but not `inert`, because `inert` would also block the mouse click that brings a
  side card to the centre (B3). The cards beyond ±2 are `inert`.
- **F1: side cards are never see-through.** Every card shown is opaque; a dark layer (`::after`,
  `--bg`) dims a side card, `--carousel-dim-1` 0.3 at ±1 and `--carousel-dim-2` 0.55 at ±2. The
  perspective moved from the stage to the track and the cards are ordered by z-index
  (`--z-carousel-centre`, `-near`, `-far`) instead of sharing one 3D space (`preserve-3d`), so a
  nearer card always covers a further one and tilted cards never cut through each other. Only the
  cards out of sight (beyond ±2) are transparent, and they are hidden and inert. e2e (desktop and
  phone): each shown card's computed opacity is 1 and its dark layer 0, 0.3 or 0.55; where two cards
  overlap on screen, `elementFromPoint` finds the nearer one (centre over ±1 on both; ±1 over ±2 on
  desktop, where ±2 is on screen). Compare `desktop-en-c3-02-carousel-middle.png` before (card 1's
  title through card 2) and now.
- **F2: Back keeps the place.** The centred project is in the address (`?project=<id>`,
  `router.replace`). The project page's Back returns to the showcase address it was opened from
  (view and project, from the router's history) or, opened directly, the showcase centred on that
  project. A reload keeps it; an unknown id opens the first project. Unit: `?project=p3` opens on
  the third, Next replaces (no push) with `p4`, Show all keeps it, an unknown id opens the first,
  the project page's Back link is `/s/…?project=p1`. e2e: Back from the fifth project opens on the
  fifth; a reload keeps the fourth; an unknown id opens the first; Back from a project opened in Show
  all returns to Show all, and the carousel then opens on the same project.
- **F3: the ring was the keyboard focus ring,** not a permanent style: `.ccard` draws it only on
  `:focus-visible` (`--focus-ring`, the system's ring). The middle and last screenshots showed it
  because the test had just used the keyboard on the card. The screenshots now drop focus before
  they are taken; the centre card is the system card with its 2px accent line.

Runs (as asked: the unit tests and `visitor-showcase.spec.ts` only; the full gate board runs once
at the final commit, after Pedram's look): web unit 72 files, 368 passed; `visitor-showcase.spec.ts`
6 passed on the build (desktop and phone; run `web/test-results/runs/2026-11-26T02-18-24-311Z`),
which also took the ten screenshots.

Two test faults found and fixed on the way (the code was right): the overlap check first sampled a
point off the phone's screen (the far-left cards are off screen there); and after a reload the
spec expected Spanish, but the public pages do not keep the visitor's language across a reload
(below, limit 10), so the spec picks Spanish again after each reload or new address.

## Pedram's look: two fixes (Claude's prompt "CH-003 — Pedram's look: two fixes", 2026-11-26)

Commit `c1a126e`. PROD-DATA RISK: none (web only; the public API already returns `cover.hero`).

- **L1, a landscape card.** 420 wide on desktop (`--carousel-card-max`). The photo is 16:9 across
  the card's full width (`--carousel-photo`), flush inside its border, using `cover.hero` (the
  image's large variant, uncropped) with `background-size: cover`, centred: no bars. Text under it
  unchanged; no cover, the neutral fill in the same 16:9 area. The glow and the small cards use the
  hero as well (one download per cover); the small cards are 16:9, 78 by 44. The poses keep their
  shares of the card's width (±1 at 0.78, ±2 at 1.38; turned 40° and 55°); at 1440 the centre and
  one neighbour each side are clearly visible and the ±2 cards only peek in at the stage's edges
  (`desktop-en-c3-07-carousel-1440x900.png`); the nearer card stays on top (F1's check passes on the
  wider card). Show all unchanged. Phone: the card is `min(420, 100vw − 72)` (303 at 375) with the
  photo on top.
- **L2, short screens.** The switch is on the title's row, right-aligned, and wraps under the title
  on a narrow phone (at 375 the short test title and the switch share the row); its own row is gone.
  The stage's padding is 16 (was 40). The card's width follows the window's height:
  `clamp(300, (100vh − 230) × 0.84, 420)`, so the height follows with the 16:9 photo. A first
  formula (`100vh − 400`) shrank the card to its 300 minimum at 720 with about 140 px to spare; eased
  so a 720 window shows a card of about 410 (`desktop-en-c3-06-carousel-1280x720.png`, the window
  only, not the full page) and the full 420 from about 760 tall.
- **Tests.** e2e (both projects): the photo is 16:9 and spans the card; the small cards are 16:9 and
  at least 44 tall; the photo's image is the hero the public API returns (not the card crop).
  Desktop: at 1280 by 720, not scrolled, the title, the whole centre card, the small cards and
  "n of m" lie inside the window; at 1440 by 900 the card is 420 wide. Unit: the card's photo is the
  hero (**assertion changed:** `p1-card.jpg` → `p1-hero.jpg`, L1).
- **Runs** (as asked: unit and `visitor-showcase.spec.ts` only): web unit 72 files, 368 passed;
  `visitor-showcase.spec.ts` 6 passed on the build (run
  `web/test-results/runs/2026-11-26T02-35-50-828Z`), which took the screenshots: the ten, plus
  `desktop-en-c3-06-carousel-1280x720` (asked) and `desktop-en-c3-07-carousel-1440x900` (added, to
  show the poses at full size).

## Deviations and honest limits

1. **Translation keys (a Mode A trigger, labels only),** as in CH-001: `publicShare.showcase.view`,
   `viewCarousel`, `viewAll`, `carousel`, `previous`, `next`, `position`, `goTo`, `thumbs`, EN and ES.
2. **Side cards are hidden from assistive technology** (`aria-hidden`, `tabindex="-1"`): only the
   centre card is a card for the keyboard and screen readers (Q1).
3. **The guard changed, not only `loadMe()`** (A2): "signed in" is the stored token. Without it a
   null answer still sent the person to Sign in.
4. **After a check with no answer** the user menu has no name until the next navigation (A2 table).
5. **Back from a project opened the carousel at the first project;** fixed in `cc2d752` (F2).
6. **On a phone the round buttons sit under the stage's corners,** not beside the card, so they do
   not cover the centre card at 375.
7. **The new e2e spec is `visitor-showcase.spec.ts`,** named to run after the specs that count an
   owner's projects (it makes five).
8. **Covers in the e2e spec use `photo-exif.jpg` twice:** the worker refused `wide.png` as a cover
   ("The image could not be used"); not investigated, as covers are not part of this change.
9. **Docker had restarted** before the run (Catalyst's containers came back, Prodmee's had exited
   cleanly); I started Prodmee's with `docker compose up -d --wait` (existing volumes, no data
   written).
10. **The public pages do not keep the visitor's language across a reload** (the language switch
    is not stored): after a reload a Spanish visitor sees English again. Existing behaviour, not
    CH-003's; named, not changed.

## Close

Pedram's look done, all ok; Pedram's "go" on 2026-11-26 after the final board at `cf85978` and the
docs commit `f95d831`. Pushed; CI at the pushed commit and the run URL follow in "CI green and close".

## Deferred

None new. Tech debt: TD-074 closed; no new row (Q1 is a question, not debt).

## CI

CI at the first pushed close `31a36a4`: red in the `api` job's audit only ([run 45824809913](https://github.com/pedram-kh/prodmee-platform/actions/runs/45824809913)); CH-004 followed.
CI green at `657f2a4`, all five jobs: https://github.com/pedram-kh/prodmee-platform/actions/runs/45906987772 (e2e 24m10s, image 4m40s, web 3m54s, api 3m29s, contract 1m13s). `main` is fast-forwarded to "CI green and close"
after CI is green at it.

_Provenance: drafted by Claude Code_
