# P0-03 Production image, smoke-tested in CI — plan

Status: Cleared for S1–S6 2026-11-12 (rulings below) · Author: Claude Code · Mode A (a new route, CI
gates, a container image, new dependencies)
Inventory: `docs/reviews/P0-03-inventory.md`

## What we are building and why

- **What it does:**
  - After this chunk, every push builds the exact container the API will run in production, starts
    it against throwaway Postgres, Redis and S3 services, and checks that it answers "healthy".
  - It also builds the web app for production and checks the result loads.
  - Nothing is uploaded anywhere and no server exists yet. That waits for the Staging chunk at the end
    of phase 2, per your decision of 2026-11-12.
  - The API gets a second, very light route (`/api/v1/live`) that only says "I'm running". The future
    load balancer will use it, so a short Redis or storage outage doesn't take the whole API offline.
  - Phase 0 ends here; phase 1 starts next.
- **How it works:**
  - A recipe (`api/Dockerfile`) builds the API image in two stages:
    1. Installs the PHP packages, production ones only.
    2. Copies them into a slim runtime with PHP 8.4 and FrankenPHP, a web server with PHP built in,
       and runs as an ordinary user, not root.
  - A start-up script inside the image:
    - refuses to start if a required setting is missing;
    - lets the same image run as the web server, the background worker, or a one-off command such as
      migrations;
    - never runs migrations by itself.
  - A new CI job, `image`, builds the image, runs the migrations as their own step, starts it, and
    checks the health and liveness routes. It also checks that a missing setting stops the container,
    and that a broken Redis is reported as failing.
- **Why this way:**
  - **Image first, AWS later.** Most "it worked on my machine" surprises are in the image, not in
    AWS: missing extensions, dev packages, file permissions, configuration read from files. The
    prototype already found one: the API **does not boot** without dev packages today, because of a
    Scramble setting from P0-02 (inventory, premise 1). Catching that now costs nothing; on staging it
    would have been a failed deploy.
  - **FrankenPHP, not nginx + php-fpm.** One process per container instead of two plus a supervisor
    (the old platform's setup). Simpler to run and to read. The alternative was rejected because the
    orchestrator can't see a crashed php-fpm behind a still-running nginx.
  - **One image, several roles.** Web and worker get identical code and extensions.
- **What it does not do yet:**
  - No AWS, Terraform, registry or deploy (the Staging chunk, end of phase 2).
  - No rate limit on the health route (staging).
  - No Horizon, Poppler or image libraries (later phases).
  - The worker role is only started and stopped; it has no jobs to run yet.
- **Risk:**
  - PROD-DATA RISK: NONE (line below).
  - Deployment surprises that only AWS can show (networking, IAM, secrets) are found later. That is
    the accepted cost of your decision, reduced by this chunk.
  - Actions minutes: one more job of a few minutes per push.

PROD-DATA RISK: NONE — no environment exists or is created; images are built and discarded in CI;
locally, only the empty Compose stack is used.

## Locked decisions (copied from the kickoff)

D1 branch `chunk/p0-03-image`, nothing pushed until cleared · D2 multi-stage PHP 8.4 API image,
production dependencies only, non-root, no secrets or `.env`, configuration from environment only,
pinned bases, one image for web and later worker (how = P1) · D3 web `npm run build` served as static
files, smoke-test serving = P2 · D4 CI job `image`: build, start against the service containers,
migrations as an explicit step, `/api/v1/health` 200 all ok, `npm run build` fails on errors, no
registry push · D5 liveness route closing TD-003, path = P3, route test and spec updated · D6 database
and Redis connect timeouts, no `X-Powered-By` (rate limit stays open) · D7 PHASES, architecture
decision, tech debt, services, ACTIVE-PHASE · D8 no Terraform, AWS, registries, deploy workflows,
features or tables.

## Dependencies, images and actions to be added (for clearance)

- **Base images,** pinned by tag **and digest** (resolved 2026-11-12, re-verified on the build day):
  - `composer:2.11.2@sha256:5bcb28b8d0edc4091125f8218f9d088f998bdfc843f8fbb9a4beb4dcd8625684`
    (build stage only).
  - `dunglas/frankenphp:1.13.5-php8.4.27-trixie@sha256:08af88488ce218936d530b80f6f55dc2afe4d0d91f13f9e6ae350a9e7752128e`
    (runtime, if P4 = A).
- **PHP extensions** added in the image with the base's `install-php-extensions`: `pdo_pgsql`,
  `redis`, `opcache`, `intl`, `pcntl` (inventory I2).
- **Actions** (pinned by SHA, required by the repository setting):
  - `docker/setup-buildx-action` v4.4.1 → `f87e5991a6d7451dcb8d9637bfbc97413f497069`
  - `docker/build-push-action` v7.4.0 → `c3c9e263c25d99ce0380d002d59b67737d91b0dc`
- **No new composer or npm packages.**

## Sub-steps (each one ends green on its own)

### S1 — The API boots without dev packages (a P0-02 defect)

- Remove `'openapi_version' => OpenApiVersion::V3_1` and its `use` line from
  `api/config/scramble.php`. Scramble's own default is the same version, so the spec is unchanged.
- **Green when:**
  - All P0-02 gates pass and `scripts/check-contract.sh` shows no diff.
  - In a scratch copy, `composer install --no-dev` followed by `php artisan about` exits 0. The image
    job keeps this true from S4 on.

### S2 — Health hardening (D6, part of TD-004)

- **Database connect timeout:** `connect_timeout` on the `pgsql` connection (env `DB_CONNECT_TIMEOUT`,
  default 3 s). I verify on the build day that Laravel's Postgres connector passes it into the DSN; if
  it doesn't, I set it through PDO options and say so in the review.
- **Redis connect timeout:** `timeout` and `read_timeout` on the Redis connections (env
  `REDIS_TIMEOUT`, default 2 s).
- **`X-Powered-By` and `Server` headers:** `expose_php = Off` in the image's `php.ini`, and
  `header -Server` in the Caddyfile. These are image settings, so the image job checks them (S5),
  not Pest.
- **Green when:** the new timeout tests (below) pass and every P0-02 gate passes.

### S3 — Liveness route (D5, P3), closing TD-003

- `GET /api/v1/live` returns `200 {"data":{"status":"ok"}}` and touches no database, Redis or storage.
  A thin invokable controller with no checks.
- The `RoutesTest` expectation becomes `['api/v1/health', 'api/v1/live']`.
- The spec and client are regenerated. `OpenApiTest` gains `/live` assertions.
- **Green when:** all API and web gates pass and `scripts/check-contract.sh` is clean.

### S4 — The API image (D2, P1, P4)

- `api/Dockerfile`, multi-stage:
  1. **`vendor` stage** (`composer:2.11.2@…`):
     - `composer install --no-dev --no-scripts --no-autoloader`, then the source, then
       `dump-autoload --optimize --classmap-authoritative --no-dev`.
     - **A dev-package guard** that fails the build if `vendor/composer/installed.php` reports
       `dev => true` or any package with `dev_requirement => true`.
  2. **`runtime` stage** (`dunglas/frankenphp:…-trixie@…`):
     - Installs the extensions; adds user `app` (uid 10001).
     - `php.ini` with production values (`expose_php=Off`, OPcache on, `display_errors=Off`), and a
       Caddyfile with no `Server` header.
     - Copies the app owned by root (read-only to `app`). Only `storage/` and `bootstrap/cache/` are
       owned by, and writable by, `app` (T7).
     - `USER app`, `EXPOSE 8080`, `HEALTHCHECK` none (the orchestrator's job), `ENTRYPOINT
       ["/usr/local/bin/prodmee-entrypoint"]`, `CMD ["web"]`.
- `api/docker/entrypoint.sh`:
  - **Required variables.** For the roles `web`, `worker` and `migrate`, it checks `APP_KEY`,
    `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `REDIS_HOST`, `AWS_BUCKET` and
    `AWS_DEFAULT_REGION`. It prints every missing name (never a value) and exits 64.
  - **Then the role:**
    - `web`: `php artisan optimize`, then `exec frankenphp run --config /etc/frankenphp/Caddyfile`.
    - `worker`: `php artisan optimize`, then `exec php artisan queue:work redis --sleep=1 --tries=3`.
      Horizon replaces this in phase 1.
    - `migrate`: `exec php artisan migrate --force --no-interaction`.
    - `artisan …`: passes through to `php artisan`.
    - Anything else: exit 64 with usage.
  - **No migrations on boot.** No `|| true` anywhere.
- `api/.dockerignore`: `.git`, `vendor`, `tests`, `openapi`, `.env*` except `.env.example`, storage
  caches, `node_modules`.
- **Green when:**
  - `docker build` succeeds locally.
  - The image has no `vendor/pestphp`, `vendor/dedoc` or `vendor/larastan`.
  - `id -u` in the container is 10001.
  - `scripts/smoke-image.sh` (S5) passes locally against the Compose stack.

### S5 — Smoke scripts (D3, D4, P2)

- **`scripts/smoke-image.sh`,** the one definition, used by CI and locally. It takes the image tag
  and the host the services are on: `127.0.0.1` with `--network host` in CI, and
  `host.docker.internal` on macOS. Checks:
  1. **Missing variable:** the container started without `APP_KEY` exits non-zero, and the log names
     `APP_KEY`.
  2. **Migrations:** `migrate` exits 0 (explicit step).
  3. **Web role, all up:**
     - `GET /api/v1/live` → 200.
     - `GET /api/v1/health` → 200 with all three checks `ok` (exact body).
     - The response has **no** `X-Powered-By` and **no** `Server` header.
  4. **Web role, Redis pointed at a closed port:** `/api/v1/health` → 503 with
     `redis: failing`, and `/api/v1/live` still → 200.
  5. **Worker role:** starts and is still running after 5 s. Then it is stopped.
  6. **Image facts:** runs as a non-root uid; no dev packages in `vendor/`.

  Every container is removed on exit, including on failure.
- **`scripts/smoke-web.sh`** (P2 = A):
  - `npm run build` (fails on any error).
  - `vite preview` on a spare port, serving `dist/`.
  - `GET /` → 200 HTML containing the app root.
  - One hashed asset from `index.html` → 200.
  - `GET /some/deep/link` → 200 `index.html` (SPA fallback, which CloudFront will do later).
- **Green when:** both scripts pass locally.

### S6 — CI job `image` (D4)

- **Job `image` in `ci.yml`:**
  - The same three service containers as `api`.
  - `docker/setup-buildx-action`, then `docker/build-push-action` with `load: true`, `push: false`,
    `cache-from: type=gha`, `cache-to: type=gha,mode=max`, tag `prodmee-api:ci`.
  - `setup-node` and `npm ci`, then `scripts/smoke-image.sh prodmee-api:ci 127.0.0.1` and
    `scripts/smoke-web.sh`.
  - `timeout-minutes: 20`, `permissions: contents: read` (inherited). No registry login, no secrets.
- **Local validation:** actionlint plus shellcheck (as in P0-02); both smoke scripts run locally.
- **Green when:** actionlint is clean and the scripts pass locally. **The real CI run is proven after
  clearance** (P6).

### S7 — Docs (D7)

- **`PHASES.md`:**
  - Phase 0 ends with P0-03: Terraform, the staging deploy and the restore rehearsal are removed;
    "image built and smoke-tested in CI" is added.
  - Phase 1 and 2 exits become "proven locally and in CI".
  - New last chunk of phase 2, **"Staging"**: Terraform (VPC, RDS, ElastiCache, S3, CloudFront, ECS
    api and worker, SES, Secrets Manager), the first deploy, the restore rehearsal, error tracking,
    and the health rate limit.
  - Phases 3–7 keep "on staging".
- **`00-MASTER-ARCHITECTURE.md`:** decision **A13**, "No AWS until the end of phase 2". Reason: the
  cost of an idle environment while there is one developer and nothing to show. Accepted risk:
  deployment surprises found later. Mitigation: the image job. §14's staging sentence is aligned.
- **Tech debt:**
  - TD-003 closed.
  - TD-004 narrowed to the rate limit, triggered by "Staging chunk, end of phase 2".
  - TD-007 re-triggered to "Staging chunk, end of phase 2".
- **`services.md`:** AWS, SES, domain and error tracking become "needed by the Staging chunk". SES
  production approval takes days, so the AWS account should be opened a few weeks before.
- **`04-API-DESIGN.md`:** `/api/v1/live`. **`07-TESTING.md`:** the image and web smoke tests.
  **`CLAUDE.md` §7:** the image commands.
- **P0-02 P4 recorded as applied** (`sha_pinning_required: true`, verified read-only).
- The change log, resumption Part 2, `P0-03-review.md` and `P0-03-break-reverts.md`.
- **`ACTIVE-PHASE.md`:** stays Phase 0 until this chunk lands; the closing docs commit sets Phase 1.

## Tests (by name)

**API (Pest):**
1. `tests/Feature/LiveTest.php`:
   - `live answers 200 with status ok`
   - `live does not touch the database, redis or storage`: all three are broken as in `HealthTest`,
     and the answer is still 200.
2. `tests/Feature/HealthTimeoutTest.php`:
   - `health reports the database as failing within the connect timeout when the host does not
     answer`: `DB_HOST` points at a non-routable address (`10.255.255.1`). Expects `failing` and a
     total time under 5 s.
   - `health reports redis as failing within the connect timeout when the host does not answer`:
     the same for Redis.
3. `RoutesTest`: `only the health and live routes are registered`.
4. `OpenApiTest`: `live documents 200 with status ok` (added), and the existing tests.
5. Existing: `HealthTest` **unedited**, `StorageContractTest`, `ArchTest`, `TestDatabaseTest`.

**Image and web smoke** (`scripts/smoke-image.sh`, `scripts/smoke-web.sh`; checks 1–6 and the web
checks above). Each check prints PASS or FAIL with what it saw, and the script exits 1 on the first
failure.

**Break-reverts (local, verbatim in `P0-03-break-reverts.md`):**
- BR1: the image built **with** dev packages (`--no-dev` removed in the Dockerfile). The build must
  fail at the dev-package guard.
- BR2: the required-variable check removed from the entrypoint. Smoke check 1 (missing `APP_KEY`)
  must fail.
- BR3: `RedisCheck` reports ok whatever happens. Smoke check 4 (Redis down → 503) must fail.
- BR4: `expose_php = On`. Smoke check 3's header assertion must fail.
- BR5: Scramble's enum back in `config/scramble.php`. The image build must fail (the S1 defect
  returns).
- BR6: `/api/v1/live` calls the database check. `live does not touch the database…` must fail.
- BR7: the database `connect_timeout` removed. The database timeout test must fail on time.
- BR8: `npm run build` given a TypeScript error. `scripts/smoke-web.sh` must exit 1.

**CI proof (P6):** a red `image` run from a scratch branch, if P6 = A.

## Translation keys

None. No user-facing strings change.

## Plan questions

**P1 — How one image runs as web, worker or a one-off command.**
- A) **A role argument handled by the image's start-up script:** `web` (default), `worker`,
  `migrate`, `artisan …`. The same script checks the required variables before any role.
- B) No script: the orchestrator overrides the full command (`frankenphp run …`,
  `php artisan queue:work …`). The required-variable check would then need to live in Laravel itself
  (a service provider that throws at boot in production).
- C) Your judgment.
- **Recommendation: A.** The commands live in one reviewed file in the repository, not in Terraform.
  The missing-variable check runs before PHP starts, so the error is clear and nothing half-boots.
  The ECS task definitions later only say `web` or `worker`.

**P2 — Serving the web build for the smoke test.**
- A) **`vite preview`** serves `dist/` on a spare port in CI. Checks: index, one hashed asset, and SPA
  fallback.
- B) An `nginx:alpine` container with an SPA fallback config.
- C) Build only, plus file assertions on `dist/`.
- **Recommendation: A.** In AWS the files are served by S3 and CloudFront, not by a server we own, so
  what we must prove is the build output, not a server. Vite's preview needs no new image or config.
  B would add an nginx config that never reaches production.

**P3 — The liveness route.**
- A) **`GET /api/v1/live`** → `200 {"data":{"status":"ok"}}`, no dependency checks. It is in the spec
  and the client like every other route.
- B) Laravel's built-in `GET /up` (as on the old platform). It returns an HTML page, sits outside our
  API and spec, and fires a `DiagnosingHealth` event.
- C) `GET /live` outside `/api/v1`, JSON, not in the spec.
- **Recommendation: A.** One envelope, one place (`routes/api.php`), documented and tested like the
  rest. The load balancer path is set in Terraform at the Staging chunk either way.

**P4 — Runtime base image.**
- A) **FrankenPHP on Debian trixie (glibc)**, 198 MB compressed (amd64).
- B) FrankenPHP on Alpine (musl), 66 MB compressed.
- **Recommendation: A.** FrankenPHP's documentation recommends glibc for performance, and Debian
  matches what most PHP extensions and Poppler (later) are built and tested on. The size difference
  costs pull time only, and CI caches it.

**P5 — Running the image locally.**
- A) `scripts/smoke-image.sh` with `--keep`: leaves the web container running on `127.0.0.1:8011`
  against the Compose stack for a manual look, and prints how to stop it.
- B) A Compose profile `image` with an `api` service built from `api/Dockerfile`.
- **Recommendation: A.** One path for CI and for you, and no second definition of the container's
  settings to keep in sync.

**P6 — Prove the `image` job red in CI** (as P0-02's D9 did for the other jobs).
- A) After the workflow is cleared, push a scratch branch with **(1)** the chunk tip (expect green),
  **(2)** the dev-package mutation (expect `image` red). Record both URLs, then delete the branch.
- B) Local break-reverts only. The chunk branch's own green run is the CI evidence.
- **Recommendation: A.** The dev-package guard and the boot without dev packages are the reason
  this job exists. A real red run proves CI uses them, at the cost of two runs of about 5 minutes.

## Open items I am tracking but not asking about

- **T1:** the image tag in CI is `prodmee-api:ci`. Nothing is pushed or kept after the job.
- **T2:** the smoke script uses `--network host` in CI (Linux) and `host.docker.internal` on macOS.
  The service ports are the same as Compose and `phpunit.xml`.
- **T3:** `php artisan optimize` runs at container start in the `web` and `worker` roles, because the
  configuration comes from the environment at run time and must not be baked in at build time. A
  failing `optimize` stops the container.
- **T4:** OPcache production values (`validate_timestamps=0`). Code never changes inside a running
  container.
- **T5:** Poppler, `gd`/`imagick` and Horizon are not added (inventory I2). Whether the worker gets
  its own image when Poppler arrives is decided then.
- **T6:** the image has no `HEALTHCHECK` instruction. The orchestrator (ECS, later) owns health, and
  uses `/api/v1/live` (TD-003 closed by S3).
- **T7:** `bootstrap/cache` and `storage` are writable by `app` only. The rest of `/app` is read-only
  to it. `optimize` writes into `bootstrap/cache`.

## Deploy-log entry

deploy-log entry: none (no environment yet).

## Rulings

Cleared to build S1–S6 on 2026-11-12 by Claude (CTO), relayed by Pedram.

- **P1 = A**: a role argument handled by the image's start-up script (`web`, `worker`, `migrate`,
  `artisan …`).
- **P2 = A**: `vite preview` serves the web build for the smoke test.
- **P3 = A**: `GET /api/v1/live`, in the spec.
- **P4 = A**: FrankenPHP on Debian trixie.
- **P5 = A**: `scripts/smoke-image.sh --keep` for running the image locally.
- **P6 = A**: CI proof on a scratch branch (green tip, then `image` red with dev packages), after
  workflow clearance.
- T1–T7 accepted.

Conditions:
- **C1.** Logging: the image defaults to `LOG_CHANNEL=stderr` (no log files inside the container).
  A smoke check: after the Redis-down health request, `docker logs` contains the "Health check
  failed" warning, and no host, password or exception message leaks into the HTTP response.
- **C2.** The entrypoint refuses to start (exit 64) when `APP_ENV=production` and `APP_DEBUG` is
  true. A smoke check and a break-revert for it.
- **C3.** Tech-debt rows for the Staging chunk: (a) an image vulnerability scan before the first
  deploy; (b) trusted proxies / forwarded headers behind the load balancer.
- **C4.** `HealthTimeoutTest`: if it is flaky or behaves differently on GitHub's runners, STOP and
  report. Do not loosen the assertion or skip it in CI without a ruling.
- **C5.** Base image digests and the two Docker action SHAs: the lookups are shown verbatim in the
  review, done on the build day (as P0-02 C1).
- **C6.** The review's "Honest limits" records that P0-02 shipped a config that could not boot
  without dev packages, and that no P0-02 gate covered it; the image job is the gate from now on.
- **C7.** These rulings appended here. Done.
- **Build instruction:** build S1–S6 on `chunk/p0-03-image`, each sub-step green. Commit, do NOT
  push, and STOP for the workflow clearance. S7 (docs) and the CI proof (P6) come after clearance.
