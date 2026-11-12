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

### Close — 2026-11-12 (P0-03)
- Active phase: 0 — Setup (`ACTIVE-PHASE.md` set to Phase 1 when P0-03 lands)
- HEAD: the P0-03 closing docs commit on `chunk/p0-03-image` (after `b17d4e1`). **Not pushed**;
  `origin/main` is `d44ede5`.
- Done:
  - P0-03 S1–S7: the API boots without dev packages (the P0-02 defect is fixed); database and Redis
    timeouts; `/api/v1/live` (TD-003 closed); the production image and entrypoint; both smoke
    scripts; CI job `image`.
  - CI proven on a deleted scratch branch: RR0 all green, RR1 `image` red (run URLs in
    `P0-03-review.md`).
  - Decision A13: no AWS until the Staging chunk at the end of phase 2.
- Open threads:
  - Claude reviews P0-03, then the chunk branch is pushed and must run green, `main` fast-forwards
    (TD-008), and the closing commit sets `ACTIVE-PHASE.md` to Phase 1.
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

### Previous close — 2026-11-12 (P0-02)
- Active phase: 0 — Setup
- HEAD: `main` = `origin/main` at the `P0-02: CI run recorded` commit (fast-forwarded from
  `chunk/p0-02-ci` after a green run at that commit).
- Done:
  - P0-02 S1–S7: SeaweedFS (TD-002 closed), `engine-strict` with `npm ci`, the Scramble spec,
    the Orval client (TD-001 closed), and `ci.yml` with jobs `api`, `web` and `contract`.
  - CI proven on a deleted scratch branch: RR0 green, RR1 api red, RR2 contract red (run URLs in
    `P0-02-review.md`).
- Open threads:
  - P0-02 closed: walk passed (`P0-02-walk.md`), chunk branch green (https://github.com/pedram-kh/prodmee-platform/actions/runs/43126034480), `main` fast-forwarded
    after green.
  - Pedram: enable SHA-pinned actions (P4). Optionally remove the `prodmee_minio-data` volume.
  - Earlier open questions: `03-DATA-MODEL.md` Q1–Q6, `MIGRATION-PLAN.md` M1–M6, error tracking
    vendor, domain.
- Next: P0-03 — Terraform for staging (TD-003 liveness route, TD-004 health hardening, TD-007 bucket
  CORS).
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - Scramble documents what it can infer. Runtime status codes and loop-built arrays come out wrong;
    `OpenApiTest` checks the shape.
  - Scramble passes servers through `url()`; we set a relative `/api/v1` with a document transformer.
  - Scramble adds a dev-tools route when `APP_DEBUG` is on; it is disabled and `RoutesTest` boots with
    debug on.
  - `openapi-typescript` does not install with TypeScript 6.
  - SeaweedFS reflects any CORS origin unless a bucket rule exists.
  - Concurrency cancels superseded branch runs, so wait for each run before the next push to the same
    branch.

