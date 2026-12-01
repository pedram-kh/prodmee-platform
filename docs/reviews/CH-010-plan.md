# CH-010 — Tasks and Calendar (plan; no code)

Status: Plan, waiting for clearance · Branch `chunk/ch-010-tasks-calendar` from `main` = `0dc4fb2` ·
Mode A (new company-owned tables, a new public token-addressed read and its setter, notifications,
a scheduled command, Sícala tools) · Rulings T1–T11 (Pedram, 2026-12-01) · Inventory
`CH-010-inventory.md` · Reference `docs/reference/prodmee-6doors_vJul23hh.html` (lines below are in it).

PROD-DATA RISK: NONE in this step (docs only). When built: new company-owned tables and one nullable
column on `users` (`time_zone`); no existing row written by any migration.

## What we are building and why

A production company runs on deadlines that belong to people and projects: "send the cut to the
broadcaster by Friday", "chemistry test Tuesday at 10". Today Prodmee has projects, people and
documents but nowhere to say who does what by when, or what happens on which day. **Tasks** give each
person a list of what is theirs (their starting view), on a board by status or a list, with the
project they belong to; a task can be added by typing a title at the top of a column, and its project
shows it on a Tasks tab. **The calendar** shows the company's events (meetings, shoots, deadlines,
deliveries) by month, week or day, with task due dates as a layer; a person can invite colleagues to
an event; every time is shown in the person's own time zone. **A private subscribe link** lets a
person see their Prodmee calendar in Google, Outlook or Apple Calendar, read-only. Everything stays
inside the company: never an external, never a partner company, never a public page except that one
link.

### PROTOTYPE COVERAGE

| | Feature | Prototype (6doors vJul23hh) | Notes |
|---|---|---|---|
| T2 | Tasks: title, assignee, project, due, priority, status, comments | **In** L1835–L1851, L1931–L1960 | Assignee by person (id), not by name; description kept (it is in the prototype) |
| T2 | Board by status, list, detail panel | **Partly** L1876–L1912 (by member, by status, list; detail modal) | "By member" is not in T2: offered as a filter instead (P9). **Drag between columns: Not in the prototype** (it cycles a chip, L1920): T2 asks for drag; we reuse the project board's three ways (drag, keyboard, ⋯ menu) |
| T2 | The menu's open-task count | **In** L1604–L1605 | A nav badge is new to the design system (§11) |
| T2 | Overdue marked | **In** L1853–L1858 | One definition (the prototype has three): due date before today **in the person's zone**, not done |
| T3a | "My tasks" first; filters person, project, group, overdue | **Not in the prototype** (no filters, L1876) | Pedram: a person's own list is where the day starts |
| T3b | Quick add at the top of a column | **Partly** L1882–L1889 (one bar above the board) | Per column: the column's status (and, filtered by a person, that person) |
| T3c | A project's Tasks tab | **Not in the producer door**; the casting door has a project Agenda tab (L6053@310425) | §11 and §12: a tab added at the end; nothing existing moves |
| T3d | "Due this week" on Home | **Not in the prototype** (no home widgets) | The person's own tasks due within seven days, overdue first |
| T3e | In-app notices (assigned, due tomorrow) | **Not in the prototype** (toasts only) | New notification types; mail stays off while `mail.outbound` is off |
| T4 | An event: title, date, optional time, optional project, type and colour | **Partly**: producer L1978–L2052 (no type); casting `EVK` (L6053@~302900, six types) | Types proposed in P10; "no project" = personal to its creator (L2014 "Personal · only me") |
| T5a | Month, week, day; filter all, mine, a project | **Partly**: producer month only (L1991); casting Day/Week/Month/Year and project chips (L6053@304054) | Year not proposed (P12) |
| T5b | Add by clicking a day or a slot; drag to move | **Partly**: casting "+" per hour and day click (no drag, no edit) | Drag and edit are new |
| T5c | Task due dates as a layer | **Not in the prototype** | Off/on per person, remembered |
| T5d | Invite team members | **Not in the prototype** (casting hint "unless you invite them", no invite) | Appears on their calendar; an in-app notice; no accept or decline |
| T5e | Each person's time zone; all-day events | **Not in the prototype** (local noon, UTC date bug L1934) | `users.time_zone` (P3) |
| T5f | Phone: an agenda list | **Not in the prototype** (smaller cells only, L1386) | Agenda by day on phones |
| T6 | A private subscribe link (iCalendar) | **Not in the prototype** | Pedram's ruling with Claude's conditions a–i |
| T8 | Sícala: create, complete, delete a task; create an event; reads | **In** L3101–L3105, L3177–L3178 | As proposals confirmed by the person (the prototype deletes without asking) |
| T9 | Not now (custom columns, checklists, …) | — | Tech-debt rows TD-090 … TD-099, each with what it would take |

## Who sees and who changes what (proposed; P1, P2)

- Never an external or a partner company's people (T7): every route answers 403 to them; the menu
  items are hidden; Sícala's tools are not offered.
- **A task on a project** is seen by everyone **internal** (owner, admin, member) who sees the
  project: `ProjectAccess::visible` and `OnProject`, groups included. **A task without a project**:
  every owner, admin and member of the company (P1 alternative B: only its assignee and creator).
- Change a task (title, description, due, priority, project, assignee): its creator, its assignee,
  the company's owners and admins. Move its status and comment: anyone who sees it. Delete: its
  creator, owners and admins (soft delete).
- **A project event** is seen by the internal people who see the project, and by its invitees.
  Invitees of a project event are offered only from the people who see the project (nobody learns a
  project's name through an invitation). **A personal event** (no project) is seen by its creator and
  its invitees (any owner, admin or member).
- Add an event to a project: whoever may update the project (owners, admins, members on it). Change,
  move or delete: its creator, owners and admins; invitees read only.

## Tables (new; structure only; scope C; every index starts with `company_id`)

- **`tasks`**: id, company_id, title (200), description (text, nullable), assignee_id (uuid) with
  (company_id, assignee_id) → `company_user (company_id, user_id)` **on delete set null
  (assignee_id)** (Postgres 15+: a person who leaves the company leaves their tasks unassigned, the
  company column untouched), project_id nullable with (company_id, project_id) → projects, due_on
  (date, nullable), priority (`high`, `medium`, `low`; check), status (`todo`, `in_progress`,
  `review`, `done`; check), completed_at, created_by → users (null on delete), timestamps,
  deleted_at. Indexes: (company_id, assignee_id, status, due_on), (company_id, project_id, status),
  (company_id, due_on) where deleted_at is null.
- **`task_comments`**: as `project_comments` (author_id, body, deleted_at, deleted_by); (company_id,
  task_id) → tasks.
- **`events`**: id, company_id, title (200), type (P10 list; check), project_id nullable ((company_id,
  project_id) → projects), all_day (bool), starts_on (date; all-day events), ends_on (date, nullable;
  a multi-day all-day event), starts_at and ends_at (timestamptz; timed events, ends_at defaults to one
  hour after on the form), created_by → users (null on delete), timestamps, deleted_at; a check that
  exactly one of (starts_on, starts_at) is set. Indexes: (company_id, starts_at), (company_id,
  starts_on), (company_id, project_id).
- **`event_invitees`**: company_id, event_id, user_id with (company_id, user_id) → company_user
  (cascade), invited_by, created_at; unique (event_id, user_id); index (company_id, user_id).
- **`calendar_feeds`**: id, company_id, user_id ((company_id, user_id) → company_user, cascade),
  token_hash (unique), token_encrypted, include_tasks (bool, default false), created_at,
  last_used_at (nullable; no address stored). One per person per company (unique (company_id,
  user_id)).
- **`users.time_zone`** (varchar 64, nullable; an IANA name validated against PHP's list).
- No index-only "position" column: within a status column tasks are sorted (not done, due date,
  priority, then title), as the prototype (L1881); manual order is a T9 row.

## tenancy.md rows (written in the build's first sub-step, BEFORE any code)

- Scope C: `tasks`, `task_comments`, `events`, `event_invitees`, `calendar_feeds`; their composite
  keys keep each row inside its company (a schema test).
- **X12, the subscribe link's lookup**: one `calendar_feeds` row by `token_hash` (any company; a
  malformed token never reaches the database), then that person's `users` row (active), their
  `company_user` row in that company (active, role owner, admin or member) and the company (active).
  Any miss: the same "not available" answer. Files: `api/app/Domain/Calendar/Services/CalendarFeeds.php`.
- **S9, a read-only feed reader** (`CurrentCompany::asFeedReader($companyId, $userId, $role)`): enters
  the company as **that person** (their verified role and user id, from X12), so the same visibility
  rules as the app apply (T6a: checked on every fetch); every write refused while it is set (as S8);
  never nested in S7 or S8, nothing nests in it. Files: `CurrentCompany.php`, `CalendarFeeds.php`.
- No other cross-tenant read; tasks and events are read inside their company only.

## API (all under the `company` middleware except the feed)

- `GET /tasks` (filters: `assignee` (an id or `me`), `project`, `group`, `overdue`, `status`,
  `dueBefore`; cursor pages), `POST /tasks`, `GET/PATCH/DELETE /tasks/{task}`,
  `POST /tasks/{task}/status {from, to}` (compare-and-set; 409 on a stale `from`, as the board),
  `GET/POST /tasks/{task}/comments`, `DELETE /tasks/{task}/comments/{comment}`,
  `GET /tasks/counts` (the person's open count for the badge; overdue count).
- `GET /events?from=&to=` (filters `mine`, `project`; returns events and, with `withTasks=true`, the
  task due-date layer), `POST /events`, `PATCH/DELETE /events/{event}`, `PUT /events/{event}/invitees`.
- `GET/POST/PATCH/DELETE /me/calendar-feed` (create or replace returns the URL once more each time it
  is asked: the encrypted copy, as share links; PATCH `includeTasks`; DELETE turns it off).
- `PATCH /me` gains `timeZone`.
- `GET /api/v1/public/calendar/{token}.ics` (PublicPageHeaders; its own limiter, P13).

## Screens

- **Menu** (P7): Tasks (with the open count) and Calendar as items after Slate.
- **Tasks page** (desktop): header "Tasks" with Board | List (PmTabs as links, like the Slate tabs);
  a filter bar (Person: Me by default, Project, Group, Overdue only); tiles (open, overdue, done this
  week); **Board**: four columns (To do, In progress, Review, Done), each with its count and a quick-add
  input at its top; cards (priority dot, title, due label with overdue in danger and today in
  warning, project chip, assignee avatar, comment count, ⋯ menu); drag, keyboard and the menu move a
  card; **List**: a PmTable (Task, Assignee, Project, Due, Priority, Status). The **detail panel** (a
  side panel on desktop, a sheet on phones): every field editable by those who may, status buttons,
  comments (the project comments pattern), Delete (confirmed).
- **Phone**: the board as one column at a time with a status strip (as the project board), quick add
  at the top; the list as cards.
- **Project page**: a **Tasks** tab at the end (after the existing tabs), the project's tasks as the
  list with quick add (the project preset). Recorded in DESIGN-SYSTEM §11 and §12.
- **Home**: "Due this week" (the person's open tasks due within seven days, overdue first; at most
  eight, "See all" to Tasks).
- **Calendar page**: Month | Week | Day (PmTabs), ‹ Today ›, filter All / Mine / a project; "Tasks"
  layer switch; type legend; click a day (month) or a slot (week, day) to add; drag to move (and the
  event's own date and time fields for keyboard and phone); all-day row in week and day; event detail
  (a side panel) with title, type, date, time or all-day, project, invitees, created by, Edit, Delete.
  **Phone**: an agenda list (days with their events and due tasks), "+ New event".
- **Subscribe** (P8): a "Subscribe" button on the Calendar page opens a dialog: what it is, the
  choice (events only / events and my task due dates), create, copy, replace, turn off; the notes
  "Google refreshes subscribed calendars every few hours" (T6h) and "Anyone with this link can read
  the event titles and project names in it."
- **Time zone**: on My profile's account section, beside the language: a select of time zones, filled
  from the browser the first time if empty (P3).
- New in the design system (proposed, §11): a nav item badge (count pill, accent tint), a month grid,
  a week and day time grid, an agenda list, the event chip with the type's colour token. All built
  from existing tokens; no new colour tokens except the event types (P10).

## Sícala (T8)

New tools in the registry: `search_tasks` (Read: "what is on my plate this week": filters assignee
me/person, due within, overdue, project), `create_task` (Write), `complete_task` (Write),
`delete_task` (Write), `list_events` (Read: from/to, mine/project), `create_event` (Write). Each with
a schema, rules, `allowed()` (internal people only), `authorize()` under the same rules as the routes,
a summary card, and tests with the fake client. Names added to `ActivityEvent::TOOLS`.

## Notifications (T3e, T5d; P4)

`task_assigned` (data: task), `task_due_tomorrow` (data: task), `event_invited` (data: event): in-app
on by default, email on by default but sent only when `mail.outbound` is on (it is off). An hourly
`tasks:due-tomorrow` command sends one notice per task per day, at 08:00 in the assignee's time zone
(UTC if none), never twice (a `due_notice_sent_on` date on the task).

## Sub-steps: three parts, one walk at the end

**Part A — tasks** (A1–A6), **Part B — calendar** (B1–B5), **Part C — the subscribe link** (C1–C3).
Each sub-step green on its own; one board at the end of each part; one walk at the end of C.

- A1 tenancy.md rows (all of them, including X12 and S9) and pii-map rows; migrations for tasks,
  task_comments; `users.time_zone`; models; `TaskPolicy`.
- A2 Tasks API (CRUD, status move, comments, counts, filters) and activity; tests and BR1–BR3.
- A3 Tasks web: menu items and badge, Tasks page (board, list, detail, quick add, filters), phone.
- A4 Project Tasks tab; Home "Due this week"; the time zone setting.
- A5 Notices: assigned, due tomorrow (the hourly command, scheduled), comment notices.
- A6 Sícala task tools.
- B1 Migrations events, event_invitees; `EventPolicy`; Events API (range, filters, invitees);
  activity; notices.
- B2 Calendar web: month, week, day; add by click; drag; detail; filters; the tasks layer.
- B3 Phone agenda.
- B4 Time zones end to end (display in the person's zone; DST tests).
- B5 Sícala event tools.
- C1 The feed: `calendar_feeds`, token, X12 lookup, S9 setter, the `.ics` writer (RFC 5545; `VTIMEZONE`
  not needed: timed events in UTC `Z`, all-day as `VALUE=DATE`), headers, limiter.
- C2 The settings dialog (create, choose, copy, replace, turn off), the runbook note (T6i).
- C3 The feed's tests (DST across Madrid, Mexico City, Miami; access re-checked on every fetch; every
  "not available" case identical) and break-reverts.

## Tests and break-reverts (by name)

- `TaskAccessTest`: a project task seen exactly by who sees the project (direct, through a group,
  owners and admins); not by a member off the project; never by an external or a partner (403 on every
  route); a task without a project by every internal person. BR1: `TaskQuery` without the project
  rule → fails.
- `TaskWriteTest`: who may edit, reassign, delete; status move compare-and-set (409 on a stale
  `from`); quick add; archived project rules (P6). BR2: the edit rule allowing anyone → fails.
- `TaskSchemaTest`: composite keys refuse another company's project or person; a person who leaves
  leaves their tasks unassigned (company_id intact).
- `TaskFiltersTest`: me, person, project, group, overdue (in the person's zone, P3).
- `TaskNoticesTest`: assigned (not to oneself), reassigned, comment, due tomorrow at 08:00 local once.
  BR3: the due-tomorrow command ignoring the zone → the Mexico City case fails.
- `EventAccessTest`: project events, personal events, invitees; never external/partner. BR4: a
  personal event listed for everyone → fails.
- `EventTimeTest`: storage and display across DST (Madrid, Mexico City, Miami), all-day spanning.
- `CalendarFeedTest`: the token's shape, hash and encrypted copy; never in logs or activity
  (asserted on the log and activity rows); replace stops the old at once; disabled account,
  disabled membership, suspended company, external, partner, unknown token → the same answer (body,
  status, headers compared byte for byte); access re-checked on each fetch (a project left between two
  fetches drops its events); include tasks or not; no-store, noindex; rate limits. BR5: the access
  check cached on the link → fails; BR6: a different answer for a disabled account → fails.
- `IcsWriterTest`: RFC 5545 lines folded at 75 octets, escaped text, UTC times, `VALUE=DATE`
  all-day with an exclusive end, the three zones across their 2027 DST changes.
- `SicalaTaskToolsTest`, `SicalaEventToolsTest`: proposals, confirmation, the same refusals as routes.
- Arch: only `CalendarFeeds` may call `asFeedReader`; the tenancy arch test lists it.
- Web specs for every screen; e2e `tasks.spec.ts`, `calendar.spec.ts` (desktop EN, phone ES) with the
  screenshots for the walk.

## New translation keys (EN and ES)

`shell.nav.tasks`, `shell.nav.calendar`, `tasks.*` (title, views, columns per status, priorities,
due labels, filters, tiles, quick add, detail fields, delete confirm, empty states, toasts),
`calendar.*` (views, navigation, types, layer switch, add, detail, invitees, all-day, agenda, empty),
`calendar.feed.*` (dialog, choices, notes T6h and the risk line, replace, turn off),
`home.dueThisWeek.*`, `profile.timeZone.*`, `notifications.types.{task_assigned,task_due_tomorrow,
event_invited}`, `preferences.types.*`, `activity.events.{task,event}.*`, `activity.eventNames.*`;
API `lang/{en,es}/tasks.php`, `calendar.php` (validation, Sícala cards, the feed's calendar name).

## pii-map rows

`tasks.title, description` (company content that may name people; company export; company decides),
`tasks.assignee_id, created_by` (ids), `task_comments.body, author_id`, `events.title` (may name
people), `event_invitees.user_id, invited_by`, `calendar_feeds.user_id` and `token_hash`,
`token_encrypted` (a credential: never exported, deleted with the membership), `users.time_zone`
(personal setting; account export; erased with the account); every other column under "reviewed,
not personal".

## Tech-debt rows for T9 (each with what it would take)

TD-090 custom task columns (a `task_statuses` table per company; the board reads it); TD-091 checklists
inside a task (a `task_checklist_items` table); TD-092 documents on a task (reuse `company_files` and a
link table, as project documents); TD-093 assigning to a group (an `assignee_group_id`; notices fan
out); TD-094 repeating tasks and events (an RRULE column; the calendar expands occurrences; the feed
writes RRULE); TD-095 reminders (a `reminders` table and the scheduler); TD-096 mentions in comments
(a parser and a notice); TD-097 time tracking; TD-098 dependencies (a `task_links` table; the board
marks blocked); TD-099 a Google or Outlook two-way connection (OAuth per person, a sync worker; a new
service and secrets).

## Deploy-log entry (draft)

`CH-010 · main <sha> · migrations: create_tasks_table, create_task_comments_table,
add_time_zone_to_users, create_events_table, create_event_invitees_table, create_calendar_feeds_table
(structure only; additive) · schedule: tasks:due-tomorrow hourly · deploy-staging run <id> ·
smoke checks · the subscribe link checked from a real calendar (the walk) · PENDING walk`.

## Plan questions (with my recommendation)

- **P1 — Who sees a task.** A) A project task: the internal people who see the project (OnProject,
  groups included); a task without a project: every owner, admin and member. Edit and reassign: its
  creator, assignee, owners and admins; status and comments: anyone who sees it; delete: creator,
  owners, admins ✔ B) A task without a project only for its creator and assignee. C) Anyone who sees a
  task may edit it. *Recommend A:* it is the prototype's promise (L1911) made true; B hides team work
  from the owners who plan it; C lets anyone reassign anyone's work.
- **P2 — A project's events.** A) Seen by the internal people who see the project and by invitees
  (invitees offered only from those who see it); added by whoever may update the project; changed,
  moved or deleted by its creator, owners and admins ✔ B) Anyone who sees the project may change any
  of its events. *Recommend A:* matches P1; a shoot date moved by anyone is a risk.
- **P3 — Time zones.** A) `users.time_zone` (IANA), set on My profile beside the language, filled from
  the browser the first time it is empty; timed events stored as UTC instants and shown in the person's
  zone; all-day events and due dates stored as dates (the same calendar day for everyone); "overdue"
  and "due tomorrow" computed in the person's zone ✔ B) The browser's zone only (nothing stored): the
  feed and the due-tomorrow notice would have no zone. C) A company time zone. *Recommend A:* T5e and
  T6g need it on the server; C is wrong for a company with people in Madrid and Mexico City.
- **P4 — Notices.** A) In-app on by default for `task_assigned`, `task_due_tomorrow`, `event_invited`;
  email on by default but not sent while mail is off; reassigned: the new assignee is told; a comment:
  the assignee and the creator are told (never the commenter); a status change: nobody ✔ B) Comments
  tell nobody. *Recommend A:* a comment on your task is a question to you.
- **P5 — Activity.** A) Company log: `task.created`, `task.updated` (fields), `task.status_changed`,
  `task.reassigned`, `task.deleted`, `task.comment_deleted`; `event.created`, `event.updated`,
  `event.deleted`, `event.invited` for **project** events; personal events are not logged in the
  company log ✔ B) Personal events logged too. *Recommend A:* a person's own diary is not the
  company's record; the event rows themselves still exist.
- **P6 — Archived projects.** A) Their tasks and events stay, marked "Archived project"; open tasks can
  still be completed and commented; no new task or event on an archived project; restore brings
  everything back as it was ✔ B) Hidden until restored. C) Open tasks closed on archive. *Recommend A:*
  nothing is lost or changed silently; C writes rows the person did not choose.
- **P7 — Menu.** The prototype: Tasks (with its open count) and Calendar as their own items (L1604–
  L1607). A) Two items after Slate: "Tasks" (badge: my open tasks) and "Calendar" ✔ B) Tabs inside the
  Slate page (Board | List | Greenlight | Tasks | Calendar). C) One "Work" item. *Recommend A:* a
  person's tasks span projects and are not a view of the slate; the badge needs its own item; it is
  the prototype's placement.
- **P8 — The subscribe link.** Where: A) a "Subscribe" button on the Calendar page (dialog) ✔ B) My
  profile. Company switch: A) yes, a company setting (Settings → Company: "Allow calendar subscribe
  links", on by default; owners and admins); while off every link of the company answers "not
  available" and nobody can create one; turned on again, existing links work again ✔ B) No switch.
  *Recommend A and A:* a company may not want its project names leaving Prodmee at all.
- **P9 — "By member" view** (the prototype's third view, L1893). A) Not a view: the Person filter does
  it ✔ B) Add it as a third tab. *Recommend A:* T2 names board and list.
- **P10 — Event types and colours.** A) Meeting (info), Shoot (success), Deadline (danger), Delivery
  (accent red), Callback (warning), Other (neutral): the casting door's list (L6053@~302900) with
  "Chemistry test" and "Self-tape deadline" folded into Callback and Deadline, plus Meeting from T4 ✔
  B) T4's four only. *Recommend A:* covers both doors; the colours are existing status tones.
- **P11 — Task order inside a column.** A) Sorted (not done, due date, priority, title), as the
  prototype (L1881); dragging changes the status only ✔ B) Manual order. *Recommend A:* manual order
  is TD-090's territory.
- **P12 — Year view.** A) Not now (a list of months with dots; cheap but not asked by T5a's "if cheap"
  until month, week and day are walked) ✔ B) Build it. *Recommend A.*
- **P13 — The feed's limits.** A) The public-share limiter (60/min/IP) plus unknown tokens 20 per 10
  minutes per IP (as public share links); a known link at most 60 fetches an hour (calendar apps poll
  every 5 min to hours) ✔ B) Only the public limiter. *Recommend A.*
- **P14 — How far the feed reaches.** A) Events from 30 days ago to 365 days ahead, and (if chosen) the
  person's open task due dates in that window ✔ B) Everything. *Recommend A:* bounded work per fetch.
- **P15 — Split.** A) Three parts (A tasks, B calendar, C subscribe link), a board at the end of each,
  one walk at the end of C; deploys to staging after each part without a walk ✔ B) One run.
  *Recommend A:* each part is reviewable; Pedram looks once.
