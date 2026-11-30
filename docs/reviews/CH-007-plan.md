# CH-007 — Pedram's feedback round (F1–F9) and TD-010 / TD-013

Status: Plan, cleared by the prompt "CH-007 (PEDRAM'S FEEDBACK ROUND) + TD-010/TD-013" (Pedram's
rulings 2026-11-30) · Branch `chunk/ch-007-feedback` from `main` = `2a1d1df` · Mode A (a permission
change: F8; a server-side omission rule: F7; the one name rule: F5).

PROD-DATA RISK: NONE. UI moves, design tokens, one display rule, one company-scoped flag (default
off), the committee's own-row rule, one read-only probe on staging and one deploy check. No migration
writes a row; no column is added (the flag lives in Pennant's existing `features` table, written only
by a platform admin or `feature:set`). Staging holds seed data only.

## What we are building and why

Pedram looked at staging and asked for nine changes. Each is a ruling; this plan says where each
lands in the code, what moves under Rule 0 (DESIGN-SYSTEM §1), and how it is proved.

### PROTOTYPE COVERAGE

| | Feature | Prototype (vJul23) | Notes |
|---|---|---|---|
| F1 | Blue-tinted dark surfaces | **In the prototype** L11–L12 (`--bg:#0b0d12;--surface:#11151d;--card:#181e2a;--card2:#232a39`) | Partly: the four surfaces exactly; the borders are not the prototype's (its `--border` equals `--card2`, so raised fills would lose their edge) but CH-001's step tinted blue (`#2b3344`, `#384154`); the top bar `#141922` sits between sidebar and card. Four text tones lifted for AA on the bluer raised fill (below) |
| F2 | Archive as the ninth board column | **Partly** L1342–L1351 (`archivado` "Archived / dropped" is the ninth stage), L1683–L1691 (every stage a column, drag onto it) | Differs: ours is collapsed by default (its count only), expanding loads the cards; dropping in asks first; archive stays a soft delete, not a stage. Added: the phone stage bar's "Archived" |
| F4 | One "Slate" menu with Board, List, Greenlight tabs | **Partly** L1518–L1519 (one nav item "Slate"); L1671 "Development slate" shows only the board | Added: the tabs (the prototype has no List or Greenlight page) |
| F5 | One name for a person | **Not in the prototype** (one `name` per person) | Needed: our profile has its own display name (P1-07) and the screens disagreed |
| F6 | Greenlight as a header button, not a tab | **In the prototype** L2478–L2480 (the one-pager's tools: "○ Greenlight", "◔ In committee", "● Greenlit" as a button that opens the committee) | Differs: "Start greenlight" when none exists; the button opens the pipeline page |
| F7 | Sícala costs hidden from companies | **Not in the prototype** (no Sícala usage) | Needed: Pedram does not want companies to see money amounts |
| F8 | Owners and admins seat themselves | **Partly** L1716–L1724, L6257–L6274 (the committee list; anyone could be ticked) | Ours forbade your own row (P3 F3); now allowed for the committee only |
| F9 | Sícala's panel floats over the page | **Not in the prototype** (no Sícala panel) | Replaces P1-07 P13 = B (the page narrowed) |
| TD-010 | Staging probe of the rate-limit key | — | Not a screen |
| TD-013 | Deploy check: CSP header = meta tag | — | Not a screen |

## Inventory (read-only, at `2a1d1df`)

No finding contradicts a ruling. Findings that shape the build:

1. **F4.** The nav (`web/src/shared/layout/NavMenu.vue:34-37`) shows Board, Sales and Greenlight to
   owners, admins and members and Projects also to externals. So the Slate item is shown to everyone
   with the Slate door; an external's Slate has the List tab only (as today: Projects, no board). The
   Greenlight tab's condition is exactly today's nav condition (`showGreenlight = showBoard`), and the
   page's own gate stays the API's (`GreenlightListController.php:36`: owner, admin or member, no
   partner grant). Sales stays its own item (not in the ruling). Addresses stay: `/slate` (Board),
   `/projects` (List), `/greenlight` (Greenlight); nothing is renamed, so old links work as before.
   `web/e2e/slate-tabs.spec.ts` is about the project page's tabs, not these.
2. **F2.** Archive and restore are owners' and admins' (`ProjectPolicy.php:172-180`, `manages()`),
   soft deletes (`ArchiveProject.php`); the board lists live projects only (`BoardPage.vue:76`);
   archived ones are listed by `filter[archived]=only` (`ProjectQuery.php:55`). Restore returns a
   project to the stage it had; dropping it on another stage must restore it *there*, so restore takes
   an optional `stage` (one transaction: restore, then the existing stage move and its activity).
3. **F5.** The rule exists only in `Identity/Services/Profiles.php` (`cards()`, `document()`); about 25
   places send `users.name` through `Accounts::summaries()`/`findById()` (`AccountRef->name`), plus
   `UserResource` (`/me`). Notifications store ids, not names (`NotificationType.php:46-54`), so old
   rows follow the rule too. Build: `PersonName::pick(displayName, accountName)` in Identity, used by
   `Accounts` (one joined query; `AccountRef->name` becomes the shown name and gains `accountName`),
   `Profiles`, `UserResource`. The admin console's users, owners and activity send both.
4. **F6.** The tab renders `GreenlightPipeline` with `soft` (`ProjectPage.vue:441-447`); the page
   `/greenlight/:projectId` renders the same component as primary. `can.start` is
   `GreenlightAccess.php:62-64` (an insider, none yet, not archived). Notification links are built in
   the web (`notificationTarget.ts:45-61`: `?tab=greenlight` or the page) → always the page. Sícala's
   `open_page` (`OpenPageTool.php:25-27`) offers the section `greenlight` → replaced by a page
   `greenlight-pipeline` with `projectId`. An old `?tab=greenlight` link is replaced by the page.
5. **F7.** Money reaches company users in seven payloads: `GET /company/sicala` (status),
   `/company/sicala/usage`, `/company/sicala/usage/calls`, `POST /company/sicala/documents/estimate`,
   `GET /projects/{p}/autofill/estimate`, `GET /projects/{p}/documents/{d}/transcription`, and
   `GET /company` (`aiMonthlyCapUsd`). The model is never given a figure (no tool reads costs); one
   attachment note (`Attachments.php:175`) says "the person sees the cost first" → "an estimate".
   **The cap:** set today only by owners and admins (`PATCH /company`); the console can view costs
   (`/admin/usage`, the company page) but **cannot set a company's cap**. While the flag is off the
   cap is hidden from owners, so nobody can change it in the app; `PATCH /company` refuses
   `aiMonthlyCapUsd` while off (422). **Proposal (not built):** a console setting
   `PUT /admin/companies/{c}/sicala-cap`, like the storage quota. Personal conversations (`/me/sicala`,
   a person's own $5 allowance) are not a company's and keep their amounts (plan question P1).
6. **F8.** Nothing seats anyone automatically: the only `CommitteeMember::create` is
   `ManageCommittee.php:44`; company creation, `company:create` and role changes never touch the
   committee. The one seeding path is `staging:seed` (refuses outside `staging`), a command Pedram ran.
   The own-row rule is the web's alone (`MembersPage.vue:329`); the API already allows it, and C2
   (`ManageCommittee.php:61-64`) does not look at who acts. Notifications to yourself are already
   skipped (`Notifications.php:30`). Build: the web shows Add/Remove on your own row (labelled "Add
   me" / "Remove me"); API tests prove self-seat, self-removal, and C2 for yourself.
7. **F9.** `AppShell.vue:104-107,180-181` (`shell__main--beside`, P13 = B) narrows the page;
   removed on desktop, the panel keeps `--shadow-dialog` (the overlay shadow). Phone unchanged.

## Tokens (F1)

| Token | Was | Now | Why |
|---|---|---|---|
| `--bg` | `#0b0b0c` | `#0b0d12` | prototype |
| `--surface` | `#151516` | `#11151d` | prototype |
| `--card` | `#1b1b1d` | `#181e2a` | prototype |
| `--card2` | `#232326` | `#232a39` | prototype |
| `--bg-topbar` | `#18181a` | `#141922` | between sidebar and card, blue |
| `--border` / `--border2` | `#2e2e33` / `#3a3a40` | `#2b3344` / `#384154` | CH-001's step, tinted |
| `--scrim` | `rgb(11 11 12 / 82%)` | `rgb(11 13 18 / 82%)` | the canvas |
| `--text3` | `#8a8a92` | `#9399a6` | AA on `#232a39` (was 4.19) |
| `--danger-text` | `#f3738b` | `#f5809a` | AA on its tint over `--card2` (was 4.41) |
| `--suggested-text` | `#a289ff` | `#aa94ff` | the same (was 4.27) |
| `--status-neutral` (+glow) | `#a0a0a8` | `#a6abb6` | the same (was 4.25) |

## Sub-steps (each green on its own)

1. **F1** tokens; `tokens.spec.ts` pinned values; DESIGN-SYSTEM §2, §13, §14.
2. **F5** `PersonName`, `Accounts`, `Profiles`, `UserResource`, admin resources (both names),
   `ListTeamMembers` search (both names). Tests: `PersonNameTest` (the rule: set, blank, unset);
   `ShownNameTest` (one person with a display name seen the same in `/me`, Team, people on a project,
   comments, a vote and a score, a note, a notification's actor, activity, Sícala's context; the
   console shows both).
3. **F8** web own-row buttons; `CommitteeTest` self cases; MembersPage spec.
4. **F2** restore's optional `stage`; the board's Archived column (collapsed, count from
   `GET /projects?filter[archived]=only` meta, cards on expand), drag in (confirm → archive), drag out
   (→ restore at that stage), keyboard and move menu the same, phone stage bar; only `can.archive` /
   `can.restore` (the list's abilities) may drag across it. Tests: `ArchiveRestoreStageTest`,
   `ProjectBoard.spec.ts` (collapsed, expand, drop in confirms, drop out restores, a member cannot),
   e2e `slate-archive.spec.ts`.
5. **F4** `SlateTabs.vue` (a link tab row, `aria-current`) on the Board, List and Greenlight pages;
   NavMenu's one "Slate" item. Tests: `NavMenu.spec.ts`, `SlateTabs.spec.ts`, e2e by audience.
6. **F6** remove the tab; `ProjectGreenlightButton.vue` in the header tools; `?tab=greenlight` →
   the page; the pipeline page's "Open project" goes to the project; notification targets; Sícala's
   `greenlight-pipeline` page. Tests: `projectTab.spec.ts` rewritten as the button's, `pages.spec.ts`,
   `notificationTarget.spec.ts`, `OpenPageToolTest`, e2e.
7. **F7** flag `sicala.show_costs` (company, default off, console and `feature:set` only; never in
   `PATCH /company`); `SicalaCosts` service deciding per request; the seven payloads omit money while
   off (status keeps `percent`, `warning`, `reached`; estimates send `percentOfAllowance`); the web
   shows percentages, hides the cap field and money columns; the console unchanged. Tests:
   `SicalaCostsHiddenTest` (each payload, off and on, an owner and a member; the console keeps them),
   web specs.
8. **F9** AppShell; `AppShell.spec.ts`; e2e Sícala screenshot.
9. **TD-013** `scripts/check-csp-parity.sh` and a deploy smoke step; **TD-010** recorded.
10. Docs: DESIGN-SYSTEM §11 (Slate page, project page), §12 moves; 05-SECURITY (F7, F8 wording);
    tenancy.md if a scoped read changes (none planned); feature-flags.md; change log; tech debt.

## Break-reverts (by name)

- **BR1 F5:** `Accounts` returns `users.name` again → `ShownNameTest` fails.
- **BR2 F6:** the button shown to an external / a partner → `ProjectPage` spec fails; the pipeline
  page's API check drops the insider-or-participant rule → `GreenlightIsolationTest` fails.
- **BR3 F7:** status returns `capMicros` while off → `SicalaCostsHiddenTest` fails.
- **BR4 F8:** C2 skipped when the actor removes themself → `CommitteeTest` "C2 for yourself" fails.
- **BR5 F2:** the board lets a member drop into Archived → `ProjectBoard.spec.ts` fails; the API
  check on restore removed → `ArchiveRestoreStageTest` fails.
- **BR6 TD-013:** a meta tag with `script-src 'self' 'unsafe-inline'` → the parity check fails.

## New translation keys (EN / ES)

`shell.nav.slate` (Slate / Slate); `slate.tabs.{label,board,list,greenlight}` (Board/Tablero,
List/Lista, Greenlight/Greenlight); `slate.board.archived.{title,count,expand,collapse,confirmTitle,
confirm,confirmLabel,restored,loading,empty}`; `greenlight.button.{start,open}`;
`greenlight.committeeTeam.{addMe,removeMe}`; `sicala.cost.percentNote`, `sicala.usage.*Percent`,
`transcribe.percent`; `admin.flags.names.sicala.show_costs`.

## Plan questions (defaults taken; the review records them)

- **P1** Personal Sícala (`/me/sicala`): A) keep its amounts (it is not a company's) ✔ B) hide too.
- **P2** The cap while off: A) hidden and refused in `PATCH /company`; console setting proposed, not
  built ✔ B) still settable by owners.
- **P3** Archive in the move menu and by keyboard: A) yes, the same rule as drag (a drag needs a
  non-pointer way, WCAG 2.5.7) ✔ B) drag only.
- **P4** `?tab=greenlight`: A) replaced by `/greenlight/:projectId` ✔ B) Overview.

## LOOK (deviation, ruled)

Pedram looks on staging, not locally (as for CH-005): after the full gate board, push, CI, main and
`deploy-staging` follow without a local look; his walk is on staging and fixes are a follow-up.

## Deploy-log entry (draft)

`CH-007 · main <sha> · deploy-staging run <id> · smoke checks incl. CSP parity · PENDING walk`.
