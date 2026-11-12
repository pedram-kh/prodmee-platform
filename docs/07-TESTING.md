# 07 — Testing

Status: v1 · 2026-11-11 · Owner: Claude (CTO)

| Layer | Tool | What it covers |
|---|---|---|
| Backend feature tests | Pest, on Postgres | Every endpoint: happy path, validation, policy denials, tenancy isolation |
| Backend unit tests | Pest | Actions, voting rules, deal transitions, money, mappers |
| Architecture tests | Pest arch | Domain boundaries, no data in migrations, only Sicala calls Anthropic, no `withoutGlobalScopes` outside the allowlist |
| Frontend unit | Vitest | Stores, composables, formatters |
| End to end | Playwright | Critical journeys per door, desktop and phone width |
| Import | Pest + fixture snapshot | `legacy:import` against a copy of the old schema with sample data |
| API contract | Pest + `scripts/check-contract.sh` | The committed OpenAPI spec matches the code and documents each route's responses; the committed client matches the spec (CI job `contract`) |
| Storage contract | Pest, against the S3 stand-in (SeaweedFS locally and in CI) | Presigned PUT then GET round trip; bucket CORS allows the web origin and refuses others |
| Production image | `scripts/smoke-image.sh` (CI job `image`) | The image builds without dev packages (build guard); refuses to start on a missing setting or debug in production; `migrate` as an explicit step; `/live` and `/health` answer; a down service gives 503 and is logged without leaking; no version banners; non-root; no `.env`, `docker/` or log files inside |
| Web build | `scripts/smoke-web.sh` (CI job `image`) | `npm run build` succeeds; the page, a hashed asset and the SPA fallback are served |
| Dependency timeouts | Pest (`HealthTimeoutTest`) | A silent database or Redis host is reported failing within the connect timeout |

## Rules

- Tests on Postgres everywhere (`STANDARDS.md` §4.2). Factories create a company and user context by
  default; a helper `actingInCompany($user, $company)` sets the tenant.
- **Tenancy suite:** every company-owned model has a test that a user of company B cannot list, read,
  update or delete company A's rows, through the API and through Sícala tools.
- **Negative cases** for each gate (`STANDARDS.md` §3.4).
- **Break-reverts** for security gates and load-bearing claims, logged verbatim (`STANDARDS.md` §4.1).
- AI: a fake Anthropic client returns scripted tool calls; one opt-in smoke test (`--group=live-ai`)
  hits the real API and is never run in CI by default.
- Mail: rendered for real in tests; only sending is faked.
- Coverage is not a target; every rule in a spec has at least one test that names it.
- **Where tests run (since P0-02):** locally against `docker compose up -d --wait`, and in CI
  (`.github/workflows/ci.yml`, jobs `api`, `web`, `contract`) against service containers on the same
  host ports, so `phpunit.xml` is the only test configuration. A chunk is not done until CI is green
  at the pushed commit (STANDARDS §4.4).
- **S3 stand-in caveat:** SeaweedFS answers CORS for any origin unless a bucket rule exists. CORS
  tests always set a bucket-level rule, so they prove the rule, not the stand-in's default. The real
  bucket's rule is proven on staging (`tech-debt.md` TD-007).
- **Break-reverts for CI gates** are proven with real runs on a scratch branch (red run URLs in the
  chunk's break-reverts file), not only locally.
- **Production shape (since P0-03):** every push builds the production image and runs it against the
  same throwaway services. Anything that only breaks without dev packages, or only inside the
  container (extensions, permissions, settings), fails the `image` job. The P0-02 Scramble config
  defect is the example this job exists for.
