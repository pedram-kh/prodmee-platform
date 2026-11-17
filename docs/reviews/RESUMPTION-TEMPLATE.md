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

### Close — 2026-11-17 (P2-03 walked; walk fixes built; re-walk pending; not pushed)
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

### Previous close — 2026-11-16 (P2-03 built; review draft, walk list; not pushed)
- Active phase: **2 — Slate** (`ACTIVE-PHASE.md`). P2-02 closed and on `main` (`2df8149`).
  **P2-03 (documents, cover, auto-fill, Sícala attachments) built** (S1–S8) and its review package
  drafted (S9): waiting for Claude's review, Pedram's walk and the live-ai group.
- HEAD: `P2-03: review draft, break-reverts, gate board, walk list` on `chunk/p2-03-documents`,
  **not pushed**; `main` and `origin/main` at `2df8149`.
- Review (`P2-03-review.md`): "Draft for Claude's review"; change log "Proposed".
- Done:
  - S1–S8 (`c40cf12`…`2f765e9`); `e71a4de` the read-partner test checks the policy (after BR7).
  - Gate board 19 of 19 at `e71a4de` (and at `2f765e9`); break-reverts 21 (BR7 survived at first:
    S7 refused as a second layer; fixed in the test, re-run failed as expected).
  - Docs: tenancy v2.3, pii-map v1.9, 03-DATA-MODEL v1.8, MIGRATION-PLAN v1.4, 05-SECURITY v1.5,
    tech debt v1.4 (TD-028 → Staging, TD-048 and TD-050 closed, TD-059, TD-007's wording).
- Open threads:
  - Q-O1 (the toast stack over the phone's Sícala composer, `PmToaster`'s hover pause) and Q-O2
    (TD-057's trigger fired: S7 touched the Sícala panel).
  - Pedram's walk (`P2-03-walk.md`) and the live-ai group (nine tests).
  - Tech debt TD-054–TD-059; TD-047 → P2-06; twelve rows → the Staging phase.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: Claude reviews the draft; Pedram walks; then clearance to push.
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - **A hover pause can stick in e2e:** a full-page screenshot can fire `mouseenter` with no
    `mouseleave`; a toast that pauses on hover then never closes. Pass the pointer over and off.
  - **A second layer can hide a broken first one:** BR7's policy mutation survived because setter
    S7 refused too. A test of a rule checks the rule's own answer, not only the final status.
  - **`popup.url()` is empty right after a `noopener` `window.open`:** read the link from the API
    response instead.

