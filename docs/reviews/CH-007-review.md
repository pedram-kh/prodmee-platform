# CH-007 — Pedram's feedback round (F1–F9) and TD-010 / TD-013

**Walk: done (Pedram, 2026-12-06; ruling S1).** CH-007's look on staging. Pedram walked staging, steps 1–47 of the merged list in `CH-010-review.md`; the fixes he asked for are CH-011 (`CH-011-review.md`). The Staging phase is closed.

Status: Built (gate board green at `211cf5d`) · Branch `chunk/ch-007-feedback` from `main` = `2a1d1df` ·
Mode A · Plan: `CH-007-plan.md` (cleared by the prompt, Pedram's rulings 2026-11-30) · Pedram looks on
staging (LOOK, ruled): no local walk.

PROD-DATA RISK: NONE. No migration; no existing row written. The flag `sicala.show_costs` is new and
off (Pennant stores a value only when one is read or set). Staging holds seed data only.

## What we built and why

Pedram looked at staging and ruled nine changes (F1–F9) and how TD-010 and TD-013 close. Rule 0
stands: every move is listed in DESIGN-SYSTEM §12.

### PROTOTYPE COVERAGE (as built)

| | Feature | Prototype (vJul23) | As built |
|---|---|---|---|
| F1 | Blue-tinted dark surfaces | **In** L11–L12 | The four surfaces exactly; top bar `#141922`; borders `#2b3344` / `#384154` (CH-001's step, tinted); text-tertiary, danger text, ai text and neutral lifted for AA |
| F2 | Archived, the ninth column | **Partly** L1342–L1351, L1683–L1691 | Collapsed to its count, Show loads its cards; drop in asks, then archives; drop out restores onto that stage; keyboard and ⋯ menu the same; only `canArchive` cards; phone strip "Archived · n" |
| F4 | One "Slate" item, tabs Board, List, Greenlight | **Partly** L1518–L1519 | Link tabs at each page's top, each its own address; an external has List only |
| F5 | One shown name | **Not in** | `PersonName` on the server; the console shows both |
| F6 | Greenlight a header button | **In** L2478–L2480 | "Start greenlight" or the status pill-button → the pipeline page; no tab. Desktop: header tools after Back; phones: in the header card beside the stage pill |
| F7 | Costs hidden from companies | **Not in** | `sicala.show_costs` (off); amounts omitted on the server; percentages |
| F8 | Owners and admins seat themselves | **Partly** L1716–L1724, L6257–L6274 | "Add me" / "Remove me" on your own Team row; C2 holds |
| F9 | Sícala over the page | **Not in** | The page keeps its width; the panel floats with the overlay shadow |

## What shipped

- **F1 tokens** (`web/src/shared/design-system/tokens.css`; `tokens.spec.ts` pins the new values and
  checks every text pair for AA, which is why four text tones moved: text-tertiary on the raised fill
  was 4.19, danger, ai and neutral on their tints over it 4.41, 4.27 and 4.25).
- **F2** `ProjectBoard.vue` (the column, drag, keyboard, menu), `BoardPage.vue` (count by
  `withTotal`, cards on Show, confirm, archive, restore), `ProjectCard.vue` (the menu's "Archive"; an
  archived card offers every stage). API: `POST /projects/{p}/restore` takes an optional `stage` (one
  transaction with the move: both recorded, or neither); cards carry `canArchive` (the existing
  archive and restore rules); `GET /projects?withTotal=1` adds `meta.total`.
- **F4** `SlateTabs.vue` on the Board, List and Greenlight pages; `NavMenu.vue`'s one "Slate" item
  (`/slate`, or `/projects` for an external), current under all three and on project pages.
- **F5** `Identity/Services/PersonName.php`; `Accounts` (one left join on `profiles`;
  `AccountRef->name` is the shown name, `accountName` the account's), `Profiles::cards()`,
  `UserResource` (`name`, `accountName`), `ListTeamMembers` searches both names; the console sends
  `displayName` beside the account name and shows "Account (shown as Display)". `MemberCard` no
  longer composes a name.
- **F6** `ProjectGreenlightButton.vue` in the header tools after Back (the prototype's order);
  `?tab=greenlight` → `/greenlight/:projectId`; the Greenlight list's rows, notification targets and
  the pipeline page's "Open project" changed with it; Sícala's `open_page` offers the page
  `greenlight-pipeline` (its own company's people only) and no longer the section.
- **F7** `Sicala/Services/CostDisplay.php` decides per request and strips every money field from the
  status, usage, usage calls, the document and auto-fill estimates and the transcription estimate;
  `GET /company` leaves the budget out and `PATCH /company` refuses it (422). Estimates carry
  `percentOfAllowance`; usage rows carry `sharePercent`. The web shows percentages; the console is
  unchanged. Sícala's attachment note says "an estimate" instead of "the cost".
- **F8** `MembersPage.vue` shows the committee button on your own row; API tests prove self-seat,
  self-removal, and C2 for yourself (the API already allowed it; nothing seats anyone automatically).
- **F9** `AppShell.vue` no longer narrows the page; `expectFloating` in the e2e replaces
  `expectBeside`.
- **TD-013** `scripts/check-csp-parity.sh`; `deploy-staging`'s smoke checks run it.
- **TD-010** the staging probe (below); no code.

## Deviations and findings

- **F1:** four text tones moved (above); not in the ruling's list, needed for AA by the ruling's
  surfaces. The borders are not the prototype's (its border equals its raised fill).
- **F2:** the ⋯ menu and the keyboard offer Archived too (plan P3 = A: a drag needs a non-pointer
  way). Archiving a card from the board removes it at once; restoring puts it at the top of its stage.
- **F6 on phones (found in the gate board's screenshots, fixed in `211cf5d`):** the button is not in
  the phone's top bar but whole in the header card beside the stage pill. As a fifth top-bar tool it
  first squeezed its own pill to nothing (fixed by an icon in `6de5199`); the icon then squeezed the
  page title to one letter, which no gate measured (CH-001's shot showed "Look …"). The e2e now
  checks where the button sits and that the top bar keeps room for the title; BR7 breaks it.
- **F7:** personal Sícala keeps its amounts (P1 = A). The cap: nobody can change it in the app while
  the costs are hidden; the console has no setting (**TD-087**, the proposal). Found: a past month's
  usage percent is this month's (**TD-088**).
- **F8:** `staging:seed` seats Olivia (owner), Adam and Leo: a command run by hand on staging only,
  not an automatic seat.
- **Tests changed by the rulings** (not to make code pass): the token pins (F1); the nav lists and
  the external's nav (F4); the Greenlight tab's specs rewritten for the button (F6, in place in
  `projectTab.spec.ts`); the list and notification targets (F6); F3's "no button on your own row"
  (F8); tests of shown amounts now switch the flag on first, each with the default (hidden) asserted
  beside it (F7); `FeatureFlagsTest` accepts a `CH-nnn` chunk in the register's Built column.

## TD-010 — the probe on staging (read only)

`https://dzcir7kfa8py8.cloudfront.net/api/v1/health`, 30 calls a minute per address:

| Run | Start (UTC) | Calls | Header | 200 | 429 |
|---|---|---|---|---|---|
| Spoofed | 00:57:49 | 40 | a different `X-Forwarded-For` on each (`203.0.113.1`–`.40`) | 30 | 10 (`retry-after: 60`) |
| Control | 01:00:35 | 40 | none | 30 | 10 |

The spoofed header never gave a new rate-limit key. TD-010 closed, its wording amended (the proof is
the key, not a log line).

## Tests and break-reverts

New: `ShownNameTest` (3), `SicalaCostsHiddenTest` (5), `ArchiveRestoreStageTest` (6), committee self
cases (3), `open_page` pipeline (1), estimate and transcription hidden/shown; web: `SlateTabs.spec.ts`
(4), the Archived column (5), the Greenlight button (6), the settings page hidden (1), the shell (1),
Team self (1), the phone placement (1). Break-reverts BR1–BR7, all caught (`CH-007-break-reverts.md`).

## Gate board

`CH-007-gate-board.txt` at `211cf5d`: **19 of 19 gates exit 0.** API 1380 passed (9776 assertions);
Larastan, Pint, composer audit clean; web 434 passed (79 files), typecheck, lint, format, i18n
parity, npm audit; contract unchanged; e2e 61 passed, 11 skipped (15.6 m); e2e:dev 61 passed, 11
skipped (16.3 m); web smoke, image build, image smoke, actionlint.

The boards before it, each kept:

| Commit | File | Result | Cause | Fixed in |
|---|---|---|---|---|
| `a0ab4a4` | `CH-007-gate-board-a0ab4a4-e2e-failed.txt` | e2e and e2e:dev failed (12) | The phone header, `withTotal` spellings, Team's state, drag across columns, the pipeline page's width (listed in `6de5199`) | `6de5199` |
| `6de5199` | `CH-007-gate-board-6de5199-contract-failed.txt` | API tests (`OpenApiTest`), contract, e2e, web smoke | The OpenAPI spec and client not regenerated after `withTotal` | `1860a82` |
| `1860a82` | `CH-007-gate-board-1860a82-services-stopped-excerpt.txt` | e2e:dev (28 failed) and image smoke | The local Docker services (Postgres, Redis, S3, Mailpit) stopped at about 03:59 UTC with exit 0, mid-run, not by this session; every failure is a refused connection to 5440. 27 MB, committed as a verbatim excerpt | Services restarted; rerun |
| `1860a82` | `CH-007-gate-board-1860a82.txt` | 19 of 19 | — | — (the F6 phone fix followed) |

## Screenshots

`docs/reviews/CH-007-screenshots/` (230 files: desktop English, phone Spanish, and six phone English
of the sales pages), taken by the final board's e2e at `211cf5d`. The ones the prompt named:

| Screen | Desktop (`desktop-en-…`) | Phone (`phone-es-…`) |
|---|---|---|
| Slate board, Archived collapsed | `ch7-board-archived-collapsed` | same |
| Slate board, Archived expanded | `ch7-board-archived-expanded` | same |
| Slate list | `45-slate-list-archived` | same |
| Slate Greenlight | `p3-05-list` | same |
| The project page with the Greenlight button | `ch7-project-greenlight-start` | same (the button in the header card) |
| The pipeline page | `p3-06-pipeline-page` | same |
| Team | `04-team`, `ch7-team-committee-me` | same |
| My profile with the sidebar | `15-profile` | same |
| Sícala open over a page | `91-sicala-open-page` | same |
| The usage page with costs off | `28-sicala-settings` | same |

## CI, main, deploy

- CI green at `ab2cf54` (the docs commit; jobs api, web, contract, e2e, image, terraform): https://github.com/pedram-kh/prodmee-platform/actions/runs/46364100322
- CI green at `060d856` ("CH-007: CI green and close", run 46367468583); `main` fast-forwarded to it.
- `deploy-staging` for `060d856`, run https://github.com/pedram-kh/prodmee-platform/actions/runs/46370338644:
  **failed at the last smoke check** (below); the services had moved (revision 5). Stopped, not retried.

## Staging walk (Pedram's look; LOOK ruled: on staging, not locally)

https://dzcir7kfa8py8.cloudfront.net · seed accounts in `docs/runbooks/staging.md`. Only what a test
cannot judge: how it looks and feels. Each step names what to look at.

**Desktop, English, as Olivia Reyes (owner, Lumen Pictures):**

1. **F1:** any page: the dark blue surfaces, sidebar, cards and raised fills read as the prototype's.
   Borders are visible but quiet.
2. **F4:** the sidebar has one "Slate" item. The tabs Board | List | Greenlight sit at the top of each
   page, and Slate stays lit under all three and on a project.
3. **F2:** on the Board, the ninth column "Archived" shows only its count. Then:
   - Show it and drag a card in; say no once, then yes.
   - Drag it back onto Development.
   - Does the drag feel right on a long board scrolled sideways?
4. **F6:**
   - Open a project with no pipeline: "Start greenlight" sits after Back. Press it and the pipeline
     page opens.
   - Open Copper Sky: its status pill sits after Back and opens the pipeline page.
5. **F5:** on Team, on project people and in Activity, everyone's name is the profile's display name
   where one is set.
6. **F8:** on Team, your own row has "Add me to the committee" or "Remove me…". Try one, then the
   other, then leave it as it was.
7. **F7:** Sícala's page shows percentages of the allowance, never an amount, and no budget field.
   Ask Sícala "what did that cost?": it answers in percent, or that it cannot say.
8. **F9:** open Sícala over the board: the board keeps its width under the panel.

**Phone, Spanish, as María Soto (member, Lumen Pictures):**

9. **F4:** the menu has one "Slate". The tabs Tablero | Lista | Luz verde fit, and fade at the cut
   edge if any.
10. **F2:** the board's stage bar ends with "Archivados · n". A member cannot archive, so the column is
    read-only.
11. **F6:** open Copper Sky. The top bar shows the title, the icons and the bell. The Greenlight pill
    sits beside the stage pill in the header card; press it to open the pipeline page.
12. **F9:** Sícala on a phone is unchanged, a full-screen sheet.

Not walked: what the tests already prove (the API never sends amounts while the flag is off, nobody
else can archive or restore, the old addresses open the right tab, C2), and the console. I don't sign
in as the platform admin, so Pedram may want to check the console's "(shown as …)" names and the
flag's name there.

## The failed deploy and ruling B (2026-11-30)

Run 46370338644 for `060d856`: the image built, scanned and pushed; migrate "Nothing to migrate";
the services moved to revision 5 (rollout COMPLETED); the web uploaded. Smoke checks: live, health,
the staging marker, the CSP header, **the CSP parity check (TD-013, 10 directives)**, HSTS, both
noindex headers, robots.txt, `files:check-worker` and `scheduler:heartbeat` passed;
`staging:smoke-auth` failed: `/api/v1/me` 200 twice, `/api/v1/projects` 403 twice ("Error from
cloudfront"). The API logged `company.access.denied {"reason":"missing"}`: the check found its
company by the name "Lumen Pictures", found none, and sent an empty X-Company.

Cause (confirmed by Pedram's screenshots): "Lumen Pictures" was renamed "Itaca Films" through the
app. CloudFront unchanged since 2026-11-27; CH-007 changed neither the check nor the middleware.

**Ruling B** (Pedram, 2026-11-30), built in `038e65d`:

- `staging:smoke-auth` uses the one company its account (Olivia) actively owns, read through
  `MyCompanies` (allowlist row X10, the person's own memberships; no new cross-tenant read, no
  tenancy row changed). None or more than one: `FAIL olivia@example.test actively owns n companies`,
  before any call. The checks themselves are unchanged.
- `staging:seed` finds by name, and what changed:

| What the seed finds | By | A person can change it in the app? | Now |
|---|---|---|---|
| The eight people | email | No (`UpdateMeRequest` prohibits `email`) | Unchanged |
| The two companies | name ("Lumen Pictures", "Northlight Studio") | Yes | **By the seed owner** (olivia@, nora@): the one company they actively own, its name left alone; created only when they own none; more than one refused |
| The ten projects | title | Yes | **Created only into a company with no project** (archived ones count); a title not found in a seeded company is a rename or a removal: left alone and listed as "Left alone: …" |
| The showcase | title ("Lumen slate 2026") | Yes | **Created only when the company has no showcase** (archived ones count) |
| Committee seats, people on projects, the co-production, the pipeline | account id, project id, partner company id | No (ids) | Unchanged; the co-production and the pipeline are skipped (not an error) when their project's title is not found |

What I left, and why: on a seed project still found by its title, a re-run still moves it back to
its seed stage, re-adds a seed person removed from it, adds a missing cover, and re-seats a removed
committee member. None of these duplicates anything (the ruling's question); they undo edits, and
the seed is not run on staging in this change (ruling B3). Also: a seed company suspended by a
platform admin is not among its owner's active companies (X10), so a re-run would create a second
one. Both are written here rather than built unasked.

Tests: `StagingSmokeAuthTest` (a rename passes; the company sent is hers; none or two owned fail and
call nothing), `StagingSeedTest` (a re-run after renaming both companies, three projects and the
showcase creates nothing and changes no name; an owner of two companies is refused). Break-reverts
BR8 and BR9a–c, all caught. Gate board 19 of 19 at `038e65d`: `CH-007-deploy-fix-gate-board.txt`
(API 1385 passed, web 434, e2e and e2e:dev 61 passed each). The seed was not run on staging.

### Ruling B, two fixes before the close (Pedram, 2026-11-30)

- **a. A suspended seed company.** The seed's lookup now reads its owners' memberships through
  `AdminCompanies::membershipsOf` (allowlist row X7b, any company status; the row's wording in
  `tenancy.md` names `staging:seed` now) instead of `MyCompanies` (X10, active companies only): a seed
  company a platform admin suspended is still the seed company, and a re-run creates no second one.
  Test in `StagingSeedTest`; BR10 caught.
- **b. TD-089 closed.** Every `echo` into an early-exiting reader (`head -1`, `grep -q`) in
  `smoke-image.sh` (L144, L150, L151, L184, L244) and `smoke-web.sh` (L86) is a here-string. L150–151
  were worse than a flake: inside `if`, a broken pipe makes the condition false, so a present
  `X-Powered-By` or `Server` header could pass. The side-by-side proof is in the break-reverts.

Gate board at `0a63032` (ruling B with both fixes): **19 of 19** (`CH-007-ruling-b-gate-board.txt`):
API 1386 passed, web 434, e2e and e2e:dev 61 passed each, web and image smoke tests (with the
here-strings), actionlint. Docker Desktop was found stopped once more before this run and was
started again (the trap is in the resumption notes).

CI green at `b694e67` (ruling B's board commit; api, web, contract, e2e, image, terraform):
https://github.com/pedram-kh/prodmee-platform/actions/runs/46468583475. (Run 46406114343's image job
had failed on TD-089's race, and its rerun never started: GitHub Actions was blocked by the
account's billing, since fixed by Pedram.) Then "CH-007 ruling B: CI green and close", CI again,
`main`, and `deploy-staging` for `main`'s commit (deploy log).
