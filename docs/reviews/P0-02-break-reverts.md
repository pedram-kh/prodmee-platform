# P0-02 break-reverts

Status: Complete (local BR1–BR6, CI RR0–RR2) · 2026-11-12 · Author: Claude Code · Branch `chunk/p0-02-ci` (feature tree staged,
committed afterwards, unchanged since the run)

Method (STANDARDS §4.1): each mutation replaces one exact string, and the helper asserts the string
occurs exactly once. The target test then runs, the file is restored with `git checkout --`, and the
clean diff and passing test are shown. `pipefail` is on, so `exit=` is the command's own exit code.

The `git diff --stat` lines in the log also list `docs/reviews/P0-02-plan.md`, `docs/tech-debt.md`
and `docs/tech-debt-closed.md`. Those are this chunk's docs edits, unstaged at the time and not
touched by any mutation. The mutated file is the one that appears and then disappears.

## Summary — local

| # | Claim protected | Mutation | Expected failure | Result |
|---|---|---|---|---|
| BR1 | The CORS test proves the bucket rule, not SeaweedFS's permissive default | Rule lists `http://localhost:9999` instead of the web origin | `bucket CORS allows the web origin to upload from a browser` | **Failed as expected**, clean after revert |
| BR2 | A stale spec fails in the api job | 503 branch → 500, spec not regenerated | `the committed OpenAPI spec matches the code` | **Failed as expected**, clean after revert |
| BR3 | A stale client fails the contract check | New `version` key in the 200 body, `composer openapi` run, client not regenerated | `scripts/check-contract.sh` exits 1 and shows the spec and client diffs | **Failed as expected**, clean after revert |
| BR4 | A wrong Node version fails the install | `npm ci` under Node 22 (scratch copy of `web/`, so local `node_modules` is untouched) | `EBADENGINE` | **Failed as expected** (below) |
| BR5 | No routes beyond `/api/v1/health` | `Scramble::ignoreDefaultRoutes()` commented out | `only the health route is registered` | **Failed as expected**, clean after revert |
| BR6 (extra) | Debug mode adds no routes | Scramble dev tools follow `APP_DEBUG` again (the published default) | `only the health route is registered` (the test boots with `APP_DEBUG=true`) | **Failed as expected**, clean after revert |

## Summary — CI (D9, after workflow clearance)

The workflow was cleared with one change (W1: `cancel-in-progress` is off on `main`), committed as
`cceda54`. The scratch branch `scratch/p0-02-ci-proof` was then pushed three times. Each push waited
for the previous run to finish, so concurrency could not cancel it. Every result was as expected.

| # | Push | Expected | Run | api | web | contract | Run URL |
|---|---|---|---|---|---|---|---|
| RR0 | Scratch branch = chunk tip `cceda54`, unchanged (P6 = A) | all three jobs green | success | success (68 s) | success (73 s) | success (75 s) | https://github.com/pedram-kh/prodmee-platform/actions/runs/43122459612 |
| RR1 | `e4fa15a`: `health reports ok for every check…` expects 201 instead of 200 | `api` red | failure | failure (56 s) — failed step: Tests (Pest on Postgres) | success (29 s) | success (37 s) | https://github.com/pedram-kh/prodmee-platform/actions/runs/43122688163 |
| RR2 | `993d3cc`: RR1 reverted; an operation summary added to `HealthController::__invoke`; `composer openapi` run; client **not** regenerated | `contract` red | failure | success (55 s) | success (31 s) | failure (35 s) — failed step: OpenAPI spec and generated client are up to date | https://github.com/pedram-kh/prodmee-platform/actions/runs/43122860239 |

Durations are each job's `completedAt − startedAt` from `gh run view --json jobs`. RR0 was the first
run on the repository, so the composer and npm caches were cold ("Cache not found", then "Cache
saved"). RR1 and RR2 ran with warm caches.

**RR2 design note.** The plan said RR2 would add a new key to the health body. That would also turn
`api` red, because P0-01's `HealthTest` asserts the exact JSON, and so it would not isolate the
contract gate. I used an operation summary instead. It changes the spec and the generated client but
not the response body, so `api` (including `OpenApiTest`, since the spec was regenerated) and `web`
stay green and only `contract` fails. Found and changed locally before the push.

### RR0 — step conclusions (verbatim, `gh run view 43122459612 --json jobs`)

The annotation "Process completed with exit code 1" on `web` comes from the report-only step "Audit
all npm packages (report only)", which has `continue-on-error: true` (the 13 dev-only advisories,
TD-006). The step and the job conclude `success`, as P2 = A intends.

```text
web: Set up job=success | Run actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1=success | Run actions/setup-node@949feb2413d6458794dcd2491c4babbbce0c15c1=success | npm ci=success | Typecheck=success | Lint=success | Formatting (Prettier)=success | Tests (Vitest)=success | Translation key parity=success | Audit production npm packages (fails on any advisory)=success | Audit all npm packages (report only)=success | Post Run actions/setup-node@949feb2413d6458794dcd2491c4babbbce0c15c1=success | Post Run actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1=success | Complete job=success
api: Set up job=success | Initialize containers=success | Run actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1=success | Run shivammathur/setup-php@eb7c497e18156a6bbabfef1d3a82760b9eda3962=success | Composer cache directory=success | Run actions/cache@55cc8345863c7cc4c66a329aec7e433d2d1c52a9=success | composer install=success | Tests (Pest on Postgres)=success | Static analysis (Larastan)=success | Formatting (Pint)=success | Audit production PHP packages (fails on any advisory)=success | Audit all PHP packages (report only)=success | Post Run actions/cache@55cc8345863c7cc4c66a329aec7e433d2d1c52a9=success | Post Run actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1=success | Stop containers=success | Complete job=success
contract: Set up job=success | Run actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1=success | Run shivammathur/setup-php@eb7c497e18156a6bbabfef1d3a82760b9eda3962=success | Composer cache directory=success | Run actions/cache@55cc8345863c7cc4c66a329aec7e433d2d1c52a9=success | composer install=success | Run actions/setup-node@949feb2413d6458794dcd2491c4babbbce0c15c1=success | npm ci=success | OpenAPI spec and generated client are up to date=success | Post Run actions/setup-node@949feb2413d6458794dcd2491c4babbbce0c15c1=success | Post Run actions/cache@55cc8345863c7cc4c66a329aec7e433d2d1c52a9=success | Post Run actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1=success | Complete job=success
```

RR0 `api` job log excerpt (service health, tests, cache):

```text
Initialize containers	2026-11-11T23:47:47.2190573Z ##[group]Waiting for all services to be ready
Initialize containers	2026-11-11T23:47:47.2427908Z healthy
Initialize containers	2026-11-11T23:47:47.2477114Z postgres service is healthy.
Initialize containers	2026-11-11T23:47:47.2652363Z healthy
Initialize containers	2026-11-11T23:47:47.2673453Z redis service is healthy.
Initialize containers	2026-11-11T23:47:53.4471633Z healthy
Initialize containers	2026-11-11T23:47:53.4487794Z s3 service is healthy.
Run actions/cache@55cc8345863c7cc4c66a329aec7e433d2d1c52a9	2026-11-11T23:47:59.9412757Z Cache not found for input keys: composer-Linux-640bac4b85e175f6849d6e018bdf4b608a7d89b4b19abe65cb91dc4d8964964c,
Tests (Pest on Postgres)	2026-11-11T23:48:10.0829451Z   Tests:    19 passed (109 assertions)
Post Run actions/cache@55cc8345863c7cc4c66a329aec7e433d2d1c52a9	2026-11-11T23:48:18.0011606Z Cache saved with key: composer-Linux-640bac4b85e175f6849d6e018bdf4b608a7d89b4b19abe65cb91dc4d8964964c
```

### RR1 — failing step log excerpt (`api` › "Tests (Pest on Postgres)")

```text
   FAILED  Tests\Feature\HealthTest > health reports ok for every check when…   
  Expected response status code [201] but received 200.
Failed asserting that 200 is identical to 201.
  at tests/Feature/HealthTest.php:39
     35▕ }
     36▕ 
     37▕ test('health reports ok for every check when all services are up', function () {
     38▕     getJson('/api/v1/health')
  ➜  39▕         ->assertStatus(201) // RR1: deliberately wrong (scratch branch only)
     40▕         ->assertExactJson([
     41▕             'data' => [
     42▕                 'status' => 'ok',
     43▕                 'checks' => ['database' => 'ok', 'redis' => 'ok', 'storage' => 'ok'],
  Tests:    1 failed, 18 passed (108 assertions)
  Duration: 1.59s
```

### RR2 — failing step log excerpt (`contract` › "OpenAPI spec and generated client are up to date")

```text
Contract check FAILED: the committed spec or client is not what the code generates.
Run scripts/check-contract.sh locally and commit the result.
 web/src/api/generated/prodmee.ts | 3 +++
 1 file changed, 3 insertions(+)
diff --git a/web/src/api/generated/prodmee.ts b/web/src/api/generated/prodmee.ts
index c7bac25..ce3a59e 100644
--- a/web/src/api/generated/prodmee.ts
+++ b/web/src/api/generated/prodmee.ts
@@ -122,6 +122,9 @@ export const getV1HealthUrl = () => {
   return `/api/v1/health`
 }
+/**
+ * @summary Report whether the API's dependencies are reachable. (RR2, scratch only)
+ */
 export const v1Health = async (options?: RequestInit): Promise<v1HealthResponse> => {
   const res = await fetch(getV1HealthUrl(), {
     ...options,
##[error]Process completed with exit code 1.
```

### Scratch branch deleted (verbatim)

```text
$ git push origin --delete scratch/p0-02-ci-proof
To https://github.com/pedram-kh/prodmee-platform.git
 - [deleted]         scratch/p0-02-ci-proof
$ git branch -D scratch/p0-02-ci-proof
Deleted branch scratch/p0-02-ci-proof (was 993d3cc).
$ git ls-remote origin
7c5b055cbfbfc2eb7aceaee187e6d2797098625c	HEAD
7c5b055cbfbfc2eb7aceaee187e6d2797098625c	refs/heads/chunk/p0-01-repo-skeleton
7c5b055cbfbfc2eb7aceaee187e6d2797098625c	refs/heads/main
$ git branch --list
  chunk/p0-01-repo-skeleton
* chunk/p0-02-ci
  main
```

## BR4 — Node 22 (verbatim)

```text
$ node -v && npm ci   (scratch copy of web/, Node 22)
v22.23.4
npm error code EBADENGINE
npm error engine Unsupported engine
npm error engine Not compatible with your version of node/npm: prodmee-web@0.0.0
npm error notsup Not compatible with your version of node/npm: prodmee-web@0.0.0
npm error notsup Required: {"node":">=26"}
npm error notsup Actual:   {"npm":"10.9.9","node":"v22.23.4"}
npm error A complete log of this run can be found in: /Users/pedram/.npm/_logs/2026-11-11T23_31_01_852Z-debug-0.log
exit=1
```

## Raw log — BR1, BR2, BR3, BR5, BR6

```text
## BR1 — the bucket CORS rule lists a different origin
$ mut api/tests/Feature/StorageContractTest.php "'AllowedOrigins' => [\$origin]," "'AllowedOrigins' => ['http://localhost:9999'],"
mutated api/tests/Feature/StorageContractTest.php
exit=0

$ git diff --stat
 api/tests/Feature/StorageContractTest.php |  2 +-
 docs/reviews/P0-02-plan.md                | 30 ++++++++++++++-
 docs/tech-debt-closed.md                  | 37 +++++++++++++++++-
 docs/tech-debt.md                         | 62 ++++++++++++++++---------------
 4 files changed, 99 insertions(+), 32 deletions(-)
exit=0

$ cd api && vendor/bin/pest --colors=never --filter='allows the web origin' tests/Feature/StorageContractTest.php | sed 's/\[[0-9;]*m//g' | grep -v '^\s*$' | head -14
   FAIL  Tests\Feature\StorageContractTest
  ⨯ bucket CORS allows the web origin to upload from a browser           0.11s  
  ────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\StorageContractTest > bucket CORS allows the web or…   
  Failed asserting that false is true.
  at tests/Feature/StorageContractTest.php:123
    119▕     putWebOriginCorsRule();
    120▕ 
    121▕     $response = preflight(WEB_ORIGIN, 'contract-tests/preflight.txt');
    122▕ 
  ➜ 123▕     expect($response->successful())->toBeTrue()
    124▕         ->and($response->header('Access-Control-Allow-Origin'))->toBe(WEB_ORIGIN)
    125▕         ->and(strtoupper($response->header('Access-Control-Allow-Methods')))->toContain('PUT');
    126▕ });
exit=1

$ git checkout -- api/tests/Feature/StorageContractTest.php
exit=0

$ git diff --stat
 docs/reviews/P0-02-plan.md | 30 +++++++++++++++++++++-
 docs/tech-debt-closed.md   | 37 ++++++++++++++++++++++++++-
 docs/tech-debt.md          | 62 ++++++++++++++++++++++++----------------------
 3 files changed, 98 insertions(+), 31 deletions(-)
exit=0

$ cd api && vendor/bin/pest --colors=never tests/Feature/StorageContractTest.php | tail -3
  Tests:    3 passed (38 assertions)
  Duration: 0.13s

exit=0

## BR2 — the 503 branch becomes 500, spec not regenerated
$ mut api/app/Http/Controllers/V1/HealthController.php "return response()->json(['data' => \$result], 503);" "return response()->json(['data' => \$result], 500);"
mutated api/app/Http/Controllers/V1/HealthController.php
exit=0

$ git diff --stat
 api/app/Http/Controllers/V1/HealthController.php |  2 +-
 docs/reviews/P0-02-plan.md                       | 30 +++++++++++-
 docs/tech-debt-closed.md                         | 37 +++++++++++++-
 docs/tech-debt.md                                | 62 +++++++++++++-----------
 4 files changed, 99 insertions(+), 32 deletions(-)
exit=0

$ cd api && vendor/bin/pest --colors=never --filter='matches the code' tests/Feature/OpenApiTest.php | sed 's/\[[0-9;]*m//g' | grep -v '^\s*$' | head -16
   FAIL  Tests\Feature\OpenApiTest
  ⨯ the committed OpenAPI spec matches the code                          0.08s  
  ────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\OpenApiTest > the committed OpenAPI spec matches th…   
  Failed asserting that two arrays are identical.
                       0 => 'Health',
                   ],
                   'responses' => Array &8 [
  -                    503 => Array &9 [
  +                    500 => Array &9 [
                           'description' => '',
                           'content' => Array &10 [
                               'application/json' => Array &11 [
  at tests/Feature/OpenApiTest.php:35
     31▕ 
     32▕     $generated = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
exit=1

$ git checkout -- api/app/Http/Controllers/V1/HealthController.php
exit=0

$ git diff --stat
 docs/reviews/P0-02-plan.md | 30 +++++++++++++++++++++-
 docs/tech-debt-closed.md   | 37 ++++++++++++++++++++++++++-
 docs/tech-debt.md          | 62 ++++++++++++++++++++++++----------------------
 3 files changed, 98 insertions(+), 31 deletions(-)
exit=0

$ cd api && vendor/bin/pest --colors=never tests/Feature/OpenApiTest.php | tail -3
  Tests:    2 passed (19 assertions)
  Duration: 0.10s

exit=0

## BR3 — a new key in the health body, spec regenerated, client not
$ mut api/app/Http/Controllers/V1/HealthController.php "return response()->json(['data' => \$result]);" "return response()->json(['data' => \$result, 'version' => '0.1.0']);"
mutated api/app/Http/Controllers/V1/HealthController.php
exit=0

$ cd api && composer openapi --no-interaction | sed 's/\[[0-9;]*m//g' | grep -v '^\s*$'
OpenAPI document exported to openapi/openapi.json.
exit=0

$ git diff --stat
 api/app/Http/Controllers/V1/HealthController.php |  2 +-
 api/openapi/openapi.json                         |  7 ++-
 docs/reviews/P0-02-plan.md                       | 30 +++++++++++-
 docs/tech-debt-closed.md                         | 37 +++++++++++++-
 docs/tech-debt.md                                | 62 +++++++++++++-----------
 5 files changed, 105 insertions(+), 33 deletions(-)
exit=0

$ scripts/check-contract.sh 2>&1 | sed 's/\[[0-9;]*m//g' | grep -v '^\s*$' | grep -v -E '^(@@| [^+-])' | head -30
==> api: composer openapi (Scramble)
OpenAPI document exported to openapi/openapi.json.
==> web: npm run api:generate (Orval)
🍻 orval v8.47.0 - A swagger client generator for typescript
prodmee - 🎉 Prodmee API - Your OpenAPI spec has been converted into ready to use orval!
api:generate: src/api/generated/prodmee.ts is up to date with api/openapi/openapi.json.
Contract check FAILED: the committed spec or client is not what the code generates.
Run scripts/check-contract.sh locally and commit the result.
diff --git a/api/openapi/openapi.json b/api/openapi/openapi.json
index 4c41c2e..8027aec 100644
--- a/api/openapi/openapi.json
+++ b/api/openapi/openapi.json
+                                        },
+                                        "version": {
+                                            "type": "string",
+                                            "const": "0.1.0"
-                                        "data"
+                                        "data",
+                                        "version"
diff --git a/web/src/api/generated/prodmee.ts b/web/src/api/generated/prodmee.ts
index c7bac25..3d2ef54 100644
--- a/web/src/api/generated/prodmee.ts
+++ b/web/src/api/generated/prodmee.ts
+  version: '0.1.0'
exit=1

$ git checkout -- api/app/Http/Controllers/V1/HealthController.php api/openapi web/src/api/generated
exit=0

$ git diff --stat
 docs/reviews/P0-02-plan.md | 30 +++++++++++++++++++++-
 docs/tech-debt-closed.md   | 37 ++++++++++++++++++++++++++-
 docs/tech-debt.md          | 62 ++++++++++++++++++++++++----------------------
 3 files changed, 98 insertions(+), 31 deletions(-)
exit=0

$ scripts/check-contract.sh 2>&1 | sed 's/\[[0-9;]*m//g' | grep -v '^\s*$' | tail -1
Contract check passed: api/openapi and web/src/api/generated match the code.
exit=0

## BR5 — Scramble's documentation routes registered again
$ mut api/app/Providers/AppServiceProvider.php '            Scramble::ignoreDefaultRoutes();' '            // Scramble::ignoreDefaultRoutes();'
mutated api/app/Providers/AppServiceProvider.php
exit=0

$ git diff --stat
 api/app/Providers/AppServiceProvider.php |  2 +-
 docs/reviews/P0-02-plan.md               | 30 +++++++++++++++-
 docs/tech-debt-closed.md                 | 37 ++++++++++++++++++-
 docs/tech-debt.md                        | 62 +++++++++++++++++---------------
 4 files changed, 99 insertions(+), 32 deletions(-)
exit=0

$ cd api && vendor/bin/pest --colors=never tests/Feature/RoutesTest.php | sed 's/\[[0-9;]*m//g' | grep -v '^\s*$' | head -16
   FAIL  Tests\Feature\RoutesTest
  ⨯ only the health route is registered                                  0.05s  
  ────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\RoutesTest > only the health route is registered       
  Failed asserting that two arrays are identical.
   Array &0 [
       0 => 'api/v1/health',
  +    1 => 'docs/api',
  +    2 => 'docs/api.json',
   ]
  at tests/Feature/RoutesTest.php:31
     27▕                 ->map(fn (Route $route): string => $route->uri())
     28▕                 ->values()
     29▕                 ->all();
     30▕ 
  ➜  31▕             $this->assertSame(['api/v1/health'], $uris);
exit=1

$ git checkout -- api/app/Providers/AppServiceProvider.php
exit=0

$ git diff --stat
 docs/reviews/P0-02-plan.md | 30 +++++++++++++++++++++-
 docs/tech-debt-closed.md   | 37 ++++++++++++++++++++++++++-
 docs/tech-debt.md          | 62 ++++++++++++++++++++++++----------------------
 3 files changed, 98 insertions(+), 31 deletions(-)
exit=0

$ cd api && vendor/bin/pest --colors=never tests/Feature/RoutesTest.php | tail -3
  Tests:    1 passed (2 assertions)
  Duration: 0.07s

exit=0

## BR6 (extra) — Scramble dev tools follow APP_DEBUG again
$ mut api/config/scramble.php "        'enabled' => false," "        'enabled' => env('SCRAMBLE_DEV_TOOLS', env('APP_DEBUG', false)),"
mutated api/config/scramble.php
exit=0

$ git diff --stat
 api/config/scramble.php    |  2 +-
 docs/reviews/P0-02-plan.md | 30 +++++++++++++++++++++-
 docs/tech-debt-closed.md   | 37 ++++++++++++++++++++++++++-
 docs/tech-debt.md          | 62 ++++++++++++++++++++++++----------------------
 4 files changed, 99 insertions(+), 32 deletions(-)
exit=0

$ cd api && vendor/bin/pest --colors=never tests/Feature/RoutesTest.php | sed 's/\[[0-9;]*m//g' | grep -v '^\s*$' | head -16
   FAIL  Tests\Feature\RoutesTest
  ⨯ only the health route is registered                                  0.05s  
  ────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\RoutesTest > only the health route is registered       
  Failed asserting that two arrays are identical.
   Array &0 [
       0 => 'api/v1/health',
  +    1 => '_scramble/dev-tools/devtools.js',
   ]
  at tests/Feature/RoutesTest.php:31
     27▕                 ->map(fn (Route $route): string => $route->uri())
     28▕                 ->values()
     29▕                 ->all();
     30▕ 
  ➜  31▕             $this->assertSame(['api/v1/health'], $uris);
     32▕         } finally {
exit=1

$ git checkout -- api/config/scramble.php
exit=0

$ git diff --stat
 docs/reviews/P0-02-plan.md | 30 +++++++++++++++++++++-
 docs/tech-debt-closed.md   | 37 ++++++++++++++++++++++++++-
 docs/tech-debt.md          | 62 ++++++++++++++++++++++++----------------------
 3 files changed, 98 insertions(+), 31 deletions(-)
exit=0

$ cd api && vendor/bin/pest --colors=never tests/Feature/RoutesTest.php | tail -3
  Tests:    1 passed (2 assertions)
  Duration: 0.06s

exit=0
```
