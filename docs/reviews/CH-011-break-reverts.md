# CH-011 — break-reverts

Each case breaks one piece of code in place, runs the named test file, restores the file, runs it
again. Output verbatim (filtered to the failing lines and the totals by the runners,
`.ch010-work/br.py` (API) and `br-web.py` (web); the cases in `.ch010-work/ch011/cases-*.json`).
Run 2026-12-06 at `24ef873` (BR8 again at `cc21c16`).

**BR8 was not caught at first.** Delivery set back to `--red` passed the X5 test: it compared the six
tones' values, and `--red` (#d23b35) and Deadline's `--danger` (#f0506e) differ in value but are the
same red (13° of hue apart). The test now requires every two coloured tones to be at least 30° of hue
apart (`cc21c16`); BR8 below is the re-run, caught. The first run's output:

```
$ npx vitest run src/shared/design-system/tokens.spec.ts   # broken (before cc21c16)
      Tests  7 passed (7)
```

## API (BR1–BR7)

### CH-011 BR1: K2 per person: an assignee who does not see the project is accepted

Broken: `app/Domain/Slate/Services/TaskAccess.php`. Test: `tests/Feature/Tasks/TaskAssigneesTest.php`.

```
$ php vendor/bin/pest tests/Feature/Tasks/TaskAssigneesTest.php   # broken
  ⨯ K2 per person: everyone must see the project; one who loses access…  0.08s  
  Expected response status code [422] but received 201.
Failed asserting that 201 is identical to 422.
  Tests:    1 failed, 5 passed (43 assertions)

$ # restored
  Tests:    6 passed (55 assertions)
```

### CH-011 BR2: "due tomorrow" once per task instead of once per person

Broken: `app/Domain/Slate/Console/TasksDueTomorrowCommand.php`. Test: `tests/Feature/Tasks/TaskAssigneesTest.php`.

```
$ php vendor/bin/pest tests/Feature/Tasks/TaskAssigneesTest.php   # broken
  ⨯ due tomorrow: once per person and task, each in their own time zone  0.05s  
  Failed asserting that two arrays are identical.
  Tests:    1 failed, 5 passed (54 assertions)

$ # restored
  Tests:    6 passed (55 assertions)
```

### CH-011 BR3: the lost-access notice once per task instead of once per person

Broken: `app/Domain/Slate/Services/TaskAssignees.php`. Test: `tests/Feature/Tasks/TaskAssigneesTest.php`.

```
$ php vendor/bin/pest tests/Feature/Tasks/TaskAssigneesTest.php   # broken
  ⨯ K2 per person: everyone must see the project; one who loses access…  0.15s  
  Failed asserting that 1 is identical to 2.
  Tests:    1 failed, 5 passed (55 assertions)

$ # restored
  Tests:    6 passed (55 assertions)
```

### CH-011 BR4: an assignee (other than the first) not allowed to edit

Broken: `app/Domain/Slate/Services/TaskAccess.php`. Test: `tests/Feature/Tasks/TaskAssigneesTest.php`.

```
$ php vendor/bin/pest tests/Feature/Tasks/TaskAssigneesTest.php   # broken
  ⨯ who may edit: any assignee, the creator, owners and admins; another… 0.06s  
  Expected response status code [200] but received 403.
Failed asserting that 403 is identical to 200.
  Tests:    1 failed, 5 passed (49 assertions)

$ # restored
  Tests:    6 passed (55 assertions)
```

### CH-011 BR5: X8b: a greenlight with an approver named may be cancelled

Broken: `app/Domain/Greenlight/Services/Untouched.php`. Test: `tests/Feature/Greenlight/GreenlightCancelTest.php`.

```
$ php vendor/bin/pest tests/Feature/Greenlight/GreenlightCancelTest.php   # broken
  ⨯ refused once anything is entered: an intake answer, a document tick… 0.15s  
  Failed asserting that true is identical to false.
  Tests:    1 failed, 6 passed (42 assertions)

$ # restored
  Tests:    7 passed (45 assertions)
```

### CH-011 BR6: tasks:copy-assignees copies again on a second run

Broken: `app/Domain/Slate/Console/CopyTaskAssigneesCommand.php`. Test: `tests/Feature/Tasks/CopyTaskAssigneesTest.php`.

```
$ php vendor/bin/pest tests/Feature/Tasks/CopyTaskAssigneesTest.php   # broken
  ⨯ dry run, then the real run, then again: counts, marks carried, idem… 1.03s  
  ⨯ --limit stops after that many tasks; the next run continues          0.03s  
  Tests:    2 failed (9 assertions)

$ # restored
  Tests:    2 passed (13 assertions)
```

### CH-011 BR7: X9: an invited or removed partner named on the card

Broken: `app/Domain/Slate/Services/PartnerAccess.php`. Test: `tests/Feature/Coproduction/PartnerReadsTest.php`.

```
$ php vendor/bin/pest tests/Feature/Coproduction/PartnerReadsTest.php   # broken
  ⨯ CH-011 X9: the owner's internal people get the active partners' nam… 0.06s  
  Failed asserting that two arrays are identical.
  Tests:    1 failed, 13 passed (102 assertions)

$ # restored
  Tests:    14 passed (114 assertions)
```

## Web (BR8–BR11)

### CH-011 BR8: X5: Delivery back to the Deadline red

Broken: `src/shared/design-system/tokens.css`. Test: `src/shared/design-system/tokens.spec.ts`.

```
$ npx vitest run src/shared/design-system/tokens.spec.ts   # broken
     × CH-011 X5: the six event types have six distinct tones, each mark 3:1 on every surface, the chip words AA on each tint 3ms
      Tests  1 failed | 6 passed (7)

$ # restored
      Tests  7 passed (7)
```

### CH-011 BR9: X1: the keyboard hint after a click or a tap

Broken: `src/doors/tasks/TaskBoard.vue`. Test: `src/doors/tasks/tasks.spec.ts`.

```
$ npx vitest run src/doors/tasks/tasks.spec.ts   # broken
     × X1: the "Space to pick up" hint shows on keyboard focus only, never after a click or a tap 10ms
      Tests  1 failed | 11 passed (12)

$ # restored
      Tests  12 passed (12)
```

### CH-011 BR10: X7: a collapsed column not remembered

Broken: `src/shared/board/useCollapsedColumns.ts`. Test: `src/doors/tasks/tasks.spec.ts`.

```
$ npx vitest run src/doors/tasks/tasks.spec.ts   # broken
     × X7: a column collapses to a strip and back, remembered per person; a card still drops on it 8ms
      Tests  1 failed | 11 passed (12)

$ # restored
      Tests  12 passed (12)
```

### CH-011 BR11: X8a: Start greenlight without the confirmation

Broken: `src/doors/greenlight/ProjectGreenlightButton.vue`. Test: `src/doors/greenlight/projectTab.spec.ts`.

```
$ npx vitest run src/doors/greenlight/projectTab.spec.ts   # broken
     × offers "Start greenlight" when none exists; it asks first (X8a), starts only on Start, then opens the page 31ms
      Tests  1 failed | 6 passed (7)

$ # restored
      Tests  7 passed (7)
```

