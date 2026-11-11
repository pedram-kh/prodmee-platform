# P0-02 CI gates, maintained S3 stand-in, generated API client — plan

Status: Cleared for S1–S5 2026-11-12 (rulings below) · Author: Claude Code · Mode A (CI gates, an API
contract, new dependencies and services, file access)
Inventory: `docs/reviews/P0-02-inventory.md`

## What we are building and why

- **What it does:** After this chunk, every push to GitHub is checked automatically by three jobs:
  - **api:** tests on Postgres, static analysis, formatting, and a security audit of the PHP packages.
  - **web:** type checks, lint, formatting, tests, translation parity, and a security audit of the
    browser packages.
  - **contract:** proves that the description of the API and the code the web app uses to call it
    are up to date with the API itself.

  A red result names the job and the step that failed. Locally, the abandoned MinIO image is replaced
  by SeaweedFS, which is maintained. The web app stops using a hand-written API call and uses a client
  generated from the API's own description.
- **How it works:**
  - One GitHub Actions workflow. The three jobs run in parallel on fresh machines, with throwaway
    Postgres, Redis and SeaweedFS containers.
  - The API's OpenAPI description is generated from the Laravel code by Scramble and committed. The
    TypeScript client is generated from it and committed too.
  - The contract job regenerates both and fails if anything changed. Someone forgetting to regenerate
    after changing the API turns CI red instead of shipping a mismatch.
  - Third-party actions are pinned to exact commits. The workflow can only read the repository and
    uses no secrets.
- **Why this way:**
  - **Generated, committed contract.** The alternative, generating at build time without committing,
    hides contract changes from review. Committing makes every API change visible as a diff.
  - **SeaweedFS** was ruled in the P0-01 review. It is also designed to run as a GitHub service
    container and creates its buckets by itself, which removes the extra start-up container that broke
    `docker compose up --wait`.
  - **Proof before switching.** D2 requires presigned upload and download and browser CORS to be
    proven first. They become permanent tests, so CI keeps proving them.
  - **Same ports in CI as locally.** Tests need no CI-only configuration; `phpunit.xml` is used as is.
- **What it does not do yet:**
  - No deploys (P0-03), no AWS, no Playwright, no features, no tables.
  - GitHub itself cannot block merging a red commit on this Free private repository (inventory I1).
    That needs your decision (P3).
- **Risk:** PROD-DATA RISK: NONE (line below). Other risks:
  - Actions minutes on the Free plan (a few minutes per push; superseded runs are cancelled).
  - Scramble is 0.x, so it is pinned exactly.
  - Small changes to P0-01's health code so Scramble documents it correctly. Same bytes on the wire;
    the P0-01 tests still define the behaviour.
  - New dev dependencies, listed below for clearance.

PROD-DATA RISK: NONE — no environment exists; CI uses throwaway service containers only; local
changes touch only the empty local S3 stand-in.

## Locked decisions (copied from the kickoff)

D1 branch `chunk/p0-02-ci`, nothing pushed before clearance except D9 · D2 SeaweedFS first, proven
(HeadBucket, presigned PUT/GET, CORS) before switching, stop on failure, close TD-002 · D3 one
`ci.yml`, push and PRs to main, jobs `api`, `web`, `contract` · D4 Scramble spec and generated client
committed, `api:generate` real, `health.ts` replaced, close TD-001, generator = P1 · D5
`engine-strict`, `nvm use && npm ci`, CI uses `npm ci` · D6 actions pinned by SHA,
`permissions: contents: read`, no secrets, concurrency, caches · D7 `composer audit` and
`npm audit --omit=dev`, threshold = P2, revisit TD-006 · D8 main protection = P3; Pedram applies
settings · D9 scratch-branch red runs after the workflow is cleared · D10 no deploys, AWS, Terraform,
Playwright, features or tables.

## Dependencies and images to be added (for clearance)

- **API (dev):** `dedoc/scramble` pinned to `0.13.53` exactly (0.x).
- **Web (dev):** `orval` pinned to `8.47.0` exactly (if P1 = A).
- **Images:**
  - `chrislusf/seaweedfs:4.53` (local Compose and the CI service container).
  - CI also uses `postgres:16-alpine` and `redis:7-alpine`, as Compose does today.
  - Removed: `bitnamilegacy/minio`, `bitnamilegacy/minio-client`.
- **Actions, pinned to these commits** (latest releases, read 2026-11-12):
  - `actions/checkout` v7.0.1 → `3d3c42e5aac5ba805825da76410c181273ba90b1`
  - `actions/setup-node` v7.1.0 → `949feb2413d6458794dcd2491c4babbbce0c15c1`
  - `actions/cache` v6.1.0 → `55cc8345863c7cc4c66a329aec7e433d2d1c52a9`
  - `shivammathur/setup-php` 2.40.0 → `eb7c497e18156a6bbabfef1d3a82760b9eda3962`

  I re-verify each SHA against its tag on the day the workflow is written.

## Sub-steps (each one ends green on its own)

### S1 — SeaweedFS: prove, then switch (D2), closing TD-002

1. **Prove first, against a separate SeaweedFS container** next to the running stack, on a spare
   port. Run three new permanent API tests, pointed at it through environment overrides for that run
   only:
   - HeadBucket: the existing health tests, storage included.
   - A presigned PUT, then a presigned GET.
   - Bucket CORS: an allowed origin passes, any other origin is refused.

   **If any of these fails, I stop and report. No fallback.**
2. **Then switch** `docker-compose.yml`:
   - Service `s3` with image `chrislusf/seaweedfs:4.53` and its default `mini` command.
   - Env `AWS_ACCESS_KEY_ID=prodmee`, `AWS_SECRET_ACCESS_KEY=prodmee-local`,
     `S3_BUCKET=prodmee-local,prodmee-test`.
   - Port `127.0.0.1:9020:8333`. The **same host port** as today, so `.env.example` and
     `phpunit.xml` don't change.
   - Healthcheck `curl -fsS http://localhost:8333/healthz`, volume `s3-data:/data`.
   - Remove `minio` and `minio-init`.
   - The MinIO console port 9021 goes away. SeaweedFS's admin UI is not published (not needed).
3. **Green when:**
   - `docker compose up -d --wait` exits **0** (the I5 problem is gone).
   - The full API suite passes against the switched stack, and the curl of `/api/v1/health` shows
     storage ok.
   - TD-002 is moved to `tech-debt-closed.md`. The old `prodmee_minio-data` volume is left alone, and
     the review gives you the one command to remove it.

### S2 — Node discipline (D5)

- `web/.npmrc` with `engine-strict=true`. `web/package.json` keeps `"engines": {"node": ">=26"}`.
- Root `README.md` and `CLAUDE.md` §7 say `nvm use && npm ci`.
- **Green when:** `npm ci` under Node 26 succeeds and the web gates pass. `npm ci` under Node 22 fails
  with `EBADENGINE` (BR4).

### S3 — OpenAPI spec from the code (D4, API side)

- `composer require --dev dedoc/scramble:0.13.53`.
- `config/scramble.php`:
  - `api_path` = `api/v1`, so paths are `/health`.
  - Server `/api/v1`, relative, so the spec does not depend on `APP_URL`.
  - Title "Prodmee API", version `0.1.0`.
- The documentation UI routes are **not registered** (`Scramble::ignoreDefaultRoutes()`), per P5.
- Health code, shaped so Scramble infers it (inventory I2). The bytes and status codes stay the same:
  - `HealthController` returns from two explicit branches (200 and 503).
  - `HealthReport::run()` builds `checks` with three fixed keys and an array-shape docblock.
- Composer script `openapi`: `php artisan scramble:export --path=openapi/openapi.json`. The file
  `api/openapi/openapi.json` is committed.
- **Green when:** `composer test`, `analyse` and `format:check` pass, including the new tests below.
  The committed spec documents `/health` with 200 and 503 and the full report schema.

### S4 — Generated TypeScript client (D4, web side), closing TD-001

- Generator per P1 (recommended: Orval, fetch client):
  - `web/orval.config.ts` reads `../api/openapi/openapi.json` and writes
    `web/src/api/generated/prodmee.ts`, with base URL `/api/v1`.
  - `npm run api:generate` runs Orval, then Prettier on the output, so the file is deterministic.
- `HealthPage.vue` calls the generated `v1Health()`. It treats 200 and 503 as a report and anything
  else, or a network error, as unreachable.
- `src/api/health.ts` and its spec are deleted. ESLint and Prettier skip `src/api/generated/**`
  (generated code is checked by the contract job instead).
- **Green when:**
  - The web gates pass.
  - `npm run api:generate` followed by `git status --porcelain` shows nothing.
  - The page still works against the live stack (screenshots EN/ES, ok and Redis-failing).
  - TD-001 is moved to `tech-debt-closed.md`.

### S5 — The workflow (D3, D6, D7)

- `scripts/check-contract.sh` at the repository root is the one definition of the contract check,
  used locally and in CI:
  1. `cd api && composer openapi`
  2. `cd web && npm run api:generate`
  3. Fail if `git status --porcelain -- api/openapi web/src/api/generated` is not empty, and print
     the diff.
- `.github/workflows/ci.yml`:
  - **Triggers:** `push` (all branches) and `pull_request` to `main`.
  - **Top level:** `permissions: contents: read` and `concurrency: { group: ci-${{ github.ref }},
    cancel-in-progress: true }`. No secrets anywhere.
  - Every job runs on `ubuntu-24.04` with `timeout-minutes: 15`.
  - **api:**
    - Services `postgres:16-alpine` (`POSTGRES_DB=prodmee_test`, port 5440), `redis:7-alpine` (6390)
      and `chrislusf/seaweedfs:4.53` (9020→8333, `S3_BUCKET=prodmee-test`). Each has a
      `--health-cmd`, and the runner waits for them.
    - setup-php 8.4 with `pdo_pgsql` and `redis`.
    - Composer cache keyed on `api/composer.lock`, then `composer install`.
    - `composer test`, `composer analyse`, `composer format:check`, then the audit per P2.
  - **web:** setup-node from `web/.nvmrc` with npm cache on `web/package-lock.json`; `npm ci`;
    `typecheck`, `lint`, `format:check`, `test`, `i18n:check`; the audit per P2.
  - **contract:** setup-php and setup-node as above (no services: the spec export does not touch the
    database), `composer install`, `npm ci`, then `scripts/check-contract.sh`.
- **Local validation before asking for clearance:**
  - `actionlint` from its Docker image, run once and not committed (T3).
  - Every step's command run locally, with the outputs in the review.
- **Green when:** all local gates pass and actionlint is clean. **Then I stop for the workflow
  clearance (D9).**

### S6 — After workflow clearance: CI proof (D9)

- Push a scratch branch `scratch/p0-02-ci-proof`. Its commits (P6 asks to allow the first):
  1. **The chunk tip as is.** Expected: all three jobs green. Records the green run URL.
  2. **(a)** One test changed to fail (the expected status in
     `health reports ok for every check…`). Expected: **api red**, web and contract green.
  3. **(b)** That revert, plus a change to the API shape (a new key in the health body) with
     **only the spec** regenerated, not the client. Expected: **contract red**; api and web green.
- Record all run URLs and the failing step's log excerpt in `P0-02-break-reverts.md`.
- Delete the scratch branch on GitHub and locally. Show `git ls-remote` without it.

### S7 — Docs

- `CLAUDE.md` §7 gets the exact commands: `nvm use && npm ci`, `composer openapi`,
  `scripts/check-contract.sh`, and the CI job names.
- `04-API-DESIGN.md`: where the spec lives and the contract check.
- `07-TESTING.md`: the contract tests, and storage tests against SeaweedFS.
- The change log, tech-debt moves (TD-001 and TD-002 closed, TD-006 updated per P2, a new row if
  P3 = B), resumption Part 2, `P0-02-review.md` and `P0-02-break-reverts.md`.

## Tests (by name)

**API (Pest, on Postgres, against SeaweedFS locally and in CI):**
1. `tests/Feature/StorageContractTest.php`:
   - `a presigned upload URL accepts a PUT and the object reads back through a presigned GET`:
     uses `Storage::temporaryUploadUrl` and `temporaryUrl`, with a real HTTP PUT/GET, and deletes
     the object afterwards.
   - `bucket CORS allows the web origin to upload from a browser`: puts a bucket CORS rule for
     `http://localhost:5180` (PUT, GET; `content-type`), then sends an `OPTIONS` preflight with that
     origin. Expects `Access-Control-Allow-Origin: http://localhost:5180` and PUT in the allowed
     methods.
   - `bucket CORS refuses an origin that is not listed`: the same preflight from
     `http://evil.example`. Expects no `Access-Control-Allow-Origin` for it. This is why the rule is
     bucket-level: SeaweedFS's global default is `*` (inventory I4).
2. `tests/Feature/OpenApiTest.php`:
   - `the committed OpenAPI spec matches the code`: generates in memory through Scramble and
     compares it with `openapi/openapi.json`.
   - `health documents 200 and 503 with the report schema`: asserts both responses and the required
     keys and enums.
3. `tests/ArchTest.php`: `only the health route is registered` (guards against Scramble's UI routes
   or any other default route).
4. Existing: `HealthTest` (7 tests, 9 runs), `TestDatabaseTest`, and the arch tests. Unchanged, all
   still pass.

**Web (Vitest):**
5. `HealthPage.spec.ts` against a mocked generated module: `shows ok for every check` (200),
   `shows the failing check` (503 carries a report), `shows the unreachable state when the request
   fails` (rejected promise), `shows the unreachable state on an unexpected status` (for example
   500), `renders in Spanish`.
6. `scripts/i18n-check.spec.ts`: unchanged.
7. `src/api/health.spec.ts`: removed with `health.ts`.

**Break-reverts, local (verbatim in `P0-02-break-reverts.md`):**
- BR1: the CORS rule lists a different origin. `bucket CORS allows the web origin…` must fail.
- BR2: change the 503 branch to 500 without regenerating the spec.
  `the committed OpenAPI spec matches the code` must fail (`HealthTest` fails too).
- BR3: add a key to the health body and regenerate the spec only. `scripts/check-contract.sh` must
  exit 1 and show the client diff.
- BR4: `npm ci` under Node 22 must fail with `EBADENGINE`.
- BR5: re-enable Scramble's UI routes. `only the health route is registered` must fail.

**CI red runs (D9):** RR1 api red (failing test), RR2 contract red (stale client), plus a green
baseline (if P6 = A).

## Translation keys

None new. The health page strings are unchanged.

## Plan questions

**P1 — TypeScript client generator** (inventory I3).
- A) **Orval** 8.47.0, fetch client, pinned exactly. One 144-line file. A typed union by status
  (200 | 503), which fits our "503 still carries a report". Plain `fetch`, no runtime dependency. It
  is stable in semver terms (major 8), released weekly (2026-11-07), and has 16 open issues. Cost: a
  large dev-only install (`@orval/*` packages for frameworks we don't use).
- B) **@hey-api/openapi-ts** 0.99.0, pinned exactly. An SDK function plus about 2,000 lines of
  generated client runtime. 503 is typed as an error. It is 0.x (minor releases may break) and its
  last stable release was 2026-06-22.
- C) `openapi-typescript` + `openapi-fetch`: **not possible today**. It requires TypeScript `^5`, and
  the install fails on TypeScript 6.
- D) Your judgment.
- **Recommendation: A.** It has the best maintenance signal of the two that work with TypeScript 6,
  the smallest output to review, and status-typed responses that match our API design.

**P2 — Audit failure threshold** (D7). Today: `composer audit` finds nothing; `npm audit --omit=dev`
reports 0; the full `npm audit` reports 13 moderate, all dev-only (TD-006).
- A) **Fail on any advisory in production dependencies** (`composer audit --no-dev`,
  `npm audit --omit=dev --audit-level=low`). Report dev-only advisories in the job log without
  failing (`composer audit`, `npm audit` with `continue-on-error`). Abandoned PHP packages are
  reported, not failed.
- B) Fail on high or critical only, production and dev.
- C) Fail on any advisory, production and dev.
- **Recommendation: A.** What ships must be clean. Dev tooling advisories are often unfixable for
  weeks, and failing on them would teach everyone to ignore red. TD-006 stays open with that
  trigger. C would turn CI red today on the 13 dev advisories.

**P3 — Making CI binding for `main`** (D8, inventory I1). Branch protection and rulesets return 403
on this Free private repository.
- A) Pedram upgrades the account to **GitHub Pro** (paid; current price on github.com/pricing), then
  adds a ruleset on `main`: require the `api`, `web` and `contract` checks, block force-pushes and
  deletion. You apply it yourself; I give you the exact settings in the review.
- B) Stay on Free and enforce by process. `main` only moves by my fast-forward after the chunk's CI
  run is green at that exact commit, with the run URL in the review (STANDARDS §4.4). Plus a
  tech-debt row "main not protected by GitHub", triggered by a second contributor or phase 8.
- C) Make the repository public: **not recommended** (private product code).
- **Recommendation: A.** It is the only option where GitHub, not a person, guarantees a red commit
  cannot land, and the cost is small. B is acceptable while I am the only one who moves `main`.

**P4 — Require SHA-pinned actions at the repository level.** The setting `sha_pinning_required` is
`false` today (inventory I1).
- A) You switch it on under Settings → Actions. GitHub then refuses any workflow with an action not
  pinned to a full commit SHA.
- B) Rely on review only.
- **Recommendation: A.** One switch makes D6 enforced by GitHub and costs nothing.

**P5 — Scramble's documentation UI** (`/docs/api`, `/docs/api.json`).
- A) Do not register the routes. The spec is the committed file, and the UI can be added in a later
  chunk with an auth decision.
- B) Register them in local only.
- **Recommendation: A.** It keeps P0-01's "exactly one route" rule, and a public API explorer on
  staging would be an unreviewed exposure.

**P6 — A green baseline run on the scratch branch** (D9).
- A) The scratch branch's first push is the chunk tip unchanged, so the review has a green run URL
  next to the two red ones. The chunk branch itself is pushed only after chunk clearance.
- B) Red runs only. The first green run comes when the chunk branch is pushed after clearance.
- **Recommendation: A.** It proves before chunk clearance that the workflow passes on the real code,
  not only that it fails. It is inside D9's single allowed push window: same scratch branch, deleted
  afterwards.

## Open items I am tracking but not asking about

- **T1:** the CI services use the same host ports as Compose (5440, 6390, 9020), so `phpunit.xml`
  needs no CI-only values. Service images are pinned by tag, like Compose. Pinning by digest is a
  later hardening.
- **T2:** the spec lives at `api/openapi/openapi.json` (JSON, pretty-printed by Scramble). The client
  lives at `web/src/api/generated/prodmee.ts`. Both are committed, and both carry a "generated, do not
  edit" header.
- **T3:** `actionlint` is used once through its Docker image to validate `ci.yml` locally. Not a
  dependency, not committed.
- **T4:** the contract job needs no services. If a later Scramble version boots the database during
  export, the job gains the Postgres service.
- **T5:** composer and npm caches use the official actions (`actions/cache` for composer's cache
  directory, `actions/setup-node`'s built-in npm cache). No secrets are involved.
- **T6:** after S1, the old MinIO volume `prodmee_minio-data` stays on your machine until you remove
  it (`docker volume rm prodmee_minio-data`). I don't delete it.
- **T7:** Actions minutes are on the Free quota (not readable without the `user` scope). The review
  reports each run's duration so the cost is visible.

## Deploy-log entry

deploy-log entry: none (no environment yet).

## Rulings

Cleared to build S1–S5 on 2026-11-12 by Claude (CTO), relayed by Pedram.

- **P1 = A**: Orval, pinned exactly.
- **P2 = A**: fail on any production-dependency advisory; dev-only advisories are reported, not
  failed.
- **P3 = B**: stay on GitHub Free. `main` moves only by fast-forward after a green CI run at that
  exact commit, with the run URL in the review, verified by Claude.
- **P4 = A**: Pedram switches on "require actions pinned to a full-length commit SHA" himself.
- **P5 = A**: Scramble's documentation UI routes are not registered.
- **P6 = A**: the scratch branch's first push is the unchanged chunk tip, giving a green baseline run.
- T1–T7 accepted.

Conditions:
- **C1.** Action SHAs: the review shows, verbatim, the `gh api` lookup of each tag and the SHA it
  resolves to, done on the day the workflow is written.
- **C2.** The health code change for Scramble: the existing P0-01 `HealthTest` file must pass
  **unedited**. If any existing test needs changing, stop and report.
- **C3.** Tech-debt row for P0-03: the real S3 bucket's CORS rule (web origin only) must be set in
  Terraform and proven on staging. The local CORS test proves the rule shape only.
- **C4.** Tech-debt row "main not protected by GitHub (Free plan)", triggered by a second contributor
  or phase 8, whichever comes first.
- **C5.** These rulings appended here. Done.
- **Build instruction:** build S1–S5 on `chunk/p0-02-ci`, each sub-step green. In S1, if any SeaweedFS
  proof fails, STOP. After S5, commit, do NOT push, and STOP for the workflow clearance (D9). S6 and
  S7 follow after that clearance.
