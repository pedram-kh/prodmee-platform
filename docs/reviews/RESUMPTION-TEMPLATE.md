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

### Close — 2026-11-24 (CH-001 part 1 built; not pushed)
- Phase 2 closed; `main` = `origin/main` = `39f085e`. The next phase (Staging or phase 3) waits for
  Pedram.
- **CH-001** (the design system, Mode B) on `chunk/ch-001-design-system` from `39f085e`: part 0
  `a465807` (housekeeping, TD-070 closed), part 1 `7f6155e` (the document), part 2 (the tokens).
  **Not pushed.**
- Open threads:
  - Pedram looks at the screenshots (`docs/reviews/CH-001-screenshots/`); then the next parts
    (components, the shell, the board card, the project page's tabs), each after his look.
  - Medium buttons are 42.9 px high until PmButton is restyled; `sales-share.spec.ts` "Clear the
    same height" fails until then (reported, not edited).
  - Questions on the document (Rule 0): the sidebar head shows the company's own logo today; the
    project page's "Auto-fill from documents" lives on the Edit page today; the shared-project panel
    and "Leave co-production" have no tab yet; the top bar's search, bottom tabs on phones and the
    theme toggle are not built.
  - TD-006: the picomatch advisory was withdrawn (2026-11-18); the audit gate says the exception is
    no longer needed; removing it is proposed, not done.
  - Tech debt TD-054–TD-056, TD-058, TD-060, TD-062–TD-068, TD-071; the Staging phase's rows.
- Owed deploy steps: none (no environment yet).

### Previous close — 2026-11-24 (P2-06 closed; CI green; `main` next)
- Active phase: **2 — Slate, closed** (all six chunks landed). `main` = `origin/main` = `39f085e`
  ("P2-06: CI green and close", green: https://github.com/pedram-kh/prodmee-platform/actions/runs/45365912655),
  fast-forwarded on 2026-11-24 (TD-008); `74fd541` before.
- **P2-06** on `chunk/p2-06-sicala`: C-S1–C-S8; walk 1 and its fixes (`773778b`); live-ai run 1
  (12/2) diagnosed (`7a88ba1`); the depth e2e race (`1f616bd`); run 2's L1–L4 (`f7998c5`); the whole
  live-ai group at `2b08634`: **14 passed (117 assertions), 38.5 s, 35 calls, US$0.00724** (Pedram,
  2026-11-24). Board 19 of
  19 at `f7998c5`; break-reverts 18. "P2-06: close" `fd2664a`, pushed: **CI green**, all five jobs
  (https://github.com/pedram-kh/prodmee-platform/actions/runs/45363735354; e2e 12 min 34 s). Then
  "P2-06: CI green and close" (this, docs only).
- Review (`P2-06-review.md`): "Closed — approved", CI green at `fd2664a`; change log "Landed".
- Open threads:
  - TD-070: both language orders, at the first commit of the next run.
  - TD-006: the picomatch exception, by 2026-12-01 or when a fix is published.
  - Tech debt TD-054–TD-056, TD-058, TD-060, TD-062–TD-068, TD-070; the Staging phase's rows.
- Next: after `main` moves, Pedram chooses the next phase (Staging or phase 3). Nothing started.
- Owed deploy steps: none (no environment yet). The image carries poppler-utils.
- Traps learned:
  - **A fixture's text must fit its page**: text past the page edge is not text (pdftotext reads
    what is on the page); and a line ending in " -" is read as a hyphenation.
  - **A context key is read by its name**: "chatFiles" read as "the files I can read"; name a
    list for what it is for (filesToFile) and say what it is not.
  - **A live test that fails must say why**: keep the model's calls (LiveRecorder) and print them;
    a bare assertion on a real model's answer tells nothing.
  - **jsonb keeps no key order**: anything shown in a stored order needs an order at render.
  - **A tool that takes an id needs the model to be given that id**: recorded replies that already
    carry the right id prove nothing about a real model; a live-ai test does.
  - **A test that picks a label in one language** fails only in the swapped-language run; use the
    project's locale (P2-04's `sales-share.spec.ts` still does this, deviation 21).
  - **e2e specs share seeded people**: a message that may meet the minute limit waits it out on a
    429 (accepted once, R4).

