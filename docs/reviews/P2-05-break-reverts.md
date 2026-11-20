# P2-05 break-reverts

Status: run 2026-11-19 by Claude Code at `7937c61` (clean tree, after the gate board); walk fixes: R1a, R1b and B12c's re-run (R2) on 2026-11-20 at `44d4df4` (clean tree, after the gate board) · Branch
`chunk/p2-05-depth`, not pushed.

How each was run (`bxb.py`, the P2-04 pattern): one mutation applied to the committed code; the named
tests run on the test database; the exit code and the runner's result lines kept verbatim; the file
restored with `git checkout` and `git status` checked clean.

**Result: 15 mutations. B1–B3, B5–B11 and B13 failed as expected at first. B4 and B12 survived,
each because a second layer still refused; neither opened anything. B4's mutation fails the
viewing-links test (B4b). B12's survivor led to B12b (the other layer alone, also survived) and B12c
(both layers removed), which fails.** Every file was reverted clean.

- **B4:** with `seesVideo` letting an external in, the documents' audience rule still hides
  post and delivery documents from them, and the playback test cannot tell. The viewing links have
  no second layer, so the same mutation fails `VideoTest` "DB-6" (B4b).
- **B12:** playback re-checks access on every request in three places: the `{project}` binding (a
  removed partner's project no longer resolves), `readable()` (`seesVideo`), and the documents'
  audience rule in `ProjectDocuments::find`. Removing one (B12, B12b) leaves the others; removing
  both section checks (B12c) lets the external play, and the test fails.

### B1 — QB3: costs shown to an external

- File: `api/app/Domain/Slate/Http/Controllers/PreproController.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php -d memory_limit=1G vendor/bin/pest tests/Feature/Depth/PreproTest.php --filter='QB3 = B: everyone'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Depth\PreproTest
  ⨯ QB3 = B: everyone on the project reads the lists; an external sees…  0.78s  
  ✓ QB3 = B, DB-9: the four folders in the prepro section; an external…  0.23s  
   FAILED  Tests\Feature\Depth\PreproTest > QB3 = B: everyone on the project…   
  Failed asserting that an array has a key 'currency' with the value 'EUR'.
Failed asserting that 'EUR' matches expected null.
  ➜  31▕     expect($ext->json('data'))->toMatchArray(['currency' => null, 'seesCosts' => false, 'can' => ['edit' => false, 'setCost' => false]])
  Tests:    1 failed, 1 passed (26 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Http/Controllers/PreproController.php`; `git status --short -- <file>` after: `(clean)`

### B2 — D-B1: the budget plan shown to an external

- File: `api/app/Domain/Slate/Http/Controllers/BudgetController.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php -d memory_limit=1G vendor/bin/pest tests/Feature/Depth/BudgetTest.php --filter='D-B1'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Depth\BudgetTest
  ⨯ D-B1, QB2: the company and both partners read the plan; an external… 0.73s  
   FAILED  Tests\Feature\Depth\BudgetTest > D-B1, QB2: the company and both…    
  Expected response status code [404] but received 200.
Failed asserting that 200 is identical to 404.
  ➜  31▕     getJson($url, ($w['as'])('external'))->assertNotFound();
  Tests:    1 failed (5 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Http/Controllers/BudgetController.php`; `git status --short -- <file>` after: `(clean)`

### B3 — QB2: a partner with edit changes the budget

- File: `api/app/Domain/Slate/Policies/ProjectPolicy.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php -d memory_limit=1G vendor/bin/pest tests/Feature/Depth/BudgetTest.php --filter='QB2 = B: only'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Depth\BudgetTest
  ⨯ QB2 = B: only the owner company's people on the project write; both… 0.73s  
   FAILED  Tests\Feature\Depth\BudgetTest > QB2 = B: only the owner company'…   
  Expected response status code [403] but received 500.
Failed asserting that 500 is identical to 403.
PDOException: SQLSTATE[23503]: Foreign key violation: 7 ERROR:  insert or update on table "budget_plans" violates foreign key constraint "budget_plans_project_fk"
#72 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/pestphp/pest/src/Support/ExceptionTrace.php(26): P\Tests\Feature\Depth\BudgetTest->{closure:Pest\Concerns\Testable::__callClosure():514}()
#73 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/pestphp/pest/src/Concerns/Testable.php(514): Pest\Support\ExceptionTrace::ensure(Object(Closure))
Next Illuminate\Database\QueryException: SQLSTATE[23503]: Foreign key violation: 7 ERROR:  insert or update on table "budget_plans" violates foreign key constraint "budget_plans_project_fk"
#70 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/pestphp/pest/src/Support/ExceptionTrace.php(26): P\Tests\Feature\Depth\BudgetTest->{closure:Pest\Concerns\Testable::__callClosure():514}()
#71 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/pestphp/pest/src/Concerns/Testable.php(514): Pest\Support\ExceptionTrace::ensure(Object(Closure))
  ➜  48▕     postJson($url, ['name' => 'Crew'], ($w['as'])('editor'))->assertForbidden();
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Policies/ProjectPolicy.php`; `git status --short -- <file>` after: `(clean)`

### B4 — QB8: videos shown to an external

- File: `api/app/Domain/Slate/Services/ProjectAccess.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php -d memory_limit=1G vendor/bin/pest tests/Feature/Depth/VideoTest.php --filter='goes up in parts'`
- Exit code with the mutation: 0 (PASSED — SURVIVED)

```
  ✓ D-B6: a video goes up in parts, is checked, and plays for the compa… 0.87s  
  Tests:    1 passed (20 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/ProjectAccess.php`; `git status --short -- <file>` after: `(clean)`

### B5 — DB-7: the distribution list given to a partner (the controller's check removed; the policy is a second layer)

- File: `api/app/Domain/Slate/Http/Controllers/DistributionController.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php -d memory_limit=1G vendor/bin/pest tests/Feature/Depth/DistributionTest.php --filter='DB-7 = A'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Depth\DistributionTest
  ⨯ DB-7 = A: the owner company's people on the project read and write;… 0.77s  
   FAILED  Tests\Feature\Depth\DistributionTest > DB-7 = A: the owner compan…   
  Expected response status code [404] but received 200.
Failed asserting that 200 is identical to 404.
  ➜  31▕         getJson(distributionUrl($w['project']->id), ($w['as'])($who))->assertNotFound();
  Tests:    1 failed (4 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Http/Controllers/DistributionController.php`; `git status --short -- <file>` after: `(clean)`

### B6 — DB-3: a total from rounded floats, not minor units

- File: `api/app/Domain/Slate/Services/Budgets.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php -d memory_limit=1G vendor/bin/pest tests/Feature/Depth/BudgetTest.php --filter='DB-3: minor units'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Depth\BudgetTest
  ⨯ DB-3: minor units with the exponent (CLP 0); totals from the databa… 0.76s  
   FAILED  Tests\Feature\Depth\BudgetTest > DB-3: minor units with the expon…   
  Failed asserting that 100000 is identical to 100025.
  ➜  64▕         ->and($r->json('data.spentMinor'))->toBe(100025)
  Tests:    1 failed (4 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/Budgets.php`; `git status --short -- <file>` after: `(clean)`

### B7 — DB-4: two pinned shooting plans allowed (the index dropped)

- File: `api/database/migrations/2026_11_19_100005_add_depth_to_documents_links_and_companies.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php -d memory_limit=1G vendor/bin/pest tests/Feature/Depth/DepthSchemaTest.php --filter='documents take the eight'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Depth\DepthSchemaTest
  ⨯ documents take the eight new collections; one pinned live document…  0.69s  
   FAILED  Tests\Feature\Depth\DepthSchemaTest > documents take the eight ne…   
  Failed asserting that two strings are identical.
  ➜ 108▕         ->and($doc('shooting_plans', now()->toDateTimeString()))->toBe('23505')
  Tests:    1 failed (20 assertions)
```

- Reverted: `git checkout -- api/database/migrations/2026_11_19_100005_add_depth_to_documents_links_and_companies.php`; `git status --short -- <file>` after: `(clean)`

### B8 — C5, TD-059: the quota check skipped

- File: `api/app/Domain/Platform/Services/StorageQuota.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php -d memory_limit=1G vendor/bin/pest tests/Feature/Depth/VideoTest.php --filter='C5, TD-059'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Depth\VideoTest
  ⨯ C5, TD-059: the quota counts pending, ready and deleted-not-pruned…  0.77s  
   FAILED  Tests\Feature\Depth\VideoTest > C5, TD-059: the quota counts pend…   
  Expected response status code [422] but received 201.
Failed asserting that 201 is identical to 422.
  ➜ 107▕     $start(5000, 'owner')->assertStatus(422)->assertJsonPath('error.code', 'storage_full');
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Platform/Services/StorageQuota.php`; `git status --short -- <file>` after: `(clean)`

### B9 — D-B6: a file without ftyp accepted as a video

- File: `api/app/Domain/Platform/Actions/VideoUpload.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php -d memory_limit=1G vendor/bin/pest tests/Feature/Depth/VideoTest.php --filter='the first bytes decide'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Depth\VideoTest
  ⨯ the first bytes decide: a renamed file that is not MP4 or MOV is re… 0.79s  
   FAILED  Tests\Feature\Depth\VideoTest > the first bytes decide: a renamed…   
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
  ➜  76▕     $complete->assertStatus(422)->assertJsonPath('error.code', 'upload_not_video');
  Tests:    1 failed (4 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Platform/Actions/VideoUpload.php`; `git status --short -- <file>` after: `(clean)`

### B10 — DB-5: addresses returned to someone who cannot notify

- File: `api/app/Domain/Slate/Http/Controllers/DistributionController.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php -d memory_limit=1G vendor/bin/pest tests/Feature/Depth/DistributionTest.php --filter='DB-7 = A'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Depth\DistributionTest
  ⨯ DB-7 = A: the owner company's people on the project read and write;… 0.74s  
   FAILED  Tests\Feature\Depth\DistributionTest > DB-7 = A: the owner compan…   
  Expected response status code [404] but received 200.
Failed asserting that 200 is identical to 404.
  ➜  32▕         getJson(distributionUrl($w['project']->id, '/addresses?group=all'), ($w['as'])($who))->assertNotFound();
  Tests:    1 failed (5 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Http/Controllers/DistributionController.php`; `git status --short -- <file>` after: `(clean)`

### B11 — QB5: a member removes a production document

- File: `api/app/Domain/Slate/Policies/ProjectPolicy.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php -d memory_limit=1G vendor/bin/pest tests/Feature/Depth/ProductionTest.php --filter='QB5 = C'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Depth\ProductionTest
  ⨯ QB5 = C: production documents are removed by the owner company's ow… 0.84s  
   FAILED  Tests\Feature\Depth\ProductionTest > QB5 = C: production document…   
  Failed asserting that two arrays are identical.
  ➜  75▕     expect(getJson("/api/v1/projects/{$w['project']->id}/documents?section=production", ($w['as'])('member'))->json('data.0.can'))->toBe(['manage' => true, 'remove' => false])
  Tests:    1 failed (3 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Policies/ProjectPolicy.php`; `git status --short -- <file>` after: `(clean)`

### B12 — PQ3: playback renewed without the access check

- File: `api/app/Domain/Slate/Http/Controllers/ProjectMediaController.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php -d memory_limit=1G vendor/bin/pest tests/Feature/Depth/VideoTest.php --filter='goes up in parts'`
- Exit code with the mutation: 0 (PASSED — SURVIVED)

```
  ✓ D-B6: a video goes up in parts, is checked, and plays for the compa… 0.88s  
  Tests:    1 passed (20 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Http/Controllers/ProjectMediaController.php`; `git status --short -- <file>` after: `(clean)`

### B13 — C4: a partner with edit sets a pre-production cost

- File: `api/app/Domain/Slate/Http/Controllers/PreproController.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php -d memory_limit=1G vendor/bin/pest tests/Feature/Depth/PreproTest.php --filter='C4'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Depth\PreproTest
  ⨯ C4: a partner with edit adds and renames items but never sets or ch… 0.73s  
   FAILED  Tests\Feature\Depth\PreproTest > C4: a partner with edit adds and…   
  Expected response status code [403] but received 200.
Failed asserting that 200 is identical to 403.
  ➜  43▕     postJson(preproUrl($w['project']->id), ['list' => 'crew', 'name' => 'Grip', 'costMinor' => 100], ($w['as'])('editor'))->assertForbidden();
  Tests:    1 failed (3 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Http/Controllers/PreproController.php`; `git status --short -- <file>` after: `(clean)`

### B4b — QB8: videos shown to an external (B4's mutation, against the viewing-links test)

- File: `api/app/Domain/Slate/Services/ProjectAccess.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php -d memory_limit=1G vendor/bin/pest tests/Feature/Depth/VideoTest.php --filter='DB-6'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Depth\VideoTest
  ⨯ DB-6: viewing links in post and delivery, for the company and its p… 0.82s  
   FAILED  Tests\Feature\Depth\VideoTest > DB-6: viewing links in post and d…   
  Expected response status code [404] but received 403.
Failed asserting that 403 is identical to 404.
  ➜ 168▕     postJson($url, ['collection' => 'post', 'url' => 'https://x.test'], ($w['as'])('external'))->assertNotFound();
  Tests:    1 failed (5 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/ProjectAccess.php`; `git status --short -- <file>` after: `(clean)`

### B12b — PQ3: a video found for playback without the audience rule (the second layer B12 met)

- File: `api/app/Domain/Slate/Services/ProjectDocuments.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php -d memory_limit=1G vendor/bin/pest tests/Feature/Depth/VideoTest.php --filter='goes up in parts'`
- Exit code with the mutation: 0 (PASSED — SURVIVED)

```
  ✓ D-B6: a video goes up in parts, is checked, and plays for the compa… 0.87s  
  Tests:    1 passed (20 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/ProjectDocuments.php`; `git status --short -- <file>` after: `(clean)`

### B12c — PQ3: playback with both section checks removed (`readable()` and the documents' audience rule)

- Files: `api/app/Domain/Slate/Http/Controllers/ProjectMediaController.php`, `api/app/Domain/Slate/Services/ProjectDocuments.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php -d memory_limit=1G vendor/bin/pest tests/Feature/Depth/VideoTest.php --filter='goes up in parts'`
- Exit code with the mutation: **not captured** (my capture read `PIPESTATUS` after another command); the runner's own lines say **1 failed**. **Re-run 2026-11-20 (R2): exit code 1**, below under the walk fixes:

```
   FAIL  Tests\Feature\Depth\VideoTest
  ⨯ D-B6: a video goes up in parts, is checked, and plays for the compa… 0.93s  
   FAILED  Tests\Feature\Depth\VideoTest > D-B6: a video goes up in parts, i…   
  Expected response status code [404] but received 200.
Failed asserting that 200 is identical to 404.
  ➜  43▕     getJson("/api/v1/projects/{$w['project']->id}/documents/{$doc}/playback", ($w['as'])('external'))->assertNotFound();
  Tests:    1 failed (17 assertions)
```

- Reverted: `git checkout --` both files; `git status --short` after: `(clean)`

## Walk fixes (2026-11-20)

Run with `brwalk.py` (the same pattern): the exit code is pest's own, returned by the runner with nothing run after it. **3 mutations, 3 failed as expected, every file reverted clean.**

### R1a — R1: an unknown audience falls back to the full list (fails open)

- Files: `api/app/Domain/Slate/Services/ProjectAccess.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php -d memory_limit=1G vendor/bin/pest tests/Feature/Depth/AudienceAllowlistTest.php --filter='unknown audience'`
- Exit code with the mutation: **1** (FAILED, as expected)

```
   FAIL  Tests\Feature\Depth\AudienceAllowlistTest
  ⨯ it gives an unknown audience nothing: no document, money, shortlist… 0.72s  
  ⨯ it gives an unknown audience nothing: no document, money, shortlist… 0.01s  
  ⨯ it gives an unknown audience nothing: no document, money, shortlist… 0.01s  
  ⨯ it gives an unknown audience nothing: no document, money, shortlist… 0.01s  
  ⨯ it gives an unknown audience nothing: no document, money, shortlist… 0.01s  
  ⨯ it gives an unknown audience nothing: no document, money, shortlist… 0.01s  
   FAILED  Tests\Feature\Depth\AudienceAllowlistTest > it gives an unknown a…   
Failed asserting that true is false.
  ➜  15▕         expect(ProjectAccess::seesDocuments($audience, $collection))->toBeFalse("{$audience} sees {$collection}");
   FAILED  Tests\Feature\Depth\AudienceAllowlistTest > it gives an unknown a…   
Failed asserting that true is false.
  ➜  15▕         expect(ProjectAccess::seesDocuments($audience, $collection))->toBeFalse("{$audience} sees {$collection}");
   FAILED  Tests\Feature\Depth\AudienceAllowlistTest > it gives an unknown a…   
Failed asserting that true is false.
  ➜  15▕         expect(ProjectAccess::seesDocuments($audience, $collection))->toBeFalse("{$audience} sees {$collection}");
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/ProjectAccess.php`; `git status --short` after: `(clean)`

### R1b — R1: the deny-list shape back (any collection not denied is seen, a made-up one included)

- Files: `api/app/Domain/Slate/Services/ProjectAccess.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php -d memory_limit=1G vendor/bin/pest tests/Feature/Depth/AudienceAllowlistTest.php --filter='made-up new collection'`
- Exit code with the mutation: **1** (FAILED, as expected)

```
   FAIL  Tests\Feature\Depth\AudienceAllowlistTest
  ⨯ it hides a made-up new collection from every audience until it is l… 0.66s  
   FAILED  Tests\Feature\Depth\AudienceAllowlistTest > it hides a made-up ne…   
Failed asserting that true is false.
  ➜  33▕         expect(ProjectAccess::seesDocuments($audience, 'casting_tapes'))->toBeFalse("{$audience} sees casting_tapes");
  Tests:    1 failed (1 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/ProjectAccess.php`; `git status --short` after: `(clean)`

### B12c — PQ3: playback with both section checks removed (`readable()` and the documents' audience rule), re-run (R2)

- Files: `api/app/Domain/Slate/Http/Controllers/ProjectMediaController.php`, `api/app/Domain/Slate/Services/ProjectDocuments.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php -d memory_limit=1G vendor/bin/pest tests/Feature/Depth/VideoTest.php --filter='goes up in parts'`
- Exit code with the mutation: **1** (FAILED, as expected)

```
   FAIL  Tests\Feature\Depth\VideoTest
  ⨯ D-B6: a video goes up in parts, is checked, and plays for the compa… 0.88s  
   FAILED  Tests\Feature\Depth\VideoTest > D-B6: a video goes up in parts, i…   
  Expected response status code [404] but received 200.
Failed asserting that 200 is identical to 404.
  ➜  43▕     getJson("/api/v1/projects/{$w['project']->id}/documents/{$doc}/playback", ($w['as'])('external'))->assertNotFound();
  Tests:    1 failed (17 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Http/Controllers/ProjectMediaController.php api/app/Domain/Slate/Services/ProjectDocuments.php`; `git status --short` after: `(clean)`
