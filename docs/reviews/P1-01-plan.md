# P1-01 Accounts and login by email code — plan

Status: Cleared 2026-11-12 (rulings below) · Author: Claude Code · Mode A (schema, routes,
validation, authentication, outbound email, queued job, translation keys, new dependency)
Inventory: `docs/reviews/P1-01-inventory.md`

## What we are building and why

- **What it does:** After this chunk, a person who has an account can sign in:
  1. They type their email on the login page.
  2. They receive a 6-digit code by email (in English or Spanish).
  3. They type it, and they are in.
  4. They see a simple home page with their name, a language switch and a "sign out" button.

  Accounts are created by you with a command (`user:create`); there is no self sign-up. Every other
  part of the API now requires being signed in, except the status routes.
- **How it works:**
  - The API stores accounts (`users`), short-lived codes (`login_codes`, only a scrambled form of each
    code is kept) and sign-in tokens (`personal_access_tokens`).
  - Asking for a code always gets the same answer, instantly, whether or not the email has an
    account. The real work (find the account, make the code, send the mail) happens a moment later in
    the background. So nobody can use the login page to discover who has an account.
  - A code works once, for 10 minutes, with 5 tries. A new request cancels older codes.
  - A correct code returns a token, which the web app sends with every request. Signing out deletes
    that token. Disabling an account deletes all of them.
- **Why this way:**
  - **The answer is the same, and so is the timing.** The old platform answered the same text but
    took longer for real accounts, and its verify step said "Incorrect code" only for real accounts
    (inventory I1). Both leaked who has an account.
  - **Tokens rather than cookies.** They work the same for the web app and, later, other clients, and
    they avoid cookie-domain decisions before the domain is chosen (P2).
  - **Codes rather than passwords.** No password to leak or reset; this is ported from the old
    platform, which you already use.
- **What it does not do yet:**
  - No companies, roles or invitations (P1-02).
  - No profiles or photos (P1-04).
  - No second factor for platform admins (P1-07).
  - No self sign-up (a flag for writers and crew, later).
  - No device list (the profile, P1-04+).
  - No activity log (P1-05): login events go to the application log for now.
  - The page looks plain (the design system is P1-03).
- **Risk:**
  - PROD-DATA RISK: NONE (line below).
  - Authentication mistakes are the main risk. Every rule has a negative test and a break-revert.
  - One new runtime package (Sanctum, Laravel's own).

PROD-DATA RISK: NONE — no environment exists; three new empty tables; no migration writes a row; the
`user:create` command writes one row only when run, and has `--dry-run`.

## Locked decisions (copied from the kickoff)

- **D1:** branch `chunk/p1-01-login`, nothing pushed until cleared.
- **D2:** `app/Domain/Identity`; tables exactly as `03-DATA-MODEL.md` §2 (`users`, `login_codes`,
  `personal_access_tokens`, Sanctum with a UUID owner); UUIDv7 keys; no profiles; any difference is a
  plan question.
- **D3:** a code is 6 digits, hashed, valid 10 minutes, single use, 5 attempts; a new request
  invalidates earlier codes (hard delete); verify returns a bearer token and the user.
- **D4:** no self sign-up; codes only for existing, non-disabled users; the request answers the same
  way, in about the same time, for every email; the mail is sent on the queue.
- **D5:** `php artisan user:create --email= --name= [--platform-admin] [--dry-run]`.
- **D6:** request 6/min per IP and 3 per 10 min per email; verify 10/min.
- **D7:** request, verify, logout (current token), `GET /me`, `PATCH /me` (name, locale); disabling
  revokes all tokens; the first login sets `invited → active` and `email_verified_at`.
- **D8:** token lifetime = P1, web storage = P2, bearer tokens unless there is a reason not to.
- **D9:** the login mail in EN/ES by locale, rendered for real in tests, caught by Mailpit locally;
  queue on Redis with `queue:work` (Horizon in P1-05).
- **D10:** auth required except an explicit public allowlist (test replaces `RoutesTest`);
  domain-boundary arch rules replace "app/Domain is empty".
- **D11:** a CORS allow-list (closes TD-005).
- **D12:** every new column in `pii-map.md`, plus the unregistered-column test.
- **D13:** web: login page (email, then code), auth store, route guard, minimal home (name, language,
  logout); the status page moves to `/status`; EN/ES; plain.
- **D14:** old code is reference only; ported logic gets new Pest tests on Postgres and passes
  Larastan.
- **D15:** login events go to the application log; a tech-debt row moves them to the activity log in
  P1-05.
- **D16:** no companies, invitations, profiles, second factor, sign-up or other features.

## Dependencies (for clearance)

- **API runtime:** `laravel/sanctum` `^4.4` (locked to 4.4.0; Laravel's own package; inventory I2).
- **No new npm packages.** The web app uses the generated client, with an Orval custom-fetch hook
  that adds the bearer header (S8).

## API surface

| Method and path | Auth | Request | Success | Failure |
|---|---|---|---|---|
| `POST /api/v1/auth/login-code` | public | `{ "email" }` | `202 {"data":{"status":"accepted"}}`, identical for every email | `422 validation_failed` (bad format), `429 rate_limited` |
| `POST /api/v1/auth/login` | public | `{ "email", "code" }` | `200 {"data":{"token","tokenType":"Bearer","expiresAt","user":{…}}}` | `422 invalid_code`, one generic message for every reason; `429` |
| `POST /api/v1/auth/logout` | bearer | — | `204` | `401` |
| `GET /api/v1/me` | bearer | — | `200 {"data": user}` | `401` |
| `PATCH /api/v1/me` | bearer | `{ "name"?, "locale"? }` | `200 {"data": user}` | `401`, `422` |

The user resource is `{ id, email, name, locale, platformRole }`. Status is internal: only active
users can sign in. Paths are plan question P3; the error shapes are P4.

## Sub-steps (each one ends green on its own)

### S1 — Platform groundwork (no Identity code yet)

- **Error envelope (P4):** the exception handler renders every `api/*` error as
  `{ "error": { "code", "message", "fields"? } }`:
  - `422 validation_failed` (with `fields`), `401 unauthenticated`, `403 forbidden`,
    `404 not_found`, `405 method_not_allowed`, `429 rate_limited` (plus `Retry-After`).
  - Anything else: `500 server_error`, with no details unless `APP_DEBUG`.
- **Scramble:** a global bearer scheme; `@unauthenticated` on `/health` and `/live`; exception
  extensions so the spec documents the envelope, not Laravel's default; `429` on throttled routes.
- **CORS (D11):** `config/cors.php` with `allowed_origins` from `CORS_ALLOWED_ORIGINS` (default
  `http://localhost:5180`), `paths api/*`, no credentials (bearer). TD-005 closed.
- **Backend translations:** `lang/en/*.php` and `lang/es/*.php`, plus a parity test.
- **Arch and route tests (D10):**
  - `RoutesTest` becomes `PublicRoutesTest`: every route has `auth:sanctum` unless it is in the
    public allowlist (today `/health` and `/live`).
  - The "app/Domain is empty" test becomes the domain-boundary rule (STANDARDS §5.1).
- **Green when:** all existing gates pass, plus the new tests in S1.

### S2 — Identity schema and models (D2, D12)

- **Install Sanctum.** Its migration is replaced by our own, with UUIDv7 `id` (P5) and
  `uuidMorphs('tokenable')`.
- **Migrations (structure only):**
  - `users`: `id uuid` and the columns of data model §2.
    - `email` unique, with a DB check `email = lower(email)`.
    - Checks on `platform_role` (`none`, `admin`), `status` (`invited`, `active`, `disabled`) and
      `locale` (`en`, `es`, `pt`, `fr`).
    - Timestamps.
  - `login_codes`: `id uuid`, `email` indexed, `code_hash`, `attempts` smallint default 0,
    `expires_at`, `consumed_at?`, timestamps.
  - `personal_access_tokens`: `id uuid`, `tokenable` uuid morph, `name`, `token` unique, `abilities`,
    `last_used_at?`, `expires_at?` indexed, timestamps.
- **Models:**
  - `App\Domain\Identity\Models\User` (`HasUuids`, `HasApiTokens`, `Notifiable`, enums for role,
    status and locale).
  - `LoginCode`.
  - `PersonalAccessToken`: extends Sanctum's. `findToken()` returns `null` unless the id part is a
    UUID (inventory I2).
- **`config/auth.php`** points at the new `User` (P0-01 T5 closed). `UserFactory` added.
- **PII:** every new column goes in `pii-map.md`, plus the coverage test (P7).
- **Green when:** migrations run on Postgres, plus the schema, PII and token-guard tests.

### S3 — Commands (D5, P6)

- `user:create --email= --name= [--platform-admin] [--locale=en] [--dry-run]`:
  - validates the email and refuses a duplicate (exit 1);
  - creates an `invited` user and prints a summary;
  - `--dry-run` writes nothing and prints what it would do.
- `user:disable --email= [--dry-run]` (if P6 = A): calls the `DisableUser` action, which sets
  `disabled` and deletes all of the user's tokens in one transaction.
- Commands live in `app/Domain/Identity/Console`.
- **Green when:** the command tests pass.

### S4 — Requesting a code (D3, D4, D6, D9)

- **`POST /api/v1/auth/login-code`.** A form request normalises (trims, lowercases) and validates the
  email. The `login-code` limiter applies. Then it dispatches `SendLoginCode` and returns the constant
  `202`. **No database query and no hashing in the request** (inventory I4).
- **Job `SendLoginCode`** (queue `default`, Redis):
  1. Looks the user up; returns, after logging, if the user is missing or disabled.
  2. Deletes earlier codes for the email, creates a 6-digit code with `random_int`, and stores its
     HMAC (T1) with a 10-minute expiry.
  3. Sends `LoginCodeMail` in the user's locale.
- **`LoginCodeMail`:** markdown, with HTML and text parts, in EN and ES. Subject per P8.
- **Limiters:** `login-code` = 6/min per IP plus 3 per 10 min per email hash; `login` = 10/min per IP
  (D6, T2).
- **Logging (D15):**
  - `auth.code.requested` (with `user_id`, or `email_sha256` for unknown emails);
  - `auth.code.ignored` (unknown or disabled).
- **Green when:** the S4 tests pass, and locally the mail shows up in Mailpit (`localhost:8030`) with
  `queue:work` running.

### S5 — Verifying, tokens, me (D3, D7, P1)

- **`POST /api/v1/auth/login`:**
  1. Finds the latest unconsumed code for the email and counts the attempt first.
  2. Rejects the code if it is expired, consumed, has 5 attempts already, or does not match
     (`hash_equals`).
  3. Consumes it atomically, with `UPDATE … WHERE consumed_at IS NULL` affecting exactly one row
     (T3).
  4. Requires the user to exist and not be disabled.
  5. Activates an `invited` user, sets `email_verified_at` and `last_login_at`.
  6. Issues a token named `web` that expires per P1.

  **Every failure gives the same `422 invalid_code`** (T7).
- **Logging:**
  - `auth.login.succeeded` (`user_id`);
  - `auth.login.failed` (`email_sha256`, reason category, never the code);
  - `auth.login.locked` (the attempt that reaches 5).
- **`logout`** deletes the current token. **`GET /me`** and **`PATCH /me`**: name 1–120 characters;
  locale in the active set `en`, `es`. Other fields are rejected.
- **Green when:** the S5 tests pass.

### S6 — Contract

- Regenerate the spec and the client. `OpenApiTest` gains assertions for the five auth routes (errors
  in our envelope, public vs bearer). `scripts/check-contract.sh` is clean.
- **Green when:** api, web and contract gates pass.

### S7 — Image smoke

- `scripts/smoke-image.sh` gains a check: `GET /api/v1/me` without a token answers `401` in the error
  envelope.
- `migrate` now creates the three tables. Locally it uses a dedicated database, `prodmee_smoke`
  (created by the Compose init script), so it doesn't share `prodmee_test` with Pest. This resolves
  P0-03 honest limit 9.
- **Green when:** the image builds and both smoke scripts pass.

### S8 — Web (D13, P2)

- **`src/api/http.ts`:** the Orval custom fetch (`override.mutator`). It adds `Authorization: Bearer`
  from the auth store, and on any `401` clears the session and sends the user to `/login` (T9). This
  is the only network code; ESLint still blocks `fetch` elsewhere.
- **Store `src/shared/auth/authStore.ts`:**
  - state: token, user;
  - actions: `requestCode`, `login`, `loadMe`, `updateMe`, `logout`;
  - persistence per P2.
- **Router:**
  - `/login` (public), `/status` (public; the existing health page), `/` (home, protected).
  - A global guard sends unauthenticated users to `/login`, and signed-in users away from `/login`.
  - The UI language follows `user.locale` once signed in. The switch saves it with `PATCH /me`.
- **Pages:**
  - `src/shared/auth/LoginPage.vue`: an email step, then a code step showing the address. Actions:
    "use a different email" and "send a new code".
  - `src/shared/home/HomePage.vue`: greeting with the name, language switch, sign-out.
- **i18n:** the keys below, in EN and ES. Plain styling.
- **Green when:** the web gates pass. A manual run against the local stack signs in end to end, with
  the code read from Mailpit (screenshots EN/ES, desktop and phone).

### S9 — Docs

- Already in the inventory-and-plan commit: the phase 1 chunk list in `PHASES.md`, and the "from the
  repository, read-only (GitHub, or Pedram's local clone)" wording in `PROCESS.md` and `KB-INDEX.md`
  (kickoff item 3).
- **`04-API-DESIGN.md`:** the auth endpoints, the error envelope as built, the token lifetime.
  **`05-SECURITY.md`:** the token lifetime and storage (P1, P2), the identical-response design, and
  the logging fields.
- **`pii-map.md`:** the new rows.
- **Tech debt:**
  - TD-005 closed.
  - New rows: login events → activity log (P1-05, D15); per-device token revocation in the UI;
    `last_used_at` written per request (T6).
- **`CLAUDE.md` §7:** `php artisan queue:work`, `user:create`, Mailpit.
- **The rest:** the change log, resumption Part 2, the review and the break-reverts.

## Tests (by name)

**Request a code** (`tests/Feature/Identity/RequestLoginCodeTest.php`):
1. `requesting a code answers 202 with the same body for a known, an unknown and a disabled email`
   (the bodies are byte-identical)
2. `requesting a code runs no database query and dispatches exactly one job` (dataset: known,
   unknown, disabled)
3. `requesting a code rejects a malformed email with validation_failed`
4. `the seventh request in a minute from one IP is rate limited` (429, `rate_limited`, `Retry-After`)
5. `the fourth request in ten minutes for one email is rate limited, also for an unknown email`
6. `the per-email limit allows a request again after ten minutes`

**The job and the mail** (`SendLoginCodeTest.php`):
7. `the job stores a six-digit code as a hash and mails it to an active user`
8. `the job stores nothing and sends nothing for an unknown email`
9. `the job stores nothing and sends nothing for a disabled user`
10. `a new request deletes the earlier codes for that email`
11. `the login mail is rendered in English for an English user` (real rendering; HTML and text)
12. `the login mail is rendered in Spanish for a Spanish user`

**Verify** (`LoginTest.php`):
13. `the right code returns a bearer token and the user`
14. `the first login activates an invited user and sets email_verified_at`
15. `an expired code is rejected` (10 minutes and 1 second later)
16. `a used code cannot be used again`
17. `a wrong code counts an attempt`
18. `the sixth attempt is rejected even with the right code`
19. `another user's code is rejected`
20. `a disabled user cannot sign in with a code issued before being disabled`
21. `an unknown email gets the same failure as a wrong code` (byte-identical body)
22. `the eleventh verify in a minute from one IP is rate limited`
23. `a code can be consumed only once even when two verifies race` (the second update affects 0 rows)
24. `login events are logged without the code or the raw email`

**Tokens and me** (`TokenTest.php`, `MeTest.php`):
25. `a token stops working after its lifetime` (P1)
26. `a revoked token is refused`
27. `logout revokes only the current token`
28. `disabling a user revokes all their tokens`
29. `a malformed bearer token answers 401, not 500` (dataset: `abc|xyz`, `<uuid>|wrong`, no pipe,
    empty)
30. `me returns the signed-in user`
31. `me without a token answers 401 in the error envelope`
32. `updating me changes name and locale`
33. `updating me rejects an unsupported locale`
34. `updating me cannot change email, status or platform role`

**Commands** (`UserCommandsTest.php`):
35. `user:create creates an invited user`
36. `user:create --platform-admin creates a platform admin`
37. `user:create --dry-run writes nothing`
38. `user:create refuses a duplicate email`
39. `user:create refuses a malformed email`
40. `user:disable disables the user and revokes their tokens` (if P6 = A)
41. `user:disable --dry-run writes nothing` (if P6 = A)

**Platform** (S1):
42. `every route requires authentication except the public allowlist` (`PublicRoutesTest`)
43. `a domain uses another domain only through its Services` (`ArchTest`)
44. `every user-linked column is registered in the personal-data map` (`PersonalDataMapTest`, P7)
45. `CORS allows the configured web origin and refuses others`
46. `backend translations have the same keys in every locale`
47. `API errors use the error envelope` (dataset: 401, 404, 405, 422, 429)
48. `OpenApiTest`: `the auth routes are documented with their errors in the envelope` and `health
    and live are public in the spec`
49. Existing tests: `HealthTest` unedited, the rest updated only where the plan says.

**Web (Vitest):**
50. `authStore signs in with a code and keeps the token`
51. `authStore logout clears the token and the user`
52. `a 401 from the API clears the session and redirects to login`
53. `the route guard sends a signed-out user to login`
54. `the route guard sends a signed-in user away from login`
55. `LoginPage moves from the email step to the code step`
56. `LoginPage shows the generic error for a rejected code`
57. `LoginPage renders in Spanish`
58. `HomePage greets the user and saves a language change`
59. `HomePage signs out`
60. `http adds the bearer token to API requests`
61. The status page tests, unchanged in substance (route `/status`)

**Image smoke:** the new check `GET /api/v1/me` without a token → `401` in the envelope.

## Break-reverts (verbatim in `P1-01-break-reverts.md`)

| # | Mutation | Expected failure |
|---|---|---|
| BR1 | Verify returns a different message for an unknown email | test 21 |
| BR2 | The request endpoint looks the user up synchronously | test 2 (query count) |
| BR3 | The attempts check removed | test 18 |
| BR4 | `consumed_at` not set | test 16 |
| BR5 | The expiry check removed | test 15 |
| BR6 | Code lookup by hash only, not bound to the email | test 19 |
| BR7 | Logout does not delete the token | test 26 |
| BR8 | Disable does not revoke tokens | test 28 |
| BR9 | `findToken`'s UUID guard removed | test 29 (500 instead of 401) |
| BR10 | The per-email limit removed | test 5 |
| BR11 | A new route without `auth:sanctum` | test 42 |
| BR12 | A new `users` column not in `pii-map.md` | test 44 |
| BR13 | CORS `allowed_origins` = `*` | test 45 |
| BR14 | One key missing in `lang/es` | test 46 |
| BR15 | The web route guard removed | test 53 |
| BR16 | A class in `Identity` uses another domain's model directly | test 43 (a scratch class for the BR only) |

## Translation keys

**Web (`src/i18n/en.json`, `es.json`):**

| Key | en | es |
|---|---|---|
| `auth.login.title` | Sign in | Iniciar sesión |
| `auth.login.email.label` | Email | Correo electrónico |
| `auth.login.email.submit` | Send me a code | Enviarme un código |
| `auth.login.code.label` | 6-digit code | Código de 6 dígitos |
| `auth.login.code.hint` | If {email} has an account, we've sent it a code. It expires in 10 minutes. | Si {email} tiene una cuenta, le hemos enviado un código. Caduca en 10 minutos. |
| `auth.login.code.submit` | Sign in | Iniciar sesión |
| `auth.login.code.changeEmail` | Use a different email | Usar otro correo |
| `auth.login.code.resend` | Send a new code | Enviar un código nuevo |
| `auth.login.errors.invalidCode` | That code didn't work. Check it or request a new one. | Ese código no es válido. Revísalo o pide uno nuevo. |
| `auth.login.errors.rateLimited` | Too many attempts. Please wait a few minutes. | Demasiados intentos. Espera unos minutos. |
| `auth.login.errors.invalidEmail` | Enter a valid email address. | Introduce un correo electrónico válido. |
| `auth.login.errors.generic` | Something went wrong. Please try again. | Algo ha fallado. Inténtalo de nuevo. |
| `home.greeting` | Hello, {name} | Hola, {name} |
| `home.signOut` | Sign out | Cerrar sesión |
| `home.statusLink` | System status | Estado del sistema |

The existing `app.*`, `locale.*` and `health.*` keys are unchanged.

**API (`lang/en/auth.php`, `lang/es/auth.php`, mail and error messages):**

| Key | en | es |
|---|---|---|
| `auth.mail.subject` | Your Prodmee sign-in code (P8: whether the code is in the subject) | Tu código de acceso a Prodmee |
| `auth.mail.intro` | Use this code to sign in to Prodmee: | Usa este código para entrar en Prodmee: |
| `auth.mail.expires` | It expires in 10 minutes and works once. | Caduca en 10 minutos y solo sirve una vez. |
| `auth.mail.ignore` | If you didn't ask for it, you can ignore this email. | Si no lo has pedido, puedes ignorar este correo. |
| `auth.invalid_code` | That code is not valid. Request a new one if needed. | Ese código no es válido. Pide uno nuevo si lo necesitas. |
| `errors.unauthenticated`, `errors.forbidden`, `errors.not_found`, `errors.method_not_allowed`, `errors.validation_failed`, `errors.rate_limited`, `errors.server_error` | Short sentences | Translated |

The API error `message` follows the request's `Accept-Language` (en or es), falling back to `en`.

## Plan questions

**P1 — Token lifetime.**
- A) **30 days, fixed from sign-in** (Sanctum `expires_at` set at issue). After that, the user signs in
  again with a new code.
- B) 30 days sliding: each use pushes `expires_at` forward, with a 90-day cap. It needs custom code
  and a write per request on top of `last_used_at`.
- C) 1 year fixed.
- D) Never (the old platform).
- **Recommendation: A.**
  - A stolen token stops working within a month.
  - Signing in again costs one email code, once a month.
  - It uses only Sanctum's built-in check, so there is no new code to get wrong.
  - Shorter lifetimes (hours) would push people to request codes constantly, which the per-email limit
    (3 per 10 minutes) would also fight.

**P2 — Where the web app keeps the token.**
- A) **`localStorage`** (survives a browser restart; one token per device as `05-SECURITY` says).
  The main defence is a strict Content-Security-Policy on the web app (Staging chunk, CloudFront
  headers) and the 30-day lifetime.
- B) `sessionStorage`: gone when the tab closes, so a new code at almost every visit.
- C) Memory only: gone on reload.
- D) Switch to Sanctum's cookie mode (an httpOnly cookie that scripts can't read).
- **Recommendation: A.**
  - The real threat to every option is XSS. With D a script can't read the token, but it can still
    act as the user while the page is open.
  - D also needs the web and API on the same site, plus CSRF handling, and the domain isn't decided
    (MIGRATION-PLAN M4).
  - Revisit D when the domain is fixed. A tech-debt row will name that trigger.

**P3 — Endpoint paths.**
- A) `POST /api/v1/auth/login-code`, `POST /api/v1/auth/login`, `POST /api/v1/auth/logout`,
  `GET/PATCH /api/v1/me`.
- B) The old platform's names (`/auth/request-code`, `/auth/verify-code`).
- **Recommendation: A.** Resource-like names that say what happens. The old paths are not kept for
  compatibility, because users sign in again after cutover anyway (MIGRATION-PLAN).

**P4 — The error envelope from `04-API-DESIGN.md`.**
- A) **Build it now:** the exception handler renders the envelope for every `api/*` error, and Scramble
  documents it through exception extensions, including `429`.
- B) Keep Laravel's default `{message, errors}` and change `04-API-DESIGN.md` to match.
- **Recommendation: A.**
  - This is the first chunk with errors, so the generated client and every later chunk are built on
    whatever ships now.
  - The envelope adds a stable `code` the web app can switch on (`invalid_code`, `rate_limited`)
    without parsing messages.

**P5 — `personal_access_tokens.id`.**
- A) **UUIDv7,** like every other table (data model §1). A small model subclass checks the id format
  before querying (inventory I2).
- B) Sanctum's bigint `id`, keeping only the owner as UUID.
- **Recommendation: A.** One key type everywhere. A bigint token id also tells anyone holding a token
  roughly how many have been issued. The format check is needed either way for a clean `401`.

**P6 — `user:disable` now.**
- A) **Yes:** `user:disable --email= [--dry-run]`, through the `DisableUser` action. You can lock an
  account out before the admin screens (P1-07).
- B) The action and its tests only; no command until P1-07.
- **Recommendation: A.** D7 requires disabling to revoke tokens, and today there would be no way to
  trigger it.

**P7 — The personal-data coverage test.**
- A) Every column of `users`, and of every table with a foreign key or morph to `users`, must appear
  in `pii-map.md`. A column either lists personal data or sits in a new section "Reviewed, not
  personal" (ids, timestamps, flags).
- B) Only columns whose names look personal (`email`, `name`, `*_ip` …).
- **Recommendation: A.** Name heuristics miss things (`abilities`, `meta`, `data`). Listing every
  column of a user-linked table is a little more upkeep, but nothing slips through, and erasure and
  export (05-SECURITY) need the full list anyway.

**P8 — The code in the email subject.**
- A) **Not in the subject:** "Your Prodmee sign-in code". The code is only in the body.
- B) In the subject, as on the old platform: faster to copy from a notification.
- **Recommendation: A.** The subject shows on lock screens and notification previews, and is often
  logged by mail systems. One extra tap is a fair price.

## Open items I am tracking but not asking about

- **T1:** the code is stored as `HMAC-SHA256(APP_KEY, email|code)` and compared with `hash_equals`.
  Unlike bcrypt, it is instant, and a database leak without the app key can't be brute-forced.
  Binding the email into the hash also makes test 19 structural.
- **T2:** the per-email limiter key is `sha256(email)`, so no raw email sits in Redis keys.
- **T3:** single use is enforced by the conditional `UPDATE`, not by reading then writing.
- **T4:** the queue payload carries the normalised email for seconds (Redis). That is noted in
  `pii-map.md` as transit, not storage.
- **T5:** locally, `php artisan queue:work` must run beside `serve` for codes to arrive. Mailpit shows
  them at `http://localhost:8030`. `CLAUDE.md` §7 says so.
- **T6:** Sanctum writes `last_used_at` on every authenticated request (inventory I2). Acceptable now;
  a tech-debt row to measure it at the Staging chunk.
- **T7:** every verify failure is the same `422 {"error":{"code":"invalid_code",…}}`: wrong, expired,
  used, locked, unknown email, disabled. Logs keep the real reason.
- **T8:** logs record the event name, `user_id` or `email_sha256`, the IP and the reason. Never the
  code, never the raw email.
- **T9:** in the web app, any `401` from the API ends the local session.
- **T10:** locally the web app reaches the API through the Vite proxy (same origin), so CORS only
  matters from the Staging chunk. The CORS test proves the allow-list now.
- **T11:** the `users` enum checks include `pt` and `fr` (data model), while `PATCH /me` accepts only
  the active locales `en` and `es`.
- **T12:** `UserFactory` and test helpers create users in the right state (`active` by default;
  `invited` and `disabled` states).

## Deploy-log entry

deploy-log entry: none (no environment yet).

## Rulings

Cleared to build S1–S9 on 2026-11-12 by Claude (CTO), relayed by Pedram.

- **P1 = A**: tokens live 30 days, fixed from sign-in.
- **P2 = A**: `localStorage`, plus a tech-debt row to revisit cookie mode when the domain is decided.
- **P3 = A**: the proposed paths.
- **P4 = A**: the error envelope is built now, in the handler and the spec.
- **P5 = A**: UUIDv7 token ids, with a guarded lookup.
- **P6 = A**: `user:disable` now.
- **P7 = A**: every column of a user-linked table is classified in `pii-map.md`.
- **P8 = A**: no code in the email subject.
- T1–T12 accepted, except T2 and T8 as changed by C2.

Conditions:
- **C1.** Content-Security-Policy now. The production web build carries a strict CSP (no inline
  scripts, `default-src 'self'`, `connect-src` limited to the API) as a meta tag injected at build
  time, since no server sets headers yet. `smoke-web.sh` asserts it is present in the built
  `index.html`. A tech-debt row: move it to a response header at the Staging chunk.
- **C2.** Never log or key on a plain sha256 of an email. Use HMAC-SHA256 with the app key for the
  rate-limiter key and for the log field, named `email_hmac`. (Replaces `email_sha256` in T2, T8 and
  S4/S5.)
- **C3.** A tech-debt row (honest limit): a third party who knows a user's email can request codes and
  burn the attempts, denying sign-in for the window. Trigger: the first report of abuse, or before
  open sign-up. Possible mitigations are noted; none is built now.
- **C4.** These rulings appended here. Done.
- **Build instruction:** S1–S9 on `chunk/p1-01-login`, each sub-step green. The review and
  break-reverts with verbatim output and screenshots (EN/ES, desktop and phone). A feature commit,
  then a docs commit. Do NOT push. Report the SHAs and Pedram's walk commands.
