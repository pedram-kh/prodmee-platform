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

### Close — 2026-11-27 (P3 Greenlight landed; CI green; `main` next)
- `main` = `origin/main` = `41afcdb` (CH-002, CH-003, CH-004 landed). **Phase 3, Greenlight**, on
  `chunk/p3-greenlight`: plan `P3-plan.md` cleared 2026-11-27 (P1–P12, C1–C6); `a4ed2d1` A1, `0a241ad`
  A2, `5c19c14` A3–A6, `fa5b0b9` B1–B2, `85295be` A7–A8 and B3, the docs commit, `4651ac2` (walk fixes),
  `2e13ddf` and `bda43e0` (docs), then this close. Pushed on Pedram's "go".
- Review `P3-review.md`; break-reverts `P3-break-reverts.md` (20, all caught); board 19 of 19 at
  `85295be`, swapped e2e on the build 61 passed (PROCESS v1.6); walk `P3-walk.md`.
- Open threads:
  - Walk done; fixes F1–F7 and per-person quadrant scores (D1–D7) in `4651ac2` (review "Pedram's
    walk"). Pedram's look done, all ok (2026-11-27). Final board 19 of 19 at `2e13ddf`; swapped e2e (build) 61
    passed. Pedram's "go" (2026-11-27): CI green at `53df3f4` (https://github.com/pedram-kh/prodmee-platform/actions/runs/45974219571); "P3: CI green and close"
    pushed; `main` fast-forwarded to it once CI is green at it.
  - Tech debt TD-006, TD-054–TD-056, TD-058, TD-060, TD-062–TD-068, TD-071, TD-072, TD-075–TD-078;
    TD-035 open.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **Scramble names path parameters by the controller's scalar arguments**: a route parameter bound
    to a non-model object comes out under the wrong names; resolve it in the controller.
  - **A new document collection is an upload target too**: check the audience on upload, not only
    on read.
  - **jsonb reorders object keys**: compare maps with `toEqual`; show fields in config order.

### Previous close — 2026-11-27 (CH-002, CH-003 and CH-004 landed; CI green; `main` next)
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

