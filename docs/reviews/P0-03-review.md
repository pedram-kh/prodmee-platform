# P0-03 Production image, smoke-tested in CI — review

Status: **Cleared** (2026-11-12; walk: `P0-03-walk.md`, no walk ruled) · Branch: `chunk/p0-03-image` · Commits:
`32336e0` (feature), `327e687` (docs draft), `b17d4e1` (workflow review fix W1), and the closing docs
commit · CI: proven on a deleted scratch branch (RR0 all green https://github.com/pedram-kh/prodmee-platform/actions/runs/43134410726; RR1 `image` red https://github.com/pedram-kh/prodmee-platform/actions/runs/43134797316). **Chunk
branch CI: green on api, web, contract and image at `774cb0f`**: https://github.com/pedram-kh/prodmee-platform/actions/runs/43135985860 · Pushed after clearance
(`chunk/p0-03-image`, then `main` by fast-forward after a green run at that exact commit, TD-008)

PROD-DATA RISK: NONE — no environment exists or is created; images are built and discarded; locally,
only the empty Compose stack was used.

## Where to look

| What | Where |
|---|---|
| The Dockerfile | `api/Dockerfile` (with `api/.dockerignore`) |
| The entrypoint | `api/docker/entrypoint.sh` (installed as `/usr/local/bin/prodmee-entrypoint`) |
| PHP and web server settings | `api/docker/php.ini`, `api/docker/Caddyfile` |
| Image smoke script | `scripts/smoke-image.sh` |
| Web smoke script | `scripts/smoke-web.sh` |
| The `ci.yml` change | `.github/workflows/ci.yml`, the new job `image` (end of the file) |
| Local gate board | "Gate board" below |
| C5 lookups (digests, action SHAs) | "C5 — lookups" below |
| Break-reverts | `docs/reviews/P0-03-break-reverts.md` |

## What was built (S1–S6)

- **S1:**
  - `config/scramble.php` no longer references `Dedoc\Scramble\OpenApiVersion`. The spec is
    unchanged.
  - A `composer install --no-dev` copy boots (`php artisan about` exits 0).
  - The image build re-proves this on every run: `dump-autoload` boots the app (BR5).
- **S2:**
  - Database connect timeout through `PDO::ATTR_TIMEOUT` (env `DB_CONNECT_TIMEOUT`, default 3 s).
    Laravel's Postgres DSN has no `connect_timeout` option; `pdo_pgsql` maps `ATTR_TIMEOUT` to
    libpq's.
  - Redis `timeout` and `read_timeout` (env `REDIS_TIMEOUT`/`REDIS_READ_TIMEOUT`, default 2 s).
  - `expose_php = Off` and `header -Server` (image).
  - `HealthTimeoutTest`: database 3.12 s, Redis 2.03 s locally, against a 5 s limit. Without the
    timeout: 30.08 s (BR7).
- **S3:**
  - `GET /api/v1/live` → `200 {"data":{"status":"ok"}}`, with no dependency touched.
  - `LiveTest`; `RoutesTest` now expects `api/v1/health` and `api/v1/live`.
  - `OpenApiTest` asserts `/live` (`status` const `ok`).
  - Spec and client regenerated. TD-003 closed.
- **S4:**
  - `api/Dockerfile`, multi-stage, pinned by digest:
    1. `vendor` (`composer:2.11.2`): no-dev install, then the **dev-package guard**.
    2. `runtime` (`dunglas/frankenphp:1.13.5-php8.4.27-trixie`):
       - extensions `pdo_pgsql redis opcache intl pcntl`; user `app` uid 10001;
       - app files owned by root, only `storage/` and `bootstrap/cache/` writable;
       - `composer check-platform-reqs --no-dev`, with composer mounted, not left in the image;
       - `HEALTHCHECK NONE`; `ENTRYPOINT prodmee-entrypoint`, `CMD web`.
  - Image defaults: `APP_ENV=production`, `APP_DEBUG=false`, `LOG_CHANNEL=stderr` (C1),
    `LOG_LEVEL=info`.
  - Entrypoint roles: `web`, `worker`, `migrate`, `artisan`. It refuses (exit 64) on missing
    settings, and on debug in production (C2). It never migrates on its own.
- **S5:** `scripts/smoke-image.sh` (checks 1, 1b and 2–6) and `scripts/smoke-web.sh` (build, page,
  asset, SPA fallback). Both pass locally.
- **S6:** CI job `image`:
  - The same three service containers as `api`.
  - Buildx with the GitHub Actions layer cache (`type=gha`), `load: true`, `push: false`, then both
    smoke scripts.
  - actionlint and shellcheck are clean.

## Decisions and conditions

| # | How it was met |
|---|---|
| D1 | All work on `chunk/p0-03-image`. Nothing pushed |
| D2 | Multi-stage; no dev packages (guard, plus smoke check 6); non-root uid 10001; no `.env` or secrets (the `.dockerignore` excludes `.env*`; settings only from the environment, smoke check 1); bases pinned by digest; one image for web and worker (P1 = A) |
| D3 | `npm run build`, served by `vite preview` for the smoke test only (P2 = A) |
| D4 | Job `image`: build (not pushed), `migrate` as an explicit step (check 2), `/api/v1/health` 200 with all ok (check 3), `npm run build` fails on errors (BR8) |
| D5 | `/api/v1/live` (P3 = A). Route test and spec updated. TD-003 closed |
| D6 | Database and Redis connect timeouts; no `X-Powered-By` (and no `Server`). The rate limit stays open (TD-004, re-triggered in S7) |
| D7 | S7 done (below). `ACTIVE-PHASE.md` stays Phase 0 until this chunk lands |
| D8 | No Terraform, AWS, registry, deploy, feature or table |
| C1 | `LOG_CHANNEL=stderr` by default. Check 4 finds `production.WARNING: Health check failed {"check":"redis",…}` in `docker logs`, and no host, password, key or exception text in the response. Check 6: no log files in `storage/logs` |
| C2 | Entrypoint exit 64 on `APP_ENV=production` with debug on (`true`, `1`, `yes`, `on`). Check 1b and BR9 |
| C3 | TD-009 (image vulnerability scan) and TD-010 (trusted proxies) added, triggered by the Staging chunk |
| C4 | Stable locally (3.12 s, 2.03 s) and on GitHub's runner in RR0 (3.04 s, 2.02 s). Same behaviour, not flaky |
| C5 | Below, verbatim |
| C6 | "Honest limits", item 1 |
| C7 | Rulings appended to `P0-03-plan.md` |

## C5 — lookups (verbatim, build day)

```text
$ date -u +%FT%TZ
2026-11-12T00:46:46Z
$ curl -s https://hub.docker.com/v2/repositories/dunglas/frankenphp/tags/1.13.5-php8.4.27-trixie | jq .digest
"sha256:08af88488ce218936d530b80f6f55dc2afe4d0d91f13f9e6ae350a9e7752128e"
$ curl -s https://hub.docker.com/v2/repositories/library/composer/tags/2.11.2 | jq .digest
"sha256:5bcb28b8d0edc4091125f8218f9d088f998bdfc843f8fbb9a4beb4dcd8625684"
$ docker buildx imagetools inspect dunglas/frankenphp:1.13.5-php8.4.27-trixie --format '{{json .Manifest.Digest}}'
"sha256:08af88488ce218936d530b80f6f55dc2afe4d0d91f13f9e6ae350a9e7752128e"$ docker buildx imagetools inspect composer:2.11.2 --format '{{json .Manifest.Digest}}'
"sha256:5bcb28b8d0edc4091125f8218f9d088f998bdfc843f8fbb9a4beb4dcd8625684"$ gh api repos/docker/setup-buildx-action/releases/latest --jq .tag_name
v4.4.1
$ gh api repos/docker/setup-buildx-action/git/ref/tags/v4.4.1 --jq '.object.type + " " + .object.sha'
commit f87e5991a6d7451dcb8d9637bfbc97413f497069
$ gh api repos/docker/setup-buildx-action/commits/v4.4.1 --jq .sha
f87e5991a6d7451dcb8d9637bfbc97413f497069
$ gh api repos/docker/build-push-action/releases/latest --jq .tag_name
v7.4.0
$ gh api repos/docker/build-push-action/git/ref/tags/v7.4.0 --jq '.object.type + " " + .object.sha'
commit c3c9e263c25d99ce0380d002d59b67737d91b0dc
$ gh api repos/docker/build-push-action/commits/v7.4.0 --jq .sha
c3c9e263c25d99ce0380d002d59b67737d91b0dc
```

## Evidence (verbatim)

S1, a no-dev install boots:

```text
$ composer install --no-dev --no-interaction --quiet && php artisan about --only=environment

  Environment ................................................................  
  Application Name ................................................... Laravel  
  Laravel Version .................................................... 13.42.0  
  PHP Version ......................................................... 8.4.27  
  Composer Version .................................................... 2.11.1  
  Environment ..................................................... production  
  Debug Mode ............................................................. OFF  
exit=0
ls: vendor/dedoc: No such file or directory
```

S4, cold build (`--no-cache`, base images already pulled) on the Mac (arm64):

```text
$ time docker build --no-cache --progress=plain -t prodmee-api:local api/
#19 DONE 0.0s
#20 DONE 0.0s
#21 DONE 1.3s
#22 DONE 0.1s
#23 [runtime 9/9] RUN --mount=type=bind,from=vendor,source=/usr/bin/composer,target=/usr/local/bin/composer     composer check-platform-reqs --no-dev --no-interaction
#23 0.120 composer-runtime-api 2.2.2      success                                       
#23 0.120 ext-ctype            *          success provided by symfony/polyfill-ctype    
#23 0.120 ext-dom              20031129   success                                       
#23 0.120 ext-fileinfo         8.4.27     success                                       
#23 0.120 ext-filter           8.4.27     success                                       
#23 0.120 ext-hash             8.4.27     success                                       
#23 0.120 ext-iconv            8.4.27     success                                       
#23 0.120 ext-json             8.4.27     success                                       
#23 0.120 ext-libxml           8.4.27     success                                       
#23 0.120 ext-mbstring         *          success provided by symfony/polyfill-mbstring 
#23 0.120 ext-openssl          8.4.27     success                                       
#23 0.120 ext-pcre             8.4.27     success                                       
#23 0.120 ext-session          8.4.27     success                                       
#23 0.120 ext-simplexml        8.4.27     success                                       
#23 0.120 ext-tokenizer        8.4.27     success                                       
#23 0.120 php                  8.4.27     success                                       
#23 DONE 0.1s
#24 naming to docker.io/library/prodmee-api:local done
#24 DONE 2.7s
docker build --no-cache --progress=plain -t prodmee-api:local api/  0.18s user 0.22s system 1% cpu 24.762 total
```

S5, image smoke test (final version):

```text
$ scripts/smoke-image.sh prodmee-api:local
== Image: prodmee-api:local
PASS  1. missing APP_KEY refused (exit 64): prodmee-entrypoint: refusing to start: required settings missing: APP_KEY
PASS  1b. APP_DEBUG=true with APP_ENV=production refused (exit 64): prodmee-entrypoint: refusing to start: APP_DEBUG must be false when APP_ENV=production
PASS  2. migrate:  INFO Nothing to migrate. 
PASS  3. GET /api/v1/live -> 200 {"data":{"status":"ok"}}
PASS  3. GET /api/v1/health -> HTTP/1.1 200 OK {"data":{"status":"ok","checks":{"database":"ok","redis":"ok","storage":"ok"}}}
PASS  3. no X-Powered-By and no Server header
PASS  4. GET /api/v1/health with Redis down -> 503 {"data":{"status":"failing","checks":{"database":"ok","redis":"failing","storage":"ok"}}}
PASS  4. no host, password or exception message in the response
PASS  4. GET /api/v1/live with Redis down -> 200
PASS  4. docker logs: [2026-11-12 01:02:34] production.WARNING: Health check failed {"check":"redis","exception":"RedisException","message":"Network is unreachable"} 
PASS  5. worker running after 5 s
PASS  6. runs as uid 10001
PASS  6. no HEALTHCHECK in the image ({"Test":["NONE"]})
PASS  6. no dev packages in vendor/
PASS  6. no log files inside the container (LOG_CHANNEL=stderr)
== Image smoke test passed.
exit=0
```

S5, web smoke test:

```text
$ scripts/smoke-web.sh
== npm run build

> prodmee-web@0.0.0 build
> vue-tsc --build && vite build

vite v8.3.8 building client environment for production...
transforming...
✓ 49 modules transformed.
rendering chunks...
computing gzip size...
dist/index.html                        0.36 kB │ gzip:  0.25 kB
dist/assets/HealthPage-qHXTsnsj.css    1.16 kB │ gzip:  0.47 kB
dist/assets/HealthPage-EKJquyOO.js     2.30 kB │ gzip:  1.09 kB
dist/assets/index-CFXXfKxS.js        150.55 kB │ gzip: 54.96 kB

✓ built in 238ms
PASS  build: 5 files in dist/
PASS  GET / -> 200, contains <div id="app">
PASS  GET /assets/index-CFXXfKxS.js -> 200
PASS  GET /some/deep/link -> 200 index.html (SPA fallback)
== Web smoke test passed.
exit=0
```

Workflow validation:

```text
$ docker run --rm -v "$PWD:/repo" --workdir /repo rhysd/actionlint:1.7.12 -color=false -verbose
verbose: Linting all workflow files in repository: /repo
verbose: Detected project: /repo
verbose: Collected 1 YAML files
verbose: Linting .github/workflows/ci.yml
verbose: Using project at /repo
verbose: Found 0 parse errors in 0 ms for .github/workflows/ci.yml
verbose: Found total 0 errors in 18 ms for .github/workflows/ci.yml
exit=0
$ shellcheck scripts/smoke-image.sh
exit=0
$ shellcheck scripts/smoke-web.sh
exit=0
$ shellcheck api/docker/entrypoint.sh
exit=0
$ shellcheck scripts/check-contract.sh
exit=0
```

## Gate board (verbatim, final local run on the staged feature tree)

The image build in this run was cached (0.9 s). The cold build time is under S4 above.

```text
$ git rev-parse --abbrev-ref HEAD; php -v | head -1; node -v; docker --version
chunk/p0-03-image
PHP 8.4.27 (cli) (built: Oct 19 2026 14:38:59) (NTS)
v26.13.1
Docker version 29.9.2, build a82e528
exit=0

$ docker compose up -d --wait 2>&1 | grep -cE 'Healthy'; docker compose ps --format 'table {{.Service}}	{{.Image}}	{{.Status}}'
4
SERVICE    IMAGE                      STATUS
mailpit    axllent/mailpit:v1.33.1    Up 2 hours (healthy)
postgres   postgres:16-alpine         Up 2 hours (healthy)
redis      redis:7-alpine             Up 2 hours (healthy)
s3         chrislusf/seaweedfs:4.53   Up 2 hours (healthy)
exit=0

$ cd api && composer test 2>&1 | sed 's/\[[0-9;]*m//g'

   INFO  Configuration cache cleared successfully.  


   PASS  Tests\ArchTest
  ✓ no debug calls in app                                                0.04s  
  ✓ app/Domain contains no PHP classes yet
  ✓ migrations contain no row writes

   PASS  Tests\Feature\HealthTest
  ✓ health reports ok for every check when all services are up           0.09s  
  ✓ health reports the database as failing when the database is unreach… 0.01s  
  ✓ health reports redis as failing when redis is unreachable            0.01s  
  ✓ health reports storage as failing when the bucket does not exist     0.01s  
  ✓ health returns 503 when any check is failing with ('database')       0.01s  
  ✓ health returns 503 when any check is failing with ('redis')          0.01s  
  ✓ health returns 503 when any check is failing with ('storage')        0.01s  
  ✓ health never leaks exception messages or hosts                       0.01s  
  ✓ health is reachable without authentication                           0.01s  

   PASS  Tests\Feature\HealthTimeoutTest
  ✓ health reports the database as failing within the connect timeout w… 3.05s  
  ✓ health reports redis as failing within the connect timeout when the… 2.03s  

   PASS  Tests\Feature\LiveTest
  ✓ live answers 200 with status ok                                      0.02s  
  ✓ live does not touch the database, redis or storage                   0.02s  

   PASS  Tests\Feature\OpenApiTest
  ✓ the committed OpenAPI spec matches the code                          0.07s  
  ✓ health documents 200 and 503 with the report schema
  ✓ live documents 200 with status ok

   PASS  Tests\Feature\RoutesTest
  ✓ only the health and live routes are registered                       0.01s  

   PASS  Tests\Feature\StorageContractTest
  ✓ a presigned upload URL accepts a PUT and the object reads back thro… 0.03s  
  ✓ bucket CORS allows the web origin to upload from a browser           0.01s  
  ✓ bucket CORS refuses an origin that is not listed                     0.01s  

   PASS  Tests\Feature\TestDatabaseTest
  ✓ tests run on postgres                                                0.01s  

  Tests:    24 passed (125 assertions)
  Duration: 5.52s

exit=0

$ cd api && composer analyse 2>&1 | tail -3

 [OK] No errors                                                                 

exit=0

$ cd api && composer format:check
{"tool":"pint","result":"passed"}exit=0

$ cd api && composer audit --no-dev --abandoned=report
No security vulnerability advisories found.
exit=0

$ cd api && php artisan route:list --no-ansi

  GET|HEAD       api/v1/health ............... v1.health › V1\HealthController
  GET|HEAD       api/v1/live ..................... v1.live › V1\LiveController

                                                            Showing [2] routes

exit=0

$ cd web && npm ci 2>&1 | tail -2
npm warn install-scripts
npm warn install-scripts Run `npm install-scripts ls` to review, or `npm install-scripts approve <pkg>` to allow.
exit=0

$ cd web && npm run typecheck

> prodmee-web@0.0.0 typecheck
> vue-tsc --build

exit=0

$ cd web && npm run lint

> prodmee-web@0.0.0 lint
> eslint .

exit=0

$ cd web && npm run format:check

> prodmee-web@0.0.0 format:check
> prettier --check .

Checking formatting...
All matched files use Prettier code style!
exit=0

$ cd web && npm run test 2>&1 | sed 's/\[[0-9;]*m//g' | tail -6

 Test Files  2 passed (2)
      Tests  9 passed (9)
   Start at  02:05:41
   Duration  304ms (transform 48ms, setup 0ms, import 79ms, tests 24ms, environment 165ms)

exit=0

$ cd web && npm run i18n:check

> prodmee-web@0.0.0 i18n:check
> node scripts/i18n-check.ts

i18n:check passed: locales in /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/src/i18n have identical keys and no empty values.
exit=0

$ cd web && npm audit --omit=dev --audit-level=low
found 0 vulnerabilities
exit=0

$ scripts/check-contract.sh 2>&1 | sed 's/\[[0-9;]*m//g' | tail -2
api:generate: src/api/generated/prodmee.ts regenerated from api/openapi/openapi.json.
Contract check passed: api/openapi and web/src/api/generated match the code.
exit=0

$ time docker build --progress=plain -t prodmee-api:local api/ 2>&1 | grep -E 'Dev-package guard|naming to|real' | sed 's/\[[0-9;]*m//g'
#22 [vendor 7/7] RUN php -r '$i = require "vendor/composer/installed.php";         $dev = array_keys(array_filter($i["versions"], fn ($p) => $p["dev_requirement"] ?? false));         if (($i["root"]["dev"…
#24 naming to docker.io/library/prodmee-api:local done
docker build --progress=plain -t prodmee-api:local api/ 2>&1  0.09s user 0.11s system 21% cpu 0.902 total
grep -E 'Dev-package guard|naming to|real'  0.00s user 0.00s system 0% cpu 0.903 total
  0.00s user 0.00s system 0% cpu 0.903 total
exit=0

$ docker image ls prodmee-api:local --format '{{.Repository}}:{{.Tag}} {{.Size}}'
prodmee-api:local 1.1GB
exit=0

$ scripts/smoke-image.sh prodmee-api:local
== Image: prodmee-api:local
PASS  1. missing APP_KEY refused (exit 64): prodmee-entrypoint: refusing to start: required settings missing: APP_KEY
PASS  1b. APP_DEBUG=true with APP_ENV=production refused (exit 64): prodmee-entrypoint: refusing to start: APP_DEBUG must be false when APP_ENV=production
PASS  2. migrate:  INFO Nothing to migrate. 
PASS  3. GET /api/v1/live -> 200 {"data":{"status":"ok"}}
PASS  3. GET /api/v1/health -> HTTP/1.1 200 OK {"data":{"status":"ok","checks":{"database":"ok","redis":"ok","storage":"ok"}}}
PASS  3. no X-Powered-By and no Server header
PASS  4. GET /api/v1/health with Redis down -> 503 {"data":{"status":"failing","checks":{"database":"ok","redis":"failing","storage":"ok"}}}
PASS  4. no host, password or exception message in the response
PASS  4. GET /api/v1/live with Redis down -> 200
PASS  4. docker logs: [2026-11-12 01:05:47] production.WARNING: Health check failed {"check":"redis","exception":"RedisException","message":"Network is unreachable"} 
PASS  5. worker running after 5 s
PASS  6. runs as uid 10001
PASS  6. no HEALTHCHECK in the image ({"Test":["NONE"]})
PASS  6. no dev packages in vendor/
PASS  6. no log files inside the container (LOG_CHANNEL=stderr)
== Image smoke test passed.
exit=0

$ scripts/smoke-web.sh 2>&1 | sed 's/\[[0-9;]*m//g' | grep -E 'PASS|FAIL|passed|built in'
✓ built in 226ms
PASS  build: 5 files in dist/
PASS  GET / -> 200, contains <div id="app">
PASS  GET /assets/index-CFXXfKxS.js -> 200
PASS  GET /some/deep/link -> 200 index.html (SPA fallback)
== Web smoke test passed.
exit=0

$ docker run --rm -v "$PWD:/repo" --workdir /repo rhysd/actionlint:1.7.12 -color=false
exit=0

$ git status --short -- api web scripts .github
M  .github/workflows/ci.yml
A  api/.dockerignore
A  api/Dockerfile
A  api/app/Http/Controllers/V1/LiveController.php
M  api/config/database.php
M  api/config/scramble.php
A  api/docker/Caddyfile
A  api/docker/entrypoint.sh
A  api/docker/php.ini
M  api/openapi/openapi.json
M  api/routes/api.php
A  api/tests/Feature/HealthTimeoutTest.php
A  api/tests/Feature/LiveTest.php
M  api/tests/Feature/OpenApiTest.php
M  api/tests/Feature/RoutesTest.php
A  scripts/smoke-image.sh
A  scripts/smoke-web.sh
M  web/src/api/generated/prodmee.ts
exit=0
```

## Tests

- **API, 24 passed:**
  - **New:** `LiveTest` (2), `HealthTimeoutTest` (2), `OpenApiTest` `live documents 200 with status
    ok` (1).
  - **Changed:** `RoutesTest`, which now expects both routes.
  - **Unchanged:** `HealthTest` (9 runs), `StorageContractTest` (3), `ArchTest` (3),
    `TestDatabaseTest` (1).
- **Web, 9 passed** (unchanged).
- **Smoke:** image checks 1, 1b and 2–6 (15 PASS lines); web, 4 PASS lines.

## Deviations and honest limits

1. **(C6) P0-02 shipped a config that could not boot without dev packages, and no P0-02 gate covered
   it.** `config/scramble.php` referenced `Dedoc\Scramble\OpenApiVersion`, from the dev-only
   Scramble package. Every P0-02 job installs dev dependencies, so the defect was invisible until a
   production-shaped install. It was found by this chunk's inventory prototype and fixed in S1. **From
   now on the `image` job is the gate**: its build boots the app without dev packages (BR5).
2. **Smoke networking differs from T2.** The plan said `--network host` in CI. Two web containers
   (checks 3 and 4) would then both bind 8080, so the script always uses the default bridge with
   `--add-host host.docker.internal:host-gateway`. That is one code path on Linux runners and Docker
   Desktop. Ports are unchanged.
3. **Found by break-reverts, fixed before the recorded runs** (see the break-reverts file):
   - The refusal checks used to block forever when a container started instead of refusing.
   - The image inherited the base's `HEALTHCHECK`, which pointed at Caddy's disabled admin port and
     would mark healthy containers unhealthy. Now `HEALTHCHECK NONE`, asserted by check 6.
4. **Database timeout mechanism.** `PDO::ATTR_TIMEOUT`, not a DSN `connect_timeout`, because
   Laravel's connector has none. Measured, not assumed (3.12 s; 30.08 s without).
5. **The `artisan` role skips the settings check.** It is meant for diagnostics (`artisan about`).
   `web`, `worker` and `migrate` all check.
6. **`php artisan optimize` runs at container start** (T3). It writes the cached configuration,
   including resolved settings, to `bootstrap/cache/` inside the container's own writable layer. It
   never goes into the image, and is gone when the container is.
7. **Image size.** 1.1 GB uncompressed locally (Debian base, P4 = A); about 200 MB compressed for the
   base. Pull time only, cached in CI.
8. **Smoke check 4's Redis error** reads "Network is unreachable", not "refused", for port 1 through
   the host gateway. The check only requires `failing`, the 503 and the log line.
9. **The smoke test migrates the `prodmee_test` database** (no migrations exist yet: "Nothing to
   migrate"). Locally it shares the database the Pest suite uses. Once migrations exist, the script
   should use its own database. To revisit in phase 1.
10. **The scripts are bash-3.2 compatible** (macOS's default bash): plain arrays, no `mapfile`.
11. **Verified by the CI runs (P6):**
    - `host-gateway` works on the runner (every smoke check passed in RR0).
    - `HealthTimeoutTest` behaves the same as locally (C4).
    - The `image` job took 169 s cold (the build step 95 s), inside the 3–5 minute estimate.
    - The `type=gha` cache is exported and imported. RR1 reused the layers before its mutation.
12. **The chunk branch's first run was also cold** (https://github.com/pedram-kh/prodmee-platform/actions/runs/43135985860): 0 cached layers, a 135 s build step,
    `image` 218 s. GitHub Actions caches are scoped. A branch reads only caches written on itself or
    on `main`. RR0's layers were written on the deleted scratch branch, and `main` had never run
    `image`. Once `main` runs it, new branches start warm. The second push of this branch (the run-URL
    commit) can reuse this branch's own cache, and is reported in the change log.
13. **`.editorconfig`, `.gitattributes` and `.gitignore` are still in `/app`.** They are harmless
    text files; W1 targeted `.env.example` and `docker/`. They can join `.dockerignore` later if
    wanted.

## W1 — workflow review fix (verbatim)

- `.env.example` is excluded by `.dockerignore`.
- `docker/` is removed from `/app` in the vendor stage. It stays in the build context, because the
  runtime stage copies `php.ini`, the Caddyfile and the entrypoint from it.
- Smoke check 6 asserts that `.env`, `.env.example`, `.env.production`, `docker`, `Dockerfile` and
  `.dockerignore` are all absent from `/app`.
- The new check was first run against the image built before W1, to prove it catches the problem.
- Committed as `b17d4e1` `P0-03: workflow review fix`.

```text
$ scripts/smoke-image.sh prodmee-api:local   # image built before W1
FAIL  6. files that must not be in /app: .env.example
docker
exit=1

$ docker build -q -t prodmee-api:local api/
sha256:3923a87c021332cc0dddc4a9ba5f5db49e7849bb66edd82b896ffaca88d61fc1
exit=0
$ docker run --rm --entrypoint sh prodmee-api:local -c "ls -a /app"
. .. .editorconfig .gitattributes .gitignore app artisan bootstrap composer.json composer.lock config database public resources routes storage vendor 

$ scripts/smoke-image.sh prodmee-api:local
== Image: prodmee-api:local
PASS  1. missing APP_KEY refused (exit 64): prodmee-entrypoint: refusing to start: required settings missing: APP_KEY
PASS  1b. APP_DEBUG=true with APP_ENV=production refused (exit 64): prodmee-entrypoint: refusing to start: APP_DEBUG must be false when APP_ENV=production
PASS  2. migrate:  INFO Nothing to migrate. 
PASS  3. GET /api/v1/live -> 200 {"data":{"status":"ok"}}
PASS  3. GET /api/v1/health -> HTTP/1.1 200 OK {"data":{"status":"ok","checks":{"database":"ok","redis":"ok","storage":"ok"}}}
PASS  3. no X-Powered-By and no Server header
PASS  4. GET /api/v1/health with Redis down -> 503 {"data":{"status":"failing","checks":{"database":"ok","redis":"failing","storage":"ok"}}}
PASS  4. no host, password or exception message in the response
PASS  4. GET /api/v1/live with Redis down -> 200
PASS  4. docker logs: [2026-11-12 01:25:06] production.WARNING: Health check failed {"check":"redis","exception":"RedisException","message":"Network is unreachable"} 
PASS  5. worker running after 5 s
PASS  6. runs as uid 10001
PASS  6. no HEALTHCHECK in the image ({"Test":["NONE"]})
PASS  6. no dev packages in vendor/
PASS  6. no .env, .env.example or docker/ build folder in /app
PASS  6. no log files inside the container (LOG_CHANNEL=stderr)
== Image smoke test passed.
exit=0

$ scripts/smoke-web.sh
PASS  build: 5 files in dist/
PASS  GET / -> 200, contains <div id="app">
PASS  GET /assets/index-CFXXfKxS.js -> 200
PASS  GET /some/deep/link -> 200 index.html (SPA fallback)
== Web smoke test passed.
exit=0

$ docker run --rm -v "$PWD:/repo" --workdir /repo rhysd/actionlint:1.7.12 -color=false
exit=0
$ shellcheck scripts/smoke-image.sh
exit=0
```

## P6 — CI proof runs

| # | Expected | Result | Run URL |
|---|---|---|---|
| RR0 | all four jobs green | **green**: api 68 s, web 38 s, contract 67 s, image 169 s (cold) | https://github.com/pedram-kh/prodmee-platform/actions/runs/43134410726 |
| RR1 | `image` red at the guard | **image red** at "Build the API image (not pushed)": "Dev packages in the production image: brianium/paratest, …, dedoc/scramble, …"; api, web, contract green | https://github.com/pedram-kh/prodmee-platform/actions/runs/43134797316 |

Cache use, `HealthTimeoutTest` timings (C4), excerpts and the branch deletion are in
`P0-03-break-reverts.md`.

## S7 — docs (D7)

- **`PHASES.md`:**
  - Phase 0 = P0-01 to P0-03, ending with the image smoke test; Terraform, the staging deploy, the
    restore rehearsal and error tracking move to the Staging chunk.
  - Phase 1 and 2 exits say "proven locally and in CI".
  - The new last chunk of phase 2, **Staging**, lists Terraform (VPC, RDS, ElastiCache, S3,
    CloudFront, ECS api and worker, SES, Secrets Manager), the first deploy, the restore rehearsal,
    error tracking, the health rate limit, the bucket CORS rule, the image scan and trusted proxies.
  - Phases 3–7 keep "on staging".
- **`00-MASTER-ARCHITECTURE.md`:**
  - Decision **A13** "No AWS until the end of phase 2". Reason: the cost of an idle environment with
    one developer and nothing to show. Accepted risk: deployment surprises found later. Mitigation:
    the image job.
  - §14 environments aligned (SeaweedFS; staging from the Staging chunk).
- **`services.md`:** AWS, SES, error tracking and domain are "needed by the Staging chunk". SES
  approval takes days; open the AWS account a few weeks before.
- **Tech debt:**
  - TD-004 narrowed to the rate limit (timeouts and banners done, with evidence), triggered by the
    Staging chunk.
  - TD-007 re-triggered to the Staging chunk.
  - TD-003 closed; TD-009 and TD-010 added (C3).
- **`04-API-DESIGN.md`:** liveness endpoint. **`07-TESTING.md`:** image, web and timeout rows.
  **`CLAUDE.md` §7:** image build and smoke commands, the four CI jobs, the image roles.
- **P0-02 P4 recorded as applied**, in a dated post-close addendum to `P0-02-review.md`
  (STANDARDS §1.7). The addendum also records the Scramble config defect (C6).
- **Change log** P0-03 Landed (not pushed); **resumption Part 2**.
- **`ACTIVE-PHASE.md` still Phase 0**, as instructed. The closing docs commit after the chunk lands
  sets Phase 1.

_Provenance: drafted by Claude Code, reviewed read-only by Claude_
