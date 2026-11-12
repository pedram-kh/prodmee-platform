# P1-01 inventory — accounts and login by email code

Status: v1 · 2026-11-12 · Author: Claude Code · Chunk: P1-01

PROD-DATA RISK: NONE — read-only reading of the old platform and package sources, plus experiments in
a throwaway scratch copy of `api/` outside the repository. No environment exists.

HEAD at start: `53f0cfc` (`P0-03: CI run recorded`) = `origin/main`. Work branch: `chunk/p1-01-login`.

## Method

- **Old platform:** read-only, no `.env` opened. Paths are relative to
  `content.prodmee/prodmee-slate-api/`.
- **Sanctum and Scramble:** I installed `laravel/sanctum` v4.4.0 into a throwaway copy of `api/` (made
  with `git archive`) in the session scratchpad. I read its migration and token code, and exported a
  Scramble spec for two probe routes there. Nothing from the scratch copy is in the repository.

---

## I1 — The old login flow, step by step

| Step | Old behaviour (path:line) | Keep / change |
|---|---|---|
| Routes | `POST /api/auth/request-code` with `throttle:6,1`; `POST /api/auth/verify-code` with `throttle:10,1` (`routes/api.php:22-23`). The default `throttle` keys by IP for guests | **Change:** move under `/api/v1`. Add the per-email limit, 3 per 10 minutes (D6), which the old code lacks |
| Normalise the email | `strtolower(trim(...))` (`AuthController.php:24`, `:61`); look up with `whereRaw('lower(email) = ?')` (`:26`, `:80`) | **Keep** normalising. Store lowercased (data model §2) and use a unique index on `email`, so no `lower()` is needed at query time |
| Who gets a code | Only users with status `active` or `invited` (`AuthController.php:26-28`) | **Keep** (D4: existing, not disabled) |
| Code generation | `random_int(0, 10^6 - 1)`, left-padded to 6 digits (`:31-33`). Settings: 10-minute TTL, 5 attempts, 6 digits (`config/slate.php:93-95`) | **Keep** the CSPRNG and the numbers (D3) |
| Earlier codes | **Hard-deleted** on a new request (`:36`) | **Keep**, as ruled (MIGRATION-PLAN M6) |
| Storage | `code_hash = Hash::make($code)`, which is bcrypt (`:40`); `expires_at = now + 10 min` (`:41`). Table: `id` bigint, `email` indexed, `code_hash`, `attempts` tinyint, `expires_at`, `consumed_at?`, timestamps (`…create_slate_schema.php:23-31`) | **Change** the hash (tracked item T3 in the plan) and the keys to UUIDv7 |
| Sending | `Mail::to($email)->send(...)` **inline, and only when the user exists** (`:44`) | **Change** (D4). An inline send plus a bcrypt hash happen only for known emails, so the response time reveals whether an account exists. The email-existence oracle is gone only if the HTTP request does the same work in both cases (I4) |
| Response | Always `200 {"message": "If that email is registered, a sign-in code has been sent."}` (`:47-49`) | **Keep** the identical answer. Shape it as our envelope (`202`, plan P4) |
| Verify | Takes the latest unconsumed code for the email (`:63-66`). If none, or not usable → `422 "That code is invalid or has expired."` (`:68-70`). Increments `attempts` **before** comparing (`:72`). Wrong code → `422 "Incorrect code."` (`:74-76`) | **Change:** the two messages differ. A known email with a wrong code says "Incorrect code" and an unknown email says "invalid or expired", so **verify leaks which emails exist**. That contradicts `05-SECURITY.md` ("Responses never reveal whether an email exists"). The new flow gives one answer for every failure. **Keep** counting the attempt before comparing |
| Usable check | Not consumed, not expired, `attempts < max_attempts` (`LoginCode.php:19-24`) | **Keep.** The 6th attempt fails even with the right code |
| Consume | `update(['consumed_at' => now])` after a successful compare (`:78`). Not atomic: two parallel verifies with the right code could both pass | **Change:** a conditional update (`… where consumed_at is null`), and only the request that changes exactly one row wins |
| Disabled user | Checked **after** consuming the code; answers `403 "This account is disabled."` (`:80-83`) | **Change:** disabled users never get a code (D4). If one is disabled between request and verify, the answer is the same generic failure, not a distinct 403 |
| Activate | `status = active`, `email_verified_at ??= now`, `last_login_at = now` (`:85-89`) | **Keep** (D7) |
| Token | `createToken('spa')` (`:91`). `config/sanctum.php:53` `expiration => null`: **tokens never expire** | **Change:** a token lifetime (plan P1) |
| `me` / `logout` | `me` returns `id, name, email, role, type` (`:99-122`). `logout` deletes the current token (`:104-108`) | **Keep** logout. `me` returns the new fields (no `role`; `platformRole`) |
| Mail | Subject `Your Sicala sign-in code: <code>` (`LoginCodeMail.php:21`). The code is in the subject, so it is visible on lock screens and in notification previews. HTML only, English only (`resources/views/mail/login-code.blade.php:1-21`) | **Change:** EN/ES by `users.locale` (D9), plus a text part. Keeping the code in the subject is a convenience trade-off, decided in the plan (T4) |
| Tests | Unknown email → 200 and no code (`tests/Feature/ApiFlowTest.php:33-36`); full login (`:45-60`); wrong code (`:67-76`). PHPUnit on SQLite | **Replace** with Pest on Postgres (D14) and the negative tests D3–D7 need |

## I2 — Sanctum with UUID users on Laravel 13

- **Package:** `laravel/sanctum` v4.4.0 (2026-11-02). Requires `illuminate/database
  ^11.0|^12.0|^13.0`. MIT, not archived, pushed 2026-11-11. **A new runtime dependency** (for
  clearance).
- **UUIDv7 keys:** Laravel 13's `HasUuids` generates `Str::uuid7()`
  (`vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/HasUuids.php:16-18`). The
  `User` model uses `HasUuids`, and `users.id` is `uuid`.
- **The token table** (`vendor/laravel/sanctum/database/migrations/…create_personal_access_tokens_table.php`):
  `$table->id()` (bigint, line 15), `morphs('tokenable')` (bigint owner, line 16), `token` string 64
  unique (line 18), `expires_at` nullable and indexed (line 21). For UUID users:
  - `uuidMorphs('tokenable')` is required.
  - For the token's own `id`, the data model's convention (UUIDv7 on every table, §1) needs a custom
    `PersonalAccessToken` model with `HasUuids`, registered with `Sanctum::usePersonalAccessTokenModel`
    (plan P5).
- **A 500 hidden in the token lookup.** `PersonalAccessToken::findToken()` splits the bearer token on
  `|` and calls `static::find($id)` with whatever comes before it (`src/PersonalAccessToken.php:58-69`).
  With a `uuid` key on Postgres, a bearer token like `abc|xyz` makes Postgres raise "invalid input
  syntax for type uuid". **The answer is a 500, not a 401.** The custom model must check that the
  part before `|` is a UUID before querying. A negative test covers it in the plan.
- **Expiry:** `HasApiTokens::createToken($name, $abilities, $expiresAt)` stores a per-token
  `expires_at` (`src/HasApiTokens.php:60-72`). The guard also has a global `expiration` in minutes
  since `created_at`, and checks both (`src/Guard.php:128-129`).
- **`last_used_at` is written on every authenticated request** (`src/Guard.php:167-171`). That is one
  `UPDATE` per API call. Acceptable now; noted as tracked item T6 in the plan.
- **Guard:** `auth:sanctum` with bearer tokens only. No cookie or "stateful" SPA mode (D8; plan P2).

## I3 — Rate limits with Redis, and how to test them

- Laravel's `RateLimiter` counts in the default cache store: `CACHE_STORE=redis` locally and in
  production; tests use `array` (`api/phpunit.xml:32`).
- Named limiters (`RateLimiter::for(...)` in a service provider) can return **several** limits. A
  request is refused when any of them is exhausted:
  - **Code request:** `Limit::perMinute(6)->by('ip:'.$ip)` and
    `Limit::perMinutes(10, 3)->by('email:'.hash('sha256', $normalisedEmail))`. The email is hashed so
    raw addresses never sit in Redis keys. The per-email limit counts unknown emails too, so a `429`
    reveals nothing about existence.
  - **Verify:** `Limit::perMinute(10)->by('ip:'.$ip)`.
- The response is `429` with `Retry-After`. Our error envelope comes from the exception handler (plan
  P4).
- **Testing:** send N allowed requests, then expect the N+1th to get `429`. Then
  `$this->travel(10)->minutes()` and expect it to pass again; the array store respects time travel.
  The IP is set with `withServerVariables(['REMOTE_ADDR' => …])`, so the per-IP and per-email limits
  can be tested separately.
- **Behind the load balancer** (Staging chunk), `$request->ip()` is the balancer's address until
  trusted proxies are configured (TD-010). Every user would then share one IP bucket, so TD-010 must
  land with or before the first deploy.

## I4 — Identical response and timing for known and unknown emails

- The old flow did different work per case (I1, "Sending"). The reliable fix is **to do the same work
  in the request whatever the email**:
  1. Validate the email format.
  2. Apply the rate limits.
  3. Dispatch one queued job, `SendLoginCode`, carrying the normalised email.
  4. Return the same constant `202` body.
- **No database query and no hashing happen in the request.** The job (asynchronous, after the
  response) looks the user up, creates and hashes the code, and sends the localized mail. For an
  unknown or disabled email it does nothing but log a hashed-email event.
- **Testing it without a stopwatch** (timing tests are flaky):
  - **(a)** With `Queue::fake()`, known, unknown and disabled emails each produce the same status,
    the byte-identical body, and exactly one `SendLoginCode` job.
  - **(b)** With `DB::listen`, the request runs **zero** database queries in every case. If no query
    and no hash happen in the request, the request can't time differently.
  - **(c)** The job itself is tested separately: a known user gets a code row and a rendered mail;
    unknown or disabled get none.
- Residual timing differences are in the queue worker, not the HTTP response, and only the attacker's
  own inbox would observe them.
- The queue payload (Redis) contains the email for a few seconds. Personal data in transit, noted in
  the PII map.

## I5 — How Scramble documents authenticated routes and errors

Exported from the scratch copy with two probe routes and a global bearer scheme, added by a document
transformer.

| Probe | Spec result |
|---|---|
| Global security | `"security": [{"http": []}]` and `components.securitySchemes.http = {type: http, scheme: bearer}` |
| `POST` with a FormRequest, `@unauthenticated` docblock, `throttle` | `security: []` (public). Responses `202` and **`422` → `#/components/responses/ValidationException`**. **No `429`** |
| `GET` with `auth:sanctum` | Inherits the global bearer. Responses `200` and **`401` → `#/components/responses/AuthenticationException`** |
| The existing `/health` | **Inherits the bearer requirement**, so it is wrongly documented as authenticated. `/health` and `/live` must get `@unauthenticated` |

The generated error schemas are **Laravel's default shapes**: `ValidationException = {message,
errors{field: [string]}}` and `AuthenticationException = {message}`. **They are not** the envelope in
`04-API-DESIGN.md`, `{ "error": { "code", "message", "fields" } }`. Laravel itself renders those
default shapes too. P1-01 is the first chunk that returns errors, so the plan has to make the handler
and the spec agree (plan P4).

---

## Premises overturned or qualified

1. **"Responses never reveal whether an email exists"** (`05-SECURITY.md`) was false on the old
   platform in two places:
   - **Timing:** the request did a synchronous send and bcrypt only for known emails
     (`AuthController.php:40-44`).
   - **Verify messages:** "Incorrect code" vs "invalid or expired" (`:69`, `:75`).

   The plan fixes both by design and tests both (I4).
2. **The error envelope in `04-API-DESIGN.md` does not exist yet.** Laravel and Scramble produce
   `{message, errors}`. It must be built and documented in this chunk (P4), or the web client and
   later chunks will be written against the wrong shape.
3. **Sanctum's standard table is not UUID** (I2), and its token lookup can turn a malformed token
   into a 500 on Postgres UUID keys. The data model says "Sanctum standard" for
   `personal_access_tokens`; the plan proposes UUIDv7 keys with a guarded lookup (P5).
4. **Old tokens never expired** (`config/sanctum.php:53`). `05-SECURITY.md` says nothing about a
   lifetime. P1 proposes one.
5. **`05-SECURITY.md` says tokens are "revocable from the profile".** The profile screen is P1-04 or
   later, so P1-01 offers logout (the current token) and disable (all tokens). A tech-debt row
   tracks per-device revocation in the UI.
6. **Per-IP rate limits depend on trusted proxies** behind the balancer (I3). TD-010 has to land in
   the Staging chunk before the first deploy, not after.
7. **`config/auth.php` still names `App\Models\User`** (P0-01 T5). It becomes
   `App\Domain\Identity\Models\User`, and the P0-01 note closes.
8. **`/health` and `/live` will be documented as authenticated** as soon as a global bearer scheme
   exists (I5). They need `@unauthenticated`, which the plan's spec test asserts.
9. **Tests use `QUEUE_CONNECTION=sync`,** so jobs run inline in tests. That helps the mail tests, but
   it means the "request does no work" property needs `Queue::fake()` and a query counter (I4).
