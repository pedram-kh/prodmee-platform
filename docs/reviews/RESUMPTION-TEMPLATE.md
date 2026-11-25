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

### Close — 2026-11-25 (CH-001 parts 0–5 and Pedram's look built; not pushed)
- Phase 2 closed; `main` = `origin/main` = `39f085e`. The next phase (Staging or phase 3) waits for
  Pedram.
- **CH-001** (the design system, Mode B) on `chunk/ch-001-design-system` from `39f085e`: parts 0–5
  (to `bfe3974`), then Pedram's look (Claude's prompt "CH-001 — Pedram's look: findings and
  fixes"): `37101ea` W1 (pages fill the width; forms keep 1,120), `517823e` W2 (the tab row: no
  scrollbar, a fade where cut), `614a8db` W3 (the checklist accordion), `863892f` F2 (section
  titles H4), `0e87181` F1 (Share the one primary), `3604dc2` F3 (TD-073: Edit and Archive
  icon-only on phones), `9c87759` and `cc3bed5` (tests), then the docs commit. **Not pushed.**
- Review: `CH-001-review.md` §9 (the look); break-reverts `CH-001-look-break-reverts.md`. Board 19 of
  19 at `cc3bed5`, both language orders.
- Open threads:
  - Claude reviews the look; rulings asked in the report: Overview's two primaries (Share and the
    comment's Post), pages with no primary, the old-style titles outside the project page (§9.3,
    §9.4).
  - After CH-001 is pushed: CH-002 (TD-074), its own change with a short plan.
  - Tech debt TD-006, TD-054–TD-056, TD-058, TD-060, TD-062–TD-068, TD-071, TD-072, TD-074,
    TD-075; TD-035 open.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **A drawn scrollbar is invisible to a headless test:** Chromium headless overlays scrollbars
    (no height taken); assert the CSS rule (`scrollbar-width`) as well as the geometry.
  - **An attribute set from a scroll event lags the scroll:** a test that reads it right after a
    click must poll, or read the scroll position itself.
  - **A break-revert that did not apply still runs green or red:** check each revert's diff names
    the file it breaks before trusting its run (two of the look's first reverts changed nothing).

### Previous close — 2026-11-25 (CH-001 parts 0–5 built; not pushed)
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

