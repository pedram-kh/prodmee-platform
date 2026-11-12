# P1-01 Accounts and login by email code — review

Status: **Cleared — walk passed** (2026-11-12; walk: `P1-01-walk.md`, W1–W5 OK) · Branch:
`chunk/p1-01-login` · Commits: `59bfb99` (feature), `ed928bd` (docs), `9fec72a` (review fixes, F1),
`743d3d3` (walk and clearance), and the closing docs commit · **Chunk branch CI: green on api, web,
contract and image at `743d3d3`**: https://github.com/pedram-kh/prodmee-platform/actions/runs/43195178948 · Pushed after clearance
(`chunk/p1-01-login`, then `main` by fast-forward after a green run at that exact commit, TD-008)

PROD-DATA RISK: NONE — no environment exists; three new empty tables; no migration writes a row;
local runs used the throwaway `prodmee_smoke` and `prodmee_test` databases.

## What shipped

- **S1, platform groundwork:**
  - The error envelope for every `api/*` error (`ErrorRenderer`, `ApiError`), with messages
    following `Accept-Language` (en/es).
  - The CORS allow-list (TD-005 closed) and backend `lang/` files with a parity test.
  - `PublicRoutesTest` (the public allowlist) replaces `RoutesTest`; the domain-boundary arch rule
    replaces "app/Domain is empty".
  - Scramble: a bearer scheme through its middleware strategy, envelope extensions, `429` on
    throttled routes. All under the dev-only `openapi/src`.
- **S2, schema:**
  - `users`, `login_codes` and `personal_access_tokens`, with UUIDv7 keys, a UUID token owner, and
    check constraints (lowercase email, the enums).
  - Models `User`, `LoginCode`, and `PersonalAccessToken` (with a guarded `findToken`); the factory.
  - The `pii-map.md` rows, a "Reviewed, not personal" section, and the coverage test (P7).
- **S3, commands:** `user:create` and `user:disable`, through the `DisableUser` action.
- **S4, requesting a code:**
  - `POST /auth/login-code` returns a constant `202` and queues `SendLoginCode`.
  - `IssueLoginCode` hashes the code (HMAC, bound to the email), deletes older codes, and sends
    `LoginCodeMail` (EN/ES, markdown with HTML and text parts, no code in the subject).
  - Limiters `login-code` and `login`, keyed by IP and by email HMAC (C2).
- **S5, sign-in:**
  - `POST /auth/login` (`AttemptLogin`): the attempt counts first, expiry, `hash_equals`, an atomic
    consume, the account check, activation, and a 30-day token. Every failure is
    `422 invalid_code`.
  - `logout`, `GET /me` and `PATCH /me`. A disabled user's token is refused even if not deleted.
- **S6, contract:** the spec and client are regenerated. `#[ApiErrors]` merges `invalid_code` into
  the `422` it shares with `validation_failed`. The export now needs a reachable Postgres (see
  deviation 3).
- **S7, image smoke:** its own `prodmee_smoke` database; real migrations; `GET /me` without a token →
  `401` in the envelope.
- **S8, web:**
  - `src/api/http.ts` (the Orval custom fetch: bearer, `Accept-Language`, `401` → signed out) and
    `src/api/session.ts` (`localStorage`).
  - The `authStore`, a router guard, `/login` (email then code), `/` (home), `/status`, and
    `LocaleSwitch`.
  - The CSP meta tag in the production build (C1); EN/ES keys.
- **S9, docs:** see "Docs" below.

## Decisions and conditions

| # | How it was met |
|---|---|
| D1 | All work on `chunk/p1-01-login`; nothing pushed |
| D2 | `app/Domain/Identity`; tables as data model §2; UUIDv7 everywhere (tokens too, P5); no profiles |
| D3 | 6 digits (`random_int`), HMAC-stored, 10 minutes, single use (atomic), 5 attempts, new request deletes older codes; verify returns token + user (tests 7, 10, 13–19, 23) |
| D4 | No sign-up; codes only for existing non-disabled users; identical `202` and zero queries in the request for every email; mail on the queue (tests 1, 2, 8, 9) |
| D5 | `user:create --email --name [--platform-admin] [--locale] [--dry-run]` (tests 35–39) |
| D6 | 6/min per IP and 3/10 min per email on request; 10/min on verify (tests 4–6, 22) |
| D7 | All five endpoints; logout revokes the current token; disable revokes all; the first login activates and sets `email_verified_at` (tests 14, 25–34) |
| D8 | P1 = A (30 days fixed, plus a 30-day global cap), P2 = A (`localStorage`, TD-012) |
| D9 | EN/ES mail rendered for real in tests (11, 12); seen in Mailpit in the end-to-end runs (subjects below); Redis queue with `queue:work` |
| D10 | `PublicRoutesTest` (it caught Sanctum's `csrf-cookie` route, deviation 2); domain-boundary arch test (BR16) |
| D11 | CORS allow-list from `CORS_ALLOWED_ORIGINS`; TD-005 closed (BR13) |
| D12 | Every new column in `pii-map.md`; the coverage test over all user-linked tables (BR12) |
| D13 | Login (email → code), store, guard, home (name, language, sign-out), `/status`; EN/ES; plain styling |
| D14 | Old code was reference only; ported logic has new Pest tests on Postgres and passes Larastan |
| D15 | Events in the application log with `user_id` or `email_hmac` (test 24); TD-011 moves them in P1-05 |
| D16 | No companies, invitations, profiles, second factor or sign-up |
| C1 | CSP meta tag injected at build (`vite.config.ts`); `smoke-web.sh` asserts it is present, strict and free of inline scripts (BR17); no CSP violations in the end-to-end runs; TD-013 |
| C2 | `Hmac::email` (HMAC-SHA256, app key) for limiter keys and the `email_hmac` log field (BR18 with test 24) |
| C3 | TD-014 (code-burning) with mitigation options; the related TD-017 (verify timing) |
| C4 | Rulings appended to `P1-01-plan.md` |

## End-to-end runs (production build with its CSP, real API, queue worker, Mailpit)

`vite preview` served the built app, with its CSP meta tag, proxied to the API on 8010. The API ran
from source with `php -S` on the throwaway `prodmee_smoke` database, and `php artisan queue:work` sent
the mail to Mailpit. A headless-Chrome script (scratchpad, not committed) did the following:
- typed the email and requested a code;
- **read the code from Mailpit's API**, masked as `••••••` below;
- tried a wrong code, then signed in with the right one;
- checked the home page, then signed out.

All four combinations passed. The only console message in each run is the browser noting the
expected `422` from the wrong code. **No CSP violations.**

```text
URL after opening / signed out: /login
--- desktop-en-1-email.png
Prodmee

English
Español
Sign in
Email
Send me a code

System status

--- desktop-en-2-code.png
Prodmee

English
Español
Sign in

If ana@example.test has an account, we've sent it a code. It expires in 10 minutes.

6-digit code
Sign in
Use a different email
Send a new code

System status

Mailpit: subject "Your Prodmee sign-in code", code •••••• (6 digits)
--- desktop-en-3-wrong-code.png
Prodmee

English
Español
Sign in

If ana@example.test has an account, we've sent it a code. It expires in 10 minutes.

6-digit code
Sign in
Use a different email
Send a new code

That code didn't work. Check it or request a new one.

System status

URL after sign-in: /
--- desktop-en-4-home.png
Prodmee

English
Español
Hello, Ana Ruiz
Sign out
System status

token stored: 01a1cd9a-7dcc-708f-837c-38f9e3c4615c|…
URL after sign-out: /login | token stored: null
console/CSP messages: [
  'error: Failed to load resource: the server responded with a status of 422 (Unprocessable Content)'
]

URL after opening / signed out: /login
--- phone-es-1-email.png
Prodmee

English
Español
Iniciar sesión
Correo electrónico
Enviarme un código

Estado del sistema

--- phone-es-2-code.png
Prodmee

English
Español
Iniciar sesión

Si lucia@example.test tiene una cuenta, le hemos enviado un código. Caduca en 10 minutos.

Código de 6 dígitos
Iniciar sesión
Usar otro correo
Enviar un código nuevo

Estado del sistema

Mailpit: subject "Tu código de acceso a Prodmee", code •••••• (6 digits)
--- phone-es-3-wrong-code.png
Prodmee

English
Español
Iniciar sesión

Si lucia@example.test tiene una cuenta, le hemos enviado un código. Caduca en 10 minutos.

Código de 6 dígitos
Iniciar sesión
Usar otro correo
Enviar un código nuevo

Ese código no es válido. Revísalo o pide uno nuevo.

Estado del sistema

URL after sign-in: /
--- phone-es-4-home.png
Prodmee

English
Español
Hola, Lucía Gómez
Cerrar sesión
Estado del sistema

token stored: 01a1cd9a-c329-732f-8396-fa969aaea5e9|…
URL after sign-out: /login | token stored: null
console/CSP messages: [
  'error: Failed to load resource: the server responded with a status of 422 (Unprocessable Content)'
]

URL after opening / signed out: /login
--- desktop-es-1-email.png
Prodmee

English
Español
Iniciar sesión
Correo electrónico
Enviarme un código

Estado del sistema

--- desktop-es-2-code.png
Prodmee

English
Español
Iniciar sesión

Si lucia@example.test tiene una cuenta, le hemos enviado un código. Caduca en 10 minutos.

Código de 6 dígitos
Iniciar sesión
Usar otro correo
Enviar un código nuevo

Estado del sistema

Mailpit: subject "Tu código de acceso a Prodmee", code •••••• (6 digits)
--- desktop-es-3-wrong-code.png
Prodmee

English
Español
Iniciar sesión

Si lucia@example.test tiene una cuenta, le hemos enviado un código. Caduca en 10 minutos.

Código de 6 dígitos
Iniciar sesión
Usar otro correo
Enviar un código nuevo

Ese código no es válido. Revísalo o pide uno nuevo.

Estado del sistema

URL after sign-in: /
--- desktop-es-4-home.png
Prodmee

English
Español
Hola, Lucía Gómez
Cerrar sesión
Estado del sistema

token stored: 01a1cd9b-0b33-7001-9505-971504d992d4|…
URL after sign-out: /login | token stored: null
console/CSP messages: [
  'error: Failed to load resource: the server responded with a status of 422 (Unprocessable Content)'
]

URL after opening / signed out: /login
--- phone-en-1-email.png
Prodmee

English
Español
Sign in
Email
Send me a code

System status

--- phone-en-2-code.png
Prodmee

English
Español
Sign in

If ben@example.test has an account, we've sent it a code. It expires in 10 minutes.

6-digit code
Sign in
Use a different email
Send a new code

System status

Mailpit: subject "Your Prodmee sign-in code", code •••••• (6 digits)
--- phone-en-3-wrong-code.png
Prodmee

English
Español
Sign in

If ben@example.test has an account, we've sent it a code. It expires in 10 minutes.

6-digit code
Sign in
Use a different email
Send a new code

That code didn't work. Check it or request a new one.

System status

URL after sign-in: /
--- phone-en-4-home.png
Prodmee

English
Español
Hello, Ben Carter
Sign out
System status

token stored: 01a1cd9b-310b-7113-ac18-b369c2e6b8d3|…
URL after sign-out: /login | token stored: null
console/CSP messages: [
  'error: Failed to load resource: the server responded with a status of 422 (Unprocessable Content)'
]
```

Screenshots in `P1-01-screenshots/`, for `desktop-en`, `desktop-es`, `phone-en` and `phone-es`:
`1-email`, `2-code`, `3-wrong-code` and `4-home` each.

## Gate board (verbatim, final local run on the staged feature tree)

```text
$ git rev-parse --abbrev-ref HEAD; php -v | head -1; node -v
chunk/p1-01-login
PHP 8.4.27 (cli) (built: Oct 19 2026 14:38:59) (NTS)
v26.13.1
exit=0

$ docker compose up -d --wait 2>&1 | grep -c Healthy
4
exit=0

$ cd api && composer test 2>&1 | sed 's/\[[0-9;]*m//g' | tail -4

  Tests:    110 passed (566 assertions)
  Duration: 6.86s

exit=0

$ cd api && composer analyse 2>&1 | tail -2
 [OK] No errors                                                                 

exit=0

$ cd api && composer format:check
{"tool":"pint","result":"passed"}exit=0

$ cd api && composer audit --no-dev --abandoned=report
No security vulnerability advisories found.
exit=0

$ cd api && php artisan route:list --no-ansi

  POST       api/v1/auth/login v1.auth.login › App\Domain\Identity\Http\Contr…
  POST       api/v1/auth/login-code v1.auth.login-code › App\Domain\Identity\…
  POST       api/v1/auth/logout v1.auth.logout › App\Domain\Identity\Http\Con…
  GET|HEAD   api/v1/health ................... v1.health › V1\HealthController
  GET|HEAD   api/v1/live ......................... v1.live › V1\LiveController
  GET|HEAD   api/v1/me v1.me.show › App\Domain\Identity\Http\Controllers\MeCo…
  PATCH      api/v1/me v1.me.update › App\Domain\Identity\Http\Controllers\Me…

                                                            Showing [7] routes

exit=0

$ cd web && npm ci 2>&1 | tail -2
npm warn install-scripts
npm warn install-scripts Run `npm install-scripts ls` to review, or `npm install-scripts approve <pkg>` to allow.
exit=0

$ cd web && npm run typecheck

> prodmee-web@0.0.0 typecheck
> vue-tsc --build

exit=0

$ cd web && npm run lint

> prodmee-web@0.0.0 lint
> eslint .

exit=0

$ cd web && npm run format:check

> prodmee-web@0.0.0 format:check
> prettier --check .

Checking formatting...
All matched files use Prettier code style!
exit=0

$ cd web && npm run test 2>&1 | sed 's/\[[0-9;]*m//g' | tail -6

 Test Files  8 passed (8)
      Tests  29 passed (29)
   Start at  03:37:45
   Duration  423ms (transform 182ms, setup 41ms, import 438ms, tests 128ms, environment 1.45s)

exit=0

$ cd web && npm run i18n:check

> prodmee-web@0.0.0 i18n:check
> node scripts/i18n-check.ts

i18n:check passed: locales in /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/src/i18n have identical keys and no empty values.
exit=0

$ cd web && npm audit --omit=dev --audit-level=low
found 0 vulnerabilities
exit=0

$ scripts/check-contract.sh 2>&1 | sed 's/\[[0-9;]*m//g' | tail -1
Contract check passed: api/openapi and web/src/api/generated match the code.
exit=0

$ docker build -q -t prodmee-api:local api/
sha256:353c5df03c260e7a7e4aec70e9a35d0531525904db350fb79578a6130bcee6bd
exit=0

$ scripts/smoke-image.sh prodmee-api:local
== Image: prodmee-api:local
PASS  1. missing APP_KEY refused (exit 64): prodmee-entrypoint: refusing to start: required settings missing: APP_KEY
PASS  1b. APP_DEBUG=true with APP_ENV=production refused (exit 64): prodmee-entrypoint: refusing to start: APP_DEBUG must be false when APP_ENV=production
PASS  2. migrate:  INFO Nothing to migrate. 
PASS  3. GET /api/v1/live -> 200 {"data":{"status":"ok"}}
PASS  3. GET /api/v1/health -> HTTP/1.1 200 OK {"data":{"status":"ok","checks":{"database":"ok","redis":"ok","storage":"ok"}}}
PASS  3. no X-Powered-By and no Server header
PASS  3. GET /api/v1/me without a token -> 401 {"error":{"code":"unauthenticated","message":"Sign in to continue."}}
PASS  4. GET /api/v1/health with Redis down -> 503 {"data":{"status":"failing","checks":{"database":"ok","redis":"failing","storage":"ok"}}}
PASS  4. no host, password or exception message in the response
PASS  4. GET /api/v1/live with Redis down -> 200
PASS  4. docker logs: [2026-11-12 02:37:52] production.WARNING: Health check failed {"check":"redis","exception":"RedisException","message":"Network is unreachable"} 
PASS  5. worker running after 5 s
PASS  6. runs as uid 10001
PASS  6. no HEALTHCHECK in the image ({"Test":["NONE"]})
PASS  6. no dev packages in vendor/
PASS  6. no .env, .env.example or docker/ build folder in /app
PASS  6. no log files inside the container (LOG_CHANNEL=stderr)
== Image smoke test passed.
exit=0

$ scripts/smoke-web.sh 2>&1 | sed 's/\[[0-9;]*m//g' | grep -E 'PASS|FAIL|passed'
PASS  build: 12 files in dist/
PASS  CSP meta tag present and strict: "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; base-uri 'self'; form-action 'self'; object-src 'none'"
PASS  GET / -> 200, contains <div id="app">
PASS  GET /assets/index-D5pH8jLr.js -> 200
PASS  GET /some/deep/link -> 200 index.html (SPA fallback)
== Web smoke test passed.
exit=0

$ docker run --rm -v "$PWD:/repo" --workdir /repo rhysd/actionlint:1.7.12 -color=false
exit=0

$ git status --short -- api web scripts .github docker | grep -v '^[AMDR] ' || true
exit=0
```

## CI at the chunk tip (after clearance)

Run https://github.com/pedram-kh/prodmee-platform/actions/runs/43195178948 at `743d3d3`: api, web, contract and image all `success`. The two pieces that could
not be run locally in CI form both worked there:

- **`contract`:** the new `postgres:16-alpine` service (`prodmee_test`) became healthy, and the check
  printed `Contract check passed: api/openapi and web/src/api/generated match the code.` Scramble
  printed one warning, `[MD001] Cannot read database schema for App\Domain\Identity\Models\User:
  table users does not exist` (the service database is empty). The spec is still byte-identical,
  as deviation 3 below found locally.
- **`image`:** the service database is `prodmee_smoke`. The smoke test logged `PASS 2. migrate`
  (all three P1-01 migrations), `PASS 3. GET /api/v1/me without a token -> 401` with the error
  envelope, and every other check. The web smoke test logged `PASS CSP meta tag present and strict`.
- `api` ran 112 tests (577 assertions); `web` ran 29 tests.

## For Pedram's walk

Run once (Docker running):

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform && git switch chunk/p1-01-login
docker compose up -d --wait
cd api && composer install && php artisan migrate
php artisan user:create --email=YOUR@EMAIL --name="Your Name" --platform-admin
```

Then three terminals:

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan serve --port=8010
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan queue:work
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/web && nvm use && npm ci && npm run dev
```

Open <http://localhost:5180>. The code arrives in **Mailpit, <http://localhost:8030>**. Your `api/.env`
needs the values from `api/.env.example` for the queue (`QUEUE_CONNECTION=redis`) and mail
(`MAIL_MAILER=smtp`, `MAIL_PORT=1030`); a copy made in P0-01 already has them.

## Deviations and honest limits

1. **My Larastan checks were silently broken for part of the build.** Quick runs without
   `--memory-limit=1G` printed nothing, and I read that as "clean". `composer analyse` (the real
   gate) showed 66 errors, all in new code. All were fixed properly (no suppressions) before this
   review, and the gate board above uses `composer analyse`.
2. **Sanctum's `GET sanctum/csrf-cookie`** (its cookie mode) was registered by default.
   `PublicRoutesTest` caught it on its first run. It is turned off (`sanctum.routes = false`), and
   Sanctum is bearer-only: `stateful = []`, `guard = []`.
3. **The spec export needs a reachable Postgres.** Scramble asks the database whether each model's
   table exists, and **crashes when no database is reachable**, which is the situation in P0-02's CI
   contract job. With a database, the spec is byte-identical whether or not the tables exist (I
   compared them). `composer openapi` now points explicitly at the local test database, so
   `api/.env` can't change the spec, and the CI `contract` job gets a Postgres service.
4. **Two errors shared status 422.** OpenAPI allows one response per status, so `invalid_code` was
   missing from the spec. Controller actions declare their domain errors with
   `#[ApiErrors(InvalidLoginCode::class)]`, and an operation extension merges the codes into one
   `422` (`OpenApiTest` checks `['validation_failed', 'invalid_code']`).
5. **`php artisan serve` does not pass most environment variables to its PHP server** (Laravel
   forwards only an allowlist). My first end-to-end run therefore read your `api/.env` (which I did
   not open) and hit your unmigrated dev database: `relation "login_codes" does not exist`. The runs
   above use `php -S` from `public/` instead. **For your walk:** run `php artisan migrate` first (in
   the commands above).
6. **Node 26 has its own global `localStorage`** (undefined unless Node starts with
   `--localstorage-file`), which shadowed jsdom's in Vitest. `src/test/setup.ts` points the global
   at jsdom's storage. Browsers are unaffected.
7. **Hardening beyond the plan:**
   - A disabled user's token is refused even if it was not deleted
     (`Sanctum::authenticateAccessTokensUsing`).
   - Tokens carry a `prodmee_` prefix, so secret scanners recognise them.
   - Sanctum's global `expiration` is a 30-day cap behind each token's own `expires_at`.
8. **`PATCH /me`'s refused fields** (`email`, `status`, `platformRole`) appear in the spec and the
   generated `UpdateMeRequest` type as optional fields, described as not changeable. They are
   rejected with `422`. The client never sends them.
9. **The status page keeps its own language buttons** (unchanged P0-01 code), next to the new shared
   `LocaleSwitch`. To consolidate in P1-03.
10. **The login mail uses Laravel's default markdown mail theme.** Branded mail comes with the design
    system (P1-03).
11. **Local database setup.** The smoke test's `prodmee_smoke` database is in the Compose init script
    for fresh volumes. For your existing volume I created it once (`createdb`). The end-to-end runs
    created three throwaway users there (ana, lucia, ben).
12. **Honest limits now in tech debt:**
    - code-burning by someone who knows an email (TD-014, C3);
    - verify timing when a live code exists (TD-017);
    - English `fields` messages (TD-018);
    - `localStorage` versus cookie mode (TD-012);
    - the CSP as a meta tag (TD-013);
    - `last_used_at` writes (TD-016);
    - no device list (TD-015);
    - login events in the log, not the activity log (TD-011).
13. **Not verified until CI runs:** the new Postgres service in the `contract` job, and the image
    job's `prodmee_smoke` database.

## Docs (S9)

- **`04-API-DESIGN.md`:** the authentication endpoints and the errors as built.
- **`05-SECURITY.md`:** the authentication design, token storage, logging, CSP and CORS.
- **`pii-map.md`:** the Identity rows, the queue payload, "Reviewed, not personal", and the test
  rules.
- **`CLAUDE.md` §7:** migrate, `queue:work`, `user:create` and `user:disable`, Mailpit, the preview
  build.
- **Tech debt:** TD-005 closed; TD-011 to TD-018 added.
- **Already in the inventory-and-plan commit:** the `PHASES.md` chunk list, and the
  `PROCESS.md`/`KB-INDEX.md` wording.
- The change log and resumption Part 2.

## Review fixes (Claude's code review, 2026-11-12)

### F1 — the attempt limit was not atomic

**Found in Claude's code review, not by a test (F2).** None of the 110 tests, 18 break-reverts or the
end-to-end runs caught it, because they never ran verifies concurrently.

- **The defect.** `AttemptLogin` incremented the counter, then checked the limit against
  `$record->attempts + 1`, the value read *before* the increment. Concurrent verifies of one code
  would all read `attempts = 0`, all pass the check, and all compare the code. So the
  5-attempt limit did not hold under concurrency: one code could get far more than 5 guesses in
  parallel. The per-IP limit of 10 per minute only partly bounded this.
- **The fix.** Counting and checking are now one statement:
  `update login_codes set attempts = attempts + 1 where id = ? and attempts < 5 returning attempts`.
  No row returned means no attempts left, which fails as `locked`. The value read earlier is no
  longer used for the limit.
- **Tests:**
  - (a) `a code with five attempts used is refused even with the right code, and the counter stays
    at five`.
  - (b) `the attempt limit is enforced by the database update, not by the value read earlier`. It
    moves the database row to 5 through the model's `retrieved` event, right after `AttemptLogin`
    loaded the code, so only a guard inside the SQL can refuse it.
- **Break-revert BR19** (verbatim in `P1-01-break-reverts.md`): restoring the read-then-compare
  version makes (b) fail with **200 instead of 422** (the stale count let the sign-in through), and
  (a) fail with the counter at **7 instead of 5**. Both pass after the revert.
- **What this says about the process:** concurrency rules need a test that changes the database
  under the code, not only sequential requests. Noted in resumption "Traps learned".

### Gate board after the fix (verbatim)

```text
$ git rev-parse --abbrev-ref HEAD
chunk/p1-01-login
exit=0

$ docker compose up -d --wait 2>&1 | grep -c Healthy
4
exit=0

$ cd api && composer test 2>&1 | sed 's/\[[0-9;]*m//g' | tail -4

  Tests:    112 passed (577 assertions)
  Duration: 7.02s

exit=0

$ cd api && composer analyse 2>&1 | tail -2
 [OK] No errors                                                                 

exit=0

$ cd api && composer format:check
{"tool":"pint","result":"passed"}exit=0

$ cd api && composer audit --no-dev --abandoned=report
No security vulnerability advisories found.
exit=0

$ cd web && npm ci 2>&1 | tail -2
npm warn install-scripts
npm warn install-scripts Run `npm install-scripts ls` to review, or `npm install-scripts approve <pkg>` to allow.
exit=0

$ cd web && npm run typecheck

> prodmee-web@0.0.0 typecheck
> vue-tsc --build

exit=0

$ cd web && npm run lint

> prodmee-web@0.0.0 lint
> eslint .

exit=0

$ cd web && npm run format:check

> prodmee-web@0.0.0 format:check
> prettier --check .

Checking formatting...
All matched files use Prettier code style!
exit=0

$ cd web && npm run test 2>&1 | sed 's/\[[0-9;]*m//g' | tail -6

 Test Files  8 passed (8)
      Tests  29 passed (29)
   Start at  08:47:57
   Duration  464ms (transform 244ms, setup 46ms, import 512ms, tests 116ms, environment 1.62s)

exit=0

$ cd web && npm run i18n:check

> prodmee-web@0.0.0 i18n:check
> node scripts/i18n-check.ts

i18n:check passed: locales in /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/src/i18n have identical keys and no empty values.
exit=0

$ cd web && npm audit --omit=dev --audit-level=low
found 0 vulnerabilities
exit=0

$ scripts/check-contract.sh 2>&1 | sed 's/\[[0-9;]*m//g' | tail -1
Contract check passed: api/openapi and web/src/api/generated match the code.
exit=0

$ docker build -q -t prodmee-api:local api/
sha256:6958c7d30873bdee26e221116bbb9d496855346c85d06007de38e304d140abdd
exit=0

$ scripts/smoke-image.sh prodmee-api:local 2>&1 | tail -3
PASS  6. no .env, .env.example or docker/ build folder in /app
PASS  6. no log files inside the container (LOG_CHANNEL=stderr)
== Image smoke test passed.
exit=0

$ scripts/smoke-web.sh 2>&1 | sed 's/\[[0-9;]*m//g' | grep -E 'PASS|FAIL|passed'
PASS  build: 12 files in dist/
PASS  CSP meta tag present and strict: "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; base-uri 'self'; form-action 'self'; object-src 'none'"
PASS  GET / -> 200, contains <div id="app">
PASS  GET /assets/index-D5pH8jLr.js -> 200
PASS  GET /some/deep/link -> 200 index.html (SPA fallback)
== Web smoke test passed.
exit=0

$ docker run --rm -v "$PWD:/repo" --workdir /repo rhysd/actionlint:1.7.12 -color=false
exit=0
```

_Provenance: drafted by Claude Code, reviewed read-only by Claude_
