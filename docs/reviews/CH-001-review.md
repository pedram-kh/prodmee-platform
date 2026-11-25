# CH-001 — The design system — Review (parts 0–5, and Pedram's look)

Status: **Proposed** · 2026-11-25 (Pedram's look, §9, added the same day) · branch `chunk/ch-001-design-system` from `39f085e` (`main`, phase 2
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
| Edit (`project-edit`) | ✓ | ✓ | — | — | ✓ | Action row (icon only on phones, §9.5) | `people` (M ✓, X —), `copro` (E ✓, R —), `tabs` |
| Share with client (`project-share`) | ✓ | ✓ | — | — | — | Action row | `share` |
| Archive / Restore | ✓ | — | — | — ¹ | — ¹ | Action row (Archive icon only on phones, §9.5) | `slate`, `tabs` |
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
| Checklist (`checklist`) | ✓ | ✓ | read | read | ✓ | Overview, right panel (§12); an accordion since Pedram's look (§9.5) | `slate`, `aud`, `tabs` |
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
the red mono label), where the reference titles them like the other cards. Pedram's look (§9)
changed both: the checklist is an accordion and the titles are H4.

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
  **Closed in Pedram's look (F3, `3604dc2`, Pedram: A).**
- **TD-074 (new):** a sign-in check that does not finish (aborted, network error) signs the person out.
  Open; its own change, CH-002, after CH-001 is pushed (Claude, 2026-11-25).
- **TD-075 (new, Pedram's look):** a tab that is open when Sícala changes its data shows the change
  only when it is opened again (§7 item 3, now a row). Trigger: user feedback or the next Sícala
  chunk.
- **TD-035:** in Pedram's look, the one failure on unchanged code is explained and fixed (§9.6).

## 9. Pedram's look (2026-11-25): findings and fixes

Claude's prompt "CH-001 — Pedram's look: findings and fixes" (Pedram's W1–W3, Claude's F1–F3).
PROD-DATA RISK: none (templates, CSS, tests); nothing written to the dev database. One commit per
item, then the tests:

| Item | Commit | What was built |
|---|---|---|
| W1 | `37101ea` | Every page fills the width (DESIGN-SYSTEM.md §5): the shell's content has no max-width. A form page (route meta `form`) keeps 1,120. The old `wide` meta is now the default and is removed. On Overview the main column grows and the right panel stays 360; its paragraphs keep a readable line (`--measure`, 72ch). |
| W2 | `517823e` | The tab row never draws a scrollbar. When the tabs fit, nothing; when cut (1280, phones) the row scrolls sideways and fades (`--tabs-fade`, 48) at each cut edge (`data-cut` start/end/both/none); the open tab is scrolled clear of the fade, so no label is cut without it. |
| W3 | `614a8db` | The checklist as an accordion (§12, approved shortening). Each phase a disclosure button (`aria-expanded`, `aria-controls`): its name, its count "1/5" (announced "1 of 5 done"), a chevron. The stage's phase open at first, the others closed. The choice kept while on the project (the Overview panel stays mounted; another project starts from its own stage); no storage. Ticking, permissions and the total unchanged. |
| F2 | `863892f` | The project page's section titles in the H4 style (15/20, 600, text-primary), as "Details" and "The concept"; counts as captions. |
| F1 | `0e87181` | Share with client is the page's one primary button; Archive stays the outlined danger button. Share shows on a live project only and Restore (primary) on an archived one only, so never two. |
| F3 | `3604dc2` | TD-073 (Pedram: A): on phones Edit and Archive icon-only, as Back and Share; names kept; an icon-only button's label is also its tooltip (PmButton, every icon-only button). TD-073 closed. |
| Tests | `9c87759` | `slate-tabs.spec.ts` "Pedram's look" (desktop at 1920 and 1280, phone) and the external's read-only accordion in the audiences test. |

### 9.1 W1: the pages and their width

Fill the width now (were capped at 1,120): home, a person's profile (`/people/:id`, `/team/:id`),
notifications, sign-ins, security, the project page, and the seven admin pages (companies, a
company, users, a user, usage, flags, activity). Already full width before: members, company
activity, the Projects list (the old `wide`), the Board and Sales (`fill`).
Keep their readable width (meta `form`, 1,120): my profile, notification settings, company
settings, the project Edit page (its form itself 760, as before), Sícala settings. Outside the
shell, unchanged: sign-in (360), accepting an invitation, the status page, the public share and
showcase pages (their own widths).

### 9.2 W3: stage → phase (eight stages, six phases)

Not one to one. Resolved in `web/src/doors/slate/checklistPhase.ts` (a unit test checks every
stage opens a phase that exists): a stage with a phase of its own name opens it (development,
financing, preproduction, production, postproduction); **idea → development** (no phase before
development; its items are the idea's next steps); **packaging → development** (packaging's item
`dev_pkg` is in development); **delivered → delivery**. The config has no stage→phase mapping;
this is the web's, display only.

### 9.3 F1: the one-primary audit (every page, as the owner, desktop; admin pages from source)

Measured with a temporary spec (visible `.pm-button--primary` outside dialogs; removed after):

| Page | Primary buttons |
|---|---|
| Members | Invite |
| My profile | Edit profile |
| Notification settings | Save |
| Company settings | Save settings |
| Board, Projects list | New project |
| Sales | New pitch |
| Project, every tab but Overview | Share with client |
| **Project, Overview** | **two:** Share with client and the comment form's Post |
| Project Edit | Save changes |
| Sícala settings | Save |
| Admin: companies, a company, a user | one each (from source) |
| **None:** home, notifications, company activity, sign-ins, security; admin users, usage, flags, activity | no primary button |

Not changed here: whether Overview's Post becomes secondary, and whether read pages need a primary,
are rulings (listed in the report).

### 9.4 F2: other section titles still in the old style (found, not changed)

Small red capitals elsewhere: the Members page headings (`members__heading`), Sícala's panel
sections (`sicala-panel__section`), Sícala settings sections (`sicala-settings__section`), my
profile's kicker (`my-profile__kicker`), the share dialog's labels (`share__label`), the client
one-pager (`OnePager.vue` `sheet__label`, the public page), the gallery. Neutral small capitals
(not red) also remain on company settings, profile sections, the notification panel and filters.
Listed for a ruling; restyling them is outside the project page.

### 9.5 Rule 0 audit, where it changed

| Item | Before | Now | Found by |
|---|---|---|---|
| Checklist items (27) | All visible in six phase columns, the whole list collapsible | In six phases, one open at first; every item one click away; the whole-list toggle replaced by the phases' (§12) | unit (27 boxes, default phase), `tabs` (all 27 visible after opening, keyboard, kept across tabs), `aud` (external opens, cannot tick) |
| Checklist total "x/27 · y%" (`checklist-progress`) | Red mono label row | Caption beside the H4 title | `slate`, unit |
| Phase counts | — | New, "1/5" per phase | unit, `tabs` |
| Links count | In the title "Links · 2" | Caption beside "Links" (`links-count`) | screenshots |
| People count | In the title "People · 2" | Caption beside "People" (`people-count`) | `people.spec` (changed) |
| Edit, Archive on phones | Words | Icon only, name and tooltip kept (§12) | `tabs` (phone) |

Nothing removed; every action, accessible name and data-test kept (new data-tests: `check-phase-*`,
`check-phase-toggle-*`, `links-count`, `people-count`).

### 9.6 Tests and break-reverts

Assertions changed: `people.spec.ts` "People · 2" → the title and `people-count` "2" (F2). No
geometry assertion changed; the look's are new. Break-reverts (`CH-001-look-break-reverts.md`,
verbatim):

| Revert | Fails at (verbatim) | Run |
|---|---|---|
| W1: `max-width: var(--content-w)` back on `.shell__content` | "1920: the content reaches the window's right edge" Expected > 1918, Received 1400 | `2026-11-25T18-15-33-911Z-dev` |
| W2: `scrollbar-width: thin` | "1920: the row hides its scrollbar" and "phone: the row hides its scrollbar", Expected "none", Received "thin" | `2026-11-25T18-20-05-600Z-dev` |
| W2: the end fade never set | "1280: Overview open, cut at the end" and "phone: cut at the end", Expected "end", Received "none" | `2026-11-25T18-20-29-865Z-dev` |
| W3: every phase open at first | "financing" aria-expanded Expected "false", Received "true" (desktop, phone); the audiences test's external toggle Expected "true", Received "false" (it closed an open phase) | `2026-11-25T18-20-57-253Z-dev` |
| F1: Share not primary | the action row's primary count Expected 1, Received 0 | `2026-11-25T18-17-26-275Z-dev` |
| F3: Archive with words on phones | "project-archive: icon only" Received "pm-button pm-button--danger pm-button--md" | `2026-11-25T18-18-03-773Z-dev` |

**Found by the break-reverts, fixed (`cc3bed5`):** my first W2-fade and W3 reverts did not apply (my
script's replacement changed nothing), so those two runs tested unchanged code; the W3 one failed "1280
Distribution: the open tab clear of the fade" (`2026-11-25T18-16-58-115Z-dev`), as had the first
W2 run (`2026-11-25T18-15-59-646Z-dev`). Cause: the check read `data-cut` once, between the row's
scroll and the scroll event that updates it, and applied an end fade the row no longer drew. The
check now polls and takes the fade from the scroll position; PmTabs re-measures right after
scrolling the open tab clear. The first W2 run also showed that in headless Chromium a scrollbar
overlays and takes no height, so the test now also asserts the row's `scrollbar-width: none`.
Then: the look test 3 times on each project, 10 passed; the three reverts run again (above).

### 9.7 Deviations

1. Translation keys: `slate.checklist.phaseDone` and `slate.people.heading` new; `slate.links.title`
   now "Links" (was "Links · {count}", used only by that title). EN and ES.
2. F2 went past the three named titles to every section title on the project page's tabs (People,
   Co-producing companies, Documents, Budget, Talent, Pre-production, Post-production, Delivery,
   Distribution): the same title kind on the same page.
3. The tooltip (F3) is PmButton's, so every icon-only button in the app now has one.
4. The checklist's whole-list collapse (a `<details>`) is gone: the phases open and close instead.
5. On a phone the header card's stage bar still cuts its last stage name without a fade; it is
   display only and scrolls inside itself (part 5); W2 is about the tab row. Named, not changed.

### 9.8 Gate board and screenshots

Gate board **19 of 19 at `cc3bed5`** on a clean tree, both orders (`CH-001-look-gate-board.txt`,
`CH-001-look-gate-board-swapped.txt`; full logs `.gate-board/2026-11-25T18-22-37Z` and
`.gate-board/2026-11-25T18-56-31Z`): API 1122 passed (7965 assertions); web unit 345 passed (70
files); e2e on the build and on the dev server each 55 passed, 11 skipped, in both orders.

Screenshots `docs/reviews/CH-001-screenshots/look/`: the ten tabs at 1920
(`desktop-en-98-look-1920-tab-*`) and at 1280 (`desktop-en-96-project-tab-*`), desktop EN; on the
phone, ES (`phone-es-96-project-tab-*`); the checklist as it opens and with one phase open
(`*-98-look-checklist-default`, `*-98-look-checklist-one-open`), desktop and phone; the phone's top
bar (`phone-es-98-look-phone-top-bar`). Full-page shots draw the fixed orb and the sticky sidebar
where they were on screen; that is the screenshot, not the page. At 1280 the Overview tab shows its
focus ring: the test used the keyboard on it just before.

## 10. Icon hover, final polish (2026-11-25)

Claude's prompt "CH-001 — Icon hover, final polish and push clearance". PROD-DATA RISK: none (web
only; no file under `api/`, no migration; nothing written to the dev database). Look and motion
only; Rule 0 holds: nothing removed, hidden, shortened, merged or moved, and no §12 row added.

| Item | Commit | What was built |
|---|---|---|
| 1–6 | `df8a474` | Icon hover and press (DESIGN-SYSTEM.md §8). An icon-only button's icon: hover `scale(1.1) translateY(-2px)`, press `scale(0.96)`, 150 ms ease, transform only, never when disabled (tokens `--icon-hover`, `--icon-press`). A sidebar item's icon: `scale(1.06)`, no lift (`--nav-icon-hover`). One rule each, in PmButton and NavMenu; no per-page CSS; tooltips unchanged; nothing moves under reduced motion. Shown in `/_gallery` ("Icon hover and press": six icon-only buttons and the sidebar menu). Unit test `iconMotion.spec.ts` (4 tests). |
| 7, 8 | `4d421fd` | The comment form's Post uses the new Soft variant (red tint, red label, 5.26:1); Share with client is Overview's one filled primary. DESIGN-SYSTEM.md §6: "At most one filled primary per page"; a page with no main action has none (left alone). |
| 9 | `263b82a` | The old red-capitals titles outside the project page take the H4 title (15/20, 600, text-primary): the Members headings, Sícala's panel sections, Sícala settings sections, My profile's kicker, the share dialog's labels, the client one-pager's labels (the public share pages). Text and order unchanged. |
| 10 | `85f1681` | The phone's stage bar draws no scrollbar and fades at its cut edge, as the tab row. The fade is now one composable (`edgeFade.ts`) and one global class (`.pm-edge-fade` in `base.css`), used by both. |
| 11 | `5f5a024` | The stage → phase mapping in DESIGN-SYSTEM.md §11 (Production checklist). |

### 10.1 Tests and break-reverts

New: `iconMotion.spec.ts`; in `slate-tabs.spec.ts` "Pedram's look", Post is Soft and the page has
one visible primary (desktop), and the phone's stage bar has no scrollbar, a fade, and `data-cut`
end → start when scrolled. No assertion changed. Break-reverts (`CH-001-polish-break-reverts.md`,
verbatim), each failing as expected:

| Revert | Failed |
|---|---|
| Icon-only hover rule removed (PmButton) | `iconMotion.spec.ts`: "a rule for .pm-button--icon-only:hover:not(:disabled) .pm-icon" (1 failed, 3 passed) |
| Post back to primary | `slate-tabs` desktop: expected `/pm-button--soft/`, received `pm-button--primary` (1 failed, 5 passed) |
| Stage bar without the fade class | `slate-tabs` phone: "the stage bar hides its scrollbar", expected `none`, received `auto` (1 failed, 5 passed) |

### 10.2 Deviations

1. Item 10 moved the tab row's fade out of PmTabs into `edgeFade.ts` and `.pm-edge-fade`, so the
   two bars share one rule; the tab row's behaviour and its tests are unchanged.
2. The gallery shows the real `NavMenu` for the sidebar hover, not a copy.
3. Item 9: the public pages' grey small-caps captions ("Shared by …", the card eyebrow) are not red
   titles and were left as they are. `PublicShowcasePage.vue` not restructured.
4. No gallery screenshot: no e2e spec opens `/_gallery`; it is live on 5180 for the look.

### 10.3 Gate board and screenshots

Gate board **19 of 19 at `5f5a024`** on a clean tree, both orders (`CH-001-polish-gate-board.txt`,
`CH-001-polish-gate-board-swapped.txt`; full logs `.gate-board/2026-11-25T20-16-32Z` and
`.gate-board/2026-11-25T20-50-17Z`): API 1122 passed (7965 assertions); web unit 349 passed (71
files); e2e on the build and on the dev server each 55 passed, 11 skipped, in both orders.

Screenshots `docs/reviews/CH-001-screenshots/polish/` (the full suite on the build, 192 shots, the
login shots dropped; run `web/test-results/runs/2026-11-25T21-23-37-240Z`, 55 passed, 11 skipped).
For this change: the restyled titles in `*-04-team`, `*-15-profile`, `*-24-sicala-empty`,
`*-28-sicala-settings`, `*-61-share-dialog`, `*-62-share-client`; Post as Soft in
`desktop-en-96-project-tab-overview` and `desktop-en-98-look-1920-tab-overview`; the phone's stage
bar in `phone-es-98-look-phone-stage-bar`.

### 10.4 Close

Pedram's last look on the walk environment at `961e9cc`; his "go" on 2026-11-25. Closed — approved;
push cleared. CI at the pushed commit and `main`'s fast-forward recorded in the next commit.

CI green at `788f301`, all five jobs: https://github.com/pedram-kh/prodmee-platform/actions/runs/45708323457 (e2e 21m28s, image 4m03s, api
3m45s, web 3m11s, contract 1m50s). `main` is fast-forwarded to the next commit ("CH-001: CI green
and close") after CI is green at it.
