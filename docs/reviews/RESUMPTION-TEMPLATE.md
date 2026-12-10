# Resumption template

Paste this whole file as the first message of a new Claude thread or Claude Code session.

## Part 1 — Stable preamble

- **Product:** Prodmee — one platform, three doors (Slate for producers, Content for writers, Crew for
  crew), multi-company SaaS. Target: the vJul23 prototype.
- **Old platform:** `content.prodmee` (`prodmee-slate-api`, `prodmee-slate-web`), live, not touched until
  the import in phase 8.
- **Roles:** Pedram decides; Claude (Project) is CTO and reviewer; Claude Code builds; the operator deploys.
- **Read first:** `CLAUDE.md`, `docs/PROCESS.md`, `docs/STANDARDS.md`, `docs/ACTIVE-PHASE.md`.
- **Rules that matter most:** read before you write; plans explain themselves; files beat chat; schema-only
  migrations; tenancy fails closed; pushed is not deployed.

## Part 2 — Current state

_Updated at every close by the docs commit. Keep this close and the previous one only; move older ones
to `resumption-history.md`._

### Close — 2026-12-10 (LEGACY-02 run 2: file copy, production Terraform, runbook)
- LEGACY-02 on `chunk/legacy-02` (worktree `prodmee-legacy01`), rulings R1–R7 and the Postmark
  addition. R4 its own commit `a8461b5`, then one run 2 commit; break-reverts BR1–BR9, all caught. `main` =
  `c6b9643` (LEGACY-01, through the guard). Carbon 3.15.2 `6043517` (Pedram's go; two advisories of
  2026-12-10 turned `composer audit` red) on its own branch `chunk/carbon-3-15-2`, then `ac9c282` (LEGACY-01's
  CI link) and `a8461b5` (R4) rebased onto it. No AWS call.
  Fresh local rehearsal: Failed 0; production type 37 / 80.
- Then the rulings (2026-12-10): Postmark SMTP; TD-100 by hand; B4 production deploys by hand (a workflow was
  built and removed: GitHub cannot require a reviewer on this private repository); B5 a basic WAF in production;
  the SHA-256 mismatch test (BR10). `main` = the rulings commit through the guard (`6043517` before).
- Open threads: the colleague's values and lead times (runbook §1); TD-084–086 and TD-100–102 close when
  production records them; run 3 (the production rehearsal and cutover, by the colleague).
- Owed deploy steps: **staging is behind `main` on purpose** (Pedram: no staging deploy); it runs `5081397`.
  The next staging deploy carries `legacy_id_map`'s migration (deploy-log).
- Traps learned:
  - **A missing S3 bucket answers 404 like a missing object**: check the bucket once (HEAD bucket) before
    reading objects, or every file is "missing".
  - **`snapshot_identifier` is read only at create**: ignore its changes and replace through a generation
    (`terraform_data`), or clearing the variable later rebuilds the database empty.

### Close — 2026-12-09 (LEGACY-01 run 1: the import built and rehearsed locally)
- LEGACY-01 on `chunk/legacy-01` from `cad2bc2` (worktree `prodmee-legacy01`), rulings Q1–Q15 and Q6 "stream
  the checks". One commit; break-reverts BR1–BR7, all caught. Rehearsal on `prodmee_rehearsal`: dry run,
  import, re-run; Failed 0; Mailpit 0. Not on `main`; not deployed.
- Open threads: the review's questions (TD-115 video in Files reaches clients and externals; Q9 as built;
  TD-117; the Greenlight order flake); run 2 (`legacy:files-copy`, TD-116, TD-118; production per Q14); the
  export stays outside every repository; Pedram empties the Trash (the five secret files from LEGACY-00).
- Owed deploy steps: none (the new migration rides the next staging deploy with `cad2bc2`).
- Traps learned:
  - **`composer test`, not bare `pest`**: the arch tests need more than PHP's 128 MB; Composer's `@php`
    raises the limit. `--parallel` is not set up here.
  - **A cover pointer means a picture**: `ProjectCover::urls` signs by key without reading the file row (X10),
    so a pending file must never be set as a cover; let `ProjectCover::ready` set it.
