# 05 — Security and privacy

Status: v1 · 2026-11-11 · Owner: Claude (CTO)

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

## Data protection

- In transit: HTTPS everywhere (ACM), HSTS. At rest: RDS and S3 encryption, S3 buckets private.
- Secrets in Secrets Manager; company API keys encrypted with Laravel encryption, write-only in the UI
  (last 4 shown).
- Uploads: allowed types and size limits per collection, content type checked server-side, keys never
  built from raw user input.
- Web app: Content Security Policy, no inline scripts, `X-Frame-Options: DENY`, no secrets in the bundle.
  Since P1-01 the production build carries `default-src 'self'; script-src 'self'; style-src 'self';
  img-src 'self' data:; font-src 'self'; connect-src 'self' [API origin]; base-uri 'self';
  form-action 'self'; object-src 'none'` as a meta tag (checked by `scripts/smoke-web.sh`). The
  Staging chunk sends it as a header, with `frame-ancestors` (TD-013).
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
