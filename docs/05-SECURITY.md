# 05 — Security and privacy

Status: v1.1 · 2026-11-13 (P1-04: uploads, images, profiles) · Owner: Claude (CTO)

## Authentication

- Passwordless email codes:
  - 6 digits, 10-minute expiry, single use, 5 attempts; a new request invalidates (deletes) older
    codes.
  - Stored as `HMAC-SHA256(APP_KEY, email|code)`, which binds the code to its email and resists
    brute force from a database leak.
  - Only existing, non-disabled accounts get a code; there is no self sign-up.
- **Responses never reveal whether an email exists** (P1-01):
  - The code request runs no query and no hashing. It queues one job and returns the same `202`
    for every email; tests count the queries and compare bodies.
  - Every verify failure is the same `422 invalid_code`; the real reason is only logged.
  - Honest limit: verify timing (TD-017).
- Rate limits: code request 6/min per IP and 3/10 min per email; verify 10/min. Limiter keys hold an
  HMAC of the email, never the address or a plain hash. Per-IP limits need trusted proxies behind the
  load balancer (TD-010).
- Sanctum bearer tokens:
  - One per device, valid 30 days from sign-in (`expires_at`, plus a global 30-day cap).
  - Logout revokes the current token; disabling an account revokes all of them, and a disabled
    user's token is refused anyway.
  - Revocation from the profile arrives later (TD-015).
  - Token ids are UUIDv7, and a malformed token gets `401`, never a database error.
- **Web token storage:** `localStorage` (P1-01 P2 = A), protected by the Content-Security-Policy
  below and the 30-day lifetime. Cookie mode is revisited when the domain is decided (TD-012).
- **Login events** are logged with `user_id` or `email_hmac`, never the code or the raw email: code
  requested or ignored, login succeeded, failed or locked, logout, account disabled. They move to
  the activity log in P1-05 (TD-011).
- Known limit: someone who knows an email can burn its attempts (TD-014).
- Platform admins use the same login plus a second factor (TOTP), added in phase 1.

## Authorization

Tenancy scope, then policy, then resource grants (architecture §8). Every gate has negative tests and
break-reverts (`STANDARDS.md` §3, §4.1). Responses use `404` for resources outside the user's reach.

**Tenancy as built (P1-02):**
- `App\Support\Tenancy\BelongsToCompany` on every company-owned model: a global scope that throws
  `NoCurrentCompany` with no current company; `company_id` filled on create, a different one
  refused, never changed afterwards.
- The current company is set only by the setters in `docs/security/tenancy.md`:
  - `SetCurrentCompany` from `X-Company`, after checking an active membership in an active company,
    on every request, before route-model binding;
  - `WithCompany` on every job: a job's own declared company, or explicitly none (a job never
    inherits the request's company, even when run synchronously);
  - `runAs` in commands and in the one allowlisted cross-tenant action.
- Arch tests read `tenancy.md`: no scope bypass, raw SQL on a company table, or setter call outside
  the listed files; every `company_id` NOT NULL and leading an index; the trait if and only if the
  column.
- Policies decide roles (owner, admin, member, external); a company keeps at least one active owner,
  checked under a `FOR UPDATE` lock on the company row.
- Postgres row-level security is deferred to the Staging chunk (TD-019).

**Invitations (P1-02):**
- A 256-bit random token, generated inside the queued mail job; only its SHA-256 is stored, so the
  plain token never sits in the database or the queue.
- 14 days, single use (a conditional `UPDATE`), bound to the invited email (the signed-in account
  must match). Resend issues a new token and kills the old one.
- At accept time the inviter must still be an active member allowed to grant the role (ruling C1).
- Inviting answers the same whether or not the email has an account; a new account is created as
  `invited`. Honest limit: creating an account costs one more insert, an authenticated and
  rate-limited admin action, so the timing is not equalised.
- The web page sends no referrer (`<meta name="referrer" content="no-referrer">`, ruling C2) and
  removes the token from the address bar before calling the API.
- Limits: 30 sends per company per hour, one resend per invitation per 10 minutes.

## Data protection

- In transit: HTTPS everywhere (ACM), HSTS. At rest: RDS and S3 encryption, S3 buckets private.
- Secrets in Secrets Manager; company API keys encrypted with Laravel encryption, write-only in the UI
  (last 4 shown).
- Uploads (since P1-04):
  - per collection: allowed types (JPEG, PNG, WebP; no SVG), a byte limit (photo 8 MB, logo 2 MB),
    40 MP and 8,000 px a side; 20 upload requests per user per hour;
  - the browser posts to storage with a **POST policy** bound to the server-built key, the declared
    type and the size range; the API then checks the object exists, its size, and its magic bytes
    (the stored Content-Type is only the uploader's claim);
  - images are decoded and re-encoded by the worker (EXIF, GPS and anything appended are dropped);
    the original is deleted;
  - keys never contain client input; the browser never sees a key, only signed URLs;
  - image URLs are presigned GETs with a forced `image/webp`, `inline`; valid 15 minutes, stable
    within 5-minute windows; never logged; pages send no referrer;
  - a file the viewer may not see answers 404; company files are behind the company scope;
  - the bucket's CORS rule allows the web origins only (`storage:cors`; staging TD-007), and the
    CSP adds the storage origin to `img-src` and `connect-src` only (`VITE_STORAGE_ORIGIN`).
- Profiles (since P1-04): `public` is visible to anyone signed in; `private` (the default) only to
  the owner and, through the company route, to members of a company both are active in (externals
  excluded). Links must be https; headline and bio are rendered as text.
- Web app: Content Security Policy, no inline scripts, `X-Frame-Options: DENY`, no secrets in the bundle.
  Since P1-01 the production build carries `default-src 'self'; script-src 'self'; style-src 'self';
  img-src 'self' data:; font-src 'self'; connect-src 'self' [API origin]; base-uri 'self';
  form-action 'self'; object-src 'none'` as a meta tag (checked by `scripts/smoke-web.sh`). The
  Staging chunk sends it as a header, with `frame-ancestors` (TD-013).
  Since P1-03:
  - fonts are self-hosted and never inlined as `data:` URIs;
  - no static inline styles (lint);
  - `smoke-web.sh` fails on any remote URL or inlined font in the build;
  - the end-to-end suite fails a test on any CSP violation.

  The page also sends no referrer (`<meta name="referrer" content="no-referrer">`, P1-02 C2).
- API CORS: only the configured web origins (`CORS_ALLOWED_ORIGINS`), no credentials (since P1-01).

## Audit

`activity_log` records: logins, membership and role changes, invitations, access grants, share and
showcase changes, stage moves, greenlight votes and decisions, offers and deal decisions, file
deletions, API-key changes, flag changes, Sícala tool runs.

## Personal data

- Every personal-data column is listed in `docs/security/pii-map.md`; a test fails on unregistered
  user-linked columns.
- Export: a user can download their data. Erasure: an account can be erased; content keeps a neutral
  author ("Deleted user") where others depend on it (deals, votes, comments).
- Writer and crew profiles are public only as far as the user chooses (`profiles.visibility`).

## AI

- Sícala tools run as the user (`STANDARDS.md` §3.5); tool inputs are validated like API requests.
- Prompts never contain another company's data; retrieval tools are tenancy-scoped.
- Documents sent to the model are only ones the user can access. Uploaded content is treated as data,
  not instructions, in the system prompt.
- Usage caps per company; rate limits per user.

## Honest limits (to state to customers)

No external penetration test yet; no SOC 2; restore rehearsed on staging only until phase 8.
