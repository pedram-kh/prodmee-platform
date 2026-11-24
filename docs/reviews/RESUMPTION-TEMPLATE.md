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

### Close — 2026-11-24 (P2-06 closed; CI green; `main` next)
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

### Previous close — 2026-11-24 (P2-06 live-ai run 2 fixed; the whole group to run; not pushed)
- Active phase: **2 — Slate**. `main` = `origin/main` = `74fd541` (P2-05 closed).
- **P2-06** on `chunk/p2-06-sicala`: C-S1–C-S8, board fixes, docs `5a40d3b`; walk 1 (2026-11-24)
  passed except F1; walk 1 fixes `773778b` (F1–F5), docs `53b61a1`; F1 re-check passed;
  live-ai run 1: 12 passed, 2 failed; diagnosis `7a88ba1`; e2e depth race `1f616bd`; docs `6d6874f`;
  live-ai run 2 (the two): L1–L4, fixed in `f7998c5`; docs after. Board 19 of 19 at `f7998c5`;
  break-reverts 18. **Not pushed** (D-R2).
- Review (`P2-06-review.md`): walk 1 done; live-ai run 2's L1–L4 fixed; change log "Proposed".
- Open threads:
  - Pedram: the whole live-ai group once (14 tests); TD-069 closes when it passes.
  - TD-070: both language orders, at the first commit of the next run.
  - Q (review): two P2-04 e2e tests that fail only with the languages swapped (deviation 21).
  - R3: the system-packages step with a warm apt cache, from the next CI run.
  - TD-006: the picomatch exception, by 2026-12-01 or when a fix is published.
  - Tech debt TD-054–TD-056, TD-058, TD-060, TD-062–TD-070; the Staging phase's rows.
- Rulings recorded (walk 1): short walks and one walk per run (PROCESS.md §3); phase 3 one run in
  two parts (PHASES.md); TD-068 web search; TD-066's trigger; the e2e's single 429 wait.
- Next: the whole live-ai run; Claude's review; then push, CI, close, `main`.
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

