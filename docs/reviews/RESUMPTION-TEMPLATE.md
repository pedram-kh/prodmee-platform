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

### Close — 2026-11-25 (CH-001 parts 0–5 built; not pushed)
- Phase 2 closed; `main` = `origin/main` = `39f085e`. The next phase (Staging or phase 3) waits for
  Pedram.
- **CH-001** (the design system, Mode B) on `chunk/ch-001-design-system` from `39f085e`: parts 0–4
  (`a465807` … `44a37eb`) and part 5, the project page with tabs: `fbcd43b` (tabs and address),
  `32f85fa` (header card, stage bar, Overview), `59679d4` (Sícala's Open on the tab), `83e2373`,
  `e4cf5fa`, `3fba58d` (tests), then the docs commit. **Not pushed.**
- Review: `CH-001-review.md` (all parts: what shipped, the Rule 0 audit, every assertion changed,
  deviations). Board 19 of 19 at `3fba58d`, both language orders.
- Open threads:
  - Pedram looks at part 5 (screenshots in `docs/reviews/CH-001-screenshots/part5/`; the walk
    environment is up) and rules on TD-073 (phone top bar) and TD-074 (sign-out on an unfinished
    sign-in check).
  - Tech debt TD-006, TD-054–TD-056, TD-058, TD-060, TD-062–TD-068, TD-071–TD-074; TD-035 open.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **A spec's name is its place in the run:** a new spec that adds the seeded member to a project
    or makes projects breaks the specs after it that count them; name it to run after them.
  - **Leaving a page while its sign-in check is in flight signs out** (TD-074): in a test, wait for
    the page before going on.
  - **A grid or flex item is as wide as its content's least width:** a sideways-scrolling row inside
    one needs `min-width: 0` on every ancestor item, or the page scrolls instead.

### Previous close — 2026-11-24 (CH-001 part 1 built; not pushed)
- Phase 2 closed; `main` = `origin/main` = `39f085e`. The next phase (Staging or phase 3) waits for
  Pedram.
- **CH-001** (the design system, Mode B) on `chunk/ch-001-design-system` from `39f085e`: part 0
  `a465807` (housekeeping, TD-070 closed), part 1 `7f6155e` (the document), part 2 (the tokens).
  **Not pushed.**
- Open threads:
  - Pedram looks at the screenshots (`docs/reviews/CH-001-screenshots/`); then the next parts
    (components, the shell, the board card, the project page's tabs), each after his look.
  - Part 2's rulings done: buttons and one-line controls 40 px from the control tokens; TD-006's
    picomatch exception removed; DESIGN-SYSTEM.md v1.1 corrected to the app.
  - Tech debt TD-006 (moderate dev advisories), TD-054–TD-056, TD-058, TD-060, TD-062–TD-068,
    TD-071, TD-072; the Staging phase's rows.
- Owed deploy steps: none (no environment yet).
