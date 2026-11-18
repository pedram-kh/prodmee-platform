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

### Close — 2026-11-18 (P2-03 closed; pushed, CI green)
- Active phase: **2 — Slate**. **P2-03 closed** (documents, cover, auto-fill, Sícala attachments).
  Next chunk: **P2-04** (buyers, pitches, share links, showcases), waiting for its inventory.
- HEAD: `P2-03: CI green and close` on `chunk/p2-03-documents`, pushed. `main` was fast-forwarded to
  it after a green CI run at that exact commit (TD-008). The code was green at `24a0275`
  (https://github.com/pedram-kh/prodmee-platform/actions/runs/44210208825).
- Review (`P2-03-review.md`): "Closed — approved"; change log "Landed".
- Done:
  - The walk, the re-walk and the second re-walk passed.
  - CI was red at `4df9f1b`: a product race on the company. Fixed in `ebed584` and `78a6912`.
  - The audit exception for GHSA-fc5q-39xc-vjpf (TD-006, reviewed by 2026-12-01).
  - TD-061 and TD-062; PHASES v1.3 (P2-06 gains reading long documents).
- Open threads:
  - The P2-04 inventory.
  - TD-006: the picomatch exception, by 2026-12-01 or when a fix is published.
  - Tech debt TD-054–TD-056, TD-058–TD-062; TD-047 → P2-06; twelve rows → the Staging phase.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: Claude writes the P2-04 inventory questions; Claude Code answers them read-only.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **A child component mounts before its parent:** anything a page needs from the shell (the
    company) must be settled before navigation, in the router's guard, not in the shell's
    `onMounted`.
  - **Every way a session ends must forget every per-person store**, not only localStorage.
  - **A spec that passes locally a dozen times can still race on CI:** test the real person's path
    (a link, then sign-in), not the shortcut.

### Previous close — 2026-11-17 (P2-03 reviewed and closed in docs; push held)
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

