# Tech debt — closed

Closed entries keep their full text with a dated closing note. Newest first.

### TD-025 — Company switcher shows "—" instead of a "Choose a company" prompt
- Where: `web/src/shared/company/CompanySwitcher.vue` (and the home page's company card)
- What we accepted: 2026-11-13, P1-03 walk. With several companies and none chosen yet, the
  switcher's empty option reads "—" and home shows no company card until one is picked (P1-02
  behaviour, unchanged in P1-03).
- Risk: a user with several companies may not see that they must choose one first.
- Mitigation today: the switcher is the first control in the sidebar and lists every company with
  its role.
- Triggered by: P1-04.
- Resolution: a translated "Choose a company" placeholder in the switcher and a matching prompt on
  home, with Vitest and e2e coverage.
- Owner: Claude Code
- Status: **closed 2026-11-13 (P1-04)**
- Closing note (2026-11-13, P1-04 S4, D9): with several companies and none chosen, the switcher's
  placeholder reads "Choose a company" / "Elige una empresa", and home shows a prompt to choose one.
  `AppShell.spec.ts` ("with several companies and none chosen, the switcher asks to choose one")
  and the e2e `switch company` test check both, in EN and ES.

### TD-018 — API validation `fields` messages are English for every locale
- Where: `api/lang/` (only `errors.php` and `auth.php` are translated)
- What we accepted: 2026-11-12, P1-01. Error codes and `message` follow `Accept-Language` (en, es).
  The per-field texts in `fields` come from Laravel's English validation messages.
- Risk: Spanish users would see English field messages if the web app ever showed them. Today it
  shows its own translated messages, chosen by error code.
- Mitigation today: the web app never displays `fields` text.
- Triggered by: the first screen that shows `fields` text, or P1-03 (design system forms).
- Resolution: add `lang/es/validation.php` for the rules in use (`TranslationsTest` checks parity).
- Owner: Claude Code
- Status: **closed 2026-11-12 (P1-03)**
- Closing note (2026-11-12, P1-03 S5): `api/lang/en/validation.php` and `api/lang/es/validation.php`
  hold the messages for every rule our form requests use, plus a name for every field. Laravel
  merges them over its own English file. `ValidationMessagesTest`: `fields` follow `Accept-Language`
  in EN and ES (login code, `PATCH /me`, an invitation), and every rule and field used by a form
  request has both languages. Break-reverts BR12 (a Spanish key removed) and BR13 (the locale
  middleware removed) fail them.

### TD-005 — CORS allows every origin
- Where: Laravel's default CORS handling for `api/*` (`Access-Control-Allow-Origin: *`)
- What we accepted: 2026-11-11, P0-01. The only route is a public status report, and the web app
  reaches the API through the Vite proxy.
- Risk: none today. Not acceptable once authenticated routes exist.
- Mitigation today: no authenticated routes. Bearer tokens (phase 1) are not sent automatically by
  browsers.
- Triggered by: phase 1, before the first authenticated route.
- Resolution: publish `config/cors.php` with an allow-list per environment, and add a test.
- Owner: Claude Code
- Status: **closed 2026-11-12 (P1-01)**
- Closing note (2026-11-12, P1-01 S1): `api/config/cors.php` allows only the origins in
  `CORS_ALLOWED_ORIGINS` (default `http://localhost:5180`), on `api/*`, without credentials (bearer
  tokens). `CorsTest`: the web origin is allowed, another origin is refused. Break-revert BR13:
  `allowed_origins = ['*']` fails the test.

### TD-003 — Shallow liveness route for the load balancer
- Where: `api/routes/api.php`, P0-03 Terraform (ALB target group)
- What we accepted: 2026-11-11, P0-01, condition C3. `/api/v1/health` checks Redis and storage and
  answers 503 when either fails. If the load balancer used it, a Redis or storage blip would drain
  every API task.
- Risk: none while there is no environment. High if P0-03 points the ALB at `/api/v1/health`.
- Mitigation today: no load balancer exists.
- Triggered by: P0-03.
- Resolution: add a liveness route that only proves the PHP process answers (for example by re-enabling
  Laravel's `/up`, which P0-01 removed from the skeleton, or a `/api/v1/live`). Point the ALB at it and
  keep `/api/v1/health` for monitoring.
- Owner: Claude Code (P0-03)
- Status: **closed 2026-11-12 (P0-03)**
- Closing note (2026-11-12, P0-03 S3): `GET /api/v1/live` returns `200 {"data":{"status":"ok"}}`
  and touches no dependency (`LiveTest`: still 200 with database, Redis and storage all broken;
  break-revert BR6). The image smoke test checks it stays 200 with Redis down. The load balancer
  path is set in Terraform at the Staging chunk.

### TD-001 — Hand-written health client
- Where: `web/src/api/health.ts`
- What we accepted: 2026-11-11, P0-01, ruling P7 = A. The health page needs one API call before the
  OpenAPI generator exists, so the call is written by hand inside `src/api/`.
- Risk: the shape can drift from the API. Low: one endpoint, covered by `src/api/health.spec.ts`
  and the API's exact-JSON tests.
- Mitigation today: runtime shape validation in `fetchHealth`. ESLint blocks `fetch` outside `src/api/`.
- Triggered by: P0-02 adds Scramble and the generated client.
- Resolution: replace `health.ts` with the generated client. `npm run api:generate` becomes real.
- Owner: Claude Code
- Status: **closed 2026-11-12 (P0-02)**
- Closing note (2026-11-12, P0-02 S4): `web/src/api/health.ts` and its spec are deleted.
  `HealthPage.vue` calls `v1Health()` from `web/src/api/generated/prodmee.ts`, which Orval 8.47.0
  generates from `api/openapi/openapi.json` (Scramble). `npm run api:generate` is real, and the
  contract check fails if either file is stale.

### TD-002 — Unmaintained MinIO images pinned for local use
- Where: `docker-compose.yml` (`minio`, `minio-init`)
- What we accepted: 2026-11-11, P0-01, condition C2. `minio/minio` and `minio/mc` are no longer
  published (Docker Hub 404; GitHub repo archived). The last available images,
  `bitnamilegacy/minio:2025.7.23-debian-12-r5` and `bitnamilegacy/minio-client:2025.7.21-debian-12-r3`,
  are pinned for **local use only**.
- Risk: no security fixes. They run locally on loopback-mapped ports with throwaway data. Low.
- Mitigation today: never used outside local development. The API speaks plain S3, so the image can be
  swapped without code changes.
- Triggered by: Claude's ruling on the proposal in `P0-01-review.md` (SeaweedFS recommended, RustFS as
  an alternative), at the latest when P0-02 CI needs an S3 service container.
- Resolution: switch the stand-in, verify HeadBucket, presigned PUT/GET and CORS, close this row.
- Owner: Claude Code
- Status: **closed 2026-11-12 (P0-02)**
- Closing note (2026-11-12, P0-02 S1): replaced by SeaweedFS `chrislusf/seaweedfs:4.53`
  (Apache-2.0, weekly releases) in `docker-compose.yml`, and as the CI service container. Before
  switching, these were proven against it: HeadBucket (the health tests), presigned PUT/GET, and
  bucket CORS (allowed origin passes, other origin refused). Evidence is in `P0-02-review.md`. The
  init container is gone, and `docker compose up -d --wait` now exits 0.

