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

### Close — 2026-11-27 (CH-005 landed; CI green; `main` next; the Staging phase started)
- Phase 3 closed (R1). `main` = `origin/main` = `f3396b5` before CH-005. **CH-005** (the staging fixed
  sign-in code, R4, TD-079) on `chunk/ch-005-fixed-code`: `7932ef0` feature, `367efcb` docs, `08ae0cb` R5
  (no local look; L1–L5 move into the staging walk), then this close. Final board 19 of 19 at `08ae0cb`;
  swapped e2e (build) 61 passed. Pushed on Pedram's clearance.
- **Staging** on `chunk/staging-01` (`52ede92`: inventory, plan, R1–R3 in CLAUDE.md and PROCESS v1.7),
  rebased onto `main` after CH-005 lands; S-01 Foundations next (rulings Q1–Q11, R5). Nothing created
  in AWS.
- Open threads:
  - CI red at `52fabe5` (an un-awaited e2e check from CH-001, stale since P3); fixed (`0a38bae`, `6545547`,
    TD-080, TD-081); CI green at `12398d2` (https://github.com/pedram-kh/prodmee-platform/actions/runs/46059027004); "CH-005: CI green and close" pushed; `main`
    fast-forwarded to it once CI is green at it; then staging-01 rebased onto `main`.
  - Tech debt TD-006, TD-054–TD-056, TD-058, TD-060, TD-062–TD-068, TD-071, TD-072, TD-075–TD-079;
    TD-035 open.
- Owed deploy steps: staging's first deploy (S-02).
- Traps learned:
  - **A boot check that takes a secret as an argument prints it**: Laravel's console shows a failed
    call's arguments in the trace. Pass the config, not the value, and mark `#[\SensitiveParameter]`.
  - **The image defaults to APP_ENV=production**: staging must set `APP_ENV=staging`.

### Previous close — 2026-11-27 (P3 Greenlight landed; CI green; `main` next)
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

