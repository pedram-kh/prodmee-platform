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

### Close — 2026-11-30 (CH-007 Pedram's feedback round; TD-010, TD-013 closed; CH-008 planned)
- `main` = `origin/main` = `2a1d1df` before CH-007. **CH-007** on `chunk/ch-007-feedback`: `a0ab4a4`
  (F1–F9, TD-013's parity check), `6de5199` (e2e fixes), `1860a82` (spec and client), `211cf5d` (F6 on
  phones: the Greenlight button in the header card), then the docs commit and the close. Board 19 of 19
  at `211cf5d`; break-reverts BR1–BR7. LOOK (ruled): Pedram looks on staging, no local walk; push, CI,
  `main` and the deploy without waiting for a look. Deploy entry in `deploy-log.md`.
- New: the flag `sicala.show_costs` (company, off; set only by a platform admin); `PersonName`, the
  one shown name; `POST /projects/{p}/restore` takes a stage; `GET /projects?withTotal=true`;
  `scripts/check-csp-parity.sh` in `deploy-staging`.
- Open threads:
  - Pedram's look on staging: the CH-007 walk list in `CH-007-review.md`, then the staging walk
    (`STAGING-walk.md`).
  - **CH-008 groups**: `CH-008-plan.md` on `chunk/ch-008-groups`, plan only; waits for clearance.
  - TD-087 (the console cannot set a company's Sícala cap; proposal only, not built unasked), TD-088
    (a past month's usage percent is this month's).
  - TD-010 and TD-013 closed (`tech-debt-closed.md`). Deferred by R7 until before production: TD-084,
    TD-085, TD-086. Waiting (Q7): TD-019, 023, 028, 060, 063, 064. TD-035 open.
- The first CH-007 deploy (run 46370338644) failed its signed-in smoke check after a rename on
  staging; ruling B (`038e65d`) fixed the check and the seed; deployed again (`deploy-log.md`).
- Owed deploy steps: none once the CH-007 deploy is recorded DEPLOYED.
- Traps learned:
  - **The local Docker services can stop under a running board** (all four exited 0 mid-e2e, not by
    this session). Every failure was a refused connection to 5440. Read `docker compose ps -a` before
    reading the failures as code.
  - **No gate measures what a squeezed element still shows.** A fifth phone tool cut the page title to
    one letter with every gate green. Look at the phone screenshots of every header that changed.
  - **A changed request parameter needs `composer openapi` and `npm run api:generate`**, or four gates
    fail together (API `OpenApiTest`, contract, e2e, web smoke).
  - **A check or a seed must not find its data by a name a user can change** (ruling B): "Lumen
    Pictures" renamed in the app failed the deploy's signed-in smoke check. Find by owner, id or email.
  - **Docker Desktop can quit under a running board** (twice on 2026-11-30): `docker info` first.

### Previous close — 2026-11-29 (Staging S-01 to S-03 and CH-006 on `main` and deployed; the walk open)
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

