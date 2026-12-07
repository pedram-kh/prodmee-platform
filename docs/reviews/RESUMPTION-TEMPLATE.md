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

### Close — 2026-12-07, later (P4 run 3 on staging; its walk owed)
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

### Close — 2026-12-07 (P4 run 2 on staging; its walk owed; run 3 building)
- Run 2 (access and deals, with the run 1 walk fixes W1–W3) on `chunk/p4-run2`: part A `62331dd`,
  tests `1aacd5f`, screens `856dcd0`. tenancy.md v3.4 (`2097d10`: S10's uses, S6, X1, X2, new X14).
  Break-reverts BR1–BR8 (BR2 and BR3 caught at the second attempt, explained). Review
  `P4-run2-review.md`. Board 19 of 19 at `856dcd0`; CI green at `09c25fa` (run 47721605693); `main` = `09c25fa`
  through the guard; **deployed** (run 47725317135, revision 14, 12 of 12).
- Open threads: Pedram's walk of run 2 (its list in the review); run 3 (Sícala in both doors) builds
  on its own branch and does not land until that walk is done; Claude's review of run 2; TD-111 (the
  exclusive deal's lapse), TD-105…TD-110; R7's TD-084, 085, 086, 100, 101, 102 before production.
- Owed deploy steps: none.
- Traps learned:
  - **`null ?? x` runs `x`**: a break-revert that wraps a call this way breaks nothing; replace the
    call (BR3's first attempt).
  - **A guard behind a guard hides a break**: a paused offer's own check was masked by the story's
    status check; find the state where only one guard stands (a paused offer on a republished story).
  - **Arch tests that grep table names** (activity, project members) flag a guard that only lists
    them; add it to the allow-list with its reason rather than hiding the names.
  - **Scramble and nulls**: `$x === null ? null : $built` typed the thread non-null; `$x !== null ?
    $built : null` typed it nullable. Thread fields read from a model's columns need a typed view.

