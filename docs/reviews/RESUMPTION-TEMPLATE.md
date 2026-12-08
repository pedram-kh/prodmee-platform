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

### Close — 2026-12-08 (P4 walk fixes on staging; phase 4 closed)
- Run 3 walked (Pedram, 2026-12-08: steps 1–6, 8–14, 16–18; 7 and 15 proved by the Z6 shots).
- Walk fixes Z1–Z6 on `chunk/p4-walk-fixes`: plan and tenancy X15 `452f3a0`, Z4 API `4b83c90`, web
  `3c239cc`, break-reverts `c3be924` (BR1–BR6; BR3 at the second attempt: the `offers_live` index),
  the Z1 shot's wait and docs `03b8169`, board and shots `dc991c5`. Board 19 of 19 at `03b8169`; CI green
  at `dc991c5` (run 47972749920); `main` = `dc991c5` through the guard; **deployed** (run 47977656173,
  revision 16, 12 of 12). Z4 on staging: Sícala's offer refused at confirm (`story_not_available`):
  the story optioned by the same company's accepted exclusive deal; no offer made.
- **Phase 4 closed 2026-12-08**: Pedram's short look (Z1, Z2, Z4) done, fine. Phase 5 not started.
- Then docs only: the close confirmed, CLAUDE.md re-read and re-dated, TD-113 (`main` = that commit; not deployed).
- Open threads: Claude's review of runs 2, 3 and the walk fixes; TD-113 (the paused company
  still offered "Request access" on an optioned story); TD-111, TD-105…TD-110,
  TD-112; R7's TD-084, 085, 086, 100, 101, 102 before production.
- Owed deploy steps: none.
- Traps learned:
  - **A database index can be the second guard**: `offers_live` enforces one live offer per company and
    story on its own; a break-revert of the action's check alone breaks nothing.
  - **Screenshots catch transitions**: `shot()` does not pause CSS transitions; wait for the computed
    style (a turn, a fade) before a shot that is meant as proof.
  - **Staging facts without the database**: CloudWatch has the Sícala run events (`tool_failed`, no
    reason); a read-only staging command run as a one-off task reads the rest (codes and ids only).
