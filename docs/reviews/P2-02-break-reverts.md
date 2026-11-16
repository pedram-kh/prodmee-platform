# P2-02 break-reverts (half 1)

Status: run 2026-11-15 at `fe836a7` · Author: Claude Code

Each mutation is an exact text replacement in one file (`br2.py`, the P2-01 runner with this chunk's
list, kept outside the repository: it refuses a mutation whose text does not appear exactly once).
The tests named for it are run; below is the runner's filter of the test output (every ✓/⨯ line,
the totals and the assertion lines), unedited; then `git checkout -- <file>`, and
`git status --short -- <file>` must be empty.

**Result: 16 of 16 mutations made the named tests fail; 16 of 16 reverted clean.**

**Walk fixes (half 1), run 2026-11-15 on the uncommitted `P2-02: walk fixes (half 1)` tree: 8 of 8
mutations made the named tests fail; 8 of 8 restored byte-identical.** BR13 was re-run (F6 changed
its rule); WF6, WR1, WF3, WF3w, WR2, WR2b and WF1 are new (section "Walk fixes" at the end). Since the
work was not yet committed, each file was restored from a byte copy taken before the mutation
(`p202_br.py`, outside the repository), not by `git checkout`.

Notes:
- The plan's half 1 list, and what became of each line: the member clause removed (BR1); the policy
  back to role-only (BR2, BR3: the `{project}` binding resolves through `ProjectAccess` first, so a
  role-only policy is invisible to route tests; the direct policy test "the policy asks about the
  project" was added in S6 for these two); notes returned to externals (BR4); the comments route
  open to externals (BR5); the creator not added (BR6); a member allowed to manage people (BR7).
  **"The composite key to `company_user` dropped" no longer applies:** C6 removed that key (leaving a
  company deletes the membership). It is replaced by BR8 (the active-membership check that took its
  place) and BR9 (the composite key to `projects`).
- Added beyond the plan: BR10 (an external's origin and budget filters, a leak found in S4), BR11
  (AND), BR12 (the filter's choices), BR13 (`get_project` for an external), BR14 (the notification),
  BR15 and BR16 (web).
- BR14 exits 2, not 1: the tests read the notification row with `sole()`, so a missing row is a
  `ModelNotFoundException` (a Pest error rather than an assertion failure). It is the failure intended.

### BR1 — The member clause of visible() removed: members and externals see every project

- File: `api/app/Domain/Slate/Services/ProjectAccess.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/ProjectPeopleAccessTest.php tests/Feature/Sicala/SlateToolsTest.php`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\ProjectPeopleAccessTest
  ⨯ a member sees only the projects they are on; an owner and an admin see all                                   0.52s
  ⨯ an external sees only the projects they are on, read-only (403 on every write)                               0.04s
  ✓ an external never receives notes, budget tier, origin, comments or emails                                    0.07s
  ✓ a person who leaves keeps their project rows, which give nothing; rejoining restores access (C6)             0.05s
  ✓ a disabled membership's rows give nothing; re-enabled, they give access again                                0.11s
  ⨯ same person, other company: their project rows in company A give nothing in company B                        0.03s
  ✓ the policy asks about the project, not only the role (behind the binding, D2)                                0.04s
   FAIL  Tests\Feature\Sicala\SlateToolsTest
  ✓ search_projects finds the company's projects with labels in the person's language                            0.03s
  ✓ search_projects matches a format by code, label or company name, exactly                                     0.04s
  ✓ get_project returns the one-pager, the checklist as labels, links and recent comments                        0.07s
  ⨯ P2-02: search_projects and get_project for a member, an external and an owner                                0.03s
  ⨯ an external on no project gets an empty search and not_found                                                 0.02s
  ✓ another company's project, or a made-up id, is not_found; same person, other company                         0.04s
  ✓ the context includes currentProject only when the person can see it with dataset "member on it"              0.07s
  ⨯ the context includes currentProject only when the person can see it with dataset "member not on it"          0.07s
  ✓ the context includes currentProject only when the person can see it with dataset "external on it"            0.06s
  ⨯ the context includes currentProject only when the person can see it with dataset "external not on it"        0.06s
  ✓ the context includes currentProject only when the person can see it with dataset "owner not on it"           0.06s
  ✓ another company's project id in the message adds nothing to the context                                      0.06s
   FAILED  Tests\Feature\Slate\ProjectPeopleAccessTest > a member sees only the projects they are on; an owner and a…
  Failed asserting that two arrays are identical.
  ➜  37▕     expect(listedTitles(actingInCompany($member, $company)))->toBe(['Mine']);
   FAILED  Tests\Feature\Slate\ProjectPeopleAccessTest > an external sees only the projects they are on, read-only (…
  Failed asserting that two arrays are identical.
  ➜  56▕     expect(listedTitles($headers))->toBe(['Shared']);
   FAILED  Tests\Feature\Slate\ProjectPeopleAccessTest > same person, other company: their project rows in company A…
  Failed asserting that two arrays are identical.
  ➜ 146▕     expect(listedTitles($inB))->toBe([]);
    149▕     expect(listedTitles(actingInCompany($person, $a)))->toBe(['In A']);
   FAILED  Tests\Feature\Sicala\SlateToolsTest > P2-02: search_projects and get_project for a member, an external an…
  Failed asserting that two arrays are identical.
    130▕     expect($titles($owner))->toBe(['Owners only', 'Shared'])
  ➜ 131▕         ->and($titles($member))->toBe(['Shared'])
    132▕         ->and($titles($external))->toBe(['Shared'])
    133▕         ->and(foundProjects($member, $company)->first()['budget'] ?? null)->toBe('$5–10M')
   FAILED  Tests\Feature\Sicala\SlateToolsTest > an external on no project gets an empty search and not_found
  Failed asserting that two arrays are identical.
  ➜ 157▕     expect(foundProjects($external, $company)->all())->toBe([])
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/ProjectAccess.php`; `git status --short -- <file>` after: `(clean)`

### BR2 — The policy back to role-only (view and update ignore the project)

- File: `api/app/Domain/Slate/Policies/ProjectPolicy.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/ProjectPeopleAccessTest.php --filter='policy asks'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\ProjectPeopleAccessTest
  ⨯ the policy asks about the project, not only the role (behind the binding, D2)                                0.50s
   FAILED  Tests\Feature\Slate\ProjectPeopleAccessTest > the policy asks about the project, not only the role (behin…
Failed asserting that true is false.
    163▕         expect($allows($member, $ability, $on))->toBeTrue("member $ability on")
  ➜ 164▕             ->and($allows($member, $ability, $off))->toBeFalse("member $ability off")
    165▕             ->and($allows($owner, $ability, $other))->toBeFalse("owner $ability other company");
    167▕     expect($allows($external, 'view', $on))->toBeTrue()
    168▕         ->and($allows($external, 'update', $on))->toBeFalse()
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Policies/ProjectPolicy.php`; `git status --short -- <file>` after: `(clean)`

### BR3 — Update role-only: any internal person may change any project

- File: `api/app/Domain/Slate/Policies/ProjectPolicy.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/ProjectPeopleAccessTest.php --filter='policy asks'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\ProjectPeopleAccessTest
  ⨯ the policy asks about the project, not only the role (behind the binding, D2)                                0.51s
   FAILED  Tests\Feature\Slate\ProjectPeopleAccessTest > the policy asks about the project, not only the role (behin…
Failed asserting that true is false.
    163▕         expect($allows($member, $ability, $on))->toBeTrue("member $ability on")
  ➜ 164▕             ->and($allows($member, $ability, $off))->toBeFalse("member $ability off")
    165▕             ->and($allows($owner, $ability, $other))->toBeFalse("owner $ability other company");
    167▕     expect($allows($external, 'view', $on))->toBeTrue()
    168▕         ->and($allows($external, 'update', $on))->toBeFalse()
  Tests:    1 failed (5 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Policies/ProjectPolicy.php`; `git status --short -- <file>` after: `(clean)`

### BR4 — Notes returned to externals on the project page

- File: `api/app/Domain/Slate/Http/Resources/ProjectDetailResource.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/ProjectPeopleAccessTest.php --filter='never receives'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\ProjectPeopleAccessTest
  ⨯ an external never receives notes, budget tier, origin, comments or emails                                    0.54s
   FAILED  Tests\Feature\Slate\ProjectPeopleAccessTest > an external never receives notes, budget tier, origin, comm…
  Failed asserting that 'Secret note' is null.
     85▕     expect($list->json('data.0.audience'))->toBe('external')->and($list->json('data.0.origin'))->toBeNull()->and($list->json('data.0.budgetTier'))->toBeNull()
  ➜  86▕         ->and($page->json('data.notes'))->toBeNull()->and($page->json('data.budgetTier'))->toBeNull()
     87▕         ->and($page->json('data.origin'))->toBeNull()->and($page->json('data.commentCount'))->toBe(0)
     88▕         ->and($page->json('data.createdBy.name'))->toBeString()
  Tests:    1 failed (6 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Http/Resources/ProjectDetailResource.php`; `git status --short -- <file>` after: `(clean)`

### BR5 — The comments route open to externals (view instead of comment)

- File: `api/app/Domain/Slate/Http/Controllers/ProjectWorkController.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/ProjectPeopleAccessTest.php --filter='never receives'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\ProjectPeopleAccessTest
  ⨯ an external never receives notes, budget tier, origin, comments or emails                                    0.55s
   FAILED  Tests\Feature\Slate\ProjectPeopleAccessTest > an external never receives notes, budget tier, origin, comm…
  Expected response status code [404] but received 200.
Failed asserting that 200 is identical to 404.
     87▕         ->and($page->json('data.origin'))->toBeNull()->and($page->json('data.commentCount'))->toBe(0)
     88▕         ->and($page->json('data.createdBy.name'))->toBeString()
  Tests:    1 failed (13 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Http/Controllers/ProjectWorkController.php`; `git status --short -- <file>` after: `(clean)`

### BR6 — The creator not put on the project

- File: `api/app/Domain/Slate/Actions/CreateProject.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/ProjectsTest.php --filter='creator is on'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\ProjectsTest
  ⨯ P2-02 D3: the creator is on the project they create, in the same transaction                                 0.52s
   FAILED  Tests\Feature\Slate\ProjectsTest > P2-02 D3: the creator is on the project they create, in the same trans…
  Failed asserting that two arrays are identical.
  ➜ 248▕     expect(inCompany($company, fn () => ProjectMember::query()->where('project_id', $id)->pluck('user_id')->all()))->toBe([$member->id]);
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Actions/CreateProject.php`; `git status --short -- <file>` after: `(clean)`

### BR7 — A member allowed to manage people

- File: `api/app/Domain/Slate/Policies/ProjectPolicy.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/ProjectPeopleTest.php --filter='only owners and admins'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\ProjectPeopleTest
  ⨯ only owners and admins add and remove people; a member on the project cannot add themselves or others        0.55s
   FAILED  Tests\Feature\Slate\ProjectPeopleTest > only owners and admins add and remove people; a member on the pro…
  Expected response status code [403] but received 200.
Failed asserting that 200 is identical to 403.
  Tests:    1 failed (1 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Policies/ProjectPolicy.php`; `git status --short -- <file>` after: `(clean)`

### BR8 — The active-membership check removed: a disabled membership can be put on a project (C6)

- File: `api/app/Domain/Tenancy/Services/Companies.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/ProjectPeopleTest.php --filter='only an active membership'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\ProjectPeopleTest
  ⨯ only an active membership of this company, not already on it, can be added (422) with ('disabled')           0.56s
  ✓ only an active membership of this company, not already on it, can be added (422) with ('other company')      0.04s
  ✓ only an active membership of this company, not already on it, can be added (422) with ('unknown')            0.03s
  ✓ only an active membership of this company, not already on it, can be added (422) with ('already on')         0.04s
  ✓ only an active membership of this company, not already on it, can be added (422) with ('not a uuid')         0.03s
   FAILED  Tests\Feature\Slate\ProjectPeopleTest > only an active membership of this company, not already on it, can…
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
     89▕     expect(inCompany($company, fn () => ProjectMember::query()->count()))->toBe(1)
     90▕         ->and(Notification::query()->where('type', 'added_to_project')->count())->toBe(0);
  Tests:    1 failed, 4 passed (17 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Tenancy/Services/Companies.php`; `git status --short -- <file>` after: `(clean)`

### BR9 — The composite key from project_members to projects dropped

- File: `api/database/migrations/2026_11_15_200001_create_project_members_table.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/SchemaTest.php --filter='person is on a project once'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\SchemaTest
  ⨯ P2-02: a person is on a project once, and only on a project of that company                                  0.49s
   FAILED  Tests\Feature\Slate\SchemaTest > P2-02: a person is on a project once, and only on a project of that comp…
  Failed asserting that two strings are identical.
  ➜ 164▕     expect($insert($a->id, $projectOfB->id))->toBe('23503')
    165▕         ->and($insert($a->id, $projectOfA->id))->toBe('ok')
    166▕         ->and($insert($a->id, $projectOfA->id))->toBe('23505');
  Tests:    1 failed (1 assertions)
```

- Reverted: `git checkout -- api/database/migrations/2026_11_15_200001_create_project_members_table.php`; `git status --short -- <file>` after: `(clean)`

### BR10 — An external's budget and origin filters honoured

- File: `api/app/Domain/Slate/Services/ProjectQuery.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/ProjectPeopleFilterTest.php --filter='ignored'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\ProjectPeopleFilterTest
  ⨯ an external's origin and budget filters are ignored, so they cannot learn those fields                       0.52s
   FAILED  Tests\Feature\Slate\ProjectPeopleFilterTest > an external's origin and budget filters are ignored, so the…
  Failed asserting that two arrays are identical.
  ➜  95▕     expect(filteredTitles(actingInCompany($external, $company), ['budgetTier' => '1_3m']))->toBe(['Shared'])
     96▕         ->and(filteredTitles(actingInCompany($external, $company), ['origin' => 'external']))->toBe(['Shared']);
     98▕     expect(filteredTitles(actingInCompany($member, $company), ['budgetTier' => '1_3m']))->toBe([])
     99▕         ->and(filteredTitles(actingInCompany($member, $company), ['budgetTier' => '5_10m']))->toBe(['Shared']);
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/ProjectQuery.php`; `git status --short -- <file>` after: `(clean)`

### BR11 — The people filter is OR instead of AND

- File: `api/app/Domain/Slate/Services/ProjectQuery.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/ProjectPeopleFilterTest.php --filter='AND'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\ProjectPeopleFilterTest
  ⨯ the people filter is AND: every person given is on the project                                               0.56s
  ✓ a card has its first four people and the count, in a fixed number of queries                                 0.07s
  ✓ an external's origin and budget filters are ignored, so they cannot learn those fields                       0.06s
   FAILED  Tests\Feature\Slate\ProjectPeopleFilterTest > the people filter is AND: every person given is on the proj…
  Failed asserting that two arrays are identical.
     35▕     expect(filteredTitles($headers, ['people' => [$mia->id]]))->toBe(['Both', 'Mia'])
  ➜  36▕         ->and(filteredTitles($headers, ['people' => [$mia->id, $lee->id]]))->toBe(['Both'])
     37▕         ->and(filteredTitles($headers, ['people' => [$mia->id], 'q' => 'Mia']))->toBe(['Mia']);
  Tests:    1 failed, 2 passed (18 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/ProjectQuery.php`; `git status --short -- <file>` after: `(clean)`

### BR12 — The filter's choices from every project, not the visible ones

- File: `api/app/Domain/Slate/Services/ProjectPeople.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/ProjectPeopleFilterTest.php --filter='choices'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\ProjectPeopleFilterTest
  ⨯ the filter's choices are the people on projects the viewer can see, by name, never emails                    0.52s
   FAILED  Tests\Feature\Slate\ProjectPeopleFilterTest > the filter's choices are the people on projects the viewer…
  Failed asserting that two arrays are identical.
  ➜  52▕     expect($asMia->collect('data')->pluck('name')->all())->toBe(['Gus', 'Mia'])
     53▕         ->and($asMia->json('data.0.external'))->toBeTrue()
     56▕     expect($names($gus))->toBe(['Gus', 'Mia']);
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/ProjectPeople.php`; `git status --short -- <file>` after: `(clean)`

### BR13 — get_project returns internal notes and comments to an external

**Refreshed after the walk fixes (F6 changed the rule: the keys are left out, not null).** The run
at `fe836a7` is replaced by this one:

- File: `api/app/Domain/Slate/Sicala/Tools/GetProject.php`
- Command (in `api/`): `php -d memory_limit=1G vendor/bin/pest tests/Feature/Sicala/SlateToolsTest.php --filter='P2-02'`
- Exit code with the mutation: 1 (FAILED, as expected)

```diff
--- a/api/app/Domain/Slate/Sicala/Tools/GetProject.php
+++ b/api/app/Domain/Slate/Sicala/Tools/GetProject.php
@@ -137,3 +137,2 @@
         if (! $internal) {
-            unset($fields['origin'], $fields['budget'], $fields['internalNotes'], $fields['recentComments']);
         }
```

```
   FAIL  Tests\Feature\Sicala\SlateToolsTest
  ⨯ P2-02: search_projects and get_project for a member, an external an… 0.76s
   FAILED  Tests\Feature\Sicala\SlateToolsTest > P2-02: search_projects and…
  ➜ 143▕         ->and($outside)->not->toHaveKeys(['internalNotes'])
  Tests:    1 failed (12 assertions)
```

- Restored from a byte copy taken before the mutation (the work was uncommitted); byte-identical after: `True`

### BR14 — The person added is not told

- File: `api/app/Domain/Slate/Actions/ManageProjectPeople.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/ProjectPeopleTest.php --filter='person is told|emails them'`
- Exit code with the mutation: 2 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\ProjectPeopleTest
  ⨯ an owner and an admin add an active member; it is recorded and the person is told with ('owner')             0.52s
  ⨯ an owner and an admin add an active member; it is recorded and the person is told with ('admin')             0.04s
  ⨯ adding a person emails them in their language, only while mail.outbound is on                                0.04s
   FAILED  Tests\Feature\Slate\ProjectPeopleTest > an owner and an admin add an active membe…  ModelNotFoundException
   FAILED  Tests\Feature\Slate\ProjectPeopleTest > an owner and an admin add an active membe…  ModelNotFoundException
   FAILED  Tests\Feature\Slate\ProjectPeopleTest > adding a person emails them in their lang…  ModelNotFoundException
  Tests:    3 failed (9 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Actions/ManageProjectPeople.php`; `git status --short -- <file>` after: `(clean)`

### BR15 — The web filter bar shows origin and budget to an external

- File: `web/src/doors/slate/ProjectFilterBar.vue`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/doors/slate/people.spec.ts -t external"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
     × an external has no origin or budget filter 11ms
 Test Files  1 failed (1)
      Tests  1 failed | 1 passed | 5 skipped (7)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/doors/slate/people.spec.ts > the people filter (D12, AND) > an external has no origin or budget filter
AssertionError: expected true to be false // Object.is equality
- Expected
+ Received
    239|     expect(wrapper.find('[data-test="filter-origin"]').exists()).toBe(…
    240|     expect(wrapper.find('[data-test="filter-budget"]').exists()).toBe(…
    241|     expect(wrapper.find('[data-test="filter-format"]').exists()).toBe(…
```

- Reverted: `git checkout -- web/src/doors/slate/ProjectFilterBar.vue`; `git status --short -- <file>` after: `(clean)`

### BR16 — The web drops the people filter from the request

- File: `web/src/doors/slate/useProjectFilters.ts`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/doors/slate/people.spec.ts -t filter"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
     × sends every person ticked as filter[people][] 4ms
 Test Files  1 failed (1)
      Tests  1 failed | 2 passed | 4 skipped (7)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/doors/slate/people.spec.ts > the people filter (D12, AND) > sends every person ticked as filter[people][]
AssertionError: expected {} to deeply equal { 'filter[people][]': [ 'u1', 'u2' ] }
- Expected
+ Received
```

- Reverted: `git checkout -- web/src/doors/slate/useProjectFilters.ts`; `git status --short -- <file>` after: `(clean)`

## Walk fixes (half 1)


### WF6 — search_projects gives an external a budget key (null) again (walk F6)

- File: `api/app/Domain/Slate/Sicala/Tools/SearchProjects.php`
- Command (in `api/`): `php -d memory_limit=1G vendor/bin/pest tests/Feature/Sicala/SlateToolsTest.php --filter='P2-02'`
- Exit code with the mutation: 1 (FAILED, as expected)

```diff
--- a/api/app/Domain/Slate/Sicala/Tools/SearchProjects.php
+++ b/api/app/Domain/Slate/Sicala/Tools/SearchProjects.php
@@ -125,3 +125,3 @@
             if (! $internal) {
-                unset($rows[array_key_last($rows)]['budget']);
+                $rows[array_key_last($rows)]['budget'] = null;
             }
```

```
   FAIL  Tests\Feature\Sicala\SlateToolsTest
  ⨯ P2-02: search_projects and get_project for a member, an external an… 0.62s
   FAILED  Tests\Feature\Sicala\SlateToolsTest > P2-02: search_projects and…
  ➜ 135▕         ->and(foundProjects($external, $company)->first())->not->toHaveKey('budget')
  Tests:    1 failed (5 assertions)
```

- Restored from a byte copy taken before the mutation (the work was uncommitted); byte-identical after: `True`

### WR1 — audience() fails open again: any role but "external" is internal (review R1)

- File: `api/app/Domain/Slate/Services/ProjectAccess.php`
- Command (in `api/`): `php -d memory_limit=1G vendor/bin/pest tests/Feature/Slate/ProjectPeopleAccessTest.php --filter='audience fails closed'`
- Exit code with the mutation: 1 (FAILED, as expected)

```diff
--- a/api/app/Domain/Slate/Services/ProjectAccess.php
+++ b/api/app/Domain/Slate/Services/ProjectAccess.php
@@ -90,3 +90,3 @@
     {
-        return in_array($this->current->role(), self::INTERNAL_ROLES, true) ? self::INTERNAL : self::EXTERNAL;
+        return $this->current->role() === 'external' ? self::EXTERNAL : self::INTERNAL;
     }
```

```
   FAIL  Tests\Feature\Slate\ProjectPeopleAccessTest
  ✓ the audience fails closed: only owner, admin and member are interna… 0.55s
  ✓ the audience fails closed: only owner, admin and member are interna… 0.01s
  ✓ the audience fails closed: only owner, admin and member are interna… 0.01s
  ✓ the audience fails closed: only owner, admin and member are interna… 0.01s
  ⨯ the audience fails closed: only owner, admin and member are interna… 0.02s
  ⨯ the audience fails closed: only owner, admin and member are interna… 0.01s
  ⨯ the audience fails closed: only owner, admin and member are interna… 0.01s
   FAILED  Tests\Feature\Slate\ProjectPeopleAccessTest > the audience fails…
  Failed asserting that two strings are identical.
  ➜ 209▕     expect($seen)->toBe($audience);
   FAILED  Tests\Feature\Slate\ProjectPeopleAccessTest > the audience fails…
  Failed asserting that two strings are identical.
  ➜ 209▕     expect($seen)->toBe($audience);
   FAILED  Tests\Feature\Slate\ProjectPeopleAccessTest > the audience fails…
  Failed asserting that two strings are identical.
  ➜ 209▕     expect($seen)->toBe($audience);
  Tests:    3 failed, 4 passed (7 assertions)
```

- Restored from a byte copy taken before the mutation (the work was uncommitted); byte-identical after: `True`

### WF3 — The activity row does not name the person (walk F3)

- File: `api/app/Domain/Tenancy/Http/Controllers/CompanyActivityController.php`
- Command (in `api/`): `php -d memory_limit=1G vendor/bin/pest tests/Feature/Slate/ProjectPeopleTest.php --filter='walk F3'`
- Exit code with the mutation: 1 (FAILED, as expected)

```diff
--- a/api/app/Domain/Tenancy/Http/Controllers/CompanyActivityController.php
+++ b/api/app/Domain/Tenancy/Http/Controllers/CompanyActivityController.php
@@ -64,3 +64,3 @@
 
-            return new ActivityEntryView($e, $e->actorId === null ? null : ($people[$e->actorId]->name ?? null), $label, is_string($person) ? $person : null, is_string($person) ? ($people[$person]->name ?? null) : null);
+            return new ActivityEntryView($e, $e->actorId === null ? null : ($people[$e->actorId]->name ?? null), $label, is_string($person) ? $person : null, null);
         }, $entries);
```

```
   FAIL  Tests\Feature\Slate\ProjectPeopleTest
  ⨯ the company activity names the person added and removed, read now:…  0.84s
   FAILED  Tests\Feature\Slate\ProjectPeopleTest > the company activity name…
  Failed asserting that two arrays are equal.
  -            'name' => 'Mia'
  +            'name' => null
  -            'name' => 'Mia'
  +            'name' => null
  ➜ 192▕     expect($named)->toEqual([
  Tests:    1 failed (6 assertions)
```

- Re-run after the person id moved into the view (the mutated line changed); restored from a byte copy taken before the mutation (the work was uncommitted); byte-identical after: `True`

### WF3w — The web sentence leaves the person out (walk F3)

- File: `web/src/shared/activity/activityText.ts`
- Command (in `web/`): `npx vitest run src/shared/activity/activityText.spec.ts`
- Exit code with the mutation: 1 (FAILED, as expected)

```diff
--- a/web/src/shared/activity/activityText.ts
+++ b/web/src/shared/activity/activityText.ts
@@ -60,3 +60,2 @@
     // P2-02 walk F3: the person a project row is about, named by the API at read time.
-    person: e.person?.name ?? t('activity.someone'),
     role: role(p['role']),
```

```
     × names the person added and removed, in English and Spanish 4ms
     × says "someone" when the account is gone 0ms
 Test Files  1 failed (1)
 FAIL  src/shared/activity/activityText.spec.ts > activityText: a project person row (P2-02 walk F3) > names the person added and removed, in English and Spanish
AssertionError: expected 'Olga added  to La frontera' to be 'Olga added Mia to La frontera' // Object.is equality
Expected: "Olga added Mia to La frontera"
Received: "Olga added  to La frontera"
 FAIL  src/shared/activity/activityText.spec.ts > activityText: a project person row (P2-02 walk F3) > says "someone" when the account is gone
AssertionError: expected 'Olga added  to La frontera' to be 'Olga added someone to La frontera' // Object.is equality
Expected: "Olga added someone to La frontera"
Received: "Olga added  to La frontera"
```

- Restored from a byte copy taken before the mutation (the work was uncommitted); byte-identical after: `True`

### WR2 — added_to_project leads nowhere again (review R2)

- File: `web/src/shared/notifications/notificationTarget.ts`
- Command (in `web/`): `npx vitest run src/shared/notifications/NotificationList.spec.ts`
- Exit code with the mutation: 1 (FAILED, as expected)

```diff
--- a/web/src/shared/notifications/notificationTarget.ts
+++ b/web/src/shared/notifications/notificationTarget.ts
@@ -12,3 +12,3 @@
 export async function notificationTarget(n: NotificationResource): Promise<string | null> {
-  if (n.type !== 'added_to_project') return null
+  if (n.type !== 'added_to_project' || n.type === 'added_to_project') return null
   const projectId = n.data['project']
```

```
     × opens the project, asked in the notification's own company, and makes that company active 34ms
     × leads to the notifications page when the project can no longer be seen, and keeps the company 3ms
 Test Files  1 failed (1)
 FAIL  src/shared/notifications/NotificationList.spec.ts > NotificationList: added_to_project > opens the project, asked in the notification's own company, and makes that company active
AssertionError: expected "vi.fn()" to be called with arguments: [ 'p1', …(1) ]
 FAIL  src/shared/notifications/NotificationList.spec.ts > NotificationList: added_to_project > leads to the notifications page when the project can no longer be seen, and keeps the company
AssertionError: expected '/' to be '/notifications' // Object.is equality
Expected: "/notifications"
Received: "/"
```

- Restored from a byte copy taken before the mutation (the work was uncommitted); byte-identical after: `True`

### WR2b — The project is opened without asking whether the person can still see it (review R2)

- File: `web/src/shared/notifications/notificationTarget.ts`
- Command (in `web/`): `npx vitest run src/shared/notifications/NotificationList.spec.ts`
- Exit code with the mutation: 1 (FAILED, as expected)

```diff
--- a/web/src/shared/notifications/notificationTarget.ts
+++ b/web/src/shared/notifications/notificationTarget.ts
@@ -18,3 +18,2 @@
   const response = await v1ProjectsShow(projectId, { headers: { 'X-Company': companyId } })
-  if (response.status !== 200) return '/notifications'
```

```
     × leads to the notifications page when the project can no longer be seen, and keeps the company 4ms
 Test Files  1 failed (1)
 FAIL  src/shared/notifications/NotificationList.spec.ts > NotificationList: added_to_project > leads to the notifications page when the project can no longer be seen, and keeps the company
AssertionError: expected '/projects/p1' to be '/notifications' // Object.is equality
Expected: "/notifications"
Received: "/projects/p1"
```

- Restored from a byte copy taken before the mutation (the work was uncommitted); byte-identical after: `True`

### WF1 — The people filter does not mark externals (walk F1)

- File: `web/src/doors/slate/ProjectFilterBar.vue`
- Command (in `web/`): `npx vitest run src/doors/slate/people.spec.ts`
- Exit code with the mutation: 1 (FAILED, as expected)

```diff
--- a/web/src/doors/slate/ProjectFilterBar.vue
+++ b/web/src/doors/slate/ProjectFilterBar.vue
@@ -176,3 +176,3 @@
             :model-value="picked.has(p.id)"
-            :label="p.external ? `${p.name} · ${t('slate.people.external')}` : p.name"
+            :label="p.name"
             @update:model-value="togglePerson(p.id, Boolean($event))"
```

```
     × offers the people on visible projects; ticking adds them, unticking removes them 23ms
 Test Files  1 failed (1)
 FAIL  src/doors/slate/people.spec.ts > the people filter (D12, AND) > offers the people on visible projects; ticking adds them, unticking removes them
AssertionError: expected 'Gus Guest' to be 'Gus Guest · External' // Object.is equality
Expected: "Gus Guest · External"
Received: "Gus Guest"
```

- Restored from a byte copy taken before the mutation (the work was uncommitted); byte-identical after: `True`

---

# Half 2 break-reverts (co-productions)

Status: run 2026-11-15 at `4c460b4` (BR28 run again at `821f117`, below) · Author: Claude Code

The same runner (`br3.py`, this chunk's half 2 list), the same rules: one exact replacement in one
file, the named tests run, the runner's filter of their output unedited, then `git checkout`, and
the file must be clean.

**Result: 22 of 22 mutations made the named tests fail (BR28 on its second run, see below); 22 of
22 reverted clean.**

Notes:
- **BR28 survived its first run.** A read grant is refused in two places: the policy (`update` =
  edits) and `PartnerWrite`'s re-read (403 for a read grant). The test first named for it,
  "a read-only partner cannot write", exercises the write routes, where `PartnerWrite` still
  refused every write, so the mutated policy went unnoticed. The policy is visible directly in the
  project page's `can.update`, which "partner_read: …" asserts; with that test named too, the
  mutation fails (run again at `821f117`, which changes only a web spec). Both layers stay.
- BR26 and BR27 exit 2 (errors, not assertion failures): BR26 throws the `ValueError` that
  `tryFrom` prevents (the 500 a 'partner' role would have caused); BR27's write never waits on the
  partnership row, because without the re-read there is no `FOR SHARE`, so the concurrency test's
  wait times out. Both are the failures intended.
- The addendum's list, and what became of each line: the grant's status (BR17); the partner table's
  composite key (BR21); S7 outside a listed action (BR22); a read-only partner's write (BR28);
  comments for a read-only partner (BR29); the code-attempt limit (BR32); a partner's member
  accepting (BR33); a third company through `PartnerAccess` (BR19); C1's checks (BR23 role, BR24
  binding, BR25 nested `runAs`, BR26 the policies); C2 (BR27); C5 (BR35); C8 (BR18); C9 (BR34);
  C10 (BR31). Added: BR20 (D9), BR30 (origin), BR36 (P16 = B), BR37 and BR38 (web).

### BR17 — The grant's `status = active` removed: an invited, declined or removed partnership gives access

- File: `api/app/Domain/Slate/Services/PartnerAccess.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnerReadsTest.php --filter='nothing is shared'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\PartnerReadsTest
  ⨯ nothing is shared before acceptance, after a decline, a removal or leaving with ('invited')                  0.57s
  ⨯ nothing is shared before acceptance, after a decline, a removal or leaving with ('declined')                 0.05s
  ⨯ nothing is shared before acceptance, after a decline, a removal or leaving with ('removed')                  0.05s
   FAILED  Tests\Feature\Coproduction\PartnerReadsTest > nothing is shared before acceptance, after a decline, a rem…
  Failed asserting that two arrays are identical.
  ➜ 128▕     expect(boardTitles($s['bea'], $s['beta']))->toBe([]);
   FAILED  Tests\Feature\Coproduction\PartnerReadsTest > nothing is shared before acceptance, after a decline, a rem…
  Failed asserting that two arrays are identical.
  ➜ 128▕     expect(boardTitles($s['bea'], $s['beta']))->toBe([]);
   FAILED  Tests\Feature\Coproduction\PartnerReadsTest > nothing is shared before acceptance, after a decline, a rem…
  Failed asserting that two arrays are identical.
  ➜ 128▕     expect(boardTitles($s['bea'], $s['beta']))->toBe([]);
  Tests:    3 failed (6 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/PartnerAccess.php`; `git status --short -- <file>` after: `(clean)`

### BR18 — C8: the owner company's status condition removed from the grant

- File: `api/app/Domain/Slate/Services/PartnerAccess.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnerReadsTest.php tests/Feature/Coproduction/PartnerSetterTest.php --filter='C8'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\PartnerReadsTest
  ⨯ C8: a suspended owner's shared project leaves the partner's board and its page is 404; a suspended partner…  0.56s
   FAIL  Tests\Feature\Coproduction\PartnerSetterTest
  ✓ PartnerAccess grants only active partnerships of an active owner company (C8) with ('active owner')          0.03s
  ⨯ PartnerAccess grants only active partnerships of an active owner company (C8) with ('suspended owner')       0.03s
  ✓ PartnerAccess grants only active partnerships of an active owner company (C8) with ('invited')               0.02s
  ✓ PartnerAccess grants only active partnerships of an active owner company (C8) with ('declined')              0.02s
  ✓ PartnerAccess grants only active partnerships of an active owner company (C8) with ('removed')               0.02s
   FAILED  Tests\Feature\Coproduction\PartnerReadsTest > C8: a suspended owner's shared project leaves the partner's…
  Failed asserting that two arrays are identical.
  ➜ 150▕     expect(boardTitles($s['bea'], $s['beta']))->toBe([]);
   FAILED  Tests\Feature\Coproduction\PartnerSetterTest > PartnerAccess grants only active partnerships of an active…
  Failed asserting that '01a1e017-7e59-71a5-a22f-261132c04e43' is identical to null.
  ➜ 155▕     expect($found?->partnerGrant?->grantId)->toBe($case === 'active owner' ? $row->id : null);
  Tests:    2 failed, 4 passed (7 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/PartnerAccess.php`; `git status --short -- <file>` after: `(clean)`

### BR19 — A third company through PartnerAccess: the partner company condition removed

- File: `api/app/Domain/Slate/Services/PartnerAccess.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnerReadsTest.php --filter='third company'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\PartnerReadsTest
  ⨯ a third company sees nothing of a shared project                                                             0.57s
   FAILED  Tests\Feature\Coproduction\PartnerReadsTest > a third company sees nothing of a shared project
  Failed asserting that two arrays are identical.
  ➜ 140▕     expect(boardTitles($carl, $third))->toBe([])
    141▕         ->and(getJson('/api/v1/projects/people', $headers)->assertOk()->json('data'))->toBe([]);
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/PartnerAccess.php`; `git status --short -- <file>` after: `(clean)`

### BR20 — A partner member sees every shared project (the partner-people rule removed, D9)

- File: `api/app/Domain/Slate/Services/PartnerAccess.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnerReadsTest.php --filter='partner member sees'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\PartnerReadsTest
  ⨯ a partner member sees a shared project only when the partner put them on it; an external of the partner nev… 0.58s
   FAILED  Tests\Feature\Coproduction\PartnerReadsTest > a partner member sees a shared project only when the partne…
  Failed asserting that two arrays are identical.
    114▕     expect(boardTitles($on, $s['beta']))->toBe(['The Border']);
  ➜ 116▕     expect(boardTitles($off, $s['beta']))->toBe([]);
  Tests:    1 failed (4 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/PartnerAccess.php`; `git status --short -- <file>` after: `(clean)`

### BR21 — The partner table's composite key on the partnership dropped

- File: `api/database/migrations/2026_11_15_300003_create_partner_project_members_table.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/CoproductionSchemaTest.php --filter='own company'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\CoproductionSchemaTest
  ⨯ a partner people row must point at a partnership of its own company (23503)                                  0.52s
   FAILED  Tests\Feature\Coproduction\CoproductionSchemaTest > a partner people row must point at a partnership of i…
  Failed asserting that two strings are identical.
  ➜  20▕     expect($insert($third->id))->toBe('23503')
     21▕         ->and($insert($owner->id))->toBe('23503')
     22▕         ->and($insert($partner->id))->toBe('ok')
     23▕         ->and($insert($partner->id))->toBe('23505');
  Tests:    1 failed (1 assertions)
```

- Reverted: `git checkout -- api/database/migrations/2026_11_15_300003_create_partner_project_members_table.php`; `git status --short -- <file>` after: `(clean)`

### BR22 — S7 used outside a listed action

- File: `api/app/Domain/Slate/Services/ProjectPages.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Tenancy/TenancyArchTest.php --filter='setters listed'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Tenancy\TenancyArchTest
  ⨯ the current company is set only by the setters listed in tenancy.md                                          0.51s
   FAILED  Tests\Feature\Tenancy\TenancyArchTest > the current company is set only by the setters listed in tenancy.…
  Failed asserting that two arrays are identical.
  ➜ 146▕     expect($offences)->toBe([]);
  Tests:    1 failed (1 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/ProjectPages.php`; `git status --short -- <file>` after: `(clean)`

### BR23 — C1: inside S7 role() is the person's role at the partner, not 'partner'

- File: `api/app/Support/Tenancy/CurrentCompany.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnerSetterTest.php --filter='inside S7'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\PartnerSetterTest
  ⨯ inside S7 only the granted project is visible, its audience comes from the grant, and nothing internal is a… 0.53s
   FAILED  Tests\Feature\Coproduction\PartnerSetterTest > inside S7 only the granted project is visible, its audienc…
  Failed asserting that two arrays are identical.
  ➜ 108▕     expect($seen)->toBe([
  Tests:    1 failed (1 assertions)
```

- Reverted: `git checkout -- api/app/Support/Tenancy/CurrentCompany.php`; `git status --short -- <file>` after: `(clean)`

### BR24 — C1: visible() inside S7 not bound to the granted project

- File: `api/app/Domain/Slate/Services/ProjectAccess.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnerSetterTest.php --filter='inside S7'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\PartnerSetterTest
  ⨯ inside S7 only the granted project is visible, its audience comes from the grant, and nothing internal is a… 0.52s
   FAILED  Tests\Feature\Coproduction\PartnerSetterTest > inside S7 only the granted project is visible, its audienc…
  Failed asserting that two arrays are identical.
  ➜ 108▕     expect($seen)->toBe([
  Tests:    1 failed (1 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/ProjectAccess.php`; `git status --short -- <file>` after: `(clean)`

### BR25 — C1: runAs allowed inside asPartner

- File: `api/app/Support/Tenancy/CurrentCompany.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnerSetterTest.php --filter='refuses nesting'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\PartnerSetterTest
  ⨯ asPartner refuses nesting, runAs inside it, and a start outside the grant's partner company                  0.53s
   FAILED  Tests\Feature\Coproduction\PartnerSetterTest > asPartner refuses nesting, runAs inside it, and a start ou…
  Failed asserting that two arrays are identical.
  ➜  78▕     expect([$nested, $runAsInside, $elsewhere])->toBe([LogicException::class, LogicException::class, CompanyMismatch::class]);
  Tests:    1 failed (1 assertions)
```

- Reverted: `git checkout -- api/app/Support/Tenancy/CurrentCompany.php`; `git status --short -- <file>` after: `(clean)`

### BR26 — C1: the Tenancy policies back to CompanyRole::from (a 'partner' role fails instead of being refused)

- File: `api/app/Domain/Tenancy/Policies/MembershipPolicy.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnerSetterTest.php --filter='Tenancy policies|inside S7'`
- Exit code with the mutation: 2 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\PartnerSetterTest
  ⨯ inside S7 only the granted project is visible, its audience comes from the grant, and nothing internal is a… 0.52s
  ⨯ the Tenancy policies refuse an unknown role instead of failing (C1: CompanyRole::tryFrom)                    0.02s
   FAILED  Tests\Feature\Coproduction\PartnerSetterTest > inside S7 only the granted project is visible,…  ValueError
   FAILED  Tests\Feature\Coproduction\PartnerSetterTest > the Tenancy policies refuse an unknown role in…  ValueError
  Tests:    2 failed (0 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Tenancy/Policies/MembershipPolicy.php`; `git status --short -- <file>` after: `(clean)`

### BR27 — C2: the grant re-read removed (the binding's grant is used)

- File: `api/app/Domain/Slate/Actions/PartnerWrite.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Concurrency/ConcurrentPartnerWriteTest.php`
- Exit code with the mutation: 2 (FAILED, as expected)

```
   FAIL  Tests\Feature\Concurrency\ConcurrentPartnerWriteTest
  ⨯ the owner removes the partner while its write waits: the write is refused and writes nothing                11.04s
  ⨯ the owner narrows edit to read while a checklist tick waits: the tick is refused (403) and writes nothing   10.93s
   FAILED  Tests\Feature\Concurrency\ConcurrentPartnerWriteTest > the owner removes the partner wh…  RuntimeException
   FAILED  Tests\Feature\Concurrency\ConcurrentPartnerWriteTest > the owner narrows edit to read w…  RuntimeException
  Tests:    2 failed (0 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Actions/PartnerWrite.php`; `git status --short -- <file>` after: `(clean)`

### BR28 — A read-only partner's write allowed

- File: `api/app/Domain/Slate/Policies/ProjectPolicy.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnerWritesTest.php --filter='read-only partner'`
- Exit code with the mutation: 0 (PASSED — the mutation survived)

```
   PASS  Tests\Feature\Coproduction\PartnerWritesTest
  ✓ a read-only partner cannot write: every write route is 403 and nothing changes                               0.59s
  Tests:    1 passed (8 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Policies/ProjectPolicy.php`; `git status --short -- <file>` after: `(clean)`

### BR29 — Comments shown to a read-only partner

- File: `api/app/Domain/Slate/Services/ProjectAccess.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnerReadsTest.php --filter='partner_read'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\PartnerReadsTest
  ⨯ partner_read: creative fields, links, checklist, budget, people; never notes, origin, comments or emails     0.58s
   FAILED  Tests\Feature\Coproduction\PartnerReadsTest > partner_read: creative fields, links, checklist, budget, pe…
  Failed asserting that 1 is identical to 0.
     84▕         ->and($page->json('data.partnership'))->toBe(['id' => $s['row']->id, 'access' => 'read'])
     85▕         ->and($page->json('data.budgetTier'))->toBe('5_10m')
     86▕         ->and($page->json('data.notes'))->toBeNull()
     87▕         ->and($page->json('data.origin'))->toBeNull()
  ➜  88▕         ->and($page->json('data.commentCount'))->toBe(0)
     89▕         ->and($page->json('data.links.0.label'))->toBe('Bible')
     90▕         ->and($page->json('data.checklist.items.0.doneBy.name'))->toBe('Ana')
     91▕         ->and($page->json('data.can'))->toBe(['update' => false, 'comment' => false, 'managePeople' => false, 'managePartners' => false, 'managePartnerPeople' => true, 'leave' => true, 'archive' => false, 'restore' => false])
     92▕         ->and($people->collect('data')->pluck('name')->all())->toBe(['Ana'])
  Tests:    1 failed (9 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/ProjectAccess.php`; `git status --short -- <file>` after: `(clean)`

### BR30 — Origin shown to a partner on its board

- File: `api/app/Domain/Slate/Http/Resources/ProjectResource.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnerReadsTest.php --filter='on its board'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\PartnerReadsTest
  ⨯ the partner sees a shared project on its board with the owner's name and "Coprod"; the owner's card is mark… 0.58s
   FAILED  Tests\Feature\Coproduction\PartnerReadsTest > the partner sees a shared project on its board with the own…
  Failed asserting that 'external' is null.
     60▕         ->and(data_get($partnerCards, 'The Border.sharedBy'))->toBe(['id' => $s['acme']->id, 'name' => 'Acme'])
     61▕         ->and(data_get($partnerCards, 'The Border.coprod'))->toBeTrue()
     62▕         ->and(data_get($partnerCards, 'The Border.audience'))->toBe('partner_read')
     63▕         ->and(data_get($partnerCards, 'The Border.budgetTier'))->toBe('5_10m')
  ➜  64▕         ->and(data_get($partnerCards, 'The Border.origin'))->toBeNull()
     65▕         ->and(data_get($partnerCards, 'The Border.format.name'))->toBe('Telenovela')
     66▕         ->and(data_get($partnerCards, 'The Border.checklist.done'))->toBe(1)
     67▕         ->and(data_get($partnerCards, 'Beta own.coprod'))->toBeFalse()
     68▕         ->and(data_get($partnerCards, 'Beta own.sharedBy'))->toBeNull()
  Tests:    1 failed (8 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Http/Resources/ProjectResource.php`; `git status --short -- <file>` after: `(clean)`

### BR31 — C10: a partner's update accepts notes

- File: `api/app/Domain/Slate/Http/Requests/ProjectRequest.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnerWritesTest.php --filter='C10'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\PartnerWritesTest
  ⨯ C10: a partner's update with notes or origin is 422 and writes nothing, even with an allowed field with dat… 0.57s
  ✓ C10: a partner's update with notes or origin is 422 and writes nothing, even with an allowed field with dat… 0.04s
  ⨯ C10: a partner's update with notes or origin is 422 and writes nothing, even with an allowed field with dat… 0.04s
   FAILED  Tests\Feature\Coproduction\PartnerWritesTest > C10: a partner's update with notes or origin is 422 and wr…
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
     60▕     expect([$row->title, $row->notes, $row->origin])->toBe(['The Border', 'Secret note', 'external'])
   FAILED  Tests\Feature\Coproduction\PartnerWritesTest > C10: a partner's update with notes or origin is 422 and wr…
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
     60▕     expect([$row->title, $row->notes, $row->origin])->toBe(['The Border', 'Secret note', 'external'])
  Tests:    2 failed, 1 passed (8 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Http/Requests/ProjectRequest.php`; `git status --short -- <file>` after: `(clean)`

### BR32 — The code-attempt rate limit removed

- File: `api/app/Domain/Slate/Actions/ManagePartnerships.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnershipsTest.php --filter='10 code attempts'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\PartnershipsTest
  ⨯ 10 code attempts an hour per company, valid or not; the 11th is 429 with Retry-After (P7, P21 = A)           0.68s
   FAILED  Tests\Feature\Coproduction\PartnershipsTest > 10 code attempts an hour per company, valid or not; the 11t…
  Expected response status code [429] but received 409.
Failed asserting that 409 is identical to 429.
  Tests:    1 failed (11 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Actions/ManagePartnerships.php`; `git status --short -- <file>` after: `(clean)`

### BR33 — A partner's member allowed to accept, decline and leave (D7 b)

- File: `api/app/Domain/Slate/Policies/ProjectPolicy.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnershipsTest.php --filter='accept|leave'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\PartnershipsTest
  ✓ the partner's owners and admins accept (D7 b); its members cannot; the owner is told and now sees its name…  0.59s
  ✓ the partner's owners and admins accept (D7 b); its members cannot; the owner is told and now sees its name…  0.06s
  ⨯ the partner's owners and admins accept (D7 b); its members cannot; the owner is told and now sees its name…  0.05s
  ✓ C8: a suspended owner company's invitations are not shown and cannot be accepted; reactivated, they are bac… 0.04s
  ✓ the partner's owners and admins leave; its members cannot; the owner is told (D7 b) with ('owner')           0.05s
  ✓ the partner's owners and admins leave; its members cannot; the owner is told (D7 b) with ('admin')           0.05s
  ⨯ the partner's owners and admins leave; its members cannot; the owner is told (D7 b) with ('member')          0.05s
   FAILED  Tests\Feature\Coproduction\PartnershipsTest > the partner's owners and admins accept (D7 b); its members…
  Expected response status code [403] but received 200.
Failed asserting that 200 is identical to 403.
    150▕         expect($row->refresh()->status)->toBe('invited');
   FAILED  Tests\Feature\Coproduction\PartnershipsTest > the partner's owners and admins leave; its members cannot;…
  Expected response status code [403] but received 204.
Failed asserting that 204 is identical to 403.
    243▕         expect($row->refresh()->status)->toBe('active');
  Tests:    2 failed, 5 passed (30 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Policies/ProjectPolicy.php`; `git status --short -- <file>` after: `(clean)`

### BR34 — C9: the pending invitation returns one more field of the project

- File: `api/app/Domain/Slate/Http/Resources/PartnerInvitationResource.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnershipsTest.php --filter='C9'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\PartnershipsTest
  ⨯ C9: a pending invitation shows the partner exactly the inviting company, the title, the inviter, the access… 0.59s
   FAILED  Tests\Feature\Coproduction\PartnershipsTest > C9: a pending invitation shows the partner exactly the invi…
  Failed asserting that two arrays are identical.
  ➜ 124▕     expect(array_keys($invitation))->toBe(['id', 'ownerCompany', 'projectTitle', 'invitedBy', 'access', 'invitedAt'])
    125▕         ->and($response->json('data.0.ownerCompany'))->toBe(['id' => $acme->id, 'name' => 'Acme'])
    126▕         ->and($response->json('data.0.projectTitle'))->toBe('The Border')
    127▕         ->and($response->json('data.0.invitedBy'))->toBe(['id' => $ana->id, 'name' => 'Ana'])
    128▕         ->and($response->json('data.0.access'))->toBe('edit')
  Tests:    1 failed (3 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Http/Resources/PartnerInvitationResource.php`; `git status --short -- <file>` after: `(clean)`

### BR35 — C5: archiving a shared project ends its partnerships

- File: `api/app/Domain/Slate/Actions/ManagePartnerships.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnershipsTest.php --filter='C5, P20'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\PartnershipsTest
  ⨯ C5, P20: archiving and restoring a shared project keeps the partnership and tells the partner in the app on… 0.56s
   FAILED  Tests\Feature\Coproduction\PartnershipsTest > C5, P20: archiving and restoring a shared project keeps the…
  Failed asserting that two strings are identical.
  ➜ 263▕     expect($row->refresh()->status)->toBe('active')
    264▕         ->and(Notification::query()->where('user_id', $bea->id)->orderBy('created_at')->pluck('type')->all())->toBe(['coproduction_archived', 'coproduction_restored'])
    265▕         ->and(Notification::query()->where('user_id', $bea->id)->whereNotNull('emailed_at')->count())->toBe(0);
  Tests:    1 failed (3 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Actions/ManagePartnerships.php`; `git status --short -- <file>` after: `(clean)`

### BR36 — P16 = B: a partner's external can be put on a shared project

- File: `api/app/Domain/Slate/Actions/ManagePartnerPeople.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnerPeopleTest.php --filter='P16'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\PartnerPeopleTest
  ⨯ a partner member cannot manage the partner's people; an external of the partner cannot be added (P16 = B);…  0.59s
   FAILED  Tests\Feature\Coproduction\PartnerPeopleTest > a partner member cannot manage the partner's people; an ex…
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
     52▕     expect(inCompany($beta, fn () => PartnerProjectMember::query()->count()))->toBe(1);
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Actions/ManagePartnerPeople.php`; `git status --short -- <file>` after: `(clean)`

### BR37 — The web board offers a move on a read-only shared card

- File: `web/src/doors/slate/ProjectBoard.vue`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/doors/slate/partners.spec.ts -t board"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
     × the board does not offer a move for a project shared read-only; edit can move it (P11) 25ms
 Test Files  1 failed (1)
      Tests  1 failed | 1 passed | 7 skipped (9)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/doors/slate/partners.spec.ts > shared cards > the board does not offer a move for a project shared read-only; edit can move it (P11)
AssertionError: expected true to be false // Object.is equality
- Expected
+ Received
```

- Reverted: `git checkout -- web/src/doors/slate/ProjectBoard.vue`; `git status --short -- <file>` after: `(clean)`

### BR38 — The web names a pending partner

- File: `web/src/doors/slate/ProjectPartners.vue`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/doors/slate/partners.spec.ts -t names"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
     × names a partner only once accepted, invites by code and shows why a code is refused 23ms
 Test Files  1 failed (1)
      Tests  1 failed | 8 skipped (9)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/doors/slate/partners.spec.ts > ProjectPartners (the owner) > names a partner only once accepted, invites by code and shows why a code is refused
AssertionError: expected 'pc2PendingAccess for pc2Can readCan e…' to contain 'Invitation pending'
Expected: "Invitation pending"
Received: "pc2PendingAccess for pc2Can readCan edit"
```

- Reverted: `git checkout -- web/src/doors/slate/ProjectPartners.vue`; `git status --short -- <file>` after: `(clean)`

### BR28 — run again at `821f117` with the page test named

### BR28 — A read-only partner's write allowed

- File: `api/app/Domain/Slate/Policies/ProjectPolicy.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnerWritesTest.php tests/Feature/Coproduction/PartnerReadsTest.php --filter='read-only partner|partner_read'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   PASS  Tests\Feature\Coproduction\PartnerWritesTest
  ✓ a read-only partner cannot write: every write route is 403 and nothing changes                               0.59s
   FAIL  Tests\Feature\Coproduction\PartnerReadsTest
  ⨯ partner_read: creative fields, links, checklist, budget, people; never notes, origin, comments or emails     0.06s
   FAILED  Tests\Feature\Coproduction\PartnerReadsTest > partner_read: creative fields, links, checklist, budget, pe…
  Failed asserting that two arrays are identical.
     87▕         ->and($page->json('data.origin'))->toBeNull()
     88▕         ->and($page->json('data.commentCount'))->toBe(0)
     89▕         ->and($page->json('data.links.0.label'))->toBe('Bible')
     90▕         ->and($page->json('data.checklist.items.0.doneBy.name'))->toBe('Ana')
  ➜  91▕         ->and($page->json('data.can'))->toBe(['update' => false, 'comment' => false, 'managePeople' => false, 'managePartners' => false, 'managePartnerPeople' => true, 'leave' => true, 'archive' => false, 'restore' => false])
     92▕         ->and($people->collect('data')->pluck('name')->all())->toBe(['Ana'])
  Tests:    1 failed, 1 passed (20 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Policies/ProjectPolicy.php`; `git status --short -- <file>` after: `(clean)`

---

## Walk fixes (half 2) break-reverts, at `606cfc9`

Run with `br4.py` (scratchpad): one mutation at a time, the named tests, output kept verbatim, `git checkout` to revert.

### BR39 — Walk G2: the partner's own row removed (the write is in the owner's log only)

- File: `api/app/Domain/Slate/Actions/PartnerWrite.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnerWritesTest.php --filter='G2'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\PartnerWritesTest
  ⨯ G2: a partner's write is in both logs: the owner's with the partner company, the partner's own about the pa… 0.63s
  ⨯ G2: once the partnership has ended, or the owner is suspended, the partner's row has no title ("a project n… 0.05s
  ⨯ G2: once the partnership has ended, or the owner is suspended, the partner's row has no title ("a project n… 0.05s
  ⨯ G2: a refused write (read grant) is in neither log; a third company's log has nothing                        0.05s
  ✓ G2: a partnership id in another company's log resolves no title (X5f reads the current company's partnershi… 0.06s
   FAILED  Tests\Feature\Coproduction\PartnerWritesTest > G2: a partner's write is in both logs: the owner's with th…
  Failed asserting that two arrays are equal.
    175▕     expect(array_column(ownerLog($s['acme']), 'event'))->toBe(['project.updated', 'project.stage_changed'])
   FAILED  Tests\Feature\Coproduction\PartnerWritesTest > G2: once the partnership has ended, or the owner is suspen…
Failed asserting that actual size 0 matches expected size 1.
   FAILED  Tests\Feature\Coproduction\PartnerWritesTest > G2: once the partnership has ended, or the owner is suspen…
Failed asserting that actual size 0 matches expected size 1.
   FAILED  Tests\Feature\Coproduction\PartnerWritesTest > G2: a refused write (read grant) is in neither log; a thir…
  Failed asserting that 0 is identical to 1.
    217▕     expect(partnerLog($third))->toBe([])
  ➜ 218▕         ->and(count(partnerLog($s['beta'])))->toBe(1)
    219▕         ->and(count(ownerLog($s['acme'])))->toBe(1);
  Tests:    4 failed, 1 passed (19 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Actions/PartnerWrite.php`; `git status --short -- <file>` after: `(clean)`

### BR40 — X5f: the partner's log names the project of an ended partnership

- File: `api/app/Domain/Slate/Services/PartnerAccess.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnerWritesTest.php --filter='G2'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\PartnerWritesTest
  ✓ G2: a partner's write is in both logs: the owner's with the partner company, the partner's own about the pa… 0.58s
  ⨯ G2: once the partnership has ended, or the owner is suspended, the partner's row has no title ("a project n… 0.06s
  ✓ G2: once the partnership has ended, or the owner is suspended, the partner's row has no title ("a project n… 0.05s
  ✓ G2: a refused write (read grant) is in neither log; a third company's log has nothing                        0.06s
  ✓ G2: a partnership id in another company's log resolves no title (X5f reads the current company's partnershi… 0.06s
   FAILED  Tests\Feature\Coproduction\PartnerWritesTest > G2: once the partnership has ended, or the owner is suspen…
  Failed asserting that two arrays are identical.
  Tests:    1 failed, 4 passed (30 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/PartnerAccess.php`; `git status --short -- <file>` after: `(clean)`

### BR41 — X5f: a partnership title readable through any company's partnership id

- File: `api/app/Domain/Slate/Services/PartnerAccess.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnerWritesTest.php --filter='G2'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\PartnerWritesTest
  ✓ G2: a partner's write is in both logs: the owner's with the partner company, the partner's own about the pa… 0.59s
  ✓ G2: once the partnership has ended, or the owner is suspended, the partner's row has no title ("a project n… 0.05s
  ✓ G2: once the partnership has ended, or the owner is suspended, the partner's row has no title ("a project n… 0.05s
  ✓ G2: a refused write (read grant) is in neither log; a third company's log has nothing                        0.06s
  ⨯ G2: a partnership id in another company's log resolves no title (X5f reads the current company's partnershi… 0.06s
   FAILED  Tests\Feature\Coproduction\PartnerWritesTest > G2: a partnership id in another company's log resolves no…
  Failed asserting that 'La frontera' is identical to null.
  Tests:    1 failed, 4 passed (30 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/PartnerAccess.php`; `git status --short -- <file>` after: `(clean)`

### BR42 — Walk G4: an invitation opens in the inviting company, not the recipient's

- File: `api/app/Domain/Slate/Actions/ManagePartnerships.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnershipsTest.php --filter='invites by code'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\PartnershipsTest
  ⨯ an owner or admin invites by code: one invited row, unnamed (P6), both logs, the partner's managers told wi… 0.64s
  ⨯ an owner or admin invites by code: one invited row, unnamed (P6), both logs, the partner's managers told wi… 0.07s
   FAILED  Tests\Feature\Coproduction\PartnershipsTest > an owner or admin invites by code: one invited row, unnamed…
  Failed asserting that two arrays are equal.
     59▕         ->and(logOf($partner))->toBe(['project.partner_invited'])
     61▕         ->and(Notification::query()->where('type', 'coproduction_invited')->value('about_company_id'))->toBe($acme->id)
   FAILED  Tests\Feature\Coproduction\PartnershipsTest > an owner or admin invites by code: one invited row, unnamed…
  Failed asserting that two arrays are equal.
     59▕         ->and(logOf($partner))->toBe(['project.partner_invited'])
     61▕         ->and(Notification::query()->where('type', 'coproduction_invited')->value('about_company_id'))->toBe($acme->id)
  Tests:    2 failed (20 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Actions/ManagePartnerships.php`; `git status --short -- <file>` after: `(clean)`

### BR43 — Walk G1: a partner's people list names every partner company

- File: `api/app/Domain/Slate/Services/PartnerAccess.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnerReadsTest.php --filter='walk G1'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\PartnerReadsTest
  ⨯ walk G1: the people list names its companies, the owner first; each person carries their company; a partner… 0.59s
  ✓ walk G1: a project with no partner lists one company                                                         0.04s
   FAILED  Tests\Feature\Coproduction\PartnerReadsTest > walk G1: the people list names its companies, the owner fir…
  Failed asserting that two arrays are identical.
    200▕         ->and($owner->json('data.*.companyId'))->toBe([$s['acme']->id, $s['beta']->id, $gamma->id]);
  ➜ 204▕     expect($partner->json('meta.companies'))->toBe([
    207▕     ])->and($partner->collect('data')->pluck('name')->all())->toBe(['Ana', 'Berta'])
  Tests:    1 failed, 1 passed (8 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/PartnerAccess.php`; `git status --short -- <file>` after: `(clean)`

### BR44 — The unhandled-fetch fix: apiFetch rejects again on a failed request

- File: `web/src/api/http.ts`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/api/http.spec.ts"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
 ❯ src/api/http.spec.ts (10 tests | 1 failed) 8ms
     × a failed or cancelled request resolves with status 0 instead of rejecting 2ms
 Test Files  1 failed (1)
      Tests  1 failed | 9 passed (10)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/api/http.spec.ts > apiFetch > a failed or cancelled request resolves with status 0 instead of rejecting
AssertionError: promise rejected "TypeError: Failed to fetch" instead of resolving
    132|   it('a failed or cancelled request resolves with status 0 instead of …
Caused by: TypeError: Failed to fetch
```

- Reverted: `git checkout -- web/src/api/http.ts`; `git status --short -- <file>` after: `(clean)`

### BR45 — Walk G4 (web): a co-production notification opens in the company it is about

- File: `web/src/shared/notifications/notificationTarget.ts`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/shared/notifications -t co-production"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
 ❯ src/shared/notifications/NotificationList.spec.ts (7 tests | 2 failed | 3 skipped) 35ms
     × opens the project in the recipient's own company, not the company it is about 27ms
     × an invitation (the project not yet visible) opens the board of that company 3ms
 Test Files  1 failed | 2 skipped (3)
      Tests  2 failed | 2 passed | 6 skipped (10)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 2 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/shared/notifications/NotificationList.spec.ts > NotificationList: co-production > opens the project in the recipient's own company, not the company it is about
AssertionError: expected "vi.fn()" to be called with arguments: [ 'p1', …(1) ]
Received:
    117|     expect(router.currentRoute.value.path).toBe('/projects/p1')
    118|     expect(company.activeId).toBe('mine')
 FAIL  src/shared/notifications/NotificationList.spec.ts > NotificationList: co-production > an invitation (the project not yet visible) opens the board of that company
AssertionError: expected '/notifications' to be '/slate' // Object.is equality
Expected: "/slate"
Received: "/notifications"
    130|     expect(router.currentRoute.value.path).toBe('/slate')
    131|     expect(company.activeId).toBe('mine')
```

- Reverted: `git checkout -- web/src/shared/notifications/notificationTarget.ts`; `git status --short -- <file>` after: `(clean)`

### BR46 — Walk G1 (web): the owner can remove a partner's person

- File: `web/src/doors/slate/ProjectPeople.vue`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/doors/slate/people.spec.ts -t grouped"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
 ❯ src/doors/slate/people.spec.ts (10 tests | 1 failed | 7 skipped) 62ms
     × a heading per company, its people under it, and the owners-and-admins line; removal only for the owner company 25ms
 Test Files  1 failed (1)
      Tests  1 failed | 2 passed | 7 skipped (10)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/doors/slate/people.spec.ts > ProjectPeople: grouped by company > a heading per company, its people under it, and the owners-and-admins line; removal only for the owner company
AssertionError: expected true to be false // Object.is equality
- Expected
+ Received
```

- Reverted: `git checkout -- web/src/doors/slate/ProjectPeople.vue`; `git status --short -- <file>` after: `(clean)`

### BR47 — Walk G2 (web): an ended partnership's row says "someone"

- File: `web/src/shared/activity/activityText.ts`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/shared/activity -t 'no longer shared'"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
 ❯ src/shared/activity/activityText.spec.ts (4 tests | 1 failed | 3 skipped) 6ms
     × a partnership row with no title reads "a project no longer shared", in English and Spanish 5ms
 Test Files  1 failed | 1 skipped (2)
      Tests  1 failed | 9 skipped (10)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/shared/activity/activityText.spec.ts > activityText: a project person row (P2-02 walk F3) > a partnership row with no title reads "a project no longer shared", in English and Spanish
AssertionError: expected 'Gala added a link to someone' to contain 'a project no longer shared'
Expected: "a project no longer shared"
Received: "Gala added a link to someone"
```

- Reverted: `git checkout -- web/src/shared/activity/activityText.ts`; `git status --short -- <file>` after: `(clean)`

### BR48 — Walk G3: the narrow-card container queries removed

- File: `web/src/doors/slate/ProjectCard.vue`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npm run e2e:dev -- e2e/slate.spec.ts -g 'fills the viewport'"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
  ✓   1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (171ms)
  ✓   2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (4.5s)
  ✓   3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (1.8s)
  ✓   4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (1.6s)
  ✓   5 [desktop] › e2e/slate.spec.ts:34:1 › the Slate: create, fill, move by drag, keyboard and menu, filter, archive and restore (5.3s)
  ✓   6 [desktop] › e2e/slate.spec.ts:199:1 › a stage conflict between two browser contexts is shown and announced (C2) (2.6s)
  ✓   7 [desktop] › e2e/slate.spec.ts:254:1 › a project of another company, or a wrong address, has its own page; switching company goes to the board (C3) (2.0s)
  ✓   8 [desktop] › e2e/slate.spec.ts:286:1 › the company's own formats: add in Settings, use, rename, hide (C7) (3.8s)
  ✘   9 [desktop] › e2e/slate.spec.ts:343:1 › the board fills the viewport: eight columns at 1920 px, columns to the bottom, a long column scrolls inside (walk F1, F2) (8.2s)
  ✓  10 [phone] › e2e/slate.spec.ts:34:1 › the Slate: create, fill, move by drag, keyboard and menu, filter, archive and restore (9.8s)
  ✓  12 [phone] › e2e/slate.spec.ts:254:1 › a project of another company, or a wrong address, has its own page; switching company goes to the board (C3) (2.1s)
    Error: 1920: the card fits
    - Expected  - 1
    + Received  + 4
    +   "card__budget mono: 397.0–443.2 outside 303.0–437.0",
    +   "the row overflows",
    test-results/runs/2026-11-16T00-27-38-667Z-dev/artifacts/slate-the-board-fills-the--bad8e--scrolls-inside-walk-F1-F2--desktop/test-failed-1.png
  1 failed
  10 passed (44.2s)
```

- Reverted: `git checkout -- web/src/doors/slate/ProjectCard.vue`; `git status --short -- <file>` after: `(clean)`

### BR49 — The unhandled-fetch e2e: apiFetch rejects again (dev server)

- File: `web/src/api/http.ts`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npm run e2e:dev -- e2e/slate-coproduction.spec.ts --project=desktop"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (179ms)
  ✓  2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (4.6s)
  ✓  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (1.7s)
  ✓  4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (1.7s)
  ✘  5 [desktop] › e2e/slate-coproduction.spec.ts:35:1 › co-production: a partner with no Acme membership is invited by code, accepts, edits, is narrowed to read, and leaves (15.8s)
  ✘  6 [phone] › e2e/slate-coproduction.spec.ts:35:1 › co-production: a partner with no Acme membership is invited by code, accepts, edits, is narrowed to read, and leaves (14.7s)
    Error: expect(locator).toContainText(expected) failed
    Expected substring: "The partner companies could not be loaded."
    Received string:    "Co-producing companiesInvite a company with the partner code its owners give you. Nothing is shared until its owners accept; you keep control of the project.Partner codeAccessCan readCan editInvite"
        21 × locator resolved to <section class="partners" data-v-6409a3d3="" data-v-35db6c05="" data-test="project-partners">…</section>
      88 |   await page.route('**/api/v1/projects/*/partners', (r) => r.abort('failed'))
      93 |       : 'The partner companies could not be loaded.',
    test-results/runs/2026-11-16T00-28-23-848Z-dev/artifacts/slate-coproduction-co-prod-53212-narrowed-to-read-and-leaves-desktop/test-failed-2.png
    test-results/runs/2026-11-16T00-28-23-848Z-dev/artifacts/slate-coproduction-co-prod-53212-narrowed-to-read-and-leaves-desktop/test-failed-1.png
    Error: expect(locator).toContainText(expected) failed
    Expected substring: "No se pudieron cargar las empresas socias."
    Received string:    "Empresas coproductorasInvita a una empresa con el código de socio que te den sus propietarios. No se comparte nada hasta que lo acepten; tú mantienes el control del proyecto.Código de socioAccesoPuede leerPuede editarInvitar"
        21 × locator resolved to <section class="partners" data-v-6409a3d3="" data-v-35db6c05="" data-test="project-partners">…</section>
      88 |   await page.route('**/api/v1/projects/*/partners', (r) => r.abort('failed'))
      93 |       : 'The partner companies could not be loaded.',
    test-results/runs/2026-11-16T00-28-23-848Z-dev/artifacts/slate-coproduction-co-prod-53212-narrowed-to-read-and-leaves-phone/test-failed-1.png
    test-results/runs/2026-11-16T00-28-23-848Z-dev/artifacts/slate-coproduction-co-prod-53212-narrowed-to-read-and-leaves-phone/test-failed-2.png
  2 failed
  4 passed (41.3s)
[web] 1:28:38 AM [vite] (client) [console.warn] [Vue warn]: Unhandled error during execution of mounted hook
[web] 1:28:38 AM [vite] (client) [console.warn] [Vue warn]: Unhandled error during execution of mounted hook
[web] 1:28:39 AM [vite] (client) [console.warn] [Vue warn]: Unhandled error during execution of mounted hook
[web] 1:28:39 AM [vite] (client) [Unhandled rejection] TypeError: Failed to fetch
[web] 1:28:53 AM [vite] (client) [console.warn] [Vue warn]: Unhandled error during execution of mounted hook
[web] 1:28:53 AM [vite] (client) [console.warn] [Vue warn]: Unhandled error during execution of mounted hook
[web] 1:28:55 AM [vite] (client) [console.warn] [Vue warn]: Unhandled error during execution of mounted hook
[web] 1:28:55 AM [vite] (client) [Unhandled rejection] TypeError: Failed to fetch
```

- Reverted: `git checkout -- web/src/api/http.ts`; `git status --short -- <file>` after: `(clean)`

---

## Review fixes (half 2) break-reverts, at `f385183`

Run with `br5.py` (scratchpad), as BR39–BR49.

### BR50 — R5: a 2xx with a body that is not JSON is a success with {} again

- File: `web/src/api/http.ts`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/api/http.spec.ts"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
 ❯ src/api/http.spec.ts (12 tests | 1 failed) 9ms
     × a 2xx whose body is not JSON, is empty or is cut off is a failure (status 0), never success with {} 3ms
 Test Files  1 failed (1)
      Tests  1 failed | 11 passed (12)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/api/http.spec.ts > apiFetch > a 2xx whose body is not JSON, is empty or is cut off is a failure (status 0), never success with {}
AssertionError: expected { data: {}, status: 200, …(1) } to match object { status: +0, data: {} }
- Expected
+ Received
```

- Reverted: `git checkout -- web/src/api/http.ts`; `git status --short -- <file>` after: `(clean)`

### BR51 — R6: the as_company_id rule allowed for every event in every table again (account and platform rows included)

- File: `api/app/Domain/Platform/Services/Activity.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnerSetterTest.php --filter='R6'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\PartnerSetterTest
  ⨯ review R6: as_company_id is written only inside S7, and only as the grant's partner company                  0.71s
   FAILED  Tests\Feature\Coproduction\PartnerSetterTest > review R6: as_company_id is written only inside S7, and on…
  Expected: written
    208▕     expect($outside)->toContain('only inside setter S7')
    210▕         ->and($right)->toBe('written')
    212▕         ->and(inCompany($partner, fn () => CompanyActivity::query()->count()))->toBe(0)
    213▕         ->and(inCompany($shared->company_id, fn () => CompanyActivity::query()->where('properties->as_company_id', $partner->id)->count()))->toBe(1);
  Tests:    1 failed (4 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Platform/Services/Activity.php`; `git status --short -- <file>` after: `(clean)`

### BR52 — R6: inside S7, any as_company_id value accepted (not only the grant's partner company)

- File: `api/app/Domain/Platform/Services/Activity.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Coproduction/PartnerSetterTest.php --filter='R6'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Coproduction\PartnerSetterTest
  ⨯ review R6: as_company_id is written only inside S7, and only as the grant's partner company                  0.53s
   FAILED  Tests\Feature\Coproduction\PartnerSetterTest > review R6: as_company_id is written only inside S7, and on…
  Expected: written
    208▕     expect($outside)->toContain('only inside setter S7')
    210▕         ->and($right)->toBe('written')
    212▕         ->and(inCompany($partner, fn () => CompanyActivity::query()->count()))->toBe(0)
    213▕         ->and(inCompany($shared->company_id, fn () => CompanyActivity::query()->where('properties->as_company_id', $partner->id)->count()))->toBe(1);
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Platform/Services/Activity.php`; `git status --short -- <file>` after: `(clean)`

### BR53 — R7: the board's address works for an external again

- File: `web/src/doors/slate/BoardPage.vue`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/doors/slate/board-external.spec.ts"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
 ❯ src/doors/slate/board-external.spec.ts (2 tests | 2 failed) 35ms
     × an external opening the board by its address is sent to Projects; the board is not loaded 24ms
     × a member stays on the board, and is sent to Projects on switching to a company where they are external 10ms
 Test Files  1 failed (1)
      Tests  2 failed (2)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 2 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/doors/slate/board-external.spec.ts > BoardPage and externals (R7) > an external opening the board by its address is sent to Projects; the board is not loaded
AssertionError: expected '/' to be '/projects' // Object.is equality
Expected: "/projects"
Received: "/"
     49|     expect(wrapper.vm.$router.currentRoute.value.path).toBe('/projects…
 FAIL  src/doors/slate/board-external.spec.ts > BoardPage and externals (R7) > a member stays on the board, and is sent to Projects on switching to a company where they are external
AssertionError: expected '/' to be '/projects' // Object.is equality
Expected: "/projects"
Received: "/"
     65|     expect(wrapper.vm.$router.currentRoute.value.path).toBe('/projects…
```

- Reverted: `git checkout -- web/src/doors/slate/BoardPage.vue`; `git status --short -- <file>` after: `(clean)`

### BR54 — R7 e2e: the board's address works for an external again

- File: `web/src/doors/slate/BoardPage.vue`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npm run e2e:dev -- e2e/slate-people.spec.ts"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (184ms)
  ✓  2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (4.6s)
  ✓  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (1.8s)
  ✓  4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (1.6s)
  ✘  5 [desktop] › e2e/slate-people.spec.ts:34:1 › people on a project: a member and an external, the card, the filter, read-only for the external (17.2s)
  ✘  6 [phone] › e2e/slate-people.spec.ts:34:1 › people on a project: a member and an external, the card, the filter, read-only for the external (17.6s)
    Error: expect(page).toHaveURL(expected) failed
    Expected pattern: /\/projects$/
    Received string:  "http://127.0.0.1:5189/slate"
        24 × locator resolved to <html lang="en">…</html>
      138 |   await expect(rowIn(shared)).toBeVisible()
    test-results/runs/2026-11-16T00-53-31-027Z-dev/artifacts/slate-people-people-on-a-p-50ea9--read-only-for-the-external-desktop/test-failed-2.png
    test-results/runs/2026-11-16T00-53-31-027Z-dev/artifacts/slate-people-people-on-a-p-50ea9--read-only-for-the-external-desktop/test-failed-1.png
    test-results/runs/2026-11-16T00-53-31-027Z-dev/artifacts/slate-people-people-on-a-p-50ea9--read-only-for-the-external-desktop/test-failed-3.png
    Error: expect(page).toHaveURL(expected) failed
    Expected pattern: /\/projects$/
    Received string:  "http://127.0.0.1:5189/slate"
        24 × locator resolved to <html lang="es">…</html>
      138 |   await expect(rowIn(shared)).toBeVisible()
    test-results/runs/2026-11-16T00-53-31-027Z-dev/artifacts/slate-people-people-on-a-p-50ea9--read-only-for-the-external-phone/test-failed-1.png
    test-results/runs/2026-11-16T00-53-31-027Z-dev/artifacts/slate-people-people-on-a-p-50ea9--read-only-for-the-external-phone/test-failed-2.png
    test-results/runs/2026-11-16T00-53-31-027Z-dev/artifacts/slate-people-people-on-a-p-50ea9--read-only-for-the-external-phone/test-failed-3.png
  2 failed
  4 passed (45.5s)
```

- Reverted: `git checkout -- web/src/doors/slate/BoardPage.vue`; `git status --short -- <file>` after: `(clean)`

---

## CI fix (half 2) break-revert, at `10b7eb7`

Run with `br6.py` (scratchpad), on the production build.

### BR55 — CI fix: the card's people-and-budget row may not wrap (the wrap rule removed)

- File: `web/src/doors/slate/ProjectCard.vue`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npm run e2e -- e2e/slate.spec.ts -g 'fills the viewport'"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (169ms)
  ✓  2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (4.5s)
  ✓  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (889ms)
  ✓  4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (1.4s)
  ✘  5 [desktop] › e2e/slate.spec.ts:343:1 › the board fills the viewport: eight columns at 1920 px, columns to the bottom, a long column scrolls inside (walk F1, F2) (7.7s)
    Error: 1920: the card fits with a wider font
    - Expected  - 1
    + Received  + 4
    +   "card__budget mono: 397.5–463.0 outside 296.0–444.0",
    +   "the row overflows",
      439 |     expect(wider.budget / normal.budget, `${what}: the wider font`).toBeGreaterThanOrEqual(1.1)
    test-results/runs/2026-11-16T01-22-24-104Z/artifacts/slate-the-board-fills-the--bad8e--scrolls-inside-walk-F1-F2--desktop/test-failed-1.png
  1 failed
  4 passed (21.1s)
```

- Reverted: `git checkout -- web/src/doors/slate/ProjectCard.vue`; `git status --short -- <file>` after: `(clean)`
