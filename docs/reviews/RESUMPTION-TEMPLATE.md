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

### Close — 2026-12-06 (P4 run 1 on staging; its walk owed; run 2 building)
- Phase 4 cleared (P1–P14 = A; P1 changed: sign-up on on staging; Q1–Q6). Run 1 (the writer's side
  and discovery): board 19 of 19 at `99dbb6e`; CI green at `493cefb` (run 47636571253); `main` =
  `493cefb` through the guard; **deployed** (run 47639522943, revision 13, 12 of 12); `signup.open`
  **on on staging** (read back). Break-reverts BR1–BR9. Review `P4-run1-review.md`.
- **Recorded 2026-12-06 (Pedram):** run 1's walk is done (steps 1–16, fine; findings W1–W3 go into
  run 2), so run 1 is **closed**; CH-011's look list (X2, X3, X7, X8) is done, fine, so CH-011 is
  **closed**. `main` = `0b845d8` (the deploy record) through the guard.
- Open threads: run 2 (access and deals, with W1–W3) builds on `chunk/p4-run2`, cleared to land;
  Claude's review of run 1;
  TD-105…TD-110; TD-079 now covers sign-up too; R7's TD-084, 085, 086, 100, 101, 102 before
  production.
- Owed deploy steps: none.
- Traps learned:
  - **`user_files` took only profile photos**: a new user-file collection needs the collection check
    widened and the type columns at 100 (as P2-01 did for company files); the document worker writes
    `checksum`.
  - **Scramble types a resource field from the code, not the docblock**: a value from `app(X)->m()` is
    untyped (use a static method or a typed local), and two resources with the same short name in
    different domains get one renamed in the spec (name them apart).
