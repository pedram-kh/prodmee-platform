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

