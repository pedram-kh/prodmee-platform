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

### Close — 2026-11-29 (Staging S-01 to S-03 and CH-006 on `main` and deployed; the walk open)
- `main` = `origin/main` = `494c107` before the docs catch-up. Staging (eu-west-1,
  https://dzcir7kfa8py8.cloudfront.net) runs `d55cd7a`; every deploy is in `docs/runbooks/deploy-log.md`.
  - **S-01** Foundations: `6ae09c3`, `583d7dc`, `2d075a2` (the "go" changes, Q12 = A), the close
    `100ca5a`/`07db66b`; applied `4be021f` (bootstrap 6, staging 85; plan "No changes").
  - **S-02** the first deploy: `9383baf` (seed, smoke-auth, `incoming/`), `cd4c1e6` (applied before
    `main` moved, a recorded deviation), `ad35c84` (W1), `312ba96` (the OIDC subject), `9bb6e0a`
    (`app:check-key`), close `01630b4`. First successful deploy: run 46144944698.
  - **S-03** (reduced, R7): `bd2a897` (TD-045, TD-046, `--no-expiry`), `d59e909` (`staging:measure`),
    close `aa05071`, record `597305d`. TD-016 closed (0.10 token writes a call); one platform admin
    (R8c), enrolment open with no expiry, not signed in.
  - **CH-006** (TD-037): `0ced764`, close `d55cd7a`, record `494c107`. A long reply on staging ran 49.9 s
    and ended cleanly (it was cut at 30.1 s before); TD-037 closed.
- Open threads:
  - Pedram's staging walk (`STAGING-walk.md`, W1–W10; W8 now includes a long question). Then the phase closes.
  - Deferred by R7 until before production: TD-084 (the deployer's permissions), TD-085 (the restore
    rehearsal, the phase's exit), TD-086 (the alarms).
  - Closed 2026-11-29 with their proofs: TD-004, 007, 009, 027 (`tech-debt-closed.md`). Still open with
    the missing step named: TD-010 (the staging proof of the caller's address; the app logs none) and
    TD-013 (remove the CSP meta tag; a code change). TD-007's real browser upload is the walk's W7.
  - Waiting (Q7): TD-019, 023, 028, 060, 063, 064.
  - Tech debt otherwise as before; TD-079 (the fixed code), TD-080, TD-081, TD-082 (now also the base
    image bumps, from TD-009), TD-083 open; TD-035 open.
- Owed deploy steps: none. Staging is at `d55cd7a`, and the commits after it are docs only.
- Traps learned:
  - **GitHub's OIDC subject is the immutable form** (`repo:<owner>@<id>/<repo>@<id>:…`), not
    `repo:owner/repo:…`. Confirm the trust against a failed run's token `sub` before changing it.
  - **APP_KEY must be in the form Laravel accepts** (`base64:` plus 32 bytes). A wrong one passes
    every boot and health check and fails only at the first encrypt (`Unsupported cipher`).
    `app:check-key` runs in the deploy before the services move.
  - **PHP's `max_execution_time` (30 s) applies to web requests, not to the CLI.** Tests and
    `artisan serve` never hit it. A stream needs its own `set_time_limit`, and the image smoke test
    (5e) streams for longer than 30 s.
  - **An un-awaited Playwright `expect.poll` passes silently.** Lint now catches un-awaited promises
    in tests (CH-005).
  - **zsh reads `$SHA:r` as a modifier** (it strips the text after the last dot): write
    `"${SHA}:refs/heads/main"` when pushing a commit to main.

### Previous close — 2026-11-27 (CH-005 landed; CI green; `main` next; the Staging phase started)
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

