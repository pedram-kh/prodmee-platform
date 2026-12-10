# Migration plan — old platform to new

Status: v2.1 · 2026-12-10 (LEGACY-02 run 2: `legacy:files-copy`, the handover bucket, the clean start, R3 and R5, production Terraform and the cutover runbook `docs/runbooks/deploy-cutover.md`) · v2.0 · 2026-12-09 (LEGACY-01: pulled forward; JSON export; the rulings Q1–Q15 of 2026-12-09; `legacy:import` built and rehearsed locally) · Draft v1.4 · 2026-11-16 (P2-03: project documents, the binary Office decision) · v1.3 2026-11-16 (P2-02 half 2: co-productions, nothing to import) · v1.2 2026-11-15 (P2-02 half 1: project access) · v1.1 2026-11-15 (P2-01: formats, genres, checklist, comments) · Owner: Claude (CTO) · Decision-maker: Pedram

How the data on the current production platform (`content.prodmee`: `prodmee-slate-api` and
`prodmee-slate-web`) moves to the new platform. **Pulled forward on 2026-12-09** (no longer at the end
of the full build): the import is built in LEGACY-01, rehearsed locally on a database of its own, and
run for real in the new production environment before the domain switch. Production is built and run
by Pedram's colleague in his own AWS account. The old platform, its database and its bucket are never
touched by us: we read only a JSON export of its tables.

**Handling (PROD-DATA RISK: HIGH).** The export holds real people's data. It is never committed and
never copied into a repository, CI, staging, a fixture, a test, a screenshot, a prompt or a report.
Reports carry counts, codes, column names and old row ids only. Tests build made-up exports.

---

## 1. Principles

1. **The old platform is read-only to us.** We never write to its database or its S3 bucket. We read
   only a **JSON export** of its tables (one file per table, `<table>_<yyyymmddhhmm>.json`, each
   `{"<table>": [rows]}`), kept in a folder outside every git repository.
2. **The import is a command, not a migration** (`STANDARDS.md` §2.3): `php artisan legacy:import
   --source=<folder> [--dry-run] [--only=<entities>] [--limit=] [--company-name=] [--manifest=]`,
   idempotent, with a count report (§4). Local and production environments only.
3. **Rehearse before it counts (ruling Q12).** A local rehearsal on its own database
   (`prodmee_rehearsal`, data only, no files), then the real run in the new production environment
   **before** the domain switch: production is empty and serves nobody until C6, so it is its own full
   rehearsal (reset and repeat if anything fails). **No real data on staging**: the staging rehearsals
   of v1 are dropped (staging cannot see the old bucket, and must not hold real people's data).
4. **Links keep working.** Project share tokens and showcase tokens are imported unchanged, and the old
   URL paths (`/share/<token>`, `/s/<token>/<projectId>`) are served by the new web app.
5. **Rollback is always possible** until the old platform is retired.

## 2. What is imported

All old data goes into **one company** in the new platform, created by the import: `--company-name`,
default **"Ítaca Films"** (ruling Q2). Mapping per table: `03-DATA-MODEL.md` §14.

| Imported | Not imported |
|---|---|
| Users and their company roles (Q7, Q9) | Invitations: counted only (Q8) |
| Projects with all fields, share tokens | Login codes, tokens, sessions, password resets, app settings (Q1: never read) |
| Project access (`project_user` → `project_members`) | The Anthropic API key (re-entered by an admin) |
| Files: metadata now, objects copied in run 2; links, checklist, comments | Laravel cache, locks, jobs, batches, failed jobs, migrations (not opened) |
| Buyers, pitches | The `relation` column; `usage_events.project_id` (Q10) |
| Showcases and their projects | |
| AI usage history, as history only (Q11) | |

## 3. How the import works

```
old platform ──(JSON export, 13 tables)──> folder outside every repository (hashes recorded)
                                                 │
                                                 ▼  read directly, never copied
new platform ── php artisan legacy:import ──> new database (+ files manifest)
                                                 │
old S3 bucket ──(legacy:files-copy, run 2: server-side copy, SHA-256)──> new bucket
```

- **The source (LEGACY-01).** `--source` is required. Refused: a folder inside any git repository or
  worktree (a `.git` in it or above it) or inside the application; files from more than one export
  (one date suffix only); a file the import does not know; a missing imported table; and **any of the
  five secret tables** — `app_settings`, `sessions`, `personal_access_tokens`, `login_codes`,
  `password_reset_tokens` (ruling Q1). Those are never opened; the refusal names the files so the
  person deletes them. The tables the import ignores (cache, cache_locks, jobs, job_batches,
  failed_jobs, migrations) are not opened. The report prints each imported file's SHA-256 (first 12
  characters), so a run names exactly the export it read.
- **The target.** Refused outside the `local` and `production` environments, and on a database that
  holds any company the import did not create (its `company` row in `legacy_id_map`). Locally the
  rehearsal database is `prodmee_rehearsal`, allowed beside the test databases
  (`TestDatabases::ALLOWED`) and never the dev database.
- **Tenancy.** Every company-owned row is written through its model inside the import company
  (setter S3, `runAs`; tenancy.md X8): the company scope and its checks apply as in the app. No new
  setter and no `withoutGlobalScope`. `users` are platform rows: an account with the same email is
  matched and never changed (reported).
- **No mail, no job, no notification.** The import writes rows through the models, never through
  the actions that notify (`CreateCompany`, invitations). Proven by a test with mail, queue and
  notifications faked.
- Order: company → users and memberships → invitations (counted) → buyers → projects and share
  links → project members → checklist → comments → links → pitches → showcases → showcase projects
  → usage → files (metadata, manifest). `--only` takes these entity names; the company is created
  with `users`.
- Every imported row is recorded in `legacy_id_map` (with the export's suffix). Re-running skips rows
  already mapped, so a failed run can resume. Each row is written in its own transaction: a row that
  fails leaves nothing and is listed with its old id and a reason (never its values). A row left out
  by a ruling is not mapped and is listed again on each run. `--limit` stops each entity after that
  many new rows; the next run continues.
- **Dry run.** Everything runs inside one transaction that is rolled back: the same report, nothing
  written (a test compares every table's row count before and after).
- Old integer ids become new UUIDs; foreign keys are resolved through `legacy_id_map`.
- Value mapping: stage ids (`idea`, `desarrollo` → `development`, `empaquetado` → `packaging`,
  `financiacion` → `financing`, `preproduccion` → `preproduction`, `produccion` → `production`,
  `postproduccion` → `postproduction`, `delivered`); pitch statuses (`preparando` → `preparing`,
  `enviado` → `sent`, `revision` → `in_review`, `negociacion` → `negotiation`, `cerrado` → `closed`,
  `pasado` → `passed`); origin (`interno` → `internal`, `externo` → `external`); file slot → collection;
  budget tier (below); empty strings → null.
- **Format and genre (P2-01, C7; ruling Q3).** The old server stores any string. Each old value is
  matched, ignoring case and surrounding spaces, against the built-in English and Spanish labels and
  the words the old filter knew (`prodmee-slate-web/src/views/SlateView.vue:15-46`). A value that
  matches nothing becomes one of the import company's own formats or genres (one per distinct value,
  trimmed, unique ignoring case, at most 60 characters), never free text and never a note. The
  report lists each option and how many projects use it. In the 2026-12-08 export: every format
  matches; "Terror" matches `horror` by its Spanish label; **10 genres match nothing** and become 10
  company genres, one project each (Q3).
- **Budget tier.** `$0–1M` … `$20M+` map to `0_1m` … `20m_plus`; anything else is listed in the
  report (no free text exists for it).
- **Lengths.** `title` ≤ 200, `logline` ≤ 600, `tagline` ≤ 300, `language`, `episodes`, `territory`
  ≤ 120, long texts ≤ 10,000. A value over its limit fails its row (listed). **A logline over 600
  (ruling Q4)** is cut at 600, and the whole logline is added to the project's notes under a marked
  line, in Spanish and English ("— Logline completa del Prodmee anterior … / Full logline from the old
  Prodmee … —"); the row is listed. The 2026-12-08 export has one (1,179 characters).
- **Checklist, comments, links.** Item keys are the same 27; `done_by` is null and `done_at` is the
  old `updated_at`. A comment keeps `author_id` when its user is imported, otherwise
  `author_name`. Link `position` follows the old ids; old URLs are already http(s).
- **Card order.** `stage_changed_at` is the old `updated_at`.
- **People (rulings Q7, Q8, Q9).** Every old user joins the import company. The **owner** is the
  active old admin on the most `project_user` rows (a tie refuses the run); the other admin is
  `admin`; `member` stays `member`. `platform_role` is never set by the import. A user who never
  signed in (old `invited`) keeps an **invited account** (it becomes active at the first sign-in, as a
  `user:create` account does) with an **active** membership and their project access, so that first
  sign-in opens their projects: the app has no use for an invited membership. **No invitation is
  imported** (Q8); the report counts them as "of active users" and "open". Nobody is emailed by the
  import; at cutover an owner re-invites whoever needs it from the app.
- **Project access (P2-02 half 1).** Each old `project_user` row becomes a `project_members` row for
  the imported user (`added_by` null). The old row's relation (member or external) is **not
  imported**: the new table has no relation column, and the person's role in the imported company
  decides (P1 = A). A row whose user is not imported, or whose project is not, is listed in the
  report. The old platform has **no partner companies**, so nothing maps to `project_companies`
  (half 2); co-productions start empty.
- **Co-productions (P2-02 half 2).** Nothing is imported into `company_partner_codes`,
  `project_companies` or `partner_project_members`: the old platform has no partner companies and
  no company codes. The old prototype's "co-producing companies" ticks (vJul23 1483–1485) were never
  stored by the old platform. Each company makes its partner code after cutover.
- **Project documents (LEGACY-01; rulings Q5, Q6).** The old `project_files` rows map to
  `company_files` + `project_documents`: `file` → `general`, `script` → `scripts`, `bible` →
  `bible`, `budget` → `budget`; the `cover` row equal to the project's `cover_key` → the project's
  cover (an earlier cover row is left out and listed). The P2-03 Office question is moot: the export
  has no `.doc`, `.ppt` or `.xls`. **Files (general) now also takes DOCX, XLSX, MP4 and MOV for
  everyone** (Q5, a product change: the sizes are the platform's usual ones for those types; a video
  there plays for whoever sees Files). **The document limit is 500 MB** wherever it was 50 MB (Q6;
  the worker now checks a document from a file on disk in chunks, never whole in memory; Sícala's
  attachment limit and the company quota are unchanged). A type the platform does not take is left
  out and listed (the export has 4: `.mmbx` ×2, `.textclipping`, `.mbd`).
- **How an imported file looks until it is copied.** Each becomes a `company_files` row with status
  **`pending`**, a key the server builds, its declared type (MIME, or the extension's when the MIME is
  missing), its old size (0 when unknown) and name, and the old key in `meta.legacy_key`. A pending
  file is **listed nowhere and cannot be opened**: documents list and open only `ready` or
  `processing` files, and a pending cover is not set on the project (its project is in the file's
  context, as for a cover upload, and `ProjectCover::ready` sets it when the copied file is
  processed). So until the copy the project shows no cover and its document lists are empty — never
  a broken link or picture. **`files:prune` leaves every pending imported file alone** (one with a
  `legacy_id_map` row), whatever its age (ruling R3, LEGACY-02), and the copy runs right after the
  import at cutover.
- **The manifest** (`--manifest=<path>`, outside every repository, mode 0600; or
  `s3://<handover bucket>/manifests/<suffix>.json` in production): every imported file with its
  `file_id`, collection, declared type, old size, old key and target key (`incoming/<key>`).
- **`legacy:files-copy` (LEGACY-02 A1).** `--manifest`, `--old-bucket`, `--old-region`, `--dry-run`,
  `--limit`. Refused outside `local` and `production`, when the old bucket is the platform's own, and
  for a manifest whose company is missing or is not the import of that export. Inside the import
  company (S3, tenancy X8b), per file: `ready` → skipped; `rejected` → skipped and listed; the old key
  must match the TD-030 rule (`projects/<old id>/<slot>/…` of the project the file now belongs to,
  the slot of its collection) and the target must be the key the server built, else **failed**; no
  old object → **missing** (stays pending; a later run copies it); over the collection's size limit →
  **rejected**. Otherwise a server-side copy into the platform's bucket (a video to its original
  key, checked as a video and made ready; a document or cover to its incoming key), the SHA-256 of both
  objects compared, then the platform's own content check and processing (`ProcessUpload`), which
  makes it `ready` or `rejected` with its reason; a cover is set when ready. The old bucket is only
  read (HEAD and GET; a test records every call). Report per collection: copied / skipped / missing /
  rejected / failed, then the lists by code. **Any failure exits 1.** Re-running skips what is done.
  No mail, job or notification.
- **Share links and showcases.** Old share tokens and showcase tokens are kept (hash and encrypted
  copy; all pass `ShareTokens::valid`). A project share link has `share_documents` false (the old
  one never showed documents); a showcase's `share_docs` becomes `share_documents`.
- **AI usage (rulings Q10, Q11).** Each old `usage_events` row becomes a `company_usage_events` row
  with **`key_source = 'legacy'`**, its cost converted exactly to `cost_micros` (USD), its user when
  imported, its time kept. The monthly cap counts only `key_source = 'platform'`
  (`Budget::spentMicros`), so old usage never counts toward any cap, in any month. The per-user table
  (`user_usage_events`) is **not** filled: it holds personal-scope use, and these were company calls.
  The old `project_id` (on 51 rows) is dropped (Q10): the new table has no project column.
- S3: objects are copied with server-side copy into the new bucket's key layout; the old bucket is
  never modified. Checksums compared after copy.
- **Old file keys are not trusted (P1-04 inventory I1, TD-030).** The old platform stored whatever
  key the browser sent (`project_files.s3_key`, `projects.cover_key`). Before copying, the import
  validates each stored key against its own project's prefix (`projects/{old project id}/{slot}/`)
  and that the object exists. A key that fails is not copied: it is listed in the reconciliation
  report (§4) with its row, for Pedram to decide. New keys are always built by the server
  (`company-files/<company>/<file>/…`); no old key is reused.

## 4. Reconciliation report

The command prints, and the deploy log records, one row per entity:

| Entity | Old | Imported | Skipped (already mapped) | Left out (by a ruling) | Failed | Notes |
|---|---|---|---|---|---|---|

Then the lists the rulings ask for: the owner (Q7), accounts matched by email, loglines cut (Q4),
company formats and genres with a count each (Q3), files left out with their old id, extension and
reason (Q5), files with no size, failed rows with their old id and reason, and the manifest count.
The command exits non-zero when "Failed" is not zero. The deploy log records the table under
"Import runs" (counts only).

Plus spot checks: 5 random projects compared field by field, every share and showcase token resolves,
every old deep link `/s/<token>/<old id>` resolves (M5), every file opens. A non-zero "Failed" stops
the cutover.

## 5. Rehearsals (ruling Q12)

**Local (LEGACY-01, data only).** On `prodmee_rehearsal`, a database of its own on the local Postgres
(never the dev database, never `api/.env`: the environment is given on the command line; mail goes to
Mailpit only). Dry run, then the import, then the import again (everything skipped). Pedram may walk
it on the usual ports; there are no file objects locally, so covers and documents do not show.

**Production, before C6 (runs 2 and 3).** The new production environment is empty and serves nobody
until the domain switch: import, copy the files, reconcile, walk (runbook `deploy-cutover.md` §4). If
anything fails, or before the cutover's fresh export, the **clean start** (LEGACY-02 A3) returns to
the empty snapshot of C3 and an empty files bucket (runbook §5.2).

**How the export reaches production (LEGACY-02 A2).** Not through the repository or the image: the
operator uploads the export, encrypted, to a private **handover bucket**
(`s3://…-handover-…/exports/<suffix>/`; HTTPS only, encrypted uploads only, everything expires after 7
days, emptied by the runbook after the walk). `legacy:import --source=s3://…` lists it, refuses it if
any file is a secret table or unknown (before downloading anything), downloads only the 13 imported
tables into a private temporary folder (0700, files 0600) and removes that folder when it ends,
whatever happens. The manifest goes back to `manifests/`. The task reads only `exports/` and writes
only `manifests/`.

**The clean start (LEGACY-02 A3).** In code: the import **refuses a database that has been used** —
an export with another suffix than the one imported, any recorded activity, a project the import did
not write, or any member who has signed in. Outside the code (Terraform and the runbook): before
go-live the database can be rebuilt from C3's empty snapshot (`db_clean_start_snapshot` and a new
`db_generation`, with deletion protection off for that one apply). Once live (`platform_live = true`)
the plan refuses it and refuses turning deletion protection off, and the empty snapshot is deleted at
C6.

**Production type (ruling R5, LEGACY-02).** Every imported project's `production_type` comes from its
origin: `external` → `coproduction`, `internal` → `proprietary`; origin stays as imported. The report
counts both (the 2026-12-08 export: 37 and 80).

## 6. Cutover

| Step | Action | Recorded |
|---|---|---|
| C0 | Announce the date and a short freeze window to users | Message sent |
| C1 | Put the old web app in read-only mode (a banner and the API's write routes disabled) | Time |
| C2 | Export the old platform's 13 tables to JSON, in a folder outside any repository | File hashes |
| C3 | Snapshot the new production database (empty, at the release commit) | Snapshot ID |
| C4 | `legacy:import --dry-run`, then `legacy:import --manifest=…`, then `legacy:files-copy` | The reports |
| C5 | Reconciliation and spot checks | Pass / fail |
| C6 | Point the domain to the new platform (DNS and CloudFront) | Time |
| C7 | Smoke test: sign in, open projects, files, a share link, a showcase, Sícala | Results |
| C8 | Email users: new sign-in, what is new | Sent |

**Production on Docker Compose (PROD-COMPOSE-01, ruling C1, 2026-12-10):** the steps above run from
`docs/runbooks/deploy-compose.md` §6–8: the export mounted read-only on the server, the manifest in a
mounted folder (no handover bucket), the clean start by removing the database volume and emptying the
files bucket, C3 is a backup (§5), C6 is DNS to the server and Traefik. The AWS runbook below is not in use.

The AWS runbook for production and the cutover is `docs/runbooks/deploy-cutover.md` (LEGACY-02, for the
colleague who operates production, ruling R7). Before C4 the clean start (runbook §5.2) returns the
database to C3; C6 sets `domain_live` and `platform_live` and deletes the empty snapshot.

## 7. Rollback

- **Sícala chats are not imported (P1-06, P13 = A).** The old platform never stored conversations
  (they lived in the browser), and its chat attachments sit under `chat-attachments/{user}/…`
  with keys it never validated (TD-030). Neither is copied; `usage_events` rows are imported as
  `company_usage_events` with their `decimal(12,6)` cost converted exactly to `cost_micros`.
- **Before C6:** abandon; remove the old platform's read-only mode. Nothing has changed for users.
- **After C6, within the rollback window (14 days, ruling Q15; the new platform takes over the old
  domain at C6):** point DNS back to the old platform and
  lift read-only mode. Anything created on the new platform during that time would need re-entry, so
  the window decision is made at C7 at the latest.
- After the window, the new platform's read access to the old bucket is removed
  (`old_bucket_access = false`, runbook §6.3).
- After the window, the old platform stays read-only for a further 30 days, then its data is archived
  (final snapshot kept) and the infrastructure retired.

## 8. Open questions

| # | Question | Default |
|---|---|---|
| M1 | Company name for the imported data | **Ruled (Q2, 2026-12-09):** "Ítaca Films", the `--company-name` default |
| M2 | Are any old users not continuing? | Import all; disable on request |
| M3 | Rollback window length | **Ruled (Q15):** 14 days |
| M4 | Domain for the new platform (same as the old one?) | **Ruled (Q15):** the new platform takes over the old domain at C6 |
| M5 | Old showcase deep links `/s/<token>/<projectId>` carry the old **integer** project ID (`ShowcaseController.php:112`), while new IDs are UUIDv7 | **Built (LEGACY-01, ruling Q13):** `PublicPages::showcaseProject` reads `legacy_id_map` in the showcase's own company (inside S8) when the id is a plain integer, then applies the same showcase check. An unknown id, an id of a project not in that showcase, or a project the showcase no longer holds gives the same 404 as any unknown link, so ids cannot be probed. `legacy_id_map` is read at runtime |
| M6 | Superseded login codes: the old platform hard-deletes earlier unused codes when a new one is requested (`AuthController.php:36`) | **Accepted** (ruling 2026-11-11, P0-01). Login codes are not user content (STANDARDS §2.5), and they are not imported |
| M7 | The production database | **Ruled (Q14):** small like staging, daily backups, deletion protection, and a tested restore before the import (run 2) |
