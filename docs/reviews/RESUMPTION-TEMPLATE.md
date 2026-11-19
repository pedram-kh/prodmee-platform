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

### Close — 2026-11-19 (P2-04 approved; push cleared)
- Active phase: **2 — Slate**. P2-03 on `main` (`a945f35`). **P2-04** (sales, share links,
  showcases) walked, re-walked and approved by Claude at `17c4f67`; Pedram's go to push.
- HEAD: `P2-04: review and close` on `chunk/p2-04-sales-share`, to be pushed; CI then decides.
  Code: `85341db` (re-walk fixes), board 19 of 19.
- Review (`P2-04-review.md`): "Approved — walk and re-walk passed; push cleared by Claude,
  Pedram's go"; change log "Proposed" until CI is green and `main` moves.
- Done:
  - Walk fixes F1–F8 (`d35a5be`); re-walk fixes G1, the STOP, R1–R3 (`85341db`).
  - The STOP proved: Create pressed before `/slate/meta` arrived; the dialog now waits.
  - Break-reverts 36 (BR1–BR18, BW1–BW10, BX1–BX8).
- Open threads:
  - CI at the pushed commit, then the close commit and `main` by fast-forward (TD-008).
  - Part B, P2-05, on `chunk/p2-05-depth` from the new `main` (cleared plan, C4, C5).
  - TD-006: the picomatch exception, by 2026-12-01 or when a fix is published.
  - Tech debt TD-054–TD-056, TD-058–TD-062; TD-047 → P2-06; twelve rows → the Staging phase.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: push, CI, close; then P2-05.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **Prove a flaky cause before fixing it:** the "sliding sheet" guess was wrong (there is no
    animation); the trace's request times showed a list not loaded yet.
  - **A required `<select>` with no options blocks a submit silently:** the browser refuses the
    form and moves focus; no request is sent.
  - **Laravel hashes a named limiter's key:** clearing the raw key does nothing; let time pass.

### Previous close — 2026-11-18 (P2-03 closed; pushed, CI green)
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
