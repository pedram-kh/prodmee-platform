# LEGACY-01 — the import command and its local rehearsal (run 1 of 3) — review

Branch `chunk/legacy-01` from `cad2bc2`. Rulings Q1–Q15 (Pedram, 2026-12-09); Q6's way chosen in this run
("Stream the checks, this run"). Inventory and plan: LEGACY-00 (the side-session notes, not in the repo).

**PROD-DATA RISK: HIGH for handling.** The old platform's export holds real people's data. It stayed in
`~/Desktop/PROJECT/Gullio/prodmee_slate` (outside every repository) and was read only by the command, on the
rehearsal database. Nothing of it is in this commit, in CI, in staging, in a fixture, a test, a screenshot
or this review: every number below is a count, a code, a column name or an old row id. The 10 company genre
names are listed because ruling Q3 asks for them; they are genre labels, not personal data. No AWS call; no
deploy; the old platform, its database and its bucket were not touched. The five secret files of the export
were moved to the macOS Trash in LEGACY-00 (not deleted permanently): **empty the Trash**.

## What we built and why

### PROTOTYPE COVERAGE (as built)

| Feature | In the prototype? | Notes |
|---|---|---|
| `legacy:import` (command, report, manifest) | Not in the prototype | A one-time server command: moves the old platform's data into the new one (MIGRATION-PLAN) |
| `legacy_id_map` and old deep links `/s/<token>/<old id>` | Not in the prototype | Keeps the old showcase links working (M5, Q13); no screen changes |
| Files (general) takes Word, Excel, MP4 and MOV (Q5) | Partly | vJul23's Files drop zone takes any file; the new platform took PDF and images. Now also Word, Excel and video, for everyone. No screen changes beyond the accepted types |
| 500 MB documents (Q6) | Not in the prototype | The prototype states no limit; the error messages in both languages now say 500 MB |

### Sub-steps as built

1. **Q5 and Q6 (product changes for everyone).** `general` takes DOCX, XLSX, MP4, MOV (`config/prodmee/slate.php`);
   videos upload in parts into `general` as into post and delivery (`VideoUploadRequest`, `VideoCompleteRequest`);
   a video in Files plays for whoever sees Files (`ProjectMediaController::playback`). The document limit is
   500 MB wherever it was 50 MB (`project_document`, `story_document`, `MaterialUploadRequest`, the web's
   `useDocumentUpload`, both messages in English and Spanish, the tests, the docs). Sícala's attachment limit
   (50 MB) and the company quota (50 GB) are unchanged.
2. **The worker reads a document from disk (Q6, "stream the checks").** `ObjectStore::withLocalCopy` downloads
   the object to a temporary file (removed in `finally`); `ByteSource` (`FileSource`, `StringSource`) lets
   `DocumentChecker` and `ZipDirectory` read slices: the PDF head and tail, the page count and the encryption
   scan in 8 MB chunks with a 256-byte overlap, the CSV text check in chunks, the ZIP central directory (capped
   at 16 MB). SHA-256 from the file. Poppler reads the file in place. An image over 64 MB is refused before
   decoding. Word and Excel text for Sícala up to 50 MB. The `images` queue has its own connection
   (`redis-files`, `retry_after` 660) and its jobs a 590-second timeout.
3. **`legacy_id_map`** (scope C, ids only), `LegacyId`, `LegacyIds`; **M5** in `PublicPages::showcaseProject`.
4. **`legacy:import`** (`app/Console/Commands/LegacyImportCommand.php`, `app/Console/Legacy/*`): every refusal,
   every value map, every ruling, the dry run, `--only`, `--limit`, `--company-name`, `--manifest`, re-run and
   resume (MIGRATION-PLAN §3 v2.0 states each rule).
5. **`prodmee_rehearsal`** added to `TestDatabases::ALLOWED` (resettable; never the dev database).
6. **Docs:** MIGRATION-PLAN v2.0 (the 13 points and the rulings), 03-DATA-MODEL §14 and `legacy_id_map`,
   05-SECURITY (LEGACY-01 notes; documents), tenancy.md v3.7 (S3, X6b, X8), pii-map v2.8, tech-debt TD-115…118,
   change log, ACTIVE-PHASE, resumption Part 2, deploy log ("Production", "Import runs" and the first entry).

### How a file that is not yet copied appears (the brief's question)

Each imported file is a `company_files` row with status **`pending`** and a server-built key; nothing is at
that key yet. **It is listed nowhere and cannot be opened**: project documents list and open only `ready` or
`processing` files (`ProjectDocuments`), so the document lists are empty. A cover is **not set** on its project
until run 2's copy is processed (the project is in the file's context, as for any cover upload, and
`ProjectCover::ready` sets it), so the project shows no cover: no picture and no broken image. Test: "a pending
imported file is never listed and its cover shows no picture". (Setting `cover_file_id` at import was tried
and showed signed URLs to objects that do not exist; that is BR5.)

## Tests (new or changed)

- `tests/Feature/Platform/LegacyImportTest.php` (18): a made-up export built in each test (13 tables, every
  value map, Q1–Q11), no mail/job/notification, the pending files, the dry run (every table's row count before
  and after), the re-run, the resume after failed rows, `--limit` and `--only`, `--company-name` and a matched
  account, the manifest, and the refusals (environment ×2, another company, the five secret tables, a source in
  a repository, missing source, unknown file, two exports, missing table, an owner tie, `--only`, `--limit`).
- `tests/Feature/Sales/LegacyShowcaseLinkTest.php` (3): a known old id; an unknown id, an id of a project not in
  the showcase and a project the showcase no longer holds (and a malformed id) give the identical 404 body;
  an id mapped in another company never opens.
- `tests/Feature/Depth/VideoTest.php`: Files takes DOCX, XLSX, MP4, MOV; a video there plays for the company and
  its partners, not for someone off the project.
- `tests/Feature/Platform/DocumentFilesTest.php`: 500 MB allowed, +1 refused, Sícala still 50 MB; the checks on
  a file on disk agree with the checks in memory across a chunk boundary (PDF), and the ZIP directory.
- `tests/Feature/Slate/OnProjectArchTest.php`: the importer listed as a `project_members` writer.

Break-reverts BR1–BR7: `LEGACY-01-break-reverts.md` (each failed when broken and passed when restored).

## The local rehearsal (ruling Q12)

Database `prodmee_rehearsal` (created with Pedram's approval: `docker compose exec postgres createdb -U prodmee
prodmee_rehearsal`) and an empty bucket `prodmee-rehearsal` on the local S3 stand-in; migrated (89
migrations, structure only). Environment on the command line only (`~/Desktop/PROJECT/Gullio/prodmee-rehearsal/env.sh`,
mode 600, with its own `APP_KEY`): never `api/.env`, never the dev database. **Mail: read back as SMTP
127.0.0.1:1030 (Mailpit)**; Mailpit held 0 messages before and 0 after all three runs; no queue key in the
rehearsal's Redis database. Export `202612081957`, the 13 file hashes in each report.

**Run 1, dry run** (exit 0; afterwards 0 companies, 0 users, 0 map rows):

| Entity | Old | Imported | Skipped | Left out | Failed | Notes |
|---|---|---|---|---|---|---|
| users | 21 | 21 | 0 | 0 | 0 | |
| invitations | 20 | 0 | 0 | 20 | 0 | not imported (Q8): 16 of active users, 4 open |
| buyers | 8 | 8 | 0 | 0 | 0 | |
| projects | 117 | 117 | 0 | 0 | 0 | 5 share links |
| project_members | 449 | 449 | 0 | 0 | 0 | relation not imported |
| checklist | 347 | 347 | 0 | 0 | 0 | |
| comments | 14 | 14 | 0 | 0 | 0 | |
| links | 0 | 0 | 0 | 0 | 0 | |
| pitches | 55 | 55 | 0 | 0 | 0 | |
| showcases | 6 | 6 | 0 | 0 | 0 | |
| showcase_projects | 33 | 33 | 0 | 0 | 0 | |
| usage_events | 268 | 268 | 0 | 0 | 0 | `legacy`; project link dropped on 51 (Q10) |
| files | 217 | 213 | 0 | 4 | 0 | 213 pending (183 documents, 30 covers) |

**Run 2, the import** (exit 0): the same table, every number equal. Manifest: 213 files.

**Run 3, the import again** (exit 0): every entity Imported 0, Skipped = Imported of run 2 (users 21, buyers 8,
projects 117, project_members 449, checklist 347, comments 14, pitches 55, showcases 6, showcase_projects 33,
usage_events 268, files 213); invitations left out 20 and files left out 4 again (left-out rows are not mapped,
so each run lists them). Row counts of 21 tables identical before and after.

After run 2: companies 1, users 21, company_user 21, projects 117, project_members 449, company_files 213,
project_documents 183, legacy_id_map 1,532 (1 company row + 1,531 rows), company_usage_events 268,
user_usage_events 0, invitations 0, company_project_genres 10, company_project_formats 0, project_share_links 5,
showcases 6, showcase_projects 33, pitches 55, buyers 8, project_checklist_items 347, project_comments 14.

**Spot checks on the rehearsal (counts only):** the owner is on 115 projects (Q7), memberships owner 1, admin 1,
member 19, all active; users active 18, invited 3 (Q9), the 3 invited on 41 project rows; platform roles set 0;
pending files 213, projects with a cover now 0; the **33 old deep links** `/s/<token>/<old id>` all resolve
through `PublicPages` and an unknown old id is refused on all 6 showcases; the 5 share links all open. (Those
checks counted one view on each showcase and share link of the rehearsal database.)

### The lists the rulings ask for (counts only)

- **Q1:** the five secret tables are absent from the export (moved to the Trash in LEGACY-00); the command
  refuses them if present (test, BR1).
- **Q2:** the company "Ítaca Films" (the default).
- **Q3:** 10 company genres, 1 project each: "Drama psicológico / Thriller", "Romantic Comedy / Period Drama",
  "Largometraje · Drama · 93 min", "Terror / Comedia (Horror-Comedy)", "Comedy-Drama", "Acción / Drama
  familiar", "Action-Comedy", "Fantasy, Dark Comedy, Action, Western", "Supernatural Horror / Dark Fantasy",
  "Horror Comedy". 0 company formats.
- **Q4:** 1 logline cut at 600 (old project #122); its full text is in that project's notes, marked.
- **Q5:** 4 files left out: old #5 (`.textclipping`, no type), #338 and #367 (`.mmbx`, no type), #368 (`.mbd`,
  type "bin"). The 8 XLSX, 2 DOCX, the MP4 and the MOV in the old `file` slot are imported into Files.
- **Q6:** the 3 PDFs over 50 MB (318, 103, 103 MB) are under 500 MB and imported (pending). 5 files have no size
  in the export (#13, #14, #15, #16, #151, all PDF); run 2 reads it from the object.
- **Q7:** old user #1 owns; the other admin is admin.
- **Q8:** 20 invitations not imported: 16 of active users, 4 open.
- **Q9:** 3 users who never signed in: invited accounts, active memberships, 41 project rows.
- **Q10:** the project link dropped on 51 usage events; 268 events kept.
- **Q11:** recorded under `company_usage_events.key_source = 'legacy'`. The cap counts only `platform`
  (`Budget::spentMicros`), so they never count, in any month. `user_usage_events` is **not** filled: it holds
  personal-scope use (`Scope::personal`), and these were company calls.

### Q6 at 500 MB: what works, what may not

- **Upload:** the request accepts 500 MB (test); a presigned POST carries the limit.
- **Content checks:** from a file on disk, in chunks (test across a chunk boundary). Memory no longer grows with
  the file. Not run locally with a real 500 MB file through the worker: the tests prove the chunked path, not
  the time a 500 MB download and scan take on Fargate (budget: 590 s).
- **Download and open:** a presigned GET; size does not matter.
- **Preview (page pictures) and Sícala's text:** poppler keeps its 60 s and 512 MB per call. On a PDF of
  hundreds of MB it may stop: the file stays ready and opens, its pictures and text are missing (TD-118). The
  three large old PDFs are the first to try, in run 2.
- **Office text for Sícala** stops at 50 MB (read in memory); a larger Word or Excel file opens but Sícala does
  not read it.

## Gate board

`docs/reviews/LEGACY-01-gate-board.txt` (normal language order). Locally before the board: API 1,725 tests
(serial `composer test`): 1,722 passed, 3 failed: the spec (regenerated since), `OnProjectArchTest` (the
importer listed since), and `PipelineStepsTest` "the intake form keeps its answers…", which passes alone: it
plucks two activity rows written in the same instant with no `ORDER BY`, so their order varies. Unrelated to
this change; a follow-up. Larastan 0 errors; web 616 tests, typecheck, lint, format, i18n.

## Deviations from the plan

- **Q9.** "Imported as invited": the account is invited (it becomes active at the first sign-in, as
  `user:create`'s do); the **membership is active**, because the app has no use for an invited membership
  (nothing reads it, and the company middleware wants an active one), so an invited membership would lock
  the person out of the projects the ruling gives them.
- **The covers.** Not set at import (above); set when run 2's processing finds them ready. TD-117: a pending
  cover is pruned after 24 h if run 2 waits.
- **Profiles** are not created (made when first needed). **Old timestamps** are kept on rows that have them.
- **The manifest** is an option (`--manifest`), written only by a real run, mode 0600, outside every repository.

## Questions

1. **TD-115.** A video in Files reaches a client on a share page or showcase that shares documents, and
   externals on the project. Keep it (and say so in the help), or hide videos from the public pages and from
   externals?
2. **Q9 as built** (invited account, active membership): confirm.
3. **TD-117.** In production the copy follows the import at once. Should run 2's copy also re-create a pruned
   cover row from the manifest, to be safe?
4. The Greenlight test whose order varies (`PipelineStepsTest`): fix it as a CH, or with run 2?

## The commit and CI

Feature commit `c6b9643`: CI green, run 48381519828
(https://github.com/pedram-kh/prodmee-platform/actions/runs/48381519828). Pedram walked the rehearsal on
2026-12-10: passed. This docs commit (the CI link) lands on `main` through `scripts/fast-forward-main.sh` once
CI is green at it. The questions above were ruled on 2026-12-10 (R1–R5, LEGACY-02).
