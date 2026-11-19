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

### Close — 2026-11-19 (P2-05 built; walk pending; not pushed)
- Active phase: **2 — Slate**. P2-04 closed and pushed (`baf1a18`); **`main` not yet
  fast-forwarded**: CI at `baf1a18` was cancelled (the e2e job hit its 15-minute limit after an
  8.5-minute package install; the other jobs passed); a re-run was refused by Claude Code's
  permission check. Pedram to re-run it (or allow it), then fast-forward.
- **P2-05** built on `chunk/p2-05-depth` from `baf1a18`: B-S1–B-S8 (`39893b5`…`7937c61`), docs
  commit after. Board 19 of 19 at `7937c61`; break-reverts 15. **Not pushed** (D-R2).
- Review (`P2-05-review.md`): "Draft for review, ready to walk"; change log "Proposed".
- Open threads:
  - Pedram's walk of P2-05 (`P2-05-walk.md`); he runs `php artisan storage:cors` once first.
  - `main` at `baf1a18` after a green CI run (TD-008).
  - P2-06 (Part C), from this branch, after P2-05's walk (D-R2).
  - TD-006: the picomatch exception, by 2026-12-01 or when a fix is published.
  - Tech debt TD-054–TD-056, TD-058, TD-060–TD-064; TD-047 → P2-06; the Staging phase's rows.
- Next: the walk; Claude's review; then P2-05's push after P2-04's `main` is settled.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **A new test folder needs `RefreshDatabase` in `Pest.php`**, or its rows outlive the test.
  - **Headers built for one person act as the next person** once another request has run (the
    auth guard caches the user); build them per request.
  - **Two layers can each hide a mutation:** a break-revert that survives may be meeting a second
    check; find it, then test the layers together.
  - **A container loop:** a service needing `Companies` from inside the upload path loops back to
    `Files`; resolve it where it is used.

### Previous close — 2026-11-19 (P2-04 closed; pushed; main pending)
- Active phase: **2 — Slate**. **P2-04 closed** (sales, share links, showcases). Next chunk:
  **P2-05** (depth: budget, shortlist, pre-production, production, video, notify), plan cleared
  with conditions C4 and C5; built on `chunk/p2-05-depth` from the new `main`.
- HEAD: `P2-04: CI green and close` on `chunk/p2-04-sales-share`, pushed. `main` fast-forwarded to
  it after a green CI run at that exact commit (TD-008). Green at `f2feacb` (https://github.com/pedram-kh/prodmee-platform/actions/runs/44429599709).
- Review (`P2-04-review.md`): "Closed — approved"; change log "Landed".
- Done:
  - Walk, walk fixes F1–F8, re-walk, re-walk fixes G1, the STOP, R1–R3; break-reverts 36.
  - Rulings at clearance: the STOP's busy-until-ready fix; R1 (also a showcase's project page); G1.
- Open threads:
  - P2-05 (Part B), then P2-06 (Part C, the live-ai run is Pedram's).
  - TD-006: the picomatch exception, by 2026-12-01 or when a fix is published.
  - Tech debt TD-054–TD-056, TD-058–TD-062; TD-047 → P2-06; twelve rows → the Staging phase.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: build P2-05 sub-step by sub-step; stop at its walk.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **Prove a flaky cause before fixing it:** the "sliding sheet" guess was wrong; the trace's
    request times showed a list not loaded yet.
  - **A required `<select>` with no options blocks a submit silently.**
  - **Laravel hashes a named limiter's key:** clearing the raw key does nothing; let time pass.
