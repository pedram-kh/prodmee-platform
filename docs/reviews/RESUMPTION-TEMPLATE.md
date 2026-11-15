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

### Close — 2026-11-15 (P2-02 half 1 reviewed; not pushed)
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

### Previous close — 2026-11-15 (P2-01 closed)
- Active phase: **2 — Slate** (`ACTIVE-PHASE.md`). Six chunks (Pedram, 2026-11-15): P2-01
  projects, board, checklist, comments, links · P2-02 access and co-productions · P2-03 documents,
  cover, auto-fill, Sícala attachments · P2-04 buyers, pitches, shares, showcases · P2-05 depth ·
  P2-06 Sícala's Slate tools. **No staging in phase 2** (decision A14): staging is its own phase,
  started when Pedram says, before phase 5 at the latest.
- HEAD: `P2-01: CI run recorded` on `chunk/p2-01-projects`, pushed; `main` fast-forwarded to it
  after a green CI run at that exact commit (TD-008). CI green at `b2fe66e`: https://github.com/pedram-kh/prodmee-platform/actions/runs/43675890685.
- Walk at `4ee1005` (`P2-01-walk.md`): W1–W22 working, F1–F8 fixed (F6 a defect; F8 phase 1
  behaviour: "Account disabled" on the Team page). Live-ai by Pedram: 5 passed, US$0.00195.
- Done:
  - P2-01 S1–S9: `App\Domain\Slate`; six tables (projects, checklist items, comments, links, the
    company's own formats and genres); the stage move enforced in SQL with a two-process concurrency
    test; the board (drag, keyboard with announcements, the ⋯ Move menu, phone strip), list, project
    page, edit page, create dialog, archive and restore; Settings → formats and genres (C7); Sícala
    `search_projects` and `get_project` with the project on screen; TD-052 closed (both forms).
  - Gate board green at `3fa90ff` (`P2-01-gate-board.txt`); break-reverts BR1–BR22 all failing as
    expected; screenshots in `P2-01-screenshots/`.
  - Found while building: Company settings loaded nothing on a direct load (F1, P1-04 code); the link
    field's `type=url` blocked addresses without a scheme (F2).
- Open threads:
  - P2-01 is closed (review "Closed — approved"). Nothing owed for it.
  - Tech debt TD-053 (people and co-production filters, P2-02), TD-054 (board cap 500), TD-055 (board
    not live), TD-056 (native drag in one e2e context); TD-047 → P2-06; twelve rows → the Staging
    phase.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: P2-02 (project access and co-productions), not started; its kickoff waits for Claude and
  Pedram.
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - **A filtered test run hides its exit code.** `npm run test | grep` showed 182 passed while Vitest
    exited 1 on unhandled errors; read the exit code, or let the gate board run the gate.
  - **A page that checks the company role at mount sees nothing on a direct load:** the company list
    arrives after mount. Load again when the role becomes known (the TD-052 pattern outside the
    console).
  - **Scramble types a nested list only through a resource collection**; `array_map` of arrays
    becomes `unknown[]` in the client.
  - **Postgres `jsonb` reorders keys:** compare activity properties as maps, not ordered arrays.
  - **Laravel's auth guard keeps the first user across requests in one test:** forget the guards
    before a request as another person.
  - **Native drag and drop runs only in the focused headless page;** a second browser context needs
    another way to move (TD-056).
  - **`input type="url"` validates in the browser before the server can normalise.**
