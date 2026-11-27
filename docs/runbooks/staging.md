# Runbook — staging

Status: DRAFT v2 · 2026-11-27 (S-01: first apply, state move, R6d; finalised in S-03) · Operator: Claude Code (R2,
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

## Recommended, Pedram's choice (B1, G1)

- **Budget (optional, B1):** activate `Project` as a cost allocation tag (Billing → Cost allocation
  tags; it appears a day after the first tagged resource), then a budget `prodmee-staging` filtered on
  `Project=prodmee`, alerts at 50 %, 80 % and 100 %. Not needed before anything else.
- **GitHub environment (G1):** not set up by hand; the first `deploy-staging` run creates `staging`,
  with no required reviewer. A required reviewer is added when a live environment exists beside
  staging (TD-083).

## Pedram's admin account on staging (R6d)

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

## Where things are

- Region: (Q1). Address: (Q2). Logs: CloudWatch `/prodmee-staging/*`. Secrets: Secrets Manager
  `prodmee-staging/app`. State: S3 `prodmee-staging-tfstate-049681810267`.
