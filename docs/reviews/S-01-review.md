# S-01 Foundations — review

Status: Built; plans saved; waiting for Pedram's "go" · Branch `chunk/staging-01`, rebased onto `main` =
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
| TD-009 the image scan in CI (Trivy 0.76.2 by `aquasecurity/trivy-action` v0.36.0, pinned by commit; HIGH and CRITICAL with a fix fail) | `.github/workflows/ci.yml` `image` job; `deploy-staging.yml` | BR7. **It fails on today's image (Q12)** |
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

## Questions

- **Q12** (TD-009, the base image's packages): A) `apt-get update && apt-get upgrade -y` in the runtime
  stage; B) a newer pinned base image when one has the fixes; C) fail on CRITICAL only for now, a TD row
  for HIGH. Recommended A. Details in `STAGING-plan.md`.

_Provenance: drafted by Claude Code_
