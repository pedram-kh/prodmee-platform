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

### Close — 2026-11-15 (P2-02 half 1 closed; pushed, CI green)
- Active phase: **2 — Slate** (`ACTIVE-PHASE.md`). P2-02 is split: **half 1 (members and externals)
  closed**; half 2 (co-productions, S7–S13) not built: its addendum is written next on the chunk
  branch, and no half 2 code comes before Claude clears it.
- HEAD: `P2-02: half 1 CI run recorded` on `chunk/p2-02-access`, pushed; `main` fast-forwarded to
  it after a green CI run at that exact commit (TD-008). CI green at `c1d0e18`:
  https://github.com/pedram-kh/prodmee-platform/actions/runs/43729056029.
- Review (`P2-02-review.md`): "Half 1 closed — approved"; change log "Landed (half 1)".
- Done: as the previous close (S1–S6, walk fixes, D19 docs for half 1), now pushed and on `main`.
- Open threads:
  - Half 2 addendum (C1 the `partner` role inside S7, bound to the granted project; C2 the grant
    re-read in the write's transaction; C5 archived projects and partnerships; D7 amendments; P16 =
    B; half 1's lessons), then its clearance.
  - Tech debt TD-053 (co-production filter, half 2), TD-054–TD-056, TD-057 (P2-06 at the latest);
    TD-047 → P2-06; twelve rows → the Staging phase.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: Claude reviews the half 2 addendum.
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - **A gate board's last `exit` is not its result:** read every step's `exit=`; the e2e step can
    fail while the board ends on `exit 0` (P2-02's first board).
  - **The e2e suite is near P1-01's per-IP code limit (6 a minute):** `signInByCode` waits out one
    `429`; a new spec should switch company rather than sign in another person.

### Previous close — 2026-11-15 (P2-02 half 1 reviewed; not pushed)
- Active phase: **2 — Slate** (`ACTIVE-PHASE.md`). P2-02 is split: half 1 (members and externals)
  built, walked and reviewed; half 2 (co-productions, S7–S13) cleared in outline only, not built.
- HEAD: `P2-02: half 1 review and close` on `chunk/p2-02-access`, **not pushed**; `main` and
  `origin/main` at `11c3ae7`. Push held for Claude's clearance and Pedram's go.
- Review (`P2-02-review.md`): approved with conditions by Claude; re-walk by Pedram passed at
  `827c0d6`. Live-ai by Pedram at `827c0d6`: 5 passed, 19 calls, US$0.00188.
- Done:
  - P2-02 half 1 S1–S6: `project_members` (no relation column; `user_id` → `users`); members and
    externals see the projects they are on; externals read-only without notes, budget, origin or
    comments; people added and removed by owners and admins, the person told; four avatars and
    "+N"; the people filter (AND) for everyone; Sícala on the same rule.
  - Walk fixes (`3d3870f`, `ddc9374`): F1 externals marked in the people filter; F3 activity names
    the person; F6 Sícala leaves an external's hidden fields out; R1 `audience()` fails closed; R2
    the notification opens the project; `person.id` typed as a string.
  - Gate board green at `ddc9374`, run at the commit with a clean tree (`P2-02-gate-board-walk.txt`,
    19 of 19); break-reverts 16 (build) + 8 (walk fixes), all failing as expected.
  - D19 docs for half 1: `03-DATA-MODEL.md` v1.6, `tenancy.md` v1.9, `MIGRATION-PLAN.md` v1.2,
    tech debt (TD-053 half closed, TD-057), change log (Proposed).
- Decision recorded (Pedram, 2026-11-15): externals keep the Projects list and get no Board.
- Open threads:
  - Push and CI for half 1, then `main` by fast-forward after a green run at that commit (TD-008).
  - Half 2 (co-productions): its addendum is cleared after half 1 is pushed; no half 2 code before.
  - Tech debt TD-053 (co-production filter, half 2), TD-054–TD-056, TD-057 (Markdown in the Sícala
    panel, P2-06 at the latest); TD-047 → P2-06; twelve rows → the Staging phase.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: Claude's clearance and Pedram's go to push half 1; then half 2's addendum.
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - **Run every gate board at a commit, with a clean tree.** A board on an uncommitted tree shows
    the previous SHA and modified files in its header and is refused. Write it outside the
    repository while it runs, then commit it.
  - **The contract check compares the working tree with the index:** regenerated spec and client
    must be staged (or committed) before it can pass.
  - **Scramble does not narrow a ternary:** `is_string($x) ? ['id' => $x] : null` types the id as
    nullable; build the shape in a method with a typed `@return`.
  - **Break-reverts on uncommitted work restore from a byte copy,** never `git checkout`.
  - **Pest `toHaveKey('k', null)` checks a present null;** `??` treats a null as missing.
