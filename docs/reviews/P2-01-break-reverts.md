# P2-01 break-reverts

Status: run 2026-11-15 at `3fa90ff` · Author: Claude Code

Each mutation is an exact text replacement in one file (`br.py`, a Python runner kept outside the
repository: it refuses a mutation whose text does not appear exactly once). The tests named for it are
run, the output below is the runner's filter of the test output (every ✓/⨯ line, the totals and the
assertion lines), unedited; then `git checkout -- <file>` and `git status --short -- <file>` must
be empty.

**Result: 22 of 22 mutations made the named tests fail; 22 of 22 reverted clean.**

**Walk fixes (`664f687`): no break-revert was run.** F8 adds one field under the existing member-list
rule (`MembershipPolicy::viewAny`), covered by `MembersTest` and `ToolsTest`; accepted by Claude.

Notes:
- BR5 (no `BelongsToCompany` on `Project`): the targeted test, "every Slate model fails closed
  without a current company (Project)", fails directly. The isolation tests fail too, but at their
  setup: without the trait nothing fills `company_id`, so the projects cannot be created at all.
- BR12 (no scheme check): `javascript:`, `data:` and `mailto:` are still refused by the host
  check, and the database's `url ~* '^https?://'` check would refuse a stored one; `ftp://` has a
  host, so it is the case that fails.
- BR14 and BR22 run the web unit tests; the e2e step for TD-052 (`admin.spec.ts`) is in the gate
  board.

### BR1 — Remove `and stage = :from` from the move

- File: `api/app/Domain/Slate/Actions/MoveProjectStage.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Concurrency/ConcurrentStageMoveTest.php tests/Feature/Slate/MoveProjectStageTest.php`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Concurrency\ConcurrentStageMoveTest
  ⨯ two moves of one card from the same stage at once: the first wins, the second is a conflict and records not… 1.18s
  ✓ a move waiting on the row lock goes through when the stage it saw is still the stage                         0.96s
   FAIL  Tests\Feature\Slate\MoveProjectStageTest
  ✓ a move records one activity row with the from and to codes only                                              0.47s
  ✓ a move puts the card first in its new column                                                                 0.04s
  ⨯ a move from a stage the project is not in is 409 stage_conflict, and writes nothing                          0.03s
  ⨯ the same move twice answers 200 both times and records one row                                               0.04s
  ✓ from equal to to, and unknown stages, are 422 with dataset "same"                                            0.03s
  ✓ from equal to to, and unknown stages, are 422 with dataset "unknown to"                                      0.03s
  ✓ from equal to to, and unknown stages, are 422 with dataset "old Spanish id"                                  0.03s
  ✓ from equal to to, and unknown stages, are 422 with dataset "no from"                                         0.03s
  ✓ an archived project cannot be moved (409 project_archived)                                                   0.04s
  ✓ an external and another company cannot move a project (404)                                                  0.04s
   FAILED  Tests\Feature\Concurrency\ConcurrentStageMoveTest > two moves of one card from the same stage at once: th…
  Failed asserting that two arrays are identical.
  ➜  85▕     expect(workerResult($worker))->toBe(['outcome' => 'conflict'])
     86▕         ->and(inCompany($company, fn () => Project::query()->findOrFail($project->id)->stage))->toBe('financing')
     87▕         ->and(inCompany($company, fn () => CompanyActivity::query()->where('event', 'project.stage_changed')->count()))->toBe(0);
   FAILED  Tests\Feature\Slate\MoveProjectStageTest > a move from a stage the project is not in is 409 stage_conflic…
  Expected response status code [409] but received 200.
Failed asserting that 200 is identical to 409.
     51▕     expect($after->stage)->toBe('financing')
     52▕         ->and($after->stage_changed_at->toIso8601String())->toBe($before)
   FAILED  Tests\Feature\Slate\MoveProjectStageTest > the same move twice answers 200 both times and records one row
  Failed asserting that 2 is identical to 1.
  ➜  65▕     expect(inCompany($company, fn () => CompanyActivity::query()->count()))->toBe(1);
  Tests:    3 failed, 9 passed (31 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Actions/MoveProjectStage.php`; `git status --short -- <file>` after: `(clean)`

### BR2 — Read the stage in PHP, check it, then update without the condition (the P1-01 shape)

- File: `api/app/Domain/Slate/Actions/MoveProjectStage.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Concurrency/ConcurrentStageMoveTest.php`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Concurrency\ConcurrentStageMoveTest
  ⨯ two moves of one card from the same stage at once: the first wins, the second is a conflict and records not… 1.05s
  ✓ a move waiting on the row lock goes through when the stage it saw is still the stage                         0.97s
   FAILED  Tests\Feature\Concurrency\ConcurrentStageMoveTest > two moves of one card from the same stage at once: th…
  Failed asserting that two arrays are identical.
  ➜  85▕     expect(workerResult($worker))->toBe(['outcome' => 'conflict'])
     86▕         ->and(inCompany($company, fn () => Project::query()->findOrFail($project->id)->stage))->toBe('financing')
     87▕         ->and(inCompany($company, fn () => CompanyActivity::query()->where('event', 'project.stage_changed')->count()))->toBe(0);
  Tests:    1 failed, 1 passed (8 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Actions/MoveProjectStage.php`; `git status --short -- <file>` after: `(clean)`

### BR3 — Record the move outside the transaction, whatever happened

- File: `api/app/Domain/Slate/Actions/MoveProjectStage.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/MoveProjectStageTest.php`
- Exit code with the mutation: 2 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\MoveProjectStageTest
  ⨯ a move records one activity row with the from and to codes only                                              0.52s
  ✓ a move puts the card first in its new column                                                                 0.05s
  ⨯ a move from a stage the project is not in is 409 stage_conflict, and writes nothing                          0.04s
  ⨯ the same move twice answers 200 both times and records one row                                               0.04s
  ✓ from equal to to, and unknown stages, are 422 with dataset "same"                                            0.03s
  ✓ from equal to to, and unknown stages, are 422 with dataset "unknown to"                                      0.03s
  ✓ from equal to to, and unknown stages, are 422 with dataset "old Spanish id"                                  0.02s
  ✓ from equal to to, and unknown stages, are 422 with dataset "no from"                                         0.02s
  ✓ an archived project cannot be moved (409 project_archived)                                                   0.03s
  ✓ an external and another company cannot move a project (404)                                                  0.03s
   FAILED  Tests\Feature\Slate\MoveProjectStageTest > a move records one activity row…  MultipleRecordsFoundException
   FAILED  Tests\Feature\Slate\MoveProjectStageTest > a move from a stage the project is not in is 409 stage_conflic…
  Failed asserting that 1 is identical to 0.
     51▕     expect($after->stage)->toBe('financing')
     52▕         ->and($after->stage_changed_at->toIso8601String())->toBe($before)
  ➜  53▕         ->and(inCompany($company, fn () => CompanyActivity::query()->count()))->toBe(0);
   FAILED  Tests\Feature\Slate\MoveProjectStageTest > the same move twice answers 200 both times and records one row
  Failed asserting that 3 is identical to 1.
  ➜  65▕     expect(inCompany($company, fn () => CompanyActivity::query()->count()))->toBe(1);
  Tests:    3 failed, 7 passed (22 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Actions/MoveProjectStage.php`; `git status --short -- <file>` after: `(clean)`

### BR4 — ProjectAccess::visible lets externals see every project

- File: `api/app/Domain/Slate/Services/ProjectAccess.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/ProjectAccessTest.php tests/Feature/Sicala/SlateToolsTest.php`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\ProjectAccessTest
  ✓ an owner, an admin and a member see, create and change projects with ('owner')                               0.51s
  ✓ an owner, an admin and a member see, create and change projects with ('admin')                               0.05s
  ✓ an owner, an admin and a member see, create and change projects with ('member')                              0.04s
  ⨯ an external sees an empty list, 404 for every project and 403 for create                                     0.03s
  ✓ a disabled member is refused at the company door                                                             0.03s
  ✓ a member cannot archive or restore; an owner and an admin can with ('owner', 200)                            0.04s
  ✓ a member cannot archive or restore; an owner and an admin can with ('admin', 200)                            0.04s
  ✓ a member cannot archive or restore; an owner and an admin can with ('member', 403)                           0.03s
  ✓ same person, other company: the project is 404 with X-Company naming their other company                     0.04s
  ✓ a malformed or unknown project id is 404 with ('019a0000-0000-7000-8000-000000000000')                       0.02s
  ✓ a malformed or unknown project id is 404 with ('not-a-uuid')                                                 0.02s
   FAIL  Tests\Feature\Sicala\SlateToolsTest
  ✓ search_projects finds the company's projects with labels in the person's language                            0.03s
  ✓ search_projects matches a format by code, label or company name, exactly                                     0.03s
  ✓ get_project returns the one-pager, the checklist as labels, links and recent comments                        0.06s
  ⨯ an external gets an empty search and not_found                                                               0.02s
  ✓ another company's project, or a made-up id, is not_found; same person, other company                         0.03s
  ✓ the context includes currentProject only when the person can see it with ('member', true)                    0.07s
  ⨯ the context includes currentProject only when the person can see it with ('external', false)                 0.06s
  ✓ another company's project id in the message adds nothing to the context                                      0.06s
   FAILED  Tests\Feature\Slate\ProjectAccessTest > an external sees an empty list, 404 for every project and 403 for…
  Failed asserting that two arrays are identical.
  ➜  32▕     expect(getJson('/api/v1/projects', $headers)->assertOk()->json('data'))->toBe([]);
   FAILED  Tests\Feature\Sicala\SlateToolsTest > an external gets an empty search and not_found
  Failed asserting that two arrays are identical.
  ➜ 124▕     expect(foundProjects($external, $company)->all())->toBe([])
   FAILED  Tests\Feature\Sicala\SlateToolsTest > the context includes currentProject only when the person can see it…
  Failed asserting that Array &0 [
  ➜ 162▕         ->toBe($sees ? ['id' => $project->id, 'title' => 'On screen', 'stage' => 'financing', 'archived' => false] : null);
  Tests:    3 failed, 16 passed (83 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/ProjectAccess.php`; `git status --short -- <file>` after: `(clean)`

### BR5 — Drop BelongsToCompany from Project

- File: `api/app/Domain/Slate/Models/Project.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/SchemaTest.php tests/Feature/Tenancy/SlateIsolationTest.php`
- Exit code with the mutation: 2 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\SchemaTest
  ✓ the lists in the check constraints equal config/prodmee/slate.php                                            0.46s
  ✓ a project has exactly one format: a built-in code or a company option, never both and never neither          0.03s
  ✓ a project can have no genre, a built-in genre or a company genre, but not both                               0.02s
  ✓ a free-text format or genre is refused by the database                                                       0.02s
  ✓ a project cannot use another company's format or genre, even by a raw insert                                 0.02s
  ✓ a format option cannot be used as a genre, and the other way round                                           0.02s
  ⨯ the database refuses deleting an option in use, archived projects included                                   0.02s
  ✓ two options of one company cannot share a name in any case; another company may use it                       0.02s
  ⨯ a comment, link or checklist item cannot point at another company's project                                  0.02s
  ⨯ a link must be http or https, and a ticked item must say when                                                0.02s
  ⨯ every Slate model fails closed without a current company with ('App\Domain\Slate\Models\Project')            0.01s
  ✓ every Slate model fails closed without a current company with ('App\Domain\Slate\Models\ProjectComment')     0.01s
  ✓ every Slate model fails closed without a current company with ('App\Domain\Slate\Models\Proje…stItem')       0.01s
  ✓ every Slate model fails closed without a current company with ('App\Domain\Slate\Models\ProjectLink')        0.01s
  ✓ every Slate model fails closed without a current company with ('App\Domain\Slate\Models\Compa…Format')       0.01s
  ✓ every Slate model fails closed without a current company with ('App\Domain\Slate\Models\Compa…tGenre')       0.01s
   FAIL  Tests\Feature\Tenancy\SlateIsolationTest
  ⨯ company B does not see company A's projects in its list or search                                            0.02s
  ⨯ company B gets 404 for every route on company A's project, and nothing changes with dataset "read"           0.02s
  ⨯ company B gets 404 for every route on company A's project, and nothing changes with dataset "change"         0.02s
  ⨯ company B gets 404 for every route on company A's project, and nothing changes with dataset "move"           0.02s
  ⨯ company B gets 404 for every route on company A's project, and nothing changes with dataset "archive"        0.02s
  ⨯ company B gets 404 for every route on company A's project, and nothing changes with dataset "restore"        0.02s
  ⨯ company B gets 404 for every route on company A's project, and nothing changes with dataset "tick"           0.02s
  ⨯ company B gets 404 for every route on company A's project, and nothing changes with dataset "untick"         0.02s
  ⨯ company B gets 404 for every route on company A's project, and nothing changes with dataset "list comments"  0.02s
  ⨯ company B gets 404 for every route on company A's project, and nothing changes with dataset "comment"        0.02s
  ⨯ company B gets 404 for every route on company A's project, and nothing changes with dataset "delete a comme… 0.02s
  ⨯ company B gets 404 for every route on company A's project, and nothing changes with dataset "add a link"     0.03s
  ⨯ company B gets 404 for every route on company A's project, and nothing changes with dataset "remove a link"  0.02s
   FAILED  Tests\Feature\Slate\SchemaTest > the database refuses deleting an option in use, archived…  QueryException
   FAILED  Tests\Feature\Slate\SchemaTest > a comment, link or checklist item cannot point at anothe…  QueryException
   FAILED  Tests\Feature\Slate\SchemaTest > a link must be http or https, and a ticked item must say…  QueryException
   FAILED  Tests\Feature\Slate\SchemaTest > every Slate model fails closed without a current company with ('App\Doma…
   FAILED  Tests\Feature\Tenancy\SlateIsolationTest > company B does not see company A's projects in…  QueryException
   FAILED  Tests\Feature\Tenancy\SlateIsolationTest > company B gets 404 for every route on company…   QueryException
   FAILED  Tests\Feature\Tenancy\SlateIsolationTest > company B gets 404 for every route on company…   QueryException
   FAILED  Tests\Feature\Tenancy\SlateIsolationTest > company B gets 404 for every route on company…   QueryException
   FAILED  Tests\Feature\Tenancy\SlateIsolationTest > company B gets 404 for every route on company…   QueryException
```

- Reverted: `git checkout -- api/app/Domain/Slate/Models/Project.php`; `git status --short -- <file>` after: `(clean)`

### BR6 — Drop the composite key from project_comments to projects

- File: `api/database/migrations/2026_11_15_100005_create_project_comments_table.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/SchemaTest.php --filter='cannot point at another'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\SchemaTest
  ⨯ a comment, link or checklist item cannot point at another company's project                                  0.48s
   FAILED  Tests\Feature\Slate\SchemaTest > a comment, link or checklist item cannot point at another company's proj…
  Failed asserting that two strings are identical.
  ➜ 133▕     expect(sqlState('insert into project_comments (id, company_id, project_id, body, created_at, updated_at) values (?, ?, ?, ?, now(), now())', [(string) Str::uuid7(), $a->id, $projectOfB->id, 'x']))->toBe('23503')
    134▕         ->and(sqlState("insert into project_links (id, company_id, project_id, url, position, created_at, updated_at) values (?, ?, ?, 'https://example.test', 1, now(), now())", [(string) Str::uuid7(), $a->id, $projectOfB->id]))->toBe('23503')
    135▕         ->and(sqlState("insert into project_checklist_items (id, company_id, project_id, item_key, created_at, updated_at) values (?, ?, ?, 'dev_deck', now(), now())", [(string) Str::uuid7(), $a->id, $projectOfB->id]))->toBe('23503')
    136▕         ->and(sqlState('insert into project_comments (id, company_id, project_id, body, created_at, updated_at) values (?, ?, ?, ?, now(), now())', [(string) Str::uuid7(), $b->id, $projectOfB->id, 'x']))->toBe('ok');
  Tests:    1 failed (1 assertions)
```

- Reverted: `git checkout -- api/database/migrations/2026_11_15_100005_create_project_comments_table.php`; `git status --short -- <file>` after: `(clean)`

### BR7 — Members may archive and restore

- File: `api/app/Domain/Slate/Policies/ProjectPolicy.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/ProjectAccessTest.php --filter='cannot archive'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\ProjectAccessTest
  ✓ a member cannot archive or restore; an owner and an admin can with ('owner', 200)                            0.51s
  ✓ a member cannot archive or restore; an owner and an admin can with ('admin', 200)                            0.04s
  ⨯ a member cannot archive or restore; an owner and an admin can with ('member', 403)                           0.03s
   FAILED  Tests\Feature\Slate\ProjectAccessTest > a member cannot archive or restore; an owner and an admin can wit…
  Expected response status code [403] but received 200.
Failed asserting that 200 is identical to 403.
  Tests:    1 failed, 2 passed (5 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Policies/ProjectPolicy.php`; `git status --short -- <file>` after: `(clean)`

### BR8 — Any member may delete any comment

- File: `api/app/Domain/Slate/Policies/ProjectPolicy.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/ProjectWorkTest.php --filter='only the author'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\ProjectWorkTest
  ⨯ only the author, an owner or an admin can delete a comment; it is kept, hidden                               0.51s
   FAILED  Tests\Feature\Slate\ProjectWorkTest > only the author, an owner or an admin can delete a comment; it is k…
  Expected response status code [403] but received 204.
Failed asserting that 204 is identical to 403.
    120▕     expect(getJson("/api/v1/projects/{$project->id}/comments", actingInCompany($author, $company))->json('data'))->toBe([])
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Policies/ProjectPolicy.php`; `git status --short -- <file>` after: `(clean)`

### BR9 — PATCH accepts the stage

- File: `api/app/Domain/Slate/Http/Requests/ProjectRequest.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/ProjectsTest.php --filter='refuses the stage'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\ProjectsTest
  ⨯ PATCH changes only the given fields, records their names, and refuses the stage                              0.51s
   FAILED  Tests\Feature\Slate\ProjectsTest > PATCH changes only the given fields, records their names, and refuses…
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
  Tests:    1 failed (5 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Http/Requests/ProjectRequest.php`; `git status --short -- <file>` after: `(clean)`

### BR10 — get_project skips ProjectAccess and the policy

- File: `api/app/Domain/Slate/Sicala/Tools/GetProject.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Sicala/SlateToolsTest.php --filter='external'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Sicala\SlateToolsTest
  ⨯ an external gets an empty search and not_found                                                               0.49s
  ✓ the context includes currentProject only when the person can see it with ('external', false)                 0.08s
   FAILED  Tests\Feature\Sicala\SlateToolsTest > an external gets an empty search and not_found
    124▕     expect(foundProjects($external, $company)->all())->toBe([])
  Tests:    1 failed, 1 passed (5 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Sicala/Tools/GetProject.php`; `git status --short -- <file>` after: `(clean)`

### BR11 — The context adds currentProject without the visibility check

- File: `api/app/Domain/Slate/Services/CurrentProject.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Sicala/SlateToolsTest.php --filter='context includes currentProject'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Sicala\SlateToolsTest
  ✓ the context includes currentProject only when the person can see it with ('member', true)                    0.54s
  ⨯ the context includes currentProject only when the person can see it with ('external', false)                 0.06s
   FAILED  Tests\Feature\Sicala\SlateToolsTest > the context includes currentProject only when the person can see it…
  Failed asserting that Array &0 [
  ➜ 162▕         ->toBe($sees ? ['id' => $project->id, 'title' => 'On screen', 'stage' => 'financing', 'archived' => false] : null);
  Tests:    1 failed, 1 passed (6 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/CurrentProject.php`; `git status --short -- <file>` after: `(clean)`

### BR12 — The link scheme check removed

- File: `api/app/Domain/Slate/Actions/ManageLinks.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/ProjectWorkTest.php --filter='javascript'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\ProjectWorkTest
  ✓ javascript:, data:, ftp: and addresses without a host are refused with ('javascript:alert(1)')               0.52s
  ✓ javascript:, data:, ftp: and addresses without a host are refused with ('data:text/html,hi')                 0.03s
  ⨯ javascript:, data:, ftp: and addresses without a host are refused with ('ftp://example.test/x')              0.03s
  ✓ javascript:, data:, ftp: and addresses without a host are refused with ('https://')                          0.03s
  ✓ javascript:, data:, ftp: and addresses without a host are refused with ('mailto:a@example.test')             0.03s
   FAILED  Tests\Feature\Slate\ProjectWorkTest > javascript:, data:, ftp: and addresses without a host are refused w…
  Expected response status code [422] but received 500.
Failed asserting that 500 is identical to 422.
  Tests:    1 failed, 4 passed (17 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Actions/ManageLinks.php`; `git status --short -- <file>` after: `(clean)`

### BR13 — Search without escaping % and _

- File: `api/app/Domain/Slate/Services/ProjectQuery.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/ProjectsTest.php --filter='taken literally'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\ProjectsTest
  ⨯ a % or _ in the search is taken literally                                                                    0.51s
   FAILED  Tests\Feature\Slate\ProjectsTest > a % or _ in the search is taken literally
  Failed asserting that two arrays are identical.
  ➜ 150▕     expect(getJson('/api/v1/projects?filter[q]='.urlencode('%'), $headers)->collect('data')->pluck('title')->all())->toBe(['100% Real'])
    151▕         ->and(getJson('/api/v1/projects?filter[q]='.urlencode('_'), $headers)->collect('data')->pluck('title')->all())->toBe(['snake_case']);
  Tests:    1 failed (1 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/ProjectQuery.php`; `git status --short -- <file>` after: `(clean)`

### BR14 — AdminCompaniesPage loads in onMounted again

- File: `web/src/shared/admin/AdminCompaniesPage.vue`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/shared/admin/td052.spec.ts -t companies"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
     × companies: nothing is asked before the code; the data shows right after it 11ms
     × companies: a pass that ended brings the code prompt back, then the page loads again 1ms
 Test Files  1 failed (1)
      Tests  2 failed | 12 skipped (14)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 2 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/shared/admin/td052.spec.ts > TD-052: console pages load once the code is accepted, without a reload > companies: nothing is asked before the code; the data shows right after it
 FAIL  src/shared/admin/td052.spec.ts > TD-052: console pages load once the code is accepted, without a reload > companies: a pass that ended brings the code prompt back, then the page loads again
```

- Reverted: `git checkout -- web/src/shared/admin/AdminCompaniesPage.vue`; `git status --short -- <file>` after: `(clean)`

### BR15 — The board ignores 409 stage_conflict

- File: `web/src/doors/slate/useProjectMove.ts`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/doors/slate/slate.spec.ts -t conflict"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
     × on a conflict, shows the card at its real stage, says so, and announces it 14ms
 Test Files  1 failed (1)
      Tests  1 failed | 16 skipped (17)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/doors/slate/slate.spec.ts > useProjectMove (C2) > on a conflict, shows the card at its real stage, says so, and announces it
AssertionError: expected 'packaging' to be 'production' // Object.is equality
Expected: "production"
Received: "packaging"
    282|     expect(h1.projects.value[0]?.stage).toBe('production')
```

- Reverted: `git checkout -- web/src/doors/slate/useProjectMove.ts`; `git status --short -- <file>` after: `(clean)`

### BR16 — The projects key to a company format without company_id

- File: `api/database/migrations/2026_11_15_100003_create_projects_table.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/SchemaTest.php --filter='another company'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\SchemaTest
  ⨯ a project cannot use another company's format or genre, even by a raw insert                                 0.60s
  ✓ two options of one company cannot share a name in any case; another company may use it                       0.02s
  ✓ a comment, link or checklist item cannot point at another company's project                                  0.03s
   FAILED  Tests\Feature\Slate\SchemaTest > a project cannot use another company's format or genre, even by a raw in…
  Failed asserting that two strings are identical.
  ➜  92▕     expect(insertProject($a->id, null, $formatOfB->id))->toBe('23503')
     93▕         ->and(insertProject($a->id, 'series', null, null, $genreOfB->id))->toBe('23503')
     95▕         ->and(insertProject($b->id, null, $formatOfB->id, null, $genreOfB->id))->toBe('ok');
  Tests:    1 failed, 2 passed (7 assertions)
```

- Reverted: `git checkout -- api/database/migrations/2026_11_15_100003_create_projects_table.php`; `git status --short -- <file>` after: `(clean)`

### BR17 — Option lookup without the company scope

- File: `api/app/Domain/Slate/Services/OptionChoices.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/ProjectOptionsTest.php --filter='another company'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\ProjectOptionsTest
  ✓ two options with the same name in any case are refused; another company may use the name                     0.56s
  ⨯ a project cannot use another company's format or genre: same person, an owner of both with ('format')        0.04s
  ⨯ a project cannot use another company's format or genre: same person, an owner of both with ('genre')         0.04s
   FAILED  Tests\Feature\Slate\ProjectOptionsTest > a project cannot use another company's format or genre: same per…
  Expected response status code [422] but received 500.
Failed asserting that 500 is identical to 422.
    177▕     expect(inCompany($a, fn () => Project::query()->count()))->toBe(0);
   FAILED  Tests\Feature\Slate\ProjectOptionsTest > a project cannot use another company's format or genre: same per…
  Expected response status code [422] but received 500.
Failed asserting that 500 is identical to 422.
    177▕     expect(inCompany($a, fn () => Project::query()->count()))->toBe(0);
  Tests:    2 failed, 1 passed (7 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/OptionChoices.php`; `git status --short -- <file>` after: `(clean)`

### BR18 — On delete restrict becomes set null

- File: `api/database/migrations/2026_11_15_100003_create_projects_table.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/SchemaTest.php --filter='refuses deleting'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\SchemaTest
  ⨯ the database refuses deleting an option in use, archived projects included                                   0.49s
   FAILED  Tests\Feature\Slate\SchemaTest > the database refuses deleting an option in use, archived projects includ…
  Failed asserting that two strings are identical.
    114▕     expect(sqlState('delete from company_project_formats where id = ?', [$format->id]))->toBe('23503')
  ➜ 115▕         ->and(sqlState('delete from company_project_genres where id = ?', [$genre->id]))->toBe('23503')
    116▕         ->and(DB::table('company_project_formats')->count())->toBe(1);
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/database/migrations/2026_11_15_100003_create_projects_table.php`; `git status --short -- <file>` after: `(clean)`

### BR19 — Remove the exactly-one-format check

- File: `api/database/migrations/2026_11_15_100003_create_projects_table.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/SchemaTest.php --filter='exactly one format'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\SchemaTest
  ⨯ a project has exactly one format: a built-in code or a company option, never both and never neither          0.50s
   FAILED  Tests\Feature\Slate\SchemaTest > a project has exactly one format: a built-in code or a company option, n…
  Failed asserting that two strings are identical.
     63▕     expect(insertProject($company->id, 'series'))->toBe('ok')
     64▕         ->and(insertProject($company->id, null, $option->id))->toBe('ok')
  ➜  65▕         ->and(insertProject($company->id, 'series', $option->id))->toBe('23514')
     66▕         ->and(insertProject($company->id, null))->toBe('23514');
  Tests:    1 failed (3 assertions)
```

- Reverted: `git checkout -- api/database/migrations/2026_11_15_100003_create_projects_table.php`; `git status --short -- <file>` after: `(clean)`

### BR20 — Accept a hidden option for a new project

- File: `api/app/Domain/Slate/Services/OptionChoices.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/ProjectOptionsTest.php --filter='hidden option'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\ProjectOptionsTest
  ⨯ a hidden option is refused for a new project and for a change, and kept when the project is saved            0.63s
   FAILED  Tests\Feature\Slate\ProjectOptionsTest > a hidden option is refused for a new project and for a change, a…
  Expected response status code [422] but received 201.
Failed asserting that 201 is identical to 422.
  Tests:    1 failed (5 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/OptionChoices.php`; `git status --short -- <file>` after: `(clean)`

### BR21 — Members may manage the company options

- File: `api/app/Domain/Slate/Policies/ProjectOptionPolicy.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Slate/ProjectOptionsTest.php --filter='cannot manage'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Slate\ProjectOptionsTest
  ⨯ a member and an external cannot manage options (403); a member reads them, an external does not              0.54s
   FAILED  Tests\Feature\Slate\ProjectOptionsTest > a member and an external cannot manage options (403); a member r…
  Expected response status code [403] but received 201.
Failed asserting that 201 is identical to 403.
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Policies/ProjectOptionPolicy.php`; `git status --short -- <file>` after: `(clean)`

### BR22 — adminStore.read ignores second_factor_required

- File: `web/src/shared/admin/adminStore.ts`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/shared/admin/td052.spec.ts -t ended"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
     × companies: a pass that ended brings the code prompt back, then the page loads again 30ms
     × company: a pass that ended brings the code prompt back, then the page loads again 5ms
     × users: a pass that ended brings the code prompt back, then the page loads again 5ms
     × user: a pass that ended brings the code prompt back, then the page loads again 3ms
     × flags: a pass that ended brings the code prompt back, then the page loads again 3ms
     × usage: a pass that ended brings the code prompt back, then the page loads again 9ms
     × activity: a pass that ended brings the code prompt back, then the page loads again 3ms
 Test Files  1 failed (1)
      Tests  7 failed | 7 skipped (14)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 7 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/shared/admin/td052.spec.ts > TD-052: console pages load once the code is accepted, without a reload > companies: a pass that ended brings the code prompt back, then the page loads again
 FAIL  src/shared/admin/td052.spec.ts > TD-052: console pages load once the code is accepted, without a reload > company: a pass that ended brings the code prompt back, then the page loads again
 FAIL  src/shared/admin/td052.spec.ts > TD-052: console pages load once the code is accepted, without a reload > users: a pass that ended brings the code prompt back, then the page loads again
 FAIL  src/shared/admin/td052.spec.ts > TD-052: console pages load once the code is accepted, without a reload > user: a pass that ended brings the code prompt back, then the page loads again
 FAIL  src/shared/admin/td052.spec.ts > TD-052: console pages load once the code is accepted, without a reload > flags: a pass that ended brings the code prompt back, then the page loads again
 FAIL  src/shared/admin/td052.spec.ts > TD-052: console pages load once the code is accepted, without a reload > usage: a pass that ended brings the code prompt back, then the page loads again
 FAIL  src/shared/admin/td052.spec.ts > TD-052: console pages load once the code is accepted, without a reload > activity: a pass that ended brings the code prompt back, then the page loads again
AssertionError: expected false to be true // Object.is equality
- Expected
+ Received
```

- Reverted: `git checkout -- web/src/shared/admin/adminStore.ts`; `git status --short -- <file>` after: `(clean)`
