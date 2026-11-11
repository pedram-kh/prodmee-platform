# 05 — Security and privacy

Status: v1 · 2026-11-11 · Owner: Claude (CTO)

## Authentication

- Passwordless email codes: 6 digits, hashed, 10-minute expiry, single use, 5 attempts, new request
  invalidates old codes. Responses never reveal whether an email exists.
- Rate limits: code request 6/min per IP and 3/10 min per email; verify 10/min.
- Sanctum tokens, one per device, revocable from the profile; all revoked on disable.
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
