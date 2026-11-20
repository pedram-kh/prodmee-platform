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

### Close — 2026-11-20 (P2-05 approved; push cleared)
- Active phase: **2 — Slate**. `main` = `origin/main` = `baf1a18` (P2-04 closed).
- **P2-05** on `chunk/p2-05-depth`: B-S1–B-S8, the walk at `03f464a` **passed** (Pedram,
  2026-11-20), walk fixes `44d4df4` (F1 More filters, F2 compact shortlist, R1 allowlist, R3 CI),
  docs `a31627d`, then "P2-05: review and close" (this). Board 19 of 19 at `44d4df4`; break-reverts
  15 + 3. Approved by Claude at `a31627d`; push cleared, Pedram's go; CI then decides.
- Review (`P2-05-review.md`): "Approved — walk passed; push cleared by Claude, Pedram's go";
  change log "Proposed" until CI is green and `main` moves.
- Open threads:
  - P2-05's push and CI; then the close commit, CI at it, and `main` fast-forwarded (TD-008).
  - P2-06's walk fixes: a shorter search hint when the box is at its minimum width (ES, 1280 px).
  - R3's "after" time for the system packages, from the first two CI runs after the push.
  - P2-06 (Part C), unstarted, from this branch after P2-05 (D-R2).
  - TD-006: the picomatch exception, by 2026-12-01 or when a fix is published.
  - Tech debt TD-054–TD-056, TD-058, TD-060–TD-066; TD-047 → P2-06; the Staging phase's rows.
- Next: push, CI, close, `main`; then P2-06 on `chunk/p2-06-sicala` from the new `main`.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **A native select is as wide as its longest option**, not its choice; `field-sizing: content`
    fixes it where supported.
  - **One `@media` breakpoint only** (`tokens.spec.ts`): write desktop first, override for phones.
  - **A test that picks a label in one language** fails only in the swapped-language run; use the
    project's locale.
  - **An access helper that compares against a deny-list fails open**; list what each audience sees.

### Previous close — 2026-11-19 (P2-05 built; walk pending; not pushed)
- Active phase: **2 — Slate**. P2-04 closed and pushed; `main` = `origin/main` = `baf1a18`,
  fast-forwarded after CI attempt 2 was green (https://github.com/pedram-kh/prodmee-platform/actions/runs/44431018142; attempt 1 was cancelled on the e2e job's time
  limit).
- **P2-05** built on `chunk/p2-05-depth` from `baf1a18`: B-S1–B-S8 (`39893b5`…`7937c61`), docs
  commit after. Board 19 of 19 at `7937c61`; break-reverts 15. **Not pushed** (D-R2).
- Review (`P2-05-review.md`): "Draft for review, ready to walk"; change log "Proposed".
- Open threads:
  - Pedram's walk of P2-05 (`P2-05-walk.md`); he runs `php artisan storage:cors` once first.
  - P2-06 (Part C), from this branch, after P2-05's walk (D-R2).
  - TD-006: the picomatch exception, by 2026-12-01 or when a fix is published.
  - Tech debt TD-054–TD-056, TD-058, TD-060–TD-064; TD-047 → P2-06; the Staging phase's rows.
- Next: the walk; Claude's review; then P2-05's push.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **A new test folder needs `RefreshDatabase` in `Pest.php`**, or its rows outlive the test.
  - **Headers built for one person act as the next person** once another request has run (the
    auth guard caches the user); build them per request.
  - **Two layers can each hide a mutation:** a break-revert that survives may be meeting a second
    check; find it, then test the layers together.
  - **A container loop:** a service needing `Companies` from inside the upload path loops back to
    `Files`; resolve it where it is used.

