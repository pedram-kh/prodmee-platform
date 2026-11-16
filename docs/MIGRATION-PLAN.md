# Migration plan — old platform to new

Status: Draft v1.4 · 2026-11-16 (P2-03: project documents, the binary Office decision) · v1.3 2026-11-16 (P2-02 half 2: co-productions, nothing to import) · v1.2 2026-11-15 (P2-02 half 1: project access) · v1.1 2026-11-15 (P2-01: formats, genres, checklist, comments) · Owner: Claude (CTO) · Decision-maker: Pedram

How the data on the current production platform (`content.prodmee`: `prodmee-slate-api` and
`prodmee-slate-web`) moves to the new platform. The import happens **once, at the end of the full
build** (phase 8). Until then the old platform is not touched in any way.

---

## 1. Principles

1. **The old platform is read-only to us.** We never write to its database or its S3 bucket. We read
   only from a snapshot restored into a separate, temporary database.
2. **The import is a command, not a migration** (`STANDARDS.md` §2.3): `php artisan legacy:import`,
   idempotent, with `--dry-run`, `--only=<table>`, `--limit`, and a count report.
3. **Rehearse before it counts.** At least two full rehearsals on staging against fresh snapshots, with
   counts reconciled, before the real run.
4. **Links keep working.** Project share tokens and showcase tokens are imported unchanged, and the old
   URL paths (`/share/<token>`, `/s/<token>/<projectId>`) are served by the new web app.
5. **Rollback is always possible** until the old platform is retired.

## 2. What is imported

All old data goes into **one company** in the new platform (name confirmed by Pedram before the run;
default "Ítaca Films"). Mapping per table: `03-DATA-MODEL.md` §14.

| Imported | Not imported |
|---|---|
| Users, roles, invitations | Login codes, tokens, sessions (users sign in again) |
| Projects with all fields, cover, share tokens | The Anthropic API key (re-entered by an admin) |
| Project access (members, externals) | Laravel cache, jobs, failed jobs |
| Files (S3 objects copied), links, checklist, comments | |
| Buyers, pitches | |
| Showcases and their projects | |
| AI usage history | |

## 3. How the import works

```
old production RDS ──(snapshot)──> restored copy (temporary, read-only user)
                                          │
                                          ▼  legacy connection
new platform ── php artisan legacy:import ──> new database
                                          │
old S3 bucket ──(server-side copy)──────────> new S3 bucket
```

- The new API has a second database connection, `legacy`, used only by the import command and only
  with a read-only database user.
- Order: company → users and profiles → memberships → buyers → projects → project members → files
  (metadata, then S3 copy) → links → checklist → comments → pitches → showcases → usage.
- Every imported row is recorded in `legacy_id_map`. Re-running skips rows already mapped, so a
  failed run can resume.
- Old integer ids become new UUIDs; foreign keys are resolved through `legacy_id_map`.
- Value mapping: stage ids (`idea`, `desarrollo` → `development`, `empaquetado` → `packaging`,
  `financiacion` → `financing`, `preproduccion` → `preproduction`, `produccion` → `production`,
  `postproduccion` → `postproduction`, `delivered`); pitch statuses (`preparando` → `preparing`,
  `enviado` → `sent`, `revision` → `in_review`, `negociacion` → `negotiation`, `cerrado` → `closed`,
  `pasado` → `passed`); origin (`interno` → `internal`, `externo` → `external`); file slot → collection;
  cost decimals → minor units.
- **Format and genre (P2-01, C7).** The old server stores any string. Each old value is matched,
  ignoring case, against the built-in English labels and the Spanish words the old filter knew
  (`prodmee-slate-web/src/views/SlateView.vue:15-46`). A value that matches nothing becomes one of
  the import company's own formats or genres (one per distinct value, trimmed, unique ignoring case),
  never free text and never a note. The reconciliation report lists each option created and how many
  projects use it.
- **Budget tier.** `$0–1M` … `$20M+` map to `0_1m` … `20m_plus`; anything else is listed in the
  report (no free text exists for it).
- **Lengths.** `title` ≤ 200, `logline` ≤ 600, `tagline` ≤ 300, `language`, `episodes`, `territory`
  ≤ 120. The dry run counts old values over a limit; Pedram decides each before cutover.
- **Checklist, comments, links.** Item keys are the same 27; `done_by` is null and `done_at` is the
  old `updated_at`. A comment keeps `author_id` when its user is imported, otherwise
  `author_name`. Link `position` follows the old ids; old URLs are already http(s).
- **Card order.** `stage_changed_at` is the old `updated_at`.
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
- **Project documents (P2-03; open decision for phase 8).** The old `project_files` rows (inventory
  P2-03 I6) map to `company_files` + `project_documents` (`slot` → collection; `cover` → the
  project's cover). The old platform accepted **`.doc`, `.ppt` and `.xls`** (scripts, bible, budget;
  `W/src/components/ProjectFiles.vue:15-21`), which the new platform does not accept (P2-03 P3 = A:
  only PDF, images, DOCX, PPTX, Keynote, XLSX and CSV). Phase 8 must decide for those files:
  convert them, import them as files nobody can open in the app, or leave them out with a report.
  Every old key is re-verified (TD-030) and every type re-checked by content before import.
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

| Entity | Old count | Imported | Skipped (already mapped) | Failed | Notes |
|---|---|---|---|---|---|

Plus spot checks: 5 random projects compared field by field, every share and showcase token resolves,
every file opens. A non-zero "Failed" stops the cutover.

## 5. Rehearsals (phase 8, on staging)

1. Take a snapshot of old production; restore it to a temporary instance.
2. Reset staging to an empty database at the release commit.
3. `legacy:import --dry-run` → report reviewed.
4. `legacy:import` → reconciliation report reviewed.
5. Pedram walks the imported data on staging: his projects, files, shares, showcases, pitches.
6. Problems become changes; the rehearsal is repeated until a clean run.

## 6. Cutover

| Step | Action | Recorded |
|---|---|---|
| C0 | Announce the date and a short freeze window to users | Message sent |
| C1 | Put the old web app in read-only mode (a banner and the API's write routes disabled) | Time |
| C2 | Snapshot old production; restore the temporary copy | Snapshot ID |
| C3 | Snapshot the new production database (empty, at the release commit) | Snapshot ID |
| C4 | `legacy:import --dry-run`, then `legacy:import` | Both reports |
| C5 | Reconciliation and spot checks | Pass / fail |
| C6 | Point the domain to the new platform (DNS and CloudFront) | Time |
| C7 | Smoke test: sign in, open projects, files, a share link, a showcase, Sícala | Results |
| C8 | Email users: new sign-in, what is new | Sent |

The deploy runbook for the cutover is written in phase 8 as `docs/runbooks/deploy-cutover.md`.

## 7. Rollback

- **Sícala chats are not imported (P1-06, P13 = A).** The old platform never stored conversations
  (they lived in the browser), and its chat attachments sit under `chat-attachments/{user}/…`
  with keys it never validated (TD-030). Neither is copied; `usage_events` rows are imported as
  `company_usage_events` with their `decimal(12,6)` cost converted exactly to `cost_micros`.
- **Before C6:** abandon; remove the old platform's read-only mode. Nothing has changed for users.
- **After C6, within the rollback window (proposed 14 days):** point DNS back to the old platform and
  lift read-only mode. Anything created on the new platform during that time would need re-entry, so
  the window decision is made at C7 at the latest.
- After the window, the old platform stays read-only for a further 30 days, then its data is archived
  (final snapshot kept) and the infrastructure retired.

## 8. Open questions

| # | Question | Default |
|---|---|---|
| M1 | Company name for the imported data | "Ítaca Films" |
| M2 | Are any old users not continuing? | Import all; disable on request |
| M3 | Rollback window length | 14 days |
| M4 | Domain for the new platform (same as the old one?) | Same domain, switched at C6 |
| M5 | Old showcase deep links `/s/<token>/<projectId>` carry the old **integer** project ID (`ShowcaseController.php:112`), while new IDs are UUIDv7. Keep them working by resolving legacy IDs through `legacy_id_map` in the public showcase route, which means that table is read at runtime, not only by the import (P0-01 inventory, premise 6) | Resolve through `legacy_id_map`; links without a project ID are unaffected |
| M6 | Superseded login codes: the old platform hard-deletes earlier unused codes when a new one is requested (`AuthController.php:36`) | **Accepted** (ruling 2026-11-11, P0-01). Login codes are not user content (STANDARDS §2.5), and they are not imported |
