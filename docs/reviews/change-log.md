# Change log

One entry per chunk or change (template in `PROCESS.md` §10). Newest first.

---

### P0-01 — Repository skeleton, local stack, empty apps — Landed
- Why: an empty but real platform to build every phase on: local services, an API, a web app, and
  every gate from the first commit
- What:
  - Docker Compose stack: Postgres 16, Redis 7, an S3 stand-in with buckets, Mailpit.
  - Laravel 13 / PHP 8.4 API with Pest on Postgres, Larastan max and Pint.
  - `GET /api/v1/health` reports database, Redis and storage (503 when any check fails).
  - Vue 3 + TypeScript web app with a health page in EN and ES, and ESLint, Prettier, Vitest and
    i18n parity scripts.
  - No tables, no auth, no CI, no infrastructure.
- Touched: `api/`, `web/`, `docker-compose.yml`, `docker/`, `infra/README.md`, `README.md`, `CLAUDE.md`
  §7, `00-MASTER-ARCHITECTURE.md`, `03-DATA-MODEL.md`, `04-API-DESIGN.md`, `MIGRATION-PLAN.md`,
  `tech-debt.md` · Migration: none · Flag: none
- PROD-DATA RISK: NONE — new repository, empty local databases only, no environment exists
- Deploy obligation: none (no environment yet)
- Commits: `20c7189` (feature), `62b6de4` (docs), `P0-01: review fixes` (ports on 127.0.0.1,
  `laravel/pao` removed, TD-004 Redis timeout, review rulings), `P0-01: walk and clearance` ·
  CI: none yet (P0-02)
- Walk: docs/reviews/P0-01-walk.md (W1–W4 passed, 2026-11-11) · Pushed to `main` after Claude's clearance
- Review: docs/reviews/P0-01-review.md

### P0-00 — Foundation documents — Landed (docs only)
- Why: start the new platform with its architecture, data model, phases and process written first
- What: architecture, data model, phases, process, standards, Claude Code instructions, migration plan,
  conventions, API design, security, testing, tenancy contract, personal-data map, registries
- Touched: docs only · Migration: none · Flag: none
- PROD-DATA RISK: NONE — documents only
- Deploy obligation: none
- Commits: `b4c7705`
- Review: Pedram reviews the docs in the Project
