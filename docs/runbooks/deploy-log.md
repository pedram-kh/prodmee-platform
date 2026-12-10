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

## Production

The new production environment (Pedram's colleague's AWS account; MIGRATION-PLAN v2.0, ruling Q14). Dated
entries in the template above, `### production — <date> — …`: infrastructure applies, flags read back, the
restore rehearsal, the rotation test, the alarm test, go-live, the domain switch (C6) and the rollback-window
decisions (Q15: 14 days). Each names who ran it and the commit.

_No entry yet._

## Import runs

One entry per run of `legacy:import` or the file copy (MIGRATION-PLAN §4). **Counts only**: never a name, an
email, a title or a file name.

```
### import — <date> — <local rehearsal | production dry run | production import | files copy>
- Commit: <sha> · Ran by: <name> · Target: <prodmee_rehearsal | production>
- Source export: <suffix> · file hashes: <in the report, first 12 characters>
- Mode: dry run | real · Flags: --only=… --limit=…
- Counts: | Entity | Old | Imported | Skipped | Left out | Failed | Notes |
- Files: planned / copied / verified / rejected / missing
- Failures and decisions: …
- Outcome: continue | stop
```

### import — 2026-12-09 — local rehearsal (LEGACY-01, run 1 of 3)
- Commit: the LEGACY-01 commit on `chunk/legacy-01` (code as committed) · Ran by: Claude Code, with Pedram's
  approval of the database · Target: `prodmee_rehearsal` (local Postgres 5440; bucket `prodmee-rehearsal`;
  environment on the command line, never `api/.env`)
- Source export: `202612081957` · hashes printed in each report (users `41465ca12afd`, projects `668afaa66f09`,
  project_files `7731ddec9505`, …)
- Mail: SMTP read back as 127.0.0.1:1030 (Mailpit); Mailpit 0 messages before and after; no queued job
- Mode: dry run (exit 0, nothing written), real (exit 0), real again (exit 0, everything skipped)
- Counts (dry run and real are equal):

| Entity | Old | Imported | Skipped | Left out | Failed | Notes |
|---|---|---|---|---|---|---|
| users | 21 | 21 | 0 | 0 | 0 | owner: the admin on 115 projects (Q7); 3 invited accounts (Q9) |
| invitations | 20 | 0 | 0 | 20 | 0 | Q8: 16 of active users, 4 open |
| buyers | 8 | 8 | 0 | 0 | 0 | |
| projects | 117 | 117 | 0 | 0 | 0 | 5 share links; 10 company genres (Q3); 1 logline cut (Q4) |
| project_members | 449 | 449 | 0 | 0 | 0 | |
| checklist | 347 | 347 | 0 | 0 | 0 | |
| comments | 14 | 14 | 0 | 0 | 0 | |
| links | 0 | 0 | 0 | 0 | 0 | |
| pitches | 55 | 55 | 0 | 0 | 0 | |
| showcases | 6 | 6 | 0 | 0 | 0 | |
| showcase_projects | 33 | 33 | 0 | 0 | 0 | the 33 old deep links resolve (M5) |
| usage_events | 268 | 268 | 0 | 0 | 0 | `legacy` (Q11); project link dropped on 51 (Q10) |
| files | 217 | 213 | 0 | 4 | 0 | 213 pending; 4 types not taken (Q5) |

- The re-run: Imported 0 everywhere; Skipped equal to the import's Imported; 21 tables' row counts identical.
- Files: planned 213 / copied 0 / verified 0 (no source bucket locally; TD-116) / rejected 0 / missing not read
- Failures and decisions: none failed. Decisions in `docs/reviews/LEGACY-01-review.md` (Q9 as built, covers).
- Outcome: continue (run 2: production, with the file copy)

### import — 2026-12-10 — local rehearsal again (LEGACY-02, run 2: a fresh run for R5)
- Commit: the LEGACY-02 run 2 code on `chunk/legacy-02` (as committed) · Ran by: Claude Code · Target:
  `prodmee_rehearsal` reset with `migrate:fresh` (that database only; environment from the rehearsal env file,
  never `api/.env`), so ruling R5 reaches every project
- Source export: `202612081957` · the same 13 file hashes as run 1 (users `41465ca12afd`, projects
  `668afaa66f09`, project_files `7731ddec9505`, …)
- Mail: Mailpit 337 messages before and 337 after (none from the rehearsal)
- Mode: dry run (exit 0), real (exit 0), real again (exit 0, everything skipped)
- Counts: every entity as run 1 (users 21, invitations left out 20, buyers 8, projects 117, project_members
  449, checklist 347, comments 14, links 0, pitches 55, showcases 6, showcase_projects 33, usage_events 268,
  files 213 pending and 4 left out); Failed 0
- Production type (R5): **coproduction 37** (origin external), **proprietary 80** (origin internal); read
  back from the database
- Row counts of all 85 tables (`db:counts`) identical after the import and after the re-run
- Files: planned 213 / copied 0 (the old objects are in the colleague's account; a dry run against a missing
  bucket refuses, exit 1)
- Outcome: continue (the production rehearsal, runbook `deploy-cutover.md` §4)

### staging — 2026-12-10 — NOT DEPLOYED: behind `main` on purpose (Pedram, 2026-12-10)
1. Status: PENDING, held. Pedram's change to LEGACY-02 (2026-12-10): "no staging deploy". `main` moves to the
   LEGACY-02 rulings commit through `scripts/fast-forward-main.sh` and stops there; staging is not deployed
2. Range: `5081397` (running on staging) → `main` (the LEGACY-02 rulings commit). Staging is behind `main` on
   purpose until Pedram says otherwise
3. Changes carried (not on staging): CH-012 Q1 = B (`cad2bc2`), LEGACY-01 (`c6b9643`), Carbon 3.15.2
   (`6043517`), LEGACY-02 run 2 and its rulings (the files copy, `db:app-user`, `db:counts`, R1 help text,
   R3, R5, A5, production Terraform and the cutover runbook; production Terraform is never applied by us)
4. Migrations waiting for staging: `2026_12_09_200001_create_legacy_id_map_table` (structure only)
5. Pre-deploy reads: not read (no deploy)
6. Snapshot: not read (no deploy)
7. Infra: none (staging's Terraform unchanged)
8. Commands: none. No import, no seed, no real data on staging, ever
9. Post-deploy verification: none (no deploy)
10. Flags changed: none
11. Operator: Claude Code (recorded only)
12. Anything unexpected: none observed

### staging — 2026-12-08 — DEPLOYED (CH-012: the content flag; off)
1. Status: DEPLOYED
2. Range: `dc991c5` (running) → `5081397` (`main`); CI https://github.com/pedram-kh/prodmee-platform/actions/runs/48099573643
3. Changes carried: CH-012 (`content.enabled` and its gate); phase 4's close (docs, `cf9304e`)
4. Migrations: none ("Nothing to migrate.")
5. Pre-deploy reads: caller identity `049681810267`; `prodmee-staging` available, deletion protection
   on, automated backups 7 days
6. Snapshot: RDS automated backups (above; latest restorable 2026-12-08 16:24:24 UTC)
7. Infra: none. Run https://github.com/pedram-kh/prodmee-platform/actions/runs/48106207733: image
   built and pushed; task definitions revision 17; api, worker and scheduler moved; web uploaded
8. Commands: the two `feature:set` below, one-off tasks on `prodmee-staging-migrate:17`, each exit 0.
   Never the seed
9. Post-deploy verification: 12 of 12 smoke checks PASS (live, health ok, staging marker, CSP header
   and meta, HSTS, X-Robots-Tag web and API, robots.txt, `files:check-worker`, `scheduler:heartbeat`,
   `staging:smoke-auth`). After H5, from outside: `GET /api/v1/auth/options` →
   `{"data":{"fixedCode":true,"signup":false}}`; `POST /api/v1/auth/signup` → 404; health 200
10. Flags changed (H5): `feature:set content.enabled off` (task `4d825931d7d54aea9a0662637e5a29a4`):
    "content.enabled globally: currently off." (the default, not stored before) … "Read-back:
    content.enabled globally is now off."; `flag.changed` from false to false. `feature:set signup.open
    off` (task `75aa77d3f0e844eb969c3d5b47f68934`): "signup.open globally: currently on." … "Read-back:
    signup.open globally is now off."; `flag.changed` from true to false
11. Operator: Claude Code (Pedram's go: "CH-012 — a flag that hides the content marketplace", 2026-12-08)
12. Anything unexpected: none observed in the run's log (checked: every step succeeded, no FAIL line)

### staging — 2026-12-08 — DEPLOYED (P4 walk fixes Z1–Z5; phase 4 closes)
1. Status: DEPLOYED
2. Range: `b164d57` (running: the code of `8b6409e`) → `dc991c5` (`main`); CI https://github.com/pedram-kh/prodmee-platform/actions/runs/47972749920
3. Changes carried: P4 walk fixes Z1–Z5 (screens, Sícala's offer refusal, a read-only staging command)
4. Migrations: none ("Nothing to migrate.")
5. Pre-deploy reads: caller identity `049681810267`; `prodmee-staging` available, deletion protection
   on, automated backups 7 days
6. Snapshot: RDS automated backups (above; latest restorable 2026-12-08 03:14:19 UTC)
7. Infra: none. Run https://github.com/pedram-kh/prodmee-platform/actions/runs/47977656173: image
   built and pushed; task definitions revision 16; api, worker and scheduler moved; web uploaded
8. Commands: `staging:offer-report --run=01a25313-f990-72a7-aef0-62176ef16e29` (read-only, one-off task
   on `prodmee-staging-migrate:16`, exit 0): the run failed with `story_not_available`; the story is
   `optioned`; two offers, one `accepted` exclusive from the run's company, one `withdrawn` from
   another. No row written. Never the seed
9. Post-deploy verification: 12 of 12 smoke checks PASS (live, health ok, staging marker, CSP header
   and meta, HSTS, X-Robots-Tag web and API, robots.txt, `files:check-worker`, `scheduler:heartbeat`,
   `staging:smoke-auth`)
10. Flags changed: none
11. Operator: Claude Code (Pedram's go: "P4 run 3 — Pedram's walk (2026-12-08): fixes, then phase 4 closes")
12. Anything unexpected: none observed in the run's log (checked: every step succeeded, no FAIL line)

### staging — 2026-12-07 — DEPLOYED (P4 run 3: Sícala in both doors, V1–V4)
1. Status: DEPLOYED
2. Range: `09c25fa` (running) → `8b6409e` (`main`); CI https://github.com/pedram-kh/prodmee-platform/actions/runs/47774019084
3. Changes carried: P4 run 3 (Sícala's Content door and the producer's content tools; V1–V3 screens;
   V4 content lists and V4e); run 2's walk recorded (docs)
4. Migrations (structure only; DONE): `2026_12_09_100001_create_content_list_options_table` (31.92 ms),
   `2026_12_09_100002_drop_stories_format_check` (2.61 ms; drops a check, no row read or written).
   Pedram's data on staging untouched
5. Pre-deploy reads: caller identity `049681810267`; `prodmee-staging` available, deletion protection
   on, automated backups 7 days
6. Snapshot: RDS automated backups (above; latest restorable 2026-12-07 08:24:23 UTC, read after)
7. Infra: none. Run https://github.com/pedram-kh/prodmee-platform/actions/runs/47778205920: image
   built and pushed; task definitions revision 15; api, worker and scheduler moved; web uploaded
8. Commands: none (never the seed)
9. Post-deploy verification: 12 of 12 smoke checks PASS (live, health ok, staging marker, CSP header
   and meta, HSTS, X-Robots-Tag web and API, robots.txt, `files:check-worker`, `scheduler:heartbeat`,
   `staging:smoke-auth`)
10. Flags changed: none
11. Operator: Claude Code (Pedram's go: "P4 — run 2 walk done: fixes, content lists, and run 3 lands", 2026-12-07)
12. Anything unexpected: none observed in the run's log (checked: every step succeeded, no FAIL line)

### staging — 2026-12-07 — DEPLOYED (P4 run 2: access and deals, with W1–W3)
1. Status: DEPLOYED
2. Range: `0b845d8` (running: the code of `493cefb`) → `09c25fa` (`main`); CI https://github.com/pedram-kh/prodmee-platform/actions/runs/47721605693
3. Changes carried: P4 run 2 (access requests, interest, offers and the thread, the accept, paused
   offers, notifications; W1–W3); run 1's walk and CH-011's look list recorded (docs)
4. Migrations (structure only; DONE): `2026_12_08_100001_create_story_access_requests_table` (57.50 ms),
   `2026_12_08_100002_create_story_interest_table` (21.14 ms), `2026_12_08_100003_create_offers_table`
   (48.43 ms), `2026_12_08_100004_create_offer_messages_table` (27.39 ms),
   `2026_12_08_100005_add_story_id_to_projects` (9.57 ms). Pedram's data on staging untouched
5. Pre-deploy reads: caller identity `049681810267`; `prodmee-staging` available, automated backups 7
   days, latest restorable 2026-12-07 00:49:20 UTC
6. Snapshot: RDS automated backups (above)
7. Infra: none. Run https://github.com/pedram-kh/prodmee-platform/actions/runs/47725317135: image
   built and pushed; task definitions revision 14; api, worker and scheduler moved; web uploaded
8. Commands: none (never the seed)
9. Post-deploy verification: 12 of 12 smoke checks PASS (live, health ok, staging marker, CSP header
   and meta, HSTS, X-Robots-Tag web and API, robots.txt, `files:check-worker`, `scheduler:heartbeat`,
   `staging:smoke-auth`)
10. Flags changed: none
11. Operator: Claude Code (Pedram's go: "P4 RUN 2 — BUILD NOW", 2026-12-06)
12. Anything unexpected: none observed in the run's log (checked: every step succeeded, no FAIL line)

### staging — 2026-12-06 — DEPLOYED (P4 run 1: the writer's side and discovery)
1. Status: DEPLOYED
2. Range: `364d3cc` (running) → `493cefb` (`main`); CI https://github.com/pedram-kh/prodmee-platform/actions/runs/47636571253
3. Changes carried: P4 run 1 (writer persona, sign-up behind `signup.open`, stories and materials,
   Discover and the producer's story page, the console's Stories); the P4 plan and clearance (docs)
4. Migrations (structure only; DONE): `2026_12_07_100001_create_writer_profiles_table` (74.37 ms),
   `2026_12_07_100002_create_stories_table` (68.19 ms), `2026_12_07_100003_create_story_documents_table`
   (25.16 ms), `2026_12_07_100004_add_documents_to_user_files` (17.77 ms). Pedram's data on staging
   untouched
5. Pre-deploy reads: caller identity `049681810267`; `prodmee-staging` available, automated backups 7
   days, latest restorable 2026-12-06 10:34:22 UTC
6. Snapshot: RDS automated backups (above)
7. Infra: none. Run https://github.com/pedram-kh/prodmee-platform/actions/runs/47639522943: image
   built and pushed; task definitions revision 13; api, worker and scheduler moved; web uploaded
8. Commands: none
9. Post-deploy verification: 12 of 12 smoke checks PASS (live, health ok, staging marker, CSP header
   and meta, HSTS, X-Robots-Tag web and API, robots.txt, `files:check-worker`, `scheduler:heartbeat`,
   `staging:smoke-auth`)
10. Flags changed: `signup.open` off → **on**, staging only (one-off tasks of
    `prodmee-staging-migrate:13`): 10:53:50 UTC `--dry-run` "currently off … would be set on. Nothing
    changed." exit 0; 10:54:50 UTC real run: `flag.changed` from false to true, "Read-back:
    signup.open globally is now on." exit 0; `GET /api/v1/auth/options` →
    `{"data":{"fixedCode":true,"signup":true}}`; `/signup` 200
11. Operator: Claude Code (Pedram's go: the Phase 4 clearance, 2026-12-06)
12. Anything unexpected: none observed (checked: the deploy log, the smoke checks, the flag's read-back)

### staging — 2026-12-06 — DEPLOYED (CH-011 walk fixes)
1. Status: DEPLOYED
2. Range: `10a57ff` (running) → `364d3cc` (`main`); CI https://github.com/pedram-kh/prodmee-platform/actions/runs/47608407672
3. Changes carried: CH-011 (X1–X10); the Staging phase's close (docs)
4. Migrations: `2026_12_06_100001_create_task_assignees_table` (44.01 ms): DONE; a new table only;
   Pedram's data on staging untouched
5. Pre-deploy reads: caller identity `049681810267`; `prodmee-staging` available, automated backups 7
   days, latest restorable 2026-12-06 04:49:22 UTC
6. Snapshot: RDS automated backups (above)
7. Infra: none. Run https://github.com/pedram-kh/prodmee-platform/actions/runs/47610545108: image
   scanned (not failing), pushed; task definitions revision 12; api, worker and scheduler moved; web
   uploaded
8. Commands (one-off tasks of `prodmee-staging-migrate:12`):
   - `tasks:copy-assignees --dry-run` (05:12 UTC): "[dry-run] would copy the assignee of 2 task(s) in
     1 company(ies); nothing changed."
   - `tasks:copy-assignees` (05:13 UTC): "copied the assignee of 2 task(s) in 1 company(ies)."
   - `tasks:copy-assignees` again (05:14 UTC): "copied the assignee of 0 task(s) in 0
     company(ies)." (idempotent)
   All exit 0. The seed was not run.
9. Post-deploy verification: all 12 smoke checks passed (live, health, the staging marker, the CSP
   header, CSP header and meta tag equal (10 directives), HSTS, X-Robots-Tag web and API, robots.txt,
   `files:check-worker`, `scheduler:heartbeat`, `staging:smoke-auth`)
10. Flags changed: none
11. Operator: Claude Code, on Pedram's "go" (the CH-011 prompt: "this prompt is the go")
12. Anything unexpected: none observed (the scan's cache-save warning, "another job may be creating
    this cache", is the runner's cache, not a finding)

### staging — 2026-12-01 — DEPLOYED (CH-010 Part B, calendar)
1. Status: DEPLOYED
2. Range: `7e324da` → `d1b2e0b` (`main`); CI https://github.com/pedram-kh/prodmee-platform/actions/runs/46604030439
3. Changes carried: CH-010 Part B (calendar)
4. Migrations: `2026_12_01_100004_create_events_table` (48.38 ms), `…100005_create_event_invitees_table`
   (20.37 ms): DONE; new tables only; Pedram's data on staging untouched
5. Pre-deploy reads: caller identity `049681810267`; `prodmee-staging` automated backups, 7 days,
   latest restorable 2026-12-01 08:29:26 UTC, instance available
6. Snapshot: RDS automated backups (above)
7. Infra: none. Run https://github.com/pedram-kh/prodmee-platform/actions/runs/46608160466: image
   scanned (not failing), pushed; task definitions revision 9; api, worker and scheduler moved; web
   uploaded
8. Commands: none (the seed is never run on staging)
9. Post-deploy verification: all 12 smoke checks passed (as Part A's list)
10. Flags changed: none
11. Operator: Claude Code, on Pedram's "go" (the CH-010 clearance prompt)
12. Anything unexpected: none observed

### staging — 2026-12-05 — DEPLOYED (security updates: Laravel, vue-i18n, OpenSSL)
1. Status: DEPLOYED
2. Range: `97d8f4e` (running) → `10a57ff` (`main`); CI https://github.com/pedram-kh/prodmee-platform/actions/runs/47572344844
3. Changes carried: `laravel/framework` 13.42.0 → 13.45.0 alone; `vue-i18n` 11.4.18 → 11.4.22 with its
   four `@intlify` packages; the rebuilt image (Debian OpenSSL 3.5.10); `sicalaModels()` rename; CI:
   audit retry (R3), daily package refresh, the guard on main (also the 2026-12-04 incident docs)
4. Migrations: none ("Nothing to migrate")
5. Pre-deploy reads: caller identity `049681810267`; `prodmee-staging` automated backups, 7 days,
   latest restorable 2026-12-05 21:59:20 UTC, instance available
6. Snapshot: RDS automated backups (above)
7. Infra: none. Run https://github.com/pedram-kh/prodmee-platform/actions/runs/47574763292: image
   scanned (Debian: 0 fixable HIGH/CRITICAL), pushed; task definitions revision 11; api, worker and
   scheduler moved; web uploaded
8. Commands: none (the seed is never run on staging)
9. Post-deploy verification: all 12 smoke checks passed; `/api/v1/health` database ok afterwards
10. Flags changed: none
11. Operator: Claude Code, on Pedram's "go" (the SEC 2026-12-05 rulings); `main` moved through
    `scripts/fast-forward-main.sh` ("CI run 47572344844 at 10a57ff…: success. Fast-forwarding main.")
12. Anything unexpected: none observed

### main — 2026-12-04 — PROCESS SLIP: main moved onto a red commit (ruled 2026-12-05)
1. What happened: the incident's docs commit `a2aff0e` was fast-forwarded to `main` although its CI
   run (47403732777) had **failed**: the command read the run's result and pushed in one chain
   without checking it (TD-008: main moves only after a green run at that exact commit).
2. Why it failed: two gates, not the commit (docs only): `composer audit` found 14 new advisories in
   `laravel/framework` 13.42.0 (published 2026-12-03/04), and the image scan found 6 HIGH (Debian's
   OpenSSL 3.5.9 and the same Laravel package).
3. Found while checking: the main-branch CI run of the CH-010 Part C close, `97d8f4e` (46633335856,
   2026-12-01), had also failed (Packagist answered HTTP 502 to the advisory download); the branch
   run at that commit was green, and only that one was looked at.
4. Impact: none on staging (still `97d8f4e`; the deploy refuses a commit with no green CI run).
   `main` was left as it was (no force push).
5. Ruling (Pedram, 2026-12-05): recorded here and as a resumption trap; the guard added:
   `scripts/fast-forward-main.sh` (STANDARDS §4.9, CLAUDE.md §7) asks for the **newest** CI run at
   the exact commit and refuses anything but `success`, and anything not a fast-forward. Proved by
   refusing `a2aff0e` (failure), `97d8f4e` (failure), a commit with no run, and a short SHA.
6. Fix: the security updates (Laravel alone, vue-i18n alone; R1, R2), then `main` through the guard.
7. R4 (2026-12-05): main's own run at `97d8f4e` (46633335856) failed because the package server
   answered HTTP 502 to the advisory download: the same commit's PHP audit step had succeeded on the
   branch run (46628503540) 29 minutes earlier. Not re-run (today it would fail on the new Laravel
   advisories, a real finding). CI's audits now retry a failed download only (R3,
   `scripts/retry-audit.sh`).

### staging — 2026-12-04 — INCIDENT: the database password rotated; the app was locked out
1. Status: RESOLVED (2026-12-04 18:22 UTC)
2. Cause: RDS manages the master user's password and rotated it automatically 7 days after it was
   made (`Reset master credentials`, 16:08:36 UTC; the secret's last rotation the same second). The
   app signs in as that user with `DB_PASSWORD`, which ECS reads from the secret once, when a task
   starts; the api, worker and scheduler had started on 2026-12-01 11:15 UTC (the CH-010 Part C
   deploy). Every new database connection after the rotation was refused:
   `SQLSTATE[08006] [7] … FATAL: password authentication failed for user "prodmee"`
   (`Illuminate\Database\QueryException`, `PDOException`).
3. Timeline (UTC): 16:08:36 rotated · 17:00 the hourly `tasks:due-tomorrow` failed (16:00 had
   succeeded) · 17:01 alarm `app-errors` and 17:05 `api-5xx` fired, to a topic with no subscriber ·
   17:02:53 the first web request needing the database failed; 17:03 a sign-in code mail failed ·
   18:00 `tasks:due-tomorrow` failed again · about 18:02 Pedram saw Database "Failing" on /status ·
   18:17:31 new deployments forced (option A, same image, revision 10) · 18:18 new tasks started ·
   18:22:11 services stable; `/api/v1/health` database ok.
4. Impact: about 80 minutes (17:02–18:18 UTC) of refused requests that needed the database
   (sign-in, pages, Sícala); 105 errors in the API, 9 in the worker (3 sign-in code mails, retried
   and failed), two failed `tasks:due-tomorrow` runs. No data lost or changed: the database stayed
   available, backups continued, nothing was written while refused.
5. Missed for good: none expected. A "due tomorrow" notice is sent at any hourly run from 08:00 to
   midnight the person's time on the day before; every run before 16:08 succeeded, and nobody's
   16-hour window fits inside the outage; people whose 08:00 fell at 17:00 or 18:00 UTC are told at
   the 19:00 run. **The 19:00 UTC run succeeded** (`Running ['artisan' tasks:due-tomorrow] … DONE`,
   19:00:02). The three sign-in codes were not delivered (the person asks again).
6. Fix (Pedram's ruling, 2026-12-04): A) `aws ecs update-service --force-new-deployment` for api,
   worker, scheduler (no secret value read). B1) the managed secret's rotation set to 365 days with
   `aws secretsmanager rotate-secret … --rotation-rules AutomaticallyAfterDays=365
   --no-rotate-immediately` (still managed by RDS; nothing rotated now); **next rotation
   2027-12-04 23:59:59 UTC**; `terraform plan`: "No changes" (the schedule is not in Terraform).
   TD-086: Pedram's work address subscribed to `prodmee-staging-alarms` (pending his confirmation).
7. Verification: `/api/v1/health` → database ok, redis ok, storage ok; `files:check-worker`,
   `scheduler:heartbeat --show=5`, `staging:smoke-auth` (signed in, `/api/v1/me` and
   `/api/v1/projects` 200 through CloudFront): all exit 0 (18:22–18:25 UTC).
8. Why nothing caught it: the deploy's smoke checks run only at deploy time; the load balancer's
   check is `/api/v1/live` (no database, by design); the alarms fired to nobody (TD-086). Follow-ups:
   TD-100 (the app's own database user, B4), TD-101 (a health check with its own alarm), TD-102 (a
   rotation test per environment).
9. Operator: Claude Code, on Pedram's ruling (2026-12-04).

### staging — 2026-12-01 — DEPLOYED (CH-010 Part C, the subscribe link)
1. Status: DEPLOYED
2. Range: `d1b2e0b` → `97d8f4e` (`main`); CI https://github.com/pedram-kh/prodmee-platform/actions/runs/46628503540
3. Changes carried: CH-010 Part C (the calendar subscribe link; the company switch); SalesApiTest's
   tie-break (test only)
4. Migrations: `2026_12_01_100006_create_calendar_feeds_table` (39.38 ms),
   `…100007_add_calendar_feeds_allowed_to_company_settings` (4.76 ms): DONE; a new table and one
   column with a default; no row written; Pedram's data on staging untouched
5. Pre-deploy reads: caller identity `049681810267`; `prodmee-staging` automated backups, 7 days,
   latest restorable 2026-12-01 11:04:23 UTC, instance available
6. Snapshot: RDS automated backups (above)
7. Infra: none. Run https://github.com/pedram-kh/prodmee-platform/actions/runs/46633354197: image
   scanned (not failing), pushed; task definitions revision 10; api, worker and scheduler moved; web
   uploaded. Feed addresses are built from the existing `WEB_URL` (runbook: they change when staging
   gets a domain, T6i)
8. Commands: none (the seed is never run on staging)
9. Post-deploy verification: all 12 smoke checks passed; and one read-only request: an unknown
   subscribe token at `/api/v1/public/calendar/cal_…ics` answered 404 with `no-store, private` and
   `X-Robots-Tag: noindex, nofollow`
10. Flags changed: none
11. Operator: Claude Code, on Pedram's "go" (the CH-010 clearance prompt)
12. Anything unexpected: none observed

### staging — 2026-12-01 — DEPLOYED (CH-010 Part B, calendar)
1. Status: DEPLOYED
2. Range: `7e324da` → `d1b2e0b` (`main`); CI https://github.com/pedram-kh/prodmee-platform/actions/runs/46604030439
3. Changes carried: CH-010 Part B (calendar)
4. Migrations: `2026_12_01_100004_create_events_table` (48.38 ms), `…100005_create_event_invitees_table`
   (20.37 ms): DONE; new tables only; Pedram's data on staging untouched
5. Pre-deploy reads: caller identity `049681810267`; `prodmee-staging` automated backups, 7 days,
   latest restorable 2026-12-01 08:29:26 UTC, instance available
6. Snapshot: RDS automated backups (above)
7. Infra: none. Run https://github.com/pedram-kh/prodmee-platform/actions/runs/46608160466: image
   scanned (not failing), pushed; task definitions revision 9; api, worker and scheduler moved; web
   uploaded
8. Commands: none (the seed is never run on staging)
9. Post-deploy verification: all 12 smoke checks passed (as Part A's list)
10. Flags changed: none
11. Operator: Claude Code, on Pedram's "go" (the CH-010 clearance prompt)
12. Anything unexpected: none observed

### staging — 2026-12-01 — PENDING (CH-010 Part C, the subscribe link)
1. Status: PENDING
2. Range: `d1b2e0b` → (Part C's close on `main`)
3. Changes carried: CH-010 Part C (the calendar subscribe link)
4. Migrations: `2026_12_01_100006_create_calendar_feeds_table`,
   `…100007_add_calendar_feeds_allowed_to_company_settings` (structure only; a default; no row written)
5. Pre-deploy reads: not read
6. Snapshot: not read
7. Infra: none (the feed's address uses the existing `WEB_URL`)
8. Commands: none (never the seed on staging)
9. Post-deploy verification: the deploy's smoke checks
10. Flags changed: none
11. Operator: Claude Code, on Pedram's "go" (the CH-010 clearance prompt)
12. Anything unexpected: not read

### staging — 2026-12-01 — DEPLOYED (CH-010 Part A, tasks)
1. Status: DEPLOYED
2. Range: `0dc4fb2` → `7e324da` (`main`); CI https://github.com/pedram-kh/prodmee-platform/actions/runs/46582815940
3. Changes carried: CH-010 Part A (tasks; the time zone; the e2e job's CI limit 30 → 40 minutes)
4. Migrations: `2026_12_01_100001_create_tasks_table` (114.64 ms), `…100002_create_task_comments_table`
   (21.98 ms), `…100003_add_time_zone_to_users` (3.83 ms): all DONE; new tables and one nullable
   column; none drops, renames or deletes; Pedram's data on staging untouched
5. Pre-deploy reads: caller identity `049681810267`; `prodmee-staging` automated backups, 7 days,
   latest restorable 2026-12-01 05:49:26 UTC, instance available
6. Snapshot: RDS automated backups (above)
7. Infra: none. Run https://github.com/pedram-kh/prodmee-platform/actions/runs/46586260347: image
   scanned (not failing), pushed; task definitions revision 8; api, worker and scheduler moved to
   revision 8; web uploaded. The scheduler now runs `tasks:due-tomorrow` hourly
8. Commands: none (the seed is never run on staging)
9. Post-deploy verification: all 12 smoke checks passed (live, health, the staging marker, the CSP
   header, CSP header and meta tag equal (10 directives), HSTS, X-Robots-Tag web and API,
   robots.txt, `files:check-worker`, `scheduler:heartbeat`, `staging:smoke-auth`)
10. Flags changed: none
11. Operator: Claude Code, on Pedram's "go" (the CH-010 clearance prompt)
12. Anything unexpected: none observed (a Trivy cache "unable to reserve" note in a post step only)

### staging — 2026-11-30 — DEPLOYED (CH-008 groups, CH-009 production type)
1. Status: DEPLOYED
2. Range: `4b97d59` → `e1c4451` (`main`); CI https://github.com/pedram-kh/prodmee-platform/actions/runs/46496479781
3. Changes carried: CH-008 (groups), CH-009 (the greenlight pill, the production type)
4. Migrations: `2026_11_30_100001_create_groups_table` (35.40 ms), `…100002_create_group_members_table`
   (38.95 ms), `…100003_create_project_groups_table` (30.17 ms),
   `2026_11_30_200001_add_production_type_to_projects` (7.15 ms): all DONE; new tables and one column
   with a default; none drops, renames or deletes; Pedram's data on staging untouched
5. Pre-deploy reads: caller identity `049681810267`; `prodmee-staging` automated backups, 7 days,
   latest restorable 2026-11-30 19:04:24 UTC
6. Snapshot: RDS automated backups (above)
7. Infra: none. Run https://github.com/pedram-kh/prodmee-platform/actions/runs/46501887365: image
   scanned (0 failing; 105 HIGH and CRITICAL reported, not failing), pushed; task definitions
   revision 7; api, worker and scheduler on revision 7, rollouts COMPLETED; web uploaded
8. Commands (one-off tasks of `prodmee-staging-migrate:7`):
   - `projects:production-type --dry-run` (20:21 UTC): "would set Co-production on 1 project(s) in
     1 company(ies); nothing changed." (found 1)
   - `projects:production-type` (20:22 UTC): "set Co-production on 1 project(s) in 1 company(ies)."
   - `projects:production-type` again (20:23 UTC): "set Co-production on 0 project(s) in 0
     company(ies)." (idempotent)
   All exit 0.
9. Post-deploy verification: all 12 smoke checks passed (live, health, the staging marker, the CSP
   header, CSP header and meta tag equal (10 directives), HSTS, X-Robots-Tag web and API,
   robots.txt, `files:check-worker`, `scheduler:heartbeat`, `staging:smoke-auth`)
10. Flags changed: none
11. Operator: Claude Code, on Pedram's "go" (the CH-008/CH-009 prompt)
12. Anything unexpected: none observed

### staging — 2026-11-30 — DEPLOYED (CH-007 with ruling B)
1. Status: DEPLOYED
2. Range: `d55cd7a` → `4b97d59` (`main`); CI https://github.com/pedram-kh/prodmee-platform/actions/runs/46473098925
3. Changes carried: CH-007 (F1–F9, TD-013's parity check, TD-010 closed) and ruling B
   (`staging:smoke-auth` and `staging:seed` find their company by its owner, never by name; the seed
   sees a suspended seed company; TD-089 closed: here-strings in the smoke scripts)
4. Migrations: none ("Nothing to migrate")
5. Pre-deploy reads: caller identity `049681810267`
6. Snapshot: RDS automated backups (7 days); no data change by the deploy
7. Infra: none. Run https://github.com/pedram-kh/prodmee-platform/actions/runs/46477718884: image
   scanned (0 failing; 106 HIGH and CRITICAL reported, not failing), pushed; task definitions
   revision 6; api, worker and scheduler on revision 6, rollouts COMPLETED; web uploaded
8. Commands: none (the seed not run, ruling B3; Pedram's data on staging untouched)
9. Post-deploy verification: all 12 smoke checks passed: live 200; health ok (database, redis,
   storage); the staging marker; the CSP header with frame-ancestors 'none'; **the CSP header and the
   meta tag match (10 directives)**; HSTS; X-Robots-Tag on the web and the API; robots.txt;
   `files:check-worker`; `scheduler:heartbeat --show=5`; **`staging:smoke-auth`**: `/api/v1/me` 200
   twice, `/api/v1/projects` 200 twice (X-Company: the company Olivia owns, "Itaca Films"), every
   answer "Miss from cloudfront"
10. Flags changed: none (`sicala.show_costs` exists, off)
11. Operator: Claude Code, on Pedram's "go" (ruling B)
12. Anything unexpected: none in this run. Before it: run 46406114343's image job failed on TD-089's
    race and its rerun never started (GitHub Actions blocked by the account's billing; fixed by Pedram)

### staging — 2026-11-30 — FAILED SMOKE CHECK (CH-007, run 46370338644)
1. Status: not DEPLOYED: the services moved, the last smoke check failed; stopped, not retried
2. Range: `d55cd7a` → `060d856` (`main`); CI https://github.com/pedram-kh/prodmee-platform/actions/runs/46367468583
3. Changes carried: CH-007 (F1–F9, TD-013's parity check)
4. Migrations: none ("Nothing to migrate")
5. Pre-deploy reads: caller identity `049681810267`
6. Snapshot: RDS automated backups (7 days); no data change by the deploy
7. Infra: none. Run https://github.com/pedram-kh/prodmee-platform/actions/runs/46370338644
   (06:59–07:16 UTC): image scanned (0 failing; 106 HIGH and CRITICAL reported, not failing), pushed;
   task definitions revision 5; services api, worker, scheduler moved to revision 5, rollout
   COMPLETED; web uploaded. Staging served `060d856` from then on (health 200)
8. Commands: none
9. Post-deploy verification: passed: live 200, health ok, the staging marker, the CSP header with
   frame-ancestors 'none', the CSP header and meta tag match (10 directives), HSTS, X-Robots-Tag on
   the web and the API, robots.txt, `files:check-worker`, `scheduler:heartbeat --show=5`. **Failed:**
   `staging:smoke-auth`: `/api/v1/me` 200 twice; `/api/v1/projects` 403 twice ("Error from cloudfront");
   the API logged `company.access.denied {"reason":"missing"}`
10. Flags changed: none
11. Operator: Claude Code, on Pedram's "go" in the CH-007 prompt
12. Anything unexpected: the cause: "Lumen Pictures" was renamed "Itaca Films" on staging through the
    app (Pedram's screenshots), and the check found its company by that name and sent an empty
    X-Company. CloudFront unchanged since 2026-11-27. Fixed by ruling B (`038e65d`), not by retrying

### staging — 2026-11-28 — DEPLOYED (CH-006)
1. Status: DEPLOYED
2. Range: `aa05071` → `d55cd7a` (`main`); CI https://github.com/pedram-kh/prodmee-platform/actions/runs/46185515952
3. Changes carried: CH-006 (a Sícala stream may run past PHP's 30 s web limit; keep-alive beats; "that
   took too long"; image smoke step 5e) (TD-037)
4. Migrations: none ("Nothing to migrate")
5. Pre-deploy reads: caller identity `049681810267`
6. Snapshot: RDS automated backups (7 days); no data change by the deploy
7. Infra: none. Run https://github.com/pedram-kh/prodmee-platform/actions/runs/46187975202: image scanned
   (0 failing; 107 without a fix reported), task definitions revision 4, `sicala:prices` and
   `app:check-key` exited 0 before the services moved
8. Commands (one-off task): `staging:measure streams --concurrent=6 --long-words=3000`: six short replies
   clean (4 at once, the 5th and 6th waited); the long reply 49.9 s, ended cleanly (before: cut at
   30.1 s); cost 0.0685 USD (14 calls, 1,261 in, 4,438 out tokens). TD-037 closed.
9. Post-deploy verification: the 11 smoke checks passed; `/api/v1/health` ok
10. Flags changed: none
11. Operator: Claude Code (R2), on Pedram's "go" in the CH-006 prompt
12. Anything unexpected: none. A reply longer than 60 s was not measured (one reply is capped at 4,096
    output tokens, about 50 s)

### staging — 2026-11-28 — DEPLOYED (S-03)
1. Status: DEPLOYED
2. Range: `312ba96` → `aa05071` (`main`); CI https://github.com/pedram-kh/prodmee-platform/actions/runs/46170196066
3. Changes carried: S-02's key check (`app:check-key`), S-03 (TD-045, TD-046, `--no-expiry`, `staging:measure`)
4. Migrations: none ("Nothing to migrate")
5. Pre-deploy reads: caller identity `049681810267`
6. Snapshot: RDS automated backups (7 days); no data change by the deploy
7. Infra: none (Terraform "No changes"). Run https://github.com/pedram-kh/prodmee-platform/actions/runs/46172714756:
   image scanned (0 failing; 107 without a fix reported), task definitions revision 3, `app:check-key`
   passed before the services moved
8. Commands (one-off tasks):
   - `staging:measure tokens --requests=100`: 100 calls in 8.4 s, 10 token writes (0.10 a call): TD-016 closed.
   - `staging:measure streams --concurrent=6`: 4 streams at once, the 5th and 6th waited; all six clean;
     a long reply cut at 30.1 s by PHP's `max_execution_time` (the API's log): TD-037 open with the fix
     proposed; cost 0.0264 USD (12 calls, 823 in, 308 out tokens).
   - `user:create --platform-admin --no-expiry` (R8c): dry run, then one platform admin created; enrolment
     open with no expiry. Its email is in the S-03 report only.
9. Post-deploy verification: the 11 smoke checks passed (`staging:smoke-auth` a real pass now: the seed
   exists); `/api/v1/health` ok
10. Flags changed: none
11. Operator: Claude Code (R2), on Pedram's "go" in the S-03 prompt
12. Anything unexpected: the 30 s cut of long Sícala replies (item 8)

### staging — 2026-11-28 — DEPLOYED (the first application deploy)
1. Status: DEPLOYED
2. Range: (nothing deployed before) → `312ba96` (`main`); CI https://github.com/pedram-kh/prodmee-platform/actions/runs/46142643938 (green at `312ba96`)
3. Changes carried: everything on `main` (phases 0–3, CH-001–CH-005, S-01, S-02)
4. Migrations: all, on the empty database (the migrate task, exit 0)
5. Pre-deploy reads: none needed (a new, empty database); caller identity `049681810267`
6. Snapshot: not needed (empty database); RDS automated backups 7 days
7. Infra: before this deploy, two applies on Pedram's "go" (S-02: the deploy role's TagOnCreate and
   TD-027's `incoming/` lifecycle rule, 0/2/0; the OIDC trust fix to the immutable subject, 0/2/0), each
   followed by "No changes". Repository variables `STAGING_*` (8, none secret) set from Terraform's
   outputs. GitHub created the `staging` environment on the first run (G1).
   Runs: 46101771406 failed at the SHA-on-main check (credentials; fixed in `ad35c84`, W1);
   46141610413 failed to assume the role (the OIDC subject; fixed in `312ba96` on Pedram's "go");
   **46144944698 succeeded**: https://github.com/pedram-kh/prodmee-platform/actions/runs/46144944698
   (image scanned: 0 failing findings, 107 without a fix reported; task definitions revision 2; the
   services at one task each).
8. Commands (one-off tasks, the migrate task definition):
   - `sicala:prices` (in the deploy): exit 0.
   - `staging:seed --dry-run`: would create 8 accounts, 2 companies, 8 memberships, 3 committee seats,
     10 projects, 9 stage moves, 10 people on projects, 10 covers, 1 co-production, 1 pipeline,
     1 showcase; wrote nothing.
   - `staging:seed` (first real run): exit 1, stopped at the co-production: `Unsupported cipher or
     incorrect key length` (the secret's `APP_KEY` was not in a form Laravel accepts). Pedram re-entered
     `APP_KEY`; the three services were restarted (forced new deployment, same image); `/api/v1/health`
     ok. Checked from the code that nothing the partial run stored depends on `APP_KEY` (no encrypted
     column, no stored HMAC: the partner code failed before its row was built): no reset.
   - `staging:seed` (second real run): created 1 co-production, 1 pipeline, 1 showcase; everything else
     already existed (covers included); exit 0.
   - `staging:seed` (third run): created nothing (all zeros); exit 0.
9. Post-deploy verification:
   - The deploy's smoke checks: live 200; health ok (database, Redis, storage); staging marker on; CSP
     header with `frame-ancestors 'none'`; HSTS; `X-Robots-Tag: noindex, nofollow` on pages and API;
     `robots.txt` `Disallow: /`; `files:check-worker`; `scheduler:heartbeat`; `staging:smoke-auth`
     (SKIP before the seed).
   - After the seed, `staging:smoke-auth`: `/api/v1/me` and `/api/v1/projects` (X-Company) 200 twice
     each, `X-Cache: Miss from cloudfront` every time (C1).
   - TD-007: CORS preflight from the staging address allowed for POST, PUT, GET (the address echoed,
     `ETag` exposed); from `https://evil.example` 403.
   - TD-013: `content-security-policy` arrives as a response header (with the storage origin),
     with `X-Frame-Options: DENY`, HSTS, `X-Robots-Tag`.
   - TD-027: the files bucket's lifecycle lists `abandoned-incoming-uploads` (Enabled, `incoming/`, 1 day).
10. Flags changed: none (`mail.outbound` off)
11. Operator: Claude Code (R2)
12. Anything unexpected: the two failed runs (item 7); the invalid `APP_KEY` (item 8). No platform admin
    created, no enrolment opened (R6d). Address: https://dzcir7kfa8py8.cloudfront.net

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
