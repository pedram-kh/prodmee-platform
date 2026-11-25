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

### Close — 2026-11-25 (CH-001 landed; CI green; `main` next)
- Phase 2 closed; `main` = `origin/main` = `39f085e`. The next phase (Staging or phase 3) waits for
  Pedram.
- **CH-001** (the design system, Mode B) on `chunk/ch-001-design-system` from `39f085e`: parts 0–5,
  Pedram's look (to `0ffe6d5`), then Claude's prompt "CH-001 — Icon hover, final polish and push
  clearance": `df8a474` (icon hover and press), `4d421fd` (Post Soft; one filled primary per page),
  `263b82a` (old red-capitals titles take the H4 title), `85f1681` (the phone's stage bar fades;
  `edgeFade.ts`), `5f5a024` (§11 stage → phase), the docs commit `961e9cc`, then this close. Pushed on Pedram's "go".
- Review: `CH-001-review.md` §10; break-reverts `CH-001-polish-break-reverts.md`. Board 19 of 19 at
  `5f5a024`, both language orders.
- Open threads:
  - Pedram's "go" (2026-11-25): close `788f301` pushed, CI green (https://github.com/pedram-kh/prodmee-platform/actions/runs/45708323457);
    "CH-001: CI green and close" pushed; `main` fast-forwarded to it once CI is green at it.
  - After CH-001 is pushed: CH-002 (TD-074), its own change with a short plan. Not started.
  - Tech debt TD-006, TD-054–TD-056, TD-058, TD-060, TD-062–TD-068, TD-071, TD-072, TD-074,
    TD-075; TD-035 open.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **No e2e spec opens `/_gallery`:** it exists only on the dev server; gallery changes are seen
    there, not in the suite's screenshots.

### Previous close — 2026-11-25 (CH-001 parts 0–5 and Pedram's look built; not pushed)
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
