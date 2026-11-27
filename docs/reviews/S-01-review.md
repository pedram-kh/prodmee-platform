# S-01 Foundations — review

Status: "Go" given (2026-11-27, with Q12 = A, C1, G1, B1, K1–K4); apply after `main` moves · Branch `chunk/staging-01`, rebased onto `main` =
`0bab8b6` (CH-005 landed) · Plan `STAGING-plan.md` (ruled Q1–Q11, R5, R6) · Not pushed · Nothing created
in AWS.

PROD-DATA RISK: NONE. Small hardening fixes with tests; Terraform written and planned only. Old
production (content.prodmee) is not touched; nothing prepares production.

## What shipped

| Piece | Where | Proof |
|---|---|---|
| TD-010 trusted proxies: only the load balancer's subnets, only `X-Forwarded-For`; `TrustProxies::at()` still wins (tests) | `app/Http/Middleware/TrustLoadBalancer.php`, `config/prodmee/http.php` (`TRUSTED_PROXIES`), `bootstrap/app.php` | `tests/Feature/Http/EdgeTest.php` (6 tests); BR1–BR3 |
| TD-004 `/health` 30 a minute per client address; never turns an outage into a 500 (the limit fails open when its cache is down) | `app/Http/Middleware/ThrottleHealth.php`, `routes/api.php` | `EdgeTest` (3 tests); the image smoke test step 4 (Redis down → 503); BR4, BR5 |
| The entrypoint refuses `APP_DEBUG=true` on staging as on production | `api/docker/entrypoint.sh` | `scripts/smoke-image.sh` 1d; BR6 |
| TD-009 the image scan in CI (Trivy 0.76.2 by `aquasecurity/trivy-action` v0.36.0, pinned by commit): a report of every HIGH and CRITICAL finding, then a scan that fails on those with a fix; Q12 = A: Debian's security updates in the build (TD-082) | `.github/workflows/ci.yml` `image` job; `deploy-staging.yml`; `api/Dockerfile` | BR7; the failing scan finds **0** on the rebuilt image (107 reported, none with a fix) |
| R6: the fixed code at the first step for platform admins too; the console's second factor unchanged | `FixedCode::matches`, comments in `config/prodmee/auth.php`, `AttemptLogin` | `FixedCodeTest` "(d, R6) a platform admin signs in … the console still asks for the authenticator", "(d) the admin console's second factor refuses the fixed code"; BR9 |
| Terraform: `bootstrap/` (state bucket) and `staging/` (92 resources in all) | `infra/terraform/` | `fmt`, `validate`, plans saved, tag check PASS on both |
| CI `terraform` job: fmt, validate, the tag check's self-test; on `main`, once staging exists, a read-only plan and the tag check | `.github/workflows/ci.yml`, `scripts/check-terraform-tags.py`, `.test.sh` | BR8; actionlint |
| `deploy-staging` (manual, OIDC, written, not run) | `.github/workflows/deploy-staging.yml` | actionlint |
| Docs | `STAGING-plan.md` (rulings, the link design, costs, walk, steps), architecture §14, 05-SECURITY v2.2 (R6), TD-079, runbook `staging.md`, deploy-log PENDING, ACTIVE-PHASE | — |

## The CloudFront-to-load-balancer link

A CloudFront VPC origin to an internal load balancer (no public address; private subnets): the hop
runs over AWS's private connection, never the public internet. HTTP on that hop until a domain brings a
certificate. Details: `STAGING-plan.md`, "The CloudFront-to-load-balancer link".

## Tests and gates

`S-01-gates.txt` (at `896791e` plus this work): API 1323 passed; Larastan no errors; Pint; web lint; the
contract; Terraform `fmt` and `validate`; the tag check's self-test; actionlint; the image built and its
smoke test passed (all steps, 1d new); the Trivy scan: 109 findings (Q12).

## Break-reverts

Nine, all caught: `S-01-break-reverts.md`.

## Found while building

1. **The `/health` limit turned an outage into a 500** (the image smoke test, step 4: with Redis down,
   500 instead of 503): a `throttle:` limiter keeps its counts in Redis. Replaced by `ThrottleHealth`,
   which skips the limit, never the report, when its cache is unreachable (BR5).
2. **`TrustProxies::at()` was ignored by the first version** (`DevicesTest` failed): the override now
   honours it, as Laravel's own middleware does.
3. **Devices' country needs CloudFront's headers forwarded:** `/api/*` uses the managed origin request
   policy `AllViewerAndCloudFrontHeaders-2022-06` (so `CloudFront-Viewer-Country` reaches the API).

## Deviations and honest limits

1. **TD-009's gate fails today** (Q12): the CI `image` job would be red with it until the base image's
   Debian packages are updated. This branch is not pushed; Q12 decides.
2. **TD-027 moves to S-02:** the `incoming` objects' keys end in `/incoming`; a lifecycle prefix cannot
   match them (a tag or a key change is needed).
3. **CI's untagged-resource check** plans with a read-only role this apply creates; until it exists and
   `STAGING_PLAN_ROLE_ARN` is set, CI runs `fmt`, `validate` and the self-test, and the check ran on both
   saved plans (PASS).
4. **The first apply uses local state** outside the repository (an uncommitted `backend_override.tf`),
   so the plan Pedram approves is the one applied; the state then moves into the bucket (runbook).
5. **The CloudFront-to-ALB hop is HTTP** on AWS's private connection (no domain, Q2).
6. **The alarm topic has no subscriber yet** (S-03; no address in the repository).
7. **`ReadOnlyAccess` for CI's plan role**, with explicit denials of secret values, SSM parameters, log
   contents, KMS decryption, database data and any object but our state; it could still list other
   projects' resources (as an inventory does).

## The "go" (Pedram, 2026-11-27) and its checks

- **Q12 = A:** `apt-get update && apt-get upgrade` in the runtime stage's one apt layer, then `apt-get
  clean`. Rebuilt image (Debian 13.8): the failing scan (HIGH and CRITICAL with a fix) finds 0; the
  report scan lists 107 without a fix (106 Debian packages: `affected`, `fix_deferred`,
  `will_not_fix`; 1 in the FrankenPHP binary, `go-jose` v3.0.5, no fixed version). The image smoke
  test passes, 24 of 24. TD-082: the image now depends on the build date.
- **C1:** `/api/*` uses AWS's `Managed-CachingDisabled` (4135ea2d-6df8-44a3-9df3-4b5a84be39ad) with
  `Managed-AllViewerAndCloudFrontHeaders-2022-06` (33f36d7e-f396-46d9-90e0-52428a34d9dc). AWS's guide
  "Configure CloudFront to forward the Authorization header" lists "Use an origin request policy that
  forwards all viewer headers to the origin" as one of three ways; this policy includes "All headers in
  the viewer request" (so `X-Company` too); for POST, PUT, PATCH and DELETE CloudFront does not remove
  the header even by default; with caching off, AWS's warning about serving a cached authorized answer
  does not apply. The guide names `Managed-AllViewer`, not this policy: S-02's authenticated smoke call
  proves it.
- **G1, B1:** no GitHub environment by hand (TD-083); the budget is optional (runbook).
- **K1:** `postgres 16.16 available` (db.t4g.micro orderable) and `valkey 8.1` (family `valkey8`) in
  eu-west-1: no version change.
- **K2:** the guide's "Option 1: Allow traffic from the CloudFront managed prefix list" for an IPv4 VPC
  origin: the rule as planned; no change.
- **K3:** no resource was unnamed: the earlier summary table miscounted two rows (Network is 24, not 22:
  1 VPC, 4 subnets, the gateway, 2 route tables, 4 links, the S3 endpoint, the default security group,
  4 security groups, 6 rules; Files and web is 13, not 14), and a "+1 unnamed" row made the sum. The
  corrected table is in the report.
- **K4:** the CI `terraform` job's plan steps run only on `main` with `STAGING_PLAN_ROLE_ARN` set; on a
  branch push, and before the role exists, the job runs fmt, validate and the self-test only (proven by
  CI on the pushed branch).
- **Re-plan (R3):** staging 85 to add (was 86), 0 to change, 0 to destroy; compared resource by
  resource with the plan Pedram saw: only `aws_cloudfront_cache_policy.api` removed, and only
  `aws_cloudfront_distribution.main`'s `/api/*` `cache_policy_id` changed (from to-be-created to the
  managed ID). Tag check PASS. Bootstrap unchanged (6).

## Final gate board and close

Full board **19 of 19** at `2d075a2` with a clean tree (`S-01-final-gate-board.txt`): API 1323 passed,
Larastan, Pint, composer audit, web typecheck, lint, Prettier, 419 unit tests, i18n parity, npm audit,
the contract, e2e on the build 61 passed (11 skipped) and on the dev server 61 passed, the web smoke
test, the image build and smoke test, actionlint. The swapped language order, e2e on the production
build only: 61 passed, 11 skipped (`S-01-final-gate-board-swapped-e2e.txt`). Pushed on Pedram's "go";
CI follows in "S-01: CI green and close"; the applies only after `main` has moved.

CI green at `100ca5a`, all six jobs: https://github.com/pedram-kh/prodmee-platform/actions/runs/46072992617 (e2e 22m29s, image 6m46s with both Trivy steps passing,
api 4m58s, web 3m10s, contract 1m31s, terraform 28s: fmt, validate and the self-test passed; the
plan and its tag check skipped, as they must before the plan role exists, K4). `main` is
fast-forwarded to "S-01: CI green and close" after CI is green at it; the applies follow.

_Provenance: drafted by Claude Code_
