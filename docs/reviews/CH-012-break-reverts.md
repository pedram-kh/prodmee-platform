# CH-012 — break-reverts

Each case breaks one piece of code in place, runs the named test file, restores the file, runs it
again. Output verbatim (filtered to the failing lines and the totals by the runners,
`.ch010-work/br.py` (API) and `br-web.py` (web); the cases in `.ch010-work/ch012/cases*.json`).
Run 2026-12-08 at `b814db2`, in a separate checkout of that commit. All seven caught at the first
attempt; every file restored (`git status` clean after the runs).

The brief's three: a route reachable while off (BR1a, BR1b), a content tool offered while off (BR2), a
notice shown while off (BR3). The plan's fourth: the gate failing open (BR4). Two on the page (BR5,
BR6).

## API

### BR1a: a route reachable while off: the gate taken off one writer route (POST /me/writer)

Broken: `routes/api.php`. Test: `tests/Feature/Content/ContentRoutesArchTest.php`.

```
$ php vendor/bin/pest tests/Feature/Content/ContentRoutesArchTest.php   # broken
  ⨯ it puts every content route behind the content gate (CH-012 H2)      1.12s  
  ⨯ it gates the company's Content by the company and the writer's side… 0.02s  
  Failed asserting that two arrays are identical.
Failed asserting that null is identical to 'writers'.
  Tests:    2 failed (5 assertions)

$ # restored
  Tests:    2 passed (52 assertions)
```

### BR1b: a route reachable while off: the gate taken off the company's Content routes

Broken: `routes/api.php`. Test: `tests/Feature/Content/ContentFlagTest.php`.

```
$ php vendor/bin/pest tests/Feature/Content/ContentFlagTest.php   # broken
  ⨯ it answers 404 on the writer's and the company's content routes whi… 0.13s  
  ⨯ it keeps one company out while the flag is on; the writers and othe… 0.04s  
  ⨯ it restores exactly what a producer and a writer see after off and…  0.16s  
Failed asserting that 200 is identical to 404.
  Failed asserting that 200 is identical to 404.
  Failed asserting that 200 is identical to 404.
  Tests:    3 failed, 10 passed (102 assertions)

$ # restored
  Tests:    13 passed (120 assertions)
```

### BR2: a content tool offered while off: the registry's gate check removed

Broken: `app/Domain/Sicala/Services/ToolRegistry.php`. Test: `tests/Feature/Content/ContentFlagTest.php`.

```
$ php vendor/bin/pest tests/Feature/Content/ContentFlagTest.php   # broken
  ⨯ it offers no content tool in either door while off, and refuses one… 0.08s  
  ⨯ it leaves the Content section out of the company prompt while off    0.12s  
  Failed asserting that two arrays are identical.
  Failed asserting that true is false.
  Tests:    2 failed, 11 passed (118 assertions)

$ # restored
  Tests:    13 passed (120 assertions)
```

### BR3: a notice shown while off: the bell's filter returns every notice

Broken: `app/Domain/Content/Services/ContentGate.php`. Test: `tests/Feature/Content/ContentFlagTest.php`.

```
$ php vendor/bin/pest tests/Feature/Content/ContentFlagTest.php   # broken
  ⨯ it hides content notices while their side is off and shows them aga… 0.06s  
  Failed asserting that two arrays are identical.
  Tests:    1 failed, 12 passed (109 assertions)

$ # restored
  Tests:    13 passed (120 assertions)
```

### BR4: the gate failing open: a flag that cannot be read answers on

Broken: `app/Domain/Content/Services/ContentGate.php`. Test: `tests/Feature/Content/ContentFlagTest.php`.

```
$ php vendor/bin/pest tests/Feature/Content/ContentFlagTest.php   # broken
  ⨯ it fails closed: a flag that cannot be read is off                   0.03s  
  Failed asserting that true is false.
  Tests:    1 failed, 12 passed (118 assertions)

$ # restored
  Tests:    13 passed (120 assertions)
```

## Web

### BR5: the Content nav item shown while off: the company's value no longer read

Broken: `src/shared/layout/NavMenu.vue`. Test: `src/shared/layout/doors.spec.ts`.

```
$ npx vitest run src/shared/layout/doors.spec.ts   # broken
     × content off: no door switch, no Content item, no Become a writer, for a writer in a company 11ms
     × a company kept out: no Content item for it, while the writer keeps the door (P1 = C) 8ms
      Tests  2 failed | 5 passed (7)

$ # restored
      Tests  7 passed (7)
```

### BR6: a writer-only person let in while off: the router's unavailable redirect removed

Broken: `src/router/index.ts`. Test: `src/router/writerGuard.spec.ts`.

```
$ npx vitest run src/router/writerGuard.spec.ts   # broken
     × content off: a writer-only person sees one plain page, whatever the address 3ms
      Tests  1 failed | 7 passed (8)

$ # restored
      Tests  8 passed (8)
```

