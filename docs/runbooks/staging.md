# Runbook — staging

Status: DRAFT v3 · 2026-11-27 (S-01 applied: bootstrap and staging exist; state in S3; finalised in S-03) · Operator: Claude Code (R2,
staging only) · Decision-maker: Pedram

## Hard rules

- Every `aws` and `terraform` command carries `--profile prodmee-staging` (Terraform: `AWS_PROFILE`
  set in the same command line). Never the default profile, never another account.
- At the start of every session: `aws sts get-caller-identity --profile prodmee-staging`; the account
  must be `049681810267`, or stop.
- Nothing is created, changed or destroyed without Pedram's "go" on a saved plan (`terraform plan
  -out`), shown to him in plain language with the monthly cost (R3). A destroy or a replace needs its
  own "go". `terraform apply` only from that saved plan file.
- The account is shared ("Side-projects"): anything not created by our Terraform is not ours. Never
  change or delete it.
- Every resource tagged `Project=prodmee`, `Environment=staging`, `ManagedBy=terraform`.
- No secret is printed, logged, committed or pasted in chat. Claude Code never reads a secret's value
  (`GetSecretValue` is not used, and is denied once permissions are narrowed).
- Seed data only. No real scripts, no real people. `mail.outbound` stays off; `MAIL_MAILER=array`.
- Never `php artisan config:show` or `tinker` on a staging container.

## First apply (S-01, after Pedram's "go")

1. `aws sts get-caller-identity --profile prodmee-staging` → `049681810267`.
2. `cd infra/terraform/bootstrap && AWS_PROFILE=prodmee-staging terraform apply ~/.prodmee-staging/bootstrap.tfplan`
   (the saved plan; local state at `~/.prodmee-staging/bootstrap.tfstate` via the uncommitted
   `backend_override.tf`).
3. Move bootstrap's state into its bucket: delete `backend_override.tf`, rename `backend.tf.later` to
   `backend.tf`, `terraform init -migrate-state`, answer yes; commit the rename.
4. `cd ../staging && AWS_PROFILE=prodmee-staging terraform apply ~/.prodmee-staging/staging.tfplan`
   (local state `~/.prodmee-staging/staging.tfstate`).
5. Move staging's state: delete `backend_override.tf`, `terraform init -migrate-state` (the S3 backend
   in `versions.tf`), answer yes. Then `terraform plan` must say "No changes"; record it.
6. Record the outputs (none is secret) for the GitHub environment's variables (S-02).
7. If an apply stops half way: stop, report what exists (`terraform state list`), and wait; never
   destroy without its own "go".

Done 2026-11-27: bootstrap 6 added; staging 85 added; both states in
`s3://prodmee-staging-tfstate-049681810267/` (`bootstrap/`, `staging/`); `terraform plan` "No changes".
From now on every `terraform` command uses the S3 backend (no override file). The local state copies
in `~/.prodmee-staging/` are kept only as a record of the first apply.

## What exists (2026-11-27)

- Address: https://dzcir7kfa8py8.cloudfront.net (CloudFront E15A1VXSSMG7X4). Nothing deployed yet:
  the web bucket is empty and the services run 0 tasks.
- ECR `049681810267.dkr.ecr.eu-west-1.amazonaws.com/prodmee-staging-api`; cluster `prodmee-staging`;
  task subnets `subnet-0762bbe352fc2e7ff`, `subnet-041ce0d00e63e382b`; task security group
  `sg-02b57e0ed134a29a3`; web bucket `prodmee-staging-web-049681810267`; files bucket
  `prodmee-staging-files-049681810267`; secret `prodmee-staging/app` (empty).
- GitHub roles: `prodmee-staging-github-deploy`, `prodmee-staging-github-plan` (S-02 sets the
  repository's and environment's variables from `terraform output`).

## Entering the three secret values (Pedram)

1. Prepare the values on your Mac, never in a chat or a file in the repository:
   - `APP_KEY`: `cd api && php artisan key:generate --show` (prints a new key; changes nothing).
   - `ANTHROPIC_API_KEY`: a new key for staging in the Anthropic console, with a monthly spend limit.
   - `AUTH_FIXED_CODE`: six digits you choose; not one digit repeated, not a run such as 123456 or 987654.
2. AWS console, region **Europe (Ireland) eu-west-1** → Secrets Manager → Secrets →
   `prodmee-staging/app` → **Retrieve secret value** → **Set secret value** (the secret has none yet).
3. Choose **Key/value**; add three rows, the keys exactly `APP_KEY`, `ANTHROPIC_API_KEY`,
   `AUTH_FIXED_CODE`, each with its value. Save.
4. Tell Claude Code "secrets in". Claude Code never reads the values (it checks only that the three
   keys exist, by name, when S-02 starts).

## Recommended, Pedram's choice (B1, G1)

- **Budget (optional, B1):** activate `Project` as a cost allocation tag (Billing → Cost allocation
  tags; it appears a day after the first tagged resource), then a budget `prodmee-staging` filtered on
  `Project=prodmee`, alerts at 50 %, 80 % and 100 %. Not needed before anything else.
- **GitHub environment (G1):** not set up by hand; the first `deploy-staging` run creates `staging`,
  with no required reviewer. A required reviewer is added when a live environment exists beside
  staging (TD-083).

## GitHub's OIDC subject (S-02)

This repository uses GitHub's **immutable** OIDC subject: the token's `sub` is
`repo:pedram-kh@104519025/prodmee-platform@1454542509:<context>` (owner and repository with their
numeric ids), never `repo:pedram-kh/prodmee-platform:<context>`. Every role GitHub assumes trusts that
exact form with `StringEquals` (`var.github_subject_prefix` in `infra/terraform/staging`): the deploy
role `…:environment:staging`, the plan role `…:ref:refs/heads/main`. Check it with
`gh api repos/pedram-kh/prodmee-platform/actions/oidc/customization/sub`.

## Seed accounts (fictional; sign in with the fixed code)

Every address is `@example.test` (no mail is sent on staging: request a code, then type the fixed code).

| Email | Name | Company and role | Also |
|---|---|---|---|
| olivia@example.test | Olivia Reyes | Lumen Pictures, owner | Committee |
| adam@example.test | Adam Cole | Lumen Pictures, admin | Committee; Gut-check approver on Copper Sky |
| maria@example.test | María Soto | Lumen Pictures, member | Initial review approver on Copper Sky (Spanish) |
| leo@example.test | Leo Park | Lumen Pictures, member | Committee |
| ines@example.test | Inés Romero | Lumen Pictures, member | (Spanish) |
| eva@example.test | Eva Lind | Lumen Pictures, external | On The Long Field and The Quiet Room |
| nora@example.test | Nora Vidal | Northlight Studio, owner | Co-producer of Night Ferry (Spanish) |
| sam@example.test | Sam Ortiz | Northlight Studio, member | |

None is a platform admin (R6d).

## Seed data (S-02)

`staging:seed` as a one-off task (the `migrate` task definition with the command overridden), first
with `--dry-run` (counts only), then for real; a second run must create nothing. Fictional only: two
companies, eight `@example.test` people, ten projects, a co-production, a pipeline at Quadrant, a
showcase. It creates no platform admin and opens no enrolment (R6d). It needs the worker running
(covers).

## The authenticated smoke check (C1)

`staging:smoke-auth --origin=<the staging address>` as a one-off task: a five-minute token for a seed
account, minted and used inside the task, never printed; 200 and no cache hit, or the deploy fails.

## Pedram's admin account on staging (R6d, R8)

Since S-03 (R8): `user:create --email=… --name=… --platform-admin --no-expiry` (dry run first) opens
enrolment with no expiry; it closes for good when the authenticator is set up. The admin's email is
generated at random and given to Pedram in the report only: never in the repository, the seed or this
runbook. `--no-expiry` is refused in production.

Created only when Pedram says he is ready, with his authenticator app at hand:
`user:create --email=… --name=… --platform-admin` as a one-off task (the 24-hour enrolment window
opens with it). Pedram signs in with the fixed code at once and sets up the authenticator; record
that enrolment closed (`user:second-factor`'s status). Never open enrolment on staging
(`--platform-admin`, `user:second-factor --open` or `--reset`) without his word.

## Deploy a commit

1. The commit is on `main` and its CI run is green (link it).
2. GitHub → Actions → `deploy-staging` → Run workflow → SHA (no approval step for now, G1, TD-083).
3. Watch: image built and scanned → pushed → `migrate` task exit 0 → services stable → web uploaded →
   smoke checks.
4. Write the deploy-log entry (`deploy-log.md`, staging format in `STAGING-plan.md`).

## Roll back

- Run `deploy-staging` with the previous deployed SHA; or in ECS, set `api`, `worker` and `scheduler`
  to the previous task definition revision. Record it in the deploy log.

## Restore the database (rehearsal, S-03)

1. RDS → `prodmee-staging` → Restore to point in time → a new instance `prodmee-staging-restore-<date>`
   (a saved plan, Pedram's "go").
2. Connect from a one-off task; compare row counts of the main tables with the live instance.
3. Record the times and counts in the deploy log.
4. Delete the restored instance (its own "go").

## Remove staging entirely

See `STAGING-plan.md` "Rollback". `terraform destroy` with its own "go", after checking that every
resource in the plan carries `Project=prodmee`.

## Calendar subscribe links on staging (CH-010 T6i)

A person's calendar subscribe link is built from `WEB_URL` (today the CloudFront address,
`https://dzcir7kfa8py8.cloudfront.net`). **Staging has no domain of its own yet**: when one arrives
and `WEB_URL` changes, every link made before stops matching. People then make their link again
(the dialog's "Replace link") and add the new one to their calendar app. Nothing on the server needs
changing; the old tokens can be left (they keep working at the old address only while it serves).

## The database password, and the app cannot reach the database (2026-12-04)

The app signs in as the database's master user; RDS manages its password in Secrets Manager and
rotates it **once a year** on staging (since 2026-12-04; next 2027-12-04 23:59 UTC). ECS reads the
password when a task starts, so after any rotation (scheduled, or by hand after a leak) the running
services keep the old one and every new connection fails.

If `/status` shows Database "Failing", or the logs show `password authentication failed for user`:
1. Read, do not change: `aws rds describe-events --source-type db-instance --source-identifier
   prodmee-staging --duration 2880` (look for "Reset master credentials") and the instance's status.
2. If the password was reset (or rotated): force a new deployment of the three services, same image:
   `aws ecs update-service --cluster prodmee-staging --service <api|worker|scheduler>
   --force-new-deployment`, then `aws ecs wait services-stable --cluster prodmee-staging --services
   api worker scheduler`. Never read the secret's value.
3. Check `/api/v1/health` (database ok) and the deploy's three task checks (`files:check-worker`,
   `scheduler:heartbeat --show=5`, `staging:smoke-auth --origin=…`) as one-off tasks of the migrate
   definition.
4. If the database itself is not `available`, stop and report; do not restart anything.

## Where things are

- Region: (Q1). Address: (Q2). Logs: CloudWatch `/prodmee-staging/*`. Secrets: Secrets Manager
  `prodmee-staging/app`. State: S3 `prodmee-staging-tfstate-049681810267`.
