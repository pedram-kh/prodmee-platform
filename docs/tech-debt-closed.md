# Tech debt — closed

Closed entries keep their full text with a dated closing note. Newest first.

### TD-118 — Poppler on a very large PDF
- Where: `api/app/Domain/Platform/Documents/PdfReader.php` (the 60-second limit and 512 MB memory of
  each poppler call), used for a PDF's text and page pictures (P2-06).
- What we accepted: LEGACY-01 raised the document limit to 500 MB and moved every check to a file on
  disk, read in chunks. The upload, its checks, the download and the open link work at that size.
  Poppler's own limits are unchanged: on a PDF of hundreds of MB, `pdftotext` or `pdftoppm` may stop.
  The file is still `ready` and opens; Sícala cannot read it and its page pictures are missing.
- Risk: low. Nothing is lost or exposed; the reading features are missing for that one file.
- Mitigation today: the old platform has three such PDFs (318, 103 and 103 MB); run 2 copies them and
  the review records what poppler did with each.
- Triggered by: run 2's copy, or a report.
- Resolution: raise the limits for large files, or read the text page by page.
- **Closed 2026-12-10 (LEGACY-02 A5): accepted, and made honest.** The three PDFs are copied whole
  (the checks and the SHA-256 read the file from disk in chunks; `pdfinfo` answers fast). When
  `pdftotext` stops at its 60 s or its 2 MB of text, the reading is recorded as `too_long` ("Too long to
  read as text") instead of an empty text; when no page picture can be drawn, the page picker answers
  `unavailable` ("This PDF cannot be shown as pages") instead of a list with no pages. The file stays
  `ready`, opens and downloads. Test: `PdfReadingTest` "A5 (LEGACY-02, TD-118): a PDF too large to read
  in time is ready and opens…" (a fake poppler in `tests/Fixtures/bin/large`). The real three files are
  seen first in the production rehearsal (runbook 4.3); if poppler reads them, they simply read.

### TD-117 — A pending imported cover and `files:prune`
- Where: `api/app/Domain/Platform/Console/PruneFilesCommand.php` (pending files older than
  `pending_hours`, 24, are removed unless referenced) and the import's covers
  (`api/app/Console/Legacy/LegacyImporter.php`).
- What we accepted: an imported cover is a pending file not yet set on its project (it is set when
  run 2's copy is processed), so nothing references it. Imported documents are referenced by their
  `project_documents` rows and stay.
- Risk: low. If the copy waited more than a day, the nightly prune would mark those cover rows
  purged; the copy would then have no row to fill.
- Mitigation today: in production the copy follows the import in the same session (runbook).
- Triggered by: run 2.
- Resolution: `legacy:files-copy` re-creates a purged cover row from the manifest, or the import's
  covers are kept by `ProjectCover::inUse` while their context names a live project.
- **Closed 2026-12-10 (LEGACY-02, ruling R3).** Import and copy run together at cutover, and
  `files:prune` now leaves a pending file alone when it has a `legacy_id_map` row, whatever its age
  (it is counted as referenced). Test: `PruneFilesTest` "R3 (LEGACY-02): a pending file the import wrote is
  never removed, whatever its age; every way but one is".

### TD-116 — Imported files are metadata only until run 2
- Where: `legacy:import` writes `company_files` rows with status `pending` and a manifest;
  `legacy:files-copy` (not built) copies the objects.
- What we accepted: after the local rehearsal no file opens and no cover shows. A pending file is
  listed nowhere and cannot be opened, so nothing looks broken.
- Risk: none locally; at cutover the copy must run before C6.
- Triggered by: run 2.
- Resolution: build `legacy:files-copy` (TD-030 check, HEAD, server-side copy, SHA-256, then the
  platform's own processing) and run it in production before C6.
- **Closed 2026-12-10 (LEGACY-02 A1): built.** `legacy:files-copy` reads the manifest, checks every
  old key (TD-030 prefix rule, the project it belongs to, existence), copies server-side, compares the
  SHA-256, then runs the platform's own processing; covers are set when ready; re-runnable, with a dry
  run; reports per collection; exits non-zero on any failure; reads the old bucket only
  (`LegacyFilesCopyTest`, 11 tests). It runs in production at C4 (runbook 4.3), before C6.

### TD-115 — A video in Files reaches a client
- Where: `api/app/Domain/Slate/Http/Controllers/ProjectMediaController.php` (`playback`: a video in
  `general` needs only that the person sees the document) and `ProjectAccess::documentCollections`.
- What we accepted: ruling Q5 lets Files take MP4 and MOV. Files is the collection a client sees on a
  share page or showcase that shares documents, and that externals see. A video there is offered to
  them as a download link like any document (60 seconds), and plays in the app for whoever sees Files.
- Risk: low to medium: a company may not expect a client to receive a video it dropped in Files.
- Mitigation today: share pages show documents only when the link or showcase shares them; the old
  platform's two videos were already in its "file" slot, which its showcases showed.
- Triggered by: Pedram's ruling.
- Resolution: keep it (state it in the help), or hide videos from the public pages.
- **Closed 2026-12-10 (ruling R1): accepted, kept.** A video in Files stays visible wherever Files is
  visible. The help says so: the Files empty state (`documents.empty.general`) and the share dialog's
  documents hint (`share.documentsHint`), in English and Spanish.

### TD-089 — A broken-pipe race in the image smoke test
- Where: `scripts/smoke-image.sh` (L144, and the same pattern at L150, L151, L184, L244), `scripts/smoke-web.sh` (L86)
- What we accepted: 2026-11-30, CH-007 deploy fix. `echo "$x" | head -1` (or `| grep -q`) under
  `pipefail`: the reader can stop before `echo` has written everything; `echo` then dies with a
  broken pipe (exit 141). Seen once in CI (run 46406114343, the image job, a docs-only commit).
- Risk: a check failing at random; and worse, inside `if` a broken pipe makes the condition false,
  so `if echo "$headers" | grep -qi '^x-powered-by:'` could miss a header that is there.
- **Closed 2026-11-30 (CH-007, Pedram's ruling: fix it before the close).** Every `echo` into an
  early-exiting reader in the smoke scripts is a here-string now (`head -1 <<< "$headers"`,
  `grep -qi … <<< "$headers"`); the readers that consume all their input (`tr`, `cut`, `grep -o`,
  `tail`) were left as they were. Proof, with a 200,000-line header block:
  ```
  old form, a header present: exit 141
  old form inside if: NOT FOUND (the header would pass unnoticed)
  new form, a header present: exit 0
  new form inside if: FOUND
  old status line: exit 141 [x-powered-by: php]
  new status line: exit 0 [x-powered-by: php]
  ```
  The image and web smoke tests pass on the gate board at the closing commit and in CI.

### TD-010 — Trusted proxies / forwarded headers not configured
- Where: `api/bootstrap/app.php` (middleware), the Staging phase (A14)'s load balancer
- What we accepted: 2026-11-12, P0-03, condition C3. With no load balancer, the app trusts no proxy.
  Behind the ALB, Laravel would see the balancer's address as the client and `http` as the scheme
  unless `X-Forwarded-*` from the balancer is trusted.
- Risk on staging: wrong client IPs in logs and rate limits (TD-004), wrong scheme in generated URLs.
  Trusting every proxy would let clients spoof their IP.
- Mitigation today: no environment.
- Triggered by: the Staging phase (A14; before phase 5 at the latest).
- Resolution: trust only the VPC's balancer range for `X-Forwarded-For/-Proto/-Port`, with a test,
  and prove it on staging (the logged client IP is the caller's).
- Owner: Claude Code
- Built 2026-11-27 (Staging S-01, `6ae09c3`): `TrustLoadBalancer` trusts only the load balancer's
  subnets (`TRUSTED_PROXIES`) and only `X-Forwarded-For`; `TrustProxies::at()` still wins. Proof:
  `tests/Feature/Http/EdgeTest.php` (6 tests); break-reverts BR1–BR3, all caught (`S-01-break-reverts.md`).
  **Not yet proven on staging** (reviewed 2026-11-29): the row asks that the logged client address be
  the caller's, and the application logs no client address (it is used only as a rate-limit key), so
  there is nothing to read. The cleared plan's Q7 table asked only for the test. Waits for a probe
  on staging (for example `/health`'s per-address limit from two addresses) or Pedram's ruling that
  the test is enough.
- Wording amended 2026-11-30 (CH-007, Pedram's ruling): the proof is the **rate-limit key**, not a
  log line (the application logs no client address). Resolution as amended: trust only the
  balancer's range for `X-Forwarded-For`, with a test, and prove on staging that a client cannot
  choose its own rate-limit key.
- **Closed 2026-11-30 (CH-007).** Proof on staging (read only, `https://dzcir7kfa8py8.cloudfront.net`):
  40 calls to `/api/v1/health` within the minute, each with a different made-up `X-Forwarded-For`
  (`203.0.113.1`–`.40`), started 00:57:49Z: **30 × 200, then 10 × 429** (`retry-after: 60`); the
  limit is 30 a minute per address, so the spoofed headers did not give a new key. Control, a fresh
  window, no header, started 01:00:35Z: **30 × 200, then 10 × 429**. Commit `6ae09c3`
  (`TrustLoadBalancer`); test `tests/Feature/Http/EdgeTest.php` (6 tests); break-reverts BR1–BR3
  (`S-01-break-reverts.md`). Recorded in `CH-007-review.md` and `deploy-log.md`.
- Status: closed


### TD-013 — Content-Security-Policy is a meta tag, not a header
- Where: `web/vite.config.ts` (`cspMetaTag`), checked by `scripts/smoke-web.sh`
- What we accepted: 2026-11-12, P1-01, condition C1. No server sets headers yet, so the policy is
  injected into `index.html` at build time.
- Risk: a meta CSP cannot set `frame-ancestors` (clickjacking), `report-to`, or protect responses
  other than the page itself.
- Mitigation today: `default-src 'self'`, `script-src 'self'`, no inline scripts, `object-src 'none'`.
- Triggered by: the Staging phase (A14) (CloudFront response headers policy).
- Resolution: send the same policy, plus `frame-ancestors 'none'` and HSTS, as response headers from
  CloudFront. Remove the meta tag. Keep the smoke check on the header instead.
- Owner: Claude Code (Staging phase)
- Built 2026-11-27 (Staging S-01 Terraform, `6ae09c3`, applied `4be021f`): CloudFront's response
  headers policy sends the build's CSP plus `frame-ancestors 'none'`, HSTS and `X-Frame-Options: DENY`
  on every answer. Proof on staging: `content-security-policy` arrives as a response header, with the
  storage origin (`deploy-log.md`, the first application deploy); every deploy's smoke checks pass "CSP
  header with frame-ancestors 'none'" and "HSTS". **Not done** (reviewed 2026-11-29): the resolution's
  "Remove the meta tag. Keep the smoke check on the header instead": the build still injects the meta
  tag (`web/vite.config.ts` `cspMetaTag`) and `scripts/smoke-web.sh` still checks it. That is a code
  change (the local build and the image smoke test serve no headers), so it waits for its own change.
- Ruled 2026-11-30 (CH-007, Pedram): **the CSP meta tag stays** (the local build and the image smoke
  test serve no headers). Resolution as amended: the header and the meta tag must say the same, except
  that the header alone carries `frame-ancestors 'none'`, and the storage origin is the expected one
  (only in `img-src`, `media-src`, `connect-src`).
- **Closed 2026-11-30 (CH-007).** `scripts/check-csp-parity.sh` compares the two directive by
  directive (sources sorted); `deploy-staging` runs it in the smoke checks after "CSP header"
  ("CSP header and meta tag differ" fails the deploy). Against staging before the change: `PASS CSP
  header and meta tag match (10 directives; the header adds frame-ancestors 'none')`. Break-reverts
  BR6a–c (`CH-007-break-reverts.md`): an extra `'unsafe-inline'` in the meta tag, the header without
  `frame-ancestors`, an unexpected origin in the header's `connect-src`: each fails with exit 1.
  `scripts/smoke-web.sh` keeps checking the meta tag in the build. The deploy of CH-007 ran it
  (`deploy-log.md`).
- Status: closed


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
- Triggered by: the Staging phase (A14; before phase 5 at the latest), before staging is reachable.
- Resolution: throttle `/api/v1/health` per client IP (needs trusted proxies, TD-010), with a test.
- Owner: Claude Code (Staging phase)
- Status: **closed 2026-11-29 (Staging S-01, built in `6ae09c3`)**: `/api/v1/health` answers 30 times a
  minute per client address (`ThrottleHealth`), and the limit fails open when its cache is down, so an
  outage stays a 503, never a 500. Proof: `tests/Feature/Http/EdgeTest.php` (3 tests); break-reverts
  BR4 (the limit removed) and BR5 (a cache outage becomes a 500), both caught (`S-01-break-reverts.md`);
  the image smoke test step 4 (Redis down: `/health` 503, `/live` 200). On staging every deploy's
  smoke checks read `/health` ok (`deploy-log.md`). The per-address count relies on TD-010 on staging.

### TD-007 — Real S3 bucket CORS rule not yet set or proven
- Where: P0-03 Terraform (the files bucket), `api/tests/Feature/StorageContractTest.php`
- What we accepted: 2026-11-12, P0-02, condition C3. The local and CI CORS tests set a bucket-level
  rule (web origin only, `POST`/`GET`, `content-type`; `PUT` until P1-04 moved uploads to a POST policy, wording corrected in P2-03) on the SeaweedFS stand-in and prove that the
  rule's shape works: the listed origin is allowed and any other origin gets 403. They do not prove
  the real AWS bucket.
- Risk: presigned browser uploads fail on staging (rule missing), or a too-wide rule (`*`) is
  shipped by mistake.
- Mitigation today: no environment exists. SeaweedFS's permissive global default is overridden by the
  bucket rule in tests, so the tests cannot pass on the default alone.
- Triggered by: the Staging phase (A14; before phase 5 at the latest), when the staging files bucket is created
  (re-triggered 2026-11-12, decision A13).
- Resolution: set the CORS rule in Terraform with the staging web origin only. Prove it on staging
  with a preflight from the web origin (allowed) and from another origin (refused), recorded in the
  P0-03 review.
- Owner: Claude Code (Staging phase)
- Status: **closed 2026-11-29 (Terraform in `6ae09c3`, applied 2026-11-27, `4be021f`)**: the files
  bucket's CORS rule in Terraform (`infra/terraform/staging/storage.tf`, `aws_s3_bucket_cors_configuration`):
  the staging web origin only; POST, GET, PUT; `ETag` exposed. Proof, by the row's own wording (a
  preflight from the web origin allowed, from another refused), recorded in `deploy-log.md`, "the first
  application deploy" (not the P0-03 review, which predates staging): a preflight from the staging
  address allowed for POST, PUT and GET (the address echoed, `ETag` exposed); from
  `https://evil.example` 403. The rule's shape is also tested locally (`StorageContractTest`).
  **Limit:** a real browser upload on staging has not been done yet; it is the staging walk's W7
  (cover, PDF and video uploaded from the browser).

### TD-009 — No vulnerability scan of the API image
- Where: `api/Dockerfile`, the CI job `image`
- What we accepted: 2026-11-12, P0-03, condition C3. The production image is built and smoke-tested
  in CI but never scanned for known vulnerabilities in its OS packages, PHP extensions or base image.
  Nothing is deployed, so nothing vulnerable runs anywhere.
- Risk: a vulnerable base image or package reaches staging unnoticed.
- Mitigation today: base images are pinned by digest to current releases (FrankenPHP 1.13.5 / PHP
  8.4.27, Debian trixie); `composer audit --no-dev` and `npm audit --omit=dev` gate the application
  dependencies.
- Triggered by: the Staging phase (A14; before phase 5 at the latest), before the first deploy.
- Resolution: add an image scan step (for example Trivy or Grype, pinned) to the `image` job with a
  severity threshold decided then. Also schedule base image bumps.
- Owner: Claude Code
- Status: **closed 2026-11-29 (Staging S-01: `6ae09c3`, the scan; `2d075a2`, Q12 = A)**: the `image` CI
  job and the deploy scan the image with Trivy 0.76.2 (`aquasecurity/trivy-action` v0.36.0, pinned by
  commit): a report of every HIGH and CRITICAL finding, then a scan that fails on HIGH or CRITICAL with
  a fix. Proof: break-revert BR7 (`S-01-break-reverts.md`): the scan fails (exit 1) on the image
  before Q12's fix, `Total: 109`, and passes on a probe with Debian's updates; every CI run and deploy
  since passes it with **0 failing findings** (the CH-006 deploy run 46187975202). **Limit:** 107
  findings without a fix (106 and 1 in the two reports) are reported, not failing. Q12 = A takes
  Debian's security updates at every build, so a rebuild of the same commit can differ (TD-082), and
  deploys need no reviewer (TD-083). The row's "also schedule base image bumps" is not built as a
  schedule: it is carried by TD-082 (a newer pinned base image).

### TD-027 — No bucket lifecycle rule for abandoned `*/incoming` uploads
- Where: the files bucket (Terraform, Staging phase); keys `user-files/*/*/incoming`,
  `company-files/*/*/incoming`
- What we accepted: 2026-11-13, P1-04 (plan T1). An upload that is asked for and never confirmed
  leaves its `incoming` object until `files:prune` removes it (after 24 hours).
- Risk: unconfirmed uploads cost storage until pruned.
- Mitigation today: the POST policy caps each upload at the collection's size (8 MB or 2 MB) and
  20 requests per user per hour.
- Triggered by: the Staging phase (A14), with TD-007 (the bucket's CORS rule).
- Resolution: a lifecycle rule expiring `incoming` objects after 1 day, proven on staging.
- **Extended 2026-11-19 (P2-05, D-B6):** videos go up as multipart uploads; parts never completed
  are billed until aborted. Built now: `files:prune` aborts multipart uploads older than 24 hours
  (`--dry-run`, `--limit`), tested on the local store. The bucket's own lifecycle rule (incomplete
  multipart uploads after 1 day) is still the Staging phase's, with this row.
- Owner: Claude Code
- Status: **closed 2026-11-29 (Staging S-02: `9383baf`, the `incoming/` prefix and the rule; the
  multipart rule in `6ae09c3`; applied 2026-11-28 from the saved plan of `cd4c1e6`)**: incoming
  uploads live under one prefix, `incoming/<key>`, and the bucket rule `abandoned-incoming-uploads`
  expires them after 1 day. Proof: break-revert BR6 (incoming objects back under `<key>/incoming`),
  caught (`S-02-break-reverts.md`); on staging the bucket's lifecycle lists
  `abandoned-incoming-uploads` (Enabled, `incoming/`, 1 day) and `old-versions-and-unfinished-uploads`
  (Enabled) (`deploy-log.md`, the infrastructure change of 2026-11-28 and the first application
  deploy). **Limit:** the bucket aborts unfinished multipart uploads after **2 days**
  (`abort_incomplete_multipart_upload`), not the 1 day the extension names; `files:prune` already
  aborts them after 24 hours.

### TD-037 — Sícala stream capacity unmeasured
- Where: the web role (FrankenPHP classic mode) and the load balancer (Staging phase)
- What we accepted: 2026-11-14, P1-06 inventory I5. Each open stream holds a PHP thread for its
  length. The load balancer must keep idle connections longer than the 15 s keep-alive and must not
  buffer `text/event-stream`.
- Risk: many simultaneous chats could take the web threads that ordinary requests need.
- Mitigation today: turns are short; rate limits (10 a minute per person).
- Triggered by: the Staging phase (A14).
- Resolution: measure, then set FrankenPHP's thread count and the ALB idle timeout (60 s or more,
  buffering off); move generation to a job (TD-036) if needed.
- Owner: Claude Code
- Measured 2026-11-28 (Staging S-03, `staging:measure streams`, run in a one-off task through the staging
  address): six short replies at once: four began within 0.8 s, the fifth and sixth waited until a slot
  freed (first byte 3.6 s and 4.1 s); all six ended cleanly in 6.3 s. **The api task serves 4 Sícala
  streams at once** (FrankenPHP's threads on a 0.5 vCPU task). A long reply (about 1,500 words) **was cut
  at 30.1 s** (44,925 bytes, no `message.end`): the API's log shows `Maximum execution time of 30
  seconds exceeded` (PHP's `max_execution_time`, 30 s by default for web requests); not CloudFront
  (60 s between bytes) nor the load balancer (120 s idle). Cost of the run: 12 provider calls, 823
  input and 308 output tokens, 0.0264 USD.
- Resolution now: let a Sícala stream run longer than 30 s (`set_time_limit` in `SicalaStream` for the
  stream's own request, with an upper bound), with a test; decide the thread count when real use shows it.
- Status: **closed 2026-11-28 (CH-006, deployed `d55cd7a`)**: a Sícala stream's own request may run
  270 s (every other request keeps 30 s); the turn stops itself at 240 s with "that took too long"
  (EN and ES), the conversation usable; keep-alive beats between rounds, after tools and before calls;
  the image smoke test streams a 35 s reply (step 5e). Measured on staging after the deploy
  (`staging:measure streams --concurrent=6 --long-words=3000`): the six short replies all clean (four at
  once, the 5th and 6th first byte 3.6 s and 3.8 s, 6.1 s of wall time); **the long reply ran 49.9 s and
  ended cleanly** (71,399 bytes, `message.end`; before: cut at 30.1 s, 44,925 bytes). A plain reply
  longer than 60 s was not measured: one reply is capped at 4,096 output tokens (`max_tokens`), about
  50 s on Sonnet 5.5; longer turns come only from tool rounds, which beat between rounds (tested).
  Cost of the run: 14 provider calls, 1,261 input and 4,438 output tokens, 0.0685 USD. The thread
  count (4 streams at once) stays as it is until real use shows otherwise.

### TD-016 — Sanctum writes `last_used_at` on every authenticated request
- Where: Sanctum's guard (`vendor/laravel/sanctum/src/Guard.php`)
- What we accepted: 2026-11-12, P1-01 (inventory I2, T6). One `UPDATE personal_access_tokens` per
  authenticated API call.
- Risk: write load and row churn at scale.
- Mitigation today: negligible at current scale.
- Triggered by: the Staging phase (A14) (measure), or noticeable database load.
- Resolution: throttle the update (for example once per minute per token), or drop `last_used_at`
  tracking if TD-015 doesn't need it.
- Owner: Claude Code
- Status: **closed 2026-11-28 (Staging S-03), measured, no change:** 100 authenticated calls to
  `/api/v1/me` through the staging address in 8.4 s (12 a second) caused 10 updates of
  `personal_access_tokens` (Postgres `n_tup_upd` 32 → 42), 0.10 a call: Sanctum writes `last_used_at`
  only when its stored second changes, so a token is written at most about once a second, however busy.
  No throttle needed (`staging:measure tokens`).

### TD-046 — A suspended company's queued jobs still run
- Where: `api/app/Support/Tenancy/WithCompany.php` (setter S2)
- What we accepted: 2026-11-14, P1-07 C2 (inventory premise 1). A job declares its company and runs
  inside it whatever the company's status: image processing and its notifications, a Sícala title.
- Risk: work queued before a suspension completes after it (seconds to minutes).
- Mitigation today: no environment exists; jobs are short.
- Triggered by: the Staging phase (A14), or the first real suspension.
- Resolution: `WithCompany` skips (and logs) a job whose company is suspended, or the job checks.
- Owner: Claude Code
- Status: **closed 2026-11-28 (Staging S-03)**: `WithCompany` skips (and logs `job.skipped`) a job whose
  company is suspended; `SuspendedCompanyJobsTest`, break-revert BR2.

### TD-045 — A Sícala turn already streaming finishes after its company is suspended
- Where: `api/app/Domain/Sicala/Stream/SicalaStream.php` (setter S5)
- What we accepted: 2026-11-14, P1-07 C2 (inventory premise 1). Suspension refuses a company's
  members at their next request; a reply already streaming re-entered the company before the
  suspension and finishes its turn (seconds; at most 6 tool rounds).
- Risk: one reply, and any read tool it calls, completes after the suspension. A write still needs a
  confirmation, which is a new request and is refused.
- Mitigation today: no environment exists; the turn is short and bounded.
- Triggered by: the Staging phase (A14), or the first real suspension.
- Resolution: check the company's status before each provider call inside the stream.
- Owner: Claude Code
- Status: **closed 2026-11-28 (Staging S-03)**: before each provider call the turn checks the company is
  active and stops with `company_suspended`; `SuspendedStreamTest`, break-revert BR1.

### TD-074 — A sign-in check that does not finish signs the person out
- Where: `web/src/shared/auth/authStore.ts` `loadMe()`: any answer but 200 calls `forget()` (the
  token removed). `web/src/api/http.ts` answers a request that never completes (a network error,
  or the page left while it was in flight) with status 0.
- What we accepted: 2026-11-25, found in CH-001 part 5's gate board (not caused by part 5). The
  e2e test opened `/slate` and, before the board had loaded, opened a project: the browser aborted
  the `/me` request of the first page, `loadMe()` saw status 0 and removed the token, and the next
  page showed Sign in (trace in `web/test-results/runs/2026-11-25T10-14-04-530Z/`). A person who
  leaves a page quickly, or whose network drops for a moment at that point, is signed out.
- Risk: an unexpected sign-out (a new code by email); no data is lost or exposed.
- Mitigation today: a 401 is the only answer meant to sign out (http.ts already handles it); the
  test waits for the board before moving on.
- Triggered by: Pedram's ruling (an auth behaviour change outside CH-001, CLAUDE.md §4). Claude,
  2026-11-25 (Pedram's look prompt): not in CH-001; its own change, CH-002, with a short plan,
  after CH-001 is pushed.
- Resolution: `loadMe()` forgets the token on 401 only (and answers null without forgetting on
  status 0 or 5xx, so the next page tries again), with a unit test in `authStore.spec.ts`.
- Owner: Claude Code
- Status: open
- **Closed 2026-11-26, CH-002, `6eb4d65`:** `loadMe()` forgets the token on a 401 only; status 0
  (a page left while `/me` was in flight, a dropped network) and a 5xx keep it and answer null, and
  the next navigation checks again. The router guard reads "signed in" from the stored token, so a
  check with no answer never sends the person to Sign in and never loops. Tests: `authStore.spec.ts`
  (200, 401, 0, 503, 500), `router.spec.ts` (0 and 503 stay signed in; 401 goes to Sign in), e2e
  `session.spec.ts` (leaving a page with `/me` in flight, a dropped and a 503 check). The wait in
  `slate-tabs.spec.ts` that worked around it is removed. With the old `loadMe()` restored, the unit
  tests and the e2e test fail (`CH-002-003-break-reverts.md`).

### TD-073 — On a phone, the project page's actions overlap the bell
- Where: the top bar on a phone (`web/src/shared/layout/AppShell.vue` header, `PmPageHeader.vue`
  actions), the project page for someone who can archive (owner or admin).
- What we accepted: 2026-11-25, CH-001 part 5 (found in its screenshots, not caused by it: the
  page header and its actions are unchanged in part 5). At 375 px the row is the menu button, Back
  and Share icon-only, Edit and Archive with their words, then the bell: measured, Archive spans
  x 259–360 and the bell 321–361, so Archive covers part of the bell. The P2 walk's F2 keeps the
  phone header on one row.
- Risk: the bell is partly covered on that page for owners and admins on a phone; it can still be
  reached from other pages.
- Mitigation today: none.
- Triggered by: Pedram's ruling (options in the CH-001 part 5 report: A) Edit and Archive icon-only
  on phones, as Back and Share are, their names kept for screen readers; B) the actions wrap under
  the title on phones; C) Archive moves into a ⋯ menu on phones).
- Resolution: the chosen option, with a test at 375 that no action overlaps the bell.
- Owner: Claude Code
- Status: open
- **Closed 2026-11-25, CH-001 Pedram's look F3 (Pedram: A), `3604dc2`:** on a phone the project page's Edit and Archive show their icon only, as Back and Share do; each keeps its name as its accessible name and its tooltip (PmButton: an icon-only button's label is also its `title`). DESIGN-SYSTEM.md §12 lists the move. `slate-tabs.spec.ts` ("Pedram's look", phone) checks that Back, Edit, Share and Archive are icon-only with their names and tooltips and that none overlaps the bell or leaves the 375 screen; reverting the Archive change fails it (`CH-001-look-break-reverts.md`).

### TD-070 — e2e specs must pass in both language orders
- Where: `web/e2e/sales-share.spec.ts` lines 124 (the phone's pitch status chosen by its Spanish
  label "Enviado") and 391 (Acme chosen by its English label, English text checked)
- What we accepted: 2026-11-24, ruled by Claude in P2-06 walk 1 (review deviation 21). The gate
  board runs one order (desktop EN, phone ES); the swapped order, used for screenshots, fails these
  two tests.
- Risk: a test that passes in one language only hides a language fault in the other.
- Mitigation today: the board's order passes; the swapped order is run for screenshots and the two
  failures are known.
- Triggered by: the first commit of the next run.
- Resolution: both tests choose by the project's language (`intoAcme(page, es)`, labels by
  language); every e2e spec passes in both orders, checked once a run.
- Owner: Claude Code
- Status: open
- **Closed 2026-11-24, CH-001 part 0:** `sales-share.spec.ts` chooses Acme, the pitch status, the Sales tabs and the count texts by the project's language (lines 124 and 391 as named, and the tab names and counts the second test also checked in one language). The whole suite passed in both orders: desktop EN with phone ES 48 passed, 8 skipped; desktop ES with phone EN, the sales spec 9 passed, 1 skipped (the rest of that run had passed before the fix, 47 passed).

### TD-069 — Two live-ai tests failed on their first real run; cause needs a live call
- Where: `api/tests/Feature/Sicala/LiveAiTest.php` ("auto-fill reads a pitch deck…", "P2-06 DC-3…")
- What we accepted: 2026-11-24, P2-06 live-ai run 1 (12 passed, 2 failed). Without a key the
  reading and the product side were checked and found right (P2-06 review, "Live-ai run 1"); what
  the model answered was not kept, so the cause is not known.
- Risk: auto-fill may leave a logline empty that a document states; Sícala may answer a "fill in"
  request without a card.
- Mitigation today: the two tests now print the model's text, tool calls, tool runs and auto-fill's
  raw, kept and dropped fields when they fail (`7a88ba1`).
- Triggered by: Pedram's re-run of the two:
  `cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && ANTHROPIC_API_KEY_LIVE=sk-ant-… php vendor/bin/pest --group=live-ai --filter='auto-fill reads a pitch deck|P2-06 DC-3'`
- Resolution: fix what the output shows (the prompt, X3, the tool's description, or the test), or
  close if both pass and the output is kept in the review.
- Run 2 (2026-11-24): the output showed two test faults (L1, the deck's text off the page; L2, a
  project that was not the script's) and one product fault (L3, the chat-files list read as what
  Sícala can read); fixed. Closes when Pedram's run of the whole group passes.
- Owner: Claude Code
- Status: open
- **Closed 2026-11-24, P2-06 close:** run 2's output showed L1 (the deck's text off the page) and L2 (not the script's project), test faults, and L3 (the chat-files list read as what Sícala can read), a product fault; fixed in `f7998c5`. Pedram's run of the whole group at `2b08634`: 14 passed (117 assertions), 38.5 s.

### TD-047 — No Sícala navigation tool
- Where: `api/app/Domain/*/Sicala/Tools` (PHASES.md phase 1: "first tools are profile and navigation")
- What we accepted: 2026-11-14, P1-07 P15 = B. Phase 1 has six pages; a tool that links to one adds
  little. Built: profile and team tools (P1-06 C6).
- Risk: none.
- Triggered by: P2-06, Sícala's Slate tools (re-pointed 2026-11-15, P2-01 P13 = A: P2-01 builds two
  read tools only, D8).
- Resolution: an `open_page` read tool (a page the web opens as a link), with the Slate's tools.
- Owner: Claude Code
- Status: open
- **Closed 2026-11-20, P2-06 C-S7 (DC-9 = A, QC12 = A):** `open_page` offers a button to a page of a fixed list (a project and its section, the board, the projects list, Sales, the team, the company's settings or activity); never a URL from data; the stream's `tool.status.link` and the transcript carry it; tests `SalesDepthToolsTest`, `CoreTest`, `SicalaPanel.spec.ts`.

### TD-061 — No cost note for large documents in Sícala
- Where: the Sícala panel and auto-fill (`web/src/shared/sicala`, `web/src/doors/slate/ProjectAutofill.vue`); Sícala's usage screens
- What we accepted: 2026-11-18, P2-03 second re-walk. Large documents are sent whole within C1's
  budget, and nothing tells the person what that costs. A 120-page PDF is about $1.35 on a first
  turn (about 540k tokens written to the cache on Sonnet 5.5), about $0.05 a later turn while the
  cache lasts. The cache lasts 5 minutes, so a question asked after a pause pays the first-turn
  price again. A 200,000-character text document is about $0.20 first, about $0.008 cached.
- Risk: a company's monthly cap ($50) is spent faster than people expect.
- Mitigation today: the cap and the 80% warning; C1's budgets (120 pages, 400,000 characters a turn).
- Triggered by: P2-06, with Sícala's usage screens.
- Resolution: a short cost note when a large document is attached (its pages or characters, and
  roughly what a first read costs), shown before a large read, and the per-document cost on the
  usage screens. With it, P2-06's whole-document reading (Pedram's ruling, 2026-11-18):
  1. a server-side PDF text reader: a PDF with a text layer is read whole, as text, beyond the page
     limit;
  2. a scanned PDF (little or no text layer) is transcribed by AI in batches, marked as such, with
     the cost shown first;
  3. decks and visual PDFs keep the page-with-pictures route;
  4. a higher text cap, sized to a long feature script or bible, with the cost shown before a large
     read.

  Search inside documents is optional, not the main route. Tested with real client scripts for
  reading order.
- Owner: Claude Code
- Status: open
- **Closed 2026-11-20, P2-06 C-S4 (QC10 = A):** before a read over 30 pages or 50,000 characters, Sícala's panel and auto-fill show what reading the documents costs on the first message and on each next one (from the prompt cache), with the model's own prices (Haiku's long-prompt prices over 100k tokens): `DocumentCost`, `POST /company/sicala/documents/estimate`, `GET /projects/{project}/autofill/estimate`; tests `PdfRoutesTest`, `SicalaPanel.spec.ts`.

### TD-059 — No total storage quota per company
- Where: `api/app/Domain/Platform` (upload request), `config/prodmee/files.php`
- What we accepted: 2026-11-16, P2-03 (D16 a, P8 = A). A company's documents are bounded per
  project (50 MB × 20 per collection × 5 collections = 5 GB) and by the upload rate (20 document
  upload requests per person per hour; all documents are one storage collection), not in total.
- Risk: storage cost grows without a ceiling once real storage exists.
- Mitigation today: no environment exists; the per-project bound and the rate limit.
- Triggered by: the Staging phase (real storage costs), or any company above 20 GB.
- Resolution: a quota per company in settings, checked at request time, with the usage shown to
  owners.
- Owner: Claude Code
- Status: **closed 2026-11-19** (P2-05 B-S6, D-B6, C5): a quota per company (50 GB unless a platform
  admin sets another on the console), checked when an upload is asked for (documents, covers, logos
  and videos; a partner's upload counts against the owner), the use and what deleted files will free
  shown to owners and admins in company settings. `StorageQuota`, `VideoTest`.

### TD-057 — The Sícala panel shows Markdown raw
- Where: `web/src/shared/sicala/SicalaPanel.vue:313` (a reply is text with `white-space: pre-wrap`)
- What we accepted: 2026-11-15, P2-02 walk F7 (report only). Since P1-06 S5 the panel shows replies as
  plain text; there is no `v-html` and no Markdown library. The system prompt asks for "short
  paragraphs or short lists" (`SystemPrompt.php:22`), so the model often writes `**bold**` and `- `
  lists, which show raw.
- Risk: readability only; nothing unsafe (text is never parsed as HTML).
- Triggered by: the next chunk that touches the Sícala panel, P2-06 at the latest.
- Resolution: render a small safe subset (paragraphs, line breaks, bold, italic, lists, inline code)
  with our own parser building Vue nodes: no `v-html`, no new dependency, with tests that markup and
  links in a reply stay text.
- Owner: Claude Code
- Status: **Closed 2026-11-17 (P2-03 walk fix W4, O2 = A):** `formatReply` formats bold, italics,
  inline code, code blocks, lists, paragraphs and headings. It escapes the whole reply first, then adds
  attribute-free tags only; links stay plain text. Unit tests with script and attribute payloads, and
  a break-revert on the escaping (WF1).

### TD-048 — Sícala attachments moved to phase 2
- Where: the Sícala panel and `api/app/Domain/Sicala` (prototype 1323, 3599–3614)
- What we accepted: 2026-11-13, P1-06 P8 = A (recorded here in P1-07, P16 = A): attachments come
  with document collections and the virus scan.
- Risk: none; the panel has no attach button.
- Triggered by: the first document collection (phase 2, with TD-028).
- Resolution: images and PDFs as files in a collection, sent as document and image blocks.
- Owner: Claude Code
- Status: **Closed 2026-11-16 (P2-03, D11):** "Discuss with Sícala" and "Ask Sícala (N)" attach
  project documents as references; PDFs and images are sent as document and image blocks, CSV and
  XLSX as text, under C1's budgets, with the audience rule checked at every turn. The chat's
  paperclip upload and filing a chat file into a project stay with P2-06.

### TD-050 — Files have no `visibility` column yet
- Where: `company_files`, `user_files` (03-DATA-MODEL §4, "as built")
- What we accepted: 2026-11-14 (P1-07, P16 = A). Phase 1's collections (profile photo, company
  logo) need none; PHASES phase 1 named "collections, visibility".
- Risk: none for the current collections.
- Triggered by: the first document collection (phase 2).
- Resolution: a `visibility` column and its rules, with the first documents.
- Owner: Claude Code
- Status: **Closed 2026-11-16 (P2-03, D6, D13):** no `visibility` column; the audience rule in code
  (`ProjectAccess::seesDocuments`) decides per collection, for lists, links and Sícala: an external
  never sees budget documents. Share links (P2-04) add a client audience to the same rule.

### TD-053 — No "by person" or co-production filter on the board and the list
- Where: `web/src/doors/slate/ProjectFilterBar.vue`, `api/app/Domain/Slate/Services/ProjectQuery.php`
- What we accepted: 2026-11-15, P2-01 (D6). The prototype filters by people (`peopleFilterHTML`,
  2404–2443) and by co-production (2376–2401). Both need project members and partner companies,
  which P2-02 adds.
- Risk: none; the controls are not shown (no dead controls).
- Triggered by: P2-02 (project access and co-productions).
- Resolution: `filter[people][]` (every selected person on the project, the AND rule) and
  `filter[coprod]`, with the bar's two controls.
- Owner: Claude Code
- Status: **half closed, 2026-11-15 (P2-02 half 1):** the people filter is built (`filter[people][]`,
  AND, for everyone; the choices are the people on the projects you can see; D12, P9). Still open:
  the co-production filter, with half 2 (partner companies).
- **Closed 2026-11-16 (P2-02 half 2):** `filter[coprod]` (yes: shared with the company, or own with an
  active partner; no: own without one) and the bar's "Co-production" control (D12), with the people
  filter from half 1. Walked by Pedram (H23).

### TD-052 — The console's first page is empty right after the code is accepted
- Where: `web/src/shared/admin/AdminGate.vue`, the admin pages' `onMounted` loads (seen on
  `AdminCompaniesPage.vue`)
- What we accepted: 2026-11-15 (P1-07 re-walk at `6deb61a`; deferred by Pedram's decision). Right
  after the second-factor code is accepted, the Companies table is empty until the page is
  refreshed.
- Likely cause: the page requests its list when it mounts, while the gate still shows the code
  prompt. That request is refused (`403 second_factor_required`), and nothing requests the list
  again once the gate opens (`CodeForm` emits `passed`; the page is not told).
- Risk: none to data or access; the admin sees an empty table once and refreshes.
- Mitigation today: a refresh, or opening another tab and coming back.
- Triggered by: the first chunk of phase 2 (P2-01).
- Resolution: the gate renders the page only once the device has passed (so the page mounts, and
  loads, after the pass), or tells the page to load again; a web test that the list is shown right
  after the code.
- Owner: Claude Code
- Status: **closed 2026-11-15 (P2-01, D9, C4).** Both forms fixed on all seven console pages with
  one mechanism: pages load through `useAdminReady` when the console is open on the device (never
  before the code), and every console read goes through `adminStore.read`, which on
  `second_factor_required` brings the code prompt back; the page reloads once it is accepted.
  Tests: `web/src/shared/admin/td052.spec.ts` (14), the e2e step in `admin.spec.ts`.

### TD-015 — No per-device token list or revocation in the UI
- Where: `personal_access_tokens`, the profile screens (not built)
- What we accepted: 2026-11-12, P1-01 (inventory premise 5). `05-SECURITY.md` says tokens are revocable
  from the profile. Today a user can sign out the current device, and `user:disable` revokes
  everything.
- Risk: a user cannot end a session on a lost device without an admin.
- Mitigation today: tokens expire after 30 days. An admin can disable and re-enable the account (the
  re-enable command arrives with the admin screens).
- Triggered by: P1-07 (admin and account screens). Moved from "P1-04 or later" by P1-04 D9
  (2026-11-13).
- Resolution: list the user's tokens (name, created, last used) with "sign out" per device and
  "sign out everywhere".
- Owner: Claude Code
- Status: **closed 2026-11-14 (P1-07)**
- Widened 2026-11-13, P1-05 ruling C3: the sign-in history shows when, not where (TD-032). The
  device list brings the "where" (device and approximate place) in its own erasable table.
- Closing note (2026-11-14, P1-07): P1-07 S3 and S5 (D6): Settings → Security lists every signed-in device (browser and system family, country behind the load balancer, signed in, last used), with "sign out" on each and "sign out everywhere else" (`GET /me/devices`, `DELETE /me/devices/{id}`, `POST /me/devices/sign-out-others`). Tests: `DevicesTest`, `SecurityPage.spec`, e2e `admin.spec` (a second device signs the first out) and `security.spec`.

### TD-021 — Disabling an owner's account does not check the last-owner rule
- Where: `user:disable` (P1-01, `App\Domain\Identity\Actions\DisableUser`)
- What we accepted: 2026-11-12, P1-02 (plan T9). The last-owner rule guards memberships; disabling
  the **account** of a company's only owner leaves the company without a usable owner.
- Risk: a company no one can administer until a platform admin intervenes.
- Mitigation today: only Pedram runs `user:disable`; the command is rare and explicit.
- Triggered by: the platform-admin console (tenancy.md X7), which can also fix such a company.
- Resolution: `user:disable` lists the companies where the account is the last active owner and
  refuses (or requires `--force` with a named replacement owner).
- Owner: Claude Code
- Status: **closed 2026-11-14 (P1-07)**
- Closing note (2026-11-14, P1-07): P1-07 S2 (P10 = A, tenancy.md X7c): `DisableUser`, shared by `user:disable` and the console, refuses the last active owner of any company under each owned company's row lock; the console also refuses your own account and the last platform admin. Tests: `AdminUsersTest`; break-revert BR12.

### TD-022 — A member cannot leave a company on their own
- Where: members API and page (`MembershipPolicy`: nobody changes their own membership, P11 = A)
- What we accepted: 2026-11-12, P1-02, ruling C3. To leave, a member asks an owner or admin to
  disable them.
- Risk: a person stays listed in a company they no longer work with until someone acts.
- Mitigation today: owners and admins can disable anyone they manage, at once (D8).
- Triggered by: P1-07 (admin and account screens). Moved from "P1-04 or later" by P1-04 D9
  (2026-11-13).
- Resolution: a "leave company" action on the account screen, going through `OwnerGuard` (the last
  active owner cannot leave).
- Owner: Claude Code
- Status: **closed 2026-11-14 (P1-07)**
- Closing note (2026-11-14, P1-07): P1-07 S3 and S5 (P18 = A): `POST /company/leave`, any role, refused for the last active owner under the company row lock (proven with a second connection in `OwnerLockTest`); owners are notified (`member_left`). Settings → Security → Your companies has Leave for every company, externals included. Tests: `LeaveCompanyTest`, `SecurityPage.spec`, e2e `security.spec`; break-revert BR15.

### TD-032 — Sign-in history shows when, not where
- Where: `web/src/shared/activity/SignInsPage.vue`, `account_activity` (P1-05)
- What we accepted: 2026-11-13, P1-05 P3 = A and ruling C3. Sign-in rows hold no IP address, user
  agent or device: the activity tables are append-only and cannot be erased row by row, so they
  hold no personal data beyond the account id.
- Risk: a user who sees an unexpected sign-in cannot tell from where or on what device it happened.
- Mitigation today: every sign-in, failed code, lockout and sign-out is listed with its time; the
  sign-in code goes only to the account's email.
- Triggered by: P1-07 (the device list, TD-015).
- Resolution: the device list stores device and approximate place per token, in its own erasable
  table (registered in `pii-map.md`), and the history links each sign-in to it.
- Owner: Claude Code
- Status: **closed 2026-11-14 (P1-07)**
- Closing note (2026-11-14, P1-07): P1-07 S3 (P8 = A): a sign-in's activity row carries its token's id; the history shows that token's device and country while it exists, and "signed out since" after. Nothing personal is in the append-only table and no IP address is stored. Tests: `DevicesTest`, `EventsTest`.

### TD-038 — No platform-wide Sícala usage view
- Where: Settings → Sícala shows one company; personal usage has no screen yet
- What we accepted: 2026-11-14, P1-06.
- Risk: the platform's total AI spend is not visible in the app.
- Mitigation today: the usage tables can be queried; Anthropic's console shows the platform key's
  spend.
- Triggered by: P1-07 (the platform admin console).
- Resolution: a platform admin view across companies and people, and a person's own usage on
  their profile.
- Owner: Claude Code
- Status: **closed 2026-11-14 (P1-07)**
- Closing note (2026-11-14, P1-07): P1-07 S2 (tenancy.md X7d): the console's Usage page, per company and model for a month, with Prodmee's own cost (platform key) told apart. Tests: `PlatformUsageTest`.

### TD-044 — The Sícala panel is a modal dialog on desktop
- Where: `web/src/shared/sicala/SicalaPanel.vue`
- What we accepted: 2026-11-14, P1-06 (review deviation 3). On desktop the panel is a modal
  dialog: focus stays in it, and the page behind cannot be used while it is open. The plan (D12)
  and the prototype (1314–1331) have it beside the page, non-modal, so a person can read or work
  on the page while talking to Sícala.
- Risk: none for safety. The person cannot look at the page while asking about it, and closing and
  reopening the panel interrupts work.
- Mitigation today: the panel opens and closes in one click (and Escape); the conversation is kept.
- Decision open with Pedram: keep it modal, or make it a non-modal side panel (focus management,
  `aria-modal` off, the page narrowed or overlapped, `expectOverlay` updated).
- Triggered by: Pedram's answer, or P1-07 at the latest.
- Closing note (2026-11-14, P1-07): P1-07 S5 (P13 = B, Pedram; C4): on desktop the panel is not modal; the page narrows beside it and stays usable; a click on the page keeps it open; Escape and the close button close it; focus goes to the message field on opening and back to the orb on closing. Phones keep a full-screen modal. Tests: `SicalaPanel.spec` (break-revert BR19) and e2e `sicala.spec` (`expectBeside`).

### TD-026 — `files:prune` is not scheduled
- Where: `api/app/Domain/Platform/Console/PruneFilesCommand.php` (P1-04 C2)
- What we accepted: 2026-11-13, P1-04 ruling C2. The command exists, with `--dry-run` and
  `--limit`, and is tested; nothing runs it on a schedule yet.
- Risk: storage keeps the objects of abandoned uploads and replaced photos and logos (no personal
  data is exposed: the bucket is private and the rows are soft-deleted).
- Mitigation today: no environment exists; an operator can run it by hand.
- Triggered by: P1-05 (Horizon and the scheduler).
- Resolution: schedule it daily with `--limit`, log the counts, and add it to the deploy runbook.
- Owner: Claude Code
- Status: **closed 2026-11-13 (P1-05)**
- Closing note (2026-11-13, P1-05 S5, D9): `routes/console.php` runs `files:prune --limit=5000`
  daily at 03:10, on one server and without overlap; the image's new `scheduler` role runs
  `schedule:work`. Tests: `SchedulerTest`; `scripts/smoke-image.sh` runs the prunes in dry-run and
  proves two scheduler containers run a scheduled command once per minute (C5).

### TD-020 — No `mail.outbound` flag: invitation mail sends whenever a worker runs
- Where: `api/app/Domain/Tenancy/Jobs/SendInvitation.php` (and P1-01's `SendLoginCode`)
- What we accepted: 2026-11-12, P1-02, D12. Pennant arrives in P1-05; locally all mail goes to
  Mailpit.
- Risk: none while no environment exists. On staging, mail would go to real addresses as soon as a
  mail driver is configured.
- Mitigation today: no environment; `MAIL_MAILER` points at Mailpit locally.
- Triggered by: P1-05 (Pennant), and before any environment gets a real mail driver.
- Resolution: a `mail.outbound` flag, default off (STANDARDS §2.7), checked by every mail job.
- Owner: Claude Code (P1-05)
- Status: **closed 2026-11-13 (P1-05)**
- Closing note (2026-11-13, P1-05 S3, D7, conditions C1 and C2): the global flag `mail.outbound`
  (Pennant, database store) is on for `APP_ENV=local` and off elsewhere. A `MessageSending`
  listener (`App\Support\Mail\OutboundMailGate`) stops every message while it is off; only
  `LoginCodeMail` is exempt, by its class and a marker header that is stripped before sending. If
  the flag cannot be read, mail is not sent and the failure is logged (C1). `feature:set` changes
  it and records `flag.changed`. Tests: `FeatureFlagsTest`.

### TD-011 — Login and company events in the application log, not the activity log
- Where: `api/app/Domain/Identity/Actions/{IssueLoginCode,AttemptLogin,DisableUser}.php`,
  `LogoutController`
- What we accepted: 2026-11-12, P1-01, D15. `auth.code.requested`, `auth.code.ignored`,
  `auth.login.succeeded`, `auth.login.failed`, `auth.login.locked`, `auth.logout` and
  `auth.user.disabled` go to the application log (stderr in the image), with `user_id` or
  `email_hmac`, never the code or the raw email.
- Risk: no queryable audit trail of sign-ins until P1-05; logs rotate.
- Mitigation today: structured log lines with stable event names, easy to move.
- Triggered by: P1-05 (activity log).
- Widened 2026-11-12, P1-02 (D12): company events go to the same log with ids and `email_hmac`
  only: `company.created`, `company.updated`, `company.access.denied`, `company.member.role_changed`,
  `company.member.disabled`, `company.member.enabled`, `company.invitation.created`, `.sent`,
  `.resent`, `.revoked`, `.accepted`, `.accept_refused`, `.mail.skipped`.
- Resolution: record the same events in `activity_log` (05-SECURITY "Audit"); keep the log lines.
- Owner: Claude Code (P1-05)
- Status: **closed 2026-11-13 (P1-05)**
- Closing note (2026-11-13, P1-05 S1–S2, D3): sign-ins, failed sign-ins (for an existing account
  only), lockouts, sign-outs and disabled accounts go to `account_activity`; company, invitation and
  membership events go to `company_activity`; global flag changes to `platform_activity`. Each row is
  written in the action's own transaction by `Platform\Services\Activity`, holds ids and a
  schema-checked set of properties (no names, emails or free text), and the database refuses
  UPDATE, DELETE and TRUNCATE (triggers). The application log lines are kept. Tests:
  `EventsTest` (one per event), `ActivityTest`, `ActivityArchTest`.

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
  path is set in Terraform at the Staging phase.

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

