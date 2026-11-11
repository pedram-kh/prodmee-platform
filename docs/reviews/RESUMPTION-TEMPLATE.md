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

### Close — 2026-11-11 (P0-01)
- Active phase: 0 — Setup
- HEAD: the P0-01 docs commit on `chunk/p0-01-repo-skeleton`, feature commit `20c7189`.
  **Not pushed**; `origin/main` is at `4eb2b00`.
- Done:
  - P0-00 foundation docs (`b4c7705`).
  - P0-01 inventory and plan (`4eb2b00`), then the build: local stack, empty API with
    `/api/v1/health`, empty web app with an EN/ES health page, all local gates green. Break-reverts
    BR1–BR7 logged.
- Open threads:
  - Claude reviews `P0-01-review.md`. Decisions asked there: the empty test environment fixture,
    the web dependency differences, and the maintained S3 stand-in (TD-002).
  - Push of the branch after clearance.
  - Earlier open questions: `03-DATA-MODEL.md` §15 (now Q1–Q6) and `MIGRATION-PLAN.md` §8 (now
    M1–M6), error tracking vendor, domain.
- Next: P0-02 — CI on GitHub Actions (backend tests on Postgres, Larastan, Pint, web gates, i18n
  parity, and the generated API client with its up-to-date gate).
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - Laravel 13's skeleton ships `CLAUDE.md`/`AGENTS.md` with agent instructions (Boost). Removed;
    do not follow.
  - `laravel/pao` turns tool output into JSON when an agent runs it. Use `PAO_DISABLE=1` for
    readable logs (Pint ignores it).
  - `docker compose up -d --wait` exits 1 because of the one-shot `minio-init`. Use `up -d`, or plan
    around it in CI.
  - The official MinIO images are gone (TD-002).
  - Break-reverts: mutate the code path the test actually takes. BR1's first mutation sat after the
    line that throws.

### Previous close — 2026-11-11 (P0-00)
- Active phase: 0 — Setup
- HEAD: no repository yet
- Done: foundation documents written and uploaded to the Project
- Open threads: Pedram reviews the docs; open questions in `03-DATA-MODEL.md` §15 and
  `MIGRATION-PLAN.md` §8 (defaults apply if not ruled); error tracking vendor; domain
- Next: P0-01 — create the repository and local stack (first Claude Code session)
- Owed deploy steps: none
- Traps learned: none yet

