# PROD-COMPOSE-01 — production as Docker Compose on one server — review

Date: 2026-12-10 · Builder: Claude Code · Base: `main` = `78e16a2` · Branch: `chunk/prod-compose-01`
Rulings C1–C8 (Pedram with the colleague, 2026-12-10). The repository is public on purpose; this file is
written for public readers (results and counts only).

## Process exception (Pedram's ruling)

No local gate board for this run. Run locally only what CI does not cover: the web image's own tests,
the content check, the compose check, the break-reverts and the local proof. CI is the gate: `main` moves
through `scripts/fast-forward-main.sh` only after a green CI run at the commit.

## What was built

| Ruling / item | As built |
|---|---|
| C2, item 1: the web image | `web/Dockerfile`: the app built with Node 26 (pinned digest), served by `nginxinc/nginx-unprivileged` 1.29.8 (pinned digest) as uid 101 on :8080. `web/docker/nginx.conf`: `/api/` (CloudFront's one API path pattern, `/api/*`) to the API with `^~`, so a dotted API path (the calendar feed, `/api/v1/public/calendar/<token>.ics`) is never taken for a file; `/api` alone, like CloudFront, is an app route. SPA fallback as CloudFront's function (no dot → `index.html`; a dot → the file or 404). `/assets/` cached a year, immutable; the entry page `no-cache`. |
| headers | CloudFront's response headers policy (staging `edge.tf`): CSP with `frame-ancestors 'none'`, HSTS `max-age=31536000`, `X-Frame-Options: DENY`, `nosniff`, `strict-origin-when-cross-origin`, `X-Robots-Tag: noindex, nofollow`, on every answer, the API's included (its own copies hidden, as CloudFront's override does). `robots.txt` disallows everything. |
| streaming | `/api/`: `proxy_buffering off`, `proxy_cache off`, `gzip off`, read/send timeouts 330 s (Sícala's turn: 240 s + PHP's 30 s = 270 s). |
| runtime settings | `web/docker/40-prodmee.sh` at start: `STORAGE_ORIGIN` (required; an origin only, else exit 64) written into `index.html`'s CSP meta tag (the build carries a placeholder) and the CSP header built from that meta tag plus `frame-ancestors`, so they match by construction; `API_UPSTREAM` (default `api:8080`, resolved per request through Docker's DNS); `TRUSTED_PROXY_RANGES` (Traefik's range: only it may name the client; the web container then sends the API that one address, never a forwarded list). One image for every environment. |
| item 2: publish-images | `.github/workflows/publish-images.yml`: on a green CI run of a push to `main` (or by hand with a SHA on `main` that has a green CI run). Builds both images without cache, content check, both smoke tests, Trivy as the staging deploy (all HIGH/CRITICAL reported; one with a fix fails), pushes `ghcr.io/pedram-kh/prodmee-platform-api:<full sha>` and `-web:<full sha>`. No moving tag; the built-in token only; nothing deployed. |
| content check | `scripts/check-image-content.sh`: no env file, key file, Terraform state or export file; no private key, AWS key id, Anthropic or GitHub token or APP_KEY anywhere in the file system; the image's settings only known default names. With `--export <folder>` (local only): none of the export's emails, names or multi-word titles, counted, never shown. Runs in CI (`image`) and before every push. |
| item 3: compose | `deploy/compose/data.yaml` (PostgreSQL 16.16, Valkey 8.1.13 with a password passed on standard input, named volumes, an `internal` network with no route out, nothing published; the backup one-offs), `app.yaml` (web, api, worker, scheduler; `migrate`, `tools`, `import` one-offs; images by `RELEASE_SHA`; health checks; `restart: unless-stopped`; log rotation 10 MB × 5; the web container read-only on Traefik's external network with example labels; each container gets only the settings it needs; the owner's password only in one-offs). Project name `prodmee-production`, never `prodmee` (the local development stack). `.env.example`: 31 names, grouped, no values but `APP_ENV=production`. `scripts/check-compose.sh` (CI): every variable named, no value, pinned images, no `AUTH_FIXED_CODE`, `docker compose config` on both files with every profile. |
| fixed code | Production refuses it at start: `FixedCodeTest` "(a) the application refuses to start when the fixed code is set while the environment is production". The compose files never pass it. |
| trusted proxies | Traefik → web: `TRAEFIK_PROXY_RANGES`. web → API: `TRUSTED_PROXIES` = the internal network (TD-010 unchanged: only `X-Forwarded-For` is believed). **Decided:** the app is not told the scheme by the proxy; it builds every link from `APP_URL`/`WEB_URL` (https), as on staging, so trusting `X-Forwarded-Proto` would add nothing. The web container still passes Traefik's `X-Forwarded-Proto` on. |
| mail | Postmark over SMTP (`smtp.postmarkapp.com:587`, the server token as user and password). |
| TD-100 | The app connects as `prodmee_app`; `migrate`, `tools` and `import` as the owner; `db:app-user` after every migrate. |
| item 4: backups | `backup-dump` (pg_dump, custom format, onto a volume) then `backup-upload` (gpg AES-256 with `BACKUP_PASSPHRASE`, `aws s3 cp` with a put-only key, local copies deleted). One cron line; the bucket's lifecycle rule (`s3-lifecycle-backups.json`) deletes after 14 days. Restore test in the runbook §5. |
| item 5: IAM | `iam-files-key.json` (files bucket read/write/delete and CORS; the old bucket get-and-list and its KMS key for the cutover window only, removed after), `iam-backup-key.json` (put only). Placeholders only. |
| items 6–7 | The `import` one-off mounts `EXPORT_DIR` read-only at `/export` and `MANIFEST_DIR` at `/manifest`; commands in the runbook §7. Clean start: stop the app, remove the two data volumes, empty the files bucket, migrate, `db:app-user` (before go-live only; after it the import refuses a used database: `LegacyImportTest` "A3: a database used since the import refuses a re-run of the same export"). |
| item 8 | `docs/runbooks/deploy-compose.md`, 163 lines, ten sections, one command per line. |
| item 9 | `deploy-cutover.md` and `infra/terraform/production/versions.tf` say "not in use (ruling C1)"; nothing deleted. |
| item 10 | 00-MASTER-ARCHITECTURE, 05-SECURITY, MIGRATION-PLAN §6, change-log, ACTIVE-PHASE; tech debt TD-119–124 (what this path gives up) and TD-125 (the public-repository clean-up, postponed). |
| route proof | `api/tests/Feature/Platform/WebProxyRoutesTest.php`: every Laravel route lies under a path pattern of staging's CloudFront; the web container proxies exactly those prefixes; the calendar feed and the public pages' data are among them. The smoke test also sends four paths per pattern through a running web container. |

## Tests and checks run locally

- `WebProxyRoutesTest`: 3 passed. `composer analyse`: no errors.
- `scripts/smoke-web-image.sh prodmee-web:local`: every check PASS (routes, headers, CSP parity with the page
  and with staging's `edge.tf`, caching, 404s, the client address, a 5-chunk stream arriving 1 s apart with no
  `X-Accel-Buffering` from the API, one chunk after 75 s of silence, the start refusals, uid 101).
- With `WEB_SMOKE_LONG=1`: a 280 s stream, 21 chunks (below).
- `scripts/check-image-content.sh` on both images, with the export: PASS (148 emails, names and titles checked, 0 found).
- `scripts/check-compose.sh`: PASS. actionlint: clean.
- Break-reverts BR1–BR5: `PROD-COMPOSE-01-break-reverts.md`. BR1, BR3, BR4, BR5 fail when broken and pass
  restored. **BR2 (`proxy_buffering on`) did not fail:** nginx forwards each piece as it reads it even then;
  the test proves the outcome, not that setting, which stays off as a safeguard.

## The local proof (throwaway stack on this Mac)

Project `prodmee-proof`, its own volumes, network and spare ports (web 18180, Mailpit 18030, a SeaweedFS
bucket 18333); never the development database or its `.env`. The two images built locally, tagged as the
compose files expect.

| Step | Result |
|---|---|
| First deploy | `migrate` (exit 0), `db:app-user` ("grants on 84 tables; no create, alter or drop"), `sicala:prices` (3 added), `app:check-key` PASS, three flags read back; `up --wait`: api, worker, web healthy, scheduler up |
| Smoke through the web container | live, health, no fixed code, CSP, CSP parity, HSTS, noindex, robots, an app route: PASS; `files:check-worker`: the worker processed an image; scheduler heartbeat: runs recorded |
| Mail | a sign-in code request: HTTP 202, Mailpit 0 → 1 message |
| Import (on the export) | dry run, import, re-run: exit 0, `Failed: 0` each. 13 tables: 1,555 old rows; imported 1,531 (users 21, buyers 8, projects 117, members 449, checklist 347, comments 14, pitches 55, showcases 6, showcase projects 33, usage events 268, files 213); left out 24 (invitations 20, files 4, as ruled); the re-run skipped every row. Row counts identical after the import and the re-run (84 tables, 3,384 rows). Coproduction 37, proprietary 80. Manifest: 213 files |
| File copy | wired: `legacy:files-copy --dry-run` against a missing old bucket refuses (exit 1, "cannot be read") |
| Backup | dump 494 KB, encrypted, uploaded to the stand-in bucket |
| Restore test | downloaded, decrypted, restored into `prodmee_restore_test`: row counts identical to the live database (84 tables, 3,384 rows); copy dropped |
| Clean start | volumes removed, migrate, `db:app-user`: the migrations' own rows only (89); the app healthy again |
| Long stream | through the web container to a stand-in API (no `X-Accel-Buffering`): 21 chunks, 14 s apart, the last at 280.21 s; nothing cut (`WEB_SMOKE_LONG=1`) |
| Teardown | `down -v`: no proof container, volume or network left; the proof's manifest, logs and settings deleted; the development stack untouched |

**Not proven locally:** Traefik (HTTPS, its labels and its forwarded address: the trusted-proxy logic is
proven with a stand-in proxy in the smoke test); real S3 (the access-key policy, CORS from the domain, the
bucket lifecycle rule; SeaweedFS stood in); the file copy itself (no old bucket here); Postmark (Mailpit
stood in); a real Sícala turn (production refuses the fake model; the stream is proven through the web
container with a stand-in API); the cron line on a server.

## Questions

Decided by the builder (the safer option, as ruled), for review:

1. **Two access keys, not one.** The files key as ruled (item 5), and a second, put-only key for the backup
   bucket, so a leaked server key can neither read nor delete the backups.
2. **The scheme is not taken from the proxy.** TD-010 stays: the API believes only `X-Forwarded-For`, from
   the web container's network; links come from `APP_URL`/`WEB_URL` (https). Trusting `X-Forwarded-Proto`
   would widen what a proxy may assert and change nothing the app does.
3. **Project name `prodmee-production`.** The development stack is named `prodmee`; the same name would
   share its volumes (its database) on any machine that has both.
4. **No route out for the data.** PostgreSQL and Valkey sit on a network with no route out and publish
   nothing; only the API roles and the backup upload reach the internet.
5. **TLS between containers off** (`DB_SSLMODE=disable`): the database is reachable only on that internal
   network.

Questions:

- Q1. Sign-in rate limit at the edge (TD-119): add Traefik rate-limit labels for `/api/v1/auth/` to the
  example now? A) yes, B) after go-live, C) leave it to the colleague.
- Q2. Alarms before go-live (TD-120): an external uptime check with email, and a "backup written in the
  last 26 hours" check. Which service, and whose email?
- Q3. Staging stays on `5081397` (behind `main` on purpose). Unchanged here.

## The commit and CI

Two commits: the build (`8361675`), whose CI run 48537951072 was red at one step, the Trivy scan of the
new web image (the pinned nginx base carried Alpine packages with known fixes: 70 HIGH, 1 CRITICAL); and
the fix: `apk upgrade` at build time with a daily refresh key (as the API image's apt upgrade, TD-009) and
curl removed (unused). Locally after the fix: Trivy 0 HIGH/CRITICAL with a fix, the smoke test and the
content check PASS. The fix's CI run 48542428320 was green; `main` moved to `89e977a`. The first publish
run (48552141635) failed at the API image's smoke test: it needs the database, Redis and S3 stand-ins that
CI's image job has, and the publish job had none. Third commit: the same services in the publish job.
Its CI run, the two images and the packages' visibility: in the report.
