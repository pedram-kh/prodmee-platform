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

### Close — 2026-11-12 (P0-02)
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

### Previous close — 2026-11-11 (P0-01)
- Active phase: 0 — Setup
- HEAD: `P0-01: walk and clearance` on `main`, pushed; `main` = `origin/main`
  (feature `20c7189`, docs `62b6de4`, review fixes `0ca173d`).
- Done:
  - P0-00 foundation docs (`b4c7705`).
  - P0-01 inventory and plan (`4eb2b00`), then the build: local stack, empty API with
    `/api/v1/health`, empty web app with an EN/ES health page, all local gates green. Break-reverts
    BR1–BR7 logged.
- Open threads:
  - P0-01 closed: accepted with fixes, walk W1–W4 passed (`P0-01-walk.md`), pushed after Claude's
    clearance. No CI run exists yet (P0-02).
  - P0-02 first sub-step: switch the S3 stand-in to SeaweedFS after testing it (TD-002).
  - Earlier open questions: `03-DATA-MODEL.md` §15 (now Q1–Q6) and `MIGRATION-PLAN.md` §8 (now
    M1–M6), error tracking vendor, domain.
- Next: P0-02 — CI on GitHub Actions (backend tests on Postgres, Larastan, Pint, web gates, i18n
  parity, and the generated API client with its up-to-date gate).
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - Laravel 13's skeleton ships `CLAUDE.md`/`AGENTS.md` with agent instructions (Boost). Removed;
    do not follow.
  - `laravel/pao` (a Laravel 13 skeleton default) turns tool output into JSON for agents. Removed in
    the P0-01 review fixes. Pint's own PHAR still prints one JSON line; that is expected.
  - `docker compose up -d --wait` exits 1 because of the one-shot `minio-init`. Use `up -d`, or plan
    around it in CI.
  - The official MinIO images are gone (TD-002).
  - Break-reverts: mutate the code path the test actually takes. BR1's first mutation sat after the
    line that throws.
