# P0-03 break-reverts

Status: Complete (local BR1–BR9; CI RR0 green, RR1 image red) · 2026-11-12 · Author: Claude
Code · Branch `chunk/p0-03-image` (feature tree staged, committed afterwards, unchanged since the run)

Method (STANDARDS §4.1): each mutation replaces one exact string (the helper asserts it occurs exactly
once), the target check runs, the file is restored with `git checkout --`, and the clean diff is
shown. `pipefail` is on. Image break-reverts rebuild a `prodmee-api:br` image from the mutated tree
and run `scripts/smoke-image.sh` against it. After the last one, the clean tree is rebuilt and the
smoke test passes again (last lines of the log).

## Summary — local

| # | Claim protected | Mutation | Expected failure | Result |
|---|---|---|---|---|
| BR1 | No dev package can reach the image | `--no-dev` removed from `composer install` and `dump-autoload` | the build fails at the dev-package guard | **Failed as expected**: "Dev packages in the production image: brianium/paratest, …, dedoc/scramble, …" |
| BR5 | The P0-02 defect cannot return | Scramble's `OpenApiVersion` enum back in `config/scramble.php` | the build fails while booting the app without dev packages | **Failed as expected**: `Class "Dedoc\Scramble\OpenApiVersion" not found` |
| BR2 | A missing required setting stops the container | the entrypoint's required-settings `refuse` removed | smoke check 1 | **Failed as expected** (2nd attempt): "the container started instead of refusing" |
| BR9 (C2) | Debug cannot be on in production | the `APP_DEBUG` production guard removed | smoke check 1b | **Failed as expected**: "the container started instead of refusing" |
| BR3 | Health reports a down service | `RedisCheck` returns `true` from its `catch` | smoke check 4 | **Failed as expected**: "expected 503, got 200" |
| BR4 | No version banner | `expose_php = On` | smoke check 3 | **Failed as expected**: "X-Powered-By header present" |
| BR6 | Liveness touches no dependency | `/live` runs the database check | `live does not touch the database, redis or storage` | **Failed as expected**: "received 503" |
| BR7 | A silent database host does not hang health | `PDO::ATTR_TIMEOUT` removed | the database timeout test | **Failed as expected**: took **30.08 s** (PHP's default) against the 5 s limit |
| BR8 | A broken web build fails | a TypeScript error in `src/router/index.ts` | `scripts/smoke-web.sh` | **Failed as expected**: `error TS2322`, then "FAIL npm run build" |

## Honest note — BR2's first attempt hung

Kept in the log. The first BR2 run exposed two defects in the work itself, both fixed before the
recorded runs:

1. **Smoke checks 1 and 1b blocked forever when the container did not refuse.** They ran the web role
   in the foreground, and a container that starts never returns. They now run detached and fail if
   the container is still running after 20 s.
2. **The image inherited the base's `HEALTHCHECK`.** It polls Caddy's admin port, which our Caddyfile
   turns off, so the container showed `(unhealthy)`. On ECS this could have marked healthy tasks
   unhealthy. The Dockerfile now has `HEALTHCHECK NONE`, and smoke check 6 asserts it.

## Summary — CI (P6, after workflow clearance)

The workflow was cleared with one change (W1: `.env.example` and `docker/` kept out of `/app`, with a
new smoke check), committed as `b17d4e1`. The scratch branch `scratch/p0-03-image-proof` was then
pushed twice; the second push waited for the first run to finish.

| # | Push | Expected | Run | api | web | contract | image | Run URL |
|---|---|---|---|---|---|---|---|---|
| RR0 | Scratch branch = chunk tip `b17d4e1` (after W1), unchanged | all four jobs green | success | success (68 s) | success (38 s) | success (67 s) | success (169 s) | https://github.com/pedram-kh/prodmee-platform/actions/runs/43134410726 |
| RR1 | `0d79adc`: `--no-dev` removed from `composer install` and `dump-autoload` (BR1's mutation) | `image` red at the dev-package guard | failure | success (63 s) | success (40 s) | success (35 s) | failure (67 s): failed step "Build the API image (not pushed)" | https://github.com/pedram-kh/prodmee-platform/actions/runs/43134797316 |

Durations are each job's `completedAt − startedAt`.

**Layer cache.**
- RR0 was the first build on the repository. It imported an empty cache, built cold (step "Build the
  API image" 95 s), and exported its layers ("exporting to GitHub Actions Cache").
- RR1 imported that cache. The layers before the mutated line (`WORKDIR`, `COPY composer.json
  composer.lock`) were `CACHED`. The mutated `composer install` line invalidates everything after it,
  as intended, and the build failed at the guard after 19 s.
- RR1 therefore shows the cache is used, but not a fully warm build of unchanged code. That will show
  on the chunk branch's own push.

**`HealthTimeoutTest` on the runner (C4):** database **3.04 s**, Redis **2.02 s**, both passing under
the 5 s limit. Locally: 3.12 s and 2.03 s. Same behaviour, not flaky:

```text
   PASS  Tests\Feature\HealthTimeoutTest
  ✓ health reports the database as failing within the connect timeout w… 3.04s  
  ✓ health reports redis as failing within the connect timeout when the… 2.02s  
  Tests:    24 passed (125 assertions)
```

### RR0 — `image` job: cache, guard and smoke output (excerpt, verbatim)

On the runner, smoke check 4 logged "Connection refused" (Linux), where the Mac logged "Network is
unreachable". The check only requires `failing`, the 503 and the log line.

```text
#13 importing cache manifest from gha:6818233322228645608
#21 0.062 Dev-package guard: 133 packages, none dev-only.
#31 exporting to GitHub Actions Cache
== Image: prodmee-api:ci
PASS  1. missing APP_KEY refused (exit 64): prodmee-entrypoint: refusing to start: required settings missing: APP_KEY
PASS  1b. APP_DEBUG=true with APP_ENV=production refused (exit 64): prodmee-entrypoint: refusing to start: APP_DEBUG must be false when APP_ENV=production
PASS  2. migrate:  INFO Preparing database. Creating migration table ....................................... 5.97ms DONE INFO Nothing to migrate. 
PASS  3. GET /api/v1/live -> 200 {"data":{"status":"ok"}}
PASS  3. GET /api/v1/health -> HTTP/1.1 200 OK {"data":{"status":"ok","checks":{"database":"ok","redis":"ok","storage":"ok"}}}
PASS  3. no X-Powered-By and no Server header
PASS  4. GET /api/v1/health with Redis down -> 503 {"data":{"status":"failing","checks":{"database":"ok","redis":"failing","storage":"ok"}}}
PASS  4. no host, password or exception message in the response
PASS  4. GET /api/v1/live with Redis down -> 200
PASS  4. docker logs: [2026-11-12 01:27:48] production.WARNING: Health check failed {"check":"redis","exception":"RedisException","message":"Connection refused"} 
PASS  5. worker running after 5 s
PASS  6. runs as uid 10001
PASS  6. no HEALTHCHECK in the image ({"Test":["NONE"]})
PASS  6. no dev packages in vendor/
PASS  6. no .env, .env.example or docker/ build folder in /app
PASS  6. no log files inside the container (LOG_CHANNEL=stderr)
== Image smoke test passed.
== npm run build
PASS  build: 5 files in dist/
PASS  GET / -> 200, contains <div id="app">
PASS  GET /assets/index-CFXXfKxS.js -> 200
PASS  GET /some/deep/link -> 200 index.html (SPA fallback)
== Web smoke test passed.
```

### RR1 — failing step excerpt (`image` › "Build the API image (not pushed)")

```text
#13 importing cache manifest from gha:8788801504859230236
#14 CACHED
#15 CACHED
#20 [vendor 8/8] RUN php -r '$i = require "vendor/composer/installed.php";         $dev = array_keys(array_filter($i["versions"], fn ($p) => $p["dev_requirement"] ?? false));         if (($i["root"]["dev"] ?? true) || $dev !== []) {             fwrite(STDERR, "Dev packages in the production image: ".implode(", ", $dev ?: ["(root installed with dev)"])."\n");             exit(1);         }         …
#20 0.050 Dev packages in the production image: brianium/paratest, composer/pcre, composer/xdebug-handler, cordoval/hamcrest-php, davedevelopment/hamcrest-php, dedoc/scramble, doctrine/deprecations, fakerphp/faker, fidry/cpu-core-counter, filp/whoops, hamcrest/hamcrest-php, iamcal/sql-parser, jean85/pretty-package-versions, kodova/hamcrest-php, larastan/larastan, laravel/pail, laravel/pint, mocker…
#20 ERROR: process "/bin/sh -c php -r '$i = require \"vendor/composer/installed.php\";         $dev = array_keys(array_filter($i[\"versions\"], fn ($p) => $p[\"dev_requirement\"] ?? false));         if (($i[\"root\"][\"dev\"] ?? true) || $dev !== []) {             fwrite(STDERR, \"Dev packages in the production image: \".implode(\", \", $dev ?: [\"(root installed with dev)\"]).\"\\n\");           …
```

### Scratch branch deleted (verbatim)

```text
$ git push origin --delete scratch/p0-03-image-proof
To https://github.com/pedram-kh/prodmee-platform.git
 - [deleted]         scratch/p0-03-image-proof
$ git branch -D scratch/p0-03-image-proof
Deleted branch scratch/p0-03-image-proof (was 0d79adc).
$ git ls-remote origin
d44ede5519fc9f884341bf223e49b2785c82d6e2	HEAD
7c5b055cbfbfc2eb7aceaee187e6d2797098625c	refs/heads/chunk/p0-01-repo-skeleton
d44ede5519fc9f884341bf223e49b2785c82d6e2	refs/heads/chunk/p0-02-ci
d44ede5519fc9f884341bf223e49b2785c82d6e2	refs/heads/main
$ git branch --list
  chunk/p0-01-repo-skeleton
  chunk/p0-02-ci
* chunk/p0-03-image
  main
```

## Raw log

```text
## BR1 — the image built with dev packages
$ mut api/Dockerfile 'RUN composer install --no-dev --no-scripts' 'RUN composer install --no-scripts'
mutated api/Dockerfile
exit=0

$ mut api/Dockerfile 'RUN composer dump-autoload --optimize --classmap-authoritative --no-dev --no-interaction' 'RUN composer dump-autoload --optimize --classmap-authoritative --no-interaction'
mutated api/Dockerfile
exit=0

$ git diff --stat -- api web scripts .github
 api/Dockerfile | 4 ++--
 1 file changed, 2 insertions(+), 2 deletions(-)
exit=0

$ docker build --progress=plain -t prodmee-api:br api/ > /tmp/br-build.log 2>&1; rc=$?; grep -E 'Dev packages in|Dev-package guard|Class "|ERROR: failed|did not complete' /tmp/br-build.log | sed 's/\[[0-9;]*m//g' | cut -c1-220 | head -6; exit $rc
#15 [vendor 7/7] RUN php -r '$i = require "vendor/composer/installed.php";         $dev = array_keys(array_filter($i["versions"], fn ($p) => $p["dev_requirement"] ?? false));         if (($i["root"]["dev"] ?? true) || $d
#15 0.068 Dev packages in the production image: brianium/paratest, composer/pcre, composer/xdebug-handler, cordoval/hamcrest-php, davedevelopment/hamcrest-php, dedoc/scramble, doctrine/deprecations, fakerphp/faker, fidry
#15 ERROR: process "/bin/sh -c php -r '$i = require \"vendor/composer/installed.php\";         $dev = array_keys(array_filter($i[\"versions\"], fn ($p) => $p[\"dev_requirement\"] ?? false));         if (($i[\"root\"][\"d
 > [vendor 7/7] RUN php -r '$i = require "vendor/composer/installed.php";         $dev = array_keys(array_filter($i["versions"], fn ($p) => $p["dev_requirement"] ?? false));         if (($i["root"]["dev"] ?? true) || $de
0.068 Dev packages in the production image: brianium/paratest, composer/pcre, composer/xdebug-handler, cordoval/hamcrest-php, davedevelopment/hamcrest-php, dedoc/scramble, doctrine/deprecations, fakerphp/faker, fidry/cpu
  30 |     # Dev-package guard: the image must never contain require-dev packages (Pest, Larastan, Scramble…).
exit=1

$ git checkout -- api/Dockerfile
exit=0

$ git diff --stat -- api web scripts .github
exit=0

## BR5 — Scramble's enum back in config/scramble.php (the P0-02 defect)
$ mut api/config/scramble.php "    'info' => [" "    'openapi_version' => \Dedoc\Scramble\OpenApiVersion::V3_1,

    'info' => ["
mutated api/config/scramble.php
exit=0

$ git diff --stat -- api web scripts .github
 api/config/scramble.php | 2 ++
 1 file changed, 2 insertions(+)
exit=0

$ docker build --progress=plain -t prodmee-api:br api/ > /tmp/br-build.log 2>&1; rc=$?; grep -E 'Dev packages in|Dev-package guard|Class "|ERROR: failed|did not complete' /tmp/br-build.log | sed 's/\[[0-9;]*m//g' | cut -c1-220 | head -6; exit $rc
#14 0.557   Class "Dedoc\Scramble\OpenApiVersion" not found  
#14 ERROR: process "/bin/sh -c composer dump-autoload --optimize --classmap-authoritative --no-dev --no-interaction" did not complete successfully: exit code: 1
0.557   Class "Dedoc\Scramble\OpenApiVersion" not found  
  30 |     # Dev-package guard: the image must never contain require-dev packages (Pest, Larastan, Scramble…).
ERROR: failed to build: failed to solve: process "/bin/sh -c composer dump-autoload --optimize --classmap-authoritative --no-dev --no-interaction" did not complete successfully: exit code: 1
exit=1

$ git checkout -- api/config/scramble.php
exit=0

$ git diff --stat -- api web scripts .github
exit=0

$ docker build -q -t prodmee-api:local api/ && echo 'clean tree builds'
sha256:98927456b23e78e63a2589320ed8702442fcd8dbe674c65a887eea39b038e96a
clean tree builds
exit=0

## BR2 — first attempt (hung; kept as a note)
The first run of BR2 used a smoke script whose check 1 ran `docker run --rm … web` in the foreground.
With the required-settings check removed, the container started the web server instead of refusing,
so the script never returned (stopped by hand after 10 minutes; container removed; mutation reverted,
`git diff --stat` empty). That exposed two defects, both fixed before the runs below:
(1) the refusal checks now run detached and fail if the container is still running after 20 s;
(2) the container showed `(unhealthy)`: the FrankenPHP base declares `HEALTHCHECK curl
http://localhost:2019/metrics` (Caddy admin, which our Caddyfile turns off). The Dockerfile now has
`HEALTHCHECK NONE` and smoke check 6 asserts it.

## BR2 — the entrypoint's required-settings check removed
$ mut api/docker/entrypoint.sh '        refuse "required settings missing:$missing"' '        : # BR2: check removed'
mutated api/docker/entrypoint.sh
exit=0

$ git diff --stat -- api web scripts .github
 api/docker/entrypoint.sh | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ docker build -q -t prodmee-api:br api/ >/dev/null && scripts/smoke-image.sh prodmee-api:br 2>&1
== Image: prodmee-api:br
FAIL  1. missing APP_KEY: the container started instead of refusing: {"level":"info","ts":1794445386.4895282,"logger":"http.log","msg":"server running","name":"srv0","protocols":["h1","h2","h3"]}
{"level":"info","ts":1794445386.4899652,"msg":"autosaved config (load with --resume flag)","file":"/config/caddy/autosave.json"}
{"level":"info","ts":1794445386.4899707,"msg":"serving initial configuration"}
{"level":"info","ts":1794445386.4914172,"logger":"tls","msg":"cleaning storage unit","storage":"FileStorage:/data/caddy"}
{"level":"info","ts":1794445386.4918177,"logger":"tls","msg":"finished cleaning storage units"}
exit=1

$ git checkout -- api/docker/entrypoint.sh
exit=0

$ git diff --stat -- api web scripts .github
exit=0

## BR9 (C2) — the APP_DEBUG-in-production guard removed
$ mut api/docker/entrypoint.sh '                refuse "APP_DEBUG must be false when APP_ENV=production"' '                : # BR9: guard removed'
mutated api/docker/entrypoint.sh
exit=0

$ git diff --stat -- api web scripts .github
 api/docker/entrypoint.sh | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ docker build -q -t prodmee-api:br api/ >/dev/null && scripts/smoke-image.sh prodmee-api:br 2>&1
== Image: prodmee-api:br
PASS  1. missing APP_KEY refused (exit 64): prodmee-entrypoint: refusing to start: required settings missing: APP_KEY
FAIL  1b. APP_DEBUG=true with APP_ENV=production: the container started instead of refusing: {"level":"info","ts":1794445412.4271553,"logger":"http.log","msg":"server running","name":"srv0","protocols":["h1","h2","h3"]}
{"level":"info","ts":1794445412.4278507,"msg":"autosaved config (load with --resume flag)","file":"/config/caddy/autosave.json"}
{"level":"info","ts":1794445412.4278576,"msg":"serving initial configuration"}
{"level":"info","ts":1794445412.4291983,"logger":"tls","msg":"cleaning storage unit","storage":"FileStorage:/data/caddy"}
{"level":"info","ts":1794445412.429609,"logger":"tls","msg":"finished cleaning storage units"}
exit=1

$ git checkout -- api/docker/entrypoint.sh
exit=0

$ git diff --stat -- api web scripts .github
exit=0

## BR3 — RedisCheck reports ok whatever happens
$ mut api/app/Support/Health/RedisCheck.php "            Log::warning('Health check failed', ['check' => \$this->name(), 'exception' => \$e::class, 'message' => \$e->getMessage()]);

            return false;" '            return true;'
mutated api/app/Support/Health/RedisCheck.php
exit=0

$ git diff --stat -- api web scripts .github
 api/app/Support/Health/RedisCheck.php | 4 +---
 1 file changed, 1 insertion(+), 3 deletions(-)
exit=0

$ docker build -q -t prodmee-api:br api/ >/dev/null && scripts/smoke-image.sh prodmee-api:br 2>&1
== Image: prodmee-api:br
PASS  1. missing APP_KEY refused (exit 64): prodmee-entrypoint: refusing to start: required settings missing: APP_KEY
PASS  1b. APP_DEBUG=true with APP_ENV=production refused (exit 64): prodmee-entrypoint: refusing to start: APP_DEBUG must be false when APP_ENV=production
PASS  2. migrate:  INFO Nothing to migrate. 
PASS  3. GET /api/v1/live -> 200 {"data":{"status":"ok"}}
PASS  3. GET /api/v1/health -> HTTP/1.1 200 OK {"data":{"status":"ok","checks":{"database":"ok","redis":"ok","storage":"ok"}}}
PASS  3. no X-Powered-By and no Server header
FAIL  4. /api/v1/health with Redis down: expected 503, got 200 {"data":{"status":"ok","checks":{"database":"ok","redis":"ok","storage":"ok"}}}
exit=1

$ git checkout -- api/app/Support/Health/RedisCheck.php
exit=0

$ git diff --stat -- api web scripts .github
exit=0

## BR4 — expose_php = On
$ mut api/docker/php.ini 'expose_php = Off' 'expose_php = On'
mutated api/docker/php.ini
exit=0

$ git diff --stat -- api web scripts .github
 api/docker/php.ini | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ docker build -q -t prodmee-api:br api/ >/dev/null && scripts/smoke-image.sh prodmee-api:br 2>&1
== Image: prodmee-api:br
PASS  1. missing APP_KEY refused (exit 64): prodmee-entrypoint: refusing to start: required settings missing: APP_KEY
PASS  1b. APP_DEBUG=true with APP_ENV=production refused (exit 64): prodmee-entrypoint: refusing to start: APP_DEBUG must be false when APP_ENV=production
PASS  2. migrate:  INFO Nothing to migrate. 
PASS  3. GET /api/v1/live -> 200 {"data":{"status":"ok"}}
PASS  3. GET /api/v1/health -> HTTP/1.1 200 OK {"data":{"status":"ok","checks":{"database":"ok","redis":"ok","storage":"ok"}}}
FAIL  3. X-Powered-By header present
exit=1

$ git checkout -- api/docker/php.ini
exit=0

$ git diff --stat -- api web scripts .github
exit=0

$ docker build -q -t prodmee-api:local api/ >/dev/null && scripts/smoke-image.sh prodmee-api:local 2>&1 | tail -1
== Image smoke test passed.
exit=0

## BR6 — /api/v1/live calls the database check
$ mut api/app/Http/Controllers/V1/LiveController.php "    public function __invoke(): JsonResponse
    {
        return response()->json(['data' => ['status' => 'ok']]);" "    public function __invoke(\App\Support\Health\DatabaseCheck \$db): JsonResponse
    {
        return response()->json(['data' => ['status' => 'ok']], \$db->passes() ? 200 : 503);"
mutated api/app/Http/Controllers/V1/LiveController.php
exit=0

$ git diff --stat -- api web scripts .github
 api/app/Http/Controllers/V1/LiveController.php | 4 ++--
 1 file changed, 2 insertions(+), 2 deletions(-)
exit=0

$ cd api && vendor/bin/pest --colors=never tests/Feature/LiveTest.php | sed 's/\[[0-9;]*m//g' | grep -v '^\s*$' | head -14
   FAIL  Tests\Feature\LiveTest
  ✓ live answers 200 with status ok                                      0.12s  
  ⨯ live does not touch the database, redis or storage                   0.02s  
  ────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\LiveTest > live does not touch the database, redis…    
  Expected response status code [200] but received 503.
Failed asserting that 503 is identical to 200.
The following exception occurred during the last request:
Illuminate\Database\QueryException
----------------------------------------------------------------------------------
Illuminate\Database\QueryException
  at tests/Feature/LiveTest.php:32
     28▕     Redis::purge('default');
     29▕     Storage::forgetDisk('s3');
exit=1

$ git checkout -- api/app/Http/Controllers/V1/LiveController.php
exit=0

$ git diff --stat -- api web scripts .github
exit=0

$ cd api && vendor/bin/pest --colors=never tests/Feature/LiveTest.php | tail -3
  Tests:    2 passed (5 assertions)
  Duration: 0.14s

exit=0

## BR7 — the database connect timeout removed
$ mut api/config/database.php "                PDO::ATTR_TIMEOUT => (int) env('DB_CONNECT_TIMEOUT', 3),
" ''
mutated api/config/database.php
exit=0

$ git diff --stat -- api web scripts .github
 api/config/database.php | 1 -
 1 file changed, 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never --filter='database as failing within' tests/Feature/HealthTimeoutTest.php | sed 's/\[[0-9;]*m//g' | grep -v '^\s*$' | head -14
   FAIL  Tests\Feature\HealthTimeoutTest
  ⨯ health reports the database as failing within the connect timeout…  30.13s  
  ────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\HealthTimeoutTest > health reports the database as…    
  Failed asserting that 30.081562042236328 is less than 5.0.
  at tests/Feature/HealthTimeoutTest.php:27
     23▕     $response = getJson('/api/v1/health');
     24▕     $elapsed = microtime(true) - $started;
     25▕ 
     26▕     $response->assertStatus(503)->assertJsonPath('data.checks.database', 'failing');
  ➜  27▕     expect($elapsed)->toBeLessThan(MAX_SECONDS);
     28▕ });
     29▕ 
     30▕ test('health reports redis as failing within the connect timeout when the host does not answer', function () {
exit=1

$ git checkout -- api/config/database.php
exit=0

$ git diff --stat -- api web scripts .github
exit=0

$ cd api && vendor/bin/pest --colors=never tests/Feature/HealthTimeoutTest.php | tail -3
  Tests:    2 passed (6 assertions)
  Duration: 5.17s

exit=0

## BR8 — a TypeScript error in the web app
$ mut web/src/router/index.ts "      name: 'health'," "      name: 'health' as number,"
mutated web/src/router/index.ts
exit=0

$ git diff --stat -- api web scripts .github
 web/src/router/index.ts | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ scripts/smoke-web.sh 2>&1 | sed 's/\[[0-9;]*m//g' | grep -v '^\s*$' | grep -E 'error|FAIL|PASS|passed' | head -8
src/router/index.ts(8,7): error TS2322: Type 'number' is not assignable to type 'RouteRecordNameGeneric'.
src/router/index.ts(8,13): error TS2352: Conversion of type 'string' to type 'number' may be a mistake because neither type sufficiently overlaps with the other. If this was intentional, convert the expression to 'unknown' first.
FAIL  npm run build
exit=1

$ git checkout -- web/src/router/index.ts
exit=0

$ git diff --stat -- api web scripts .github
exit=0

$ scripts/smoke-web.sh 2>&1 | tail -1
== Web smoke test passed.
exit=0
```
