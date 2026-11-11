# P0-02 inventory — CI gates, maintained S3 stand-in, generated API client

Status: v1 · 2026-11-12 · Author: Claude Code · Chunk: P0-02

PROD-DATA RISK: NONE — read-only GitHub API calls, public registry and documentation reads, and
experiments in a throwaway scratch copy outside the repository. No repository setting was changed.

HEAD at start: `7c5b055` (`P0-01: walk and clearance`) = `origin/main`. Work branch: `chunk/p0-02-ci`.

## Method

- **GitHub:** `gh api` GET calls only. Outputs are quoted below.
- **Packages:** Packagist, the npm registry, the GitHub API and the projects' own wiki/README/source on
  `raw.githubusercontent.com`.
- **Scramble and the client generators were run, not just read about.** I ran them on a **throwaway
  copy** of `api/` (made with `git archive HEAD api`) and in a scratch npm folder, both in the session
  scratchpad. Nothing from those experiments is in the repository. The code changes that made
  Scramble's output correct are proposed in the plan (sub-step S3), not made.
- **SeaweedFS was not run yet.** D2's proof (HeadBucket, presign, CORS) is the plan's first sub-step.

---

## I1 — What the GitHub repository allows today

| Check | Command | Result |
|---|---|---|
| Visibility and owner | `gh api repos/pedram-kh/prodmee-platform` | `private: true`, owner type `User`, default branch `main`, `allow_auto_merge: false`, `delete_branch_on_merge: false` |
| Actions enabled | `…/actions/permissions` | `{"enabled":true,"allowed_actions":"all","sha_pinning_required":false}` |
| Default token permissions | `…/actions/permissions/workflow` | `{"default_workflow_permissions":"read","can_approve_pull_request_reviews":false}` |
| Existing workflows | `…/actions/workflows` | `{"total_count":0,"workflows":[]}` |
| Branch protection | `…/branches/main/protection` | **HTTP 403**: "Upgrade to GitHub Pro or make this repository public to enable this feature." |
| Rulesets | `…/rulesets` and `…/rules/branches/main` | **HTTP 403**, same message |
| Account plan and Actions minutes | `gh api user --jq .plan`, `…/settings/billing/actions` | **not read**. The plan field is empty and the billing endpoints need the `user` token scope (`gh auth refresh -s user`). I did not change the token's scopes |

Conclusions:
- The account is on **GitHub Free**. On a private repository that means **no branch protection and no
  rulesets**, so GitHub cannot enforce "CI must be green to merge" (D8).
- Actions run, with a read-only default token.
- `sha_pinning_required` is a repository setting. Pedram could switch it on himself; it would make
  GitHub itself enforce D6's SHA pinning.
- GitHub's published Free allowance for private repositories is a monthly quota of Actions minutes
  (2,000 minutes at the time of writing, from GitHub's pricing page, not read from the API). Our three
  jobs should take a few minutes per push. The plan keeps an eye on it (concurrency cancels superseded
  runs).

## I2 — Scramble

- **Version:** `dedoc/scramble` v0.13.53 (2026-11-03). It requires `php ^8.1` and
  `illuminate/contracts ^10.0|^11.0|^12.0|^13.0`, so **Laravel 13 is supported**. MIT licence, not
  archived, last push 2026-11-08. Still 0.x: minor releases may break, so pin it.
- **Export command:** `php artisan scramble:export --path=…` writes the OpenAPI 3.1 document.
  `scramble:analyze` reports inference problems ("Matched 1 route for API [default], producing 1
  OpenAPI operation").
- **What it produces for our health route as shipped in P0-01 (scratch copy, unchanged code):**

  ```json
  "servers": [{ "url": "http://localhost/api" }],
  "paths": { "/v1/health": { "get": { "operationId": "v1.health", "tags": ["Health"],
    "responses": { "200": { "content": { "application/json": { "schema": { "type": "string" } } } } } } } }
  ```

  The document is **wrong**: one 200 typed as a *string*, **no 503**, title `Laravel`, and the server
  URL `http://localhost/api`. Scramble cannot infer `response()->json([...], $ok ? 200 : 503)` or the
  `checks` map built in a loop.
- **The code shape Scramble can infer from** (scratch copy only):
  1. The controller returns from two explicit branches, `response()->json(['data' => $result])` and
     `response()->json(['data' => $result], 503)`. Scramble then documents **both 200 and 503**, each
     with the `{data: {status, checks}}` envelope.
  2. `HealthReport::run()` builds `checks` as a literal array with the three fixed keys, with an
     array-shape docblock. Scramble then types `checks` as an object with required `database`,
     `redis` and `storage`, each `enum: ["ok","failing"]`, and `status` as `enum: ["failing","ok"]`.

  Behaviour does not change: same body, same status codes. The P0-01 tests still define it.
- **Still to configure** (plan): API title and version, the server URL (Scramble's `api_path` vs our
  `api/v1` prefix), and that the `/docs/api` UI routes Scramble registers are **not** exposed (one-route
  rule from P0-01). The export only needs the generator, not the UI.

## I3 — TypeScript client generators

Each was run against the corrected scratch spec. "Compiles" means `tsc --noEmit --strict
--noUncheckedIndexedAccess` with **TypeScript 6.0.3**, which `web/` uses.

| Candidate | Latest | Last stable release | Repo activity | Weekly downloads | Peer TypeScript | Output for our spec | Compiles on TS 6 |
|---|---|---|---|---|---|---|---|
| `openapi-typescript` + `openapi-fetch` | 7.13.0 / 0.17.0 | 2026-02-11 | pushed 2026-09-25; 287 open issues | 16.7M / 16.5M | **`^5.x`** | not generated | **Install fails**: `ERESOLVE … peer typescript@"^5.x" from openapi-typescript@7.13.0` (found `typescript@6.0.3`) |
| `@hey-api/openapi-ts` | 0.99.0 | 2026-06-22 (only `next` builds since) | `hey-api/hey-api` pushed 2026-11-08 | 7.5M | `>=5.5.3 \|\| >=6.0.0` | 16 files, ~2,000 lines: an SDK function `v1Health()`, `types.gen.ts`, and a bundled fetch client runtime (`client/`, `core/`). 200 is typed as the response and 503 as an *error* | Yes |
| `orval` (fetch client) | 8.47.0 | 2026-11-07 (weekly releases) | pushed 2026-11-11; 16 open issues | 3.6M | none required (optional peers: prettier, typedoc) | **One file, 144 lines**: types, plus `v1Health(options?: RequestInit)` that returns a union discriminated by `status: 200 \| 503`, each with typed `data`. Plain `fetch`, no runtime dependency | Yes |

Notes:
- Orval's dev-dependency footprint is large. It installs `@orval/*` sub-packages for frameworks we
  don't use (angular, hono, swr, zod, mcp, …). All of it is dev-only; nothing reaches the browser
  except the generated file.
- Neither generated client validates the response at runtime; both cast. P0-01's hand-written
  `isHealthReport` check would go away with TD-001.
- npm 11.20 blocked `esbuild`'s postinstall in the scratch install ("install-scripts" warning).
  Orval still generated fine. To check in CI: `npm ci` must not need approvals.

## I4 — SeaweedFS

| Question | Answer (source) |
|---|---|
| Image | `chrislusf/seaweedfs`. Versioned tags weekly: `4.53` (2026-11-08), `4.52` (2026-11-02), `4.51` (2026-10-26). Multi-arch (amd64, arm64 and more). Apache-2.0; GitHub `seaweedfs/seaweedfs` not archived, pushed 2026-11-11. Releases 4.50–4.53 in October–November 2026 |
| Default command | `ENTRYPOINT ["/entrypoint.sh"]`, `CMD ["mini", "-dir=/data"]` (`docker/Dockerfile.go_build:132,137`). `weed mini` runs master, volume, filer, S3 (port **8333**), WebDAV, Iceberg catalog and the admin UI in one process |
| Credentials | Env `AWS_ACCESS_KEY_ID` / `AWS_SECRET_ACCESS_KEY` seed the S3 identity. Without them it runs in "Allow All" mode, unauthenticated (wiki "Quick Start with weed mini") |
| Bucket at start | Env **`S3_BUCKET`** (comma-separated) or `-bucket=`. Buckets are created **before readiness is announced** (`weed/command/mini.go:1672-1679`, `ensureMiniBuckets(bucketSpec)`) |
| Readiness probe | `GET /healthz` or `/status` on the S3 port (`weed/s3api/s3api_server.go:947-948`). `curl` is in the image (`Dockerfile.go_build:101`) |
| As a GitHub Actions service container | Documented by the project: service containers cannot pass arguments, and the default `CMD` (`mini`) is what makes it work under `services:` with the env vars above. Their example waits on the S3 endpoint with a `curl` loop (wiki "Use as a GitHub Actions service container") |
| HeadBucket | Supported (wiki "Amazon S3 API", line 52) |
| Presigned URLs | Supported (wiki line 198) |
| CORS | `GetBucketCors`/`PutBucketCors`/`DeleteBucketCors` supported (wiki lines 62–64). Global CORS through `-s3.allowedOrigins`, which **defaults to `*` in `weed mini`** (`mini.go:545`). A bucket-level configuration overrides the global one (wiki "S3 CORS", "CORS Configuration Priority") |
| Known gaps that matter to us | None in the operations we use. Unsupported: website hosting, replication, notifications, analytics/inventory/metrics, SelectObjectContent, and the same path as both file and folder (wiki lines 101–188). Our keys are flat slugs |
| Differences from AWS to keep in mind | (1) Global CORS `*` by default, where AWS has no CORS until configured. The plan's CORS test sets a **bucket-level** rule with one origin and checks that another origin is refused, so it proves the rule, not the default. (2) The filer metadata lives in `/data/filerldb2`, so the local volume must cover `/data` (`mini.go`, notes in the usage text) |

## I5 — `docker compose up -d --wait` exits 1 (finding from P0-01)

- **Cause:** `--wait` treats the one-shot `minio-init` container exiting (with code 0) as a failure
  (`P0-01-review.md`, "Live checks").
- **In CI:** Compose is not used. The jobs use GitHub **service containers** with `--health-cmd`
  options, and the runner waits for each service's healthcheck before the steps start. SeaweedFS has
  no init container: `S3_BUCKET` creates the buckets before readiness, and its health command probes
  `/healthz`.
- **Locally:** the SeaweedFS switch removes `minio-init`, so the cause goes away.
  `docker compose up -d --wait` should then exit 0. This is checked in sub-step S1 of the plan.

---

## Premises overturned or qualified

1. **"CI must be green to merge" cannot be enforced by GitHub on this repository today** (I1).
   Branch protection and rulesets answer 403 on a Free private repository. STANDARDS §4.4 ("CI green
   at the pushed commit, cited by run URL") still holds as a process rule. Plan question P3.
2. **"The OpenAPI spec is generated from the code (Scramble)"** (`04-API-DESIGN.md`, Basics). This is
   true only if the code is written so Scramble can infer it (I2). As shipped, the health route
   documents as a 200 *string*. The plan adds a contract rule: every route's spec is checked by a
   test, not trusted.
3. **The most-used generator, `openapi-typescript`, does not install with TypeScript 6** (I3). It
   requires `typescript ^5.x` and its last release was 2026-02-11. Choosing TypeScript 6 in P0-01
   limits the choice of generator.
4. **TD-002's statement that "the MinIO server image cannot create buckets from environment variables
   alone"** (P0-01 plan T1) does not apply to SeaweedFS (`S3_BUCKET`, I4). The one-shot init container
   and the `--wait` problem (I5) go away with it.
5. **P0-01 code changes for P0-02.** `HealthController` and `HealthReport` need the shape from I2. The
   response bytes and status codes stay identical, and the P0-01 tests still pass. This touches code
   from a closed chunk, so it is declared here and in the plan.
6. **Local and CI CORS differ from AWS by default** (I4). SeaweedFS answers CORS for any origin unless
   a bucket rule exists. A test that passes against SeaweedFS's default would prove nothing about
   AWS, which is why the plan's CORS proof uses a bucket-level rule.
