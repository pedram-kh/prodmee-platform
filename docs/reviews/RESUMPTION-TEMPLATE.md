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

### Close — 2026-11-17 (P2-03 reviewed and closed in docs; push held)
- Active phase: **2 — Slate**. P2-02 on `main` (`2df8149`). **P2-03** walked and re-walked by
  Pedram. Re-walk fixes and the audit exception are built.
- HEAD: `P2-03: review and close` on `chunk/p2-03-documents`, **not pushed**. Code: `87c97ef`
  (re-walk fixes) and `320d656` (audit exception).
- Review (`P2-03-review.md`): "Approved with conditions — walk and re-walk passed; push held for
  Claude's clearance and Pedram's go"; change log "Proposed".
- Done:
  - X1–X5 (`87c97ef`); break-reverts 12 of 12.
  - The board at `87c97ef` was red, 18 of 19: npm audit, GHSA-fc5q-39xc-vjpf.
  - Ruling A with conditions: `web/audit-exceptions.json` plus `npm run audit:check` in the board
    and CI (`320d656`).
  - The board at `320d656` is 19 of 19.
- Open threads:
  - Pedram's re-walk of X1–X5 (`P2-03-walk.md`, end).
  - The push: Claude's clearance, Pedram's go, then CI at that commit and `main` by fast-forward.
  - TD-006: the picomatch exception is reviewed by 2026-12-01, or earlier once a fix is published.
  - Tech debt TD-054–TD-056, TD-058–TD-060; TD-047 → P2-06; twelve rows → the Staging phase.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: the X re-walk; then clearance to push.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **A gate can turn red with no change of ours:** advisories are published daily. Read every
    step's exit code, even on a docs-only re-run.
  - **The scratchpad can be cleared between sessions:** evidence that matters goes into the
    repository's docs in the same turn.
  - **An auto-fill "reason" must name the cause:** a count limit and a size budget need their own
    reasons.

### Previous close — 2026-11-17 (P2-03 walked; walk fixes built; re-walk pending; not pushed)
- Active phase: **2 — Slate**. P2-02 on `main` (`2df8149`). **P2-03** built, walked by Pedram at
  `3ff68af`, and walk fixes built.
- HEAD: `P2-03: walk fixes, docs` on `chunk/p2-03-documents`, **not pushed**. The walk-fix code is
  `344a40e`.
- Review (`P2-03-review.md`): "Draft for Claude's review — walked, walk fixes, re-walk W1–W4
  pending"; change log "Proposed".
- Done:
  - Rulings R1 (Office files read as text), R2 (live-ai not run for P2-03), R3 (paperclip in P2-06).
  - W1–W4 in one commit; gate board 19 of 19 at `344a40e`; break-reverts 15 of 15.
  - TD-057 closed; TD-060 opened.
- Open threads:
  - Pedram's re-walk of W1–W4 (`P2-03-walk.md`, end).
  - Q-W5: an in-app viewer for expired links, the CDN, or the row as it is.
  - Tech debt TD-054–TD-056, TD-058–TD-060; TD-047 → P2-06; twelve rows → the Staging phase.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: the re-walk, then Claude's clearance and Pedram's go to push.
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - **A modal panel treats a tap on a toast as a tap outside:** anything floating above a modal
    must be excluded from its outside-interaction handler.
  - **A break-revert planned before the board finds tests that cannot tell two rules apart** (the
    per-part and total caps): plan the mutations first, then commit.
  - **A computed `mask-image` drops the default `to bottom`:** match `linear-gradient(` only.

