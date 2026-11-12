# Resumption history

Older closes moved out of `RESUMPTION-TEMPLATE.md` Part 2 (PROCESS.md §9). Newest first. Not uploaded
to the Project.

### Close — 2026-11-11 (P0-01)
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

### Close — 2026-11-11 (P0-00)
- Active phase: 0 — Setup
- HEAD: no repository yet
- Done: foundation documents written and uploaded to the Project
- Open threads: Pedram reviews the docs; open questions in `03-DATA-MODEL.md` §15 and
  `MIGRATION-PLAN.md` §8 (defaults apply if not ruled); error tracking vendor; domain
- Next: P0-01 — create the repository and local stack (first Claude Code session)
- Owed deploy steps: none
- Traps learned: none yet

