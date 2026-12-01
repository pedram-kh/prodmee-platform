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

### Close — 2026-12-01 (CH-010 Part A, tasks, built; B and C to come)
- CH-010 cleared (P1–P15 = A, K1–K6). Branch `chunk/ch-010-tasks-calendar` (worktree
  `prodmee-ch008`). **Part A landed:** `main` = `7e324da`, deployed (run 46586260347, revision 8,
  12 of 12 smoke checks). Board 19 of 19 at `79259cb` (the first at `c68b118` failed slate-tabs,
  which still described the tabs before Tasks); the e2e job's CI limit 30 → 40 minutes. **Part B landed:**
  `main` = `d1b2e0b`, deployed (run 46608160466, revision 9, 12 of 12). **Part C** (subscribe link)
  built: BR16–BR21 caught (BR21 after an added check); then its board, CI, `main`, deploy, one walk.
- Open threads: the walk list (W1–W10, CH-007, groups, production type) merged with CH-010's after C.
- Traps learned:
  - **A visually hidden element inside a sideways scroller needs a positioned ancestor**, or it
    escapes the scroll and widens the phone's page (taps then miss; seen as "footer intercepts").
  - Work files live in `/Users/pedram/Desktop/PROJECT/Gullio/.ch010-work/` (the scratchpad is cleared).
  - Docker Desktop quits: `docker info` before tests or the board.

### Previous close — 2026-11-30, late (CH-007 deployed with ruling B; CH-008 groups and CH-009 built)
- `main` = `origin/main` = `4b97d59` (CH-007 with ruling B), **deployed to staging** (run 46477718884,
  revision 6, all 12 smoke checks, the signed-in one included). The first CH-007 deploy (run
  46370338644) had failed its signed-in check after Pedram renamed Lumen Pictures to "Itaca Films";
  ruling B made the check and the seed find their company by its owner. TD-089 closed.
- **CH-008** (groups) and **CH-009** (the greenlight pill, production type) on `chunk/ch-008-groups`:
  `8007baa` plan, `b6e36b1` CH-008, `f7c9b7c` CH-009, `bc379c8`, `0938ecf` docs; board 19 of 19 at
  `0938ecf`; break-reverts CH-008 BR1–BR6, CH-009 BR1–BR4. Then the docs commit, the close, CI,
  `main`, and one deploy with `projects:production-type` on staging (deploy log).
- Open threads:
  - Pedram's look on staging: ONE walk list for everything open, in `CH-009-review.md` (W1–W10,
    CH-007, CH-008, CH-009; desktop English as Olivia, phone Spanish as María; "Itaca Films").
  - TD-087 (the console cannot set a company's cap), TD-088 (a past month's usage percent).
    Deferred by R7: TD-084, TD-085, TD-086. Waiting (Q7): TD-019, 023, 028, 060, 063, 064. TD-035 open.
- `main` = `e1c4451` (CH-008, CH-009), deployed (run 46501887365, revision 7, 12 of 12 smoke checks);
  `projects:production-type` on staging set 1 project, then 0.
- Owed deploy steps: none.
- Traps learned:
  - **Docs are code when a test reads them** (`pii-map.md`, `tenancy.md`, `feature-flags.md`):
    never stash them for a board.
  - **An e2e that adds live projects can change another spec's screen** (a dialog's list grew over
    its Save button): a spec leaves the run as it found it (its projects archived, its groups removed,
    its own people instead of the run's shared ones).
  - **Postgres scans a small table sequentially whatever its indexes**: a plan check needs volume.

