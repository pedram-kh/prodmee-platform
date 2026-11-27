# Staging phase — inventory and plan

Status: Draft for clearance · 2026-11-27 · Branch `chunk/staging-01` from `main` = `f3396b5` · Docs only ·
Nothing created in AWS.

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

## Design (architecture §14)

| Component | Staging as planned |
|---|---|
| Terraform | `infra/terraform/`: `bootstrap/` (the state bucket, applied once with local state then moved), `staging/` (everything else). State in S3 `prodmee-staging-tfstate-049681810267`, versioned, encrypted, native S3 locking (`use_lockfile`). Provider `default_tags` = the three tags. Pinned Terraform and AWS provider versions |
| Network | VPC `prodmee-staging` 10.40.0.0/16 in two availability zones: two public subnets (the load balancer, and the Fargate tasks with public IPs and inbound only from the load balancer) and two private subnets (RDS, ElastiCache). **No NAT gateway** (Q3, saves $35); tasks reach ECR, Secrets Manager, S3 and Anthropic over their public IPs; an S3 gateway endpoint (free) |
| Load balancer | ALB `prodmee-staging`, HTTPS only (ACM), inbound only from CloudFront's origin-facing prefix list plus a secret origin header CloudFront adds; idle timeout set for Sícala's streams (TD-037) |
| CDN | CloudFront: default behaviour the web bucket (Origin Access Control); `/api/*` to the ALB (no caching, all headers, the Authorization header passed); response headers policy with the CSP, HSTS, `frame-ancestors 'none'` (TD-013). One origin for web and API, so `connect-src 'self'` holds |
| Compute | ECS cluster `prodmee-staging`, Fargate, x86: `api` (0.5 vCPU, 1 GB, 1 task), `worker` (0.5 vCPU, 1 GB, 1 task), `scheduler` (0.25 vCPU, 0.5 GB, 1 task); a `migrate` task definition run once per deploy; ECS Exec off |
| Database | RDS PostgreSQL 16, `db.t4g.micro`, 20 GB gp3, single AZ, encrypted, automated backups 7 days with point-in-time recovery, deletion protection on, the master password managed by RDS in Secrets Manager (never in state), not public |
| Cache and queues | ElastiCache Valkey/Redis OSS 7, `cache.t4g.micro`, one node, encryption in transit and at rest, reachable only from the tasks |
| Files | S3 `prodmee-staging-files-049681810267`: private, versioning on, encryption, the CORS rule for the staging origin only (TD-007), the `incoming` lifecycle rule (TD-027) |
| Web | S3 `prodmee-staging-web-049681810267`, private, read only by CloudFront |
| Secrets | Secrets Manager `prodmee-staging/app` (one JSON secret: `APP_KEY`, `ANTHROPIC_API_KEY`, `AUTH_FIXED_CODE`), created **empty** by Terraform; values entered by Pedram; the database password from the RDS-managed secret |
| DNS and TLS | Q2: a Route 53 zone and ACM certificates for a staging subdomain, or the plain CloudFront address |
| Images | ECR `prodmee-staging-api`, scan on push, keep the last 20 images |
| Logs | CloudWatch log groups `/prodmee-staging/{api,worker,scheduler,migrate}`, retention Q6 |
| Access | Q9: a WAF IP allowlist on CloudFront |
| Email | None (R4); `MAIL_MAILER=array` |
| Alarms | CloudWatch alarms to an SNS topic emailed to Pedram: API 5xx, unhealthy targets, RDS storage and CPU, a task stopping repeatedly |

### Deploy flow

1. A commit lands on `main` (fast-forward after CI is green, as today). Nothing deploys on push.
2. **Pedram** (or Claude Code when Pedram says "deploy") starts the GitHub Actions workflow
   `deploy-staging` by hand, giving a commit SHA on `main` whose CI run is green; the workflow refuses
   any other SHA.
3. The workflow signs in to AWS through GitHub's OIDC (a role `prodmee-staging-github-deploy` that
   only this repository's `main` and the `staging` environment can assume; no access keys stored in
   GitHub), builds the image (the same Dockerfile), scans it, pushes it to ECR as `<sha>`.
4. It runs the `migrate` task with the new image and waits for it to exit 0; a failure stops the deploy
   with the old release still serving (migrations are structure only and additive, CLAUDE.md §5).
5. It updates `api`, `worker` and `scheduler` to the new task definitions and waits for them to be
   stable (ECS rolling update with the deployment circuit breaker, which rolls back on its own if the
   new tasks fail health checks).
6. It builds the web with the staging settings, uploads it to the web bucket (hashed assets first,
   `index.html` last) and invalidates `index.html` in CloudFront.
7. It runs the smoke checks (below) and writes their results to the job summary; the operator copies
   them into `deploy-log.md`.

### Monthly cost (eu-west-1, on-demand, USD, before tax)

Prices from the AWS price lists as I know them (2026); the S-01 plan re-checks them with the AWS
Pricing Calculator before Pedram's "go". The account is charged Spanish VAT on top (21 %; this
month's bill shows tax).

| Item | Planned | $/month | Cheaper alternative | Sturdier alternative |
|---|---|---|---|---|
| Fargate `api` + `worker` + `scheduler` (x86) | 0.5/1 GB, 0.5/1 GB, 0.25/0.5 GB | 45 | ARM (Graviton) image: 36; or sleep at night (Q8): about 25 | Two `api` tasks: 63 |
| Application Load Balancer | 1, low traffic | 21 | None worth it under ECS (App Runner instead of ECS: about 10, but it leaves §14) | Same |
| Public IPv4 addresses | ALB (2) + 3 tasks | 18 | Tasks in private subnets behind a NAT instance: about 10 | NAT gateway (private tasks): +35 |
| RDS PostgreSQL 16 | db.t4g.micro, 20 GB, single AZ | 16 | Same is the smallest | db.t4g.small Multi-AZ: 55 |
| ElastiCache | cache.t4g.micro, 1 node | 12 | Redis as a container in the worker task (no persistence): 3 | Two nodes with failover: 24 |
| WAF (IP allowlist, Q9) | 1 web ACL, 1 rule | 6 | No WAF (address only): 0 | Managed rule groups added: 10 |
| Secrets Manager | 2 secrets (ours + RDS's) | 1 | — | — |
| CloudWatch Logs and alarms | ~2 GB a month, 14 days, 6 alarms | 3 | 7 days: 2 | 30 days and Container Insights: 10 |
| S3, CloudFront, ECR, Route 53 | small | 3 | — | — |
| **Total before tax** | | **≈ 125** | **≈ 80** (ARM, sleeping at night, Redis in a container) | **≈ 215** |
| **With 21 % VAT** | | **≈ 151** | **≈ 97** | **≈ 260** |

Not counted: data transfer (small at staging traffic), a domain if one is registered (≈ $13 a year),
error tracking if paid (Q5).

### Chunks

| Chunk | What | AWS changes |
|---|---|---|
| **S-01 Foundations** | Code: TD-010 trusted proxies, TD-004 health limit, TD-009 image scan, the entrypoint's `APP_DEBUG` refusal also for `staging`; `infra/terraform/` (bootstrap and staging) written; `terraform plan` saved and shown to Pedram in plain language with the cost; the deploy workflow written (not run); the runbook. After Pedram's "go" on the saved plan: apply bootstrap, then staging with the services at zero tasks | Creates everything, services at 0 |
| **S-02 First deploy** | Pedram enters the secrets (steps 5–7); the first `deploy-staging` run; `staging:seed`; TD-007, TD-013, TD-027 proven on staging; the deploy-log entry | Images, task revisions, seed rows on staging only |
| **S-03 Operations** | Restore rehearsal (point-in-time restore to a new instance, check row counts, then remove the copy with its own "go"); alarms proven (one triggered on purpose); log retention; TD-016 and TD-037 measured, TD-045 and TD-046 fixed; the deployer's permissions narrowed; the runbook final | A temporary restored instance, then its removal |
| **Walk (one, at the end)** | Pedram on staging, desktop and phone (below) | — |

### Proofs on staging

Automatic after every deploy (the workflow's smoke checks):

- `GET /api/v1/live` 200 and `GET /api/v1/health` 200 with database, Redis and storage `ok`.
- The web's `index.html` comes from CloudFront with the CSP, HSTS and `frame-ancestors` headers.
- `GET /api/v1/auth/options` says `fixedCode: true` (the staging marker).
- `php artisan files:check-worker` as a one-off task: a worker processes one image end to end.
- `scheduler:heartbeat --show=5` as a one-off task: the scheduler ran in the last five minutes.
- The migrate task's exit code and the migrations it ran.

Pedram walks (once, at the end of S-03): sign in with the fixed code (desktop English, phone Spanish);
the admin sign-in refuses it; create a project, upload a cover and a PDF (CORS, the worker), play a
video; Sícala answers on the new key; the greenlight flow to a vote; a stranger's address (another
network, Q9) is refused; the alarm email arrived.

### Rollback

- **To the previous release:** run `deploy-staging` with the previous green SHA (its image is still in
  ECR), or in ECS set the three services back to the previous task definition revision. Migrations are
  additive, so the previous code runs on the newer schema; a migration that is not additive needs its
  own plan, as today.
- **A failed deploy** stops before the services move (migrate failed) or is rolled back by the ECS
  circuit breaker; either way the old release keeps serving.
- **Removing everything of ours:** `terraform destroy` in `infra/terraform/staging` (with its own "go";
  deletion protection on RDS is turned off first in a separate, shown plan), then empty and delete the
  state bucket via `bootstrap`. Terraform only knows what it created, so nothing of hr-platform,
  reviewpilot or kinora is in its plan. Before running it, the plan's resource list is filtered for
  any resource without `Project=prodmee`; there must be none. The Secrets Manager secret is scheduled
  for deletion (7 days), the ECR images go with the repository.

### What Pedram does himself, in order

1. **Budget:** in Billing → Budgets, raise `side-projects-account-interim` or add a budget
   `prodmee-staging` of $200 a month filtered on the tag `Project=prodmee`, with alerts at 50 %, 80 %
   and 100 %; first activate `Project` as a cost allocation tag (Billing → Cost allocation tags; it
   appears a day after the first tagged resource).
2. Answer the plan questions below.
3. If Q2 is A: decide the domain and, if it is new, register it (Route 53 → Domains) or tell me where
   its DNS is.
4. Read the S-01 plan when it comes (what will be created, in plain language, and the monthly cost),
   and say "go".
5. After the apply: in Secrets Manager, open `prodmee-staging/app` → Retrieve → Edit, and put in:
   `APP_KEY` (generate it on your Mac: `cd api && php artisan key:generate --show`; it prints a new key
   and changes nothing), `AUTH_FIXED_CODE` (six digits you choose; not one digit repeated, not a run),
   and `ANTHROPIC_API_KEY`.
6. Create the new Anthropic key for staging in the Anthropic console (a separate key, so it can be
   revoked alone), with a monthly spend limit.
7. Tell me "secrets in". You never paste any value in the chat.
8. On the GitHub repository: Settings → Environments → create `staging` with yourself as required
   reviewer (so a deploy waits for your click).
9. After S-03: confirm the alarm email subscription (the link AWS sends).

### The deployer's narrower permissions (applied in S-03)

`prodmee-staging-deployer` keeps `AdministratorAccess` only while S-01 builds staging. Then it gets a
policy that allows:

- read-only everywhere (`ReadOnlyAccess`, for plans and inventories);
- write only on resources named `prodmee-staging-*` or tagged `Project=prodmee` (condition
  `aws:ResourceTag/Project` and `aws:RequestTag/Project` = `prodmee`) for ECS, ECR, RDS, ElastiCache,
  S3 (the three buckets), CloudFront, WAF, ACM, Route 53 (our zone only), Secrets Manager (`create`,
  `describe`, `delete` on `prodmee-staging/*`, **never** `GetSecretValue` or `PutSecretValue`), CloudWatch
  Logs and alarms, ELB, EC2 networking in our VPC;
- IAM only to create and change roles and policies under the path `/prodmee-staging/`, with a
  permissions boundary that the created roles cannot exceed;
- nothing on IAM users, billing, Organizations or other projects' resources.

The GitHub deploy role is narrower still: push to the ECR repository, register task definitions, run
the migrate task, update the three services, write the web bucket, invalidate the distribution.

### Runbook draft

`docs/runbooks/staging.md` (draft in this commit).

### Deploy-log entry format

The existing template in `docs/runbooks/deploy-log.md`, with `<env>` = `staging` and these staging
fields made explicit:

```
### staging — <date> — PENDING | DEPLOYED | ABORTED
1. Status:
2. Range: <previous deployed SHA (exclusive)> → <SHA>; CI run <URL>
3. Changes carried: <chunk and CH ids>
4. Migrations: <names from the migrate task's log, or none>
5. Pre-deploy reads: <none needed on seed data, or the query and its number>
6. Snapshot: <RDS automated backup time before the deploy, or a manual snapshot id>
7. Infra: <Terraform plan applied: none, or its id and summary>
8. Commands: <staging:seed etc. — dry-run counts — real counts — idempotence>
9. Post-deploy verification: <the smoke checks and their results; the workflow run URL>
10. Flags changed: <flag, from → to, read-back>
11. Operator: Claude Code (R2) | Pedram
12. Anything unexpected:
```

---

## Plan questions

Each with options and my recommendation.

- **Q1 Region.** A) `eu-west-1` Ireland, where the account already works; every service here is
  there; one of the cheapest EU regions. B) `eu-south-2` Spain (the profile's default; closest; a
  little dearer, newer). C) `eu-central-1` Frankfurt. **Recommend A.**
- **Q2 Address.** A) A staging subdomain of a domain Pedram owns or registers (for example
  `staging.<domain>`): a Route 53 zone, ACM certificates, a stable address; needed later for SES. B) The
  plain CloudFront address (`dxxxx.cloudfront.net`): no domain needed, free, changes if the
  distribution is ever rebuilt. **Recommend A if a domain is ready this week; otherwise B now and A
  when SES comes.** Old production's domain (content.prodmee) is not used.
- **Q3 Sizes and network.** A) As planned (smallest sizes, no NAT gateway, tasks in public subnets with
  inbound only from the load balancer). B) Private tasks behind a NAT gateway (+$35). **Recommend A.**
- **Q4 Image architecture.** A) x86, as CI builds today. B) ARM (Graviton), 20 % cheaper on Fargate,
  needs a multi-architecture build in CI. **Recommend A now, B later if cost matters.**
- **Q5 Error tracking.** A) CloudWatch only (logs, a metric filter on errors, an alarm). B) Sentry
  (free tier; a new vendor, a DSN secret, a CSP change for the web). C) Bugsnag. **Recommend A for
  staging; decide B before phase 8.**
- **Q6 Log retention.** A) 14 days. B) 7 days. C) 30 days. **Recommend A.**
- **Q7 Which tech-debt rows wait.** A) As in S3: close 004, 007, 009, 010, 013, 016, 027, 037, 045,
  046; wait 019, 023, 028, 060, 063, 064. B) Also do TD-019 (row-level security) in this phase (a
  chunk of its own, larger). **Recommend A.**
- **Q8 Staging sleeps at night.** A) Always on (≈ $151). B) Services at zero and the database stopped
  from 22:00 to 07:00 and at weekends (a scheduled action; ≈ $110; a first visit in the morning waits
  for the start, about 5 minutes). **Recommend A while phases are built; B if the budget presses.**
- **Q9 Keeping strangers out** (anyone with an email and the fixed code could sign in). A) A WAF IP
  allowlist on CloudFront: only the addresses Pedram lists (home, office, phone hotspot); others get
  403; a new address is one Terraform change ($6 a month). B) A CloudFront function that asks for a
  shared cookie set by visiting a secret link once per device (free; the link is a secret). C) No
  extra protection: an unlisted address and the rate limits. Basic authentication is not an option:
  it uses the same `Authorization` header as the API's tokens. **Recommend A.**
- **Q10 Where deploys run from.** A) A manual GitHub Actions workflow with OIDC (no stored keys; a
  record of every run; Pedram's click on the `staging` environment). B) Claude Code's machine with the
  `prodmee-staging-deployer` profile. **Recommend A; Terraform applies run from Claude Code's machine
  (B), each from a saved plan Pedram approved.**
- **Q11 Architecture §14 on the scheduler.** A) One always-on `scheduler` service running
  `schedule:work` (what the image does). B) An EventBridge scheduled task every minute (a cold start
  each minute). **Recommend A; §14 updated in S-01 if ruled A.**

## Deviations from the phase spec (PHASES.md "Staging")

- SES is not built (R4); the spec lists it.
- The spec lists twelve rows; the kickoff sixteen. Six wait (Q7).
- The spec's exit stays: staging serves the build of the phase before it (phase 3), and a restore is
  done once and logged (S-03).

_Provenance: drafted by Claude Code_
