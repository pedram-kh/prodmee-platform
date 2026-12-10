# Runbook — production and cutover (AWS path: the alternative, NOT IN USE)

> **Not in use** (ruling C1, PROD-COMPOSE-01, 2026-12-10): production runs with Docker Compose on one
> server, `docs/runbooks/deploy-compose.md`. This AWS path is kept as the alternative; nothing here is run.

Status: DRAFT v2 · 2026-12-10 (LEGACY-02 rulings: every production deploy by hand (B4, 2.4), a basic WAF (B5, 2.11)) · v1 · 2026-12-10 (LEGACY-02 run 2) · Operator: the colleague who runs the old platform's
AWS account (ruling R7) · Decision-maker: Pedram · Never run by Claude Code (no AWS call from the
repository's builder, R7).

You were not in this project, so this file says everything you need, in order. Read section 0 once,
then do each section in turn. Every step says what to record in `docs/runbooks/deploy-log.md`
(section 7 has the format). When a step fails, stop, record what you saw, and tell Pedram: never
improvise a fix on the production database.

---

## 0. What this is, and the rules

**What it is.** Prodmee's new platform replaces the old one (the Laravel app you run today). It runs in
your AWS account, built from `infra/terraform/production` in this repository: CloudFront in front, the
web build in a private bucket, the API on ECS Fargate (four roles: `api`, `worker`, `scheduler`, and a
one-off `migrate` task), PostgreSQL 16 on RDS, Valkey on ElastiCache, a private files bucket, and a
private **handover** bucket that carries the old platform's export in and the files manifest out. The
old platform's data is imported once (`legacy:import`), and its files are copied once from the old
bucket (`legacy:files-copy`). At cutover the new platform takes over the old domain (ruling Q15).

**Rules.**

- The old platform, its database and its S3 bucket are **never written to**. The new platform reads
  the old bucket only (a separate get-and-list policy, removed after the rollback window).
- The export holds real people's data. It never goes into a repository, a chat, a ticket, an email,
  a screenshot or a laptop's shared folder. It travels from your machine to the handover bucket and
  is deleted from both after the import (the bucket also deletes everything after 7 days by itself).
- The five tables with secrets are **never exported**: `app_settings`, `sessions`,
  `personal_access_tokens`, `login_codes`, `password_reset_tokens`. The import refuses an export that
  holds any of them.
- Secrets are typed by a person into Secrets Manager (section 1.5). They are never in a file in the
  repository, in `production.tfvars`, in a chat or in a log.
- Nothing is applied without a saved plan you have read: `terraform plan -out=…`, then `terraform
  apply` of that file only. A plan that replaces or destroys the database (`aws_db_instance.main`
  must be replaced) is applied only in the clean start (section 5.2) and never after go-live.
- Every `aws` command in this file uses your production profile: set it once per shell,
  `export AWS_PROFILE=<your profile> AWS_REGION=<region>`, and check `aws sts get-caller-identity`
  names your account. Terraform refuses any other account by itself (`allowed_account_ids`).
- Report counts and codes only: deploy-log entries never hold names, emails or file names.

**Who does what.**

| Who | What |
|---|---|
| You | Your account, DNS, the certificate, the mail provider, Terraform, every deploy (by hand, 2.4), the export, the import, the copy, the switch, the rollback |
| Pedram | Decides the date, walks the platform before the switch, types the platform admin's sign-in, tells users |
| Claude Code | Nothing in your account. Answers questions about the code through Pedram |

---

## 1. What you supply and prepare first

Start these early: some take days.

### 1.1 Values (they go in `production.tfvars` and `backend.hcl` on your machine, never committed)

| Value | Variable | Notes |
|---|---|---|
| Your AWS account id | `account_id` | 12 digits |
| Region | `region` | Expected `eu-west-1` (the default) |
| The domain | `domain` | The old platform's address, which the new one takes over at C6 (for example `app.example.com`) |
| A certificate | `certificate_arn` | ACM, **in us-east-1** (CloudFront needs it there), DNS-validated, covering `domain` |
| The old bucket | `old_bucket_name` | The old platform's files bucket, in this account |
| Its KMS key, if any | `old_bucket_kms_key_arn` | Only if its objects are encrypted with a KMS key (SSE-KMS); leave unset for SSE-S3 |
| Its region, if not `region` | (command option `--old-region`) | Section 4.3 |
| The alarm email | `alarm_email` | A mailbox a person reads; you confirm it (section 2.6) |
| Mail provider | `mail_provider` | `postmark` (first choice) or `ses` |
| Sender | `mail_from_address`, `mail_from_name` | An address of a domain verified with the provider, for example `no-reply@example.com`; name default `Prodmee` |
| State bucket | `backend.hcl` | Section 2.1 |

Sizes are small on purpose (ruling Q14) and are variables or one-line changes: the database is
`db.t4g.micro` (`db_instance_class`); Valkey `cache.t4g.micro`; the API, worker and scheduler 0.5 vCPU
/ 1 GB, 0.5 / 1 GB and 0.25 / 0.5 GB with one task each. **Raise first:** the database class (to
`db.t4g.small`) if the `prodmee-production-db-cpu` alarm fires more than now and then; then the
API's task count (2) if response times grow. Rough cost at these sizes: about $95–110 a month before
mail and Sícala's usage.

### 1.2 Mail: Postmark first, SES as the alternative

Sign-in to the platform is by a six-digit code sent by email, so mail must work before anyone can
sign in. Choose one provider and set `mail_provider`.

**Postmark (first choice).** The platform sends through Postmark's SMTP server
(`smtp.postmarkapp.com`, port 587, TLS), with the server's API token as both user name and password.
No new code is involved.

1. Create a Postmark server for Prodmee (transactional message stream).
2. Add the sender domain under Sender Signatures → Domains; put the DKIM and Return-Path records in
   your DNS; wait until both show verified (usually minutes, up to 48 hours with DNS caching).
3. Postmark reviews new accounts before they may send to any address (until then, only to addresses
   of the verified domain). Ask for approval as soon as the account exists: it usually takes up to a
   business day.
4. Copy the server's API token for section 1.5 (`POSTMARK_SERVER_TOKEN`). It is a secret.

**SES (alternative).** The platform sends with the task's own role (no key).

1. Set `mail_provider = "ses"`. The apply (section 2) creates the domain identity and outputs three
   DKIM CNAME records (`terraform output ses_dkim_records`); put them in your DNS. Verification can take
   **up to 72 hours**.
2. Request **production access** for SES in your region (SES console → Account dashboard → Request
   production access). AWS answers in about a day; until then SES sends only to verified addresses.
   Start this the day you decide on SES.

Record in deploy-log: "Mail: <provider>, domain verified <date>, sending approved <date>."

### 1.3 DNS and the certificate

You control the domain's DNS. Before section 2:

1. Request an ACM certificate **in us-east-1** for `domain`, DNS validation, and add its CNAME.
   Wait for "Issued". That ARN is `certificate_arn`.
2. Lower the TTL of the domain's current record (the one pointing at the old platform) to 60 seconds
   at least a day before cutover, so the switch (C6) and a rollback take effect within minutes.

### 1.4 Things to know about the old bucket

- The new platform reads from it with `s3:ListBucket` and `s3:GetObject` only, and copies each file
  server-side into its own bucket. If the old bucket has a bucket policy that denies other principals
  of the account, add an allow for the role `prodmee-production-task` (get and list only) for the
  rollback window, and remove it in section 6.3.
- The copy reads the keys under `projects/<id>/(cover|file|script|bible|budget)/…`; anything else is
  never read.

### 1.5 The secret values (a person types them; never a file)

After the first apply (section 2.3) a secret `prodmee-production/app` exists with no value. Prepare:

| Key | Value |
|---|---|
| `APP_KEY` | `cd api && php artisan key:generate --show` on any machine with the repository (prints a new key, changes nothing). A new key: never the old platform's |
| `ANTHROPIC_API_KEY` | A new key for production in Pedram's Anthropic console, with a monthly spend limit (Pedram creates it and types it in, or gives it to you in person) |
| `DB_APP_PASSWORD` | The application database user's password (TD-100): at least 32 characters, for example `openssl rand -hex 24` (48 characters) |
| `POSTMARK_SERVER_TOKEN` | Only with Postmark: the server's API token (1.2) |

There is **no** `AUTH_FIXED_CODE` in production: the application refuses to start in production
when that setting is present (test `FixedCodeTest` "(a) the application refuses to start when the fixed
code is set while the environment is production").

AWS console, your region → Secrets Manager → `prodmee-production/app` → Retrieve secret value → Set
secret value → Key/value → the keys exactly as above → Save. Record in deploy-log: "Secret keys
entered: APP_KEY, ANTHROPIC_API_KEY, DB_APP_PASSWORD[, POSTMARK_SERVER_TOKEN]" (names only).

---

## 2. Building production, the first deploy, smoke checks, the platform admin

Tools: Terraform 1.17.2, the AWS CLI v2, Docker, Node from `web/.nvmrc` (with `nvm use`), `jq`.
Work from a clean checkout of the release commit Pedram names (on `main`, with green CI).
The commands below are for **bash** (`bash` first if your shell is zsh).

### 2.1 The state bucket (once)

```bash
ACCOUNT=$(aws sts get-caller-identity --query Account --output text)
aws s3api create-bucket --bucket "prodmee-production-tfstate-$ACCOUNT" \
  --create-bucket-configuration LocationConstraint="$AWS_REGION"
aws s3api put-bucket-versioning --bucket "prodmee-production-tfstate-$ACCOUNT" --versioning-configuration Status=Enabled
aws s3api put-public-access-block --bucket "prodmee-production-tfstate-$ACCOUNT" \
  --public-access-block-configuration BlockPublicAcls=true,IgnorePublicAcls=true,BlockPublicPolicy=true,RestrictPublicBuckets=true
aws s3api put-bucket-encryption --bucket "prodmee-production-tfstate-$ACCOUNT" \
  --server-side-encryption-configuration '{"Rules":[{"ApplyServerSideEncryptionByDefault":{"SSEAlgorithm":"AES256"}}]}'
```

`infra/terraform/production/backend.hcl` (yours; the repository ignores it):

```hcl
bucket       = "prodmee-production-tfstate-<account id>"
key          = "production/terraform.tfstate"
region       = "<region>"
use_lockfile = true
encrypt      = true
```

### 2.2 `infra/terraform/production/production.tfvars` (yours; the repository ignores `*.tfvars`)

```hcl
account_id        = "<12 digits>"
region            = "eu-west-1"
domain            = "<the old platform's domain>"
certificate_arn   = "arn:aws:acm:us-east-1:<account>:certificate/<id>"
old_bucket_name   = "<old bucket>"
# old_bucket_kms_key_arn = "arn:aws:kms:…"   # only for SSE-KMS
alarm_email       = "<a mailbox a person reads>"
mail_provider     = "postmark"
mail_from_address = "no-reply@<domain>"
# domain_live, platform_live, db_* : leave at their defaults until sections 5 and 6 say otherwise
```

### 2.3 First apply

```bash
cd infra/terraform/production
terraform init -backend-config=backend.hcl
terraform plan -var-file=production.tfvars -out=first.tfplan
terraform apply first.tfplan
terraform output
```

Read the plan before applying: everything is "to add", nothing "to destroy". Record the outputs (none
is secret) and the count "N added" in deploy-log. The services exist with **zero** tasks; the web
bucket is empty; the platform answers nothing yet. Then enter the secrets (1.5), and confirm the
alarm emails (2.6).

### 2.4 Deploying (by hand, every time; mirrors `.github/workflows/deploy-staging.yml`)

Every production deploy is done by hand, like this, by you (ruling B4, 2026-12-10): there is no
production deploy workflow and no GitHub role in your account. Deploy only a commit Pedram names, on
`main` with green CI. From a clean checkout of that commit, set once:

```bash
cd infra/terraform/production
REPO=$(terraform output -raw ecr_repository); CLUSTER=$(terraform output -raw cluster)
SUBNETS=$(terraform output -raw task_subnets); SG=$(terraform output -raw task_security_group)
WEB_BUCKET=$(terraform output -raw web_bucket); DIST=$(terraform output -raw distribution_id)
STORAGE=$(terraform output -raw storage_origin); ORIGIN=$(terraform output -raw web_origin)
cd ../../..
SHA=$(git rev-parse HEAD)
NET="awsvpcConfiguration={subnets=[$SUBNETS],securityGroups=[$SG],assignPublicIp=ENABLED}"

# One one-off task, waited for; prints its log; fails when it exits non-zero.
# usage: run_task <role> [artisan command words…]   (role: migrate or worker)
run_task() {
  local role=$1; shift
  local def=${!role}
  local overrides='{}'
  if [ $# -gt 0 ]; then
    overrides=$(jq -cn --args '{containerOverrides:[{name:"app",command:(["artisan"] + $ARGS.positional)}]}' "$@")
  fi
  local task; task=$(aws ecs run-task --cluster "$CLUSTER" --launch-type FARGATE --task-definition "$def" \
    --network-configuration "$NET" --overrides "$overrides" --propagate-tags TASK_DEFINITION \
    --query 'tasks[0].taskArn' --output text)
  aws ecs wait tasks-stopped --cluster "$CLUSTER" --tasks "$task"
  aws logs get-log-events --log-group-name "/prodmee-production/$role" \
    --log-stream-name "$role/app/${task##*/}" --query 'events[].message' --output text || true
  local code; code=$(aws ecs describe-tasks --cluster "$CLUSTER" --tasks "$task" \
    --query 'tasks[0].containers[0].exitCode' --output text)
  [ "$code" = "0" ] || { echo "FAILED: $role $* (exit $code)"; return 1; }
}
```

`aws ecs wait tasks-stopped` gives up after 10 minutes; for the import and the copy (section 4) run
the wait again until the task stops.

1. **Image.** `docker build -t "$REPO:$SHA" api/`, then
   `aws ecr get-login-password | docker login --username AWS --password-stdin "${REPO%%/*}"` and
   `docker push "$REPO:$SHA"`.
2. **Task definitions with the image** (one revision per role):

   ```bash
   for role in api worker scheduler migrate; do
     aws ecs describe-task-definition --task-definition "prodmee-production-$role" --query taskDefinition > current.json
     jq --arg image "$REPO:$SHA" '.containerDefinitions[0].image = $image
       | {family, taskRoleArn, executionRoleArn, networkMode, containerDefinitions, requiresCompatibilities, cpu, memory, runtimePlatform}' current.json > next.json
     arn=$(aws ecs register-task-definition --cli-input-json file://next.json \
       --tags key=Project,value=prodmee key=Environment,value=production key=ManagedBy,value=terraform \
       --query taskDefinition.taskDefinitionArn --output text)
     printf -v "$role" '%s' "$arn"; echo "$role -> $arn"
   done
   rm current.json next.json
   ```

3. **Migrate, then the application user, then two checks** (each must exit 0; stop at the first
   failure — the services have not moved):

   ```bash
   run_task migrate                                  # the image's `migrate` command (structure only)
   run_task migrate db:app-user                      # TD-100: creates or updates prodmee_app (DML only)
   run_task migrate sicala:prices
   run_task migrate app:check-key                    # APP_KEY encrypts, decrypts and signs
   ```

   `db:app-user` reads `DB_APP_PASSWORD` from the secret; run it again after any change of that value
   (section 2.7).
4. **Move the services:**

   ```bash
   for svc in api worker scheduler; do
     aws ecs update-service --cluster "$CLUSTER" --service "$svc" --task-definition "${!svc}" --desired-count 1 > /dev/null
   done
   aws ecs wait services-stable --cluster "$CLUSTER" --services api worker scheduler
   ```

5. **The web:**

   ```bash
   cd web && nvm use && npm ci
   VITE_STORAGE_ORIGIN="$STORAGE" npm run build
   aws s3 sync dist/assets "s3://$WEB_BUCKET/assets" --cache-control 'public, max-age=31536000, immutable'
   aws s3 sync dist "s3://$WEB_BUCKET" --exclude 'assets/*' --cache-control 'no-cache' --delete
   aws cloudfront create-invalidation --distribution-id "$DIST" --paths '/*' > /dev/null
   cd ..
   ```

6. **Feature flags (once, right after the first deploy; each command reads the value back):**

   ```bash
   run_task migrate feature:set mail.outbound on       # real mail (B3); login codes are mailed regardless
   run_task migrate feature:set signup.open off        # no self sign-up
   run_task migrate feature:set content.enabled off    # the content marketplace stays closed
   ```

   Sícala stays as on staging: `sicala.enabled` on (its default), `sicala.show_costs` off (its
   default); nothing to run.

Record in deploy-log: the SHA, the image digest (`aws ecr describe-images`), each task's exit 0, and the
three flags.

### 2.5 Smoke checks (after every deploy)

```bash
curl -fsS "$ORIGIN/api/v1/live" > /dev/null && echo "PASS live"
curl -fsS "$ORIGIN/api/v1/health" | jq -e '.data.status == "ok"' && echo "PASS health"
curl -fsS "$ORIGIN/api/v1/auth/options" | jq -e '.data.fixedCode == false' && echo "PASS no fixed code"
curl -fsSI "$ORIGIN/" | grep -i '^content-security-policy:.*frame-ancestors .none.' && echo "PASS CSP"
scripts/check-csp-parity.sh --origin "$ORIGIN" "$STORAGE" && echo "PASS CSP parity"
curl -fsSI "$ORIGIN/" | grep -i '^strict-transport-security:' && echo "PASS HSTS"
curl -fsSI "$ORIGIN/" | grep -i '^x-robots-tag: noindex, nofollow' && echo "PASS noindex"
curl -fsS "$ORIGIN/robots.txt" | grep -qx 'Disallow: /' && echo "PASS robots"
run_task migrate files:check-worker && echo "PASS worker processes an image"
run_task migrate scheduler:heartbeat --show=5 && echo "PASS scheduler"
```

"noindex" stays in production (Pedram's recommendation, B3): the platform is for signed-in people and
shared links; nothing in it should be found by a search engine. Record each PASS in deploy-log.

### 2.6 Alarms (TD-086)

The apply subscribes `alarm_email` twice (the alarms topic in your region, and the health-check topic
in us-east-1, because Route 53 publishes there). AWS sends two "Subscription Confirmation" mails:
click both links. Then trigger one alarm on purpose and check the mail arrives:

```bash
aws cloudwatch set-alarm-state --alarm-name prodmee-production-api-5xx --state-value ALARM \
  --state-reason "Runbook 2.6: confirming the alarm mail arrives"
```

(Use any alarm name from `aws cloudwatch describe-alarms --alarm-name-prefix prodmee-production
--query 'MetricAlarms[].AlarmName'`.) It returns to OK at its next evaluation. Record in deploy-log:
"Alarm email confirmed (both topics); test alarm received at <time>." The health check
(`/api/v1/health` every 30 s from three regions, TD-101) alarms after 2 minutes of failure.

### 2.7 Database user and password rotation (TD-100, TD-102)

- The `api`, `worker` and `scheduler` tasks sign in as `prodmee_app`: select, insert, update and
  delete only; it cannot change the structure. Only the `migrate` task uses the master user, whose
  password RDS keeps in its own secret and rotates (every 7 days by default); the tasks read it when
  they start, so rotation never locks the application out.
- **Rotation test (TD-102), once before the rehearsal:** in RDS → the database → Rotate the master
  secret now, then `run_task migrate db:counts` must exit 0 (a new task reads the new password).
  Record "Master password rotation tested: exit 0".
- To change `DB_APP_PASSWORD`: set the new value in the secret, `run_task migrate db:app-user`, then
  `aws ecs update-service --cluster "$CLUSTER" --service <each> --force-new-deployment`.

### 2.8 Backups and a tested restore (TD-084, TD-085)

RDS keeps daily backups for 14 days (the rollback window) and allows a restore to any second in that
time; deletion protection is on. **Before the rehearsal (TD-085), test a restore once:**

1. RDS → the database → Actions → Restore to point in time → latest restorable time → identifier
   `prodmee-production-restore-test`, same subnet group and security group, `db.t4g.micro`. Wait for
   "Available".
2. Compare: `run_task migrate db:counts` against the live database, then once more against the copy by
   adding `"environment":[{"name":"DB_HOST","value":"<the copy's endpoint>"}]` to the container
   override (edit the `overrides` line of `run_task` for this one run). The table names and counts
   must match.
3. Delete the copy (no final snapshot). Record: "Restore test: <time>, N tables, counts equal, copy
   deleted."

### 2.9 The platform admin

Pedram's own account, so he can see the admin console:

```bash
run_task migrate user:create --email=<Pedram's address> --name=<his name> --platform-admin
```

(Typed by you with the values Pedram gives you; nothing is recorded but "platform admin created".)
He signs in with the emailed code, then enrols the second factor within 24 hours (the platform asks).

### 2.10 C3: the empty snapshot

When 2.1–2.9 are done, the database is empty but for its structure, the application user and the
platform admin. Take the snapshot the clean start returns to:

```bash
aws rds create-db-snapshot --db-instance-identifier prodmee-production \
  --db-snapshot-identifier "prodmee-production-empty-$SHA"
aws rds wait db-snapshot-available --db-snapshot-identifier "prodmee-production-empty-$SHA"
```

Record the snapshot id in deploy-log (C3).

### 2.11 The web application firewall (ruling B5)

Terraform puts a basic firewall in front of CloudFront (`waf.tf`, in us-east-1): AWS's list of known
bad addresses (blocked), AWS's standard rules (blocked, except over-large request bodies, which are only
counted because the API takes longer texts), and a rate limit on sign-in (more than 100 requests in 5
minutes from one address to `/api/v1/auth/` are blocked). About $8–10 a month. Nothing to set up. If a
person reports a save or a sign-in refused with a plain "403" page: AWS console → WAF & Shield
(us-east-1) → Web ACLs → `prodmee-production-edge` → Sampled requests shows which rule matched; tell
Pedram the rule's name (not the person's data) before changing anything.

---

## 3. The export (C2)

The import reads exactly the old platform's export as DBeaver writes it: one JSON file per table, named
`<table>_<yyyymmddhhmm>.json` (DBeaver adds underscores around reserved names, such as
`_comments__…json`; that is expected), each holding `{"<table>": [ … rows … ]}`. All files of one export
carry the same date suffix.

1. Connect DBeaver to the old platform's database with a **read-only** user (a user with SELECT only,
   or the connection's "Read-only connection" option ticked). Nothing is written to the old database.
2. Select these **19 tables** and Export Data → JSON, one file per table, default file name pattern
   (`${table}_${timestamp}`), UTF-8, into a new folder on your machine that is **not** inside any git
   repository and not synced to a cloud drive:
   - the 13 the import reads: `users`, `invitations`, `buyers`, `projects`, `project_user`,
     `project_files`, `project_checklist`, `project_links`, `comments`, `pitches`, `showcases`,
     `showcase_project`, `usage_events`;
   - 6 it ignores (accepted, not read; leaving them out is also fine): `cache`, `cache_locks`, `jobs`,
     `job_batches`, `failed_jobs`, `migrations`.
3. **Never** these five (they hold secrets; the import refuses the whole export if one is present):
   `app_settings`, `sessions`, `personal_access_tokens`, `login_codes`, `password_reset_tokens`.
4. Record the SHA-256 of each file (names and hashes only) in deploy-log:
   `shasum -a 256 *.json`.
5. Upload to the handover bucket, encrypted, under a folder named by the suffix:

   ```bash
   HANDOVER=$(cd infra/terraform/production && terraform output -raw handover_bucket)
   aws s3 cp <export folder>/ "s3://$HANDOVER/exports/<suffix>/" --recursive --sse AES256
   ```

   The bucket refuses an unencrypted upload or a plain-HTTP request. The task reads only `exports/`
   and writes only `manifests/`.
6. Delete the folder on your machine once the import has run (section 4.2), and empty the trash.

---

## 4. The rehearsal on production (before the switch)

The new platform still serves nobody (only its CloudFront address, which nobody knows). The rehearsal
is the real import, done early: if it is right, cutover repeats it on a fresh export; if not, the
clean start (5.2) returns to empty.

### 4.1 Dry run

```bash
run_task worker legacy:import --source="s3://$HANDOVER/exports/<suffix>/" --dry-run
```

It downloads the 13 tables into a private temporary folder of the task (removed at the end, whatever
happens), does the whole import inside a transaction and rolls it back. Read its report (counts per
table: imported, skipped, refused, and lists of rows left out with their codes). Record the counts.

### 4.2 Import

```bash
run_task worker legacy:import --source="s3://$HANDOVER/exports/<suffix>/" \
  --manifest="s3://$HANDOVER/manifests/<suffix>.json"
```

The company is "Ítaca Films" (ruling Q2). Every project's type comes from its origin (ruling R5):
external → coproduction, internal → proprietary; the report shows both counts. The import **refuses**
a database that has already been used (anyone signed in, a project not from this import, any
activity) or an export with another suffix than the one already imported: use the clean start (5.2).
Running it again on the same export skips everything already imported.

### 4.3 File copy

```bash
run_task worker legacy:files-copy --manifest="s3://$HANDOVER/manifests/<suffix>.json" \
  --old-bucket=<old bucket> --dry-run          # add --old-region=<r> if the old bucket is elsewhere
run_task worker legacy:files-copy --manifest="s3://$HANDOVER/manifests/<suffix>.json" \
  --old-bucket=<old bucket>
```

For each file: it checks the old key is one the old platform could have written for that project
(TD-030) and exists; copies it server-side into the platform's own bucket; compares the SHA-256; then
runs the platform's own checks and processing (type, size, PDF text and pages, image thumbnails).
Covers are set once their image is ready. The report gives, per collection (covers, documents,
videos), copied / skipped / missing / rejected / failed, with a list of each file left out by code.
**Any failure exits non-zero**: run it again (it skips what is done). It only reads the old bucket.

Three large PDFs (318, 103 and 103 MB) are copied and open and download normally; reading them as text
stops at its time and size limits, so their reading shows "Too long to read as text", and if their
pages cannot be drawn the page picker says so (TD-118). Nothing is broken; nothing is hidden.

### 4.4 Reconciliation (C5)

```bash
run_task migrate db:counts
```

Compare with the import's report and MIGRATION-PLAN §4: users, projects (117 in the 2026-12-08 export:
37 coproduction, 80 proprietary), files copied + missing + rejected = files in the manifest. Record
counts only.

### 4.5 Pedram walks the temporary address

Give Pedram the CloudFront address (`terraform output -raw cloudfront_address`). He signs in as the
platform admin and walks: projects, files and covers, a document's pages, a share link, a showcase,
Sícala. He says "pass" or lists what to fix. Nothing about real people goes into the report.

Then remove the export and the manifest from the handover bucket:

```bash
aws s3 rm "s3://$HANDOVER/" --recursive
```

---

## 5. Cutover (MIGRATION-PLAN §6)

### 5.1 The steps

| Step | Who | What | Record |
|---|---|---|---|
| C0 | Pedram | Announce the date and a short freeze window to users | Message sent |
| C1 | You | Old platform read-only: banner on, the API's write routes off | Time |
| C2 | You | A fresh export (section 3) | File hashes |
| — | You | Clean start (5.2): the rehearsal's data out, back to C3's empty database | Snapshot ids |
| C4 | You | Import and copy (4.1–4.3) on the fresh export | The reports' counts |
| C5 | You, Pedram | Reconciliation (4.4) and Pedram's spot checks on the CloudFront address | Pass / fail |
| C6 | You | The domain switch (5.3) | Time |
| C7 | You, Pedram | Smoke test (5.4) | Results |
| C8 | Pedram | Email users: the new sign-in, what is new | Sent |

### 5.2 The clean start (before go-live only)

Back to the empty database of C3, and an empty files bucket. Use it before the cutover import, and
whenever a rehearsal has to be redone. **It is impossible once live**: `platform_live = true` makes the
plan refuse it, deletion protection cannot be turned off any more, and the empty snapshot is deleted at
C6. In code, the import also refuses a database that has been used (4.2).

1. Scale to zero: `for s in api worker scheduler; do aws ecs update-service --cluster "$CLUSTER"
   --service $s --desired-count 0 > /dev/null; done`.
2. In `production.tfvars`: `db_deletion_protection = false`. Plan (it must say 1 to change, an in-place
   update of `aws_db_instance.main`), apply.
3. In `production.tfvars`: `db_clean_start_snapshot = "prodmee-production-empty-<sha>"` (C3's) and raise
   `db_generation` by one. Plan: it must say `aws_db_instance.main` must be **replaced** (and
   `terraform_data.db_generation`), nothing else destroyed. Apply. The used database leaves a final
   snapshot `prodmee-production-final-g<old generation>` and the new one is restored from C3.
4. In `production.tfvars`: `db_deletion_protection = true`. Plan, apply.
5. Empty the files bucket, every version (it holds the rehearsal's files):

   ```bash
   FILES=$(cd infra/terraform/production && terraform output -raw files_bucket)
   while :; do
     batch=$(aws s3api list-object-versions --bucket "$FILES" --max-items 1000 \
       --query '{Objects: [Versions[].{Key:Key,VersionId:VersionId}, DeleteMarkers[].{Key:Key,VersionId:VersionId}][] }' --output json)
     [ "$(jq '.Objects | length' <<< "$batch")" -gt 0 ] || break
     aws s3api delete-objects --bucket "$FILES" --delete "$batch" > /dev/null
   done
   ```

6. Deploy again (2.4 steps 3 and 4 only: `migrate` is a no-op on C3's structure unless the release
   moved; then the services), and the smoke checks (2.5).
7. Delete the final snapshot of the used database once you no longer need it (it holds the rehearsal's
   real data): `aws rds delete-db-snapshot --db-snapshot-identifier prodmee-production-final-g<n>`.

Record each step's plan summary ("1 to change", "2 to replace") and the snapshot ids.

### 5.3 C6: the domain switch

1. In `production.tfvars`: `domain_live = true` and `platform_live = true`;
   `db_clean_start_snapshot` back to unset (leaving it set is refused once live). Plan: CloudFront gains
   the domain and the certificate, the tasks' `APP_URL`/`WEB_URL` move to the domain, the health check
   moves to the domain; nothing is destroyed. Apply.
2. Deploy again (2.4 steps 2–4, the same image: the task definitions now carry the domain), so the
   running tasks use it.
3. DNS: point `domain` at the CloudFront distribution (`terraform output -raw
   cloudfront_domain_for_dns`): an alias (A and AAAA) in Route 53, or a CNAME elsewhere. Keep the old
   record's value written down for rollback.
4. Delete the empty snapshot: `aws rds delete-db-snapshot --db-snapshot-identifier
   prodmee-production-empty-<sha>`, and any `prodmee-production-final-g*` left from rehearsals.

Record the time of the DNS change.

### 5.4 C7: smoke test on the domain

`ORIGIN=https://<domain>`, then 2.5's checks. Then by hand, with Pedram: sign in (the code arrives by
real mail), open projects, open a file, a share link, a showcase, an old showcase link with an old
project number (it must open the same project), Sícala answers. Record each result. At C7 at the
latest Pedram decides whether the rollback window stays open (section 6).

---

## 6. Rollback, the 14-day window, and removing old-bucket access

### 6.1 Before C6

Abandon: lift the old platform's read-only mode. Nothing changed for users. The new platform stays as
it is (or clean start, 5.2).

### 6.2 After C6, within 14 days (ruling Q15)

1. DNS: point `domain` back at the old platform (the value written down in 5.3).
2. Lift the old platform's read-only mode.
3. Tell Pedram: anything created on the new platform since C6 would need to be entered again.
4. Leave the new platform running (scaled down if you like) until Pedram decides.

Record the time and the reason (no personal data).

### 6.3 After the window

1. In `production.tfvars`: `old_bucket_access = false`. Plan: only the policy `old_bucket_read` is
   destroyed. Apply. If you added an allow to the old bucket's own policy (1.4), remove it.
2. The old platform stays read-only for a further 30 days, then its data is archived (a final snapshot
   kept) and its infrastructure retired (MIGRATION-PLAN §7) — your call with Pedram.

Record "Old bucket access removed <date>".

---

## 7. What goes into `docs/runbooks/deploy-log.md`

Send each entry to Pedram (he commits it; you do not need repository access). Counts, ids, times and
codes only: never a name, an email address, a file name or a secret.

```
## <date> — production: <step>
Who: <you>
Commit: <sha>   Image: <digest>
What: <one line>
Result: <PASS / counts / ids>
Notes: <anything unexpected>
```

| Section | Entry |
|---|---|
| 1.2 | Mail provider, verification and approval dates |
| 1.5 | Secret key names entered |
| 2.3 | First apply: N added; outputs |
| 2.4 | Deploy: SHA, digest, task exits, flags set |
| 2.5 | Smoke checks: each PASS |
| 2.6 | Alarm email confirmed, test alarm received |
| 2.7 | Rotation tested |
| 2.8 | Restore test: tables, counts equal, copy deleted |
| 2.9 | Platform admin created |
| 2.10 | C3 snapshot id |
| 3 | Export: suffix, 19 file hashes (names of tables, not of people) |
| 4.1–4.4 | Dry run, import, copy, reconciliation: counts |
| 4.5 | Walk: pass / fail; handover bucket emptied |
| 5.2 | Each clean start: plan summaries, snapshot ids |
| 5.3–5.4 | C6 time; C7 results; snapshots deleted |
| 6 | Rollback (if any); old bucket access removed |
