# Tenancy contract

Status: v1 · 2026-11-11 · Owner: Claude (CTO)

## Contract

1. Every company-owned table has `company_id not null` (`03-DATA-MODEL.md`, scope **C**).
2. Company-owned models use `BelongsToCompany`; queries without a current company throw.
3. The current company is set only by the `SetCurrentCompany` middleware from `X-Company`, after
   checking membership, or by a queued job that carries the company id explicitly.
4. `withoutGlobalScopes()` and raw queries on company tables are allowed only in routes and jobs listed
   below, each with a test.
5. Responses for resources outside the user's reach are `404`.

## Cross-tenant allowlist

| # | Route / job | Reads | Why | Test |
|---|---|---|---|---|
| X1 | Writer: list offers on my stories | `offers`, `offer_messages` of any company, where `story.writer = me` | The writer is the other party to the deal | (phase 4) |
| X2 | Writer: list access requests on my stories | `story_access_requests` of any company | Same | (phase 4) |
| X3 | Crew: list open job postings | `job_postings` where `status = open` and `kind = crew` | Postings are published to crew | (phase 7) |
| X4 | Crew: my applications | `applications` where `applicant_user_id = me` | The applicant is the other party | (phase 7) |
| X5 | Co-production partner reads a shared project | `projects` and allowed children where `project_companies` grants the partner | Co-productions | (phase 2) |
| X6 | Public share and showcase pages | Sanitized project fields by token | Public links | (phase 2) |
| X7 | Platform admin console | Companies and users | Operating the platform | (phase 1) |
| X8 | `legacy:import` command | Writes into the import company only | One-time import | (phase 8) |

Add a row before writing any new cross-tenant code.
