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

### Close — 2026-11-16 (P2-02 half 2 reviewed; not pushed)
- Active phase: **2 — Slate** (`ACTIVE-PHASE.md`). P2-02 half 1 closed and on `main`; **half 2
  (co-productions) built, walked, re-walked and reviewed**, approved with conditions, the
  conditions met (R5–R7).
- HEAD: `P2-02: half 2 review and close` on `chunk/p2-02-access`, **not pushed**; `main` and
  `origin/main` at `50ed732`. Push held for Claude's clearance and Pedram's go; then CI at that
  commit and `main` by fast-forward (TD-008).
- Review (`P2-02-review.md`, half 2): "Approved with conditions — re-walk passed; push held".
- Done:
  - S7–S13: partner codes, invitations, accept/decline/leave, access and removal; the partner's
    board and project through `PartnerAccess` (X5a–X5f); writes through setter S7 with the grant
    re-read (C2); partner people (members only); Sícala for partners; the co-production filter.
  - Walk fixes (`606cfc9`): G1 People by company, G2 both logs (P13 = B, X5f), G3 the card, G4
    notifications in the recipient's company; `apiFetch` never rejects.
  - Review fixes (`f385183`): R5, R6, R7. Gate board 19 of 19 at `f385183`; break-reverts 38 of 38
    failed as expected and reverted clean.
  - D19 docs: `03-DATA-MODEL.md` v1.7, `MIGRATION-PLAN.md` v1.3, `tenancy.md` v2.2, `pii-map.md`
    v1.8 confirmed, tech debt v1.3 (TD-053 closed, TD-058), change log (Proposed).
- Decisions recorded (Pedram, 2026-11-16): P13 = B; the **live-ai ruling** (`PROCESS.md` §3): the
  walk's Sícala steps against the real service are the evidence; the live-ai group only when
  Sícala's core changes, as the kickoff says.
- Open threads:
  - Push and CI for half 2; then the P2-02 close and `main` by fast-forward.
  - Tech debt TD-054–TD-058; TD-047 → P2-06; twelve rows → the Staging phase.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: Claude's clearance and Pedram's go to push half 2.
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - **Vue scoped CSS compiles only one `:deep()` per selector:** `:deep(.a) + :deep(.b)` leaves
    the second literal and the browser drops the rule; write `:deep(.a + .b)` (G3).
  - **Postgres `jsonb` reorders keys:** compare stored JSON with `toEqual`, not `toBe`.
  - **A geometry check finds what a screenshot hides:** `expectCardFits` caught a 4 px overflow
    that looked fine.
  - **Break-reverts revert with `git checkout`:** commit first, then run them on a clean tree.

### Previous close — 2026-11-15 (P2-02 half 1 closed; pushed, CI green)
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

