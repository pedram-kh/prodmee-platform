# CH-010 — Tasks and Calendar: review

Plan: `docs/reviews/CH-010-plan.md` (`14ea0ee`), cleared by Pedram 2026-12-01: P1–P15 = A with
conditions K1–K6. Built in three parts, each landed and deployed on its own; one walk after Part C.
This file grows with each part.

---

## Part A — Tasks

### What was built (sub-steps A1–A6)

| Sub-step | What | Commit |
|---|---|---|
| A1 | tenancy.md v3.1 (scope C for tasks, task_comments, events, event_invitees, calendar_feeds; X12 the feed lookup; S9 the read-only feed reader) and pii-map v2.5, before any code | `55f1cf9` |
| A2, A5, A6 | Migrations `create_tasks_table`, `create_task_comments_table`, `add_time_zone_to_users` (structure only, additive); `TaskAccess` (one rule for routes, badge, Home, notices, Sícala), `ManageTasks` (compare-and-set move, 409), K2 sweep (`TaskAssignees`), `/tasks` routes (11), `tasks:due-tomorrow` (hourly, K5), Sícala `search_tasks`, `create_task`, `complete_task`, `delete_task`; `users.time_zone`; API tests | `a8ae355` |
| A3, A4 | Web: Tasks in the menu with its count badge (K6), the Tasks page (board, list, detail, quick add, filters, tiles), a project's Tasks tab, Home's "Due this week", My profile's time zone (filled from the browser when empty), task notices' targets, activity texts, EN and ES; specs and the e2e | this part's web commit |

### Prototype coverage, as built

| Feature | Prototype (vJul23) | As built |
|---|---|---|
| Menu item with the open count | In, L1604–L1605 | As the prototype; the badge is new to the design system (§6 "Navigation item") |
| Board by status, list | Partly, L1876–L1912 | Four fixed columns; "by member" is the Person filter (P9); drag, keyboard and ⋯ menu move a card (the prototype cycles a chip, L1920) |
| Detail | Partly (a modal) | A large dialog; full screen on phones |
| Quick add per column | Not in the prototype | T3b: a dashed input at the top of each column; on the project tab, one input (the project preset) |
| Project's Tasks tab | Not in the prototype | The project's tasks as the list, at the end of the tabs |
| Home "Due this week" | Not in the prototype | T3d: at most eight, overdue first, "See all" |
| Time zone on My profile | Not in the prototype | P3: needed for K5 and for the calendar |

### Conditions in Part A

- **K2.** A task on a project is given only to someone who sees it (`TaskAccess::assignable`; 422
  otherwise). Losing access (taken off the project, out of a group, disabled, made external): they no
  longer see the task (404), the task keeps their name, others see "No longer has access", the
  creator gets one `task_assignee_lost_access` notice (the mark clears when access returns). Tests:
  `TaskAccessTest`, `TaskNoticesTest`; break-revert BR4; the e2e walks both paths (refused, then on
  the project and given it, then taken off: 404 for them, the card's note, one notice).
- **K5.** `tasks:due-tomorrow` runs hourly; one notice per task and due date
  (`due_notice_sent_on`, cleared when the due date changes), from 08:00 the day before in the
  assignee's zone, UTC without one; the profile says so (`TimeZoneCard`, its spec). Declared in
  `00-MASTER-ARCHITECTURE.md` §10 (the scheduler), `CLAUDE.md` §7 and `SchedulerTest`. Tests:
  `TaskNoticesTest` (Madrid and Mexico City; a rerun sends nothing); break-revert BR3.
- **K6.** The badge (`GET /tasks/counts`) and Home's block (`GET /tasks?filter[dueWithin]=7`) load
  with the page and refresh on the existing notifications poll (`notificationsStore.onPoll`); no timer
  of their own (specs; break-reverts BR5, BR9). Each is one query on
  `tasks_company_id_assignee_id_status_due_on_index`: `TaskQueryPlanTest` (20,000 tasks, 200 people,
  500 projects; no sequential scan of `tasks`). Plans verbatim: `CH-010-query-plans.txt`.
  **To note:** for a member (not owner or admin), the "projects I see" subquery inside the same
  query scans `projects` of the company (500 rows: 5 kept) — the existing `ProjectAccess` shape, the
  same as the board's. Not new debt; named here for Claude's review.

### Deviations and findings

- **Found by the phone e2e, fixed:** the board's visually hidden quick-add labels escaped the
  board's sideways scroller (no positioned ancestor), widening the phone's page to 1030 px, so taps
  missed (the detail's Save could not be pressed). The board is now their containing block; the
  e2e asserts the phone page never scrolls sideways.
- The phone hides the board's keyboard hint (it named Space on a touch screen; seen in the
  screenshots).
- `notificationsStore.onPoll` runs a listener at once when registered (its comment said so; it did
  not), so the badge and Home's block load with the page.
- The time zone is filled from the browser on the first load after sign-in when empty (P3 "the
  first time it is empty"), not only when My profile is opened; a failed save leaves it empty (UTC,
  as the card says).
- Two existing usage tests used "35 / 40 days ago", which fell into this month on 2026-12-01 and
  failed on `main` too; now "mid last month" (`a8ae355`, noted in its message).
- **The first board (at `c68b118`) failed the e2e gate**, kept verbatim in
  `CH-010-gate-board-c68b118-e2e-failed.txt`: four `slate-tabs.spec.ts` tests (both builds) still
  described the project page's tabs before Tasks (the tab list, End landing on Distribution, the
  last tab's place in the row at 1280). The spec now knows the approved Tasks tab (T3c, design system
  §12): `ALL` ends with Tasks, End lands on it, a partner and an external have none. The checks
  themselves are unchanged; `slate-tabs` 10 passed, then the board again.
- The shell spec's list of menu items gains "Tasks" (the feature, not a test bent to pass); its
  external case still has no Tasks.

### Tests

- API: `tests/Feature/Tasks/*` (TaskAccess, TaskWrite, TaskSchema, TaskFilters, TaskNotices,
  SicalaTaskTools, TaskQueryPlan); MeTest, SchedulerTest, ToolsTest updated. Full suite in the gate
  board.
- Web: `doors/tasks/tasks.spec.ts` (due labels; board counts, quick add, keyboard move with
  announcements, axe; page filters from the address, internal people only, quick add assigns me, a
  409 reloads with its toast; Home's block, its query and its poll), `AppShell.spec.ts` (badge on the
  poll, never for an external; the time zone filled once), `notificationTarget.spec.ts` (task notices),
  `activityText.spec.ts` (task status names), `TimeZoneCard.spec.ts`.
- e2e: `e2e/tasks.spec.ts`, desktop EN and phone ES: 6 passed (run `2026-12-01T03-05-46-593Z`).
- Break-reverts BR1–BR9 all caught: `CH-010-break-reverts.md`.

### Screenshots (desktop EN, phone ES)

`CH-010-screenshots/`: `*-ch10-tasks-board`, `*-ch10-tasks-list`, `*-ch10-task-detail`,
`*-ch10-project-tasks`, `*-ch10-home-due`.

### Gate board, CI, main, deploy

- Gate board at `79259cb`: **19 of 19** (`CH-010-gate-board-a.txt`): API 1468 passed, analyse and
  format clean, audit clean, web typecheck, lint, format, i18n, 469 unit tests, contract, e2e 67
  passed (production build) and 67 passed (dev server), image smoke, actionlint.
- CI run [46575999005](https://github.com/pedram-kh/prodmee-platform/actions/runs/46575999005) at
  `70cb50b`: api, web, contract, image, terraform green; **e2e cancelled at its 30-minute limit**
  after Playwright had printed "67 passed (27.3m)" (the previous runs took 24 to 29 min). The e2e
  job's limit is raised to 40 minutes (`ci.yml`, commented); no test or retry changed.
- CI run [46579730037](https://github.com/pedram-kh/prodmee-platform/actions/runs/46579730037) at
  `a675f65`: **green**, all six jobs (e2e 25 min 6 s). Part A closed by the next commit; CI again at
  it before `main` moves.
- CI run [46582815940](https://github.com/pedram-kh/prodmee-platform/actions/runs/46582815940) at
  `7e324da` (the close): green, all six jobs.
- `main` fast-forwarded to `7e324da` (`git push origin 7e324da…:refs/heads/main`, then
  `git fetch origin main:main`: `0 0`; the main checkout stays on its branch).
- Deployed to staging: run [46586260347](https://github.com/pedram-kh/prodmee-platform/actions/runs/46586260347),
  the three migrations DONE, revision 8, **12 of 12 smoke checks** (deploy log).
