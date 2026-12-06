# CH-011 — Fixes from the staging walk: plan

Status: short plan, Mode A (a new table and a data command). Rulings: Pedram 2026-12-06 (S1, S2,
X1–X10). No stop unless a finding contradicts a ruling.

## What we are building and why

Pedram walked staging (steps 1–47 of the merged list, 2026-12-06). The Staging phase closes (S1);
these are the fixes he asked for before phase 4.

### PROTOTYPE COVERAGE

| # | What | Prototype (vJul23hh) | As planned |
|---|---|---|---|
| X1 | The whole task card opens it; no ⋯ menu; the keyboard hint only on keyboard focus | **Partly** (the card opens a modal, L1931; status by a chip, L1920) | Drag, keyboard and the dialog move a task; the menu goes |
| X2 | "+ Add a task" opens the dialog with the column's status | **Partly** (one add bar, L1882–L1889) | A button per column; created on Save (replaces T3b's inline add) |
| X3 | Several assignees per task | **Not in the prototype** (one assignee) | `task_assignees`; avatars, up to three and "+n" |
| X4 | Month: the whole day cell adds; a one-hour timed event by default | **Partly** (a day click adds, L1991) | All day is a tick box |
| X5 | A distinct colour per event type | **Not in the prototype** (no types in the producer door) | Delivery moves from the accent red to the AI violet tone |
| X6 | The greenlight button as tall as Edit and Archive | — (a CH-007 control) | The same control height; a pill on cards |
| X7 | Collapsible columns on both boards | **Not in the prototype** | A narrow strip, remembered per person in the browser |
| X8 | Confirm before starting a greenlight; cancel an empty one | **Not in the prototype** | A conditional delete with a concurrency test |
| X9 | The production type and a partner icon on cards | **Partly** (one "Coprod" tag) | Two marks: the type, the partners |
| X10 | Tech debt for the projects subquery | — | TD row |

**PROD-DATA RISK: LOW.** A new table; `tasks:copy-assignees` (`--dry-run`, `--limit`, idempotent)
copies each task's one assignee into it. Staging holds test data only; no production exists. No other
existing row is written; `tasks.assignee_id` stays (TD-103 drops it later).

## Moves under Rule 0 (DESIGN-SYSTEM §12)

- The task card's ⋯ menu is removed (X1, Pedram's ruling): status moves by drag, keyboard or the dialog.
- The inline quick-add inputs become "+ Add a task" buttons (X2).
- A column on both boards can be collapsed by the person (X7); nothing is hidden by default except
  Archived, which was already collapsed to its count.
- The card's "Coprod" tag means the production type only; partners get their own icon (X9).

## Sub-steps (each green on its own)

1. tenancy.md and pii-map rows (done first, `CH-011-plan` commit).
2. X3 API: migration, model, `TaskAccess` (assignable per person; sees; may edit = any assignee,
   creator, owners, admins), `ManageTasks` (assign several; notices per person), filters, counts
   (K6: one indexed query), `TaskAssignees` sweep per person, due tomorrow per person, the calendar
   layer and the feed, Sícala's `create_task` and `search_tasks`; `tasks:copy-assignees`.
3. X3 web and X1, X2, X7 (Tasks board; Slate board for X7).
4. X4, X5 (calendar); X6, X9 (Slate); X8 (greenlight, API and web).
5. X10 and the docs.

## Tests and break-reverts (by name)

- `TaskAccessTest`, `TaskWriteTest`, `TaskNoticesTest`, `TaskFiltersTest`, `TaskSchemaTest`,
  `SicalaTaskToolsTest`, `TaskQueryPlanTest` updated for several people; `CopyTaskAssigneesTest` (dry
  run, real run, again; `--limit`). Break-reverts: an assignee who does not see the project accepted;
  "due tomorrow" once per task instead of per person; the lost-access notice once per task instead of
  per person; an assignee not allowed to edit.
- `GreenlightCancelTest` (only at Submission with nothing entered; owners and admins; activity; a
  concurrent intake write wins or the cancel wins, never both). Break-revert: cancel allowed with an
  approver named.
- Web specs: the card opens on click, no menu, the hint only on keyboard focus; "+ Add a task" opens the
  dialog with the status; avatars "+n"; collapsing columns remembered; the month cell adds a timed hour;
  the greenlight confirmation; the partner icon's name. e2e updated (tasks, calendar, slate).

## Translation keys

`tasks.card.more` ("+{n}"), `tasks.detail.assignees`, `tasks.board.add`, `board.collapse`,
`board.expand`, `greenlight.start.confirm*`, `greenlight.cancel*`, `slate.card.partners`, activity
`greenlight.cancelled`; EN and ES.

## Deploy-log entry (draft)

`CH-011 · main <sha> · migration create_task_assignees_table (structure) · tasks:copy-assignees on
staging: dry run n, real run n, again 0 · smoke checks`.
