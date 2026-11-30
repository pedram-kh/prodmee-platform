# CH-007 — break-reverts

Each break below was applied to the committed code (`a0ab4a4`), the named test run, and the file
restored with `git checkout -- api web` (the line after each says nothing was left changed). The
outputs are verbatim (colour codes stripped; passing test lines trimmed by the filter shown).

## BR1–BR5 (code)

```

=== BR1 F5: Accounts returns the account name again
$ git diff -U0 -- api web   (the break)
-            PersonName::pick(is_string($display) ? $display : null, $user->name),
+            $user->name,
$ pest tests/Feature/Identity/ShownNameTest.php
  ✓ the rule: the display name when set, otherwise the account name      0.81s  
  ⨯ a person with a display name is shown by it on every screen; one wi… 0.08s  
  ⨯ the platform admin console shows both names                          0.08s  
   FAILED  Tests\Feature\Identity\ShownNameTest > a person with a display na…   
   FAILED  Tests\Feature\Identity\ShownNameTest > the platform admin console…   
  Tests:    2 failed, 1 passed (12 assertions)
restored: git status -- api web: 0 changed

=== BR3 F7: the status sends the amounts while the flag is off
$ git diff -U0 -- api web   (the break)
-        ], $this->costs->shown($scope))]);
+        ], true)]);
$ pest tests/Feature/Sicala/SicalaCostsHiddenTest.php
  ⨯ while the flag is off (the default), no money amount reaches an own… 0.87s  
  ✓ with the flag on (a platform admin set it), the amounts are back as… 0.09s  
  ⨯ the flag is per company: another company's switch changes nothing h… 0.04s  
  ⨯ owners cannot switch the flag; the platform admin console keeps eve… 0.05s  
  ✓ personal Sícala keeps its own amounts (plan P1 = A)                  0.03s  
   FAILED  Tests\Feature\Sicala\SicalaCostsHiddenTest > while the flag is of…   
   FAILED  Tests\Feature\Sicala\SicalaCostsHiddenTest > the flag is per comp…   
   FAILED  Tests\Feature\Sicala\SicalaCostsHiddenTest > owners cannot switch…   
  Tests:    3 failed, 2 passed (13 assertions)
restored: git status -- api web: 0 changed

=== BR4 F8: C2 skipped when you remove yourself
$ git diff -U0 -- api web   (the break)
-            if ($left === [] && in_array($userId, $counting, true) && $this->committeeVoteOpen()) {
+            if ($userId !== $actorId && $left === [] && in_array($userId, $counting, true) && $this->committeeVoteOpen()) {
$ pest tests/Feature/Greenlight/CommitteeTest.php
  ✓ an admin seats a member: the member is told, the log names them, an… 0.90s  
  ✓ an owner sees who may be seated; an empty committee is empty (no si… 0.04s  
  ✓ only an active owner, admin or member can be seated with ('external… 0.03s  
  ✓ only an active owner, admin or member can be seated with ('member',… 0.03s  
  ✓ a person of another company cannot be seated                         0.03s  
  ✓ a member, an external or a partner may not change the committee; an… 0.04s  
  ✓ an admin removes a member; removing someone not seated changes noth… 0.05s  
  ✓ C2: the last member who counts cannot be removed while a Quadrant o… 0.04s  
  ✓ C2: the last member who counts cannot be removed while a Quadrant o… 0.04s  
  ✓ C2, every way but one: with no open committee vote, or another memb… 0.06s  
  ✓ an owner or admin seats and unseats themself; nobody is told (you d… 0.06s  
  ✓ an owner or admin seats and unseats themself; nobody is told (you d… 0.06s  
  ⨯ C2 holds for yourself: the last member who counts cannot remove the… 0.04s  
  ✓ a member still cannot seat themself                                  0.02s  
   FAILED  Tests\Feature\Greenlight\CommitteeTest > C2 holds for yourself: t…   
  Tests:    1 failed, 13 passed (74 assertions)
restored: git status -- api web: 0 changed

=== BR5b F2: restore (onto a stage) without the restore rule
$ git diff -U0 -- api web   (the break)
-        Gate::authorize('restore', $project);
$ pest tests/Feature/Slate/ArchiveRestoreStageTest.php
  ✓ restoring onto a stage puts the project there; the restore and the…  0.87s  
  ✓ restoring onto the stage it had, or without a stage, only restores   0.06s  
  ✓ a live project is not moved by restore; an unknown stage is refused  0.04s  
  ⨯ a member or an external may not archive or restore, onto a stage or… 0.05s  
  ✓ a card says whether you may drag it into or out of the Archived col… 0.08s  
  ✓ withTotal counts what the filters match: the board's Archived count… 0.09s  
   FAILED  Tests\Feature\Slate\ArchiveRestoreStageTest > a member or an exte…   
  Tests:    1 failed, 5 passed (26 assertions)
restored: git status -- api web: 0 changed

=== BR2a F6: the Greenlight button for every audience (an external and a partner included)
$ git diff -U0 -- api web   (the break)
-  if (!internal.value || project.value?.sharedBy) {
-    greenlight.value = null
-    return
-  }
-const showGreenlight = computed(() => internal.value && !project.value?.sharedBy)
+const showGreenlight = computed(() => true)
$ vitest run src/doors/greenlight/projectTab.spec.ts
     × an external never sees it, and the pipeline is not asked for 18ms
     × an partner_read never sees it, and the pipeline is not asked for 14ms
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 2 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/doors/greenlight/projectTab.spec.ts > the Greenlight button on the project page (CH-007 F6) > an external never sees it, and the pipeline is not asked for
 FAIL  src/doors/greenlight/projectTab.spec.ts > the Greenlight button on the project page (CH-007 F6) > an partner_read never sees it, and the pipeline is not asked for
 Test Files  1 failed (1)
      Tests  2 failed | 4 passed (6)
restored: git status -- api web: 0 changed

=== BR2b F6: the pipeline page for anyone of the company (the insider-or-participant rule dropped)
$ git diff -U0 -- api web   (the break)
-        if (! $insider && ! $participant) {
-            return null;
-        }
$ pest tests/Feature/Greenlight/GreenlightIsolationTest.php tests/Feature/Greenlight/PipelineFlowTest.php
  ⨯ an external on the project, a member not on it, and another company… 0.27s  
  ⨯ an approver of one pipeline does not see another                     0.28s  
   FAILED  Tests\Feature\Greenlight\GreenlightIsolationTest > an external on…   
   FAILED  Tests\Feature\Greenlight\GreenlightIsolationTest > an approver of…   
  Tests:    2 failed, 9 passed (173 assertions)
restored: git status -- api web: 0 changed

=== BR5a F2: the board lets anyone drag across Archived (canArchive ignored)
$ git diff -U0 -- api web   (the break)
-  if (isArchived(project)) return project.canArchive ? props.stages : []
-  return props.archived && project.canArchive ? [...props.stages, ARCHIVED] : props.stages
+  if (isArchived(project)) return props.stages
+  return props.archived ? [...props.stages, ARCHIVED] : props.stages
-  movable(project) && (!isArchived(project) || project.canArchive)
+  movable(project)
$ vitest run src/doors/slate/slate.spec.ts
     × a card dropped in is archived (the page asks first); one that may not be archived is refused 13ms
     × an archived card dropped on a stage is restored there; one that may not be restored does not move 13ms
     × the keyboard and the ⋯ menu offer Archived by the same rule 18ms
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 3 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/doors/slate/slate.spec.ts > ProjectBoard: the Archived column (CH-007 F2) > a card dropped in is archived (the page asks first); one that may not be archived is refused
 FAIL  src/doors/slate/slate.spec.ts > ProjectBoard: the Archived column (CH-007 F2) > an archived card dropped on a stage is restored there; one that may not be restored does not move
 FAIL  src/doors/slate/slate.spec.ts > ProjectBoard: the Archived column (CH-007 F2) > the keyboard and the ⋯ menu offer Archived by the same rule
 Test Files  1 failed (1)
      Tests  3 failed | 21 passed (24)
restored: git status -- api web: 0 changed
```

## BR6 (TD-013: the CSP parity check)

Run against staging's live header and page (read only), then against the same policies with one
change each, in bash:

```
$ scripts/check-csp-parity.sh --origin https://dzcir7kfa8py8.cloudfront.net https://prodmee-staging-files-049681810267.s3.eu-west-1.amazonaws.com   # as built
PASS CSP header and meta tag match (10 directives; the header adds frame-ancestors 'none')
exit=0

$ # BR6a: the meta tag with script-src 'self' 'unsafe-inline'
FAIL CSP parity: only in the header: script-src 'self'
FAIL CSP parity: only in the meta tag: script-src 'self' 'unsafe-inline'
exit=1

$ # BR6b: the header without frame-ancestors
FAIL CSP parity: the header lacks frame-ancestors 'none'
exit=1

$ # BR6c: another origin in the header's connect-src
FAIL CSP parity: only in the header: connect-src 'self' https://evil.example https://prodmee-staging-files-049681810267.s3.eu-west-1.amazonaws.com
FAIL CSP parity: only in the meta tag: connect-src 'self' https://prodmee-staging-files-049681810267.s3.eu-west-1.amazonaws.com
FAIL CSP parity: the header names an origin that is not expected: https://evil.example 
exit=1
```

## BR7 (F6 on phones: the Greenlight button out of the top bar, `211cf5d`)

Broken: `ProjectPage.vue` put back as before the fix (the button in the header tools on phones too,
none in the header card). Restored from a copy; the spec passes again.

```
$ cd web && npx vitest run src/doors/greenlight/projectTab.spec.ts   # broken
     × on a phone sits whole in the header card beside the stage, not in the top bar (TD-073) 22ms
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/doors/greenlight/projectTab.spec.ts > the Greenlight button on the project page (CH-007 F6) > on a phone sits whole in the header card beside the stage, not in the top bar (TD-073)
AssertionError: expected null not to be null
      Tests  1 failed | 6 passed (7)

$ cd web && npx vitest run src/doors/greenlight/projectTab.spec.ts   # restored
      Tests  7 passed (7)
```

## BR8 (ruling B: `staging:smoke-auth` finds its company by its owner, `038e65d`)

Broken: `StagingSmokeAuthCommand.php` put back as at `060d856` (the company by the name "Lumen
Pictures"). Restored from a copy; the file passes again.

```
$ cd api && PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php vendor/bin/pest tests/Feature/Platform/StagingSmokeAuthTest.php   # broken
  ✓ it refuses unless APP_ENV is staging                                 0.87s  
  ✓ before the seed exists it says SKIP and passes                       0.02s  
  ⨯ a 200 that is not a cache hit passes; the token goes in Authorizati… 0.05s  
  ✓ a cache hit, or an answer other than 200, fails with (200, 'Hit fro… 0.03s  
  ✓ a cache hit, or an answer other than 200, fails with (401, 'Miss fr… 0.03s  
  ✓ a cache hit, or an answer other than 200, fails with (403, 'Error f… 0.02s  
  ✓ --origin must be an https address                                    0.01s  
  ⨯ the company is the one the account owns, never found by name: a ren… 0.03s  
  ⨯ an account that owns no company, or more than one, fails with a mes… 0.02s  
  ⨯ an account that owns no company, or more than one, fails with a mes… 0.03s  
   FAILED  Tests\Feature\Platform\StagingSmokeAuthTest > a 200 that is not a…   
Failed asserting that false is true.
   FAILED  Tests\Feature\Platform\StagingSmokeAuthTest > the company is the…    
Failed asserting that false is true.
   FAILED  Tests\Feature\Platform\StagingSmokeAuthTest > an account that own…   
  Failed asserting that 0 is identical to 1.
   FAILED  Tests\Feature\Platform\StagingSmokeAuthTest > an account that own…   
  Failed asserting that 0 is identical to 1.
  Tests:    4 failed, 6 passed (23 assertions)

$ # restored
  Tests:    10 passed (35 assertions)
```

## BR9 (ruling B: `staging:seed` never finds by a name a person can change, `038e65d`)

BR9a, the whole command put back as at `060d856`:

```
$ cd api && PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php vendor/bin/pest tests/Feature/Platform/StagingSeedTest.php   # broken
  ✓ it refuses unless APP_ENV is staging, and writes nothing with ('tes… 0.90s  
  ✓ it refuses unless APP_ENV is staging, and writes nothing with ('loc… 0.02s  
  ✓ it refuses unless APP_ENV is staging, and writes nothing with ('pro… 0.02s  
  ✓ --dry-run prints what would be created and writes nothing            0.03s  
  ✓ it seeds two companies, eight people, ten projects over the eight s… 1.41s  
  ✓ only @example.test addresses, no platform admin, no second-factor e… 1.22s  
  ⨯ a re-run after renames in the app creates nothing and changes no na… 2.39s  
  ⨯ a seed owner who owns two companies is refused before anything is a… 1.20s  
   FAILED  Tests\Feature\Platform\StagingSeedTest > a re-run after renames i…   
   FAILED  Tests\Feature\Platform\StagingSeedTest > a seed owner who owns tw…   
  Tests:    2 failed, 6 passed (48 assertions)
   FAILED  Tests\Feature\Platform\StagingSeedTest > a re-run after renames i…   
  Expecting 'Created:+------------------…---+' not to match '/\|\s*[1-9]\d*\s*\|$/m'.
  at tests/Feature/Platform/StagingSeedTest.php:120
    116▕     });
    117▕ 
    118▕     expect(Artisan::call('staging:seed'))->toBe(0);
   FAILED  Tests\Feature\Platform\StagingSeedTest > a seed owner who owns tw…   
  Exception "RuntimeException" not thrown.
  at tests/Feature/Platform/StagingSeedTest.php:145
    141▕     $olivia = User::factory()->create(['email' => 'olivia@example.test']);
    142▕     addMember(makeCompany(['name' => 'One']), $olivia, 'owner');
    143▕     addMember(makeCompany(['name' => 'Two']), $olivia, 'owner');
```

BR9b, only the project rule broken (a title not found in a seeded company is created again):

```
  ⨯ a re-run after renames in the app creates nothing and changes no na… 1.66s  
   FAILED  Tests\Feature\Platform\StagingSeedTest > a re-run after renames i…   
  Tests:    1 failed, 7 passed (51 assertions)
```

BR9c, only the showcase found by its title again:

```
  ⨯ a re-run after renames in the app creates nothing and changes no na… 1.27s  
   FAILED  Tests\Feature\Platform\StagingSeedTest > a re-run after renames i…   
  Expecting 'Created:+------------------…app)' not to match '/\|\s*[1-9]\d*\s*\|$/m'.
  Tests:    1 failed, 7 passed (51 assertions)
```

Restored: `Tests:    8 passed (64 assertions)`; the Platform folder `167 passed (803 assertions)`.

## BR10 (ruling B fix a: a suspended seed company is still the seed company)

Broken: the seed's owner lookup also requires the company to be active (`&& $m['companyStatus'] === 'active'`),
as `MyCompanies` (X10) did. Restored from a copy.

```
$ cd api && PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php vendor/bin/pest tests/Feature/Platform/StagingSeedTest.php   # broken
  ⨯ a seed company suspended by a platform admin is still the seed comp… 2.41s  
   FAILED  Tests\Feature\Platform\StagingSeedTest > a seed company suspended…   
  Expecting 'Created:+------------------…---+' not to match '/\|\s*[1-9]\d*\s*\|$/m'.
  Tests:    1 failed, 8 passed (67 assertions)

$ # restored
  Tests:    9 passed (69 assertions)
```

## TD-089 (the smoke scripts' broken-pipe race): the old and new forms side by side

```
$ bash td089.sh   # a 200,000-line header block, set -uo pipefail
old form, a header present: exit 141
old form inside if: NOT FOUND (the header would pass unnoticed)
new form, a header present: exit 0
new form inside if: FOUND
old status line: exit 141 [x-powered-by: php]
new status line: exit 0 [x-powered-by: php]
```
