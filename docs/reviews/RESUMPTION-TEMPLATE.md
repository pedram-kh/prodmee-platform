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

### Close — 2026-11-20 (P2-06 built; walk pending; not pushed)
- Active phase: **2 — Slate**. P2-05 closed; `main` = `origin/main` = `74fd541`, fast-forwarded
  after CI was green at it (https://github.com/pedram-kh/prodmee-platform/actions/runs/44662904023).
- **P2-06** built on `chunk/p2-06-sicala` from `74fd541`: C-S1–C-S8 (`e517883`…`6dd3297`), board
  fixes `6f6682f`, the e2e in Spanish `adfd050`, the e2e's 429 wait `af8a79d`, docs commit after.
  Board 19 of 19 at `af8a79d`;
  break-reverts 12. **Not pushed** (D-R2).
- Review (`P2-06-review.md`): "Draft for review, ready to walk"; change log "Proposed".
- Open threads:
  - P2-06's walk (`P2-06-walk.md`) on the real service, ending with the live-ai run (D-R4).
  - P2-06's walk fixes: a shorter search hint when the box is at its minimum width (ES, 1280 px).
  - R3: the system-packages step with a warm apt cache, from the next CI run.
  - TD-006: the picomatch exception, by 2026-12-01 or when a fix is published.
  - Tech debt TD-054–TD-056, TD-058, TD-060, TD-062–TD-067 (TD-066 re-pointed, for clearance);
    TD-047 and TD-061 closed; the Staging phase's rows.
- Next: Pedram walks P2-06; Claude reviews; walk fixes if any; then push, CI, close, `main`.
- Owed deploy steps: none (no environment yet). The image now carries poppler-utils.
- Traps learned:
  - **A test that picks a label in one language** fails only in the swapped-language run; use the
    project's locale (again in P2-06: check every new desktop-only test in both orders).
  - **A reused i18n key changes every place it shows**: a new meaning gets a new key.
  - **e2e specs share seeded people**: a spec that sends many Sícala messages or notifies the seeded
    member runs after the specs that count them; a message that may meet the minute limit waits it
    out on a 429 rather than hoping the order is enough.
  - **Docker's seccomp refuses `unshare`**: no network namespace for poppler in the container.

### Previous close — 2026-11-20 (P2-05 closed; pushed; main pending)
- Active phase: **2 — Slate**. **P2-05 closed** (budget, shortlist, pre-production, production,
  video, notify). Next chunk: **P2-06** (Sícala's Slate tools and whole-document reading), plan
  cleared with conditions C6, C7 and C8; built on `chunk/p2-06-sicala` from the new `main`.
- HEAD: `P2-05: CI green and close` on `chunk/p2-05-depth`, pushed. `main` fast-forwarded to it
  after a green CI run at that exact commit (TD-008). Green at `f11bd47` (https://github.com/pedram-kh/prodmee-platform/actions/runs/44660801255).
- Review (`P2-05-review.md`): "Closed — approved"; change log "Landed".
- Done: walk passed; walk fixes F1, F2, R1–R5; break-reverts 15 + 3; R3 measured (e2e job 17 min 8 s).
- Open threads:
  - P2-06 (Part C): the live-ai run is Pedram's (D-R4).
  - P2-06's walk fixes: a shorter search hint when the box is at its minimum width (ES, 1280 px).
  - R3: the system-packages step with a warm apt cache, from the next CI run.
  - TD-006: the picomatch exception, by 2026-12-01 or when a fix is published.
  - Tech debt TD-054–TD-056, TD-058, TD-060–TD-066; TD-047 → P2-06; the Staging phase's rows.
- Next: build P2-06 sub-step by sub-step; stop at its walk.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **A native select is as wide as its longest option**, not its choice; `field-sizing: content`
    fixes it where supported.
  - **One `@media` breakpoint only** (`tokens.spec.ts`): write desktop first, override for phones.
  - **A test that picks a label in one language** fails only in the swapped-language run; use the
    project's locale.
  - **An access helper that compares against a deny-list fails open**; list what each audience sees.

