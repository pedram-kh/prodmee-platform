# Staging phase — inventory and plan

Status: Ruled (Q1–Q12, R5, R6, C1, G1, B1, K1–K4; Pedram, 2026-11-27); S-01: "go" given; apply after `main` moves · Branch
`chunk/staging-01` · Nothing created in AWS.

PROD-DATA RISK: NONE. Staging is a new, empty environment with seed data only. Old production
(content.prodmee) is not touched. No production is created or prepared (R2).

---

## What we are building and why

Prodmee runs only on Pedram's Mac and in CI today. The Staging phase gives it a real home on AWS: one
small copy of the platform, at a private address, that runs the current `main`, so Pedram can try
each phase on real infrastructure before anyone else sees it, and so the deployment surprises
(networking, permissions, secrets, the load balancer) are found now, not at launch.

What it is, in one picture: the browser reaches **CloudFront**. CloudFront serves the web app from a
private **S3** bucket and passes `/api/*` to a **load balancer**. Behind it, three small **ECS Fargate**
services run the same image CI already builds and tests: `api`, `worker` (Horizon) and `scheduler`.
They use **RDS PostgreSQL 16**, **ElastiCache** (Redis-compatible), a private **S3** files bucket and
**Secrets Manager**. Everything lives in its own VPC, is built by **Terraform**, and is named and tagged
`prodmee-staging`. There is no email on staging for now (R4): Pedram signs in with the fixed code
(CH-005).

### PROTOTYPE COVERAGE

| Feature or screen | Coverage | As planned |
|---|---|---|
| Staging environment | Not in the prototype | Infrastructure; the prototype is one HTML file with no environments |
| The deploy workflow | Not in the prototype | A manual GitHub Actions run |
| Staging seed data | Not in the prototype | A command that makes fictional companies, people and projects |
| The "Staging" marker on sign-in | Not in the prototype | CH-005 (R4g) |

No screen changes in this phase except the ones CH-005 adds.

---

## Inventory

### S1 — The AWS account (read-only, 2026-11-27, profile `prodmee-staging`)

`aws sts get-caller-identity` → account `049681810267` (expected). Not in an AWS Organization. The
profile's default region is `eu-south-2` (Spain). Raw outputs: kept out of the repository (they name
other projects' resources); summarised here.

**Regions in use:** only `eu-west-1` (Ireland) holds resources; `us-east-1` holds one IAM instance
profile and a payment instrument (global). The other 16 enabled regions hold only their default VPC.

**What exists, none of it ours (never changed or deleted by this phase):**

| Project (from tags and names) | Region | Resources |
|---|---|---|
| `hr-platform` (HR staging) | eu-west-1 | EC2 `hr-staging-app` (t3.large, running), Elastic IP, RDS `hr-staging-db` (PostgreSQL 16.13, db.t4g.medium), a snapshot, S3 `hr-staging-documents-…` and `hr-staging-backups-…`, SSM parameters under `/hr-staging/`, security groups, a key pair, IAM role `hr-staging-ec2-role` |
| `reviewpilot` | eu-west-1 | App Runner `reviewpilot-backend`, RDS `reviewpilot-db` (PostgreSQL 18.4, db.t4g.micro), EC2 `reviewpilot-bastion` (t4g.nano), a NAT gateway and Elastic IP, two private subnets and a route table **inside the default VPC**, an EventBridge rule, secrets `reviewpilot-backend/prod-env-secrets` and an events connection, IAM roles `reviewpilot-*` |
| `kinora` | global | IAM user `kinora-brain-dev`, role `kinora-brain-mcp-exec` |
| Other | global | IAM user `cursor-dev` |

**VPCs:** only default VPCs (172.31.0.0/16) in every region; in eu-west-1 the default VPC is used by
hr-platform and reviewpilot. **Prodmee gets its own VPC** (10.40.0.0/16, chosen not to overlap 172.31).

**Databases:** two RDS instances above (not ours). No ElastiCache anywhere.
**Buckets:** the two hr-staging buckets. **DNS:** no Route 53 hosted zone and no registered domain.
**Certificates:** none (ACM, every region checked). **CloudFront:** none. **ECR, ECS, Lambda, ELB:**
none. **SES (eu-west-1):** sandbox (production access off), sending enabled.

**IAM users:** `cursor-dev`, `kinora-brain-dev`, `prodmee-staging-deployer` (created 2026-11-27, policy
`AdministratorAccess`, the profile this phase uses).

**Cost:** this month to 2026-11-27, **$205.39** (EC2 compute $60.01, RDS $62.25, EC2-Other $38.47, VPC
$6.41, App Runner $2.20, Secrets Manager $0.35, S3 $0.05, tax $35.64). October: **$264.83**.

**Budget:** one exists, `side-projects-account-interim`, **$230 a month**, alerts at 100 % actual and
100 % forecast. The account is already near it without Prodmee; staging (about $160 a month with
tax, below) would push it past every month. Pedram's step 1 below.

**How Prodmee stays apart:** its own VPC, subnets, security groups and route tables; every name starts
`prodmee-staging-`; every resource tagged `Project=prodmee`, `Environment=staging`,
`ManagedBy=terraform` (a Terraform provider `default_tags` block, and a test in CI that the plan has no
untagged resource); IAM for Prodmee limited to `prodmee-staging-*` names once narrowed (below);
Terraform's own state lists only what it created, so `terraform destroy` can only remove ours.

### S2 — What the application needs to run (from the repository)

| Need | Where it is | Staging |
|---|---|---|
| The API image | `api/Dockerfile` (FrankenPHP 1.13.5, PHP 8.4, linux/amd64 as CI builds it), port 8080, `docker/entrypoint.sh` roles `web`, `worker`, `scheduler`, `migrate`, `artisan` | Pushed to ECR by SHA; one task definition per role |
| Required settings | entrypoint `REQUIRED`: `APP_KEY WEB_URL DB_HOST DB_DATABASE DB_USERNAME DB_PASSWORD REDIS_HOST AWS_BUCKET AWS_DEFAULT_REGION` (refuses to start without them, names only) | From Terraform (plain) and Secrets Manager (secret) |
| Other settings | `APP_ENV` (**must be `staging`**: the image defaults to `production`, and CH-005 refuses the fixed code in production), `APP_URL`, `APP_DEBUG=false`, `LOG_CHANNEL=stderr`, `LOG_LEVEL`, `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`, `SESSION_DRIVER` (unused: bearer tokens), `CORS_ALLOWED_ORIGINS`, `FILESYSTEM_DISK=s3`, `MAIL_MAILER=array`, `MAIL_FROM_*`, `ANTHROPIC_API_KEY`, `AUTH_FIXED_CODE`, `PENNANT_STORE` (database) | Task definitions |
| Secrets | `APP_KEY`, the database password, `ANTHROPIC_API_KEY`, `AUTH_FIXED_CODE` | Secrets Manager; values entered by Pedram; the RDS password managed by RDS itself; Terraform holds no value |
| Files | `config/filesystems.php` `s3` disk; with no key set, the SDK uses the task role | A task role with access to the one files bucket; no access keys |
| Queues | Horizon supervisors `critical`, `default`, `images` (`config/horizon.php`); sign-in codes on `critical` | The `worker` service |
| Scheduler | `routes/console.php` (prunes nightly, heartbeat every minute); `schedule:work` | The `scheduler` service, one task (architecture §14 says "scheduled task"; one always-on task running `schedule:work` is what the image does and is cheaper to reason about; §14 is updated once Q11 is ruled) |
| Worker tools | poppler-utils for PDFs (P2-06), image processing | In the image already |
| Migrations | `php artisan migrate --force` via the `migrate` role; never on boot (CLAUDE.md §7) | A one-off ECS task in each deploy, before the services move |
| Health | `GET /api/v1/live` (process only), `GET /api/v1/health` (database, Redis, storage; 503 when failing) | ALB target health on `/live`; the deploy's smoke test on `/health` |
| Bucket CORS | `php artisan storage:cors` (local); TD-007 | The CORS rule in Terraform, the staging origin only |
| Web build | `npm ci && npm run build` (Node 26); CSP as a meta tag with `VITE_API_ORIGIN`, `VITE_STORAGE_ORIGIN` (`web/vite.config.ts`) | Built in the deploy job; uploaded to S3; the CSP as a CloudFront response header (TD-013) |
| Seed data | `database/seeders/DatabaseSeeder.php` only; `user:create`, `company:create`, `add-member`; the e2e seed is test-only | A new `staging:seed` command (S-02): fictional companies, people and projects; `--dry-run`, `--limit`; refuses unless `APP_ENV=staging` |
| Mail | `mail.outbound` off outside `local` (flag); sign-in codes are always sent | `MAIL_MAILER=array`: nothing leaves and nothing is written to a log (the `log` mailer would put real codes in CloudWatch) |
| Old Catalyst / old production | — | Not touched |

### S3 — The staging tech-debt rows

| Row | What it needs | This phase? |
|---|---|---|
| TD-004 health rate limit | Throttle `/health` per IP (after TD-010) | **Closes** in S-01 |
| TD-007 bucket CORS | The rule in Terraform, staging origin only; proven by an upload on staging | **Closes** in S-02 |
| TD-009 image scan | A pinned scanner in the `image` job, failing on high or critical | **Closes** in S-01 |
| TD-010 trusted proxies | Trust only the VPC's balancer range for forwarded headers, with a test | **Closes** in S-01 |
| TD-013 CSP as a header | CloudFront response headers policy (CSP, `frame-ancestors 'none'`, HSTS) | **Closes** in S-02 |
| TD-016 `last_used_at` writes | Measure on staging; throttle only if it shows | **Closes** in S-03 (measured; fixed only if needed) |
| TD-019 Postgres row-level security | A non-owner application role and policies on every company table | **Waits** (Q7): its own chunk before phase 8 data; staging creates the database so it can be added later |
| TD-023 WebKit and Firefox in e2e | Two more Playwright projects | **Waits** (Q7): independent of staging; Pedram's phone on staging is the first real-device look |
| TD-027 incoming-upload lifecycle | A lifecycle rule (1 day) on the files bucket | **Closes** in S-02 |
| TD-028 virus scanning | A scanning step before `ready` | **Waits** (Q7): before the first real customer upload; staging holds seed files only |
| TD-037 Sícala stream capacity | Measure; set FrankenPHP threads and the ALB idle timeout | **Closes** in S-03 |
| TD-045 a stream after suspension | Check the company's status before each provider call | **Closes** in S-03 (small code fix, test) |
| TD-046 a suspended company's jobs | `WithCompany` skips them | **Closes** in S-03 (small code fix, test) |
| TD-060 expired link shows raw XML | A CDN in front of storage, or an in-app expired page | **Waits** (Q7): CloudFront serves the web only; files stay direct presigned S3 links |
| TD-063 full masters | A transfer service | **Waits** (Q7): no company asks |
| TD-064 notify cast and crew | SES, unsubscribe, bounces | **Waits** (Q7): no SES on staging (R4) |

### S4 — `docs/services.md`: undecided items staging needs

| Item | Status in services.md | What staging needs | Plan |
|---|---|---|---|
| AWS account | "Needed by the Staging phase" | The account exists ("Side-projects", shared) | Recorded; Prodmee kept apart (S1) |
| SES | "Needed by the Staging phase" | Not for now (R4) | Later: below |
| Error tracking | "Decide before it" (Sentry, Bugsnag, CloudWatch only) | A choice | Q5 |
| Domain and DNS | "Needed by the Staging phase" | A staging address | Q2 |
| Anthropic | Exists | A **new** key for staging | Pedram enters it (step 6) |

**SES later (when staging gets real mail):** verify the staging domain in SES (DKIM records in Route
53), request production access (days), set `MAIL_MAILER=ses` and a `MAIL_FROM_ADDRESS` on that domain,
give the task role `ses:SendEmail` for that identity only, then remove the fixed code (TD-079) and turn
`mail.outbound` on when wanted. Needs the domain (Q2 option A).

---

## Rulings (Pedram, 2026-11-27)

| Ruling | As ruled |
|---|---|
| Q1 Region | `eu-west-1` Ireland |
| Q2 Address | The plain CloudFront address for now; no domain, no Route 53 zone, no SES. A domain comes later with real mail |
| Q3 Sizes and network | Smallest sizes; no NAT gateway |
| Q4 Image | x86, as CI builds today |
| Q5 Error tracking | CloudWatch only |
| Q6 Log retention | 14 days |
| Q7 Tech debt | Close TD-004, 007, 009, 010, 013, 016, 027, 037, 045, 046 in this phase; TD-019, 023, 028, 060, 063, 064 wait |
| Q8 Night | Always on |
| Q9 Strangers | No WAF and no secret link. The site is marked "do not index": an `X-Robots-Tag: noindex, nofollow` response header from CloudFront on every answer, and a `robots.txt` that disallows everything; the deploy's smoke checks prove both |
| Q10 Deploys | A manual GitHub Actions run with OIDC; Terraform from Claude Code's machine, each apply from a saved plan Pedram approved |
| Q11 Scheduler | One always-on `scheduler` service; architecture §14 updated |
| Cost | The standard version, none of the cheaper cuts |
| R5 | No local look for CH-005: its L1–L5 join the one staging walk at the end of S-03 (below) |
| Q12 | A: Debian's security updates in the image build (one layer); the scan fails on HIGH and CRITICAL with a fix, reports those without one; TD-082 (the image depends on the build date) |
| C1 | API answers are never cached: `/api/*` uses AWS's managed `CachingDisabled` (ID 4135ea2d-…); `Authorization` and `X-Company` reach the API through `AllViewerAndCloudFrontHeaders-2022-06` (all viewer headers; AWS lists "an origin request policy that forwards all viewer headers" as a way to forward `Authorization`). S-02 proves it with an authenticated call |
| G1 | No GitHub environment set up by hand; the first deploy creates `staging`, no required reviewer (TD-083) |
| B1 | The Prodmee budget is optional, Pedram's choice (runbook) |
| K1 | PostgreSQL 16.16 (`available`, db.t4g.micro orderable) and Valkey 8.1 exist in eu-west-1 (checked 2026-11-27) |
| K2 | AWS's VPC origins guide: "Option 1: Allow traffic from the CloudFront managed prefix list … use only `com.amazonaws.global.cloudfront.origin-facing`" for IPv4: the rule as planned |
| R6 | On staging the fixed code is accepted at the **first** sign-in step for platform admins too (replaces R4d). The console's second factor is unchanged (authenticator code; the fixed code refused there); recovery codes and its lockout unchanged; an admin's fixed-code sign-in is recorded `method: fixed_code`. Enrolment exposure: the admin account is created, or its enrolment opened, on staging only when Pedram says he is ready, and he sets up his authenticator straight away (runbook S-02; Pedram's steps below) |

## The CloudFront-to-load-balancer link (the design point of Q2)

With no domain there is no certificate for a load balancer, and the hop from CloudFront to it carries
sign-in tokens. It must not cross the public internet as plain HTTP.

**Chosen: a CloudFront VPC origin to an internal load balancer.**

```
browser ──HTTPS (CloudFront's certificate, *.cloudfront.net)──▶ CloudFront
   CloudFront ──/api/* : VPC origin, AWS's private connection into our VPC (HTTP:80)──▶ internal ALB
                                                    (private subnets, no public address)
   internal ALB ──HTTP:8080 inside the VPC──▶ api tasks (public subnets, inbound only from the ALB)
   CloudFront ──default: Origin Access Control──▶ web bucket (private)
```

- The load balancer is `internal`: it has no public address and nothing on the internet can reach it.
  CloudFront reaches it through a **VPC origin**, which AWS describes as "a private, secure connection"
  from CloudFront into the VPC's private subnets (CloudFront's own network interfaces in our private
  subnets; the VPC needs its internet gateway attached, which it has for the tasks' way out).
- The load balancer's security group admits port 80 only from CloudFront's origin-facing prefix list
  (`com.amazonaws.global.cloudfront.origin-facing`); with no public address, only a VPC origin in this
  account can use it.
- What stays: the hop inside AWS is HTTP, unencrypted on AWS's private network. HTTPS on that hop
  needs a certificate for a name we own: it comes with the domain (later, with real mail), and the
  change is one listener and the origin's protocol.
- Forwarded addresses (TD-010): the hop into the load balancer comes from CloudFront's interfaces in
  our private subnets, so the application trusts `X-Forwarded-For` only from 10.40.10.0/24 and
  10.40.11.0/24, and only that header.
- Cost: AWS lists no charge for VPC origins. The internal load balancer has **no public IPv4
  addresses** (−$7.30 a month against the plan's public ALB).
- Network layout change: the load balancer moves from the public to the private subnets; the tasks
  stay in the public subnets (no NAT, Q3) with inbound only from the load balancer.
- Rejected: a public ALB with a secret header from CloudFront (the hop would cross the public
  internet as HTTP); a self-signed certificate (CloudFront rejects origins whose certificate it cannot
  verify); a domain now (Q2).

## Design (architecture §14)

| Component | Staging as built in `infra/terraform/staging` |
|---|---|
| Terraform | `bootstrap/` (the state bucket) and `staging/`. Terraform 1.17.2 and AWS provider 6.73.0 pinned (lock files for Linux and macOS). Provider `allowed_account_ids = ["049681810267"]`, `profile = "prodmee-staging"`, `default_tags` = the three tags. First apply with local state outside the repository (so the plan approved is exactly the one applied), then the state moves to S3 `prodmee-staging-tfstate-049681810267` (versioned, encrypted, TLS only, native locking) |
| Network | VPC `prodmee-staging` 10.40.0.0/16 (the default VPC is not used), eu-west-1a and 1b: public subnets 10.40.0.0/24, 10.40.1.0/24 (tasks); private 10.40.10.0/24, 10.40.11.0/24 (load balancer, database, cache, CloudFront's VPC origin). Internet gateway; no NAT (Q3); S3 gateway endpoint (free); our VPC's default security group closed |
| Load balancer | Internal ALB `prodmee-staging`, HTTP:80 from CloudFront's VPC origin only; target group on port 8080, health `/api/v1/live`; invalid headers dropped; idle timeout 120 s (TD-037 measures it) |
| CDN | CloudFront, default certificate, HTTP/2 and 3, PriceClass_100. Default: the web bucket (Origin Access Control), `CachingOptimized`, a viewer function that serves `index.html` for app routes (an API 404 stays a 404). `/api/*`: the VPC origin, HTTPS only, AWS's `CachingDisabled` (C1), all viewer and CloudFront headers forwarded (`CloudFront-Viewer-Country` for devices, P1-07), read timeout 60 s. One response headers policy on both: CSP (the build's policy plus `frame-ancestors 'none'`, TD-013), HSTS, `X-Frame-Options: DENY`, `nosniff`, referrer policy, `X-Robots-Tag: noindex, nofollow` (Q9) |
| Compute | ECS cluster `prodmee-staging`, Fargate x86: `api` 0.5 vCPU/1 GB, `worker` 0.5/1 GB, `scheduler` 0.25/0.5 GB (one task, never two during a deploy), `migrate` 0.25/0.5 GB (one-off). Services created at **zero** tasks; deployment circuit breaker with rollback; ECS Exec off; tags propagated |
| Settings | `APP_ENV=staging`, `APP_DEBUG=false`, `MAIL_MAILER=array`, `LOG_CHANNEL=stderr`, `TRUSTED_PROXIES` = the private subnets, `REDIS_HOST=tls://…`, `DB_SSLMODE=require`, `CORS_ALLOWED_ORIGINS` and `APP_URL`/`WEB_URL` = the CloudFront address, S3 by the task role (no keys) |
| Database | RDS PostgreSQL 16.16, `db.t4g.micro`, 20 GB gp3 (grows to 50), single AZ, encrypted, `rds.force_ssl`, backups 7 days with point-in-time recovery, **deletion protection on**, final snapshot on delete, master password managed by RDS in Secrets Manager (never in state), not public |
| Cache and queues | ElastiCache Valkey 8.1, `cache.t4g.micro`, one node, encryption in transit and at rest |
| Files | S3 `prodmee-staging-files-049681810267`: private, versioned, encrypted, TLS only, CORS for the CloudFront address only (POST, GET, PUT; ETag; TD-007), old versions expire after 30 days, unfinished multipart uploads after 2. The `incoming` rule (TD-027) is S-02: those keys end in `/incoming`, which a lifecycle prefix cannot match |
| Web | S3 `prodmee-staging-web-049681810267`: private, read only by our distribution, TLS only |
| Secrets | `prodmee-staging/app`, created **empty** (no version): Pedram enters `APP_KEY`, `ANTHROPIC_API_KEY`, `AUTH_FIXED_CODE`; the database password is RDS's own secret. Only the execution role reads them |
| Images | ECR `prodmee-staging-api`, immutable tags, scan on push, the last 20 kept |
| Logs and alarms | `/prodmee-staging/{api,worker,scheduler,migrate}`, 14 days (Q6). Alarms to SNS `prodmee-staging-alarms` (the email subscription in S-03): API 5xx, unhealthy targets, database CPU and free storage, and an application-errors metric from the logs (Q5) |
| GitHub | The account's first GitHub OIDC provider; `prodmee-staging-github-deploy` (only this repository's `staging` environment; push to our ECR, register task definitions, run tasks, update the three services, write the web bucket, invalidate the distribution); `prodmee-staging-github-plan` (only `main`; read-only, denied secret values, SSM parameters, log contents and any object but our state) for CI's plan and tag check |
| Email | None (R4); `MAIL_MAILER=array` |

### Deploy flow

1. A commit lands on `main` (fast-forward after CI is green, as today). Nothing deploys on push.
2. Pedram, or Claude Code when Pedram says "deploy", starts `deploy-staging` (Actions → Run
   workflow) with a full SHA on `main`. The `staging` environment waits for Pedram's approval.
3. The workflow refuses a SHA that is not on `main` or has no green CI run; assumes
   `prodmee-staging-github-deploy` by OIDC; checks the account is `049681810267`.
4. It builds the image, scans it (Trivy, HIGH and CRITICAL with a fix fail it; TD-009), pushes it to
   ECR as the SHA, and registers the four task definitions with it.
5. It runs `migrate` as one task and waits; anything but exit 0 stops the deploy with the old release
   serving. The migration log lines go to the job output.
6. It moves `api`, `worker` and `scheduler` to the new revisions (one task each) and waits for them to
   be stable; the circuit breaker rolls a failing service back.
7. It builds the web, uploads the hashed assets (cached a year) and then the rest (`no-cache`), and
   invalidates the distribution.
8. Smoke checks (below); any failure fails the run. The operator writes the deploy-log entry.

### Monthly cost (eu-west-1, on-demand, USD), re-checked 2026-11-27

Each price from the AWS Price List API for EU (Ireland), the source the AWS Pricing Calculator uses
(`aws pricing get-products`, read-only), 730 hours a month.

| Item | Planned | Price | $/month |
|---|---|---|---|
| Fargate `api` | 0.5 vCPU, 1 GB | $0.04048 per vCPU-hour, $0.004445 per GB-hour | 18.02 |
| Fargate `worker` | 0.5 vCPU, 1 GB | same | 18.02 |
| Fargate `scheduler` | 0.25 vCPU, 0.5 GB | same | 9.01 |
| Load balancer (internal) | 1, about 0.3 LCU | $0.0252 an hour, $0.008 per LCU-hour | 20.15 |
| Public IPv4 | the 3 tasks (the ALB has none) | $0.005 an hour each | 10.95 |
| RDS PostgreSQL | db.t4g.micro single AZ, 20 GB gp3 | $0.017 an hour, $0.127 per GB-month | 14.95 |
| ElastiCache Valkey | cache.t4g.micro, 1 node | $0.0136 an hour | 9.93 |
| Secrets Manager | 2 secrets | $0.40 each | 0.80 |
| CloudWatch | ~2 GB logs, 14 days; 5 alarms; 1 custom metric | $0.57 per GB ingested, $0.03 per GB-month, $0.10 an alarm, $0.30 a metric | 2.17 |
| ECR | ~2 GB | $0.10 per GB-month | 0.20 |
| S3 | a few GB | $0.023 per GB-month | 0.10 |
| CloudFront, its function, VPC origin | staging traffic | inside the always-free tier (1 TB, 10 M requests, 2 M function calls); no VPC origin charge | 0.00 |
| One-off tasks (migrate, smoke checks) | a few minutes a deploy | Fargate | ≈ 0.05 |
| **Total before tax** | | | **≈ 104.35** |
| **With 21 % VAT** | | | **≈ 126.26** |

Against the estimate (≈ 125 before tax, ≈ 151 with VAT): **≈ 20.65 less before tax (≈ 24.99 with
VAT)**: no WAF (Q9, −6), an internal load balancer with no public addresses (−7.30), Valkey's lower
price (−2), RDS (−1), the rest rounding. Not counted: data transfer from the tasks (Anthropic calls,
small), a future domain.

The cheaper and sturdier alternatives per large item (the earlier table) stand; the ruling is the
standard version.

### Chunks

| Chunk | What | AWS changes |
|---|---|---|
| **S-01 Foundations** (this) | TD-010, TD-004, TD-009 (Q12), the entrypoint's `APP_DEBUG` refusal on staging, R6, C1; `infra/terraform/`; the `terraform` CI job and the tag check; `deploy-staging` (written); the runbook; the deploy-log entry. On Pedram's "go": apply bootstrap, then staging, from the saved plans | 91 resources (6 + 85), services at 0 |
| **S-02 First deploy** | GitHub environment and variables; Pedram enters the secrets; the first `deploy-staging`; `staging:seed`; Pedram's admin account and its authenticator when he says he is ready (R6d); TD-007, TD-013, TD-027 proven | Images, task revisions, seed rows on staging only |
| **S-03 Operations** | Restore rehearsal; alarms proven and the email subscription; TD-016 and TD-037 measured; TD-045 and TD-046 fixed; the deployer's permissions narrowed; the runbook final | A temporary restored instance, then its removal (its own "go") |
| **Walk (one, at the end)** | Pedram on staging (below) | — |

### Proofs on staging

Automatic after every deploy (the workflow's smoke checks; each fails the run):

- `GET /api/v1/live` 200; `GET /api/v1/health` 200 with database, Redis and storage `ok`.
- `GET /api/v1/auth/options` says `fixedCode: true`.
- The page's headers: CSP with `frame-ancestors 'none'`, HSTS, `X-Robots-Tag: noindex, nofollow`;
  the API's answers carry `X-Robots-Tag` too; `robots.txt` has `Disallow: /` (Q9).
- `files:check-worker` and `scheduler:heartbeat --show=5` as one-off tasks, each exit 0.
- **C1 (built in S-02):** an authenticated call through CloudFront (`GET /api/v1/me` with a smoke
  account's token, minted inside a one-off task and never printed) answers 200, and its `X-Cache`
  header is not a hit.
- The migrate task's exit code and its log lines.

Pedram walks (once, at the end of S-03), desktop English and phone Spanish:

- **W1 (CH-005 L1):** the sign-in page shows the "Staging" notice, in English and in Spanish.
- **W2 (CH-005 L2):** a person who is not a platform admin signs in with the fixed code.
- **W3 (CH-005 L3):** a wrong code is refused.
- **W4 (CH-005 L4, changed by R6):** the platform admin signs in with the fixed code at the first
  step; the console then asks for the authenticator code; the fixed code is refused there; the
  authenticator's code opens it.
- **W5 (CH-005 L5):** the value removed from the secret and the services restarted (Claude Code, on
  Pedram's word): the notice is gone and the fixed code is refused; the value put back.
- W6: create a project, upload a cover and a PDF (CORS, the worker), play a video; Sícala answers on
  the new key; the greenlight flow to a vote.
- W7: the site does not appear in a search engine's "site:" query after a week (Q9; informative).
- W8: the alarm email arrived (one alarm triggered on purpose in S-03).

### Rollback

- **To the previous release:** run `deploy-staging` with the previous deployed SHA (its image is in
  ECR), or set the three services back to the previous task definition revision. Migrations are
  additive, so the previous code runs on the newer schema.
- **A failed deploy** stops before the services move (migrate failed) or is rolled back by the
  circuit breaker; the old release keeps serving.
- **Removing everything of ours:** `terraform destroy` in `staging` (its own "go"; the database's
  deletion protection is turned off first by a separate, shown plan; a final snapshot is taken), then
  the state bucket (its `prevent_destroy` removed by a shown change). Terraform knows only what it
  created; before running, the destroy plan goes through the same tag check (every resource
  `Project=prodmee`). The secret is scheduled for deletion (7 days); the OIDC provider is ours and goes
  with it.

### What Pedram does himself, in order

1. **Budget (optional, B1):** activate `Project` as a cost allocation tag (Billing → Cost allocation tags; it can be
   selected a day after the first tagged resource exists), then add a budget `prodmee-staging`, $150 a
   month, filtered on `Project=prodmee`, alerts at 50 %, 80 % and 100 % (actual) and 100 %
   (forecast). Raise or re-scope `side-projects-account-interim` ($230; this month already $205):
   staging adds ≈ $126 a month with VAT.
2. ~~GitHub environment~~: not needed (G1): the first deploy creates it; its variables are set in
   S-02 from Terraform's outputs (none is secret).
3. ~~"go"~~: given 2026-11-27.
4. After the apply (S-02): create the staging Anthropic key (Anthropic console, its own key, a monthly
   spend limit); generate an `APP_KEY` on your Mac (`cd api && php artisan key:generate --show`; it
   prints a key and changes nothing); choose the six-digit fixed code. In AWS Secrets Manager →
   `prodmee-staging/app` → Retrieve secret value → Set secret value → Key/value: `APP_KEY`,
   `ANTHROPIC_API_KEY`, `AUTH_FIXED_CODE`. Tell me "secrets in"; never paste a value in the chat.
5. **Your admin account (R6d):** say when you are ready, with your authenticator app at hand. Only
   then is your platform-admin account created on staging (its 24-hour enrolment window opens with
   it); sign in and set up the authenticator straight away. Enrolment is never opened on staging
   without your word.
6. After S-03: confirm the alarm email subscription (the link AWS sends).

### The deployer's narrower permissions (applied in S-03)

As in the first draft, without WAF and Route 53 (none on staging): read-only everywhere; write only on
resources named `prodmee-staging-*` or tagged `Project=prodmee` for ECS, ECR, RDS, ElastiCache, S3 (our
four buckets), CloudFront, ELB, EC2 networking in our VPC, CloudWatch, SNS, Secrets Manager (create,
describe, delete on `prodmee-staging/*`; never `GetSecretValue` or `PutSecretValue`); IAM only under the
`prodmee-staging-*` names with a permissions boundary; nothing on IAM users, billing or other
projects.

### Runbook and deploy log

`docs/runbooks/staging.md` (bootstrap, the first apply, the state move, deploys, rollback, restore,
removal, R6d); the deploy-log entry for staging is opened PENDING (`docs/runbooks/deploy-log.md`).

## Plan questions (for S-01)

- **Q12 The image's Debian packages (TD-009).** Ruled A (above). The pinned scan (Trivy 0.76.2, HIGH and CRITICAL with
  a fix) fails on today's image: 109 findings, all Debian packages of the base image (Kerberos
  libraries, `libgpgme`, `libzstd1`, `linux-libc-dev`), each with a fixed version in Debian. A probe
  image with `apt-get upgrade` added finds 0. A) Add `apt-get update && apt-get upgrade -y` to the
  runtime stage of `api/Dockerfile` (security updates at every build; the build is less reproducible,
  the scan keeps it honest). B) Move to a newer pinned base image digest when FrankenPHP publishes one
  with the fixes (reproducible; the CI gate stays red until then). C) Fail on CRITICAL only for now,
  report HIGH, and a TD row. **Recommend A.** Until ruled, the gate is written but the `image` job
  would fail with it: this branch is not pushed.

## Deviations from the phase spec (PHASES.md "Staging") and the kickoff

- SES is not built (R4).
- The spec lists twelve rows, the kickoff sixteen; six wait (Q7).
- TD-027's `incoming` lifecycle rule moves to S-02 (the keys end in `/incoming`).
- CI's untagged-resource check plans with a read-only role that this apply creates: until it exists
  (and `STAGING_PLAN_ROLE_ARN` is set), CI runs `fmt`, `validate` and the check's self-test, and the
  check runs on every saved plan before Pedram's "go" (it passed on both).
- The exit stays: staging serves the build of the phase before it, and a restore is done once and
  logged (S-03).

_Provenance: drafted by Claude Code_
