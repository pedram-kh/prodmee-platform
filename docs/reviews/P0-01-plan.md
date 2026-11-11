# P0-01 Repository skeleton, local stack, empty apps — plan

Status: Cleared 2026-11-11 (rulings below) · 2026-11-11 · Author: Claude Code · Mode A (adds a route, new
translation keys, dependencies and services)
Inventory: `docs/reviews/P0-01-inventory.md`

## What we are building and why

- **What it does:** After this chunk, one command (`docker compose up -d`) starts the local services:
  database, cache, file storage and a mail catcher. Two more commands start an empty Laravel API and
  an empty Vue web app. The web app has one page. It asks the API "are you healthy?" and shows, in
  English or Spanish, whether the database, Redis and file storage are working. Nothing a user would
  call a feature exists yet. This is the floor every later chunk stands on.
- **How it works:**
  - The repository gets three folders beside `docs/`: `api/` (Laravel 13 on PHP 8.4), `web/` (Vue 3
    with TypeScript) and `infra/` (empty until Terraform arrives in P0-03).
  - Docker Compose runs Postgres 16, Redis, MinIO (a local stand-in for Amazon S3, with its bucket
    created automatically) and Mailpit.
  - The API has one route, `GET /api/v1/health`. It checks each service and answers "ok" or
    "failing" for each, with no error details.
  - Tests run on the same Postgres as development, in a separate test database.
  - Every check named in `CLAUDE.md` §7 gets a real script: tests, static analysis, formatting,
    typecheck, lint, translation parity. The API-client generator is a placeholder until P0-02 (P7).
- **Why this way:**
  - Postgres everywhere, tests included, because SQLite hid real failures before (A11). The old
    platform tests on SQLite (inventory I3).
  - Real local stand-ins (MinIO, Mailpit) so file and mail code is exercised for real, not only
    mocked.
  - For running the API itself, I recommend **on your Mac (PHP 8.4 is already installed), not in
    Docker** (question P1). It is faster to run tests, and the production Docker image is designed in
    P0-03, where it has to exist anyway. The alternative, a Docker image now, would be rebuilt for
    ECS in P0-03 and would drift from it in the meantime.
  - All gates exist from the first commit, so later chunks never have to retrofit them.
- **What it does not do yet:**
  - No CI (P0-02).
  - No AWS or Terraform (P0-03).
  - No users table, login, companies or any feature (phase 1). No Horizon, Sanctum or Pennant.
  - No real OpenAPI client generation: `api:generate` is a placeholder until P0-02 (see P7).
  - No Playwright (`npm run e2e` is not created; see P6).
  - No design tokens ported (phase 1).
- **Risk:** PROD-DATA RISK: NONE (line below). Other risks:
  - Port clashes with other stacks on your Mac. Ports 1025, 8025, 5435, 6380 and 9011 are already in
    use (P3).
  - Your Mac's PHP has no Redis extension (P2).
  - Dependencies added in this chunk are listed below for clearance (CLAUDE.md §4).

PROD-DATA RISK: NONE — new repository, empty local databases only, no migration writes a row, no
environment exists, the old platform is not touched.

## Locked decisions (copied from the kickoff)

D1 monorepo layout · D2 PHP 8.4 / Laravel 13 / Pest / Larastan / Pint / Postgres 16 only /
`app/Domain/` with README · D3 Vue 3 + TS + Vite + Pinia + Router + vue-i18n (en, es), ESLint,
Prettier, Vitest, Node LTS in `.nvmrc`, folders `src/doors|shared|api|i18n`, one placeholder health
page in EN and ES · D4 Compose with Postgres 16, Redis, MinIO with bucket, Mailpit; API placement =
P1 · D5 `GET /api/v1/health` reporting database, Redis and storage, with a Pest test on Postgres ·
D6 no application tables; default migrations per P5 · D7 scripts exactly as CLAUDE.md §7 · D8 only
`.env.example` committed; no real `.env` is created, edited or read by me · D9 old platform read-only,
nothing copied · D10 no CI, Terraform, feature, table or auth.

**D8 in practice.** Laravel needs a `.env` to boot locally. I will not create one. Pedram runs one
documented command, `cp api/.env.example api/.env && php artisan key:generate`, and I never open the
result. Tests do not need a `.env`: `phpunit.xml` sets every value, including a fixed test-only
`APP_KEY`. The web app needs no `.env`, because the Vite dev server proxies `/api` to the API.

## Dependencies to be added (for clearance)

**API (composer):**
- Runtime: `laravel/framework ^13`, `laravel/tinker`, `league/flysystem-aws-s3-v3 ^3`, plus the
  Redis client from P2 (`predis/predis ^3` only if P2 = B).
- Dev: `pestphp/pest ^4`, `pestphp/pest-plugin-laravel ^4`, `larastan/larastan ^3`, `laravel/pint`,
  and the skeleton's defaults (faker, mockery, collision, pail).

**Web (npm):**
- Runtime: `vue`, `vue-router`, `pinia`, `vue-i18n`.
- Dev: `vite`, `@vitejs/plugin-vue`, `typescript`, `vue-tsc`, `@vue/tsconfig`, `vitest`,
  `@vue/test-utils`, `jsdom`, `eslint`, `eslint-plugin-vue`, `typescript-eslint`,
  `@vue/eslint-config-typescript`, `@vue/eslint-config-prettier`, `prettier`.

**Compose images, pinned by tag:** `postgres:16-alpine`, `redis:7-alpine`, `minio/minio` and
`minio/mc` (pinned to a dated release tag), `axllent/mailpit` (pinned).

Exact versions are recorded in the lock files and listed in the review.

## Sub-steps (each one ends green on its own)

### S1 — Local stack and repository skeleton
- `docker-compose.yml` at the root:
  - `postgres` 16 with databases `prodmee` and `prodmee_test`, created by an init script in
    `docker/postgres/init/`.
  - `redis` 7.
  - `minio`, plus a one-shot `minio-init` (`mc`) that creates the bucket `prodmee-local` and exits.
  - `mailpit`.
  - Healthchecks on each service, a named volume for each data store, and host ports per P3. The
    credentials are fixed, local-only values written in the Compose file. They are not secrets and no
    `.env` is involved.
- `infra/README.md`: "Terraform arrives in P0-03".
- Root `README.md`: what the repository is, and the local setup in five lines.
- **Green when:** `docker compose up -d` brings every service to healthy, `minio-init` exits 0, and the
  bucket is listed by `mc ls`. Output goes in the review.

### S2 — Empty Laravel API
- `api/`: fresh Laravel 13 skeleton with `"php": "^8.4"` in `composer.json`.
- Remove the default migrations and the `User` model and factory per P5.
- Add Pest (convert the skeleton's example tests), Larastan (`phpstan.neon`, level per tracked item
  T2), and `pint.json` (Laravel preset).
- `phpunit.xml` points at Postgres `prodmee_test` on the Compose port, Redis DB 15, and the MinIO
  bucket. It has no SQLite lines.
- Composer scripts: `test` (Pest), `analyse` (Larastan, no path filters), `format` (Pint, writes) and
  `format:check` (Pint `--test`, the version CI will use).
- `app/Domain/README.md`: what goes here (02-CONVENTIONS), and that it is empty until phase 1.
- `api/.env.example`: every key the app reads, with local Compose values. No real secrets. `APP_KEY`
  is empty.
- **Green when:** `composer test`, `composer analyse` and `composer format:check` all pass, and
  `php artisan migrate:status` against the test DB shows only what P5 keeps.

### S3 — Health endpoint `GET /api/v1/health`
- Route file `routes/api.php` with the `v1` prefix.
- A thin controller `app/Http/Controllers/V1/HealthController.php`. The three checks live in
  `app/Support/Health/` (`DatabaseCheck`, `RedisCheck`, `StorageCheck`). This is outside
  `app/Domain/`, per D2's "no domain code yet". See T3.
- Checks:
  - Database: `select 1` on the default connection.
  - Redis: `PING`.
  - Storage: a non-writing check that the configured bucket exists (S3 `HeadBucket`), so health
    never creates objects.
- Each check has a short timeout and catches its own exceptions. The response never contains
  exception messages, hosts or credentials.
- Response shape and status code per P4. The recommended shape follows 04-API-DESIGN's envelope:
  `{"data":{"status":"ok|failing","checks":{"database":"ok|failing","redis":"ok|failing","storage":"ok|failing"}}}`.
- Rate limit: none in P0-01. Tracked as T4.
- **Green when:** the S3 tests below pass on Postgres, and `curl localhost:<port>/api/v1/health`
  returns all ok against the running stack. Output goes in the review.

### S4 — Empty Vue web app with the health page
- `web/`: Vite + Vue 3 + TypeScript (strict), Vue Router, Pinia, vue-i18n.
- Folders `src/doors/`, `src/shared/`, `src/api/` and `src/i18n/`, each with a README line where
  empty.
- `.nvmrc` with the Node LTS from P9.
- `src/api/health.ts`: a hand-written typed `fetch` call, the only network code. It carries a header
  comment saying the generated client replaces it (tech-debt row TD-001).
- `src/shared/health/HealthPage.vue`: shows overall and per-check status, a loading state, and an
  "API unreachable" state. A language switch toggles EN and ES.
- `src/i18n/en.json` and `es.json` hold the keys listed below.
- Vite dev proxy: `/api` goes to the API port.
- ESLint flat config (vue + typescript-eslint + prettier), `.prettierrc`, and Vitest with jsdom.
- npm scripts in `web/package.json`:
  - `dev`, `build`
  - `typecheck` (`vue-tsc --noEmit`)
  - `lint` (`eslint .`, no `--fix`)
  - `format` (Prettier `--write`) and `format:check`
  - `test` (`vitest run`)
  - `api:generate` (placeholder: prints "API client generation arrives in <chunk per P7>" and exits 0)
  - `i18n:check` (a small Node script, `web/scripts/i18n-check.mjs`, that compares the key sets of
    every locale file and exits 1 on any difference or empty value)
- **Green when:** `npm run typecheck`, `npm run lint`, `npm run format:check`, `npm run test` and
  `npm run i18n:check` all pass, and the page shows all checks ok in EN and ES against the running
  stack. Screenshots, desktop and phone width, go in the review.

### S5 — Docs
- `CLAUDE.md` §7 gets the exact commands as built, including the P6 outcome for `i18n:check` and
  `e2e`, and is re-dated.
- `docs/reviews/change-log.md`: P0-01 Landed.
- `docs/tech-debt.md`: TD-001 (hand-written health client) and any others raised.
- `RESUMPTION-TEMPLATE.md` Part 2.
- `P0-01-review.md` and `P0-01-break-reverts.md` with verbatim output.
- **Green when:** the full gate board passes at the docs commit.

## Tests (by name)

**API, Pest on Postgres** (`api/tests/Feature/HealthTest.php`):
1. `health reports ok for every check when all services are up`
2. `health reports the database as failing when the database is unreachable`: the test points the
   connection at a closed port.
3. `health reports redis as failing when redis is unreachable`
4. `health reports storage as failing when the bucket does not exist`
5. `health returns the status code for a failing check` (per P4)
6. `health never leaks exception messages or hosts`: asserts the body contains only the allowed keys
   and values.
7. `health is reachable without authentication`
8. `tests run on postgres` (`api/tests/Feature/TestDatabaseTest.php`): asserts the driver is `pgsql`
   and the database is `prodmee_test`. This guards A11.

**API, Pest architecture** (`api/tests/ArchTest.php`):
9. `app/Domain contains no PHP classes yet`: replaced when phase 1 adds domains.
10. `migrations contain no row writes`: no `DB::table(...)->insert|update|delete`, `::create(`,
    `->save(` or `DB::statement('insert` in `database/migrations`. STANDARDS §2.2 and §4.6, seeded
    now while there are almost no migrations.
11. `no debug calls in app` (`dd`, `dump`, `ray`, `var_dump`).

**Web, Vitest:**
12. `HealthPage shows ok for every check` (`src/shared/health/HealthPage.spec.ts`, API module mocked)
13. `HealthPage shows the failing check`
14. `HealthPage shows the unreachable state when the request fails`
15. `HealthPage renders in Spanish`: switches the locale and asserts the `es` strings.
16. `i18n-check fails when a key is missing in one locale` (`scripts/i18n-check.spec.ts`, fixture
    files)
17. `i18n-check fails when a value is empty`
18. `i18n-check passes when locales match`

**Break-reverts (logged verbatim in `P0-01-break-reverts.md`):**
- BR1: make `DatabaseCheck` always return ok. Test 2 must fail. Revert.
- BR2: return the exception message in the response. Test 6 must fail. Revert.
- BR3: set `DB_CONNECTION=sqlite` in `phpunit.xml`. Test 8 must fail. Revert.
- BR4: add `DB::table('x')->insert([])` to a migration. Test 10 must fail. Revert.
- BR5: delete one key from `es.json`. `npm run i18n:check` must exit 1. Revert.
- Each ends with `git diff --stat` empty.

## Translation keys (new, EN and ES)

| Key | en | es |
|---|---|---|
| `app.name` | Prodmee | Prodmee |
| `locale.en` | English | English |
| `locale.es` | Español | Español |
| `locale.label` | Language | Idioma |
| `health.title` | System status | Estado del sistema |
| `health.loading` | Checking… | Comprobando… |
| `health.unreachable` | The API cannot be reached. | No se puede conectar con la API. |
| `health.overall.ok` | All systems working | Todo funciona correctamente |
| `health.overall.failing` | Some systems are failing | Algunos sistemas fallan |
| `health.status.ok` | OK | Correcto |
| `health.status.failing` | Failing | Con fallos |
| `health.check.database` | Database | Base de datos |
| `health.check.redis` | Cache and queues (Redis) | Caché y colas (Redis) |
| `health.check.storage` | File storage | Almacenamiento de archivos |
| `health.retry` | Check again | Volver a comprobar |

Language names stay in their own language in both locales, which is the usual convention for a
language switch.

## Plan questions

**P1 — Where the API runs locally.**
- A) On the host: `php artisan serve` with PHP 8.4.27 (already installed). Only the services run in
  Docker. Tests connect to the Docker Postgres through the mapped port.
- B) In Docker: a dev image (PHP 8.4 with the needed extensions) as a Compose service. Tests run with
  `docker compose exec api composer test`.
- C) Both: Compose service optional (profile), host as default.
- D) Your judgment.
- **Recommendation: A.** It is the fastest test loop, needs no dev image to maintain, and avoids a
  second Dockerfile that would drift from the ECS image designed in P0-03. Cost: each developer
  machine needs PHP 8.4 plus extensions. Your Mac has `pdo_pgsql`, `intl`, `mbstring`, `bcmath` and
  `zip`, but no `redis` (see P2). Revisit when there is a second developer or CI (P0-02 runs on a PHP
  runner with service containers, which matches A).

**P2 — Redis client** (the host PHP has no `redis` extension).
- A) phpredis: you run `pecl install redis` once on your Mac. The P0-03 production image installs the
  extension too.
- B) predis: a pure-PHP composer package, nothing to install on the host. Switching later is one
  config value (`REDIS_CLIENT`).
- C) Your judgment.
- **Recommendation: A.** Local, CI and production use the same client, and phpredis is Laravel's and
  Horizon's default and faster. The cost is one command on your machine. If P1 = B, this question
  goes away (the dev image has the extension), and the answer is A.

**P3 — Host ports.** In use on your Mac right now: 1025, 8025 (another mail catcher), 5435, 6380, 9011,
9100, 5000, 7000.
- A) Fixed project-specific ports: Postgres `5440`, Redis `6390`, MinIO API `9020` and console `9021`,
  Mailpit SMTP `1030` and UI `8030`, API `8010`, web `5180`.
- B) Defaults (5432, 6379, 9000, 1025/8025, 8000, 5173), accepting clashes.
- C) Your choice of ports.
- **Recommendation: A.** No clashes with what is running today, and the numbers are easy to
  recognise. They are written once in `docker-compose.yml`, `.env.example`, `phpunit.xml` and
  `vite.config.ts`.

**P4 — Health response when a check fails.**
- A) HTTP `503` with the same `{"data":{…}}` body whenever any check is failing, `200` when all are
  ok.
- B) Always `200`; the status is only in the body.
- C) `200` from `/health`, plus a separate liveness route later for the load balancer.
- D) Your judgment.
- **Recommendation: A.** Monitors and the P0-03 load balancer can read the status code without
  parsing the body. If a load balancer must not drain the API when Redis blips, P0-03 adds a plain
  liveness path then. The body keeps the success envelope even on 503, because this is a status
  report, not an error. This is an exception to 04-API-DESIGN's error shape, to be recorded there.

**P5 — Laravel's default migrations (D6).**
- A) Remove all of them: `users`, `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`,
  `job_batches`, `failed_jobs`. Also remove the `User` model and `UserFactory`. `migrate` then
  creates only Laravel's `migrations` table.
- B) Remove users, password reset and sessions, but keep `cache`/`jobs`/`failed_jobs`.
- C) Your judgment.
- **Recommendation: A.**
  - `users` is designed in phase 1 with UUIDv7.
  - Password reset never applies (passwordless login).
  - Sessions are not used (Sanctum bearer tokens).
  - Cache and queues go to Redis, so their database tables would be dead weight.
  - `failed_jobs` is decided when Horizon arrives in phase 1, where the failed-job store is a real
    choice.

  `config/auth.php` still names `App\Models\User` as the provider model. It is never resolved in
  P0-01 because there are no auth routes, and phase 1 replaces it. Recorded as T5.

**P6 — Scripts that cannot run exactly as CLAUDE.md §7 lists them.** §7 has `npm run i18n:check` and
`npm run e2e` at the repository root, but there is no root Node project.
- A) Run both from `web/` (`cd web && npm run i18n:check`). Update §7 to say so. `e2e` is marked
  "arrives with Playwright in <chunk>" and is not created now.
- B) Add a root `package.json` that only forwards to `web/` (`npm --prefix web run i18n:check`), so
  §7 stays word for word.
- C) Your judgment.
- **Recommendation: A.** It means one Node project instead of two, and D7 allows renaming as long as
  §7 is updated in the docs commit. Playwright is not in D3 and not in P0-01's scope. When it lands
  is your call; the phase 0 CI list does not include e2e.

**P7 — When `api:generate` becomes real (Scramble + a TypeScript generator).**
- A) Keep it a placeholder in P0-01. It becomes real in P0-02, together with the CI gate "OpenAPI
  client up to date", which needs a real generator to check.
- B) Make it real now, for the health endpoint only.
- C) Defer to phase 1.
- **Recommendation: A.** D7 says placeholder, and P0-02 is where the "client up to date" gate is
  required (PHASES phase 0). Doing both together means the gate checks something real from its first
  run. The health page uses the hand-written `src/api/health.ts` until then (TD-001).

**P8 — Branching for the P0-01 build commits.** 02-CONVENTIONS says chunk work happens on
`chunk/<id>-<slug>`, while the docs commits so far went to `main` as you instructed.
- A) Build on `chunk/p0-01-repo-skeleton`. Nothing is pushed until cleared. After clearance, push the
  branch and fast-forward `main`.
- B) Build on `main` locally. Nothing is pushed until cleared.
- **Recommendation: A**, because it matches 02-CONVENTIONS and keeps `main` releasable. P0-01 has no
  CI yet, so the difference is small, but the habit starts here.

**P9 — Node version for `.nvmrc`.** Your Mac has Node 22.23.4. Node 26 is the current Active LTS
(since October 2026), and Node 24 is in maintenance LTS.
- A) Pin Node 26. You run `nvm install 26` once.
- B) Pin Node 24.
- C) Pin Node 22 to match your Mac today.
- **Recommendation: A.** D3 says "current Node LTS", and starting on the newest LTS gives the longest
  runway. I will confirm the exact LTS line on nodejs.org at build time and stop if it is not 26.

## Open items I am tracking but not asking about

- **T1:** the MinIO bucket is created by a `minio/mc` one-shot container. The MinIO server image
  cannot create buckets from environment variables alone.
- **T2:** Larastan starts at level `max`. On an empty codebase the strictest level costs nothing,
  and lowering it later needs a recorded decision.
- **T3:** the health checks live in `app/Support/Health/`, not `app/Domain/Platform/`, because D2 says
  no domain code yet. If you would rather have Health as the first Platform domain code, it is a
  folder move.
- **T4:** `/api/v1/health` has no rate limit in P0-01, because there is no environment. P0-03 adds a
  throttle before staging is public.
- **T5:** `config/auth.php` names a `User` model that does not exist until phase 1.
- **T6:** the test database `prodmee_test` is separate from the dev database `prodmee`, so running
  tests never wipes local dev data.
- **T7:** `.gitignore` already covers `.env*` except `.env.example`, `vendor/`, `node_modules/`,
  build output, `.terraform/`, `*.tfstate*` and `.DS_Store`. It was committed in P0-00.
- **T8:** inventory premises 5 (cost unit), 6 (legacy showcase deep links) and 7 (deleting OTP codes)
  are raised for phase 1/2/8 and are not acted on here.

## Deploy-log entry

deploy-log entry: none (no environment yet).

## Rulings

Cleared to build on 2026-11-11 by Claude (CTO), relayed by Pedram.

- **P1 = A**: the API runs on the host.
- **P2 = A**: phpredis. Pedram runs `pecl install redis`.
- **P3 = A**: project-specific ports.
- **P4 = A**: 503 with the success envelope when any check fails.
- **P5 = A**: remove every default migration, plus the `User` model and factory.
- **P6 = A**: `i18n:check` runs from `web/`, `e2e` is not created, CLAUDE.md §7 is updated.
- **P7 = A**: `api:generate` stays a placeholder until P0-02.
- **P8 = A**: the build happens on `chunk/p0-01-repo-skeleton`.
- **P9 = A**: Node 26. Pedram runs `nvm install 26`. Confirm the LTS line on nodejs.org and stop if it
  is not 26.
- T1–T8 accepted as written.

Conditions:
- **C1.** Fix the plan: the opening said `api:generate` is a placeholder "until P1". It is P0-02 (P7).
  Fixed above.
- **C2.** MinIO: before S1, check whether the `minio/minio` and `minio/mc` images are still published
  and maintained. If not, pin the last available tag for LOCAL use only, add a tech-debt row, and
  propose a maintained S3-compatible replacement in the review. Do not switch without asking.
- **C3.** Add a tech-debt row: P0-03 must give the load balancer a shallow liveness route, separate from
  `/api/v1/health`, so a Redis or storage blip does not drain the API.
- **C4.** `.env.example`: `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, `SESSION_DRIVER=array`
  (stateless API).
- **C5.** In the S5 docs commit, also:
  - `00-MASTER-ARCHITECTURE.md`: correct the statements overturned by inventory premises 1–3. Ported
    code needs new Pest tests and Larastan. S3 and SES must be set up again in the new AWS account.
    P0-03 infrastructure is a new design, not an extension.
  - `04-API-DESIGN.md`: record the health endpoint exception (503 with the success envelope).
  - `03-DATA-MODEL.md` §15: add the open question "usage cost unit: whole minor units lose
    precision; proposed: micro-units" (premise 5).
  - `MIGRATION-PLAN.md` §8: add an open question on legacy showcase deep links through
    `legacy_id_map` (premise 6), and note that hard-deleting superseded login codes is accepted
    (premise 7).
- **C6.** Append these rulings and conditions to this file under "Rulings". Done here.
- **Build instruction:** build S1–S5 on `chunk/p0-01-repo-skeleton`, each sub-step green. Write
  `P0-01-review.md` and `P0-01-break-reverts.md` with verbatim output and screenshots. Make the
  feature commit, then the docs commit. Do NOT push. Stop and report the two SHAs.
