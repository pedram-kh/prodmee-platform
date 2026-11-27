# Runbook — staging

Status: DRAFT · 2026-11-27 (Staging phase plan; finalised in S-03) · Operator: Claude Code (R2,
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

## Deploy a commit

1. The commit is on `main` and its CI run is green (link it).
2. GitHub → Actions → `deploy-staging` → Run workflow → SHA. Pedram approves the `staging`
   environment.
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
