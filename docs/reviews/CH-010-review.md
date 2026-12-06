# CH-010 — Tasks and Calendar: review

**Walk: done (Pedram, 2026-12-06; ruling S1).** CH-010's steps (T, K, S) and the merged list. Pedram walked staging, steps 1–47 of the merged list in `CH-010-review.md`; the fixes he asked for are CH-011 (`CH-011-review.md`). The Staging phase is closed.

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

### Screenshots (desktop EN, phone ES; refreshed at `762e6a4`)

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

---

## Part B — Calendar

### What was built (sub-steps B1–B5)

| Sub-step | What |
|---|---|
| B1 | Migrations `create_events_table`, `create_event_invitees_table` (structure only, additive); `EventAccess` (the one rule, K1), `ManageEvents` (activity for project events only, invitation notices), `/events` routes (6: range, add, show, change, delete, invitees); `event_invited`; activity `event.*` (project events only) |
| B2 | Web: Calendar in the menu; the page (Month, Week, Day; ‹ Today ›; Show: All, Mine, a project; the tasks layer, remembered on this device; the type legend); add from a day or an hour; drag to move; the event dialog (form or facts; invitees; Delete) |
| B3 | Phone: the month as an agenda; "+ New event" |
| B4 | Time zones end to end: ranges are the person's own days; times shown and entered in their zone (named in the dialog); DST tests in Madrid, Mexico City and Miami (API and web) |
| B5 | Sícala `list_events` (read, K1) and `create_event` (a proposal; times without an offset are the person's) |

### Prototype coverage, as built

| Feature | Prototype (vJul23) | As built |
|---|---|---|
| Month view | In, L1991 (the producer's month) | Six weeks, Monday first; three chips and "+ n more" |
| Week, day | Partly: the casting door's Day/Week (L6053@304054) | A time grid in the person's zone; all-day row |
| Event types and colours | Partly: casting `EVK` | P10: six types, colours from the status tones |
| Add by a day or slot | Partly: casting "+" per hour | Both views; the filter's project preset |
| Drag to move | Not in the prototype | Month (by day), week and day (to 15 minutes); the dialog's fields for keyboard and phone |
| Tasks layer | Not in the prototype | T5c: open tasks due in the range, opens the task |
| Invitees | Not in the prototype | T5d: told in Prodmee; no accept or decline |
| Phone agenda | Not in the prototype | T5f |
| Year view | — | P12 = A: not built |

### Conditions in Part B

- **K1.** A personal event is seen by its creator and its invitees only: not by owners or admins
  (404), not in the company activity log (no row, and `EventTitles` never names one), not by Sícala
  for anyone else (`list_events` uses `EventAccess`). Only its creator changes it; an invitee reads it.
  Tests: `EventAccessTest` (list, show, change, the activity log, Sícala), `SicalaEventToolsTest`;
  break-reverts BR10 (owners see personal events) and BR11 (a personal event logged); the e2e checks
  it through the API with a member's event and its invitee.

### Deviations and findings

- Found in the screenshots, fixed before the board: the week's hour labels sat about 13 px above
  their lines (now placed by the hour, like the events); a one-hour event showed its wrapped time and
  no title (time and title on one line now); Spanish headings capitalised every word ("Febrero De
  2028"; now the first letter only); a month cell's chip ran past its cell (a `minmax(0, 1fr)` track).
- Found by the e2e's axe check, fixed: the chip's spoken name did not start with its visible text
  (`label-content-name-mismatch`); the visible time and title now come first, the type and project
  after in visually hidden text.
- `PmInput` accepts `type="time"` (the native control).
- `noticesOf()` moved from the tasks notice test to the shared helpers (the calendar tests use it).
- The tasks layer uses the existing task resource (the dashed chip opens the task on the Tasks page).
- The tool registry test and the shell's menu list gain the new tool names and "Calendar".
- **The first Part B board (at `c89810a`) failed one API test**, kept in
  `CH-010-gate-board-c89810a-api-failed.txt`: `TranslationsTest` (the locales must have the same keys)
  — the four Spanish rule messages added for the event fields (`after_or_equal`, `before`,
  `required_if_accepted`, `required_if_declined`) had no English twins. Added; the other 18 gates had
  passed. The board again.

### Tests

- API: `tests/Feature/Calendar/*`: EventAccess (8), EventTime (5), EventWrite (7), EventSchema (3),
  SicalaEventTools (2).
- Web: `doors/calendar/dates.spec.ts` (days, months, weeks, wall time and instants across the DST
  changes), `calendar.spec.ts` (ranges per view, filters, the tasks layer remembered, add from a day
  with the project preset, the phone agenda, the dialog's instants in Madrid on its DST day, a reader
  sees facts only), `notificationTarget.spec.ts` (an invitation opens its day in the person's zone).
- e2e: `e2e/calendar.spec.ts`, desktop EN and phone ES: 6 passed.
- Break-reverts BR10–BR15 all caught.

### Screenshots (desktop EN, phone ES)

`CH-010-screenshots/`: `desktop-en-ch10-calendar-month`, `-week`, `-day`, `phone-es-ch10-calendar-agenda`.

### Gate board, CI, main, deploy

- Gate board at `0ec4690`: **19 of 19** (`CH-010-gate-board-b.txt`): API 1495 passed, web 482, e2e
  69 passed (production build) and 69 (dev server), contract, image smoke, actionlint.
- CI run [46599618371](https://github.com/pedram-kh/prodmee-platform/actions/runs/46599618371) at
  `cef6e2c`: **green**, all six jobs (e2e 31 min 0 s: past the old 30-minute limit, inside the new
  40). Part B closed by the next commit; CI again before `main` moves.
- CI run [46604030439](https://github.com/pedram-kh/prodmee-platform/actions/runs/46604030439) at
  `d1b2e0b` (the close): green. `main` fast-forwarded to `d1b2e0b` (`0 0`).
- Deployed to staging: run [46608160466](https://github.com/pedram-kh/prodmee-platform/actions/runs/46608160466),
  both migrations DONE, revision 9, **12 of 12 smoke checks** (deploy log).

---

## Part C — The subscribe link

### What was built (sub-steps C1–C3)

| Sub-step | What |
|---|---|
| C1 | Migration `create_calendar_feeds_table` (one link per person per company; hash and encrypted copy; `last_used_at`; cascade with the membership); `add_calendar_feeds_allowed_to_company_settings` (P8, on by default; a column default, no row written). `CalendarFeeds` (X12 lookup, the read in S9, K3 after it), `CurrentCompany::asFeedReader` (S9, read-only), `IcsWriter` (RFC 5545, K4), `GET /public/calendar/{token}.ics`, `/me/calendar-feed` (show, make or replace, choose, turn off), the company switch (`calendarFeedsAllowed`) |
| C2 | Web: Subscribe on the Calendar page (icon only on a phone), its dialog (T6d, T6f, T6h), the switch in Settings → Company; 05-SECURITY states the risk (T6f); the staging runbook says a link changes when a domain arrives (T6i) |
| C3 | Tests: `CalendarFeedTest` (8), `IcsWriterTest` (5), `FeedSetterTest` (3); web `SubscribeDialog.spec.ts`; e2e subscribe (desktop EN, phone ES); break-reverts BR16–BR21 |

### Prototype coverage, as built

| Feature | Prototype (vJul23) | As built |
|---|---|---|
| Subscribe link (iCalendar) | Not in the prototype | T6: Pedram's ruling with conditions a–i |
| The company's switch | Not in the prototype | P8 = A |

### Conditions in Part C

- **T6a** one link per person per company (a unique key); the read runs as the person inside S9 on
  every fetch: a project left between two fetches drops its events (test); BR16.
- **T6b** `cal_` + 32 random bytes; SHA-256 and an encrypted copy only; hidden from serialisation;
  never in activity (test).
- **T6c** unknown, malformed, a share token, replaced, turned off, links off, external, disabled
  membership, disabled account, suspended company: one identical answer (status, body and headers
  compared); BR17.
- **T6d** off until made; events only or with my own open task due dates; the address shown again.
- **T6e** the public limiter (60 a minute per address) and the misses counter (20 per 10 minutes per
  address), shared with share links; a known link at most 60 times an hour (P13); every answer
  no-store and noindex (test).
- **T6f** the tenancy rows came first (A1, `55f1cf9`); 05-SECURITY states the risk in plain words.
- **T6g** one meeting at 10:00 in Madrid, Mexico City and Miami either side of their 2027 changes:
  the right UTC instants; all-day events with an exclusive end (tests).
- **T6h** the dialog says Google refreshes slowly; **T6i** the runbook says so for staging's address.
- **K3** `last_used_at` written after S9 has ended, only for a fetch that answered (BR21: first not
  caught, a check added, then caught); no address, no user agent (the columns are asserted).
- **K4** a hostile title (commas, semicolons, a backslash, CRLF with `END:VEVENT`/`BEGIN:VEVENT`,
  a control character) stays one escaped line; lines fold at 75 octets without splitting a UTF-8
  character; a stable UID per item; no description, attendee, organizer, comment or email; BR19.
- **P14** 30 days back to 365 ahead (test).

### Deviations and findings

- **A migration the plan's list did not name**: `add_calendar_feeds_allowed_to_company_settings`.
  P8 = A chose a company setting; it needs a column (structure only, a default, no row written).
- `EventAccess::inDays` is now the one definition of "these days in this zone", used by the range
  route, Sícala's `list_events` and the feed.
- The misses counter is the share links' own (P13 "as public share links"): misses on either count
  together per address.
- The feed's address is built from `WEB_URL` (the web origin proxies `/api`).
- `PublicRoutesTest`'s allowlist gains the feed route; `CompanyTest`'s exact JSON gains
  `calendarFeedsAllowed`; `TenancyArchTest` now also watches `asFeedReader`.

- **The first Part C board (at `9efe885`) failed one API test outside this chunk**, kept in
  `CH-010-gate-board-9efe885-api-failed.txt`: `SalesApiTest` (P2-04) read a pitch's three activity
  rows ordered by `created_at` alone, a whole-second column; three quick requests in one second came
  back in another order. The app's own log orders by `created_at` then `id` (`ActivityLog`, time-ordered
  UUIDs); the test now does the same, its expectation unchanged. Then the board again.

### Screenshots

`CH-010-screenshots/`: `desktop-en-ch10-subscribe-dialog`, `phone-es-ch10-subscribe-dialog`.

### Gate board, CI, main, deploy

- Gate board at `762e6a4`: **19 of 19** (`CH-010-gate-board-c.txt`): API 1511 passed, web 484, e2e
  71 passed (production build) and 71 (dev server), contract, image smoke, actionlint. Its e2e run
  took the chunk's screenshots: every file in `CH-010-screenshots/` is from this commit.
- CI run [46624259809](https://github.com/pedram-kh/prodmee-platform/actions/runs/46624259809) at
  `d530a74`: **green**, all six jobs (e2e 24 min 57 s). Part C closed by the next commit; CI again
  before `main` moves.
- CI run [46628503540](https://github.com/pedram-kh/prodmee-platform/actions/runs/46628503540) at
  `97d8f4e` (the close): green. `main` fast-forwarded to `97d8f4e` (`0 0`).
- Deployed to staging: run [46633354197](https://github.com/pedram-kh/prodmee-platform/actions/runs/46633354197),
  both migrations DONE, revision 10, **12 of 12 smoke checks**; an unknown token answers the generic
  404 with no-store and noindex on staging (deploy log). **CH-010 is on staging; the walk is next.**

---

## The staging walk: everything open, in one list (CH-010 merged with W1–W10, CH-007, CH-008, CH-009)

https://dzcir7kfa8py8.cloudfront.net · seed accounts in `docs/runbooks/staging.md` (the fixed sign-in
code is yours). The seed company is "Itaca Films" on staging (your rename). Only what a test cannot
judge is here: how it looks, reads and feels, and the outside world (a real calendar app, a real
phone). Your own data on staging was not touched; nothing was seeded.

### CH-010: tasks and calendar

**Desktop, English, as Olivia Reyes (owner, Itaca Films):**

| # | Step | Look at |
|---|---|---|
| T1 | The menu: Tasks (with a count once you have open tasks) and Calendar after Slate | The count pill reads well beside Tasks |
| T2 | Tasks: add two tasks in To do by typing at the top of the column; open one; give it a due date tomorrow, High, a project; comment | The card shows "Due tomorrow", the project, the comment count; the dialog reads clearly |
| T3 | Move a card by drag, then with the keyboard (Space, →, Space), then with its ⋯ menu | Each move feels right; the screen reader line (if you use one) |
| T4 | List view; filters Person (Me, Everyone, Maria), Project, Overdue only | The table and the tiles |
| T5 | A project page: the last tab "Tasks"; add one there | It lands on that project, assigned to you |
| T6 | Home | "Due this week" shows the task due tomorrow; "See all" opens Tasks |
| T7 | My profile: Time zone | Filled from your browser; try another and back |
| T8 | Give Maria a task on a project she is not on | Refused ("does not see the project"); put her on it, give it, take her off: the card says "No longer has access", and you get one notice (K2) |
| K1 | Calendar: Month; a day's number adds an event; make a Shoot on a project and a personal event inviting Leo | The type colours and legend; "Personal (only me and invitees)" |
| K2 | Drag the shoot to another day; Week and Day; an hour adds a timed event | Times in your zone, named in the dialog; the red now line |
| K3 | "Task due dates" on | The dashed due chips; they open the task |
| K4 | As Maria (another member), and as you the owner | Leo's and Maria's personal events are never visible to you; Leo sees the one he was invited to |
| S1 | Calendar → Subscribe: events only; Make my link; Copy | The notes (Google is slow; the risk line in amber) |
| S2 | Add the link in Google Calendar (Other calendars → From URL) and in Apple Calendar | Your events appear (Google can take hours); times right in your zone; personal events show; nothing but titles and project names |
| S3 | Switch to "Events and my task due dates" | Due dates appear in the calendar app after its next refresh |
| S4 | Replace link; the old one in the calendar app | It stops (the app shows an error or keeps its last copy); the new one works |
| S5 | Settings → Company → Calendar: turn links off, then on | Off: the link stops and the dialog says links are off; on: it works again |

**Phone, Spanish, as María Soto (member):**

| # | Step | Look at |
|---|---|---|
| TM1 | Tareas: the column strip; move a card with ⋯ | One column at a time; nothing scrolls the page sideways |
| TM2 | A task's detail | The full-screen sheet; Guardar reachable |
| TM3 | Calendario | The agenda for the month; "Nuevo evento"; the subscribe icon |
| TM4 | Headings in Spanish | "Febrero de 2028", "Jueves, 10 de febrero" (only the first letter capital) |

### Carried over (open since CH-007 to CH-009, unchanged)

**Desktop, English, as Olivia Reyes (owner, Itaca Films), unless named:**

| # | Step | Look at |
|---|---|---|
| W1 | Open the address signed out; switch to Spanish and back | The "Staging" notice above the sign-in form, both languages |
| W2 | Sign in with the fixed code | The board with its projects and covers |
| W3 | Sign out; ask for a code; type a wrong one | "That code didn't work" |
| W4–W5 | As the platform admin: set up the authenticator; next time, the fixed code is refused where it asks for the authenticator's | The console opens only on the app's code |
| W6 | In the console, suspend Northlight Studio; on the phone (Spanish) as Nora try the board and Sícala; restore it | Nora cannot work while suspended; can after. In the console, the companies' owners read "Account (shown as Display)" (CH-007 F5) |
| W7 | Create a project; upload a cover and a PDF; open the PDF; upload a short video and play it | Uploads straight to storage; the cover on the card; the video plays |
| W8 | Ask Sícala about your projects, then something long (a 2,000-word synopsis) | A real answer; the long one passes 30 s and ends cleanly. Sícala floats over the board, which keeps its width (CH-007 F9) |
| W9 | Copper Sky's greenlight: score the quadrants as a committee member (leo@), move it to the vote, vote (adam@, olivia@) | The stages, votes and the log. On the board card and the project page, the pill reads "Greenlight · In progress", then "Greenlight · Greenlit", with the gavel (CH-009 F10) |
| W10 | Open your showcase (it was "Lumen slate 2026"), copy its client link, open it privately | It opens without signing in; no sideways scroll on the phone; no production type anywhere on it |
| C1 | Any page | The blue-tinted dark surfaces read as the prototype's; borders quiet but visible (CH-007 F1) |
| C2 | The sidebar's one "Slate"; Board, List and Greenlight as tabs | Slate lit under all three and on a project (F4) |
| C3 | The board's ninth column "Archived" (count only); Show; drag a card in (say no, then yes); drag it back to Development, on a board scrolled sideways | The drag feels right (F2) |
| C4 | A project with no pipeline: "Start greenlight" after Back; press it | The pipeline page opens (F6) |
| C5 | Team, project people, Activity | Everyone's name is their profile's display name where set (F5) |
| C6 | Team: your own row's "Add me to the committee" / "Remove me…" | Try both; leave it as it was (F8) |
| C7 | Sícala's page; ask "what did that cost?" | Percentages only, no budget field; Sícala answers in percent or says it cannot (F7) |
| G1 | Team: New group "Mexico"; put Maria and Leo in it; rename it; look at their rows | The Groups section reads clearly; the chips on their rows (CH-008) |
| G2 | A project neither is on: People tab, "Add a group", Mexico | Both listed once, "via Mexico"; no remove × on them; the Groups block below |
| G3 | Board: More filters, Group: Mexico | Only the projects Mexico is on |
| G4 | As Maria (phone, Spanish) | She sees that project; after you take Mexico off it (People tab), she no longer does |
| P1 | Edit a project: "Production type", Service; open it | Details shows "Production type: Service" under Budget; the card's tag reads "Service" (CH-009 F11) |
| P2 | Invite Northlight to a Proprietary project with its code | The box "Also set production type to Co-production" is ticked; after inviting, the card says "Coprod" |
| P3 | Board: More filters, "Prod type" | The three types; "Coprod" cards match Co-production |

**Phone, Spanish, as María Soto (member, Itaca Films):**

| # | Step | Look at |
|---|---|---|
| M1 | The menu's one "Slate"; Tablero, Lista, Luz verde | The tabs fit, fading at a cut edge (F4) |
| M2 | The board's stage bar ends "Archivados · n"; a member's Archived is read-only | (F2) |
| M3 | Copper Sky: the top bar shows the title, the icons and the bell; the pill "Luz verde · En curso" beside the stage in the header card; press it | The pipeline page opens (CH-007 F6, CH-009 F10) |
| M4 | Sícala | Unchanged: a full-screen sheet (F9) |
| M5 | Team: your row shows "Mexico" (after G1); More filters has "Grupo" with Mexico only | (CH-008 P5, P6) |
