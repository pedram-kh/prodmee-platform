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

### Close — 2026-11-12 (P1-01)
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

### Previous close — 2026-11-12 (P0-03)
- Active phase: **1 — Foundation** (phase 0 closed 2026-11-12, `ACTIVE-PHASE.md`)
- HEAD: `main` = `origin/main` at the `P0-03: CI run recorded` commit (fast-forwarded from
  `chunk/p0-03-image` after a green run at that commit).
- Done:
  - P0-03 S1–S7: the API boots without dev packages (the P0-02 defect is fixed); database and Redis
    timeouts; `/api/v1/live` (TD-003 closed); the production image and entrypoint; both smoke
    scripts; CI job `image`.
  - CI proven on a deleted scratch branch: RR0 all green, RR1 `image` red (run URLs in
    `P0-03-review.md`).
  - Decision A13: no AWS until the Staging chunk at the end of phase 2.
- Open threads:
  - P0-03 closed: cleared (no walk ruled), chunk branch green, `main` fast-forwarded after green.
  - Before the Staging chunk: open the AWS account a few weeks ahead; SES approval takes days
    (`services.md`).
  - Earlier open questions: `03-DATA-MODEL.md` Q1–Q6, `MIGRATION-PLAN.md` M1–M6, error tracking
    vendor, domain.
- Next: phase 1 — Foundation (the first chunk is planned by Claude).
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - A config file must never reference a dev-only class: Laravel loads all config at boot. The `image`
    job catches it.
  - The FrankenPHP base declares a `HEALTHCHECK` on Caddy's admin port; ours is `NONE`.
  - Smoke checks that expect a refusal must not block on a container that starts instead.
  - Laravel's Postgres DSN has no `connect_timeout`; use `PDO::ATTR_TIMEOUT`.
  - macOS ships bash 3.2 (no `mapfile`).
