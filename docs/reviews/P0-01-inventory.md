# P0-01 inventory — the old platform, read-only

Status: v1 · 2026-11-11 · Author: Claude Code · Chunk: P0-01 (repository skeleton, local stack, empty apps)

PROD-DATA RISK: NONE — read-only reading of local source files; no database, S3 bucket or AWS account
was touched.

## Scope and method

- Source: `~/Desktop/PROJECT/Gullio/content.prodmee/` (the dot folder). The empty `content-prodmee/`
  (hyphen) folder was ignored, as Pedram instructed.
- All paths below are relative to `content.prodmee/`. `api/` = `prodmee-slate-api/`, `web/` =
  `prodmee-slate-web/`.
- Read-only: nothing was modified, nothing committed there. No `.env` file was opened in either repo,
  and neither was `.env.example`, to stay on the safe side of D9. Environment details come from
  `docker-compose.yml`, `phpunit.xml`, `config/*.php` and the CI files instead.
- Versions marked "locked" were read from `composer.lock` / `package-lock.json`. The constraint is
  what the manifest asks for.
- Old repo heads at read time: API `1ca2a82` ("Add client showcases…"), web `a1771cc`.

---

## I1 — Backend: PHP, Laravel, composer packages (`prodmee-slate-api`)

| Item | Constraint (path:line) | Locked | Verdict | Reason |
|---|---|---|---|---|
| PHP | `^8.3` (`api/composer.json:9`, `api/composer.lock` "platform") | runtime 8.4 (`api/Dockerfile:2`) | **carry over, tightened** | New platform requires `^8.4` so local, CI and image all agree. Old manifest allows 8.3, but its image runs 8.4 |
| laravel/framework | `^13.8` (`api/composer.json:11`) | v13.15.0 | **carry over** | Same major version, which keeps auth, mail and file code portable |
| laravel/sanctum | `^4.0` (`api/composer.json:12`) | v4.3.2 | **carry over (phase 1)** | Bearer tokens for the SPA, per architecture §7. Not installed in P0-01 (no auth, per D10) |
| laravel/tinker | `^3.0` (`api/composer.json:13`) | v3.0.2 | **carry over** | Ships with the skeleton; useful locally |
| aws/aws-sdk-php | `^3.384` (`api/composer.json:10`) | 3.384.9 | **carry over** | Comes in through the S3 Flysystem adapter. Also used by the health check's storage probe |
| league/flysystem-aws-s3-v3 | `^3.34` (`api/composer.json:14`) | 3.34.0 | **carry over (P0-01)** | Needed for the S3/MinIO disk that the health endpoint checks (D5) |
| fakerphp/faker | `^1.23` (`api/composer.json:17`) | v1.24.1 | **carry over** | Skeleton default, used by factories |
| laravel/pail | `^1.2.5` (`api/composer.json:18`) | v1.2.7 | **carry over** | Skeleton default (log tailing in development) |
| laravel/pao | `^1.0.6` (`api/composer.json:19`) | v1.1.1 | **carry over if still in the Laravel 13 skeleton, else drop** | Skeleton default; no project code depends on it |
| laravel/pint | `^1.27` (`api/composer.json:20`) | v1.29.1 | **carry over** | D2 formatter. The old repo has it but no Pint config and no CI step |
| mockery/mockery | `^1.6` (`api/composer.json:21`) | 1.6.12 | **carry over** | Skeleton default; Pest uses it |
| nunomaduro/collision | `^8.6` (`api/composer.json:22`) | v8.9.4 | **carry over** | Skeleton default; Pest's error output |
| phpunit/phpunit | `^12.5.12` (`api/composer.json:23`) | 12.5.29 | **replace with Pest** | D2 says Pest. Pest runs on PHPUnit, so it stays as a transitive dependency. Old tests are PHPUnit classes, e.g. `api/tests/Feature/ApiFlowTest.php`, `api/tests/Feature/ShowcaseTest.php` |
| (missing) Larastan | — | — | **add** | D2. The old repo has no static analysis at all |
| (missing) Pest | — | — | **add** | D2. The old `composer.json:83` allows the Pest plugin but Pest is not installed |
| (missing) Redis client | — | — | **add** | The old app never used Redis: cache and session go to the database and the queue is `sync` (`api/docker-compose.yml:21-23`). See plan question P2 |
| Vite / Tailwind in the API (`api/package.json:9-15`) | — | — | **drop** | Skeleton leftovers for Blade pages. The API serves JSON only, and the SPA is `web/` |

## I2 — Frontend: `package.json` and lint/format config (`prodmee-slate-web`)

| Package | Constraint (path:line) | Locked | Verdict | Reason |
|---|---|---|---|---|
| vue | `^3.5.34` (`web/package.json:15`) | 3.5.38 | **carry over** | D3 |
| vue-router | `^4.6.4` (`web/package.json:17`) | 4.6.4 | **carry over** | D3 |
| pinia | `^3.0.4` (`web/package.json:14`) | 3.0.4 | **carry over** | D3 |
| vite | `^8.0.12` (`web/package.json:21`) | 8.0.16 | **carry over** | D3 |
| @vitejs/plugin-vue | `^6.0.6` (`web/package.json:20`) | 6.0.7 | **carry over** | D3 |
| axios | `^1.18.0` (`web/package.json:12`) | 1.18.0 | **replace** | Every call goes through the generated client in `src/api/` (STANDARDS §5.3). Which HTTP layer the client uses is decided when the generator lands. P0-01 uses `fetch` inside `src/api/` only |
| chart.js | `^4.5.1` (`web/package.json:13`) | 4.5.1 | **drop for now** | Only the usage charts use it (`web/src/components/UsageCharts.vue`). Revisit with the phase 1 usage screens |
| vue-chartjs | `^5.3.3` (`web/package.json:16`) | 5.3.3 | **drop for now** | Same as chart.js |
| (missing) TypeScript, vue-tsc | — | — | **add** | D3, architecture A9. The old app is plain JS (`web/src/main.js`, `web/src/api/client.js`) |
| (missing) vue-i18n | — | — | **add** | D3. The old app has no i18n: no `$t(` or `i18n` anywhere in `web/src` |
| (missing) ESLint, Prettier | — | — | **add** | D3. See lint/format config below |
| (missing) Vitest | — | — | **add** | D3. The old web app has no tests |

**Lint and format config in the old web repo:** none. There is no ESLint, Prettier, EditorConfig or
tsconfig file at the repo root. The only editor config is `web/.vscode/extensions.json:2`, which
recommends `Vue.volar`. `web/package.json:6-10` has only `dev`, `build` and `preview` scripts. The API
has `api/.editorconfig`, a Laravel skeleton default, and no Pint config.

**Hosting hint:** `web/netlify.toml:1-4` (SPA fallback for Netlify) and `web/.github/workflows/deploy.yml`
(S3 + CloudFront) both exist. The CI deploy targets S3/CloudFront, so the Netlify file looks stale.
**Drop.**

## I3 — How the old API runs locally and how its tests run

- **Two ways to run it** (`api/README.md:17-35`):
  - Option A, Docker: `docker compose up --build`. The `api` service is built from `api/Dockerfile`
    (PHP 8.4-fpm-alpine, nginx and supervisord, `api/Dockerfile:2-29`) on port `8001`
    (`api/docker-compose.yml:3-6`). Postgres 16-alpine is on host port `5434`
    (`api/docker-compose.yml:47-57`) and MailHog on `8026` (`api/docker-compose.yml:60-64`).
  - Option B, bare PHP on SQLite: `php artisan serve --port=8001` with `database/database.sqlite`.
- **Not Sail.** It is a hand-written Compose file and Dockerfile.
- The Compose file requires a real `.env` (`env_file: .env`, `api/docker-compose.yml:37-38`), and its
  inline `environment:` overrides it (`api/docker-compose.yml:7-36`). The new platform will not
  depend on a real `.env` in Compose (D8).
- Migrations run on every container start with errors swallowed: `php artisan migrate --force || true`
  (`api/docker/entrypoint.sh:10-12`). **Not carried over.** It hides failed migrations and runs
  migrations on deploy without a snapshot, which goes against STANDARDS §2.6.
- No Redis, no MinIO. Files go to real S3 even in local development (`api/config/filesystems.php:50`).
  Queue `sync`, cache and sessions on the database (`api/docker-compose.yml:21-23`).
- **Tests run on SQLite in memory:** `DB_CONNECTION=sqlite` and `DB_DATABASE=:memory:`
  (`api/phpunit.xml:26-27`), in CI as well (`api/.github/workflows/ci.yml:18,29,33-35`). The command
  is `php artisan test` (`api/composer.json:50-53`). Laravel 13's `RefreshDatabase` runs against
  SQLite. This is exactly the pattern architecture A11 and STANDARDS §4.2 reject.
- Known trap: migration discovery breaks when the project path contains `[` or `]`
  (`api/README.md:37-40`). The new repository path
  `~/Desktop/PROJECT/Gullio/prodmee-platform` has no brackets.

## I4 — Design tokens / style.css (ported in phase 1, not now)

- `web/src/style.css:4-13` holds the design tokens as CSS custom properties on `:root`: surfaces
  `--bg`, `--surface`, `--card`, `--card2`; borders; the red accent `--red` `#e5252a`; text levels;
  `--ok` and `--info`; radii `--r`, `--r-sm`, `--r-lg`; `--shadow`. The rest of the file
  (`web/src/style.css:14-244`) is shared component styles (shell, sidebar, topbar and so on).
- Font: Inter (`web/src/style.css:16`).
- Static brand assets live in `web/public/` (logo and login video, per the web git log `145950c`)
  and `web/src/assets/`.
- The API's `api/resources/css/app.css` (9 lines) is the Tailwind skeleton stub and is not part of
  the design system.
- The prototype `docs/reference/prodmee-slate-content-crew-ep_vJul23l.html` is the target look for
  phase 1. `02-CONVENTIONS.md:50` says to port the tokens from the current `style.css`. Which one wins
  where they differ is a phase 1 question, not asked now.

## I5 — Port candidates for phase 1 (list only, nothing ported)

| Capability | Where (path:line) | Notes for the port |
|---|---|---|
| OTP request | `api/app/Http/Controllers/AuthController.php:21-50` | Invite-gated, always returns a generic message (`:47-49`). Hashes the code (`:40`). **Hard-deletes** older unconsumed codes (`:36`) |
| OTP verify and token issue | `api/app/Http/Controllers/AuthController.php:55-97` | Increments attempts before checking the hash (`:72-76`). Sanctum token `spa` (`:91`). Activates invited users on first login (`:85-89`) |
| Login code model | `api/app/Models/LoginCode.php:19-24` | `isUsable()`: not consumed, not expired, attempts under the limit |
| OTP settings | `api/config/slate.php:93-95` | 10-minute TTL, 5 max attempts, 6 digits |
| OTP mail | `api/app/Mail/LoginCodeMail.php:11-33`, `api/resources/views/mail/login-code.blade.php` | |
| Login throttles | `api/routes/api.php:22-23` | `throttle:6,1` on request, `throttle:10,1` on verify |
| Invitations | `api/app/Http/Controllers/Settings/UserAdminController.php:31-76` (`invite` at `:31`, `sendInvitation` at `:62`), `api/app/Models/Invitation.php:8-21`, `api/app/Mail/InvitationMail.php:11-37`, `api/resources/views/mail/invitation.blade.php` | Single company today; must become per-company memberships (architecture §7) |
| S3 presigned upload | `api/app/Http/Controllers/FileController.php:22-46` (`temporaryUploadUrl` at `:36`), record at `:48-82`, delete at `:84-97` | Cover replacement deletes the previous cover rows (`:62`) |
| S3 presigned download | `api/app/Http/Resources/FileResource.php:26-33` (30 minutes, `:29`), `api/app/Http/Resources/ProjectResource.php:61` | Showcase and share links use a 1-hour TTL: `ShowcaseController.php:223,232`, `ShareController.php:24` |
| AI attachment presign | `api/app/Http/Controllers/AiController.php:71-99` (`:85`) | |
| Anthropic client | `api/app/Services/Anthropic.php:9-81` | Key comes from encrypted `app_settings`, with an env fallback (`:16-19`). Blocking call with a 60 s timeout (`:51`). Strips code fences from the text and parses JSON (`:65`). Cost estimated as float USD (`:74-80`) |
| Encrypted key storage | `api/app/Models/AppSetting.php:20-35`; admin UI `api/app/Http/Controllers/Settings/ApiKeyController.php:20-53` | |
| AI settings | `api/config/slate.php:81-89` | Model `claude-sonnet-4-6` (`:81`), `max_tokens` 1000 (`:84`), single price pair (`:86-89`) |
| Sícala prompt and actions | `api/app/Services/Sicala.php:13-402` (`buildContext` `:51`, `executeActions` `:111`) | Reference only. Architecture §9 replaces it with native tool use |
| Usage logging | `api/app/Http/Controllers/AiController.php:215-230`, `api/app/Models/UsageEvent.php:8-26`, table at `api/database/migrations/2026_06_14_200000_create_slate_schema.php:135-145` | `cost_estimate decimal(12,6)` (`:143`) |
| Usage reporting | `api/app/Http/Controllers/Settings/UsageController.php:17-101` | Builds time buckets with SQL specific to each driver (`:75-95`) |
| Project share tokens | `api/app/Http/Controllers/ShareController.php:17-91` (public `show` at `:17`, enable/regenerate/revoke at `:51-75`, token `'shr_' . Str::random(24)` at `:77-80`) | Column `projects.share_token` (`…create_slate_schema.php:53`) |
| Showcase tokens | `api/app/Http/Controllers/ShowcaseController.php:18-237` (public `show` `:87`, `showProject(string $token, int $projectId)` `:112`, token `'sc_' . Str::random(24)` `:196-199`) | Tables at `api/database/migrations/2026_07_07_000000_create_showcases_tables.php:14-30` |
| Public share and showcase routes (web) | `web/src/router/index.js:6-7` | `/share/:token`, `/s/:token/:projectId?` |
| Admin middleware | `api/app/Http/Middleware/EnsureAdmin.php`, `api/routes/api.php:93` | Global role check; replaced by policies (STANDARDS §3.3) |

## I6 — Old Terraform and GitHub Actions layout (input for P0-02 and P0-03)

**Terraform** lives in the API repo, `api/infra/`, as one flat root module of 635 lines with no
modules:

| File | Contents |
|---|---|
| `providers.tf:1-36` | AWS provider `~> 5.0`, Terraform `>= 1.6`. A `us_east_1` alias for CloudFront/ACM (`:18-21`). **No remote backend**: the S3 backend is a comment (`:9-10`). **Uses the account's default VPC and subnets** (`:25-36`) |
| `database.tf:2-78` | Security groups for ALB, ECS and RDS. DB subnet group. `aws_db_instance.postgres` (`:62`) |
| `ecs.tf:2-206` | ECR repo, ALB with HTTPS and an HTTP→HTTPS redirect, IAM execution and task roles, a CloudWatch log group, ECS cluster, one task definition and one service (`api`). No worker service |
| `storage.tf:2-106` | Private files bucket with CORS for presigned upload. SPA bucket behind CloudFront with OAC |
| `dns.tf:6-82` | ACM certs for the API (regional) and CloudFront (us-east-1). Route 53 validation and alias records |
| `email.tf:2-17` | SES domain identity and DKIM records |
| `secrets.tf:3-14` | One Secrets Manager secret plus **a `secret_version` resource**, so secret values are part of the Terraform state |
| `variables.tf`, `outputs.tf`, `terraform.tfvars.example` | Inputs and outputs |

Not present in the old Terraform: ElastiCache/Redis, a dedicated VPC, a worker or scheduler service,
remote state and locking, separate environments (only production exists).

**GitHub Actions:**

| File | What it does |
|---|---|
| `api/.github/workflows/ci.yml:1-35` | On PRs and pushes to main: PHP 8.4, `composer install`, copies `.env.example` to `.env`, `php artisan test` on **SQLite in memory**. No Pint, no static analysis |
| `api/.github/workflows/deploy.yml:1-55` | **On every push to main**: builds the image, pushes `:sha` and `:latest` to ECR, `aws ecs update-service --force-new-deployment`. Migrations run on container boot. AWS access via OIDC role (`:19,24-28`) |
| `web/.github/workflows/deploy.yml:1-52` | **On every push to main**: Node 20, `npm ci && npm run build`, S3 sync with long-cache assets and no-cache `index.html`, CloudFront invalidation. OIDC (`:33-37`) |

Worth reusing in P0-02/P0-03: OIDC role assumption instead of stored AWS keys, the cache-control
split for the SPA, and the HTTPS redirect listener.
Not to reuse: deploy on push (PROCESS §7 says a push never deploys), the `:latest` tag, migrations on
boot with `|| true`, the default VPC, local state, and secret values held in Terraform.

---

## Premises overturned or qualified

Each item is something our docs say (or imply) that the old code contradicts or narrows. None blocks
P0-01. They are listed so nothing is decided silently.

1. **"Same as the current production build, so proven code ports directly"**
   (`00-MASTER-ARCHITECTURE.md:47`). It holds for Laravel 13, but the old code has no tests that port
   as-is. They are PHPUnit classes on SQLite (`api/phpunit.xml:26-27`) with no static analysis.
   Ported code arrives without the gates we require. Every port in phase 1 needs new Pest tests on
   Postgres and has to pass Larastan.
2. **"Already working… Already set up in the current build" (S3, SES)** (`00-MASTER-ARCHITECTURE.md:51-52`).
   They are set up for the old AWS account. The new platform uses a new account (`services.md:7`), so
   the SES sandbox exit has to be requested again (`api/deployment-guide.md:80-82`). That lead time
   matters before staging email works.
3. **"Infrastructure… Same family as the current build, extended"** (`00-MASTER-ARCHITECTURE.md:58`).
   The old Terraform uses the default VPC (`api/infra/providers.tf:25-36`), has no remote state
   (`:9-10`) and has no Redis. P0-03 is a new design, not an extension. Also, `api/infra/secrets.tf:7`
   puts secret values in Terraform state, which conflicts with STANDARDS §2.8 if copied.
4. **Old deploy pipeline contradicts PROCESS §7.** Push-to-deploy in both repos
   (`api/.github/workflows/deploy.yml:3-6`, `web/.github/workflows/deploy.yml:3-6`) and
   migrate-on-boot (`api/docker/entrypoint.sh:10-12`). This only affects what we copy, but P0-02 and
   P0-03 must not inherit it.
5. **"Usage events: cost converted to minor units"** (`03-DATA-MODEL.md:226`, column `cost_minor` at
   `03-DATA-MODEL.md:62`). The old cost is `decimal(12,6)` USD (`…create_slate_schema.php:143`). A
   typical call costs fractions of a cent: at 3/15 USD per MTok (`api/config/slate.php:86-89`), 1,000
   input and 500 output tokens cost 0.0105 USD, about 1 cent. Smaller calls round to 0 cents. If
   `cost_minor` means cents, per-event costs lose most of their precision, both on import and for new
   events. Suggest a finer unit (micro-units of currency) for usage costs. **Phase 1 data-model
   question, not asked in P0-01.**
6. **"Old URL paths `/s/<token>/<projectId>` are served by the new web app"**
   (`MIGRATION-PLAN.md:19-20`). The old `projectId` is an integer
   (`ShowcaseController.php:112`, `int $projectId`). New IDs are UUIDv7 (A10). Old deep links into a
   single showcase project only keep working if the public showcase route resolves legacy integer IDs
   through `legacy_id_map`. That map is listed as import-only (`03-DATA-MODEL.md:65`). **Phase 2/8
   question, not asked now.**
7. **Old login codes are hard-deleted** when a new code is requested (`AuthController.php:36`).
   STANDARDS §2.5 covers user content, so this is probably fine, but it should be a stated decision
   when OTP is ported in phase 1.
8. **Branching** (`02-CONVENTIONS.md:6-8`): work on `chunk/<id>` branches. The P0-00 and P0-01 docs
   commits went straight to `main` on Pedram's instruction. Plan question P8 asks how the P0-01
   build commits are made.
9. Minor: architecture says the app "grows from 20 files" (`00-MASTER-ARCHITECTURE.md:54`). The old web
   `src/` has 31 files (3,413 lines). This does not change any decision.
