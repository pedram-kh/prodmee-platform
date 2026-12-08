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

### Close — 2026-12-07, later (P4 run 3 on staging; walked 2026-12-08)
- Run 2's walk recorded (`048567a`): run 2 **closed**; its findings V1–V4 go into run 3.
- Run 3 on `chunk/p4-run3`: plan and tenancy/pii rows `f35e38f`, V4 API `5af6d1a`, Sícala content
  door and producer tools `982ee28`, web `f10cec3`, e2e `3a00c08`, break-reverts `969da43` (BR1–BR8;
  BR1 and BR7 at the second attempt), board fixes `6e92a93`. Board 19 of 19 at `6e92a93` (the first, at
  `969da43`, red: two shell specs without a mock, one unordered activity read). Review
  `P4-run3-review.md`. CI green at `8b6409e` (run 47774019084); `main` = `8b6409e` through the guard;
  **deployed** (run 47778205920, revision 15, 12 of 12).
- Open threads: Pedram's walk of run 3 (its list in the review, with V1–V4 steps); Claude's review of
  runs 2 and 3; TD-111, TD-105…TD-110, TD-112; R7's TD-084, 085, 086, 100, 101, 102 before production.
- Owed deploy steps: none.
- Traps learned:
  - **Two routes with the same method and URI**: the later one replaces the earlier; a break-revert
    that adds a route breaks nothing (BR7's first attempt). Change the route's middleware instead.
  - **Scramble and the database**: `Rule::in()` over table data makes the spec depend on the data;
    check list membership in `after()`. An inline `//` comment inside `rules()` becomes a description.
  - **An activity read needs an ORDER BY** (`created_at`, `id`); Postgres may return rows in any order.
  - **A web spec passing with unhandled errors is red on the board**: read Vitest's error count, not only
    the pass count; a new store call in the shell needs a mock in every shell spec.

