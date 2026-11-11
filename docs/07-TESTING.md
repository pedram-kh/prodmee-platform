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
