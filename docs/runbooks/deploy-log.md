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

### staging — 2026-11-27 — PENDING
1. Status: PENDING (Staging S-01: the environment is planned, not created; the first deploy is S-02)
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
