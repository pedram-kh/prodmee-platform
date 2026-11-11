# 04 — API design

Status: v1 · 2026-11-11 · Owner: Claude (CTO)

## Basics

- REST over JSON, prefix `/api/v1`. Resources plural (`/projects/{id}/comments`).
- Auth: `Authorization: Bearer <token>` (Sanctum). Active company: `X-Company: <company uuid>` on every
  company-scoped request; missing or not a member → `403`.
- IDs are UUIDs. Field names in responses are camelCase; request bodies camelCase too.
- Timestamps ISO 8601 UTC. Money as `{ "amountMinor": 150000, "currency": "EUR" }`.
- The OpenAPI spec is generated from the code (Scramble) and the TypeScript client from the spec.
  A CI gate fails if the committed client is out of date.

## Responses

```json
{ "data": { ... } }
{ "data": [ ... ], "meta": { "nextCursor": "…", "total": 1234 } }
```

- Lists use cursor pagination (`?cursor=&limit=`, max 100). Large lists (applicants, stories, crew
  directory) are always paged and filtered server-side.
- Filtering `?filter[stage]=packaging&filter[q]=thriller`; sorting `?sort=-createdAt`.
- Sparse includes where needed: `?include=members,files`.

## Errors

```json
{ "error": { "code": "validation_failed", "message": "Human readable", "fields": { "title": ["Required"] } } }
```

| Status | Code | When |
|---|---|---|
| 400 | `bad_request` | Malformed request |
| 401 | `unauthenticated` | Missing or expired token |
| 403 | `forbidden` | Policy denied, or not a member of the company |
| 404 | `not_found` | Not found **or not visible** (never reveal that a resource exists in another company) |
| 409 | `conflict` | State does not allow it (vote on a closed stage, accept a frozen offer) |
| 422 | `validation_failed` | Field errors |
| 429 | `rate_limited` | Login, AI and upload limits |

## Long-running work

Script breakdowns, imports and bulk emails return `202` with a job resource
(`/api/v1/jobs/{id}`: status, progress, result link). The UI polls or listens (phase 5+).

## Sícala

- `POST /api/v1/sicala/conversations` — start
- `POST /api/v1/sicala/conversations/{id}/messages` — send; response is a Server-Sent Events stream of
  text deltas, tool proposals and tool results
- `POST /api/v1/sicala/tool-runs/{id}/confirm` and `/reject` — for tools that need confirmation

## Public endpoints

No auth, read-only, sanitized: `/api/v1/public/share/{token}`, `/api/v1/public/showcase/{token}`,
`/api/v1/public/showcase/{token}/projects/{id}`, public profiles and public stories when those phases land.

## Health endpoint (exception to the error shape)

`GET /api/v1/health` (P0-01) is public and reports `database`, `redis` and `storage` as `ok` or
`failing`. It answers `200` when every check is ok and `503` when any check is failing, and in both
cases the body keeps the **success envelope**: `{ "data": { "status": "ok|failing", "checks": { … } } }`.
It is a status report, not an error, so the `error` shape above does not apply. The body never
contains exception messages, hosts or credentials. A shallow liveness route for the load balancer is
added separately in P0-03 (`docs/tech-debt.md` TD-003).
