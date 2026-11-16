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

### Close — 2026-11-16 (P2-03 built; review draft, walk list; not pushed)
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

### Previous close — 2026-11-16 (P2-02 closed; pushed, CI green)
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

