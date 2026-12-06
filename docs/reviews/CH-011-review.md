# CH-011 — Fixes from the staging walk (review)

Status: **Closed** (Pedram, 2026-12-06: the look list X2, X3, X7, X8 done, fine) · Built · Branch `chunk/ch-011-walk-fixes` · Plan `CH-011-plan.md` (short, Mode A) · Rulings
S1, S2, X1–X10 (Pedram, 2026-12-06) · "This prompt is the go": board, push, CI, `main` through the
guard, deploy to staging, `tasks:copy-assignees` on staging with its counts.

PROD-DATA RISK: LOW, as declared. One new table (`task_assignees`); `tasks:copy-assignees`
(`--dry-run`, `--limit`, idempotent) copies each task's one assignee into it. No other existing row
is written; `tasks.assignee_id` and its two notice columns stay, unread (TD-103).

## What we built and why

Pedram walked staging (steps 1–47 of the merged list in `CH-010-review.md`) and the Staging phase
closed (S1). These are the fixes he asked for before phase 4 (S2).

### PROTOTYPE COVERAGE (as built)

| # | What | Prototype (vJul23hh) | As built |
|---|---|---|---|
| X1 | The whole task card opens it; no ⋯ menu; the hint on keyboard focus only | **Partly** (the card opens a modal, L1931; status by a chip, L1920) | The card's click opens the dialog; drag, keyboard or the dialog's status buttons move it |
| X2 | "+ Add a task" | **Partly** (one add bar, L1882–L1889) | A button per column and on the project's Tasks tab; the dialog "New task", the status preset, made on Save |
| X3 | Several people per task | **Not in the prototype** (one assignee) | `task_assignees`; up to three avatars and "+n"; the rules per person |
| X4 | Month: the whole day cell adds; a timed hour | **Partly** (a day click adds, L1991) | The next full hour today, else 10:00; All day a tick box |
| X5 | A colour per event type | **Not in the prototype** | Delivery violet (`--suggested`); hues 30° apart, AA checked |
| X6 | The greenlight button's height | — (a CH-007 control) | As tall as Edit: 40px desktop, 32px phone header; a pill on cards |
| X7 | Collapsible columns | **Not in the prototype** | Both boards; a 48px strip; remembered per person in the browser; Archived collapsed by default |
| X8 | Confirm the start; cancel an empty greenlight | **Not in the prototype** | A confirmation; `DELETE /projects/{id}/greenlight`, a conditional delete |
| X9 | The type tag and a partner icon | **Partly** (one "Coprod" tag, L1708) | The type tag; a Handshake icon named "Co-produced with <names>" (card and list) |
| X10 | The projects subquery | — | TD-104 |

## What shipped

| Commit | What |
|---|---|
| `950272f` | Plan; tenancy.md (scope C, S3 for `tasks:copy-assignees`) and pii-map rows, before the code |
| `3202d24` | X3 (API and web), X1, X2 |
| `d3dd5f4` | X7 |
| `b4862a1` | X4, X5 |
| `24ef873` | X6, X8, X9 |
| `cc21c16` | The X5 test checks hues (found by BR8) |
| `f02ad33` | Review screenshots for X5 and X6 |

- **X3, API.** Migration `2026_12_06_100001_create_task_assignees_table` (structure only):
  composite keys to `tasks` and `company_user` (cascade), unique (`task_id`, `user_id`), indexes
  leading with `company_id`. `TaskAccess`: assignable per person (K2), sees, may edit = any assignee,
  the creator, owners, admins. `ManageTasks`: `assigneeIds` (left out keeps them); each newly added
  person told once, never the actor; a comment tells every assignee and the creator but the commenter.
  Filters by person and by group (any of the people); counts and Home (K6, one indexed query each:
  `CH-011-query-plans.txt`, no sequential scan of `tasks` or `task_assignees` at 20,000 or 100,000
  tasks). The lost-access sweep per person (the creator told once per person); "due tomorrow" per
  person and task in their own zone. The calendar's task layer and the subscribe link per person.
  Sícala's `create_task` and `search_tasks` take and return several people. `tasks:copy-assignees`.
- **X3, web.** Card faces (three and "+n", "Assigned to …" for screen readers, a lost person marked);
  the dialog's assignee checklist; the list's Assignees column.
- **X8, API.** `RunPipeline::cancel`: in one transaction the greenlight row (Submission, open) and the
  intake row are locked, `Untouched::check` (no intake answer or document tick, approver, note even
  removed, vote, quadrant score or document, check-list row, decision-log row), then
  `Transitions::remove` (the only delete of `greenlights`; `GreenlightArchTest` now covers deletes),
  else 409 `greenlight_not_cancellable`. Owners and admins (the pipeline's manager rule). Activity
  `greenlight.cancelled`. Adding a note now takes a shared lock on the greenlight row first, so a note
  and a cancel cannot both win. `can.cancel` in the pipeline answer.
- **X9, API.** `PartnerAccess::partnersOf()` (active partnerships of the company's own projects, with
  the partner names); `partners` on the project card for internal people only (empty for an external
  of the owner and for a partner).

### Deviations and findings

- **BR8 was not caught at first** (`CH-011-break-reverts.md`): the X5 test compared values, and two
  reds pass. Fixed in `cc21c16` (hues at least 30° apart).
- **X6 on phones:** the phone's header tools are the small control height (32px, `PmPageHeader`), so
  the phone's greenlight button keeps `size="sm"` and the pill-button takes the same height; desktop
  is 40px. The e2e compares the button's height with Edit's on both (found when the first version, 40px
  on phones, failed the phone e2e by 8px).
- **X7 on phones:** the collapsed strip had `scroll-snap-align: none` and could not be reached under the
  board's mandatory snap (found by the phone e2e); removed.
- **03-DATA-MODEL** had no section for CH-010's tasks and calendar tables; added as built, with
  `task_assignees`.
- **Contract change by ruling:** `GreenlightIsolationTest`'s expected `can` gains `'cancel' => false`.

## Tests and break-reverts

- API: `TaskAssigneesTest` (6), `CopyTaskAssigneesTest` (2), `GreenlightCancelTest` (4 tests, 7 with their data sets),
  `ConcurrentGreenlightCancelTest` (2: an intake write in flight wins, or the cancel wins; never both),
  `PartnerReadsTest` X9 (1); the CH-010 task tests updated for several people.
- Web: tasks.spec (X1 card and hint, X2, X3 faces, X7), slate.spec (X7), calendar.spec and dates.spec
  (X4), tokens.spec (X5), projectTab.spec (X8a), pages.spec (X8b), productionType.spec (X9).
- e2e: tasks, slate, calendar, greenlight (X6 heights, X8a Cancel then Start, X8b cancel and start
  again), slate-coproduction (X9 card and list, none for the partner).
- Break-reverts BR1–BR11, all caught (BR8 after `cc21c16`): `CH-011-break-reverts.md`.

## Gate board

`CH-011-gate-board.txt`: **19 of 19** at `a50e683` (every gate `exit=0`; end to end 71 passed in each
language order, 17.4 and 17.9 minutes; the image smoke test ran `create_task_assignees_table`).
Full logs in `.gate-board/2026-12-06T03-47-38Z` (local).

## Screenshots

`CH-011-screenshots/` (from the board's run; desktop English, phone Spanish): X1, X3
`ch11-task-card-people`; X2 `ch11-task-new`; X4 `ch11-calendar-new-timed`; X5
`ch11-calendar-types`; X6 `ch11-greenlight-start-height`, `ch11-greenlight-pill-height`; X7
`ch11-board-collapsed`, `ch11-tasks-collapsed`; X8 `ch11-greenlight-confirm`,
`ch11-greenlight-cancel`; X9 `ch11-card-partners`, `ch11-list-partners`. The calendar's two shots are
desktop only (a phone shows the agenda, no month cells).

## CI, main, deploy, `tasks:copy-assignees` on staging

- CI green at `364d3cc`: https://github.com/pedram-kh/prodmee-platform/actions/runs/47608407672 (api,
  web, contract, image, e2e, terraform).
- `main` through the guard: `scripts/fast-forward-main.sh 364d3cc9fdd60c2936aa26db0bd526df6eb3a997` →
  "CI run 47608407672 at 364d3cc…: success. Fast-forwarding main." (`6a36e78..364d3cc`); the main
  checkout `git fetch origin main:main`: `0 0`.
- Deployed: https://github.com/pedram-kh/prodmee-platform/actions/runs/47610545108, revision 12, the
  migration 44.01 ms, 12 of 12 smoke checks.
- `tasks:copy-assignees` on staging: dry run **2** tasks in 1 company; real run **2**; again **0**
  (deploy log).
