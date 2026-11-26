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

### Close — 2026-11-27 (CH-002, CH-003 and CH-004 landed; CI green; `main` next)
- Phase 2 closed; `main` = `origin/main` = `1fabe17` (CH-001 landed). The next phase (Staging or
  phase 3) waits for Pedram.
- **CH-002 + CH-003** on `chunk/ch-002-003-signout-showcase` from `1fabe17` (Claude's prompt is the
  cleared plan, `CH-002-003-plan.md`): `6eb4d65` CH-002 (sign out on a 401 only; TD-074 closed),
  `3ebd610` CH-003 (the client showcase as a carousel; Show all as before), `ae0b96d` (plan record;
  change-log history; PROCESS §3 the board's language orders), the docs commit, `cc2d752` (Q1 ruling,
  F1–F3), `c1a126e` (L1–L2), `cf85978` (test fix) and their docs commits, then the close `31a36a4`. Pushed on Pedram's "go".
  CI at `31a36a4` failed in the `api` audit only (five Symfony advisories); **CH-004** `3712dc8`
  (six Symfony packages to 8.1.12, `api/composer.lock` only; `CH-004-review.md`) and its docs
  commit follow.
- Review: `CH-002-003-review.md`; break-reverts `CH-002-003-break-reverts.md`. **Final board 19 of
  19 at `cf85978`** (normal order); the swapped order, end to end only, 59 passed on the build and on
  dev (`CH-002-003-final-gate-board*.txt`). The first final run at `01f277f` failed one swapped test
  (a missing `spanish()` after a page load in the test); the fix is `cf85978`.
- Open threads:
  - Q1 ruled A; F1–F3 in `cc2d752`; Pedram's look L1–L2 in `c1a126e`; Pedram's look done, all ok
    (2026-11-26).
  - Pedram's "go" (2026-11-26): CI green at `657f2a4` (https://github.com/pedram-kh/prodmee-platform/actions/runs/45906987772); "CH-002 + CH-003: CI green and
    close" pushed; `main` fast-forwarded to it once CI is green at it.
  - Tech debt TD-006, TD-054–TD-056, TD-058, TD-060, TD-062–TD-068, TD-071, TD-072, TD-075; TD-035
    open.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **axe measures contrast through opacity and inside aria-hidden:** a faded card's text fails
    AA however it is hidden from assistive technology.
  - **The advisory database moves under a green board:** `composer audit` can fail in CI hours
    after it passed locally; read the advisory list, not the lock file's age.
  - **Every page load in a swapped-order spec picks the language again:** the public pages forget it
    on load (known limit 10).
  - **Measure after a transition ends:** a check run mid-turn reads a half-faded card; wait for
    `document.getAnimations()` to finish.
  - **A pipeline in a subshell reports its last command's status:** read a tool's own result line,
    not a wrapper's `exit=`.

### Previous close — 2026-11-25 (CH-001 landed; CI green; `main` next)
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

