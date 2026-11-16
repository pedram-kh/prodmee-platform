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

### Close — 2026-11-16 (P2-02 closed; pushed, CI green)
- Active phase: **2 — Slate** (`ACTIVE-PHASE.md`). **P2-02 closed** (both halves: members and
  externals; co-productions). Next chunk: **P2-03**, waiting for its inventory (Claude's questions).
- HEAD: `P2-02: CI run recorded and close` on `chunk/p2-02-access`, pushed; `main` fast-forwarded
  to it after a green CI run at that exact commit (TD-008). CI green at `ae074db`: https://github.com/pedram-kh/prodmee-platform/actions/runs/43785948088.
- Review (`P2-02-review.md`): "Closed — approved" (both halves); change log "Landed".
- Done: as the previous close, plus the CI fix: CI was red at `4104000` (the G3 card check at 1440
  px with the runner's fonts, https://github.com/pedram-kh/prodmee-platform/actions/runs/43783482686); `10b7eb7` makes the card's people-and-budget row wrap and
  checks the card with a font 10% wider (BR55).
- Open threads:
  - P2-03 inventory.
  - Tech debt TD-054–TD-058; TD-047 → P2-06; twelve rows → the Staging phase.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: Claude writes the P2-03 inventory questions; Claude Code answers read-only.
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - **A layout that fits by a few pixels fits only on the fonts it was measured with:** CI's Linux
    fonts are wider than the Mac's. Let it wrap, and test it with a wider font (`expectCardFits`).
  - **The production build's CSP refuses an injected `<style>`** (`page.addStyleTag`); change a
    test's styles through the element's own style (CSSOM).
  - **Run lint before committing, and stop the chain on its exit code.** A `;` after `npm run lint`
    let a stylelint error into a commit (amended before any push).

### Previous close — 2026-11-16 (P2-02 half 2 reviewed; not pushed)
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

