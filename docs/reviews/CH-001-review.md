# CH-001 — The design system — Review (parts 0–5)

Status: **Proposed** · 2026-11-25 · branch `chunk/ch-001-design-system` from `39f085e` (`main`, phase 2
closed) · **not pushed**.

Mode B throughout (visual only), with one plan for part 5 (`CH-001-part5-plan.md`, cleared with
P1–P7 = A and conditions C1–C5). Rule 0 (DESIGN-SYSTEM.md, first principle): nothing a screen shows
is removed, hidden, shortened, merged or moved unless DESIGN-SYSTEM.md §12 "Approved moves" lists it.

## 1. What shipped

| Part | Commits | What |
|---|---|---|
| 0 | `a465807` | Housekeeping: TD-070 closed (both language orders pass); stale lines; 00-MASTER-ARCHITECTURE §9 Sícala as built; foundation docs re-dated. |
| 1 | `7f6155e` | `docs/DESIGN-SYSTEM.md`, the two reference screens in `docs/design/`, CLAUDE.md §1 read order, KB-INDEX, 02-CONVENTIONS. |
| 2 | `84c733f`, `c44fc30` | `tokens.css` takes the design system's dark values under the existing names (Token map §14); new tokens; `tokens.spec.ts` (AA pairs, no size below 10.5 px, the 4 px scale). Buttons and one-line controls 40 px from the control tokens. TD-006's picomatch exception removed. DESIGN-SYSTEM.md v1.1, corrected to the app. |
| 3 | `44755a8`, `419ea7c`, `ee844cd`, `98de87a`, `2e0532f` | The project card; the board's columns (option A: at least 256, scrolling inside the board); the filter row; the Sales board. |
| 4 | `640ca49`, `59e1f29`, `391fb25`, `2ba0686`, `169e565`, `a1ffd03`, `e037923`, `1033181`, `c063027`, `385cd50`, `f05242f`, `44a37eb` | Controls; the status table (`status.ts`) and pills; surfaces; overlays; tabs, table, page header; text and the gallery; the shell (sidebar 280, top bar 65, padding 32). Rulings: Stage under More filters on the Projects list; status tones; a test for an off-screen column at 1280. |
| 5 | `fbcd43b`, `32f85fa`, `59679d4`, `83e2373`, `e4cf5fa`, `3fba58d` | The project page with tabs: the tab row and its address (`?tab=`), the header card with the eight-stage bar, Overview in two columns, Sícala's Open button on the tab, the tests for each audience, the address, C1, C2 and C3. |

### Part 5 in detail

- **Step 1 (`fbcd43b`), tabs and address.** Ten tabs: Overview, People and partners, Documents,
  Budget, Talent, Pre-production, Production, Post-production, Delivery, Distribution. A tab is shown
  only when its whole section is shown today, by today's flags (`can.seeBudget`, `can.seeShortlist`,
  `can.seeMedia`, `can.manageDistribution`). The open tab is `?tab=` on the existing route, replaced
  (P6 = A). Each tab holds today's section components, unchanged. A panel is rendered the first time
  its tab is opened and then kept mounted (hidden while another is open). `PmTabs` gained
  `keepMounted` and the data-tests `tab-<name>` and `panel-<name>`.
- **Step 2 (`32f85fa`), header card and Overview.** The header card: the cover (today's hero), format
  and genre, the title with the stage pill and the archived pill, the co-production line; the
  eight-stage bar under it, display only, the current stage marked (`aria-current="step"`; P2 = A).
  The notices stay above it (P1 = A). Overview: the main column holds the hook, concept, why now,
  references, cast and participants, packaging, internal notes (internal people only, marked
  Internal) and the comments (P7 = A); the 360 right panel holds Details (format, genre, stage,
  language, episodes, territory, budget tier; no Origin, P4 = A), the full checklist (P5 = A) and
  the links. The panel goes under the main column when the two no longer fit (phones). The client's
  page (`OnePager`) is unchanged; both read `onePagerParts.ts`.
- **Step 3 (`59679d4`), Sícala.** `open_page`'s sections map to the tabs (`shortlist` → `talent`);
  the page opens with `?tab=…` and the tab takes the focus once it is on the page (C3). The API's
  list is unchanged.
- **Step 4 (`83e2373`, `e4cf5fa`, `3fba58d`), tests.** `slate-tabs.spec.ts` (§5 below). The page also removes
  a hidden or unknown tab from the address (replaced), so a stale link shows Overview and says so.
  The tab's focus ring is drawn inside the tab (the scrolling row clipped it).
- **Found and fixed on the way (all in step 2):** the tab row widened the page on phones
  (`min-width: 0` on the tabs, their panels and the header card; the row scrolls inside itself and
  keeps the open tab in view); Sícala's orb covered a short page's last button (the shell's content
  can now scroll its end clear of the orb: bottom padding of the orb and two gaps, where Sícala is
  on; not on filling pages such as the board); the links form wraps in the 360 panel.
- **DESIGN-SYSTEM.md §11** names no Origin row (the reference image shows one), so it needed no
  correction for P4.

## 2. C1 — how sections refresh each other (the answer, and what part 5 keeps)

**Today (before part 5):** each section loads its own data once, when it mounts. No section refreshes
another. A pre-production cost appears in the budget's linked line only after a page reload
(`slate-depth.spec.ts` reloads for exactly this). A confirmed Sícala card refreshes nothing on the
page; the change shows after a reload.

**Part 5:** a tab's panel mounts the first time it is opened and loads its sections then (today's
loading, one tab at a time). Each time a tab is opened **again**, its sections load their data again
(`onTabRefresh`, a signal per tab through provide/inject, in the ten section components), and the
project is fetched again quietly (no loading state; the header card and Overview's fields update).
So a tab opened again never shows what it showed before a change made elsewhere: the prepro cost
shows in Budget when Budget is opened again, with no reload, and a line a confirmed Sícala card
added shows when Budget is opened next. What typed text a panel holds is kept (C2): reloading data
does not reset a form. Known limit: a tab that is **open** while Sícala changes its data is not
refreshed until it is opened again (as today, where nothing refreshes).

## 3. Rule 0 audit (plan §1, as built; each row with the test that finds it)

Audiences: O owner/admin, M member, X external, R read partner, E edit partner. ✓ shown, — not shown,
"read" without edit controls. Tests: `tabs` = `slate-tabs.spec.ts`; `aud` = its audiences test
(desktop); `depth`, `people`, `copro`, `docs`, `slate`, `share`, `sicala` = the slate-*.spec.ts and
sales-share specs.

### Page header, states and notices

| Item (data-test) | O | M | X | R | E | Where now | Found by |
|---|---|---|---|---|---|---|---|
| Title in the page header | ✓ | ✓ | ✓ | ✓ | ✓ | Top bar, as today | every project spec (screenshots) |
| Back (`project-back`) | ✓ | ✓ | ✓ | ✓ | ✓ | Action row, as today | `slate`, `people` |
| Edit (`project-edit`) | ✓ | ✓ | — | — | ✓ | Action row | `people` (M ✓, X —), `copro` (E ✓, R —) |
| Share with client (`project-share`) | ✓ | ✓ | — | — | — | Action row | `share` |
| Archive / Restore | ✓ | — | — | — ¹ | — ¹ | Action row | `slate` |
| Loading; `project-missing`; `project-error` | ✓ | ✓ | ✓ | ✓ | ✓ | Instead of the card and tabs, as today | `slate` (C3 test), `copro`, `people` |
| `project-external` notice | — | — | ✓ | — | — | Above the header card (P1) | `people`, `aud` |
| `project-archived` notice | ✓ | ✓ | ✓ | ✓ | ✓ | Above the header card (P1) | `slate` (archive and restore) |

¹ A partner company's owner or admin, as today (`manages()`).

### The one-pager and the internal strip

| Item | O | M | X | R | E | Where now | Found by |
|---|---|---|---|---|---|---|---|
| Cover (`project-hero`) | ✓ | ✓ | ✓ | ✓ | ✓ | Header card | `docs` (`sheet__hero--cover`) |
| Stage pill (`project-stage`), Archived pill | ✓ | ✓ | ✓ | ✓ | ✓ | Header card | `slate` |
| Co-production line (`project-coline`) / Coprod (`project-coprod`) | ✓ | ✓ | ✓ | ✓ | ✓ | Header card | `copro` |
| Title | ✓ | ✓ | ✓ | ✓ | ✓ | Header card (`project-header`) | `slate` |
| Eight-stage bar (new, display only) | ✓ | ✓ | ✓ | ✓ | ✓ | Under the header card | `slate` (`stage-step-idea` current) |
| Hook: tagline else logline, logline under it | ✓ | ✓ | ✓ | ✓ | ✓ | Overview, main column (`project-hook`) | `copro`, `docs`, `tabs` |
| Concept, Why now, References, Cast, Packaging | ✓ | ✓ | ✓ | ✓ | ✓ | Overview, main column | `tabs` (concept); same fields as `OnePager` |
| Details: format, genre, language, episodes, territory (`project-details`, `detail-*`) | ✓ | ✓ | ✓ | ✓ | ✓ | Overview, right panel "Details" | `slate` (`detail-format`, `detail-genre`), `aud` |
| Stage (internal strip) | ✓ | ✓ | ✓ | ✓ | ✓ | Details (`detail-stage`) | `aud` |
| Budget tier (internal strip) | ✓ | ✓ | — | ✓ | ✓ | Details (`detail-budget`) | `aud` (X —, R ✓), `people` (`project-internal` without "Budget" for X) |
| Internal notes | ✓ | ✓ | — | — | — | Overview, main column, marked Internal (`project-notes`) | `aud` (M ✓, X —) |

### The sections

| Section (data-test) | O | M | X | R | E | Tab | Found by |
|---|---|---|---|---|---|---|---|
| Shared-project panel (`shared-project`) | — | — | — | ✓ | ✓ | People and partners (§12) | `copro`, `aud` |
| People (`project-people`) | manage | read | read | read | read | People and partners | `people`, `aud` |
| Partners (`project-partners`) | ✓ | — | — | — | — | People and partners | `copro`, `aud` (M —) |
| Checklist (`checklist`) | ✓ | ✓ | read | read | ✓ | Overview, right panel (§12) | `slate`, `aud` |
| Budget (`budget`) | ✓ | ✓ | — | read | read | Budget | `depth`, `tabs`, `aud` |
| Talent shortlist (`shortlist`) | ✓ | ✓ | — | read | ✓ | Talent | `depth`, `aud` |
| Pre-production (`prepro`) | ✓ | ✓ | read, no costs, no contracts | read | ✓ | Pre-production | `depth`, `aud` |
| Production documents (`project-documents-production`) | ✓ | ✓ | read | read | ✓ | Production | `depth`, `aud` |
| Post (`media-post`) | ✓ | ✓ | — | read | ✓ | Post-production | `depth`, `aud` |
| Delivery (`media-delivery`) | ✓ | ✓ | — | read | ✓ | Delivery | `depth`, `aud` |
| Distribution (`distribution`) | ✓ | ✓ | — | — | — | Distribution | `depth`, `aud` |
| Documents (`project-documents`) | ✓ | ✓ | ✓ (no Budget) | read | ✓ | Documents | `docs`, `share`, `aud` |
| Links (`links`) | ✓ | ✓ | read | read | ✓ | Overview, right panel (§12) | `slate`, `people` (X no form), `aud` |
| Comments (`comments`) | ✓ | ✓ | — | — | ✓ | Overview, main column (§12) | `slate`, `people`, `aud` |
| Share dialog | ✓ | ✓ | — | — | — | A dialog, unchanged | `share` |

### Tabs per audience (plan §2), as built and tested in `aud`

O and M: all ten. X: Overview, People and partners, Documents, Pre-production, Production (no Budget,
Talent, Post-production, Delivery, Distribution; a stale `?tab=budget` opens Overview and the address
drops it). R and E: all but Distribution. Each tab an audience has is opened and its sections found
in its panel; each it does not have is absent.

**Rule 0 outcome:** nothing removed, hidden, shortened or merged. Moves: the sections behind tabs, and
the checklist, links, comments and shared-project panel (§12, approved). Within the plan's §1 table
(cleared): the one-pager's hero is now the header card, the internal strip's stage and budget tier
are rows of Details, and the internal notes a card in the main column.

## 4. Tests

### 4.1 New in part 5 (`web/e2e/slate-tabs.spec.ts`)

1. *The project page: the address, the keyboard, every tab with axe, nothing typed lost, no stale
   tab (C1, C2, C3)* — desktop EN and phone ES: `?tab=budget` opens Budget; three tab clicks then
   Back leave the page; an unknown tab opens Overview (address corrected); the list is named, each
   panel labelled by its tab; ArrowRight, End, Home move and open; every tab: its sections, axe, no
   page sideways scroll, a screenshot; phone: the row scrolls inside itself with the open tab in
   view, the right panel under the main column; desktop: beside it; C2: an unsent comment and a
   half-filled distribution form survive switching tabs; C1: a prepro cost shows in Budget opened
   again, no reload.
2. *C1: a budget line added by a confirmed Sícala card shows when Budget is opened next* (desktop;
   a scripted rule for `add_budget_line` in `sicala-script.json`).
3. *Each audience reaches everything it sees today, behind its tabs* (desktop): owner, member,
   external, read partner, edit partner (§3 above).

Break-reverts (run on dev, desktop, then restored):

- C2: `keep-mounted` removed from the page's `PmTabs` → test 1 fails: `Expected: "A draft, not sent." Received: ""` at `comment-body` (run `2026-11-25T10-07-05-841Z-dev`).
- C1: `onTabRefresh(load)` removed from `ProjectBudget.vue` → test 1 fails (`budget-linked`
  received "… €0.00 from pre-production …") and test 2 fails (`budget-item` expected 1, received 0)
  (run `2026-11-25T10-07-53-353Z-dev`).

### 4.2 Existing tests changed across CH-001 (old → new)

Part 5 — tests that now open a tab first (`openTab()` in `support.ts`: click, `aria-selected`, the
address), no assertion about a section's content or behaviour removed:

| Spec | Tab openings | Assertions changed |
|---|---|---|
| `sales-share.spec.ts` (share test) | 1 (Documents) | none |
| `slate-coproduction.spec.ts` | 6 (People ×4, Overview ×2) | none |
| `slate-depth.spec.ts` | 14 | owner test: none. Audiences test: the read partner's checks now run tab by tab (budget, prepro, post, talent; the shortlist checks moved after the others, unchanged), axe on each tab; **added**: no Distribution tab for the read partner, and no Budget, Talent, Post, Delivery or Distribution tab for the external (with tabs, "section absent" alone would pass whether or not the tab exists). |
| `slate-documents.spec.ts` | 3 | none |
| `slate-people.spec.ts` | 4 | **added** for the member: `project-people` visible before "no `people-add`" (so the absence is checked on the open tab) |
| `slate-sicala-tools.spec.ts` | 2 (Documents) | Open button: `toHaveURL(/projects/<id>$/)` + `budget` visible → `toHaveURL(/projects/<id>?tab=budget$/)`, `tab-budget` selected and **focused**, `budget` visible |
| `slate.spec.ts` | 0 | `one-pager` contains the title → `project-header` contains the title; **added** `stage-step-idea` has `aria-current="step"` |

Parts 0–4 (from the change log, verbatim diffs in the commits):

| Spec | Old | New | Part |
|---|---|---|---|
| `sales-share.spec.ts` (sales) | pitch status picked by the Spanish label "Enviado" | by the project's language ("Enviado" / "Sent") | 0 (TD-070) |
| `sales-share.spec.ts` (sales board) | tabs "Pipeline", "Buyers", empty text "No pitches yet", counts "0 buyers", `intoAcme(page, false)` | the project's language for each | 0 (TD-070) |
| `sales-share.spec.ts` (sales board) | at 1920 all six columns fit | every column at least 244 (part 3: 256), six fit at 1920 | 3, 4 |
| `slate.spec.ts` (board) | at 1920 all eight columns inside the viewport, no sideways scroll | at 1920, 1440, 1280 every column at least 256; the board scrolls sideways, the page does not | 3 (option A) |
| `slate.spec.ts` (conflict) | the drag at the default viewport | at 1920 (Financing's middle is off screen at 1280 with the 280 shell) | 4 |
| `slate.spec.ts` | — | new: at 1280 a card reaches an off-screen column by the Move menu and the keyboard | 4 rulings |
| `support.ts` `expectCardFits` | the budget on its own line right-aligned to the link's content edge | to the inset strip's inner edge | 3 |
| `slate-filters.spec.ts` | the list's bar has Stage between People and More filters | the list's bar is the Board's; Stage is in the More panel on the list | 4 rulings |
| `people.spec.ts` (unit) | "More filters · 3", Stage in the bar, 3 selects in the panel | "More filters · 4", no Stage in the bar, Stage among 4 selects in the panel | 4 rulings |
| `tokens.spec.ts` | prototype values (`#0b0d12`…; `--text3 #8a919e`, `--red-text #de706c`) | the design system's dark values; AA pairs incl. the accent on the active nav fill; no size below 10.5 px; the 4 px scale; each status tone at AA on its tint | 2, 4 |
| `status.spec.ts`, `PmButton.spec.ts`, `ProjectCard.spec.ts` (unit) | — | new | 2–4 |

## 5. Gate board

Gate board **19 of 19 at `3fba58d`** on a clean tree, in both language orders (verbatim in
`CH-001-gate-board.txt` and `CH-001-gate-board-swapped.txt`; full logs `.gate-board/2026-11-25T10-41-16Z`
and `.gate-board/2026-11-25T11-15-17Z`):

| | Normal order (desktop EN, phone ES) | Swapped (`PRODMEE_E2E_SWAP_LOCALES=1`) |
|---|---|---|
| API (Pest) | 1122 passed (7965 assertions) | 1122 passed (7965 assertions) |
| Larastan, Pint, composer audit | pass | pass |
| web typecheck, lint, format, i18n, audit | pass | pass |
| web unit (Vitest) | 343 passed (70 files) | 343 passed (70 files) |
| contract | pass | pass |
| e2e, production build | 53 passed, 11 skipped (15.5 min) | 53 passed, 11 skipped (15.4 min) |
| e2e, dev server | 53 passed, 11 skipped (15.0 min) | 53 passed, 11 skipped (15.0 min) |
| web smoke, image build, image smoke, actionlint | pass | pass |

The skipped tests are the desktop- or phone-only ones (`test.skip` by project), as before. A first
board at `e4cf5fa` was stopped at its e2e gate (§7, item 7).

## 6. Screenshots

`docs/reviews/CH-001-screenshots/part5/`: the owner's ten tabs, desktop EN (`desktop-en-96-project-tab-*.png`)
and phone ES (`phone-es-96-project-tab-*.png`); the Overview with its tab row for the member,
external, read partner and edit partner (`desktop-en-97-audience-*-overview.png`) and the owner's
header card (`desktop-en-97-audience-owner-header.png`). Compared with `docs/design/project-page.png`:
the same structure (action row, header card with the stage bar, the underline tabs, the two
columns, Details as label/value rows). Differences: no Auto-fill button (it stays on the Edit page,
§11), no tab counts (P3 = A), no Origin row (P4 = A), the full checklist instead of the per-phase
summary (P5 = A); the checklist, links and comments keep today's own section style (their titles in
the red mono label), where the reference titles them like the other cards.

## 7. Deviations and honest limits

1. **New translation keys** (a Mode A trigger the plan did not list): `slate.project.tabs.{label,
   overview, people, talent, distribution}` and `slate.project.stageBar`, EN and ES (Secciones del
   proyecto, Resumen, Personas y coproductoras, Talento, Distribución, Etapas). The other tab names
   reuse today's section titles. Labels only; no meaning changed.
2. **The plan said a tab keeps its content without a second load**; C1 asked for the reverse on
   reopening, so a reopened tab loads its sections again (text typed is kept).
3. **An open tab is not refreshed** by a Sícala confirm while it is open (only when opened again).
4. **The shell's bottom padding** where Sícala is on (the orb no longer covers a page's last
   control) applies to every page, not only the project page.
5. **Phone top bar, not from part 5:** on a project the owner can archive, the action row is wider
   than 375 px: measured, Archive spans x 259–360 and the bell 321–361, so Archive overlaps the bell.
   The page header and its actions are unchanged in part 5 (part 4's shell and the P2 walk's
   one-row rule F2). Recorded as TD-073; options in the report.
6. **Overview's check/links/comments** keep their own title style (Rule 0: restyling those
   sections is not in part 5's plan).
7. **Found by the first gate board at `e4cf5fa` (stopped, explained, fixed in the tests):** the new
   spec, then named `project-tabs.spec.ts`, ran before the specs that count the seeded member's
   notifications and the owner's projects: `slate-people.spec.ts` met two "added to project"
   notifications for the member, and `sales-share.spec.ts`'s showcase picker listed the new
   projects over its Save button. Renamed `slate-tabs.spec.ts` (runs after them; specs share
   seeded people, a trap already recorded). Its first test also opened a project before `/slate`
   had loaded, which surfaced TD-074 (below); the test now waits for the board.
8. **TD-074, not from part 5:** `authStore.loadMe()` removes the sign-in token on any answer but
   200, including a request the browser aborted because the page was left (status 0). An auth
   behaviour outside this chunk, so not changed without a ruling (CLAUDE.md §4).
9. Full-page screenshots stitch the sticky top bar into the middle of long pages; that is the
   screenshot, not the page.

## 8. Tech debt

- **TD-071** (light theme) and **TD-072** (global search): open, unchanged.
- **TD-035:** no unexplained failure in part 5. Every failing run is explained in this review: the
  tests that reached sections by scrolling (before they opened tabs), the tab row's width on phones,
  the orb over the invite button, the stale tab's address, two break-reverts, and one measuring spec
  of mine that picked the wrong company. Note added under TD-035.
- **TD-073 (new):** the phone top bar's actions overlap the bell on a project the person can archive.
- **TD-074 (new):** a sign-in check that does not finish (aborted, network error) signs the person out.
