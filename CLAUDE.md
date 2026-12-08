# CLAUDE.md — instructions for Claude Code

Read this first, every session. Dated 2026-12-08: re-read at the phase 4 close (phase 4 closed; phase 5
not started; you remain the operator for staging only, ruling R2); §7 updated in P0-01 and since. Re-read and
re-dated at every phase boundary.

You are the **builder** on the Prodmee platform. Pedram decides. Claude (in the Prodmee Project) is the
CTO and independent reviewer; it is read-only and never writes to the repository, so every change it
asks for, in code or docs, is made and committed by you. You do not approve your own work.

**Operator for staging only (R2, 2026-11-27).** You operate staging (AWS account `049681810267`, profile
`prodmee-staging`): Terraform, deploys, migrations, read-backs, the deploy log, by `docs/runbooks/staging.md`.
Nothing is created, changed or destroyed in AWS without Pedram's "go" on a saved plan shown to him in plain
language with the monthly cost; a destroy or replace needs its own "go" (R3). Every `aws` and `terraform`
command carries the `prodmee-staging` profile, and each session starts with `aws sts get-caller-identity
--profile prodmee-staging`. The account is shared: what our Terraform did not create is not ours. You never
create, prepare or touch production, nor old production (content.prodmee); who operates production is
decided later.

---

## 1. Read order at the start of every session

1. This file
2. `docs/PROCESS.md` and `docs/STANDARDS.md`
3. `docs/ACTIVE-PHASE.md`, then that phase's section in `docs/PHASES.md`
4. `docs/reviews/RESUMPTION-TEMPLATE.md` (Part 2 is the current state)
5. The foundation docs relevant to the task: `00-MASTER-ARCHITECTURE.md`, `03-DATA-MODEL.md`,
   `02-CONVENTIONS.md`, `04-API-DESIGN.md`, `05-SECURITY.md`, `07-TESTING.md`
6. For any work that touches a screen: `docs/DESIGN-SYSTEM.md` (and the reference screens in
   `docs/design/`). Its first principle: a restyle never removes, hides, shortens, merges or moves
   what a screen shows, unless its "Approved moves" section lists it.

Then state the HEAD commit and whether it matches `origin/main` before doing anything.

## 2. The rule that governs everything

**Design for final, build for active.** The data model and architecture describe the whole platform.
Build only what the active phase and the cleared plan say. Do not add tables, columns, routes or
features from later phases, even if they look easy.

## 3. How a task runs

- Decide the mode (`PROCESS.md` §3). If any Mode A trigger applies, use the full loop.
- **Inventory:** answer Claude's questions read-only, citing `path:line`. List premises the inventory
  overturns. Do not propose code yet.
- **Plan:** write `docs/reviews/<chunk>-plan.md`. It must open with **"What we are building and why"**
  in plain language (`PROCESS.md` §4), and that section starts with **PROTOTYPE COVERAGE**: a table
  of each feature or screen of the chunk as "In the prototype" (with the lines in the vJul23 file),
  "Partly" (what matches, what differs, what is added) or "Not in the prototype" (what it is and
  why it is needed). Pedram's standing rule since 2026-11-13; the review repeats the table as
  built. Then the PROD-DATA RISK line, sub-steps that are each
  independently green, tests and break-reverts by name, new translation keys, plan questions P1…Pn,
  and the deploy-log entry draft. Then **stop** and wait for clearance.
- **Build** sub-step by sub-step, keeping every gate green. If you find a data risk the plan did not
  declare, stop and report it.
- **Before a walk** (Pedram's standing rule, 2026-11-18; `PROCESS.md` §3): start the services, run
  `php artisan migrate` on the dev database (structure only; report the migrations and that no row
  was written), start the API (8010), Horizon and the web (5180) on the walk's code, check each
  answers, and report the URLs and the restart commands. Never create, change or delete data in the
  dev database or its bucket: Pedram sets up people and projects himself. Until the walk ends, no
  branch switch, file change or test run on 8010, 5180 or the dev database.
- **Review package:** draft `<chunk>-review.md` and `<chunk>-break-reverts.md` with real outputs.
- **Commits:** a feature commit, then a docs commit (change log Landed, tech-debt rows, resumption
  Part 2, deploy-log PENDING if owed). Do not push until told.

## 4. Stop and ask when

- The plan and the code disagree, or a cleared decision cannot be met as written
- A change would touch a table, route or behaviour outside the chunk
- Any existing row would be written by a migration, or any data change is needed
- A permission, tenancy scope or cross-tenant read is involved and not in the plan
- A dependency, service, environment variable or secret would be added or changed
- You are unsure. Ask with options: `Q: A) … B) … C) …`

## 5. Stack rules

- **Backend:** Laravel 13, PHP 8.4, Postgres 16, Redis, Horizon, Sanctum, Pennant, Reverb (phase 5+).
  Code lives in `api/app/Domain/<Domain>/`. Thin controllers, form requests, API resources, policies.
- **Tenancy:** company-owned models use `BelongsToCompany`. Never call `withoutGlobalScopes()` except in
  a route listed in `docs/security/tenancy.md`.
- **Migrations:** structure only. Never insert, update or delete rows in a migration. Data changes are
  commands with `--dry-run` and `--limit`.
- **IDs:** UUIDv7 primary keys. Money as `*_minor` integers plus `currency`.
- **Frontend:** Vue 3, TypeScript, Vite, Pinia, Vue Router, vue-i18n. Call the API only through the
  generated client in `web/src/api/`. Every user-facing string goes through i18n, in English and Spanish.
- **AI:** only `App\Domain\Sicala` talks to the Anthropic API. New Sícala abilities are tool classes
  with a schema, a policy check and tests. Tests use the fake client.
- **Files:** presigned upload and download only. Never stream file bytes through the API.

## 6. Definition of done

A chunk is done when all of these are true:

- [ ] Every sub-step in the cleared plan is built, or its deviation is written in the review
- [ ] Full gate board green locally (`STANDARDS.md` §4.3)
- [ ] Negative tests for every gate; break-reverts run and logged verbatim
- [ ] Translations complete in every active locale
- [ ] OpenAPI spec and generated client updated
- [ ] Personal-data columns registered in `docs/security/pii-map.md`
- [ ] Review file, change-log entry, tech-debt rows, resumption Part 2, deploy-log PENDING written
- [ ] Nothing pushed until Claude clears it and Pedram says go
- [ ] After push: CI green at that commit, run URL in the review

## 7. Commands

Exact scripts as built (P0-01, P0-02; P1-02 adds `company:create` and the `WEB_URL` setting; P1-03 adds `npm run e2e` and `npm run e2e:dev`; P1-04 adds `storage:cors`, `files:prune` and `files:check-worker`; P1-05 adds Horizon, the scheduler, `feature:set`, the prune commands and `scripts/gate-board.sh`; P1-06 adds Sícala's `sicala:prices`, `sicala:prune`, the live test and the `ANTHROPIC_API_KEY` setting; P1-07 adds `user:second-factor`; P4 adds `writer:create` and the `signup.open` flag). The API runs on the host (PHP 8.4 + the `redis`, `pcntl` and `posix` extensions; P2-06: poppler-utils for the worker's PDF reading, `brew install poppler` on a Mac); Node 26
from `web/.nvmrc`, and `web/.npmrc` sets `engine-strict` so a wrong Node version fails the install.

```
docker compose up -d --wait             # Postgres 5440, Redis 6390, S3 (SeaweedFS) 9020, Mailpit 1030/8030
cd api && composer install
cd api && composer test                 # Pest on Postgres (database prodmee_test) and the S3 stand-in
cd api && composer analyse              # Larastan, level max, no path filters
cd api && composer format               # Pint (writes); `composer format:check` only checks
cd api && composer openapi              # regenerate api/openapi/openapi.json (Scramble)
cd api && php artisan migrate           # local dev database (api/.env, created by Pedram)
cd api && php artisan serve --port=8010 # API on the host (needs api/.env, created by Pedram)
cd api && php artisan horizon           # queue worker (Horizon: critical, default, images); sign-in codes are mailed from the queue
cd api && php artisan schedule:work     # the scheduler (prunes nightly, heartbeat every minute)
cd api && php artisan schedule:list     # what runs when
cd api && php artisan feature:set mail.outbound on|off [--company=] [--dry-run]   # a registered flag (docs/feature-flags.md)
cd api && php artisan auth:prune [--dry-run] [--limit=5000]            # expired sign-in codes and tokens
cd api && php artisan notifications:prune [--dry-run] [--limit=5000]   # read after 90 days, unread after 365
cd api && php artisan jobs:prune-failed [--dry-run] [--limit=5000]     # failed jobs after 7 days
cd api && php artisan scheduler:heartbeat --show=5   # scheduler runs in the last 5 minutes
cd api && php artisan sicala:prices [--dry-run]   # Sícala's model price table from config (run once after migrating)
cd api && php artisan sicala:prune [--dry-run] [--limit=500]   # conversations deleted over 30 days ago
cd api && php artisan tasks:due-tomorrow [--dry-run]   # CH-010: "due tomorrow" notices (hourly; CH-011: once per person, task and due date, 08:00 that person's time)
cd api && php artisan tasks:copy-assignees [--dry-run] [--limit=5000]   # CH-011 X3: copy each task's old single assignee into task_assignees (one-off; idempotent)
cd api && ANTHROPIC_API_KEY_LIVE=sk-ant-… php vendor/bin/pest --group=live-ai   # the one real Anthropic call (opt-in; never CI)
cd api && php artisan user:create --email= --name= [--platform-admin [--no-expiry]] [--locale=es] [--dry-run]   # --platform-admin opens second-factor enrolment for 24 h; --no-expiry keeps it open until set up (for staging; refused in production)
cd api && php artisan user:second-factor --email= --open [--no-expiry]|--reset [--dry-run]   # a platform admin's enrolment window (24 h; --no-expiry as above), or a reset (lost device)
cd api && php artisan user:disable --email= [--dry-run]   # disable an account, revoke its tokens (refused for a company's last owner)
cd api && php artisan company:create --name= --owner-email= [--dry-run]   # a company and its first owner (account must exist)
cd api && php artisan writer:create --email= --pen-name= [--dry-run]   # P4: a writer persona for an existing account (the Content door)
cd api && php artisan feature:set signup.open on|off [--dry-run]   # P4: writer self sign-up (off by default; on for staging only)
cd api && php artisan storage:cors [--dry-run]   # files bucket CORS: the web origins only; POST, GET, PUT (video parts), ETag exposed (run once locally)
cd api && php artisan files:prune [--dry-run] [--limit=500]   # remove objects of expired uploads and deleted files; abort video uploads unfinished after 24 h
cd api && php artisan files:check-worker   # a running worker processes one image end to end
# Mailpit (local mail): http://localhost:8030
cd web && nvm use && npm ci             # install; never `npm install` unless changing dependencies
cd web && npm run typecheck && npm run lint && npm run format:check && npm run test
cd web && npm run i18n:check            # translation key parity (runs from web/)
cd web && npm run api:generate          # regenerate web/src/api/generated/ (Orval) from the spec
cd web && npm run dev                   # web on 5180, proxies /api to 8010
cd web && npm run build && npx vite preview --port 5180   # production build (with its CSP), same proxy
scripts/check-contract.sh               # spec + client regenerated and unchanged (CI job `contract`)
scripts/fast-forward-main.sh <SHA>      # move main to a commit whose newest CI run succeeded; refuses anything else (§4.9)
scripts/gate-board.sh > docs/reviews/<chunk>-gate-board.txt   # every gate; full logs in .gate-board/<time>/
docker build -t prodmee-api:local api/  # the production API image (P0-03)
scripts/smoke-image.sh prodmee-api:local [--keep]   # image smoke test (CI job `image`); --keep: web on 8011
scripts/smoke-web.sh                    # production web build smoke test (CI job `image`)
cd web && npm run e2e                   # Playwright end to end (needs docker compose up); CI job `e2e`
                                        # every run keeps output.log, results.json and failure traces in web/test-results/runs/<time>/
cd web && npm run e2e:dev               # the same suite against the Vite dev server (local only)
cd web && node scripts/make-sample-video.mjs   # P2-05: record e2e/fixtures/screener.mp4 (H.264 MP4) with Playwright's Chromium
```

CI (`.github/workflows/ci.yml`) runs the jobs `api`, `web`, `contract`, `image` and `e2e` on every push and
on pull requests to `main`. The image runs as `web` (default), `worker` (Horizon), `scheduler` (`schedule:work`), `migrate` or `artisan …`;
migrations are always an explicit step, never on boot. `main` moves only by fast-forward after a green run at that exact commit, and only through
`scripts/fast-forward-main.sh <full SHA>` (it refuses a commit whose newest CI run did not conclude success; STANDARDS §4.9)
(`docs/tech-debt.md` TD-008). Test runners never read `api/.env` (`PRODMEE_ENVIRONMENT_FILE`, 07-TESTING).

## 8. Never

- Push without clearance; deploy production or anything outside staging; change AWS without Pedram's
  "go" on a saved plan; run an `aws` or `terraform` command without `--profile prodmee-staging`
- Write data to Pedram's dev database or its storage bucket (the migration's structure is the one
  change allowed, before a walk)
- Edit `.env`, secrets or Terraform state by script
- Write data in a migration
- Mark something "passed" that you did not run
- Summarize instead of showing: test output, counts and diffs go in files verbatim
- Filter away which test failed: e2e output is kept whole (`test-results/runs/`), and an
  unexplained failure is a STOP (tech debt TD-035)
- Run an artisan command without `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty` and the test
  database settings, or point a destructive command at a database that is not a test database.
  `--env=testing` is not the test environment: without the file, Laravel loads `api/.env`. The
  application now refuses both (STANDARDS §2.10, `TestDatabases`); the rule stands anyway
