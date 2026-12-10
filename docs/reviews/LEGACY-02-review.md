# LEGACY-02 — run 2: the file copy, the walk fixes, production Terraform and the cutover runbook

Status: for Claude's review · 2026-12-10 · Branch `chunk/legacy-02` on `6043517` (worktree
`prodmee-legacy01`) · Builder: Claude Code · Decision-maker: Pedram

**No AWS call was made in this run**: not on staging, not on the colleague's account. Nothing was
applied or deployed. Production Terraform is written and validated only.

PROD-DATA RISK: HIGH for handling (the export and `prodmee_rehearsal` hold real people's data; nothing
of it is in this file, the repository, CI, a test or a fixture: counts and codes only). None for existing
rows: no migration, and no existing row is written outside the import's own rehearsal database.

## What we are building and why

Run 1 imported the old platform's rows locally. Run 2 makes the import ready to run for real in
production: the old files are copied (`legacy:files-copy`), the export reaches production without the
repository (a private handover bucket), the import refuses a used database (the clean start), Pedram's
walk rulings are in (R1, R3, R4, R5, R6), and production exists as Terraform plus a runbook for the
colleague who will build and run it in his account (R7).

**PROTOTYPE COVERAGE**

| Feature | In the prototype? |
|---|---|
| `legacy:files-copy`, the handover bucket, the clean start, `db:app-user`, `db:counts` | Not in the prototype: operator commands for the one-time move from the old platform (MIGRATION-PLAN) |
| R5 production type from origin | Not in the prototype: a mapping of imported data; the field itself is the project's existing Production type |
| R1 help text (Files shows videos to whoever sees Files) | Partly: the Files empty state and the share dialog's hint exist; only their wording changes (no new key) |
| A5 "Too long to read as text" / "This PDF cannot be shown as pages" | Partly: both messages existed (P2-06); they are now also shown for a PDF poppler cannot finish |
| Production Terraform, runbook | Not in the prototype: infrastructure |

## Rulings, as built

| Ruling | Built |
|---|---|
| R1 (TD-115) keep | Help text in `documents.empty.general` and `share.documentsHint` (en, es): a video in Files is seen by everyone who sees Files, clients on a page that shares documents included. TD-115 closed, accepted |
| R2 (Q9) | Confirmed; nothing to change |
| R3 (TD-117) | `files:prune` keeps a pending file with a `legacy_id_map` row whatever its age (counted as referenced). Test `PruneFilesTest` "R3 (LEGACY-02)…". TD-117 closed |
| R4 | Its own commit `a8461b5`: the intake test compares its two activity rows as a set (same instant, no order) |
| R5 | `production_type` = `coproduction` for origin external, `proprietary` for internal; origin stays. The report counts both. Rehearsal: **coproduction 37, proprietary 80** (a fresh run, below) |
| R6 | The rehearsal env file now sets `APP_URL=http://localhost:8010`, `WEB_URL=http://localhost:5180` (outside the repository); the commands for Pedram's look below use localhost |
| R7 | Production is `infra/terraform/production` and `docs/runbooks/deploy-cutover.md`, for the colleague; no deploy by Claude Code |

## Part A — code

**A1 `legacy:files-copy`** (`api/app/Console/Commands/LegacyFilesCopyCommand.php`,
`api/app/Console/Legacy/LegacyFilesCopier.php`, `LegacyBucket.php`, `LegacyBuckets.php`):
`--manifest`, `--old-bucket`, `--old-region`, `--dry-run`, `--limit`. Refused outside local and
production; the old bucket being the platform's own; a bucket that cannot be read (HEAD of the bucket:
added after the local dry run showed a missing bucket reported as 213 "missing" files); a manifest whose
company is missing or not the import of that export. Per file, inside the import company (S3, X8b):
ready → skipped; rejected → skipped and listed; TD-030 (the old key under `projects/<old id>/<slot>/` of
the project the file now belongs to, the slot of its collection; the target the key the server built)
else failed; no old object → missing; over the collection's size → rejected; otherwise a server-side
copy (a video to its original key, checked as a video, made ready; others to the incoming key, skipped
when an identical copy is there), SHA-256 of both compared, the platform's content check, then
`ProcessUpload` (ready or rejected with its reason; a cover set when ready). Report per collection:
copied / skipped / missing / rejected / failed; any failure exits 1.

**A2 the handover bucket** (`HandoverBucket.php`; `legacy:import --source=s3://…` and
`--manifest=s3://…`, `legacy:files-copy --manifest=s3://…`): the names are checked before any download
(a secret table or an unknown file refuses); only the 13 imported tables are downloaded, into a 0700
temporary folder (files 0600), removed in `finally`. The manifest is uploaded encrypted to
`manifests/`. In Terraform: public access blocked, HTTPS only, encrypted uploads only, 7-day expiry; the
task reads `exports/` and writes `manifests/` only.

**A3 clean start.** In code: `LegacyImporter::refuseChanged` refuses another export's suffix, any company
activity, a project the import did not write, or a member's sign-in (a token). The way back to empty is
outside the code (Terraform `db_clean_start_snapshot` + `db_generation`, through `terraform_data`, with
deletion protection off for that apply; runbook §5.2); once `platform_live` the plan refuses it and
refuses protection off, and the empty snapshot is deleted at C6. Deliberately no "reset" command.

**A4** R3, R4, R5 above, with tests.

**A5 (TD-118) the three large PDFs (318, 103, 103 MB).** They are copied whole (checks and SHA-256 from
disk in chunks). `pdfinfo` answers fast. If `pdftotext` stops at 60 s or 2 MB of text the reading is now
`too_long` ("Too long to read as text", not an empty text); if no page picture can be drawn, the page
picker answers `unavailable` ("This PDF cannot be shown as pages.") instead of an empty list. The file
stays ready, opens and downloads. Proven with a fake poppler (`tests/Fixtures/bin/large`); the real files
are first seen in production's rehearsal. TD-118 closed (made honest).

Also: `db:app-user` (TD-100; `DB_APP_PASSWORD` ≥ 32 characters; refuses as the app user itself);
`db:counts` (read only, for reconciliation and the restore test).

**Tests added or changed:** `LegacyFilesCopyTest` (11), `DbAppUserTest` (3), `LegacyImportTest` (R5 and
three A3 tests), `PruneFilesTest` (R3), `PdfReadingTest` (A5), `PipelineStepsTest` (R4); helpers moved to
`tests/Legacy.php`. Break-reverts BR1–BR10: `LEGACY-02-break-reverts.md` (each failed when broken, passed
when restored).

**The SHA-256 mismatch branch (ruling 5).** `LegacyFilesCopyTest` "a copy whose SHA-256 differs from the old
object is failed, never made ready, and the command exits 1": a fake on the old bucket's S3 client hands back
other bytes on GET than the object the server-side copy reads (`ObjectStore` and `LegacyBucket` are final, so
the fake sits on the client, as the call recorder does). All five files are failed with "the copy's SHA-256
differs from the old object's", none is ready, every copy is removed again, no cover is set, exit 1. BR10
(the comparison skipped) makes it fail.

## Part B — production Terraform (`infra/terraform/production`, validated, never applied)

- **B1** Staging's design copied (73 resources against staging's 68), not moved into shared modules, so
  staging's addresses and plan cannot change: `git diff cad2bc2 -- infra/terraform/staging` is empty.
  CI's terraform job now validates `bootstrap staging production`; `terraform fmt -check -recursive`
  passes; `terraform validate`: valid, 0 errors, 0 warnings.
- **B2** Variables: `account_id` (the provider refuses any other account), `region` (default
  eu-west-1), `domain`, `certificate_arn` (us-east-1), `old_bucket_name`, `old_bucket_kms_key_arn`,
  `alarm_email`, `mail_provider`, `mail_from_address`, `mail_from_name`; the state bucket in his
  `backend.hcl` (partial backend). `*.tfvars` and `production/backend.hcl` are in `.gitignore`.
- **B3** What differs from staging:
  - Mail: `mail_provider = postmark` (default; SMTP `smtp.postmarkapp.com:587`, the server token as user
    and password from the secret key `POSTMARK_SERVER_TOKEN`; no new code or package) or `ses` (identity
    and DKIM output, the task role may send). `mail.outbound` on in the runbook.
  - The fixed code: `APP_ENV=production` and no `AUTH_FIXED_CODE`; the test is `FixedCodeTest` "(a) the
    application refuses to start when the fixed code is set while the environment is production".
  - Domain: CloudFront answers on its own address until `domain_live`; then also on the domain with the
    certificate, and the app's links use it. DNS is the colleague's (runbook §5.3).
  - TD-100: api, worker, scheduler as `prodmee_app`; migrate as master (RDS-managed, read at task start).
    TD-101: Route 53 health check on `/api/v1/health` every 30 s, alarm after 2 minutes. TD-102: the
    runbook's rotation test.
  - Backups 14 days, deletion protection, final snapshot per generation; TD-085 restore in runbook §2.8.
  - Alarms with `alarm_email` subscribed in Terraform (TD-086; confirmed and tested in runbook §2.6).
  - `old_bucket_read`: a separate policy (ListBucket, GetObject, KMS decrypt if given), removed by
    `old_bucket_access = false` after the window.
  - `content.enabled` off, `signup.open` off (runbook), Sícala as staging (on by default), **noindex
    kept** (recommendation: the platform is private; nothing in it should be indexed).
  - Small sizes (db.t4g.micro, cache.t4g.micro, 0.5 vCPU / 1 GB api and worker); raise the database
    first, then the API's count. About $95–110 a month before mail and Sícala.
  - Secrets typed by a person: `APP_KEY`, `ANTHROPIC_API_KEY`, `DB_APP_PASSWORD`,
    `POSTMARK_SERVER_TOKEN` (runbook §1.5).
- **B4 who deploys production — ruled: by hand, every time.** Pedram first ruled yes to a GitHub
  workflow with the colleague's approval on every run (rulings 2026-12-10, item 3). Building it showed
  the approval cannot be a GitHub rule here: the repository is private on GitHub Free, and GitHub offers
  required reviewers on private repositories only on Enterprise ("If you are on a GitHub Free, GitHub Pro,
  or GitHub Team plan, required reviewers are only available for public repositories", GitHub's docs).
  AWS could enforce it instead (the role's trust on the token's `actor_id`, `ref` and `workflow`; AWS's
  condition-key reference, GitHub tab). Asked; **Pedram: "Keep production deploys by hand"**. Nothing of
  it is in the commit: no workflow, no GitHub role in his account; the runbook (2.4) is the only way.
- **B5 WAF — built (ruling 4), production only** (`waf.tf`, us-east-1, on the distribution): AWS's
  known-bad-address list (block), AWS's standard rules (block, but `SizeRestrictions_BODY` counted: it
  blocks bodies over 8 KB and the API takes notes of 10,000 characters and one field of 100,000), and a
  rate limit on `/api/v1/auth/` (more than 100 requests in 5 minutes from one address: blocked; TD-014).
  About $8–10 a month. Staging has none and its files are untouched. Runbook 2.11 says how to see which
  rule blocked a request.

## Part C — runbook

`docs/runbooks/deploy-cutover.md`, sections 0–7: what he supplies and prepares (Postmark first, SES
lead times: SES production access about a day, DKIM up to 72 h; Postmark approval about a business
day), building production, the first deploy by hand (mirroring `deploy-staging.yml`, with `db:app-user`
after migrate), smoke checks, alarms, rotation and restore tests, the platform admin, C3's empty
snapshot; the export in the import's format (19 files, never the five secret tables, read-only); the
rehearsal on production (dry run, import, copy, reconciliation, Pedram's walk); cutover C0–C8 with the
clean start and the domain switch; rollback, the 14-day window, removing old-bucket access; and the
deploy-log entries.

## The local rehearsal (a fresh run, R5)

`prodmee_rehearsal` reset with `migrate:fresh` (that database only; environment from
`~/Desktop/PROJECT/Gullio/prodmee-rehearsal/env.sh`; never `api/.env`), so R5 reaches every project (a
re-run skips mapped projects). Export `202612081957`, the same file hashes as run 1. Dry run, import,
re-run: exit 0 each; the same table as run 1 (users 21, projects 117, project_members 449, files 213
pending, 4 left out, Failed 0); re-run all skipped; the row counts of all 85 tables identical after the
import and after the re-run. **Production type: coproduction 37 (origin external), proprietary 80
(origin internal)**, read back from the database. Mailpit 337 messages before and 337 after (none from
the rehearsal). The file copy cannot run locally (the old objects are in the colleague's account): a dry
run against a bucket that does not exist now refuses (exit 1).

## Pedram's look

API, Horizon and web on the rehearsal database, from this worktree (commands in the report).

## Questions

1. **Carbon advisory — settled (Pedram: "Yes, update Carbon").** Two medium advisories on
   `nesbot/carbon` ≤ 3.15.1 published 2026-12-10 (GHSA-2v85-79j8-g549 and one on
   `CarbonInterval::fromString`) turned `composer audit` red in CI (runs 48460702437 at the LEGACY-01 docs
   commit and 48464483265 on `main` = `c6b9643`; every test passed). Fixed by `6043517` on its own branch
   `chunk/carbon-3-15-2` from `c6b9643`: the lock file only (3.15.1 → 3.15.2); locally audit clean, 1725
   tests passed, analyse clean. `main` moves to it through the guard once its CI is green; LEGACY-01's
   docs commit (now `ac9c282`) and R4 (now `a8461b5`) were rebased onto it.
2. **Postmark transport — ruled A:** SMTP, as built.
3. **TD-100 — ruled A:** the app user's password changed by hand (runbook 2.7); no automatic rotation
   before go-live.
4. **B4 — ruled:** by hand (above). **B5 — ruled yes:** built (above).
5. **Staging — first ruled go once, then changed (Pedram, 2026-12-10): no staging deploy.** `main` moves to
   the rulings commit through the guard and stops there; staging stays on `5081397`, behind `main` on purpose
   (deploy-log "staging — 2026-12-10 — NOT DEPLOYED", ACTIVE-PHASE).

## Gate board

See `LEGACY-02-gate-board.txt`. A first full board (2026-12-10 04:03 UTC, on the same tree) failed one
gate: `composer test`, 2 of 1746, both `TenancyArchTest`. `LegacyFilesCopier.php` calls `runAs` but was not
listed under setter S3 in tenancy.md, and the R5 count in `LegacyImporter.php` used `toBase()` (a builder
escape allowed only in `CompanyBuilder`). Fixed: the copier is listed under S3, and the count goes through the
scoped builder, reading raw attributes. The R5 line still reads 37 / 80 on the rehearsal (a re-run, row counts
unchanged). Every other gate passed on that first board. The board in the file is the second, full run.
Second board: **19 of 19 green** at `a8461b5` with the run 2 tree staged (API 1746 passed; web 616; e2e 79
passed, 11 skipped, on the build and on the dev server).

**Swapped language order** (`PRODMEE_E2E_SWAP_LOCALES=1`, the build): the first run failed 1 of 90
(`LEGACY-02-e2e-swapped-failed.txt`): `tasks.spec.ts` looked for the task dialog's button by the English
name `'Close'`, and in the swapped order the desktop is Spanish ("Cerrar"; the page snapshot shows it). The
line came in with CH-011 (`3202d24`, 2026-12-06), after the last swapped run; not this chunk's code. Fixed in
the test only (`L('Close', 'Cerrar')`, the spec's own helper). Rerun: **79 passed, 11 skipped, 0 failed**,
and `tasks.spec.ts` in the normal order 6 passed (`LEGACY-02-e2e-swapped.txt`).

## The commits and CI

- `97cb71e` (run 2): CI https://github.com/pedram-kh/prodmee-platform/actions/runs/48485821529, green.
  Its board and swapped run: `LEGACY-02-gate-board.txt`, `LEGACY-02-e2e-swapped.txt`.
- The rulings commit (B5, ruling 5, B4 by hand; no staging deploy recorded): its board
  `LEGACY-02-rulings-gate-board.txt`, **19 of 19 green** at `97cb71e` with the rulings tree staged (API 1747
  passed; web 616; e2e 79 passed, 11 skipped, on the build and on the dev server; both smoke tests; actionlint),
  and the swapped order `LEGACY-02-rulings-e2e-swapped.txt`, **79 passed, 11 skipped, 0 failed**. Pedram's
  "no staging deploy" came during the board: the deploy-log, ACTIVE-PHASE, change-log, resumption and this
  review were edited after it (docs only). CI at the commit: in the report.
