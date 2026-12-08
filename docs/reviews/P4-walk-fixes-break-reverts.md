# P4 walk fixes — break-reverts (verbatim)

Run in a separate checkout of `3c239cc` (Z1–Z5 built), against the test database only (API) and Vitest
(web). Each break is applied, the named test file runs, the file is restored from its copy and the
test runs again (`restored`). Six breaks, all caught; **BR3 at the second attempt**, explained:

- **BR3, first attempt not caught:** narrowing `ManageOffers::make`'s check to open offers changed
  nothing, because the database's partial unique index `offers_live` (company, story, while
  `awaiting_writer`, `awaiting_producer` or `accepted`; P4 run 2) refuses the second row anyway, and
  the action turns that refusal into `offer_exists` (a guard behind a guard). Rule (b) stands on both.
  The second attempt, **BR3b**, narrows the check and lets the index's refusal through untranslated:
  the test gets 500 instead of 409 `offer_exists`. (The index itself cannot be dropped by a
  break-revert: that is a migration.)

| # | Break | Test | Result |
|---|---|---|---|
| BR1 | Z4: the offer tool's "story not open" (optioned) check removed | `SicalaContentToolsTest` (Z4) | caught |
| BR2 | Z4: the offer tool's same-company check removed | `SicalaContentToolsTest` (Z4) | caught |
| BR3 | Z4: the action's rule (b) narrowed to open offers | `AcceptTest` (Z4) | not caught (the index) |
| BR3b | Z4: BR3 and the index's refusal not read as `offer_exists` | `AcceptTest` (Z4) | caught |
| BR4 | Z1: NavGroup no longer opens by itself on its pages | `NavGroup.spec.ts` | caught |
| BR5 | Z2: the title check before a first upload removed | `writer.spec.ts` (Z2) | caught |
| BR6 | Z5: the Content door's suggestions back to the company's | `SicalaPanel.spec.ts` (Z5) | caught |

## API

### BR1: the offer tool's optioned (not open) check removed

Broken: `app/Domain/Content/Sicala/Tools/MakeOfferTool.php`. Test: `tests/Feature/Sicala/SicalaContentToolsTest.php`.

```
$ php vendor/bin/pest tests/Feature/Sicala/SicalaContentToolsTest.php   # broken
  ⨯ the offer tool refuses an optioned story, a second offer from the s… 0.33s  
  Failed asserting that an array has a key 'ok' with the value true.
Failed asserting that true matches expected false.
  Tests:    1 failed, 7 passed (124 assertions)

$ # restored
  Tests:    8 passed (134 assertions)
```

### BR2: the offer tool's same-company check removed

Broken: `app/Domain/Content/Sicala/Tools/MakeOfferTool.php`. Test: `tests/Feature/Sicala/SicalaContentToolsTest.php`.

```
$ php vendor/bin/pest tests/Feature/Sicala/SicalaContentToolsTest.php   # broken
  ⨯ the offer tool refuses an optioned story, a second offer from the s… 0.18s  
  Failed asserting that an array has a key 'ok' with the value true.
Failed asserting that true matches expected false.
  Tests:    1 failed, 7 passed (109 assertions)

$ # restored
  Tests:    8 passed (134 assertions)
```

### BR3: the action's rule (b) narrowed to open offers (an accepted deal no longer blocks)

Broken: `app/Domain/Content/Actions/ManageOffers.php`. Test: `tests/Feature/Content/AcceptTest.php`.

```
$ php vendor/bin/pest tests/Feature/Content/AcceptTest.php   # broken
  Tests:    6 passed (54 assertions)

$ # restored
  Tests:    6 passed (54 assertions)
```

### BR3b: rule (b) narrowed to open offers in the action AND the index's refusal no longer read as offer_exists

Broken: `app/Domain/Content/Actions/ManageOffers.php`. Test: `tests/Feature/Content/AcceptTest.php`.

```
$ php vendor/bin/pest tests/Feature/Content/AcceptTest.php   # broken
  ⨯ a company with an accepted deal makes no new offer on that story (4… 0.11s  
  Expected response status code [409] but received 500.
Failed asserting that 500 is identical to 409.
  Tests:    1 failed, 5 passed (51 assertions)

$ # restored
  Tests:    6 passed (54 assertions)
```

## Web

### BR4: NavGroup no longer opens by itself on its pages

Broken: `src/shared/layout/NavGroup.vue`. Test: `src/shared/layout/NavGroup.spec.ts`.

```
$ npx vitest run src/shared/layout/NavGroup.spec.ts   # broken
     × opens by itself on any of its pages and highlights the section, also on a detail page 5ms
      Tests  1 failed | 3 passed (4)

$ # restored
      Tests  4 passed (4)
```

### BR5: Z2's title check removed (a new story without a title is sent)

Broken: `src/doors/content/StoryEditorPage.vue`. Test: `src/doors/content/writer.spec.ts`.

```
$ npx vitest run src/doors/content/writer.spec.ts   # broken
     × Z2: choosing a file on a new story without a title marks the title, saves nothing, uploads nothing 16ms
      Tests  1 failed | 16 passed (17)

$ # restored
      Tests  17 passed (17)
```

### BR6: the Content door's Sícala suggestions back to the company's

Broken: `src/shared/sicala/SicalaPanel.vue`. Test: `src/shared/sicala/SicalaPanel.spec.ts`.

```
$ npx vitest run src/shared/sicala/SicalaPanel.spec.ts   # broken
     × Z5: the Content door's empty state suggests the writer's questions, never the company's (en) 7ms
     × Z5: the Content door's empty state suggests the writer's questions, never the company's (es) 5ms
      Tests  2 failed | 14 passed (16)

$ # restored
      Tests  16 passed (16)
```

