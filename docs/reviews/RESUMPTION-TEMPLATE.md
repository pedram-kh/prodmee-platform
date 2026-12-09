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

### Close — 2026-12-08, later (CH-012: the content flag on staging; off)
- CH-012 on `chunk/ch-012-content-flag` (rulings H1–H5; P1 = C, the company override only switches off):
  plan `8526d40`, the gate, web and e2e `b814db2`, docs `e55fb55`, the spec fix `8194ca8`, board and shots
  `5081397`. Break-reverts BR1a, BR1b, BR2–BR6, all caught. Board 19 of 19 at `8194ca8` (the first, at
  `e55fb55`, red at the web gate: one unhandled error). CI green at `5081397` (run 48099573643); `main` =
  `5081397` through the guard; **deployed** (run 48106207733, revision 17, 12 of 12). H5 on staging:
  `content.enabled` off (read back), `signup.open` on → off (read back).
- Then docs only: the deploy recorded, this close (`main` = that commit; not deployed).
- Open threads: Pedram's look (the review's list: Olivia, a writer-only account, the admin switch); Q1
  in the review (the unavailable page promises a notice nothing sends); TD-114; Claude's review of runs
  2, 3, the walk fixes and CH-012; TD-113, TD-111, TD-105…TD-110, TD-112; R7's TD-084, 085, 086, 100, 101,
  102 before production.
- Owed deploy steps: none.
- Traps learned:
  - **The unhandled-error trap again**: a spy on `router.replace` still calls through; the shared test
    router has no named routes, so a navigation by name throws after the test passed. Give the spec a
    router with the route, and read Vitest's error count before the board.
  - **A Pennant default is stored on first read**: a company's own value of a `global_company` flag is
    read from `features` directly, never through `Feature::for($company)`, or the read itself writes a
    frozen default.
  - **An e2e "is not there" check needs its control**: the owner has two companies; with none chosen
    the Content item is absent anyway. Check it is there while on, then gone while off.

