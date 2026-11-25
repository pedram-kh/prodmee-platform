# Change log

One entry per chunk or change (template in `PROCESS.md` §10). Newest first.

---

### CH-001 — Design system: icon hover and final polish — Landed (CI pending at the pushed commit)
- Why: Claude's prompt "CH-001 — Icon hover, final polish and push clearance" (Pedram's icon hover;
  the CTO's last polish items). PROD-DATA RISK: none (web only; no file under `api/`, no
  migration). Look and motion only; Rule 0 holds, no §12 row added.
- Mode B. Stop-gate log: no translation key, schema, API field, route, permission or Sícala tool.
- What:
  - **Icon hover (`df8a474`):** icon-only buttons lift and grow on hover, press down; sidebar icons
    grow; transform only, 150 ms, none when disabled or under reduced motion (DESIGN-SYSTEM.md §8,
    `/_gallery`).
  - **One primary (`4d421fd`):** Post is the new Soft variant; "at most one filled primary per page"
    in §6.
  - **Titles (`263b82a`):** the old red-capitals titles outside the project page take the H4 title
    (Members, Sícala panel and settings, My profile, share dialog, the client one-pager).
  - **Stage bar (`85f1681`):** on phones no scrollbar and an edge fade, as the tab row (one shared
    `edgeFade.ts` and `.pm-edge-fade`).
  - **§11 (`5f5a024`):** the stage → phase mapping written down.
  - Board 19 of 19 at `5f5a024`, both orders (`CH-001-polish-gate-board*.txt`).
- Assertions changed: none; new ones only (`iconMotion.spec.ts`; `slate-tabs.spec.ts` Post Soft,
  one primary, the phone's stage bar).
- Tech debt: none new.
- Review: `CH-001-review.md` §10. Break-reverts: `CH-001-polish-break-reverts.md`. Screenshots:
  `docs/reviews/CH-001-screenshots/polish/`.
- Closed — Pedram's last look done; push cleared by Pedram ("go", 2026-11-25). All CH-001 parts land
  together on `main` (fast-forward after CI is green).

### CH-001 — Design system: Pedram's look (findings W1–W3, F1–F3) — Landed (CI pending at the pushed commit)
- Why: Pedram looked at part 5 (2026-11-25); Claude's prompt "CH-001 — Pedram's look: findings and
  fixes" adds the CTO's own findings from the screenshots. PROD-DATA RISK: none (templates, CSS,
  tests). Rule 0: nothing removed; every action, accessible name and data-test kept; two moves added
  to DESIGN-SYSTEM.md §12 (the checklist accordion, the phone's icon-only Edit and Archive).
- Mode B. Stop-gate log: new translation keys (`slate.checklist.phaseDone`, `slate.people.heading`)
  and one value changed (`slate.links.title`, "Links · {count}" → "Links", the count now a caption);
  labels only. No schema, API field, route, permission or Sícala tool.
- What:
  - **W1 (`37101ea`):** every page fills the width; form pages (route meta `form`) keep 1,120; the
    `wide` meta removed (now the default); Overview's paragraphs capped at 72ch.
  - **W2 (`517823e`):** the tab row draws no scrollbar; when cut it fades at the cut edge (`data-cut`)
    and keeps the open tab clear of the fade.
  - **W3 (`614a8db`):** the checklist as an accordion; the stage's phase open at first (idea and
    packaging → development, delivered → delivery); the choice kept across tabs; no storage.
  - **F2 (`863892f`):** the project page's section titles in the H4 style, counts as captions.
  - **F1 (`0e87181`):** Share with client is the one primary button.
  - **F3 (`3604dc2`, TD-073, Pedram: A):** Edit and Archive icon-only on phones; an icon-only
    button's label is also its tooltip.
  - **Tests (`9c87759`, `cc3bed5`):** `slate-tabs.spec.ts` "Pedram's look" (desktop at 1920 and
    1280, phone) and the external's read-only accordion in the audiences test; `cc3bed5` made the
    fade check settle (one failure on unchanged code, explained; TD-035 note) and asserts the row's
    `scrollbar-width: none`.
  - Board 19 of 19 at `cc3bed5`, both orders (`CH-001-look-gate-board*.txt`).
- Assertions changed: `people.spec.ts` "People · 2" → the title and `people-count` "2" (F2).
  Geometry: none changed; new ones only.
- Tech debt: TD-073 closed; TD-075 (an open tab Sícala changed); TD-074 routed to CH-002; TD-035
  note.
- Review: `CH-001-review.md` §9. Break-reverts: `CH-001-look-break-reverts.md`. Screenshots:
  `docs/reviews/CH-001-screenshots/look/`.

### CH-001 — Design system, part 5: the project page with tabs — Landed (CI pending at the pushed commit)
- Why: the project page was one long column; Pedram approved the page with tabs (DESIGN-SYSTEM.md
  §11, `docs/design/project-page.png`). Plan `CH-001-part5-plan.md`, cleared 2026-11-25 (P1–P7 = A,
  conditions C1–C5). Rule 0: nothing removed, hidden, shortened or merged; the moves are §12's.
- Mode B. Stop-gate log: one Mode A trigger hit and recorded as a deviation: new translation keys
  (`slate.project.tabs.{label, overview, people, talent, distribution}`, `slate.project.stageBar`),
  labels only. No schema, API field, route, permission or Sícala tool.
- What:
  - **Step 1 (`fbcd43b`):** ten tabs, each shown by today's flags; the open tab is `?tab=` on the
    existing route, replaced (P6 = A); panels mount when first opened and stay mounted (C2); a tab
    opened again reloads its sections and the project quietly (C1).
  - **Step 2 (`32f85fa`):** the header card (cover, format and genre, title, stage pill, archived
    pill, co-production line) and the eight-stage bar, display only (P2 = A); the notices above it
    (P1 = A); Overview in two columns: the story, internal notes and comments (P7 = A) in the main
    column; Details (no Origin, P4 = A), the full checklist (P5 = A) and the links in the 360 panel.
    Found on the way: the tab row widened phone pages; the orb covered a short page's last button
    (the shell's content now scrolls its end clear of the orb); the links form wraps.
  - **Step 3 (`59679d4`):** Sícala's Open button opens the section's tab (`shortlist` → Talent) and
    focuses it (C3).
  - **Step 4 (`83e2373`, `e4cf5fa`, `3fba58d`):** `slate-tabs.spec.ts` (the address, the keyboard, axe on every
    tab, C1, C2, each of the five audiences); a hidden tab is dropped from the address; the tab's
    focus ring drawn inside the tab. The first board run at `e4cf5fa` was stopped: the spec, then
    `project-tabs.spec.ts`, ran before specs that count seeded state; renamed (`3fba58d`). It also
    surfaced TD-074 (an aborted sign-in check signs out; not changed, a ruling is asked).
- Assertions changed: `slate.spec.ts` the title in `project-header` (was `one-pager`);
  `slate-sicala-tools.spec.ts` the Open button lands on `?tab=budget` with the tab focused (was the
  plain address). Tests that reached a section by scrolling open its tab first (30 openings in six
  specs, listed in the review); the audiences test also checks hidden tabs are absent.
- Translation diffs: the six keys above (EN, ES). API-shape diffs: none.
- Tech debt: TD-073 (phone top bar: Archive over the bell), TD-074 (an unfinished sign-in check
  signs out); TD-035 note (part 5's failures, all explained).
- Board: 19 of 19 at `3fba58d`, both language orders (`CH-001-gate-board.txt`, `-swapped.txt`).
- Review: `CH-001-review.md` (parts 0–5). Screenshots: `docs/reviews/CH-001-screenshots/part5/`.

---

### CH-001 — Design system, part 4: components and shell — Landed (CI pending at the pushed commit)
- Why: every shared component and the app's frame in the design system's look (Pedram accepted part
  3, 2026-11-24). Rule 0: nothing a screen shows is removed, hidden, shortened, merged or moved.
- Mode B, visual only. Stop-gate log: the Mode A triggers were checked before each item; none was hit
  (no schema, API, route, permission, Sícala tool or translation key; `Tab.count` is an optional field
  of a component's own type, unused yet).
- What:
  - **Item 0 (`640ca49`):** Sales columns at least 248 (then 244, item 2), Inter "+N", the applied
    style on the Sales filters; and a part 3 regression fixed: the column body's negative side margin
    pushed the last column 4px past the board.
  - **1a (`59e1f29`) controls:** canvas fill, 1px border, radius 8, focus on accent-text with the
    2px ring; labels in Caption strong; errors with an icon; checkbox 18 (radius 4, a white check on
    the accent); switch 32 by 18.
  - **1b (`391fb25`) status:** `status.ts`, the ONE table (each status the app shows, its tone and
    label); `PmBadge` draws a status as a pill (dot, word, 15 % tint) and anything else as a chip;
    Sícala's own marks use the ai tone. `status.spec.ts`; tokens.spec.ts checks every tone at AA on
    its tint.
  - **1c (`2ba0686`) surfaces, 1d (`169e565`) overlays, 1e (`a1ffd03`) tabs, table and page header,
    1f (`e037923`) text and the gallery.**
  - **Item 2 (`1033181`) the shell:** sidebar 280, nav items 44, top bar 65 on its own fill, content
    padding 32, Team and Activity full width; Sícala's panel and proposal card; the centred pages.
- Assertions changed (where the prompt changes the design): `sales-share.spec.ts` every column at
  least 244 and six fit at 1920 (part 3: at least 256); `slate.spec.ts` the conflict test drags at
  1920 (at 1280 the Financing column's middle is now off screen).
- Rulings (CH-001 part 4): the Projects list's Stage filter moves under "More filters" (Pedram: A, his
  P2-05 rule; DESIGN-SYSTEM.md §12), so its bar fits one line at 1280 px in both languages
  (`slate-filters.spec.ts`: the list's bar is the Board's; the More panel holds Stage on the list;
  `people.spec.ts`: "More filters · 4"). The accent is not a status tone: pitch In review info,
  Negotiation warning; a user's Disabled neutral (`status.spec.ts`). New test: at 1280 px a card
  reaches an off-screen column by the Move menu and by the keyboard (`slate.spec.ts`). The
  ERR_NETWORK_CHANGED run recorded under TD-035. The gallery's numbered labels show sample values.
  Accepted: the conflict drag at 1920, Sales columns 244, avatars 32, the toast's position, no drop
  area.
- Translation and API-shape diffs: none.

---

### CH-001 — Design system, part 3: the board — Landed (CI pending at the pushed commit)
- Why: the board and the Sales pipeline in the design system's look (Pedram approved the mockup,
  `docs/design/board.png`, and chose option A for the column width, 2026-11-24). Rule 0: nothing a
  screen shows is removed, hidden, shortened, merged or moved.
- Mode B, visual only. Stop-gate log: before each item the Mode A triggers were checked; none was hit
  (no schema, API, route, permission, Sícala tool or translation key).
- What:
  - **Item 0:** done in `c44fc30` (button and control heights from the control tokens, TD-006's
    picomatch exception removed, the document corrected to the app).
  - **Item 1 (`44755a8`), the project card:** the system's card with a 2px accent line; the cover
    flush to the card's edges (its fade, walk fix W2, kept); a label row (accent dot, format and genre
    in the accent, Coprod as a neutral chip, the ⋯ button round 28px on accent-subtle); the owner
    company; the title 15/20 600; the hook; an inset strip with the people and the budget; the
    progress. `ProjectCard.spec.ts`: every field of today's card, in today's order.
  - **Item 2 (`419ea7c`), the columns (option A):** at least 256px, growing (gap 20); sideways
    scrolling inside the board, never the page; no box around a column; the stage as a pill (its
    tone at 15 %, AA checked); the empty placeholder dashed; phone columns 256.
  - **Item 3 (`ee844cd`), the filter row:** the applied-chip style; the search at most 360 wide;
    "N shown" at the far right in Inter. The Spanish row at 1280 px had stopped fitting one line
    since part 2 (14px text, 8px gaps): the selects take the buttons' text size, People and More
    filters the selects' side padding, the search's minimum is 152 so its hint stays whole.
  - **Item 4 (`98de87a`), the Sales board:** the same column rule and style; each pitch in the card
    frame, every field in today's order.
- Geometry assertions changed (where the prompt changes the design): `support.ts` the budget on its
  own line right-aligned to the inset strip (was the link's edge); `slate.spec.ts` at 1920, 1440 and
  1280 every column at least 256, the board scrolls sideways, the page does not (was: at 1920 all
  eight inside, no sideways scroll); `sales-share.spec.ts` every column at least 256 (was: at 1920
  all six fit).
- Translation and API-shape diffs: none.
- Screenshots: `docs/reviews/CH-001-screenshots/` (the board at 1440 and 1920, desktop EN; the board
  on phone ES; the Sales pipeline).

---

### CH-001 — Design system, part 1 — Landed (CI pending at the pushed commit)
- Why: Pedram adopted a design system for every screen (2026-11-24): dark, flat, one red accent,
  Inter, the 4px scale. Part 1 is the document and the token values; components, the shell, the
  board card and the project page's tabs come in later parts, each after Pedram has looked.
- Mode B (PROCESS.md §3), visual only. Stop-gate log: before each item the Mode A triggers were
  checked; none was hit (no schema, API, route, permission, Sícala tool or translation key). 0c would
  have been a dependency change and was not made.
- What:
  - **Part 0 (`a465807`):** TD-070 closed (both language orders pass); `main` = `39f085e` written
    where it was still "pending"; 05-SECURITY's last "Staging chunk"; 00-MASTER-ARCHITECTURE §9
    Sícala as built in phase 2; foundation docs re-dated at the phase 2 close.
  - **Part 1 (`7f6155e`):** `docs/DESIGN-SYSTEM.md` (one fact corrected: the font families),
    `docs/design/` (the two reference screens), CLAUDE.md §1, KB-INDEX, 02-CONVENTIONS.
  - **Part 2 (this):** `tokens.css` takes the document's dark values under the existing names (the
    "Token map", DESIGN-SYSTEM.md §14); new tokens `--bg-topbar`, `--status-neutral`,
    `--status-neutral-glow`, `--r-xl`, `--fs-h1`, `--fs-display`, `--ls-chip`; `tokens.spec.ts`
    checks the new values, AA for every text pair (with white on the accent and the accent as text
    on the active nav fill), no size below 10.5px, spacing on the 4px scale. TD-071 (the light
    theme).
- Translation and API-shape diffs: none.
- **Part 2 rulings (this commit's follow-up):** the new values made every medium button 42.9 px and
  one-line inputs and selects 46 px (padding plus the label's line past the 40 px minimum), so
  `sales-share.spec.ts` "Clear the same height" failed by 2.89 px. Fixed in the component, the test
  unchanged: `PmButton` and the one-line controls (`control.css`) take their height from the control
  tokens (40; small 32, `--control-h-sm` 30 → 32) with no vertical padding; icon-only buttons stay
  square; every control in the filter rows measured 40.0 px. TD-006: the picomatch exception removed
  (GitHub withdrew GHSA-fc5q-39xc-vjpf on 2026-11-18). DESIGN-SYSTEM.md v1.1, corrected to the app
  (Rule 0): the sidebar head keeps the company's logo or name; Auto-fill stays on the Edit page; the
  shared-project panel on the People and partners tab (an approved move); phone navigation stays a
  drawer; the top bar keeps today's content (no search, TD-072; no theme toggle, TD-071); one
  breakpoint, 760 px.
- Screenshots: `docs/reviews/CH-001-screenshots/` (board, project page, Projects list, Team, Sales,
  the Sícala panel; desktop EN and phone ES).
- Built on `39f085e` (`main`, phase 2 closed).

---

### P2-06 — Sícala's Slate tools and whole-document reading — Landed
- Why: Sícala proposes the changes people ask for on Slate (each a card they confirm), reads whole
  PDFs as text when it can, says what reading costs, and transcribes scans on request.
- What:
  - **`Tool::authorize()`** before the card and again at confirm (D-C1); the card stored with the
    run (`summary`, Pedram's ruling on C6); the stream's `tool.status.link` for `open_page`.
  - **Seventeen write tools** through the routes' own rules, policies and actions: project fields,
    stage, checklist, comment, link, people (several projects in one card), a chat file filed,
    a cover from a PDF page, buyer, pitch and its status, budget line, talent (an AI suggestion at
    Potential, C8), talent status, distribution contact; plus `open_page` (TD-047 closed).
    Partners with edit write through S7; never pitches, buyers, budget or distribution.
  - **PDF reading in the worker** with poppler-utils (D-C4's limits: argument list, empty
    environment, timeout, memory and output caps): pages, whole text, scanned and mixed (C7).
  - **Text routes and caps** (400k/500k characters), the cost note before a message and before
    auto-fill (TD-061 closed); **transcription** of scans in 12-page batches, checked against the
    cap and recorded as usage with `document_id`.
  - **Files in the chat** (`sicala_attachment`, `sicala_conversation_files`): the paperclip, only
    the sender sees them, pruned after 30 days unless filed.
  - **A cover from a PDF page**: thumbnails and the cover editor's picker.
  - tenancy v2.7; 05-SECURITY (poppler); TD-067.
- Touched: `api/app/Domain/Sicala` (core, chat files, transcriptions), `Slate/Sicala/Tools`,
  `Platform/Documents` (poppler), `Slate` (cover from a page, sales, budget, shortlist helpers);
  `web/src/doors/slate`, Sícala panel, settings, i18n; Dockerfile and CI (poppler-utils),
  `smoke-image.sh`; e2e `slate-sicala-tools.spec.ts`; fixtures `long-script.pdf`, `scanned.pdf`,
  `protected.pdf`.
  Migrations: `2026_11_20_100001`–`100003` (structure only) · Flag: none · Package: poppler-utils
  (system, image and CI).
- Walk: walk 1 (2026-11-24) passed except F1; walk 1 fixes `773778b` (F1 chat file ids in every
  turn's context, F2 card row order, F3, F4 short search hint, F5 suggestions never a card, C8).
  F1 re-check passed. Live-ai run 1: 12 passed, 2 failed (auto-fill, DC-3); diagnosed without a key
  in `7a88ba1` (the two tests now explain themselves; TD-069). Run 2 (the two): L1 the deck's text
  ran off the page, L2 not the script's project (test faults), L3 the files list read as what Sícala
  can read (`filesToFile`), L4 no scan badge or Transcribe on decks (Pedram's ruling); fixed in
  `f7998c5`. The whole live-ai group at `2b08634`: 14 passed (117 assertions), 38.5 s (Pedram,
  2026-11-24; 35 calls, US$0.00724 on Haiku 5.5); TD-069 closed. Closed — approved; push cleared by Claude; CI green at `fd2664a`
  (https://github.com/pedram-kh/prodmee-platform/actions/runs/45363735354); `main` fast-forwarded to
  the close commit after CI is green at it (TD-008).
- Review: `P2-06-review.md`. Gate board 19 of 19 at `f7998c5`; break-reverts 18 (C1–C18, all fail).
- Built on `74fd541` (`main`, fast-forwarded after CI was green at it: https://github.com/pedram-kh/prodmee-platform/actions/runs/44662904023).

---

### P2-05 — A project's depth: budget, shortlist, pre-production, production, video, notify — Landed
- Why: a project carries its production work in one place: money, talent, pre-production,
  production documents, screeners and the people to notify, each seen only by the audience it is
  for.
- What:
  - **Budget plan:** departments and lines (budgeted, spent) in any of nine currencies, minor units
    summed by the server; standard departments; linked pre-production costs. Partners read it.
  - **Talent shortlist** by category with a status menu; partners with edit add through S7.
  - **Pre-production:** four lists with costs (an external sees no costs; a partner never sets one,
    C4) and four document folders (contracts hidden from externals).
  - **Production documents:** dailies (dated) and shooting plans (one current, pinned or newest);
    removal by owners and admins.
  - **Post and delivery:** viewing links, documents and MP4/MOV screeners up to 5 GB uploaded in
    parts and played for the company and partners (15-minute URLs, access checked again).
  - **Distribution list and notify:** a draft in the person's own mail program, BCC; nothing sent.
  - **Storage quota** per company (TD-059 closed): checked before any upload is signed; settings
    card; the console sets it.
  - tenancy v2.6, pii-map v2.1, 03-DATA-MODEL v2.1, 05-SECURITY v1.8; TD-027 extended, TD-063, TD-064.
- Touched: `api/app/Domain/Slate` (budget, shortlist, pre-production, media, distribution,
  documents' sections and pinning), `Platform` (multipart video, storage quota, prune, CORS),
  `Tenancy` (currency exponent, quota setting), `Admin`; `web/src/doors/slate`, settings, admin,
  i18n; CSP and `smoke-web.sh`; e2e `slate-depth.spec.ts`, `web/scripts/make-sample-video.mjs`.
  Migrations: `2026_11_19_100001`–`100005` (structure only) · Flag: none · Package: none.
- Walk: passed (Pedram, 2026-11-20). Walk fixes `44d4df4`: the filter bars on one line with a
  More filters menu (F1), compact shortlist rows (F2), document visibility an allowlist per audience
  (R1), CI's e2e limit 30 minutes and its system packages cached (R3).
- Review: `P2-05-review.md`: closed — approved by Claude at `a31627d`; CI green at `f11bd47`
  (https://github.com/pedram-kh/prodmee-platform/actions/runs/44660801255); `main` fast-forwarded to the close commit after CI
  is green at it (TD-008). Gate board 19 of 19 at `44d4df4`;
  break-reverts 15 + 3 (R1a, R1b, B12c re-run, all fail).
- Built on `baf1a18` (`main`, fast-forwarded after CI attempt 2 was green: https://github.com/pedram-kh/prodmee-platform/actions/runs/44431018142).

---

### P2-04 — Sales, share links, showcases — Landed
- Why: a company sells its slate (pitches to buyers) and shows projects to clients outside the
  platform, safely, with no account and nothing internal exposed.
- What:
  - **Sales** in the Slate door: Pipeline (six statuses; drag, keyboard, menu; searchable filters),
    Buyers, Showcases. Owners and admins see every pitch, a member those of their projects;
    externals and partners nothing (QA2, QA3, D-A6).
  - **Share with client:** one live link per project; documents off until turned on (C1); expiry;
    copy, preview, new link, stop; a view count and the last time only (QA8).
  - **Showcases:** several projects behind one link, in the order chosen.
  - **Public pages** `/share/<token>`, `/s/<token>`, `/s/<token>/<project>`: read inside the owner
    company, read-only (setter S8), through an explicit allowlist (D-A1); 60 requests a minute, 20
    misses per 10 minutes; `no-store`, `noindex`; one "no longer available" page (D-A4); no person
    token or `X-Company` sent (C3).
  - "Client-visible" and "Internal" badges on document sections (QA5).
  - Design system: `PmCombobox` (searchable single and multi-select), `PmTabs` `fill` and
    `#actions`, `PmDialog` `busy`, `FilterBar`. `i18n:check` also fails on keys the code uses that
    the locales lack.
  - TD-062 re-pointed (DA-T15).
- Touched: `api/app/Domain/Slate` (buyers, pitches, share links, showcases, `PublicPages`, public
  resources and controller), `Support/Tenancy` (setter S8), `Tenancy` (`Companies::branding`);
  `web/src/doors/slate`, `web/src/public`, `web/src/shared/design-system`, i18n,
  `web/scripts/i18n-check.ts`; e2e `sales-share.spec.ts`; docs (tenancy X6a, X6b, S8; pii-map;
  03-DATA-MODEL; 05-SECURITY C3; PROCESS v1.3 and CLAUDE.md, the "before a walk" rule).
  Migrations: `2026_11_18_100001`–`100005` (five new tables, structure only) · Flag: none ·
  Package: none.
- Review: `P2-04-review.md`. Board 19 of 19 at `79bbe6f`; break-reverts BR1–BR18.
- Walk (Pedram, `6880ed1`, 2026-11-18, desktop EN): S1–S10, L1–L17, W1–W7 passed. Walk fixes
  F1–F8 (`d35a5be`): board 18 of 19 (an e2e STOP); break-reverts BW1–BW10.
- Re-walk (Pedram, `b8ffe1a`, 2026-11-19): steps 1–12 passed, desktop EN and phone ES. Re-walk
  fixes `85341db`: G1 (add button on the tab row), the STOP proved (Create pressed before the
  format list arrived; the dialog now waits), R1 (no project id on the share page), R2 and R3
  (tests). Board 19 of 19; break-reverts BX1–BX8.
- Approved by Claude at `17c4f67`; push cleared, Pedram's go.
- CI green at `f2feacb` (https://github.com/pedram-kh/prodmee-platform/actions/runs/44429599709). At `baf1a18` the first attempt was cancelled (the e2e job's 15-minute limit, after an 8.5-minute package install); attempt 2 green (https://github.com/pedram-kh/prodmee-platform/actions/runs/44431018142); `main` fast-forwarded to `baf1a18` (TD-008).

---

### P2-03 — Documents, cover, auto-fill, Sícala attachments — Landed
- Why: a project's pitch deck, scripts, bible, budget and files live with it; Sícala and auto-fill
  read them; each audience sees only what it may, and documents served as uploaded are safe
  without a virus scanner until the Staging phase.
- What:
  - **Documents** in five collections: upload (presigned POST), rename, move up and down, remove
    (soft, 30 days); open (PDF and images) or download through 60-second links on demand.
  - **Content checks:** a type allowlist per collection; first bytes at confirm; structure in the
    worker (PDF trailer; ZIP directory read in plain PHP with C7's refusals; no macros or encryption);
    the checked type and disposition forced.
  - **Audiences:** externals never see budget documents (list, link, Sícala); partners see all;
    a partner with edit uploads through setter S7 and removes only its own.
  - **Cover** through the image path (card 640 × 280, hero within 1,600 × 900) on the card and the
    one-pager.
  - **Auto-fill**: a queued job on the new `ai` queue reads up to three documents and suggests the
    empty fields, validated; internal people only; counted in the cap.
  - **Sícala reads documents**: references stored, blocks built and access checked at every turn;
    C1's budgets; C2's order; the `documents.not_sent` event; a partner's turn in the partner's cap.
  - Activity: six events, both logs for a partner. TD-028 re-pointed to the Staging phase; TD-048
    and TD-050 closed; TD-059.
- Touched: `api/app/Domain/Platform` (Documents, upload pipeline, Files, activity events), `Slate` (documents,
  cover, auto-fill, policy, resources), `Sicala` (Attachments, DocumentBlocks, OneShot, TurnRunner,
  SystemPrompt); config `files`, `slate`, `sicala`, `queue`, `horizon`;
  `contracts/sicala-stream-events.json`; `web/src/doors/slate`, `web/src/shared/sicala`, i18n; e2e
  `slate-documents.spec.ts`; docs (tenancy v2.3, pii-map v1.9, 03-DATA-MODEL v1.8, MIGRATION-PLAN
  v1.4, 05-SECURITY v1.5). Migrations: `2026_11_16_100001`–`100003` (structure only) · Flag: none ·
  Package: none · Horizon: a new `ai` supervisor.
- Review: `P2-03-review.md` (draft). Gate board 19 of 19 at `e71a4de`; break-reverts 21, 20 failed
  at first, BR7 survived (a second layer refused) and fails after `e71a4de`'s test change.
- Walk (Pedram, `3ff68af`, 2026-11-17): D1–D14, C1–C4, A1, A3, S1–S3, S5–S8, phone, Spanish passed.
- Rulings R1 (Word, PowerPoint and Excel read as text), R2 (live-ai not run; the walk is the
  evidence), R3 (paperclip in P2-06).
- Walk fixes `344a40e`:
  - W1 `OfficeText` (plain PHP, limits, no DTD);
  - W2 the cover fades;
  - W3 toasts pause for a mouse hover only, and sit above the phone's Sícala composer;
  - W4 formatted Sícala replies (escape first; TD-057 closed).
- W5 reported (TD-060).
- Gate board 19 of 19 at `344a40e`; break-reverts 15 of 15.
- Re-walk (Pedram, `d58798a`): RW2–RW10 passed. Re-walk fixes `87c97ef`:
  - X1 the "Suggested by Sícala" look;
  - X2 what auto-fill read and why the rest was not;
  - X3 no repeated text;
  - X4 long text cut at 200,000 characters, 400,000 a turn;
  - X5 120 PDF pages.
- Break-reverts 12 of 12.
- The board at `87c97ef` was red, 18 of 19: npm audit, GHSA-fc5q-39xc-vjpf (picomatch, high, no
  fix published). Ruling A with conditions: a listed exception until 2026-12-01 with
  `npm run audit:check` in the board and CI (`320d656`, TD-006). Board 19 of 19 at `320d656`.
- Q-W5: wait for Staging (TD-060). Push held for Claude's clearance and Pedram's go.
- Second re-walk (Pedram, `52dfb1b`, 2026-11-18): RX1–RX7 passed. TD-061 added.
- CI red at `4df9f1b` (https://github.com/pedram-kh/prodmee-platform/actions/runs/44198773957): a product race. With no company stored, a page's requests went out
  before the company was chosen.
- Fixed in `ebed584` (the guard chooses the company first) and `78a6912` (a session end forgets the
  company store). TD-062 added.
- CI green at `24a0275` (https://github.com/pedram-kh/prodmee-platform/actions/runs/44210208825); `main` fast-forwarded (TD-008).

---

### P2-02 half 2 — Co-productions — Landed
- Why: a company co-produces a project with another company, the owner keeping control, without
  either seeing the other's rows beyond that one project.
- What:
  - **Partner code** (owners and admins) and **invitations** by code, read or edit; an unknown code
    creates nothing (10 attempts an hour); a pending invitation shows only C9's fields and never
    names the company until accepted (P6).
  - **Accept, decline, leave** by the partner's owners and admins; **change access, remove** by the
    owner's. Archiving keeps the partnership read-only (C5); a suspended owner's projects leave the
    partner (C8).
  - **The partner's board and project:** "Coprod" and the owner's name; read partners see creative
    fields, budget and people; edit partners also write (fields, checklist, links, stage,
    comments), each write through setter S7 with the grant re-read (C2); never notes, origin or
    emails. The partner puts its own members on a shared project (P16 = B).
  - **Logs:** partnership events in both companies' logs; a partner's write in the owner's log with
    `as_company_id` and in the partner's own (P13 = B, walk G2; X5f).
  - **Walk fixes:** People grouped by company (G1); the new card (G3); notifications open in the
    recipient's company (G4); `apiFetch` never rejects (the unhandled-error warnings).
  - **Review fixes:** R5 a 2xx with an unreadable body is a failure; R6 `as_company_id` only inside
    S7; R7 an external opening the board's address is sent to Projects.
  - TD-053 closed (the co-production filter); TD-058 recorded.
- Touched: `api/app/Domain/Slate` (PartnerAccess, PartnerWrite, partnerships, partner people,
  policy, resources, tools), Tenancy (`CurrentCompany::asPartner`, partner codes, activity),
  Platform (activity, notification types); `web/src/doors/slate`, `web/src/api/http.ts`,
  notifications, activity, i18n; e2e `slate-coproduction.spec.ts`; docs. Migrations:
  `create_company_partner_codes_table`, `create_project_companies_table`,
  `create_partner_project_members_table` (structure only) · Flag: none · Package: none
- Decisions recorded (Pedram, 2026-11-16): P13 changed to B (both logs); **live-ai ruling**:
  automated Sícala tests keep the recorded replies, a chunk's real-API evidence is Pedram's walk
  (a Sícala step for each tool the chunk changes, on his dev server against the real service), and
  the live-ai group is run by Pedram only when Sícala's core changes (streaming, proposals, usage
  recording), as the kickoff says (`PROCESS.md` §3, `07-TESTING.md`).
- Walk (Pedram, `d9941d4`): H1–H24 passed; G1–G4 fixed in `606cfc9`; re-walk passed; H25 walked
  2026-11-16, passed. Live AI: H24 against the real service, passed; the live-ai group not run for
  half 2, by the ruling.
- PROD-DATA RISK: NONE — no environment exists; three new empty tables; no migration writes a row
- Deploy obligation: none
- Review: approved with conditions by Claude at `2327a18`; review fixes `f385183`; closed —
  approved. Push cleared by Claude at `4104000`, Pedram's go
- Commits: `8f78765`, `49be30d` (addendum, rulings), `7708e13` … `4c460b4` (S7–S13), `821f117`,
  `d9941d4` (review draft), `606cfc9`, `2327a18` (walk fixes), `f385183` (review fixes), `P2-02:
  half 2 review and close` (`4104000`, docs), `10b7eb7` (CI fix: the card's row wraps; the geometry
  check with a wider font), `ae074db` (docs), `P2-02: CI run recorded and close` (docs) · Gate board:
  19 of 19 exit 0 at `f385183` and at `10b7eb7` · CI: **red** at `4104000` (the card check at
  1440 px, the runner's fonts), https://github.com/pedram-kh/prodmee-platform/actions/runs/43783482686; **green** at `ae074db`, https://github.com/pedram-kh/prodmee-platform/actions/runs/43785948088

### P2-02 half 1 — Project access: members and externals — Landed (half 1)
- Why: members and externals should see only the projects they are on, and externals only what
  they need, before co-productions (half 2) share projects across companies.
- What:
  - **Who sees a project:** owners and admins all; members and externals the projects they are on;
    the creator is on it. One rule (`ProjectAccess`) for routes, the binding, the policy, Sícala
    and the context; `audience()` fails closed (R1).
  - **Externals read-only**, without internal notes, budget, origin or comments (left out by the
    server; their origin and budget filters ignored); Projects list, no Board (Pedram's ruling).
  - **People on a project:** owners and admins add an active member or external of the company and
    remove them; the person added is told (in-app, email EN/ES while `mail.outbound` is on); the
    notification opens the project (R2); activity names the person (F3).
  - **Cards and list** show four people and "+N"; **the people filter** (AND) for everyone.
  - **Sícala** follows the same rule; for an external the hidden fields are left out (F6).
  - TD-053 half closed (people filter); TD-057 (Markdown in the Sícala panel) recorded.
- Touched: `api/app/Domain/Slate` (access, people, query, tools), Tenancy (activity resource,
  `CurrentCompany` user id, `company:add-member`), Platform (notification type, activity events),
  lang; `web/src/doors/slate`, notifications, activity, i18n; e2e `slate-people.spec.ts`; docs.
  Migration: `create_project_members_table` (structure only) · Flag: none · Package: none
- Decision recorded (Pedram, 2026-11-15): externals keep the Projects list and get no Board (P2-01
  P7; prototype 1511, 1588–1597).
- Walk (Pedram, `8c2e0a7`, `P2-02-walk.md`): F1, F3, F6 fixed with R1 and R2 in `P2-02: walk fixes
  (half 1)`; F2 a walk-list correction; F4 = DX1 and F5 = DX2 diagnosed as no defect; F7 → TD-057.
  Re-walk at `827c0d6` passed. Live-ai: 5 passed, 19 calls, US$0.00188.
- PROD-DATA RISK: NONE — no environment exists; one new empty table; no migration writes a row
- Deploy obligation: none
- Review: approved by Claude; re-walk passed (Pedram, 2026-11-15); push cleared by Claude at
  `c1d0e18`, Pedram's go. Half 1 closed; half 2 (co-productions) not built, its addendum next
- Commits: `6804843` … `fe836a7` (inventory, plan, S1–S6), `8c2e0a7` (review draft), `3d3870f` (walk
  fixes), `ddc9374`, `827c0d6` (gate board at the walk-fix commit), `c1d0e18` (half 1 review and
  close, docs), `P2-02: half 1 CI run recorded` (docs) · Gate board: 19 of 19 exit 0 at `ddc9374` ·
  CI: green at `c1d0e18`, https://github.com/pedram-kh/prodmee-platform/actions/runs/43729056029

### P2-01 — Projects, the stage board, checklist, comments and links — Landed
- Why: the first chunk of phase 2 (Slate): producers keep their development slate in Prodmee.
- What:
  - **Projects** (company-owned): create, edit, the one-pager page, archive and restore (owners and
    admins); the list with search and filters; one visibility rule (`ProjectAccess`) that P2-02
    narrows.
  - **The board:** eight stages; move by drag, keyboard (announced) or the ⋯ menu (the phone's
    way); a stage move names its `from` stage and the database applies only the first of two
    simultaneous moves (`409 stage_conflict`, shown and announced); every move in the activity log.
  - **Checklist** (27 items, who and when), **internal comments**, **links**.
  - **Formats and genres:** 8 and 24 built-in codes (EN/ES) plus each company's own, by composite
    keys, never free text (C7).
  - **Sícala:** `search_projects` and `get_project` (read), the project on screen in the context.
  - **TD-052 closed** (both forms, seven console pages); Company settings' direct-load defect (F1).
- Touched: `api/app/Domain/Slate` (new), Sicala (context, prompt, request), Platform (activity
  events), Tenancy (activity labels), lang, six migrations; `web/src/doors/slate` (new), admin pages,
  settings, nav, router, i18n, tokens, `PmLiveRegion`; `contracts/slate-meta.json`; docs.
  Migrations: `create_company_project_formats_table`, `create_company_project_genres_table`,
  `create_projects_table`, `create_project_checklist_items_table`, `create_project_comments_table`,
  `create_project_links_table` (structure only) · Flag: none · Package: none
- Decisions recorded (Pedram, 2026-11-15): phase 2 in six chunks; **A14** — no staging in phase 2,
  staging its own phase before phase 5 at the latest (twelve tech-debt rows re-pointed; phase 3 and 4
  exits).
- Walk (Pedram, `4ee1005`, `P2-01-walk.md`): F1–F8 fixed in `P2-01: walk fixes` — the board fills
  the viewport (width and height), one control height in the filter row, "Projects" highlighted on
  a project page, back button by origin, format and genre each under its name (F6, a defect), the
  keyboard hint, and "Account disabled" on the Team page (F8, phase 1 behaviour found in the walk).
  Live-ai: 5 passed, US$0.00195.
- PROD-DATA RISK: NONE — no environment exists; new empty tables; no migration writes a row
- Deploy obligation: none
- Review: approved with conditions by Claude; re-walk passed (Pedram, 2026-11-15)
- Commits: `e37be63` … `dbb90cf` (feature), `4ee1005` (docs), `664f687` (walk fixes), `3241c69`
  (walk gate board and screenshots), `b2fe66e` (review and close), `P2-01: CI run recorded` (docs) ·
  CI: green at `b2fe66e`, https://github.com/pedram-kh/prodmee-platform/actions/runs/43675890685
- Review: docs/reviews/P2-01-review.md

### P1-07 — Admin screens, platform-admin second factor, account security — Landed
- Why: Prodmee's staff need to operate the platform (companies, accounts, usage, flags) without
  seeing inside customers' companies, behind a second factor; everyone needs to see and end their
  sign-ins and to leave a company. Closes phase 1.
- What:
  - **The second factor:** our own RFC 6238 TOTP (RFC vectors, one step of tolerance,
    constant-time); a pass bound to the sign-in token, 12 hours, step-up after 15 minutes; enrolment
    only in an operator's 24-hour window; the lockout and replay each one SQL statement; ten hashed
    recovery codes; `user:second-factor --open|--reset`.
  - **The console** (`/admin`, `404` for everyone else): companies (search, create with an owner,
    suspend, reactivate), users (search, disable, enable; the last-owner rule, TD-021), usage per
    company and model (TD-038), flags with read-back, platform activity. About a company, never
    into it (tenancy.md X7a–X7e, setter S6, `AdminArchTest`).
  - **Account security:** signed-in devices with sign-out (TD-015), sign-in "where" (TD-032),
    leaving a company (TD-022).
  - **Web:** the admin area with setup, the code prompt and step-up; Settings → Security;
    "Powered by Prodmee"; the Sícala panel beside the page on desktop (TD-044).
- Touched:
  - `api/app/Domain/Admin` (new), Identity (second factor, devices, admin users), Tenancy (admin
    companies, create, status, leave), Sicala (platform usage), Platform (activity log, flags,
    `SwitchFlag`), three migrations, lang, tests;
  - `web/src/shared/admin` and `security` (new), layout, Sícala panel, `api/http.ts`, i18n, e2e;
  - docs (00 §6–8, 03, 04, 05, 07, tenancy v1.6, pii-map v1.5, feature-flags, CLAUDE.md §7, tech
    debt).

  Migrations: `create_user_second_factors_table`, `create_user_recovery_codes_table`,
  `add_device_and_second_factor_to_personal_access_tokens` (structure only) · Package: `qrcode` ·
  Command: `user:second-factor` · Notification types: `company_suspended`, `company_reactivated`,
  `member_left`
- PROD-DATA RISK: NONE — no environment exists; new empty tables and nullable columns; no migration
  writes a row
- Deploy obligation: none now. At the Staging chunk: trusted proxies (device country, TD-010), the
  first platform admin created and enrolled, TD-045 and TD-046 before the first real suspension
- Walk fixes (Pedram's walk at `382c335`, `P1-07-walk.md`): F1 "Powered by Prodmee" above
  "System status"; **F2 a late personal Sícala status showed the orb in a company where Sícala was
  off** (the store now drops an answer for a scope no longer chosen); F3 empty messages only on
  empty tables (`PmTable` `empty`); F4 the companies that block disabling an account are marked
  (`lastOwner`, tenancy.md v1.7 X7b); F5 "Membership" column and the disabled-account note; F6 the
  section's admin tab on detail pages; F7 `PmSwitch` for every on/off setting, and the Flags tab
  lists every company; F8 answered (the second factor is asked on entering the admin area, D5)
- Commits: `0d944a5` (inventory and plan), `4cd7460` (S1), `10ca89d` (S2), `7206b31` (S3),
  `537d511` (S4), `fc92d9f` (S5), `6b10035` (S6), `382c335` (docs), `6deb61a` (walk fixes),
  `858ff2b` (walk and clearance; CI green, https://github.com/pedram-kh/prodmee-platform/actions/runs/43654302667), the phase 1 close commit
- Phase 1 closed 2026-11-15 (P1-01 to P1-07); `ACTIVE-PHASE.md` moves to phase 2 — Slate
- Walk: passed (`P1-07-walk.md`): W1–W13 at `382c335`, F1–F7 re-walked at `6deb61a`; live-ai at
  `382c335`, 4 passed (US$0.00133). Claude reviewed `6deb61a` and cleared the push
- Tech debt: closed TD-015, TD-021, TD-022, TD-032, TD-038, TD-044; opened TD-045 to TD-052;
  TD-006 reviewed
- Review: docs/reviews/P1-07-review.md

### P1-06 — Sícala core, with usage, cost and caps — Landed
- Why: the assistant every later chunk adds abilities to; it reads and proposes, a person confirms,
  and every call is priced and capped
- What:
  - Our own layer over `anthropic-ai/sdk` 1.8 behind `ModelProvider`, with a scripted
    `FakeProvider` for every test and e2e (P1 = A); C4: why not `laravel/ai` (TD-040).
  - Conversations, messages and tool runs (company and personal pairs); history, new, continue,
    rename, delete and a Haiku-written title (C7); deleted ones pruned after 30 days.
  - Four tools (C6): `get_my_profile`, `list_team_members`, `update_my_profile` and
    `invite_member`; identity and companies in the context. Writes are proposals confirmed once
    with the stored arguments, re-checked at confirm (C1); never an owner invitation (C2).
  - Streaming over our own SSE writer; the tenancy setter S5 inside the stream.
  - Prices, cost in USD micros including both cache-write durations, usage events, the per-company
    model (Sonnet 5.5 default), $50 company and $5 personal caps, the 80% warning, rate limits, the
    `sicala.enabled` flag, the company's own encrypted key (owners).
  - No text, argument value or key in logs or activity (C3).
  - Web: the orb and panel, proposal cards, history, Settings → Sícala (model, budget, key, usage).
- Touched:
  - `api/app/Domain/Sicala` (new), Identity and Tenancy tools, Tenancy settings, Platform activity
    and notifications, `config/prodmee/{sicala,flags,notifications}.php`, `config/services.php`,
    `routes/{api,console}.php`, 11 migrations, lang, tests;
  - `web/` (`src/api/sicalaStream.ts`, `src/shared/sicala/`, router, nav, shell, i18n, e2e);
  - docs (00 §9, 03 §5, 04, 05, 07, tenancy v1.5, pii-map, feature-flags, MIGRATION-PLAN,
    CLAUDE.md §7, tech debt).

  Migrations: `add_ai_columns_to_company_settings`, `create_ai_model_prices`,
  `create_company_api_keys`, `create_{company,user}_usage_events`,
  `create_{company,user}_ai_conversations`, `create_{company,user}_ai_messages`,
  `create_{company,user}_ai_tool_runs` (structure only) · Package: `anthropic-ai/sdk` · Secret:
  `ANTHROPIC_API_KEY` · Flag: `sicala.enabled` · Schedule: `sicala:prune`
- PROD-DATA RISK: NONE — no environment exists; new empty tables and two nullable columns; no
  migration writes a row
- Deploy obligation: none now. At the Staging chunk: `ANTHROPIC_API_KEY` in Secrets Manager,
  `sicala:prices` after migrating, and a load balancer that does not buffer `text/event-stream`
  (TD-037)
- Commits: `db3cef1` (inventory and plan), `38f0447` (S1), `5c9556c` (S2), `d51b7ae` (S3),
  `733d61f` (S4), `ab1618b` (S5), `326693a` (S6), `7752e4a` (cost display), `e243b95` (docs),
  `030d4e6` (review fixes), `462901e` (walk fixes), `b373381` (Recent activity paged), `4639cb1`
  (e2e fix), `047555a` (walk and clearance), `5a6a4c9` (walk record), the CI-run docs commit ·
  Chunk-branch CI: https://github.com/pedram-kh/prodmee-platform/actions/runs/43623155266 (all five jobs green at `5a6a4c9`)
- Review fixes:
  - F1: the test-database guard (`TestDatabases`, STANDARDS §2.10, CLAUDE.md §8). The dev
    database checked against the branch (`P1-06-dev-database.txt`).
  - F2: the shared stream contract (`contracts/sicala-stream-events.json`, TD-043).
  - F3: recorded in the review.
- Walk: passed 2026-11-14 (`P1-06-walk.md`). At `030d4e6` the first question failed twice on
  real calls: strict tool schemas were rejected, then an empty tool input was sent as `[]`. Both
  were fixed in `462901e`, with the walk-fix review items:
  - 4xx detail in the log;
  - repaired histories;
  - the offline Messages API contract;
  - the wider live group.

  W1–W12 passed. Pedram's live run: 4 passed, about 14 calls, US$0.00105. Additions from W9:
  usage by model and paged Recent activity. TD-044 (panel modal on desktop) is open with Pedram.
- Review: docs/reviews/P1-06-review.md

### P1-05 — Notifications, activity log, feature flags, Horizon and the scheduler — Landed
- Why: an audit trail nobody can rewrite, notifications people can control, and outbound mail
  that stays off until someone turns it on; every later chunk records and notifies through these
- What:
  - Activity: `company_activity`, `account_activity`, `platform_activity`. The database refuses
    UPDATE, DELETE and TRUNCATE (triggers). One recorder writes inside the action's transaction,
    with a property schema per event (no names or emails). Owners and admins read company
    activity; everyone reads their own sign-in history.
  - Notifications: our own table and per-type preferences (in-app, email); mail in the
    recipient's language; the bell polls every 30 s while visible; notifications and settings
    pages.
  - Pennant and `mail.outbound`: on only for `APP_ENV=local`. A `MessageSending` gate exempts
    sign-in codes only and cannot be forged (C2). It fails safe (C1). `feature:set` changes it.
  - Horizon (`critical`, `default`, `images`), `failed_jobs`; the image's `worker` runs Horizon
    and a new `scheduler` role runs `schedule:work`. Nightly `files:prune`, `auth:prune`,
    `notifications:prune` and `jobs:prune-failed`, on one server; `scheduler:heartbeat` proves two
    schedulers run a command once (C5).
  - TD-011, TD-020 and TD-026 closed; TD-032 to TD-034 opened; TD-015 and TD-019 widened.
- Touched:
  - `api/app/Domain/Platform` (activity, flags, notifications, commands), Identity (sign-ins,
    logout, `auth:prune`), Tenancy (member actions, activity read), `app/Support/Mail`,
    `app/Providers/HorizonServiceProvider.php`, `config/{horizon,pennant}.php`,
    `config/prodmee/{flags,notifications}.php`, `routes/console.php`, eight migrations, lang,
    tests;
  - `api/docker/entrypoint.sh`, `api/Dockerfile`, `scripts/smoke-image.sh`;
  - `web/` (bell, notifications, settings, activity and sign-in pages, i18n, e2e and its worker);
  - `.github/workflows/ci.yml` (`pcntl, posix`; awaiting workflow clearance);
  - docs (00 §10 §12, 03 §4, 05, 07, tenancy v1.4, pii-map v1.4, feature-flags v1.1, CLAUDE.md
    §7, tech debt).

  Migrations: `create_company_activity_table`, `create_account_activity_table`,
  `create_platform_activity_table`, `create_activity_append_only_triggers`,
  `create_features_table`, `create_notifications_table`, `create_notification_preferences_table`,
  `create_failed_jobs_table` (structure only) · Flag: `mail.outbound`
- PROD-DATA RISK: NONE — no environment exists; new empty tables and triggers; no migration
  writes a row
- Deploy obligation: none now. At the Staging chunk: the `worker` and `scheduler` roles,
  `mail.outbound` left off until turned on, and the application role with `SELECT, INSERT` only on
  the activity tables (TD-019)
- Commits: `8c9eeea` (inventory and plan), `4e961bb` (rulings), `a948e5b` (S1), `a5616fb` (S2),
  `6fd542c` (S3), `f613cd7` (S4), `11272bf` (S5), `8246409` (S6), `2dc29cf` (S7), `c303dec` (tests), `3a377ba` (review additions), `e5d85ea` (walk fixes), `ff80d1e` (walk and clearance), the CI-run docs commit · Chunk-branch CI: https://github.com/pedram-kh/prodmee-platform/actions/runs/43475678665 (all five jobs green at `ff80d1e`)
- Review additions (A1, A2): e2e evidence kept per run (`web/scripts/e2e-run.mjs`,
  `scripts/gate-board.sh`, TD-035); prototype coverage first in every kickoff and plan
  (`PROCESS.md` §4, `CLAUDE.md` §3), applied to P1-05; the CI workflow change cleared
- Walk: passed 2026-11-13 (`P1-05-walk.md`). At `3a377ba`, W1–W5 and W7–W9 passed and W6 failed
  (a used code was not in the sign-in history). It was fixed in `e5d85ea` (`code_not_valid`,
  ruling A), and the re-walk of W6 passed. The CI workflow change was cleared by Claude, and
  Claude cleared the push
- Review: docs/reviews/P1-05-review.md (code review passed)

### P1-04 — Profiles and files — Landed
- Why: people need a profile and a photo, companies a logo; every later chunk that stores a file
  (scripts, decks, reels) builds on the same safe upload path
- What:
  - Platform files core: `user_files` (U) and `company_files` (C), one implementation. Uploads go
    straight to storage through a presigned POST policy (key, type and size bound), are confirmed
    by magic bytes, and images are re-encoded to WebP in the worker (EXIF dropped, original
    deleted). Image URLs are short-lived and stable per 5-minute window.
  - `storage:cors`, `files:prune` (C2) and `files:check-worker` (C3).
  - Profiles: the whole document saved at once; visibility public/private (connections in phase 5);
    photo upload; colleagues see each other through the company route, externals excluded (C1).
  - Company logo and settings for owners and admins; member cards on the Team list; logo beside
    the switcher.
  - Server field messages under the fields (D9); "Choose a company" (TD-025 closed).
- Touched:
  - `api/app/Domain/Platform` (new), Identity (profiles), Tenancy (logo, member cards and
    profiles), seven migrations, `config/prodmee/{files,locales}.php`, `api/Dockerfile` (`gd exif`),
    lang, tests, image fixtures with their generator;
  - `web/` (components, profile and settings pages, the storage upload, i18n, `vite.config.ts`
    CSP, e2e);
  - `scripts/smoke-{image,web}.sh`, `.github/workflows/ci.yml` (`gd, exif`; awaiting workflow
    clearance);
  - docs (00 §11, 02, 03, 05, 07, tenancy v1.3, pii-map v1.3, MIGRATION-PLAN §3, CLAUDE.md §7,
    tech debt).

  Migrations: `create_user_files_table`, `create_company_files_table`, `create_profiles_table`,
  `create_profile_roles_table`, `create_profile_locations_table`, `create_profile_credits_table`,
  `add_logo_file_id_to_companies_table` (structure only) · Flag: none
- PROD-DATA RISK: NONE — no environment exists; new empty tables and one nullable column; no
  migration writes a row
- Deploy obligation: none now. At the Staging chunk: the bucket CORS rule with POST and the
  `incoming` lifecycle rule in Terraform (TD-007, TD-027), `VITE_STORAGE_ORIGIN` in the web build,
  and scheduling `files:prune` (TD-026, P1-05)
- Commits: `0a66f5d` (inventory and plan), `79acbca` (rulings), `11b8e81` (S1), `cfb7800` (S2),
  `ee2d073` (S3), `8b27816` (S4), `101920c` (S5), `986e5cb` (docs), the walk-and-clearance commit,
  the CI-run docs commit · Chunk-branch CI: https://github.com/pedram-kh/prodmee-platform/actions/runs/43352544865 (all five jobs green at `36b6e81`)
- Walk: passed 2026-11-13, W1–W8 (`P1-04-walk.md`); the CI workflow change cleared by Claude;
  Claude cleared the push
- Review: docs/reviews/P1-04-review.md

### P1-03 — App shell and design system — Landed
- Why: every later screen needs one look, one shell and one accessible set of components; the
  prototype is the target
- What:
  - Design tokens in one file (`tokens.css`), self-hosted fonts, the prototype's mark; Stylelint
    and ESLint keep raw colours, pixels and static inline styles out of components.
  - 21 `Pm*` components on Reka UI and Lucide, each with Vitest and axe; a gallery in development
    only, proven absent from the production build.
  - The app shell: sidebar with company switcher, nav (Home, Team) and user menu (language, sign
    out); a door switcher shown only with two or more doors; a phone drawer at 375px.
  - Login, home, team, accept invitation, status and "not in a company yet" restyled; owner role
    changes confirmed first (C2); the tagline "One platform · three doors" (C1).
  - API validation `fields` messages follow Accept-Language in EN and ES (TD-018 closed).
  - Playwright end-to-end suite (desktop EN, phone ES) and CI job `e2e`; its API and worker read no
    `api/.env` (`PRODMEE_ENVIRONMENT_FILE`), and neither does `composer openapi`.
- Touched:
  - `web/src/shared/{design-system,layout}`, pages, i18n, `web/e2e`, `playwright.config.ts`,
    lint configs, `vite.config.ts`;
  - `api/bootstrap/app.php`, `api/lang/{en,es}/validation.php`, `composer.json` (`openapi`),
    tests;
  - `.github/workflows/ci.yml` (job `e2e`), `scripts/smoke-web.sh`;
  - docs (02, 04, 05, 07, CLAUDE.md §7, tech debt).

  Migrations: none · Flag: none
- PROD-DATA RISK: NONE — no environment exists; no migration; the e2e suite uses its own
  throwaway `prodmee_e2e` database and Redis DBs 11/12
- Deploy obligation: none
- Commits: `a515a83` (inventory and plan), `49f71a4` (feature, S1–S6), `5e34a0c` (review fixes
  F1–F4), `1041479` (dialog tests strengthened, BR4/BR5), `e25b9f9` (e2e environment fix), `9a09887` (docs),
  `ee7062c` (walk fixes F5–F7: the user menu had no surface), `f94761c` (walk and clearance), the
  CI-run docs commit · Chunk-branch CI: https://github.com/pedram-kh/prodmee-platform/actions/runs/43335654023 (all five jobs green at `f94761c`) · CI proof on deleted scratch branches: baseline green
  https://github.com/pedram-kh/prodmee-platform/actions/runs/43326186350, BR3 red
  https://github.com/pedram-kh/prodmee-platform/actions/runs/43326671095 (the first baseline,
  https://github.com/pedram-kh/prodmee-platform/actions/runs/43303386520, was red: the trap below)
- Walk: passed 2026-11-13 (`P1-03-walk.md`): the first walk at `9a09887` failed W3 (F5); the re-walk
  at `ee7062c` passed W3 and W7; Claude cleared the push. Tech debt: TD-023, TD-024, TD-025
- Review: docs/reviews/P1-03-review.md

### P1-02 — Companies, roles, invitations, switcher, fail-closed tenancy — Landed
- Why: every later feature lives inside a company; one company must never see another's data
- What:
  - Companies with owner, admin, member and external roles; `company:create` for the first one.
  - Invitations by email and role: a SHA-256-stored token, 14 days, single use, bound to the email;
    resend and revoke; the inviter's authority re-checked at accept (C1); EN/ES mail on the queue;
    30 sends per company per hour.
  - Members: list, change role, disable and enable; a company always keeps an active owner, checked
    under a row lock.
  - Fail-closed tenancy: the `X-Company` middleware checks the membership on every request; the
    scope throws without a company; jobs carry their company or run in none.
  - Web: switcher, members page, accept page, no-company and lost-access states; no referrer.
- Touched:
  - `api/app/Support/Tenancy`, `api/app/Domain/Tenancy`, `Identity/Services`, four migrations,
    `openapi/src`, lang, tests;
  - `web/` (session, http, company store, pages, i18n, `index.html`);
  - `scripts/smoke-{image,web}.sh`;
  - docs (tenancy, pii-map, 03, 04, 05, CLAUDE.md §7, tech debt).

  Migrations: `create_companies_table`, `create_company_user_table`,
  `create_company_settings_table`, `create_invitations_table` (structure only) · Flag: none
  (`mail.outbound` arrives in P1-05, TD-020)
- PROD-DATA RISK: NONE — no environment exists; new empty tables; no migration writes a row
- Deploy obligation: none (no environment yet). At the Staging chunk: migrations, `WEB_URL` (now
  required by the image), `company:create` for the first company, and RLS (TD-019)
- Commits: `2817f20` (inventory and plan), `60d22c4` (feature), `c39d21d` (docs), `9234ca3` (review
  fixes; F1: every write path guarded by `CompanyBuilder`, found in Claude's code review),
  `f3b92e3` (walk and clearance), the CI-run docs commit · Chunk-branch CI:
  https://github.com/pedram-kh/prodmee-platform/actions/runs/43281801411 (green at `f3b92e3`; the C4 lock test passed on GitHub)
- Walk: passed 2026-11-12, W1–W6 (`P1-02-walk.md`); Claude cleared the push
- Review: docs/reviews/P1-02-review.md

### P1-01 — Accounts and login by email code — Landed
- Why: the first real feature; every later chunk needs a signed-in user
- What:
  - Accounts (`users`) created by `user:create`.
  - Sign-in by a 6-digit email code: the same answer for every email, mailed from the queue in EN/ES,
    HMAC-stored, 10 minutes, single use, 5 attempts, rate limited.
  - A 30-day bearer token; logout; `GET`/`PATCH /me`; `user:disable` revokes all tokens.
  - The error envelope for every API error; a CORS allow-list; every route authenticated except a
    tested allowlist.
  - Web login (email, then code), guard, home, `/status`, and a CSP in the production build.
- Touched:
  - `api/` (the Identity domain, Support/Api, Support/Security, config, lang, three migrations,
    tests), `api/openapi/src` (spec extensions);
  - `web/` (http, session, auth store, router, pages, i18n, CSP);
  - `scripts/smoke-*.sh`, `ci.yml` (Postgres in `contract`, `prodmee_smoke` in `image`), the Compose
    init script;
  - docs (`04-API-DESIGN.md`, `05-SECURITY.md`, `pii-map.md`, `CLAUDE.md` §7, tech debt).

  Migrations: `create_users_table`, `create_login_codes_table`, `create_personal_access_tokens_table`
  (structure only) · Flag: none
- PROD-DATA RISK: NONE — no environment exists; new empty tables; no migration writes a row
- Deploy obligation: none (no environment yet). At the Staging chunk: migrations, `user:create` for
  the first account, `CORS_ALLOWED_ORIGINS`, and the CSP header (TD-013)
- Commits: `59bfb99` (feature), `ed928bd` (docs), `9fec72a` (review fixes; F1: atomic attempt limit,
  found in Claude's code review), `743d3d3` (walk and clearance), the CI-run docs commit ·
  Chunk-branch CI: https://github.com/pedram-kh/prodmee-platform/actions/runs/43195178948 (green at `743d3d3`)
- Walk: passed 2026-11-12, W1–W5 (`P1-01-walk.md`); Claude cleared the push
- Review: docs/reviews/P1-01-review.md

### P0-03 — Production image, smoke-tested in CI; staging moved to the end of phase 2 — Landed
- Why: prove the production shape early without paying for an idle AWS environment (decision A13); the
  image would have to exist for staging anyway
- What:
  - `api/Dockerfile`: multi-stage, pinned by digest, no dev packages (build guard), non-root,
    FrankenPHP. An entrypoint with roles web, worker, migrate and artisan, which refuses to start on
    missing settings or debug in production.
  - CI job `image`: builds the image (not pushed) and smoke-tests it with the web build.
  - `GET /api/v1/live` (liveness).
  - Database and Redis connect timeouts; no version banners.
  - Fixes the P0-02 config that could not boot without dev packages.
  - Phase 0 ends here; Terraform and the first deploy move to the Staging chunk (end of phase 2).
- Touched: `api/` (Dockerfile, docker/, config, Live route and controller, tests), `scripts/`
  (smoke-image, smoke-web), `.github/workflows/ci.yml`, `PHASES.md`, `00-MASTER-ARCHITECTURE.md`
  (A13), `services.md`, `04-API-DESIGN.md`, `07-TESTING.md`, `CLAUDE.md` §7, tech debt ·
  Migration: none · Flag: none
- PROD-DATA RISK: NONE — no environment exists or is created; images are built and discarded in CI
- Deploy obligation: none (no environment yet)
- Commits: `32336e0` (feature), `327e687` (docs draft), `b17d4e1` (workflow review fix), the closing
  docs commit, `774cb0f` (clearance) · CI proof: RR0 https://github.com/pedram-kh/prodmee-platform/actions/runs/43134410726 (green), RR1
  …/43134797316 (`image` red at the guard) · Chunk-branch CI: https://github.com/pedram-kh/prodmee-platform/actions/runs/43135985860 (green at `774cb0f`, image build
  cold: caches are per branch)
- Walk: none (no user-facing change; ruled by Claude 2026-11-12) · Phase 0 closed; active phase
  set to Phase 1
- Review: docs/reviews/P0-03-review.md

### P0-02 — CI gates, maintained S3 stand-in, generated API client — Landed
- Why: every push must be checked by machines, not memory; the local S3 stand-in was unmaintained;
  the web app called the API through a hand-written client
- What:
  - GitHub Actions `ci.yml` with jobs `api` (Pest on Postgres, Larastan, Pint, composer audit),
    `web` (typecheck, lint, Prettier, Vitest, i18n parity, npm audit) and `contract` (spec and client
    regenerated and unchanged).
  - SeaweedFS replaces MinIO locally and in CI.
  - Scramble generates `api/openapi/openapi.json`; Orval generates `web/src/api/generated/`, which
    the health page uses.
  - `engine-strict` with `npm ci`.
- Touched: `.github/workflows/ci.yml`, `scripts/check-contract.sh`, `docker-compose.yml`, `api/`
  (Scramble config, health code shape, AppServiceProvider, new tests), `web/` (Orval, generated
  client, health page, `.npmrc`), `README.md`, `CLAUDE.md` §7, `04-API-DESIGN.md`, `07-TESTING.md`,
  tech debt · Migration: none · Flag: none
- PROD-DATA RISK: NONE — no environment exists; CI uses throwaway service containers only
- Deploy obligation: none (no environment yet)
- Commits: `f8a6060` (feature), `e334b13` (docs draft), `cceda54` (workflow review fix), the closing
  docs commit · CI proof: RR0 https://github.com/pedram-kh/prodmee-platform/actions/runs/43122459612
  (green), RR1 …/43122688163 (api red), RR2 …/43122860239 (contract red) · Chunk-branch CI:
  https://github.com/pedram-kh/prodmee-platform/actions/runs/43126034480 (green at `9b322f9`)
- Walk: docs/reviews/P0-02-walk.md (W1 passed, 2026-11-12) · `main` fast-forwarded after a green run
  at the exact commit (TD-008)
- Review: docs/reviews/P0-02-review.md

### P0-01 — Repository skeleton, local stack, empty apps — Landed
- Why: an empty but real platform to build every phase on: local services, an API, a web app, and
  every gate from the first commit
- What:
  - Docker Compose stack: Postgres 16, Redis 7, an S3 stand-in with buckets, Mailpit.
  - Laravel 13 / PHP 8.4 API with Pest on Postgres, Larastan max and Pint.
  - `GET /api/v1/health` reports database, Redis and storage (503 when any check fails).
  - Vue 3 + TypeScript web app with a health page in EN and ES, and ESLint, Prettier, Vitest and
    i18n parity scripts.
  - No tables, no auth, no CI, no infrastructure.
- Touched: `api/`, `web/`, `docker-compose.yml`, `docker/`, `infra/README.md`, `README.md`, `CLAUDE.md`
  §7, `00-MASTER-ARCHITECTURE.md`, `03-DATA-MODEL.md`, `04-API-DESIGN.md`, `MIGRATION-PLAN.md`,
  `tech-debt.md` · Migration: none · Flag: none
- PROD-DATA RISK: NONE — new repository, empty local databases only, no environment exists
- Deploy obligation: none (no environment yet)
- Commits: `20c7189` (feature), `62b6de4` (docs), `P0-01: review fixes` (ports on 127.0.0.1,
  `laravel/pao` removed, TD-004 Redis timeout, review rulings), `P0-01: walk and clearance` ·
  CI: none yet (P0-02)
- Walk: docs/reviews/P0-01-walk.md (W1–W4 passed, 2026-11-11) · Pushed to `main` after Claude's clearance
- Review: docs/reviews/P0-01-review.md

### P0-00 — Foundation documents — Landed (docs only)
- Why: start the new platform with its architecture, data model, phases and process written first
- What: architecture, data model, phases, process, standards, Claude Code instructions, migration plan,
  conventions, API design, security, testing, tenancy contract, personal-data map, registries
- Touched: docs only · Migration: none · Flag: none
- PROD-DATA RISK: NONE — documents only
- Deploy obligation: none
- Commits: `b4c7705`
- Review: Pedram reviews the docs in the Project
