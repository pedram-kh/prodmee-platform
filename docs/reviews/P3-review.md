# P3 — Greenlight — review

Status: Closed (push cleared 2026-11-27) · Branch `chunk/p3-greenlight` from `main` = `41afcdb` · Plan
`P3-plan.md` (cleared 2026-11-27 with P1–P12 and C1–C6) · Pushed on Pedram's "go".

PROD-DATA RISK: NONE. Ten new empty tables; two structure-only changes to `project_documents` (the
`greenlight` collection in its check, and `unique(company_id, id)` for the quadrant documents' key; the
P2-05 precedent). Migrations write no row (`ArchTest`). Pedram's dev database: only `php artisan
migrate` before the walk.

## Commits

| Commit | What |
|---|---|
| `8f6ada8` | Inventory and plan |
| `d31cec4` | Rulings and clearance recorded; PROCESS v1.6 (C5) |
| `a4ed2d1` | A1: config, ten tables, models, schema tests, tenancy and pii-map rows |
| `0a241ad` | A2: the committee (API), five notification types, the greenlight activity events, C3 |
| `5c19c14` | A3–A6: the pipeline (API) |
| `fa5b0b9` | B1–B2: Sícala's sixteen greenlight tools (API) |
| `85295be` | A7–A8 and B3 (web), DESIGN-SYSTEM §11 |
| (docs) | This review, break-reverts, gate boards, screenshots, change log, tech debt, resumption |

## What shipped

### Prototype coverage, as built

| Feature or screen | Coverage | As built |
|---|---|---|
| The pipeline of one project (six stages, stepper) | Partly | The project page's last tab, Greenlight (P8 = A), and the pipeline-only page `/greenlight/:projectId` for approvers and committee members not on the project (C1); the prototype's modal L6514–L6734 |
| The Greenlight button and its status | Partly | The tab's label carries the status pill from the status table (C4); `passed` reads "Not approved" |
| Submission and intake, approvers | In the prototype | L6597–L6619; the move needs the six required answers and an approver at both stages |
| The intake form | In the prototype | L6106–L6169; prefill of genre, logline, company (L6082–L6084); no "Step n" (P7 = A) |
| Initial review, Gut-check | In the prototype | One yes passes (L6317) |
| Four-quadrant analysis | In the prototype; files Partly | Scores, notes; files are project documents of the internal `greenlight` collection (P6 = A); the vote opens with all four scored, enforced on the server for the route and Sícala |
| Ready, the 22-item check-list, needs development | In the prototype | L6643–L6661, L6195–L6252; flags never block |
| The committee vote, dossier, Greenlit, Reopen | In the prototype | Reopen in a new round (P3 = A) |
| Voting, close early | In the prototype, with P3's quorum | Close after one vote at approver stages; at Quadrant and Committee more than half the current pool |
| Not approved, Reconsider | In the prototype | A new round at the stage (P3 = A) |
| Decision log, notes | In the prototype | The whole log, newest first (the prototype showed six) |
| The committee (Team page) | In the prototype | Chip and owner/admin add/remove; no silent seed (L6260 not built) |
| A Greenlight page in the navigation | Not in the prototype | P9 = A |
| Notifications | Not in the prototype | Five types; wording without the title (P11 = A, TD-077) |
| Feed announcements | Not built | P1 = A, TD-076 |
| Sícala's greenlight abilities | Partly | 2 reads, 14 proposals; every write a card the person confirms |

### Rulings and conditions, and how each was met

- **P1–P12:** as ruled; see the plan. P3's quorum ruling: `Voting::close`, `CloseVoteTest` (test and
  every-way-but-one test), BR18.
- **C1** (pipeline-only viewer): `GreenlightAccess` + `GreenlightProjects` (the allowlist: title,
  format, genre; the intake's prefill only for insiders); `PipelineView` shapes `project` with five
  keys; the quadrant documents' URL route checks the link and the collection. `GreenlightIsolationTest`
  (8 tests): the allowlist, no logline or notes in the answer, the project's own routes all 404, a
  quadrant document opens and a scripts document does not, an external and another company 404, a
  partner with edit 404 and cannot upload into the collection, an approver who became an external 404,
  an approver of one pipeline does not see another. BR11, BR19.
- **C2** (a pool is never emptied under a live vote): approvers (`RunPipeline::removeApprover`, after
  Submission) and the committee (`ManageCommittee::remove`, while a Quadrant or Committee vote is open):
  409 `greenlight_pool_empty`; tests in `PipelineStepsTest` and `CommitteeTest`, each with its
  every-way-but-one test. BR16, BR17.
- **C3:** `NotificationConfigTest` (every type has its defaults row and its mail strings in EN and ES;
  the config lists no unknown type).
- **C4:** status pills only from `status.ts` (`greenlight`, `greenlightVote`, `greenlightScore`,
  `greenlightResult`, `greenlightProgress`; `status.spec.ts`); nothing existing removed or moved; the
  tab and the pages in DESIGN-SYSTEM §11 "Greenlight (P3)". **Open:** C4 says "the project page and
  card": the board's project card shows no greenlight status (the plan and P2 = A added nothing to the
  card). Question Q1 below.
- **C5:** PROCESS v1.6; the swapped order ran the e2e suite on the build only.
- **C6:** two places where the build had to go beyond the plan's letter are below (deviations 1 and
  2); neither is a data risk; both are additions with tests.

## Tests

- API (Pest): 1269 passed at `fa5b0b9` (board numbers below). Greenlight: `GreenlightSchemaTest`,
  `CommitteeTest`, `PipelineFlowTest`, `DecideStageTest`, `CastVoteTest`, `CloseVoteTest`,
  `ReopenReconsiderTest`, `PipelineStepsTest`, `GreenlightIsolationTest`, `GreenlightListTest`,
  `GreenlightArchTest`, `GreenlightToolsTest`; `Concurrency/ConcurrentGreenlightTest` (two votes, a vote
  as the stage closes, a close waiting on a vote, two closes; two processes); `Platform/NotificationConfigTest`.
- Web (Vitest): 408 passed; greenlight specs `pipeline.spec.ts`, `dialogs.spec.ts`, `pages.spec.ts`,
  `projectTab.spec.ts`, `notificationTarget.spec.ts`, `status.spec.ts`, the Team page spec.
- e2e `greenlight.spec.ts`: desktop EN and phone ES (and swapped): intake to greenlit with three people,
  a Not approved at Gut-check and Reconsider, quadrant files, Mia's pipeline-only page and 404 on the
  project, the check-list dialog, the owner's committee vote through Sícala (a card confirmed), an
  external without the tab; axe on the tab, the dialogs, the list and the page; no sideways scroll.

## Break-reverts

Twenty, all caught: `P3-break-reverts.md`.

## Gate board (PROCESS v1.6, C5)

- **Normal order, every gate: 19 of 19 at `85295be`**, clean tree (`P3-gate-board.txt`; full logs
  `.gate-board/2026-11-27T02-01-12Z`): API 1269 passed (9167 assertions); Larastan no errors; web unit
  408 passed (77 files); e2e on the build 61 passed, 11 skipped (15.0 m); on the dev server 61 passed,
  11 skipped (15.8 m); contract, image and web smoke tests passed.
- **Swapped order, e2e on the build only** (C5), same commit (`P3-gate-board-swapped-e2e.txt`): 61
  passed, 11 skipped (15.1 m), `e2e: exit 0`. The wrapper's last line `exit= (npm run e2e)` is empty
  (a pipeline's status read in the wrong shell); the suite's own `e2e: exit 0` line is the one to read.
- Screenshots (`P3-screenshots/`, desktop EN and phone ES, `p3-01` … `p3-09`): a separate run of
  `greenlight.spec.ts` with `PRODMEE_E2E_SHOTS`, 6 passed.

### Final gate board (after Pedram's look, at `2e13ddf`)

- **Normal order, every gate: 19 of 19 at `2e13ddf`**, clean tree (`P3-final-gate-board.txt`; full logs
  `.gate-board/2026-11-27T06-05-15Z`): API 1278 passed (9215 assertions); Larastan no errors; web unit
  417 passed (78 files); e2e on the build 61 passed, 11 skipped (15.6 m); on the dev server 61 passed,
  11 skipped (16.1 m); contract, image and web smoke tests passed.
- **Swapped order, e2e on the build only** (PROCESS v1.6), same commit, clean tree
  (`P3-final-gate-board-swapped-e2e.txt`): 61 passed, 11 skipped (15.4 m), no failure; `e2e: exit 0`
  and the runner's own `exit=0 (npm run e2e)`.
- The board at `85295be` above is kept as the record before the walk.

## Deviations and honest limits

1. **A new upload guard in the Slate's documents routes** (C6): adding the `greenlight` collection let a
   partner with edit upload into it (found by `GreenlightIsolationTest`). The upload and confirm routes
   now refuse a collection the person's audience does not see (422). Every collection before P3 is seen
   by every audience that may upload, so nothing changed for them; the Documents, Coproduction and
   Depth suites pass unchanged.
2. **`project_documents` gained structure**: the `greenlight` value in its collection check and
   `unique(company_id, id)` (the composite key the quadrant documents need). Structure only; the plan
   named the collection (P6 = A) but its risk line said no existing table changes. P2-05 widened the
   same check.
3. **Tests that pin lists were updated for the new rules, not to pass:** `AudienceAllowlistTest` (the
   ruling now: partners and externals never see `greenlight`), `ToolsTest` (forty tools), the e2e
   `slate-tabs.spec.ts` (Greenlight is the last tab; partners never see it), the Team page spec (the
   committee chip), `AppShell.spec.ts` (the nav item).
4. **A3–A6 landed as one commit**, built and tested together; each step's tests are listed above. The
   Team page's committee UI (A2) came with the screens (A8).
5. **`{glProject}` is resolved in the controller, not by a route binding**: Scramble named the path
   parameters wrongly with a non-model binding; the rule (GreenlightAccess) is the same.
6. **The spec export needs more than PHP's 128 MB**: `composer openapi` runs with 512 MB.
7. **Quadrant files attach by the upload's id** (`uploadId`), and only files of the `greenlight`
   collection (C1); picking an existing project document (P6's option) is not offered.
8. **The project page's primary stays "Share with client"** (§6); the pipeline's main action is Soft
   there and the primary on the pipeline-only page.
9. **No committee button on your own Team row** (rule F3); an owner is seated by another owner or admin.
10. **`PipelineResource` is an open object in the spec**; the web types it in `doors/greenlight/types.ts`
    (TD-078). The list has no paging ("Showing n of n"). No cover on the list (C1).
11. **Sícala's tools accept a numeric string for `round`** (the scripted e2e model sends strings; the
    real model sends the schema's integer).
12. **Not built:** the prototype's "Edit committee" inside the vote block (the Team page manages it); a
    greenlight status on the board's project card (Q1).
13. The intake's answers are a jsonb object; Postgres orders its keys; the web shows them in the form's
    order.

## Pedram's walk (2026-11-27) and the fixes

W1–W5 done. Claude's prompt "P3 GREENLIGHT — WALK RESULT AND FIXES"; built in `4651ac2`.

| # | Finding / ruling | As built | Proof |
|---|---|---|---|
| F1 | The "Coprod" tag stretched the header card's width (since CH-001) | A chip sized to its word (`ProjectHeaderCard.vue`) | e2e `slate-coproduction.spec.ts`: the chip is under 40% of the header; with the rule taken out the desktop run fails (`Expected: < 374.4 / Received: 886`, run `2026-11-27T05-38-26-144Z`) |
| F2 | A Success button (§6) for approve and advance, Greenlight only | `PmButton` variant `success`; tokens `--success-subtle`, `--success-text`, `--success-line`; every yes vote, "Intake complete, to Initial review", "Send to the greenlight committee"; no = Danger, Abstain = Ghost | `tokens.spec.ts` (7.65:1 on its fill; at least 8.47:1 on every surface), `PmButton.spec.ts` |
| F3 | The "no" vote reads "Don't approve" / "No aprobar" everywhere | Buttons, vote pills, dossier, Sícala's cards (`greenlight.votes.no`); the activity line reads it too | `pipeline.spec.ts`, e2e |
| F4 | "Approvers · n of m voted", "Waiting for … to vote." | Names that still count and have not voted, joined by `Intl.ListFormat` ("Ann, Ben, and Cid"; "Ann, Ben y Cid"); no line once all voted | `pipeline.spec.ts` |
| F5 | Check-list notes as a growing text area | `field-sizing: content` with a height fallback; line breaks kept read-only; 2000 | `dialogs.spec.ts`, e2e (taller with three lines) |
| F6 | "Send to committee" always shown at Ready and in the check-list's footer | Disabled with "n items left to answer" (`aria-describedby`) until the 22 are answered | e2e: disabled with "1 item left", enabled after, both places |
| F7 | The greenlight status on board and list cards (review Q1 = B) | `ProjectResource.greenlight` {status, stage} for internal people only; `GreenlightCardPill` under the label row (board) and after the Coprod chip (list); nothing moved | `CardStatusTest` (internal, none, external, partner, client), `ProjectCard.spec.ts`, e2e |
| D1–D7 | Each person's own quadrant score (Pedram's ruling) | `greenlight_quadrant_scores` (unique per pipeline, quadrant, person); insiders and committee members score their own; everyone's shown by name with a count line; the vote opens when each quadrant has a score by someone who still counts; Sícala scores the person's own and reads all | `QuadrantScoresTest` (5), `GreenlightSchemaTest`, `GreenlightToolsTest`, `quadrants.spec.ts`, e2e; **BR20** |

**D7, what the migration does:** `2026_11_27_100002_per_person_quadrant_scores` creates
`greenlight_quadrant_scores` and **drops `greenlight_quadrants`** (the shared score, note and
`scored_by`). It writes no row. In a dev database the shared scores already entered are discarded with
the table and must be entered again; quadrant documents, votes and everything else are untouched.

**Found while building:** a click right after typing in a note was lost (the note's save on blur
disabled every button, so the click that ended the edit did nothing; seen in the e2e). Writes in the
check-list and the quadrants now run one after another, and the buttons stay enabled while a save is in
flight (a unit test: a note's blur then a Yes saves both, in order).

**Changed tests (the new rules):** `GreenlightIsolationTest` (a committee member not on the project now
scores, D2; `can.score`); `PipelineStepsTest` (a quadrant's `mine` and `tally`); the e2e for the new
shapes and wording.

**Gates after the fixes** (at `4651ac2`, before the final board): API 1278 passed; Larastan no errors;
web 417 passed (78 files); typecheck, lint, format, i18n, contract passed; `greenlight.spec.ts` 6 passed
(desktop EN, phone ES; run `2026-11-27T05-40-28-490Z`), screenshots refreshed from it. The full gate board
runs once at the final commit, after Pedram's look.

## Close

Pedram's walk done and his look after the fixes done, all ok; Pedram's "go" on 2026-11-27 after the
final board at `2e13ddf` and the docs commit `bda43e0`. Pushed; CI at the pushed commit and the run URL
follow in "P3: CI green and close".

CI green at `53df3f4`, all five jobs: https://github.com/pedram-kh/prodmee-platform/actions/runs/45974219571 (e2e 24m12s, api 4m02s, image 3m24s, web 3m00s,
contract 1m24s). `main` is fast-forwarded to "P3: CI green and close" after CI is green at it.

## Questions

- **Q1 (C4):** answered by the walk's F7 = B: the board's and the list's cards show the pill (built).

## Tech debt

TD-076 (feed announcements, phase 5), TD-077 (notification text without the title), TD-078 (type
`PipelineResource` in the spec).

## Walk (one, at the end)

See `P3-walk.md`.

_Provenance: drafted by Claude Code_
