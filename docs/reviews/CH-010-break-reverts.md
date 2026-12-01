# CH-010 — break-reverts

Each case breaks one piece of code in place, runs the named test file, restores the file, runs it again. Output verbatim (filtered to the failing lines and the totals by the runner, `.ch010-work/br.py` and `br-web.py`).

## Part A — API (BR1–BR4)

### CH-010 A BR1: TaskAccess::visible without the project rule

Broken: `app/Domain/Slate/Services/TaskAccess.php`. Test: `tests/Feature/Tasks/TaskAccessTest.php`.

```
$ php vendor/bin/pest tests/Feature/Tasks/TaskAccessTest.php   # broken
  ⨯ a project task is seen by who sees the project; a task without a pr… 0.99s  
  ⨯ a member off the project gets 404 on the task, its comments and eve… 0.03s  
  Failed asserting that two arrays are identical.
  Expected response status code [404] but received 200.
Failed asserting that 200 is identical to 404.
  Tests:    2 failed, 3 passed (18 assertions)

$ # restored
  Tests:    5 passed (22 assertions)
```

### CH-010 A BR2: the edit rule allowing anyone who sees the task

Broken: `app/Domain/Slate/Services/TaskAccess.php`. Test: `tests/Feature/Tasks/TaskWriteTest.php`.

```
$ php vendor/bin/pest tests/Feature/Tasks/TaskWriteTest.php   # broken
  ⨯ edit and reassign: its creator, its assignee, owners and admins; no… 0.12s  
  Expected response status code [403] but received 200.
Failed asserting that 200 is identical to 403.
  Tests:    1 failed, 8 passed (57 assertions)

$ # restored
  Tests:    9 passed (59 assertions)
```

### CH-010 A BR3: due tomorrow ignoring the assignee's time zone

Broken: `app/Domain/Slate/Console/TasksDueTomorrowCommand.php`. Test: `tests/Feature/Tasks/TaskNoticesTest.php`.

```
$ php vendor/bin/pest tests/Feature/Tasks/TaskNoticesTest.php   # broken
  ⨯ due tomorrow: from 08:00 the day before where the assignee is; once… 0.03s  
  Failed asserting that two arrays are identical.
  Tests:    1 failed, 3 passed (13 assertions)

$ # restored
  Tests:    4 passed (20 assertions)
```

### CH-010 A BR4: K2: a project task given to someone who does not see the project

Broken: `app/Domain/Slate/Services/TaskAccess.php`. Test: `tests/Feature/Tasks/TaskWriteTest.php`.

```
$ php vendor/bin/pest tests/Feature/Tasks/TaskWriteTest.php   # broken
  ⨯ K2: a project task can be given only to someone who sees the projec… 0.08s  
  Expected response status code [422] but received 201.
Failed asserting that 201 is identical to 422.
  Tests:    1 failed, 8 passed (49 assertions)

$ # restored
  Tests:    9 passed (59 assertions)
```

## Part A — web (BR5–BR9)

### CH-010 A BR5: K6: the badge loads once and is not refreshed on the notifications poll

Broken: `src/shared/layout/AppShell.vue`. Test: `src/shared/layout/AppShell.spec.ts`.

```
$ npx vitest run src/shared/layout/AppShell.spec.ts   # broken
     × shows my open tasks on the Tasks item, refreshed on the notifications poll, never for an external 9ms
      Tests  1 failed | 12 passed (13)

$ # restored
      Tests  13 passed (13)
```

### CH-010 A BR6: T7: the badge's count asked for an external

Broken: `src/shared/layout/AppShell.vue`. Test: `src/shared/layout/AppShell.spec.ts`.

```
$ npx vitest run src/shared/layout/AppShell.spec.ts   # broken
     × shows my open tasks on the Tasks item, refreshed on the notifications poll, never for an external 19ms
      Tests  1 failed | 12 passed (13)

$ # restored
      Tests  13 passed (13)
```

### CH-010 A BR7: the keyboard drop moves to the column picked up from

Broken: `src/doors/tasks/TaskBoard.vue`. Test: `src/doors/tasks/tasks.spec.ts`.

```
$ npx vitest run src/doors/tasks/tasks.spec.ts   # broken
     × moves a card with the keyboard (Space, arrows, Space), announcing each step 16ms
     × quick add assigns the task to me; a stale move (409) reloads and says so 18ms
      Tests  2 failed | 4 passed (6)

$ # restored
      Tests  6 passed (6)
```

### CH-010 A BR8: a task notice opens a task the person no longer sees, switching company

Broken: `src/shared/notifications/notificationTarget.ts`. Test: `src/shared/notifications/notificationTarget.spec.ts`.

```
$ npx vitest run src/shared/notifications/notificationTarget.spec.ts   # broken
     × lead to the notifications page when the task is gone or out of sight, keeping the company 2ms
      Tests  1 failed | 9 passed (10)

$ # restored
      Tests  10 passed (10)
```

### CH-010 A BR9: Home's block asks for two weeks instead of seven days

Broken: `src/doors/tasks/DueThisWeek.vue`. Test: `src/doors/tasks/tasks.spec.ts`.

```
$ npx vitest run src/doors/tasks/tasks.spec.ts   # broken
     × asks for my open tasks due within seven days, at most eight, and refreshes on the poll 4ms
      Tests  1 failed | 5 passed (6)

$ # restored
      Tests  6 passed (6)
```


## Part B — API (BR10–BR13)

### CH-010 B BR10: K1: owners and admins see members' personal events

Broken: `app/Domain/Slate/Services/EventAccess.php`. Test: `tests/Feature/Calendar/EventAccessTest.php`.

```
$ php vendor/bin/pest tests/Feature/Calendar/EventAccessTest.php   # broken
  ⨯ K1: a personal event is seen by its creator and its invitees only,…  1.12s  
  ⨯ K1: nobody but its creator changes a personal event; an invitee rea… 0.06s  
  ⨯ K1: Sícala lists a personal event only for its creator and invitees  0.04s  
  Failed asserting that two arrays are identical.
  Expected response status code [404] but received 403.
Failed asserting that 403 is identical to 404.
  Failed asserting that two arrays are identical.
  Tests:    3 failed, 5 passed (40 assertions)

$ # restored
  Tests:    8 passed (50 assertions)
```

### CH-010 B BR11: K1: a personal event is written to the company activity log

Broken: `app/Domain/Slate/Actions/ManageEvents.php`. Test: `tests/Feature/Calendar/EventAccessTest.php`.

```
$ php vendor/bin/pest tests/Feature/Calendar/EventAccessTest.php   # broken
  ⨯ K1: a personal event never reaches the company activity log; a proj… 0.13s  
  Failed asserting that two arrays are identical.
  Tests:    1 failed, 7 passed (48 assertions)

$ # restored
  Tests:    8 passed (50 assertions)
```

### CH-010 B BR12: P3: the range read in UTC instead of the person's zone

Broken: `app/Domain/Slate/Http/Controllers/EventsController.php`. Test: `tests/Feature/Calendar/EventTimeTest.php`.

```
$ php vendor/bin/pest tests/Feature/Calendar/EventTimeTest.php   # broken
  ⨯ the range is the person's own days: one instant falls on different…  0.05s  
  ⨯ across DST: Miami's short day (14 March) and Madrid's (28 March) ho… 0.03s  
  Failed asserting that two arrays are identical.
  Failed asserting that two arrays are identical.
  Tests:    2 failed, 3 passed (37 assertions)

$ # restored
  Tests:    5 passed (41 assertions)
```

### CH-010 B BR13: invitees of a project event no longer checked against the project

Broken: `app/Domain/Slate/Actions/ManageEvents.php`. Test: `tests/Feature/Calendar/EventWriteTest.php`.

```
$ php vendor/bin/pest tests/Feature/Calendar/EventWriteTest.php   # broken
  ⨯ invitees of a project event must see the project (422); of a person… 0.08s  
  ⨯ moving an event onto a project re-checks its invitees                0.05s  
  Expected response status code [422] but received 201.
Failed asserting that 201 is identical to 422.
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
  Tests:    2 failed, 5 passed (32 assertions)

$ # restored
  Tests:    7 passed (40 assertions)
```

## Part B — web (BR14–BR15)

### CH-010 B BR14: P3: a wall time turned into an instant with the offset of the wrong side of a DST change

Broken: `src/doors/calendar/dates.ts`. Test: `src/doors/calendar/dates.spec.ts`.

```
$ npx vitest run src/doors/calendar/dates.spec.ts   # broken
     × round-trips every hour of Madrid's short day 3ms
      Tests  1 failed | 3 passed (4)

$ # restored
      Tests  4 passed (4)
```

### CH-010 B BR15: an invitation opens an event the person no longer sees

Broken: `src/shared/notifications/notificationTarget.ts`. Test: `src/shared/notifications/notificationTarget.spec.ts`.

```
$ npx vitest run src/shared/notifications/notificationTarget.spec.ts   # broken
     × leads to the notifications page when the event is gone or out of sight 2ms
      Tests  1 failed | 11 passed (12)

$ # restored
      Tests  12 passed (12)
```


## Part C — API (BR16–BR21)

### CH-010 C BR16: T6a, K1: the feed lists every event of the company, not what its person sees

Broken: `app/Domain/Slate/Services/CalendarFeeds.php`. Test: `tests/Feature/Calendar/CalendarFeedTest.php`.

```
$ php vendor/bin/pest tests/Feature/Calendar/CalendarFeedTest.php   # broken
  ⨯ T6a: the feed holds what the person sees now: their events, a proje… 0.98s  
  Expecting 'BEGIN:VCALENDAR\rVERSION:2….AR\r' not to contain 'Hidden'.
  Tests:    1 failed, 6 passed (153 assertions)

$ # restored
  Tests:    7 passed (156 assertions)
```

### CH-010 C BR17: T6c: a disabled account gets a different answer (403) from an unknown link

Broken: `app/Domain/Slate/Services/CalendarFeeds.php`. Test: `tests/Feature/Calendar/CalendarFeedTest.php`.

```
$ php vendor/bin/pest tests/Feature/Calendar/CalendarFeedTest.php   # broken
  ⨯ T6c: unknown, malformed, replaced, turned off, a disabled account,…  0.10s  
  Failed asserting that two strings are identical.
  Tests:    1 failed, 6 passed (151 assertions)

$ # restored
  Tests:    7 passed (156 assertions)
```

### CH-010 C BR18: P8: a link still answers while the company has links off

Broken: `app/Domain/Slate/Services/CalendarFeeds.php`. Test: `tests/Feature/Calendar/CalendarFeedTest.php`.

```
$ php vendor/bin/pest tests/Feature/Calendar/CalendarFeedTest.php   # broken
  ⨯ T6c: unknown, malformed, replaced, turned off, a disabled account,…  0.07s  
  Failed asserting that two strings are identical.
  Tests:    1 failed, 6 passed (144 assertions)

$ # restored
  Tests:    7 passed (156 assertions)
```

### CH-010 C BR19: K4: a hostile title not escaped

Broken: `app/Domain/Slate/Services/IcsWriter.php`. Test: `tests/Feature/Calendar/IcsWriterTest.php`.

```
$ php vendor/bin/pest tests/Feature/Calendar/IcsWriterTest.php   # broken
  ⨯ K4: a hostile title is escaped and cannot add a line, a property or… 0.92s  
  Expected: BEGIN:VCALENDAR\r\n
  Tests:    1 failed, 4 passed (102 assertions)

$ # restored
  Tests:    5 passed (140 assertions)
```

### CH-010 C BR20: S9: writes allowed inside the feed reader

Broken: `app/Support/Tenancy/CurrentCompany.php`. Test: `tests/Feature/Calendar/FeedSetterTest.php`.

```
$ php vendor/bin/pest tests/Feature/Calendar/FeedSetterTest.php   # broken
  ⨯ S9 enters the company as the person, read-only, and restores the pr… 0.91s  
  ⨯ every write is refused inside S9                                     0.02s  
  Failed asserting that two arrays are identical.
  Tests:    2 failed, 1 passed (7 assertions)

$ # restored
  Tests:    3 passed (11 assertions)
```

### CH-010 C BR21: K3: last_used_at written for a fetch that answers 'not available' (and before the read)

Broken: `app/Domain/Slate/Services/CalendarFeeds.php`. Test: `tests/Feature/Calendar/CalendarFeedTest.php`.

```
$ php vendor/bin/pest tests/Feature/Calendar/CalendarFeedTest.php   # broken
  Tests:    7 passed (156 assertions)

$ # restored
  Tests:    7 passed (156 assertions)
```

BR21 was **not caught** on its first run (above): no test checked that a fetch answering "not available" leaves `last_used_at` untouched. The K3 test now turns the company's links off, fetches (404) and checks `last_used_at` is still empty; BR21 again:

### CH-010 C BR21: K3: last_used_at written for a fetch that answers 'not available' (and before the read)

Broken: `app/Domain/Slate/Services/CalendarFeeds.php`. Test: `tests/Feature/Calendar/CalendarFeedTest.php`.

```
$ php vendor/bin/pest tests/Feature/Calendar/CalendarFeedTest.php   # broken
  ⨯ T6b, K3: the token is never stored plain, never in activity; last_u… 0.04s  
  Failed asserting that Illuminate\Support\Carbon Object #3708 (
  Tests:    1 failed, 6 passed (153 assertions)

$ # restored
  Tests:    7 passed (158 assertions)
```

