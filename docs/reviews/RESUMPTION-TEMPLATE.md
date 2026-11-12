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

### Close — 2026-11-12 (P1-02)
- Active phase: 1 — Foundation (chunks P1-01 to P1-07 in `PHASES.md`)
- HEAD: `P1-02: walk and clearance` on `chunk/p1-02-companies`, cleared for push; `main`
  fast-forwards to the chunk tip after a green CI run at that exact commit (TD-008).
- Done:
  - P1-02 S1–S8: companies, memberships and roles, invitations (C1 inviter re-check, C2
    no-referrer), switcher, members and accept pages, `company:create`, `WEB_URL`.
  - Fail-closed tenancy (`App\Support\Tenancy`) with tenancy.md setters S1–S4 and rows X9–X11
    enforced by arch tests.
  - Break-reverts BR1–BR27. End-to-end runs EN/ES on desktop and phone (three browser profiles).
  - Claude's review F1 fixed: `CompanyBuilder` guards every write path of a company-owned model.
- Open threads:
  - Claude's review (F1 fixed in `9234ca3`); Pedram's walk passed W1–W6 (`P1-02-walk.md`); push
    cleared 2026-11-12. Chunk-branch CI green at `f3b92e3`: https://github.com/pedram-kh/prodmee-platform/actions/runs/43281801411.
  - **C4:** the two-connection lock test (`tests/Feature/Concurrency/OwnerLockTest.php`) passed on
    GitHub (1.39 s). If it ever turns flaky, stop and report; never loosen it.
  - Tech debt TD-011 (widened) and TD-019 to TD-022 (RLS, `mail.outbound`, `user:disable` and the
    last owner, leaving a company); TD-012 to TD-018 from P1-01.
  - Earlier open questions: data model Q1–Q6, migration M1–M6, error tracking, domain.
- Next: P1-03 — app shell and design system.
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - Run Larastan as `composer analyse`; without `--memory-limit` it can die silently.
  - `php artisan serve` passes only allowlisted environment variables, so the server reads
    `api/.env`.
  - Scramble's export crashes without a reachable database; its warnings break `--stdout` JSON
    (annotate resources whose resource is not a model with `@property-read`).
  - Limits and single-use rules are enforced inside SQL and tested by changing the database under the
    code (P1-01 F1); a guard across rows needs a lock, proven with a second connection.
  - Within one test the auth guard keeps the first request's user: `signedInHeaders()` forgets it.
  - Pest helper functions belong in `tests/Helpers.php`; a helper defined in another test file makes
    a test pass only by load order. Run each test file alone before trusting it.
  - The contract check compares with the git index: stage regenerated files (all of `api/openapi`).
  - In zsh an unquoted `$var` is not word-split.
  - A model hook is not a wall — check every write path, not only save() (review F1: bulk inserts,
    builder updates and quiet saves skipped `BelongsToCompany`'s hooks).

### Previous close — 2026-11-12 (P1-01)
- Active phase: 1 — Foundation (chunks P1-01 to P1-07 in `PHASES.md`)
- HEAD: `P1-01: walk and clearance` on `chunk/p1-01-login`, cleared for push; `main` fast-forwards
  to the chunk tip after a green CI run at that exact commit (TD-008).
- Done:
  - P1-01: accounts, email-code sign-in, tokens, `me`, `user:create` and `user:disable`; the error
    envelope; CORS; the public-route allowlist; domain boundaries; the PII coverage test.
  - Web login, guard and home, with the CSP in the build.
  - Break-reverts BR1–BR19 (BR19: review fix F1). End-to-end runs EN/ES on desktop and phone against
    the production build.
  - Claude's review (F1 fixed in `9fec72a`); Pedram's walk passed W1–W5 (`P1-01-walk.md`); push
    cleared 2026-11-12. Chunk-branch CI green at `743d3d3`: https://github.com/pedram-kh/prodmee-platform/actions/runs/43195178948.
- Open threads:
  - Tech debt TD-011 to TD-018 (login events, token storage, CSP header, code-burning, device list,
    `last_used_at`, verify timing, field messages).
  - Earlier open questions: data model Q1–Q6, migration M1–M6, error tracking, domain (M4 also
    drives TD-012).
- Next: P1-02 — companies, roles, invitations, switcher, tenancy.
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - Run Larastan as `composer analyse`; without `--memory-limit` it can die silently.
  - `php artisan serve` passes only allowlisted environment variables, so the server reads
    `api/.env`.
  - Scramble's export crashes without a reachable database.
  - OpenAPI has one response per status; merge domain errors with `#[ApiErrors]`.
  - Node 26's global `localStorage` shadows jsdom's (see `src/test/setup.ts`).
  - Quote Pest `--filter` values in scripts, or the runner errors instead of failing.
  - Limits and single-use rules must be enforced inside the SQL statement, and tested by changing the
    database under the code (review F1: the attempt limit read a stale count).
