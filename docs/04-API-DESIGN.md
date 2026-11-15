# 04 — API design

Status: v1.2 · 2026-11-15 (P2-01: projects) · v1.1 2026-11-14 (P1-07) · Owner: Claude (CTO)

## Basics

- REST over JSON, prefix `/api/v1`. Resources plural (`/projects/{id}/comments`).
- Auth: `Authorization: Bearer <token>` (Sanctum). Active company: `X-Company: <company uuid>` on every
  company-scoped request; missing or not a member → `403`.
- IDs are UUIDs. Field names in responses are camelCase; request bodies camelCase too.
- Timestamps ISO 8601 UTC. Money as `{ "amountMinor": 150000, "currency": "EUR" }`.
- The OpenAPI spec is generated from the code (Scramble) and the TypeScript client from the spec.
  A CI gate fails if the committed client is out of date. Details under "Contract" below.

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

As built (P1-06). Company conversations live under `/company/sicala` (with `X-Company`, inside the
company), personal ones under `/me/sicala`; both have the same routes:
- `GET /sicala`: status (on, configured, model, this month's budget);
- `GET` and `POST /sicala/conversations`; `GET`, `PATCH` (rename) and `DELETE /sicala/conversations/{id}`;
- `POST /sicala/conversations/{id}/messages` `{text, screen?}`: a `text/event-stream` of
  `message.start`, `text.delta`, `tool.status`, `tool.proposal`, `conversation.title`, `error`
  and `message.end` events, with `: ping` keep-alives. The exact fields of every event are the
  shared contract `contracts/sicala-stream-events.json`, checked on both sides (P1-06 review F2,
  TD-043);
- `POST /sicala/tool-runs/{id}/confirm` and `/reject`: the same stream, starting with
  `tool.result`. Confirm reads nothing from the request (C1);
- `GET /sicala/usage?month=YYYY-MM`: totals, by person, by feature and by model, with the cap;
- `GET /sicala/usage/calls?month=&cursor=&limit=`: the month's calls, newest first, cursor-paged;
- company only: `GET`, `PUT` and `DELETE /company/sicala/key` (owners set and remove; owners and
  admins see `set` and `last4`).

The model, budget and on/off switch are company settings on `PATCH /company` (`aiModel`,
`aiMonthlyCapUsd`, `sicalaEnabled`). A refused send answers before any stream starts:
`403 sicala_disabled`, `409 sicala_busy`, `422 sicala_cap_reached`, `429 rate_limited`,
`503 sicala_not_configured`.

## Projects (as built in P2-01)

With `X-Company`, inside the company (the `company` middleware). A project you cannot see, of another
company, or an unknown id: `404`. An archived project is readable; changing it: `409 project_archived`.

- `GET /slate/meta`: the built-in codes (stages, formats, genres, budget tiers, origins, the
  checklist by phase) and the limits. The same JSON is `contracts/slate-meta.json`, checked from both
  sides.
- `GET /projects?filter[q|stage|format|genre|origin|budgetTier|archived]=&sort=&cursor=&limit=`;
  `POST /projects`; `GET` and `PATCH /projects/{id}` (never the stage); `POST
  /projects/{id}/archive` and `/restore` (owners and admins).
- `POST /projects/{id}/stage {from, to}`: `409 stage_conflict` when the project is no longer at
  `from` (read the project for where it is); the same move twice is `200`.
- `PUT /projects/{id}/checklist/{itemKey} {done}`; `GET` and `POST /projects/{id}/comments`,
  `DELETE /projects/{id}/comments/{commentId}`; `POST /projects/{id}/links`, `DELETE
  /projects/{id}/links/{linkId}`.
- `format` and `genre` are `{code}` or `{optionId}` in requests, and `{code, optionId, name, hidden}`
  in responses (C7).
- A company's own formats and genres: `GET /slate/options`; `POST /slate/options/{formats|genres}`,
  `PATCH` and `DELETE /slate/options/{kind}/{id}` (owners and admins; `409 option_in_use`).

## Public endpoints

No auth, read-only, sanitized: `/api/v1/public/share/{token}`, `/api/v1/public/showcase/{token}`,
`/api/v1/public/showcase/{token}/projects/{id}`, public profiles and public stories when those phases land.

## Health endpoint (exception to the error shape)

`GET /api/v1/health` (P0-01) is public and reports `database`, `redis` and `storage` as `ok` or
`failing`. It answers `200` when every check is ok and `503` when any check is failing, and in both
cases the body keeps the **success envelope**: `{ "data": { "status": "ok|failing", "checks": { … } } }`.
It is a status report, not an error, so the `error` shape above does not apply. The body never
contains exception messages, hosts or credentials. The load balancer uses the separate liveness route
below.

## Contract (since P0-02)

- **Spec:** `api/openapi/openapi.json`, generated by Scramble with `cd api && composer openapi`, and
  committed. The server is the relative `/api/v1`, so the file is identical on every machine.
  Scramble's documentation routes are not registered; the committed file is the documentation.
- **Client:** `web/src/api/generated/prodmee.ts`, generated by Orval (fetch client) with
  `cd web && npm run api:generate`, and committed. It is never edited by hand and is excluded from
  ESLint (Prettier formats it). The web app calls the API only through it (STANDARDS §5.3).
- **Write code Scramble can read.** Scramble infers responses from the code. Status codes chosen at
  runtime and arrays built in loops are documented wrongly (a `200` typed as `string` was the P0-01
  health route). Return each status from its own `return`, build response arrays with literal keys
  or API resources, and give array shapes a docblock. `tests/Feature/OpenApiTest.php` asserts the
  documented shape of each route, not only that the file is current.
- **Checks:** `api/tests/Feature/OpenApiTest.php` fails if the committed spec differs from the code.
  `scripts/check-contract.sh` (CI job `contract`) regenerates the spec and the client and fails on any
  difference. After an API change, run `scripts/check-contract.sh` locally and commit both files.

## Liveness endpoint (since P0-03)

`GET /api/v1/live` returns `200 {"data":{"status":"ok"}}` and touches no database, Redis or storage.
It only shows that the API process is up, for the load balancer (configured in the Staging phase).
Readiness of the dependencies is `/api/v1/health` (above). Keeping them separate means a short Redis
or storage outage doesn't drain every API task. Both are public and in the spec.

## Authentication endpoints (since P1-01)

| Method and path | Auth | Body | Success | Errors |
|---|---|---|---|---|
| `POST /api/v1/auth/login-code` | public | `{ "email" }` | `202 {"data":{"status":"accepted"}}`, identical for every email | `422 validation_failed`, `429 rate_limited` |
| `POST /api/v1/auth/login` | public | `{ "email", "code" }` | `200 {"data":{"token","tokenType":"Bearer","expiresAt","user"}}` | `422 validation_failed` or `invalid_code` (one answer for every reason), `429` |
| `POST /api/v1/auth/logout` | bearer | — | `204`: revokes the token used | `401` |
| `GET /api/v1/me` | bearer | — | `200 {"data": user}` | `401` |
| `PATCH /api/v1/me` | bearer | `{ "name"?, "locale"? }` (en, es) | `200 {"data": user}` | `401`, `422` |

- User: `{ id, email, name, locale, platformRole }`.
- Tokens: `<uuid>|prodmee_<secret>`, valid 30 days from sign-in, sent as
  `Authorization: Bearer …`.
- Limits: `login-code` 6 per minute per IP and 3 per 10 minutes per email; `login` 10 per minute per
  IP.
- Every route needs a token except the public allowlist in `api/tests/Feature/PublicRoutesTest.php`.

## Errors as built (since P1-01)

The envelope above is rendered for every `api/*` error by `App\Support\Api\ErrorRenderer`:
`400 bad_request`, `401 unauthenticated`, `403 forbidden`, `404 not_found`,
`405 method_not_allowed`, `422 validation_failed` (with `fields`), `429 rate_limited` (with
`Retry-After`), `500 server_error` (never with details).

- **Domain errors:** subclasses of `App\Support\Api\ApiError` with `CODE`, `STATUS` and
  `DESCRIPTION`, for example `InvalidLoginCode` → `422 invalid_code`.
- **In the spec:** a controller action declares them with `#[ApiErrors(...)]`. When a domain error
  shares a status with another error, the spec merges the codes into one response.
- **Messages** follow `Accept-Language` (en, es; default en), and since P1-03 so do the `fields`
  texts (`lang/{en,es}/validation.php`, with field names; TD-018 closed).

## Companies and invitations (since P1-02)

Every route below needs the bearer token. **C** marks routes behind the `company` middleware: they
also need `X-Company: <company uuid>`, documented in the spec as the `company` apiKey security
scheme (so the generated client adds no argument; `web/src/api/http.ts` sends the header).

| Method and path | C | Body | Success | Errors |
|---|---|---|---|---|
| `GET /me/companies` | | — | `200 {data:[{id,name,role}]}` (active memberships, active companies, by name) | `401` |
| `GET /company` | C | — | `200 {data:{id,name,defaultLocale,defaultCurrency,myRole}}` | `403` |
| `PATCH /company` | C | `{name?, defaultLocale?, defaultCurrency?}` | `200` as above | `403`, `422` |
| `GET /company/members` | C | `?cursor&limit` | `200 {data:[member], meta:{nextCursor}}`, by join date | `403` (externals) |
| `PATCH /company/members/{member}` | C | `{role}` | `200 {data: member}` | `403`, `404`, `409 last_owner`, `422` |
| `POST /company/members/{member}/disable` · `/enable` | C | — | `200 {data: member}` | `403`, `404`, `409 last_owner` |
| `GET /company/invitations` | C | `?cursor&limit` | `200 {data:[invitation], meta}`, live ones, expired flagged | `403` |
| `POST /company/invitations` | C | `{email, name, role}` | `201 {data: invitation}`, identical whether or not the email has an account | `403`, `409 already_member \| member_disabled \| invitation_pending`, `422`, `429` |
| `POST /company/invitations/{invitation}/resend` | C | — | `200`: new link, 14 more days, the resender becomes the inviter | `403`, `404`, `409 invitation_closed`, `429` |
| `POST /company/invitations/{invitation}/revoke` | C | — | `200` | `403`, `404`, `409 invitation_closed` |
| `POST /invitations/lookup` | | `{token}` | `200 {data:{company:{id,name}, role, invitedBy:{name}, expiresAt}}` | `403 invitation_email_mismatch`, `404 invitation_not_found` |
| `POST /invitations/accept` | | `{token}` | `200 {data:{company:{id,name}, role}}` | `403`, `404`, `409 member_disabled` |

- `member`: `{id (membership id), user:{id,name,email}, role, status, jobTitle}`.
- `invitation`: `{id, email, role, invitedBy:{id,name}|null, expiresAt, expired, lastSentAt,
  sendCount, inviterAllowed}`. `inviterAllowed` is false when the inviter may no longer grant the
  role (ruling C1); such a link answers `invitation_not_found` until someone allowed re-sends it.
- **`403 company_access_denied`**: one body for a missing, malformed, unknown, not-a-member,
  disabled-membership or suspended-company `X-Company`. A plain `403 forbidden` is a policy denial.
  The web app clears its stored company only on `company_access_denied`.
- **`404`** for another company's member or invitation id: rows outside the current company do not
  exist for the request (tenancy contract 5).
- **`invitation_not_found`** is one answer for unknown, malformed, expired, accepted or revoked
  tokens, a suspended company and an inviter no longer allowed; the reason is logged.
- The token travels in request bodies only, never in an API URL.
- **Limits:** 30 invitation sends (creates plus resends) per company per hour; one resend per
  invitation per 10 minutes. `429 rate_limited` with `Retry-After` (`App\Support\Api\RateLimited`).
- **Errors as built:** a domain error may set response headers (`ApiError::headers()`); every code
  of one status is merged into one documented response (`DomainErrorsExtension`).

## Platform admin console and account security (since P1-07)

- **The console** is `/api/v1/admin/*`. Every route needs a token; for anyone but an active
  platform admin it answers `404` (the area does not exist). Every route but the four
  second-factor routes needs this token to have passed the second factor in the last 12 hours
  (`403 second_factor_required`); sensitive ones need it in the last 15 minutes
  (`403 second_factor_stale`): create, suspend, reactivate, disable, enable, a flag switch.
- **Second factor:** `GET /admin/second-factor` (enrolled, enrolment open, verified until, locked
  until), `POST …/enrol` (the secret and the `otpauth://` URI, once, while enrolment is open),
  `POST …/confirm {code}` (the ten recovery codes, once), `POST …/verify {code | recoveryCode}`.
  Errors: `enrolment_closed`, `second_factor_enrolled`, `second_factor_invalid` (422),
  `second_factor_locked` (429 with `Retry-After`). Six attempts a minute per person besides the
  lockout.
- **Companies:** `GET /admin/companies?query=&cursor=&limit=`, `GET /admin/companies/{id}` (owners,
  members, this month's usage by model, flags), `POST /admin/companies {name, ownerEmail,
  ownerName?, locale?}` (201), `POST /admin/companies/{id}/suspend` and `/reactivate`.
- **Users:** `GET /admin/users?query=&cursor=&limit=`, `GET /admin/users/{id}` (memberships, owned
  first), `POST /admin/users/{id}/disable` (`409 cannot_disable_self`, `last_platform_admin`,
  `last_owner`) and `/enable`.
- **Usage, flags, activity:** `GET /admin/usage?month=`, `GET /admin/flags`,
  `PUT /admin/flags/{flag} {value, companyId?}` (answers the value before and the value read back),
  `GET /admin/activity?event=&cursor=`.
- **Devices:** `GET /me/devices`, `DELETE /me/devices/{id}` (204; another person's device is 404),
  `POST /me/devices/sign-out-others`. `GET /me/sign-ins` rows carry `deviceLabel`, `countryCode`
  and `signedIn` (null for rows that are not a sign-in with a known token).
- **Leaving:** `POST /company/leave` (a company route; 204; `409 last_owner`). The web may name the
  company in `X-Company` for a request; then a `403 company_access_denied` does not clear the
  active company.

