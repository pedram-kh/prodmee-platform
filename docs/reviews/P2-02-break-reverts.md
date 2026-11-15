# P2-02 break-reverts (half 1)

Status: run 2026-11-15 at `fe836a7` · Author: Claude Code

Each mutation is an exact text replacement in one file (`br2.py`, the P2-01 runner with this chunk's
list, kept outside the repository: it refuses a mutation whose text does not appear exactly once).
The tests named for it are run; below is the runner's filter of the test output (every ✓/⨯ line,
the totals and the assertion lines), unedited; then `git checkout -- <file>`, and
`git status --short -- <file>` must be empty.

**Result: 16 of 16 mutations made the named tests fail; 16 of 16 reverted clean.**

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

- File: `api/app/Domain/Slate/Sicala/Tools/GetProject.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Sicala/SlateToolsTest.php --filter='P2-02'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Sicala\SlateToolsTest
  ⨯ P2-02: search_projects and get_project for a member, an external and an owner                                0.54s
   FAILED  Tests\Feature\Sicala\SlateToolsTest > P2-02: search_projects and get_project for a member, an external an…
  Failed asserting that 'Secret note' is null.
    138▕     expect(data_get($inside, 'internalNotes'))->toBe('Secret note')
    140▕         ->and(data_get($outside, 'title'))->toBe('Shared')
  ➜ 141▕         ->and(data_get($outside, 'internalNotes'))->toBeNull()
    142▕         ->and(data_get($outside, 'budget'))->toBeNull()
    143▕         ->and(data_get($outside, 'origin'))->toBeNull()
    144▕         ->and(data_get($outside, 'recentComments'))->toBe([])
    145▕         ->and(data_get($outside, 'people'))->toBe([['name' => $member->name, 'external' => false], ['name' => $external->name, 'external' => true]])
  Tests:    1 failed (10 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Sicala/Tools/GetProject.php`; `git status --short -- <file>` after: `(clean)`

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
