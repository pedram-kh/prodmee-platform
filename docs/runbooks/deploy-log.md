# Deploy log

The one record of what runs where. Newest first. An entry is opened as PENDING by the docs commit of
the change that creates the obligation; later batches stack onto it until it is deployed.

## Template

```
### <env> — <date> — PENDING | DEPLOYED
1. Status: PENDING | DEPLOYED | ABORTED
2. Range: <from SHA (exclusive)> → <to SHA>
3. Changes carried: <chunk / CH ids>
4. Migrations: <names, or none>
5. Pre-deploy reads: <query → number returned, or not read>
6. Snapshot: <ID, date verified, available yes/no>
7. Infra: <worker restart, scheduler, env changes, new services>
8. Commands: <name — dry-run counts — real counts — idempotence check>
9. Post-deploy verification: <checks and results>
10. Flags changed: <flag, from → to, read-back>
11. Operator: <name>
12. Anything unexpected: <write "none observed" only if checked; silence is not valid>
```

Fields nobody checked are written `not read`.

---

### staging — 2026-11-28 — DEPLOYED (infrastructure change; no application deployed)
1. Status: DEPLOYED (two in-place changes)
2. Range: Terraform at `cd4c1e6` (`chunk/staging-02`, before `main` moved: Pedram's ruling "S-02 — GO
   NOW ON THE SAVED PLAN", a recorded deviation)
3. Changes carried: S-02 (`iam.tf` TagOnCreate; `storage.tf` the incoming/ lifecycle rule, TD-027)
4. Migrations: none
5. Pre-deploy reads: caller identity `049681810267`; a fresh plan identical to the saved one
6. Snapshot: not needed (no data change)
7. Infra: `~/.prodmee-staging/s02.tfplan` applied: 0 added, 2 changed, 0 destroyed; then `terraform
   plan`: "No changes"
8. Commands: none
9. Post-deploy verification: the bucket's lifecycle lists `abandoned-incoming-uploads` (Enabled,
   prefix `incoming/`, 1 day) and `old-versions-and-unfinished-uploads` (Enabled)
10. Flags changed: none
11. Operator: Claude Code (R2), on Pedram's "go" of 2026-11-28
12. Anything unexpected: none observed

### staging — 2026-11-27 — DEPLOYED (infrastructure only; no application deployed)
1. Status: DEPLOYED (infrastructure); the application is not deployed (S-02)
2. Range: Terraform at `main` = `07db66b` ("S-01: CI green and close"; CI https://github.com/pedram-kh/prodmee-platform/actions/runs/46075471165)
3. Changes carried: S-01 (`infra/terraform/bootstrap`, `infra/terraform/staging`)
4. Migrations: none (no application, empty database)
5. Pre-deploy reads: caller identity `049681810267`; the inventory of 2026-11-27 (S1)
6. Snapshot: not needed (new database); RDS made its first automated backup on creation
7. Infra: bootstrap applied from the saved plan Pedram approved (6 added, 0 changed, 0 destroyed),
   its state moved to `s3://prodmee-staging-tfstate-049681810267/bootstrap/terraform.tfstate`;
   staging applied from its saved plan (85 added, 0 changed, 0 destroyed), its state moved to
   `…/staging/terraform.tfstate`. After the move one in-place difference showed
   (`aws_db_parameter_group.main`: `rds.force_ssl`'s apply method, `pending-reboot` in AWS,
   `immediate` by default in the configuration); the configuration was corrected, nothing applied;
   then `terraform plan`: "No changes. Your infrastructure matches the configuration." ECS services at
   0 tasks. The app secret is empty. Address: https://dzcir7kfa8py8.cloudfront.net (CloudFront
   E15A1VXSSMG7X4).
8. Commands: none
9. Post-deploy verification: 58 resources listed by the tagging API under `Project=prodmee`
   (Terraform's state: 6 + 85 managed); hr-platform, reviewpilot, kinora and cursor-dev resources have the
   inventory's ids and states (EC2 i-0db2ab990c2c8a354 and i-057d55d8dbec6978f running, RDS hr-staging-db
   and reviewpilot-db available, NAT nat-0f57d8501579c3813, the default VPC, the reviewpilot subnets,
   App Runner reviewpilot-backend RUNNING, their buckets, users, roles and secrets); CloudTrail: 128
   writes by the deployer in the window, all on our resources. AWS created five service-linked roles
   on first use (ECS, ElastiCache, ElasticLoadBalancing, CloudFrontLogger, CloudFrontVPCOrigin):
   account-wide, managed by AWS, untagged, not in our state.
10. Flags changed: none
11. Operator: Claude Code (R2), on Pedram's "go" of 2026-11-27
12. Anything unexpected: the parameter group's apply-method difference after the state move (item 7);
    the five service-linked roles (item 9)

### staging — 2026-11-27 — PENDING
1. Status: PENDING (the first application deploy, S-02; the infrastructure exists, entry above)
2. Range: (none deployed) → the `main` commit chosen for the first deploy; CI run: not read
3. Changes carried: everything on `main` at that commit (phases 0–3, CH-001–CH-005, S-01)
4. Migrations: all, on an empty database (the migrate task's log)
5. Pre-deploy reads: none needed (a new, empty database)
6. Snapshot: not needed before the first deploy (empty); the automated backup window is 02:00–03:00
7. Infra: bootstrap (6 resources) and staging (85 resources) from the saved plans Pedram approved
   ("go" 2026-11-27); the GitHub `staging` environment (created by the first run, G1) and its
   variables; the secret's three values entered by Pedram
8. Commands: `staging:seed` (S-02) — dry-run counts — real counts — idempotence: not run yet
9. Post-deploy verification: the deploy workflow's smoke checks (STAGING-plan "Proofs"): not run yet
10. Flags changed: none (`mail.outbound` stays off)
11. Operator: Claude Code (R2)
12. Anything unexpected: not read (nothing deployed)
