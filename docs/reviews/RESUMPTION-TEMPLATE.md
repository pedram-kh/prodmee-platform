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

### Close — 2026-12-06 (CH-011 walk fixes; the Staging phase closed; phase 4 next)
- The Staging phase is **closed** (S1): Pedram walked staging, steps 1–47; the walks of Staging,
  CH-007, CH-008, CH-009 and CH-010 are recorded done. Phase 4 (content marketplace) is next (S2);
  ACTIVE-PHASE changes to it when its kickoff starts.
- CH-011 (X1–X10): board 19 of 19 at `a50e683`; CI green at `364d3cc` (run 47608407672); `main` =
  `364d3cc` through the guard; **deployed** (run 47610545108, revision 12, 12 of 12 smoke checks);
  `tasks:copy-assignees` on staging 2, 2, 0. Break-reverts BR1–BR11.
- Open threads: Claude's review of CH-011; the phase 4 kickoff (inventory and plan, no code);
  TD-103 (drop `tasks.assignee_id`), TD-104 (the members' projects subquery); R7's deferred TD-084,
  TD-085, TD-086 and TD-100, TD-101, TD-102 before production; TD-086 awaits Pedram's confirmation
  click, then a test alarm.
- Owed deploy steps: none.
- Traps learned:
  - **A break-revert that passes is a finding about the test**: two reds of different values passed a
    "distinct tones" check (BR8); compare what the eye sees (hue), not the token's value.
  - **The phone's header tools are 32px, not the 40px control height**: "as tall as Edit" means
    measuring Edit on each device (the e2e does).

### Close — 2026-12-01, late (CH-010 tasks, calendar and the subscribe link: all three parts on staging)
- 2026-12-05: `main` = `10a57ff` (security updates, through the guard), **deployed** (run
  47574763292, revision 11, 12 of 12). Before that, CH-010: `main` = `97d8f4e`, **deployed** (run 46633354197, revision 10, 12 of 12 smoke
  checks). Parts: A tasks (`7e324da`, run 46586260347, rev 8), B calendar (`d1b2e0b`, run
  46608160466, rev 9), C subscribe link (`97d8f4e`, rev 10). Boards 19 of 19 at `79259cb`, `0ec4690`,
  `762e6a4` (each first board failed once, kept and explained in the review). Break-reverts BR1–BR21.
  The e2e job's CI limit is 40 minutes (the suite runs 25–31).
- Open threads: **the one walk** (the review's merged list: CH-010 T, K, S, TM plus W1–W10, CH-007
  C/M, groups G, production type P); Claude's review of CH-010; TD-090…TD-099 (T9, not now).
  TD-087, TD-088; deferred TD-084–086; waiting TD-019, 023, 028, 060, 063, 064; TD-035 open.
- Owed deploy steps: none.
- Traps learned:
  - **A visually hidden element inside a sideways scroller needs a positioned ancestor**, or it
    widens the phone's page (taps then miss).
  - **A cached image layer can hide a security fix**: CI's `apt-get upgrade` layer is refreshed daily
    (`APT_REFRESH`); a security update moves the smallest set of packages (STANDARDS §5.7).
  - **Never move `main` by hand: `scripts/fast-forward-main.sh <full SHA>` only.** It checks the newest
    CI run at that exact commit (2026-12-04: `main` went onto red `a2aff0e`; `97d8f4e`'s main-branch
    run had failed too, unseen). Never chain a push onto reading a result without checking it.
  - **A secret that rotates needs a consumer that re-reads it; test the rotation before trusting it.**
    (2026-12-04: RDS rotated staging's database password after 7 days; ECS had read it once at task
    start; the app was locked out until the services restarted. Rotation now yearly; TD-100–102.)
  - **`created_at` is whole seconds**: tests that order activity must break ties by `id`, as the log does.
  - **A new public route goes on `PublicRoutesTest`'s allowlist** and in tenancy.md first.
  - Work files: `/Users/pedram/Desktop/PROJECT/Gullio/.ch010-work/` (the scratchpad is cleared).

### Previous close — 2026-12-01 (CH-010 Part A, tasks, built; B and C to come)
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

