# P0-02 CI gates, maintained S3 stand-in, generated API client — review

Status: **Cleared — walk passed** (2026-11-12; walk: `P0-02-walk.md`) · Branch: `chunk/p0-02-ci` ·
Commits: `f8a6060` (feature), `e334b13` (docs draft), `cceda54` (workflow review fix W1), and the
closing docs commit · CI: proven on the scratch branch (RR0 green, RR1 api red, RR2 contract red, run
URLs below). **Chunk branch CI: green on `api`, `web` and `contract` at `9b322f9`**: https://github.com/pedram-kh/prodmee-platform/actions/runs/43126034480 ·
Pushed after clearance (`chunk/p0-02-ci`, then `main` by fast-forward after a green run at that exact
commit, per TD-008)

PROD-DATA RISK: NONE — no environment exists; CI uses throwaway service containers only; the local
change touched only the empty local S3 stand-in.

## Where to look

| What | Where |
|---|---|
| The workflow | `.github/workflows/ci.yml` |
| The contract check, used by CI and locally | `scripts/check-contract.sh` |
| actionlint and shellcheck output | "Workflow validation" below |
| Local gate board | "Gate board" below |
| Action SHA lookups (C1) | "C1 — action SHAs" below |
| Break-reverts | `docs/reviews/P0-02-break-reverts.md` |

## What was built (S1–S5)

- **S1, SeaweedFS:**
  - Proven first against a separate container (port 9030): HeadBucket through the health tests,
    presigned PUT then GET, and bucket CORS (allowed origin passes, other origin 403).
  - Then switched in `docker-compose.yml`: service `s3`, `chrislusf/seaweedfs:4.53`, the same host
    port 9020.
  - `minio` and `minio-init` are removed, and `docker compose up -d --wait` now exits 0.
  - TD-002 is closed.
- **S2, Node discipline:** `web/.npmrc` `engine-strict=true`. README and CLAUDE.md §7 say
  `nvm use && npm ci`. Node 22 fails with `EBADENGINE`.
- **S3, spec from the code:**
  - `dedoc/scramble` `0.13.53` (dev, exact). `config/scramble.php` sets `api_path` `api/v1`, title
    "Prodmee API" and a fixed version `0.1.0`; dev tools are off.
  - `AppServiceProvider` doesn't register Scramble's UI routes, and sets a relative server `/api/v1`.
  - The health code is reshaped so Scramble can infer it: two explicit returns, and fixed `checks`
    keys.
  - `composer openapi` writes `api/openapi/openapi.json`, which is committed.
- **S4, generated client:**
  - `orval` `8.47.0` (dev, exact). `web/orval.config.ts` writes `web/src/api/generated/prodmee.ts`
    (fetch client, base URL `/api/v1`).
  - `npm run api:generate` runs Orval, then Prettier.
  - `HealthPage.vue` calls `v1Health()`. `src/api/health.ts` and its spec are deleted.
  - TD-001 is closed.
- **S5, CI:**
  - `scripts/check-contract.sh` regenerates the spec and client and fails on any difference with the
    index, or on new untracked files.
  - `.github/workflows/ci.yml` has jobs `api`, `web` and `contract`; pinned SHAs;
    `permissions: contents: read`; concurrency; composer and npm caches; no secrets; the audits per
    P2.

## Decisions and conditions

| # | How it was met |
|---|---|
| D1 | All work on `chunk/p0-02-ci`. Nothing pushed |
| D2 | Proof first: 12 tests passed against the proof container, plus raw preflight headers (below). Then the switch. TD-002 closed |
| D3 | `ci.yml` triggers `push` (all branches) and `pull_request` to `main`. Jobs `api`, `web`, `contract` |
| D4 | Scramble spec and Orval client committed; `api:generate` real; `health.ts` removed; TD-001 closed |
| D5 | `engine-strict`; README and CLAUDE.md §7 `nvm use && npm ci`; CI `npm ci` with `node-version-file: web/.nvmrc` |
| D6 | 4 actions pinned by full SHA (C1); `permissions: contents: read`; `persist-credentials: false` on checkout; no `secrets.*`; `concurrency` with `cancel-in-progress`; composer cache through `actions/cache`, npm cache through `setup-node` |
| D7 | P2 = A: `composer audit --no-dev` and `npm audit --omit=dev --audit-level=low` fail the job. The full audits run with `continue-on-error` (report only). TD-006 stays open |
| D8 | P3 = B: TD-008 added. P4 = A: Pedram enables SHA pinning in Settings → Actions |
| D9 | Workflow cleared with W1. Scratch-branch runs: RR0 green, RR1 `api` red, RR2 `contract` red. Branch deleted (`P0-02-break-reverts.md`, CI section) |
| D10 | No deploys, AWS, Terraform, Playwright, features or tables |
| C1 | Below, verbatim |
| C2 | `api/tests/Feature/HealthTest.php` is **unedited**: `git diff` on it is empty and all 9 runs pass |
| C3 | TD-007 (real bucket CORS in Terraform, proven on staging) |
| C4 | TD-008 (`main` not protected by GitHub, Free plan) |
| C5 | Rulings appended to `P0-02-plan.md` |

## S1 — SeaweedFS proof (verbatim)

Proof container: `chrislusf/seaweedfs:4.53`
(`sha256:ccad23e18639c8b98cee17e7100b95830a06077b56d8e5b006d6dcf8ec5e94a0`) on `127.0.0.1:9030`. A
temporary copy of `phpunit.xml` changed only `AWS_ENDPOINT`. The copy was deleted, and the committed
file was never edited.

```text
$ vendor/bin/pest --configuration phpunit.proof.xml --colors=never tests/Feature/HealthTest.php tests/Feature/StorageContractTest.php

   PASS  Tests\Feature\HealthTest
  ✓ health reports ok for every check when all services are up           0.19s  
  ✓ health reports the database as failing when the database is unreach… 0.02s  
  ✓ health reports redis as failing when redis is unreachable            0.02s  
  ✓ health reports storage as failing when the bucket does not exist     0.01s  
  ✓ health returns 503 when any check is failing with ('database')       0.01s  
  ✓ health returns 503 when any check is failing with ('redis')          0.01s  
  ✓ health returns 503 when any check is failing with ('storage')        0.01s  
  ✓ health never leaks exception messages or hosts                       0.01s  
  ✓ health is reachable without authentication                           0.01s  

   PASS  Tests\Feature\StorageContractTest
  ✓ a presigned upload URL accepts a PUT and the object reads back thro… 0.27s  
  ✓ bucket CORS allows the web origin to upload from a browser           0.02s  
  ✓ bucket CORS refuses an origin that is not listed                     0.01s  

  Tests:    12 passed (63 assertions)
  Duration: 0.67s

exit=0
```

Raw CORS preflights against the proof container. These show why the tests set a bucket rule:
SeaweedFS's default reflects any origin.

```text
## 1. No bucket rule (SeaweedFS global default), origin http://evil.example
HTTP/1.1 200 OK
Access-Control-Allow-Credentials: true
Access-Control-Allow-Headers: content-type
Access-Control-Allow-Methods: GET, PUT, POST, DELETE, HEAD
Access-Control-Allow-Origin: http://evil.example
Access-Control-Expose-Headers: ETag, Content-Length, Content-Type, Last-Modified, x-amz-request-id, x-amz-version-id

## 2. Bucket rule for http://localhost:5180 set via PutBucketCors
[{"AllowedHeaders":["content-type"],"AllowedMethods":["PUT","GET"],"AllowedOrigins":["http:\/\/localhost:5180"],"MaxAgeSeconds":300}]
### origin http://localhost:5180
HTTP/1.1 200 OK
Access-Control-Allow-Credentials: true
Access-Control-Allow-Headers: content-type
Access-Control-Allow-Methods: PUT, GET
Access-Control-Allow-Origin: http://localhost:5180
Access-Control-Max-Age: 300
### origin http://evil.example
HTTP/1.1 403 Forbidden
bucket rule deleted
```

After the switch:

```text
$ docker compose up -d --wait --remove-orphans
 Container prodmee-redis-1 Running 
 Container prodmee-mailpit-1 Running 
 Container prodmee-postgres-1 Running 
 Container prodmee-minio-1 Stopping 
 Container prodmee-minio-init-1 Stopping 
 Volume prodmee_s3-data Creating 
 Volume prodmee_s3-data Creating 
 Container prodmee-minio-init-1 Stopped 
 Container prodmee-minio-init-1 Removing 
 Volume prodmee_s3-data Created 
 Volume prodmee_s3-data Created 
 Container prodmee-s3-1 Creating 
 Container prodmee-minio-init-1 Removed 
 Container prodmee-s3-1 Created 
 Container prodmee-minio-1 Stopped 
 Container prodmee-minio-1 Removing 
 Container prodmee-minio-1 Removed 
 Container prodmee-s3-1 Starting 
 Container prodmee-s3-1 Started 
 Container prodmee-mailpit-1 Healthy 
 Container prodmee-redis-1 Healthy 
 Container prodmee-postgres-1 Healthy 
 Container prodmee-s3-1 Healthy 
exit=0
$ docker compose ps -a
SERVICE    IMAGE                      STATUS                    PORTS
mailpit    axllent/mailpit:v1.33.1    Up 40 minutes (healthy)   127.0.0.1:1030->1025/tcp, 127.0.0.1:8030->8025/tcp
postgres   postgres:16-alpine         Up 40 minutes (healthy)   127.0.0.1:5440->5432/tcp
redis      redis:7-alpine             Up 33 minutes (healthy)   127.0.0.1:6390->6379/tcp
s3         chrislusf/seaweedfs:4.53   Up 5 seconds (healthy)    127.0.0.1:9020->8333/tcp
```

```text
$ composer test
  ✓ bucket CORS refuses an origin that is not listed                     0.01s  

   PASS  Tests\Feature\TestDatabaseTest
  ✓ tests run on postgres                                                0.03s  

  Tests:    16 passed (83 assertions)
  Duration: 0.58s

exit=0
```

```text
$ curl -s -i http://127.0.0.1:8010/api/v1/health
HTTP/1.1 200 OK
{"data":{"status":"ok","checks":{"database":"ok","redis":"ok","storage":"ok"}}}
```

## C1 — action SHAs (verbatim, 2026-11-12 local, shown in UTC)

```text
$ date -u +%FT%TZ
2026-11-11T23:35:11Z
$ gh api repos/actions/checkout/releases/latest --jq '.tag_name'
v7.0.1
$ gh api repos/actions/checkout/git/ref/tags/v7.0.1 --jq '.object.type + " " + .object.sha'
commit 3d3c42e5aac5ba805825da76410c181273ba90b1
$ gh api repos/actions/checkout/commits/v7.0.1 --jq '.sha'
3d3c42e5aac5ba805825da76410c181273ba90b1

$ date -u +%FT%TZ
2026-11-11T23:35:12Z
$ gh api repos/actions/setup-node/releases/latest --jq '.tag_name'
v7.1.0
$ gh api repos/actions/setup-node/git/ref/tags/v7.1.0 --jq '.object.type + " " + .object.sha'
commit 949feb2413d6458794dcd2491c4babbbce0c15c1
$ gh api repos/actions/setup-node/commits/v7.1.0 --jq '.sha'
949feb2413d6458794dcd2491c4babbbce0c15c1

$ date -u +%FT%TZ
2026-11-11T23:35:14Z
$ gh api repos/actions/cache/releases/latest --jq '.tag_name'
v6.1.0
$ gh api repos/actions/cache/git/ref/tags/v6.1.0 --jq '.object.type + " " + .object.sha'
commit 55cc8345863c7cc4c66a329aec7e433d2d1c52a9
$ gh api repos/actions/cache/commits/v6.1.0 --jq '.sha'
55cc8345863c7cc4c66a329aec7e433d2d1c52a9

$ date -u +%FT%TZ
2026-11-11T23:35:16Z
$ gh api repos/shivammathur/setup-php/releases/latest --jq '.tag_name'
2.40.0
$ gh api repos/shivammathur/setup-php/git/ref/tags/2.40.0 --jq '.object.type + " " + .object.sha'
tag 4424c9aab975b57bd706ee5a39c6b4334d6e4f60
$ gh api repos/shivammathur/setup-php/git/tags/4424c9aab975b57bd706ee5a39c6b4334d6e4f60 --jq '.object.type + " " + .object.sha'   # annotated tag, dereference
commit eb7c497e18156a6bbabfef1d3a82760b9eda3962
$ gh api repos/shivammathur/setup-php/commits/2.40.0 --jq '.sha'
eb7c497e18156a6bbabfef1d3a82760b9eda3962
```

## Workflow validation (verbatim)

```text
$ docker run --rm -v "$PWD:/repo" --workdir /repo rhysd/actionlint:1.7.12 -color=false -verbose
Unable to find image 'rhysd/actionlint:1.7.12' locally
1.7.12: Pulling from rhysd/actionlint
d36b61b7f131: Pulling fs layer
326a15d5e1c2: Pulling fs layer
bf23c343872e: Pulling fs layer
d8ad8cd72600: Pulling fs layer
d8ad8cd72600: Download complete
d36b61b7f131: Download complete
326a15d5e1c2: Download complete
be30d9ebc5c9: Download complete
d8ad8cd72600: Pull complete
326a15d5e1c2: Pull complete
bf23c343872e: Download complete
bf23c343872e: Pull complete
d36b61b7f131: Pull complete
Digest: sha256:b1934ee5f1c509618f2508e6eb47ee0d3520686341fec936f3b79331f9315667
Status: Downloaded newer image for rhysd/actionlint:1.7.12
verbose: Linting all workflow files in repository: /repo
verbose: Detected project: /repo
verbose: Collected 1 YAML files
verbose: Linting .github/workflows/ci.yml
verbose: Using project at /repo
verbose: Found 0 parse errors in 0 ms for .github/workflows/ci.yml
verbose: Found total 0 errors in 20 ms for .github/workflows/ci.yml
exit=0

$ docker run --rm -v "$PWD:/repo" --workdir /repo --entrypoint shellcheck rhysd/actionlint:1.7.12 scripts/check-contract.sh
exit=0
```

## Gate board (verbatim, final local run on the staged feature tree)

The full `npm audit` exits 1 by design. It is the report-only step (13 moderate, dev-only, TD-006).
The production audit above it exits 0.

```text
$ git rev-parse --abbrev-ref HEAD
chunk/p0-02-ci
exit=0

$ php -v | head -1; node -v; npm -v
PHP 8.4.27 (cli) (built: Oct 19 2026 14:38:59) (NTS)
v26.13.1
11.20.0
exit=0

$ docker compose up -d --wait 2>&1 | grep -E 'Healthy|Error' ; docker compose ps --format 'table {{.Service}}	{{.Image}}	{{.Status}}	{{.Ports}}'
 Container prodmee-s3-1 Healthy 
 Container prodmee-redis-1 Healthy 
 Container prodmee-postgres-1 Healthy 
 Container prodmee-mailpit-1 Healthy 
SERVICE    IMAGE                      STATUS                    PORTS
mailpit    axllent/mailpit:v1.33.1    Up 48 minutes (healthy)   127.0.0.1:1030->1025/tcp, 127.0.0.1:8030->8025/tcp
postgres   postgres:16-alpine         Up 48 minutes (healthy)   127.0.0.1:5440->5432/tcp
redis      redis:7-alpine             Up 3 minutes (healthy)    127.0.0.1:6390->6379/tcp
s3         chrislusf/seaweedfs:4.53   Up 8 minutes (healthy)    127.0.0.1:9020->8333/tcp
exit=0

$ cd api && composer test 2>&1 | sed 's/\[[0-9;]*m//g'

   INFO  Configuration cache cleared successfully.  


   PASS  Tests\ArchTest
  ✓ no debug calls in app                                                0.02s  
  ✓ app/Domain contains no PHP classes yet
  ✓ migrations contain no row writes

   PASS  Tests\Feature\HealthTest
  ✓ health reports ok for every check when all services are up           0.10s  
  ✓ health reports the database as failing when the database is unreach… 0.01s  
  ✓ health reports redis as failing when redis is unreachable            0.02s  
  ✓ health reports storage as failing when the bucket does not exist     0.01s  
  ✓ health returns 503 when any check is failing with ('database')       0.01s  
  ✓ health returns 503 when any check is failing with ('redis')          0.01s  
  ✓ health returns 503 when any check is failing with ('storage')        0.01s  
  ✓ health never leaks exception messages or hosts                       0.01s  
  ✓ health is reachable without authentication                           0.01s  

   PASS  Tests\Feature\OpenApiTest
  ✓ the committed OpenAPI spec matches the code                          0.06s  
  ✓ health documents 200 and 503 with the report schema

   PASS  Tests\Feature\RoutesTest
  ✓ only the health route is registered                                  0.01s  

   PASS  Tests\Feature\StorageContractTest
  ✓ a presigned upload URL accepts a PUT and the object reads back thro… 0.02s  
  ✓ bucket CORS allows the web origin to upload from a browser           0.01s  
  ✓ bucket CORS refuses an origin that is not listed                     0.01s  

   PASS  Tests\Feature\TestDatabaseTest
  ✓ tests run on postgres                                                0.01s  

  Tests:    19 passed (109 assertions)
  Duration: 0.37s

exit=0

$ cd api && composer analyse 2>&1 | tail -3

 [OK] No errors                                                                 

exit=0

$ cd api && composer format:check
{"tool":"pint","result":"passed"}exit=0

$ cd api && composer audit --no-dev --abandoned=report
No security vulnerability advisories found.
exit=0

$ cd api && composer audit --abandoned=report
No security vulnerability advisories found.
exit=0

$ cd api && php artisan route:list --no-ansi

  GET|HEAD       api/v1/health ............... v1.health › V1\HealthController

                                                            Showing [1] routes

exit=0

$ cd web && npm ci 2>&1 | tail -3
npm warn install-scripts   fsevents@2.3.3 (install: (install scripts present))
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

$ cd web && npm run test 2>&1 | sed 's/\[[0-9;]*m//g'

> prodmee-web@0.0.0 test
> vitest run


 RUN  v4.1.12 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web


 Test Files  2 passed (2)
      Tests  9 passed (9)
   Start at  00:38:10
   Duration  290ms (transform 41ms, setup 0ms, import 72ms, tests 23ms, environment 160ms)

exit=0

$ cd web && npm run i18n:check

> prodmee-web@0.0.0 i18n:check
> node scripts/i18n-check.ts

i18n:check passed: locales in /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/src/i18n have identical keys and no empty values.
exit=0

$ cd web && npm audit --omit=dev --audit-level=low
found 0 vulnerabilities
exit=0

$ cd web && npm audit 2>&1 | tail -4
  npm audit fix

To address all issues (including breaking changes), run:
  npm audit fix --force
exit=1

$ scripts/check-contract.sh 2>&1 | sed 's/\[[0-9;]*m//g'
==> api: composer openapi (Scramble)
OpenAPI document exported to openapi/openapi.json.
==> web: npm run api:generate (Orval)
🍻 orval v8.47.0 - A swagger client generator for typescript
prodmee - 🎉 Prodmee API - Your OpenAPI spec has been converted into ready to use orval!
api:generate: src/api/generated/prodmee.ts regenerated from api/openapi/openapi.json.
Contract check passed: api/openapi and web/src/api/generated match the code.
exit=0

$ git status --short -- api web scripts .github docker-compose.yml
A  .github/workflows/ci.yml
M  api/.env.example
M  api/app/Http/Controllers/V1/HealthController.php
M  api/app/Providers/AppServiceProvider.php
M  api/app/Support/Health/HealthReport.php
M  api/composer.json
M  api/composer.lock
A  api/config/scramble.php
A  api/openapi/openapi.json
M  api/phpunit.xml
A  api/tests/Feature/OpenApiTest.php
A  api/tests/Feature/RoutesTest.php
A  api/tests/Feature/StorageContractTest.php
M  docker-compose.yml
A  scripts/check-contract.sh
A  web/.npmrc
M  web/eslint.config.ts
A  web/orval.config.ts
M  web/package-lock.json
M  web/package.json
M  web/scripts/api-generate.ts
M  web/src/api/README.md
A  web/src/api/generated/prodmee.ts
D  web/src/api/health.spec.ts
D  web/src/api/health.ts
M  web/src/shared/health/HealthPage.spec.ts
M  web/src/shared/health/HealthPage.vue
exit=0
```

## Screenshots (generated client, live stack)

`P0-02-screenshots/`: `desktop-en-all-ok.png`, `phone-es-all-ok.png`, `desktop-en-redis-failing.png`
and `phone-es-redis-failing.png`. Captured as in P0-01 (headless Chrome, throwaway script, not
committed).

## Tests

- **API, 19 passed:**
  - `ArchTest` (3).
  - `HealthTest` (9 runs, unedited).
  - `TestDatabaseTest` (1).
  - **New:** `StorageContractTest` (3), `OpenApiTest` (2), `RoutesTest` (1).
- **Web, 9 passed:** `HealthPage.spec.ts` (5, including the new "unreachable state on an unexpected
  status") and `scripts/i18n-check.spec.ts` (4). `src/api/health.spec.ts` was removed with
  `health.ts`.

## Deviations and honest limits

1. **`RoutesTest` is a class-based test**, not a Pest closure. Larastan cannot type
   `$this->refreshApplication()` inside a Pest closure, and the test has to boot the application
   again with `APP_DEBUG=true`. Pest runs class-based tests normally.
2. **Scramble's dev-tools route.** Beyond the `/docs/api` routes the plan named, Scramble 0.13.53 also
   registers `GET _scramble/dev-tools/devtools.js` when `APP_DEBUG` is on. It is now off in
   `config/scramble.php`, and `RoutesTest` guards it (BR6).
3. **Relative server URL through a document transformer.** Scramble passes every configured server
   through `url()`, which bakes in `APP_URL`. Local and CI exports would then differ, so
   `AppServiceProvider` sets `servers` to `/api/v1` after generation.
4. **The contract check compares with the index, not `git status --porcelain`.** Porcelain also
   lists staged files, so the check would fail locally before every commit. It now uses
   `git diff --quiet` (working tree vs index) plus untracked files. In CI the index equals the
   pushed commit, so the check is the same there.
5. **No runtime shape validation on the client.** P0-01's hand-written `isHealthReport` is gone with
   TD-001. Orval casts the body to the typed union. The page still treats any status other than
   200/503, and any network or JSON error, as "unreachable" (new web test).
6. **`src/api/generated/` is excluded from ESLint**, as planned. Prettier formats it inside
   `api:generate`, so `format:check` covers it.
7. **npm 11 install-scripts warnings.** `npm ci` warns that `fsevents` (macOS only) and `esbuild` (via
   Orval) have install scripts that npm 11.20 did not run. Orval works without them: generation and
   the contract check pass. CI on Linux will show the `esbuild` warning only.
8. **Local Compose cleanup.** `docker compose up -d --wait --remove-orphans` removed the old
   `minio`/`minio-init` containers. The volume `prodmee_minio-data` is left for you to remove
   (`docker volume rm prodmee_minio-data`, T6).
9. **Service images are pinned by tag** (T1). The SeaweedFS 4.53 digest is recorded above for
   reference.
10. **actionlint 1.7.12** (March 2026) is the latest release. It validated the workflow syntax and
    ran shellcheck on the `run:` blocks. It cannot validate the inputs of action versions newer than
    its own data; that is checked by the real CI run (D9).
11. **Verified by the scratch-branch runs** (previously open):
    - All three service containers report healthy on `ubuntu-24.04` (SeaweedFS about 6 s after
      Postgres and Redis).
    - The composer cache saves on the first run.
    - `npm ci` on Linux succeeds without install-script approvals.
    - Job durations are 29–75 s (T7). RR0 had cold caches.
12. **RR2 differs from the plan's wording.** It uses an operation summary instead of a new body key,
    so that only `contract` turns red; a new key would also fail `HealthTest`'s exact-JSON assertion.
    Explained in the break-reverts file.
13. **Chunk branch CI (STANDARDS §4.4).** The first push of `chunk/p0-02-ci` (`9b322f9`) ran green
    on all three jobs: https://github.com/pedram-kh/prodmee-platform/actions/runs/43126034480. This docs commit records it and is pushed and checked again before `main`
    fast-forwards to it (TD-008).

## W1 — workflow review fix (verbatim)

`concurrency.cancel-in-progress` is now `${{ github.ref != 'refs/heads/main' }}`, so runs on `main`
are never cancelled. Committed as `cceda54` `P0-02: workflow review fix`.

```text
$ docker run --rm -v "$PWD:/repo" --workdir /repo rhysd/actionlint:1.7.12 -color=false -verbose
verbose: Linting all workflow files in repository: /repo
verbose: Detected project: /repo
verbose: Collected 1 YAML files
verbose: Linting .github/workflows/ci.yml
verbose: Using project at /repo
verbose: Found 0 parse errors in 0 ms for .github/workflows/ci.yml
verbose: Found total 0 errors in 24 ms for .github/workflows/ci.yml
exit=0
```

## S6 — CI proof runs

| # | Expected | Result | Run URL |
|---|---|---|---|
| RR0 | all three jobs green | **green**: api 68 s, web 73 s, contract 75 s | https://github.com/pedram-kh/prodmee-platform/actions/runs/43122459612 |
| RR1 | `api` red | **api red** ("Tests (Pest on Postgres)": expected 201, received 200); web, contract green | https://github.com/pedram-kh/prodmee-platform/actions/runs/43122688163 |
| RR2 | `contract` red | **contract red** ("OpenAPI spec and generated client are up to date": the client diff gains a `@summary`); api, web green | https://github.com/pedram-kh/prodmee-platform/actions/runs/43122860239 |

Step conclusions, log excerpts and the branch deletion are in `P0-02-break-reverts.md`.
`git ls-remote origin` after the deletion lists only `HEAD`, `main` and `chunk/p0-01-repo-skeleton`.

## S7 — docs

- `04-API-DESIGN.md`: a new "Contract" section (spec and client locations, writing code Scramble can
  read, the checks).
- `07-TESTING.md`: API and storage contract rows, CI, the SeaweedFS CORS caveat, and CI
  break-reverts.
- `CLAUDE.md` §7 (from S2/S5): exact commands, CI jobs, how `main` moves.
- The change log (P0-02 Landed, not pushed), resumption Part 2, and tech debt (TD-001 and TD-002
  closed; TD-006 stays open per P2; TD-007 and TD-008 added).

## For Pedram

- **P4:** Settings → Actions → General → enable "Require actions to be pinned to a full-length commit
  SHA".
- **Optional:** `docker volume rm prodmee_minio-data` removes the old MinIO data volume.

_Provenance: drafted by Claude Code, reviewed read-only by Claude_

## Post-close addendum — 2026-11-12 (recorded in P0-03, STANDARDS §1.7)

- **P4 applied.** Pedram switched on "require actions pinned to a full-length commit SHA". Verified
  read-only: `gh api repos/pedram-kh/prodmee-platform/actions/permissions` →
  `{"enabled":true,"allowed_actions":"all","sha_pinning_required":true}`.
- **A defect this chunk shipped.** `api/config/scramble.php` (published in S3) referenced
  `Dedoc\Scramble\OpenApiVersion`, a class from the dev-only Scramble package. The API could not boot
  without dev packages, and no P0-02 gate covered it, because every job installs dev dependencies.
  Found by the P0-03 inventory prototype and fixed in P0-03 S1. The P0-03 `image` job is the gate
  from now on (`P0-03-review.md`, "Honest limits" 1; break-revert BR5).
