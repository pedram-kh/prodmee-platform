# Tech debt — open

Status: v1 · 2026-11-11

Every conscious shortcut. Closed entries move to `tech-debt-closed.md` with a dated note.

## Index

| ID | Title | Status | Trigger |
|---|---|---|---|
| TD-003 | No shallow liveness route for the load balancer | open | P0-03 |
| TD-004 | Health endpoint hardening before staging | open | P0-03, before staging is public |
| TD-005 | CORS allows every origin (Laravel default) | open | Phase 1, before auth |
| TD-006 | Moderate npm advisories in web dev tooling | open | A non-breaking fix; review at P0-02 |
| TD-007 | Real S3 bucket CORS rule not yet set or proven | open | P0-03 (Terraform, staging) |
| TD-008 | `main` not protected by GitHub (Free plan) | open | A second contributor or phase 8, whichever comes first |

## Entry template

```
### TD-nnn — <title>
- Where: <files / modules>
- What we accepted: <date, chunk, decision>
- Risk:
- Mitigation today:
- Triggered by: <what would make us fix it>
- Resolution: <planned fix>
- Owner:
- Status: open
```

Special kinds: **Recorded decision (not debt)** — written only to stop a future "fix"; **Honest gap** —
a ritual that was skipped, named.

---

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
- Status: open

### TD-004 — Health endpoint hardening before staging
- Where: `api/routes/api.php`, `api/app/Support/Health/DatabaseCheck.php`,
  `api/app/Support/Health/RedisCheck.php`, `api/config/database.php`, PHP/web server config
- What we accepted: 2026-11-11, P0-01, tracked item T4 and review limits 8–9. No rate limit on
  `/api/v1/health`; no explicit database connect timeout (a black-holed host waits for the libpq
  default); no explicit Redis connect timeout (phpredis waits for its default, and the `default`
  connection retries up to 3 times with backoff); PHP sends `X-Powered-By`. Redis timeout added
  2026-11-11 by the P0-01 review (F3).
- Risk: none locally. On a public host, an unthrottled endpoint that touches three services, slow
  health answers, and a version banner.
- Mitigation today: no public environment.
- Triggered by: P0-03, before staging is reachable.
- Resolution: throttle the route, set `connect_timeout` on the pgsql connection, set a Redis
  connect timeout (`timeout` on the Redis connection, with retries bounded for the health check), and
  turn off `expose_php` in the API image.
- Owner: Claude Code (P0-03)
- Status: open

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
- Status: open

### TD-006 — Moderate npm advisories in web dev tooling
- Where: `web/package-lock.json`. `glob`/`minimatch` via `@vue/test-utils` → `js-beautify` →
  `editorconfig`, and `typescript-eslint` packages.
- What we accepted: 2026-11-11, P0-01. 13 moderate advisories, all dev-only. `npm audit --omit=dev`
  reports 0. The only offered fix is a breaking downgrade of `@vue/test-utils`.
- Risk: dev machines and CI only. Nothing ships to browsers.
- Mitigation today: none needed beyond the dev-only scope.
- Triggered by: a non-breaking fix upstream. Review at P0-02 when CI runs `npm ci`.
- Resolution: update the affected packages, re-run `npm audit`.
- Owner: Claude Code
- Status: open

### TD-007 — Real S3 bucket CORS rule not yet set or proven
- Where: P0-03 Terraform (the files bucket), `api/tests/Feature/StorageContractTest.php`
- What we accepted: 2026-11-12, P0-02, condition C3. The local and CI CORS tests set a bucket-level
  rule (web origin only, `PUT`/`GET`, `content-type`) on the SeaweedFS stand-in and prove that the
  rule's shape works: the listed origin is allowed and any other origin gets 403. They do not prove
  the real AWS bucket.
- Risk: presigned browser uploads fail on staging (rule missing), or a too-wide rule (`*`) is
  shipped by mistake.
- Mitigation today: no environment exists. SeaweedFS's permissive global default is overridden by the
  bucket rule in tests, so the tests cannot pass on the default alone.
- Triggered by: P0-03, when the staging files bucket is created.
- Resolution: set the CORS rule in Terraform with the staging web origin only. Prove it on staging
  with a preflight from the web origin (allowed) and from another origin (refused), recorded in the
  P0-03 review.
- Owner: Claude Code (P0-03)
- Status: open

### TD-008 — `main` not protected by GitHub (Free plan)
- Where: GitHub repository settings (`pedram-kh/prodmee-platform`)
- What we accepted: 2026-11-12, P0-02, ruling P3 = B (condition C4). Branch protection and rulesets
  return 403 on a Free private repository (`P0-02-inventory.md` I1), so GitHub cannot block a red
  commit from reaching `main`.
- Risk: a commit lands on `main` without a green CI run.
- Mitigation today: `main` moves only by Claude Code's fast-forward after a green CI run at that exact
  commit, with the run URL in the review, verified by Claude (STANDARDS §4.4). Nobody else pushes.
- Triggered by: a second contributor or phase 8, whichever comes first.
- Resolution: upgrade to GitHub Pro (or move to an organisation plan) and add a ruleset on `main`:
  require the `api`, `web` and `contract` checks, block force-push and deletion.
- Owner: Pedram (setting), Claude Code (exact settings)
- Status: open
