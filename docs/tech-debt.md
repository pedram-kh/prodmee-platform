# Tech debt — open

Status: v1 · 2026-11-11

Every conscious shortcut. Closed entries move to `tech-debt-closed.md` with a dated note.

## Index

| ID | Title | Status | Trigger |
|---|---|---|---|
| TD-004 | Health route rate limit | open | Staging chunk (end of phase 2) |
| TD-005 | CORS allows every origin (Laravel default) | open | Phase 1, before auth |
| TD-006 | Moderate npm advisories in web dev tooling | open | A non-breaking fix; review at P0-02 |
| TD-007 | Real S3 bucket CORS rule not yet set or proven | open | Staging chunk (end of phase 2) |
| TD-008 | `main` not protected by GitHub (Free plan) | open | A second contributor or phase 8, whichever comes first |
| TD-009 | No vulnerability scan of the API image | open | Staging chunk (end of phase 2), before the first deploy |
| TD-010 | Trusted proxies / forwarded headers not configured | open | Staging chunk (end of phase 2), behind the load balancer |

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

### TD-004 — Health route rate limit
- Where: `api/routes/api.php`
- What we accepted: 2026-11-11, P0-01, tracked item T4. No rate limit on `/api/v1/health`, which
  touches three services per request.
- Narrowed 2026-11-12 (P0-03, D6): the rest of the original row is done. Database connect timeout
  (`PDO::ATTR_TIMEOUT`, default 3 s) and Redis connect/read timeouts (default 2 s), proven by
  `HealthTimeoutTest` (3.04 s and 2.02 s on GitHub's runner; 30.08 s without the database timeout).
  No `X-Powered-By` and no `Server` header in the image, proven by the image smoke test.
- Risk: none while no environment exists. On a public host, an unthrottled route that reaches three
  services.
- Mitigation today: no public environment. Liveness (`/api/v1/live`) touches nothing.
- Triggered by: the Staging chunk (end of phase 2), before staging is reachable.
- Resolution: throttle `/api/v1/health` per client IP (needs trusted proxies, TD-010), with a test.
- Owner: Claude Code (Staging chunk)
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
- Triggered by: the Staging chunk (end of phase 2), when the staging files bucket is created
  (re-triggered 2026-11-12, decision A13).
- Resolution: set the CORS rule in Terraform with the staging web origin only. Prove it on staging
  with a preflight from the web origin (allowed) and from another origin (refused), recorded in the
  P0-03 review.
- Owner: Claude Code (Staging chunk)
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

### TD-009 — No vulnerability scan of the API image
- Where: `api/Dockerfile`, the CI job `image`
- What we accepted: 2026-11-12, P0-03, condition C3. The production image is built and smoke-tested
  in CI but never scanned for known vulnerabilities in its OS packages, PHP extensions or base image.
  Nothing is deployed, so nothing vulnerable runs anywhere.
- Risk: a vulnerable base image or package reaches staging unnoticed.
- Mitigation today: base images are pinned by digest to current releases (FrankenPHP 1.13.5 / PHP
  8.4.27, Debian trixie); `composer audit --no-dev` and `npm audit --omit=dev` gate the application
  dependencies.
- Triggered by: the Staging chunk (end of phase 2), before the first deploy.
- Resolution: add an image scan step (for example Trivy or Grype, pinned) to the `image` job with a
  severity threshold decided then. Also schedule base image bumps.
- Owner: Claude Code
- Status: open

### TD-010 — Trusted proxies / forwarded headers not configured
- Where: `api/bootstrap/app.php` (middleware), the Staging chunk's load balancer
- What we accepted: 2026-11-12, P0-03, condition C3. With no load balancer, the app trusts no proxy.
  Behind the ALB, Laravel would see the balancer's address as the client and `http` as the scheme
  unless `X-Forwarded-*` from the balancer is trusted.
- Risk on staging: wrong client IPs in logs and rate limits (TD-004), wrong scheme in generated URLs.
  Trusting every proxy would let clients spoof their IP.
- Mitigation today: no environment.
- Triggered by: the Staging chunk (end of phase 2).
- Resolution: trust only the VPC's balancer range for `X-Forwarded-For/-Proto/-Port`, with a test,
  and prove it on staging (the logged client IP is the caller's).
- Owner: Claude Code
- Status: open
