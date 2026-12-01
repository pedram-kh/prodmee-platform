# CH-010 — Tasks and Calendar: inventory (read-only)

Status: Inventory · Branch `chunk/ch-010-tasks-calendar` from `main` = `0dc4fb2` · Reference
`docs/reference/prodmee-6doors_vJul23hh.html` (copied unchanged, SHA-256 `b42e7925…5445df60`, 7,431
lines; commit `575a4ce`). Line numbers below are in that file unless a path is given. The file has two
implementations: the **producer door** (the main script, L1327–L2050) and the **Casting Director
door** (one string, `CASTDIR_APP_HTML`, L6053; positions inside it as `L6053@<character offset>`).
The Executive Producer and Crew doors have no tasks or calendar.

## I1 — The prototype

### Navigation
- Producer sidebar: **Tasks** (L1604–L1605, `setNav('tasks')`) with a badge counting tasks whose
  status is not done; **Calendar** (L1606–L1607), no badge. An external gets no menu at all (L1593,
  forced to the slate, L1583). Tasks and Calendar have no admin gate (Team has one, L1608).
- Top bars: Tasks offers "By member / By status / List" (L1751–L1754); Calendar's caption "Events
  belong to a project — everyone who sees the project sees them" (L1756–L1759).
- The casting door: Tasks with the same badge and Calendar (L6053@246443); a project "Agenda" tab with
  "Open in calendar" and "＋ New event" and "Who sees this agenda" (L6053@310425).

### A task
- Statuses `todo` To do, `doing` In progress, `review` Review, `done` Done (L1835; the casting door
  the same, L6053@316661). Priorities 1 High (red), 2 Medium (`#e9b64d`), 3 Low (text-tertiary)
  (L1836; the casting door: Medium `var(--warn)`).
- Fields: title, assignee (a member's **name**, not an id), project id or none, due (a timestamp at
  local noon), priority, status, description, comments `{who, txt, ts}` (seed L1837–L1851, five tasks
  L1843–L1847). Not present: created by, created at, tags, checklist, attachments, watchers.

### Task screens and actions (producer)
- `viewSlateTasks()` L1876–L1912: three views, **by member** (a column per member, "N open"), **by
  status** (a column per status), **list**; sort: not done first, then due date, then priority (L1881).
- **No drag and drop for tasks** (drag exists only for projects and pitches, L1782, L1794).
- Quick add bar (L1882–L1889, `taskAdd` L1913–L1919): title, assignee, project ("No project"), due
  (Today, Tomorrow, In 3 days (default), Next week), priority (Medium); an empty title: "Write the task
  first"; new tasks start To do.
- Tiles: open, overdue, done (L1890–L1893). Card `tkCard2` L1859–L1875: priority dot, title (struck
  when done), ×, a status chip that cycles forward on click ("Click to move forward"), due label,
  project chip, comment count. Due label `tkDueHTML` L1853–L1858: "Nd overdue" (red), "today" (amber),
  "tomorrow", "in Nd".
- Actions: cycle status (wraps Done → To do, L1920–L1926); delete without confirming (L1927–L1930);
  detail modal L1931–L1960 (status buttons, delete, title, assignee, due date, priority, project,
  description, comments, "Write a comment… the team sees it"); save sets the due to local noon and
  toasts "Task updated · <first name>" (L1969–L1976); reassigning is in that modal.
- Footer: "Tasks linked to a project are visible to everyone who can see that project" (L1911).
- Not present: "My tasks", filters, search, a separate complete button.
- The casting door: a list **table** (Task, Assignee, Project, Due, Status, L6053@325999), a detail
  panel (L6053@319898); on a phone the columns are 85vw wide.

### An event
- Producer `agendaEnsure()` L1978–L1990: `{title, pid ('' = personal), ts (a day), time 'HH:MM',
  who (creator name)}`; four seeds L1983–L1986. **No type, end time, all-day, attendees, location or
  notes.** Project events red-tinted, personal grey (CSS L1379–L1380).
- The casting door: `EVENTS` tuples with a **type** (L6053@241925); types `EVK` (L6053@~302900):
  **Callback** (warn), **Chemistry test** (info), **Self-tape deadline** (info), **Delivery or review**
  (red), **Shoot** (ok), **Other** (info); colours at L6053@37993–38302. Projects linked **by name**.
  "No time" is treated as all-day.

### Calendar screens
- Producer `viewSlateCalendar()` L1991–L2030: **month only**, weeks from Monday, ‹ Today ›; an
  "UPCOMING" list of six (L2018–L2022, "Nothing coming up."); an add bar (title, project with
  "Personal · only me" first, date, time 10:00; `evAdd` L2031–L2038); a read-only detail
  (`evOpen` L2043–L2052: date, time, "visible to everyone on it" or "Personal — only you see it",
  created by, Delete). **No edit, no drag, no click-a-day to add, no filters; task due dates not
  shown.** Phone: only smaller cells (L1386).
- The casting door `viewCalendar()` (L6053@304054): **Day, Week, Month, Year**; project chips ("All
  my projects", one per project, "me"); a type legend; "Coming up" (12); Day view with an "All day"
  row and hours 07–21, each with "+"; clicking a day number opens it; "New event" (title, type, date,
  time, project; "Talents and managers do not see it unless you invite them", L6053@311990); detail
  with "Seen by" and Delete; no edit, no drag; "today" hard-coded (L6053@~303200).

### Rules
- No permission checks in `taskAdd`, `taskSave`, `taskDel`, `evAdd`, `evDel`. The visibility promised
  (L1911, L1758) is **not enforced**: every task and event is drawn; personal events are not filtered
  by creator. Sícala's writes refuse non-admin/member people (L3226–L3229).
- **Overdue three ways:** `due < now − 12 h` (tiles, L1880), rounded days < 0 (label, L1855), `due <
  now` (Sícala, L3177).
- **No notifications** (toasts only). **No time zones:** dates at local noon (L1974, L2036, L3250);
  date inputs defaulted with `toISOString().slice(0,10)`, which is UTC and can show the wrong day
  (L1934, L2014).

### Sícala
- Producer prompt "TEAM TASKS & CALENDAR:" L3101–L3105: `create_task` (task, assignee, project,
  days (default 3), priority), `complete_task`, `delete_task` (by a few words of the title),
  `create_event` (title, project, date, time). Context: tasks with overdue (L3177), the next ten
  events (L3178). Executor L3230–L3254 (assignee defaults to the speaker; fuzzy title match; delete
  without confirming). Not present: update, reassign, comment, edit or delete an event.
- The casting door: a local intent parser (L6053@429034–432800; L6053@464100 for events).

### Home
- Neither door shows tasks or events on its home. Only the nav badge and the casting door's project
  Agenda tab show them outside their own pages.

### What the prototype leaves undefined or contradicts
1. Event types: none in the producer door, six in the casting door (four colours).
2. Medium priority's colour differs between the doors.
3. Assignees by name; events link projects by id (producer) or by name (casting).
4. Status cycling wraps Done → To do.
5. No end time, attendees, location or notes; no all-day concept in the producer door.
6. No event edit in either door; no task drag.
7. Visibility promised but not enforced; overdue defined three ways; no time zones.
8. The casting door's "today" is a fixed date.

## I2 — The repository: what the build reuses

| What | Where | Reuse |
|---|---|---|
| Board drag and drop, keyboard move, ⋯ menu (phones) | `web/src/doors/slate/ProjectBoard.vue:12-24, 89-117, 120-181, 183, 190` | The task board's columns: the same three ways to move a card |
| Optimistic move with conflict | `web/src/doors/slate/useProjectMove.ts:38-60`; `api/app/Domain/Slate/Actions/MoveProjectStage.php:33-60` (compare-and-set `where stage = :from`), `StageConflict.php:8-19` (409) | A task's status move `{from, to}` |
| Tabs | `web/src/shared/design-system/PmTabs.vue:32`; `web/src/doors/slate/ProjectPage.vue:96-185` (`?tab=`, gated by `can.*`), `:379-452`; `ProjectTabPanel.vue` | The project page's Tasks tab |
| Comments | `api/database/migrations/2026_11_15_100005_create_project_comments_table.php:16-30`; `ProjectComment.php`; `ProjectWorkController.php:55,74,86,125`; `ManageComments.php:21,30`; `ProjectPolicy.php:146,183-192`; `web/src/doors/slate/ProjectComments.vue` | Task comments: the same table shape, paging, delete rule and component |
| Notifications | `api/app/Domain/Platform/Services/Notifications.php:20-51`; `NotificationType.php:8-63` (`uuid`, `count`, codes); `config/prodmee/notifications.php`; `NotificationPreferencesPage.vue:55-86`; `notificationTarget.ts:9-77`; mail gate `OutboundMailGate.php:12,24` | `task_assigned`, `task_due_tomorrow`, `event_invited` (in-app; mail stays off with `mail.outbound`) |
| Activity | `ActivityEvent.php:14-202` (cases, `TOOLS` `:162`, `tables()`, `properties()`); `Activity.php:55`; `CompanyActivityController.php:39-80` (subject labels); `activityText.ts:6-117` | `task.*`, `event.*` events and their labels |
| Who sees a project | `api/app/Domain/Slate/Services/ProjectAccess.php:54,77,106,209,215`; `OnProject.php:35,43,65,119` (the one rule, groups included; an arch test) | A task's and an event's visibility through their project |
| Groups | `api/app/Domain/Tenancy/Services/Groups.php:27,44,83` | The tasks filter by group |
| Sícala tools | `SlateServiceProvider.php:53-59` (tag `sicala.tools`); `ToolRegistry.php:19-80`; `Tool.php:6-59`; `ToolRisk.php`; `CreateProjectTool.php`, `SearchProjects.php`; `SlateTools.php:44-80`; `ActivityEvent::TOOLS` | Five new tools |
| Scheduler | `api/routes/console.php:11-16` (all `onOneServer()->withoutOverlapping()`); pattern `PruneNotificationsCommand.php:15-33` | An hourly "due tomorrow" command |
| Share-link tokens and the public setter | `ShareTokens.php:18-38` (32 random bytes, SHA-256 hash, encrypted copy); `ProjectShareLink.php`; `PublicPages.php:37,154,170,192`; `PublicShareController.php:19,87` (misses limited 20 / 10 min / IP); `api/routes/api.php:89-94` (`throttle:public-share`, 60/min/IP, `SlateServiceProvider.php:72`); `PublicPageHeaders.php:19-20` (no-store, noindex); `CurrentCompany.php:167-179` (`asPublicReader`, S8); `docs/security/tenancy.md` S8, X6a, X6b | The subscribe link: the token, the lookup, the headers and a new read-only setter modelled on S8 |
| Home | `web/src/shared/home/HomePage.vue` (a greeting card only) | The "due this week" block |
| Flags | `config/prodmee/flags.php:10-20`; `docs/feature-flags.md`; `ActivityEvent.php:202` | Not needed (see plan P8) |

## I3 — The menu after CH-007

`web/src/shared/layout/NavMenu.vue`: Home (`:58`), **Slate** (`:69-82`; `/slate`, or `/projects` for
an external; active under `/slate`, `/projects`, `/greenlight`, `:39-44`), Sales (`:83`, not for
externals), Team (`:94`), Activity and Sícala (owners and admins), My profile, Admin, Settings.
Items are shown per role with plain `v-if`s. **No nav item has a badge or count today.** The prototype
puts Tasks (with its open count) and Calendar as their own items after the Slate's board items
(L1604–L1607). Plan P7.

## I4 — Time zones today

- **None is stored.** `api/config/app.php:74` `'timezone' => 'UTC'`; `users` has `locale` only
  (`2026_11_12_000001_create_users_table.php:21`); `company_settings` has `default_locale`.
- The web formats in the **browser's** zone implicitly: `web/src/shared/time.ts:2,18,25`
  (`Intl.DateTimeFormat(locale)` without `timeZone`), used by about twenty components; a few force UTC
  (`AdminUsagePage.vue:21-24`, `SicalaSettingsPage.vue:101-104`); `shareDates.ts` turns a picked day
  into an instant at 23:59:59 local. Nothing reads `resolvedOptions().timeZone` or sends it to the API.
- Date-only data exists (`pitches.last_contact_on`); date inputs are `PmInput type="date"`; **no
  calendar or date-picker component**.
- **What T5e and T6g need:** a person's IANA time zone stored on the server (the subscribe feed has no
  browser; "due tomorrow" notices run on the server), timed events stored as instants (UTC),
  all-day events and due dates as dates (no zone), and the feed written with `TZID` or UTC times and
  `VALUE=DATE` for all-day.
