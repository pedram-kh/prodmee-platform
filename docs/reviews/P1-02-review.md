# P1-02 Companies, roles, invitations, switcher, tenancy — review

Status: **Cleared — walk passed** (2026-11-12; walk: `P1-02-walk.md`, W1–W6 OK at `9234ca3`) ·
Branch: `chunk/p1-02-companies` · Commits: `2817f20` (inventory and plan), `60d22c4` (feature),
`c39d21d` (docs), `9234ca3` (review fixes, F1), `f3b92e3` (walk and clearance), and the closing docs
commit · **Chunk branch CI: green on api, web, contract and image at `f3b92e3`**:
https://github.com/pedram-kh/prodmee-platform/actions/runs/43281801411 · Pushed after clearance (`chunk/p1-02-companies`, then `main` by
fast-forward after a green run at that exact commit, TD-008)

PROD-DATA RISK: NONE — no environment exists; four new empty tables; no migration writes a row;
local runs used the throwaway `prodmee_test` and `prodmee_smoke` databases only.

## What shipped

- **S1, tenancy core:**
  - `tenancy.md` came first (D7):
    - setters S1–S4;
    - rows X9 (the membership check), X10 (my companies) and X11 (invitation lookup and accept);
    - a **Files** column, which the arch tests read.
  - Four migrations, structure only.
  - `App\Support\Tenancy` (see deviation 1): `CurrentCompany` (a scoped binding), `BelongsToCompany`
    with `CompanyScope`, `NoCurrentCompany`, `CompanyMismatch`, and `RunsInCompany` / `WithCompany`
    applied to every job through `Bus::pipeThrough`.
  - The `SetCurrentCompany` middleware, placed before `SubstituteBindings` in the priority list.
  - Arch and schema tests.
- **S2:** `Identity\Services\Accounts` and `Locales` (P1 = A); `company:create`.
- **S3:**
  - Company show and update; members list, change role, disable and enable.
  - `CompanyPolicy` and `MembershipPolicy`.
  - `OwnerGuard`: a company-row `FOR UPDATE` lock, a re-read under the lock, owners counted from the
    database, `409 last_owner`.
  - The isolation suite and a two-connection lock test.
- **S4:** invitations.
  - Create, list, resend, revoke, lookup and accept.
  - `SendInvitation` generates the token inside the job and mails EN/ES.
  - Limits: 30 sends per company per hour, one resend per invitation per 10 minutes.
  - C1: the inviter's authority is re-checked at accept, and the list flags `inviterAllowed`.
  - `WEB_URL` (P14 = A): required by the image, and checked by smoke test 1c.
- **S5, contract:**
  - `X-Company` is an apiKey security scheme on the 10 `/company` operations, which also document
    `company_access_denied`.
  - `DomainErrorsExtension` now merges every code of one status (deviation 4).
  - Spec and client regenerated.
- **S6, web:**
  - The company store and switcher; `X-Company` is sent by `http.ts` only.
  - The members page, the accept page, and the no-company and lost-access states.
  - The account language is applied on every page (deviation 6).
  - `no-referrer` (C2), checked by `smoke-web.sh`.
- **S7:** an end-to-end run, EN and ES, desktop and phone, against the production build (below).
- **S8:** docs, tech debt (TD-011 widened; TD-019 to TD-022), this review, and the break-reverts.

## Decisions and how each was met

| # | How it was met | Evidence |
|---|---|---|
| D1 | Branch `chunk/p1-02-companies`; nothing pushed | `git log` |
| D2 | `app/Domain/Tenancy`; four tables as `03-DATA-MODEL` §3 with the P3–P5 differences, now written into §3; no `company_api_keys` | migrations, data model §3 |
| D3 | The current company is set only by S1–S4 (an arch test reads tenancy.md). The scope throws without a company. Create fills `company_id` and refuses a mismatch. Not a member or disabled → `403`; another company's row → `404`. Schema and arch tests | `TenancyCoreTest`, `SetCurrentCompanyTest`, `IsolationTest`, `TenancyArchTest`, BR1–BR7, BR19–BR21 |
| D4 | Roles enforced by policies only. Admins never touch owners. The last active owner is protected under a row lock | `MembersTest`, `OwnerLockTest`, BR8–BR11 |
| D5 | SHA-256 token, 14 days, single use, resend and revoke, bound to the email. The account is created if missing, and the answer is the same either way. EN/ES mail on the queue in the invitation's company. Per-company limit | `InvitationsTest`, `AcceptInvitationTest`, `InvitationMailTest`, BR12–BR17 |
| D6 | `company:create --name= --owner-email= [--dry-run]` | `CompanyCommandsTest` |
| D7 | The endpoints listed in 04-API-DESIGN. X10 and X11 were in tenancy.md before their code, each with a test | tenancy.md |
| D8 | The middleware checks the membership on every request. Disabling a membership touches neither the account nor its tokens | `a disabled membership answers 403 on the very next request`, `disabling a membership leaves the account active…`, BR4 |
| D9 | Switcher, members page, accept page, no-company state; `X-Company` from `http.ts` only; EN/ES | Vitest; end-to-end run |
| D10 | Tenancy suite for members, invitations and settings; "every way but one" negatives per role rule; a job without a company fails closed | `IsolationTest`, `MembersTest`, `CompanyJobsTest`, BR18 |
| D11 | `pii-map.md` rows (personal and "reviewed, not personal"); `PersonalDataMapTest` green | gate board |
| D12 | Events in the application log with ids and `email_hmac` (TD-011 widened); TD-020 for `mail.outbound` | tech-debt |
| D13 | Nothing out of scope was built | — |
| C1 | Inviter authority re-checked at accept and lookup; the list flags `inviterAllowed`; resend makes the resender the inviter. Negatives: inviter disabled, owner demoted with a pending owner invitation, admin demoted to member, `invited_by` null | `AcceptInvitationTest` C1 tests, BR23 |
| C2 | `<meta name="referrer" content="no-referrer">` in `index.html`; `smoke-web.sh` asserts it | BR24 |
| C3 | TD-022 | tech-debt |
| C4 | The two-connection test passed 6 of 6 local runs and inside every full suite. It has not run on GitHub yet; if it is flaky there, I stop and report | `OwnerLockTest` |
| C5 | Rulings appended to the plan | plan |

## Gate board (final, at `60d22c4`, verbatim)

The working tree was the feature commit plus uncommitted docs only (the `git status` lines).
Pint prints no newline, so its `exit=0` shares a line. `prodmee_smoke` was already migrated by the
end-to-end run (deviation 8).

```text
node v26.13.1, npm 11.20.0
$ git rev-parse --short HEAD && git status --short | grep -v '^[AM]  ' | head; true
60d22c4
 M CLAUDE.md
 M docs/03-DATA-MODEL.md
 M docs/04-API-DESIGN.md
 M docs/05-SECURITY.md
 M docs/reviews/P1-02-plan.md
 M docs/tech-debt.md
?? docs/reviews/P1-02-break-reverts.md
?? docs/reviews/P1-02-screenshots/
exit=0

$ cd api && composer test
  Tests:    249 passed (1170 assertions)
  Duration: 12.38s
exit=0

$ cd api && composer analyse
 [OK] No errors                                                                 

exit=0

$ cd api && composer format:check
{"tool":"pint","result":"passed"}exit=0

$ cd api && composer audit --no-dev
No security vulnerability advisories found.
exit=0

$ cd web && npm ci
npm warn install-scripts
npm warn install-scripts Run `npm install-scripts ls` to review, or `npm install-scripts approve <pkg>` to allow.
exit=0

$ cd web && npm run typecheck
> vue-tsc --build

exit=0

$ cd web && npm run lint
> eslint .

exit=0

$ cd web && npm run format:check
All matched files use Prettier code style!
exit=0

$ cd web && npm run test
 Test Files  12 passed (12)
      Tests  52 passed (52)
exit=0

$ cd web && npm run i18n:check
i18n:check passed: locales in /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/src/i18n have identical keys and no empty values.
exit=0

$ cd web && npm audit --omit=dev
found 0 vulnerabilities
exit=0

$ scripts/check-contract.sh
Contract check passed: api/openapi and web/src/api/generated match the code.
exit=0

$ scripts/smoke-web.sh
PASS  build: 17 files in dist/
PASS  CSP meta tag present and strict: "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; base-uri 'self'; form-action 'self'; object-src 'none'"
PASS  referrer policy: no-referrer
PASS  GET / -> 200, contains <div id="app">
PASS  GET /assets/index-B0z_xSGl.js -> 200
PASS  GET /some/deep/link -> 200 index.html (SPA fallback)
exit=0

$ docker build -t prodmee-api:local api/
#25 DONE 0.0s
exit=0

$ scripts/smoke-image.sh prodmee-api:local
PASS  1. missing APP_KEY refused (exit 64): prodmee-entrypoint: refusing to start: required settings missing: APP_KEY
PASS  1c. missing WEB_URL refused (exit 64): prodmee-entrypoint: refusing to start: required settings missing: WEB_URL
PASS  1b. APP_DEBUG=true with APP_ENV=production refused (exit 64): prodmee-entrypoint: refusing to start: APP_DEBUG must be false when APP_ENV=production
PASS  2. migrate:  INFO Nothing to migrate. 
PASS  3. GET /api/v1/live -> 200 {"data":{"status":"ok"}}
PASS  3. GET /api/v1/health -> HTTP/1.1 200 OK {"data":{"status":"ok","checks":{"database":"ok","redis":"ok","storage":"ok"}}}
PASS  3. no X-Powered-By and no Server header
PASS  3. GET /api/v1/me without a token -> 401 {"error":{"code":"unauthenticated","message":"Sign in to continue."}}
PASS  4. GET /api/v1/health with Redis down -> 503 {"data":{"status":"failing","checks":{"database":"ok","redis":"failing","storage":"ok"}}}
PASS  4. no host, password or exception message in the response
PASS  4. GET /api/v1/live with Redis down -> 200
PASS  4. docker logs: [2026-11-12 17:11:33] production.WARNING: Health check failed {"check":"redis","exception":"RedisException","message":"Network is unreachable"} 
PASS  5. worker running after 5 s
PASS  6. runs as uid 10001
PASS  6. no HEALTHCHECK in the image ({"Test":["NONE"]})
PASS  6. no dev packages in vendor/
PASS  6. no .env, .env.example or docker/ build folder in /app
PASS  6. no log files inside the container (LOG_CHANNEL=stderr)
exit=0

$ docker run --rm -v /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform:/repo --workdir /repo rhysd/actionlint:1.7.12 -color=false && echo actionlint-ok
actionlint-ok
exit=0
```

## Break-reverts

`P1-02-break-reverts.md`: BR1–BR24. Every mutation failed the right test, and every revert gave a
clean diff. BR3 exposed a weak test, which is now strengthened (note 1 there).

## End-to-end runs (production build with its CSP, real API, queue worker, Mailpit)

**Setup:**
- `vite preview` served the production build (CSP and `no-referrer` meta tags), proxying to the API.
- The API ran from source with `php -S` on `prodmee_smoke`, with `WEB_URL=http://127.0.0.1:5180`.
  `php artisan queue:work` sent the mail to Mailpit.
- Each run used fresh accounts made with `user:create`, and two companies made with
  `company:create`, both owned by Ana.
- A headless-Chrome script (scratchpad, not committed) drove **three separate browser profiles**:
  Ana (owner), Lucía (invitee) and Ben (an account with no company).

**Steps:**
1. Ana signs in and sees the switcher (Acme, Beta), then picks Acme.
2. She opens Members and invites Lucía (a new email) as Member.
3. The script reads the invitation from Mailpit's API.
4. Lucía opens the link signed out, signs in with her code, and is returned to the accept page. The
   token has been stripped from the address. She accepts and lands on home in Acme.
5. Ana changes Lucía's role to Admin, then disables her.
6. Lucía reloads and sees "You no longer have access to that company".
7. Ben signs in and sees "You are not in a company yet".

All four combinations passed. **No console messages and no CSP violations** in any profile.
`X-Company` was sent on every `/company` request; the role and status changes were confirmed in the
database after the first run.

```text
== desktop-en
Mailpit: subject "Ana García invited you to Acme Films on Prodmee"; link http://127.0.0.1:5180/invitations/accept?token=••• (43-character token)
Lucía URL after sign-in (token stripped from the address): /invitations/accept
Lucía URL after accepting: /
X-Company on Ana's /company requests: [ 'Acme id' ]
referrer policy in page: no-referrer
console/CSP messages (Ana): none
console/CSP messages (Lucía): none
console/CSP messages (Ben): none
== phone-en, desktop-es, phone-es: the same eight lines
```

Database read-back after the first run:

```text
[{"name":"Acme Films","email":"ana+r1@example.test","role":"owner","status":"active"},{"name":"Acme Films","email":"lucia+r1@example.test","role":"admin","status":"disabled"},{"name":"Beta Studio","email":"ana+r1@example.test","role":"owner","status":"active"}]
```

**Screenshots:** `docs/reviews/P1-02-screenshots/`, 36 files.
- Prefixes: `{desktop,phone}-{en,es}-`.
- Steps: `01-ana-home-switcher`, `02-ana-members`, `03-ana-invited`, `04-lucia-accept`,
  `05-lucia-home`, `06-ana-role-changed`, `07-ana-disabled`, `08-lucia-lost-access`,
  `09-ben-no-company`.

**What the end-to-end run found, all fixed before the final run:**
1. The members title had no company name when `/members` was opened directly. It now comes from
   `GET /company`.
2. A disabled member reloading home saw only "not in a company yet". The store now also says "You no
   longer have access to that company" when the stored company has left the list.
3. At phone width the members table scrolled sideways and hid the actions. Each member is now a
   labelled block below 640 px.
4. **The account language applied only on the home page** (a P1-01 gap). Opening `/members`
   directly showed English to a Spanish account. `App.vue` now applies it on every page, covered by
   `App.spec.ts` (deviation 6).

In the Spanish runs, Lucía's accept page and invitation email are in **English**. That is by design:
a new invitee's account takes the company's default language (`en` here), not the inviter's. A
company that sets Spanish as its default (Members page settings, or `PATCH /company`) invites in
Spanish.

## Review fixes (Claude's code review, 2026-11-12)

**F2: found in Claude's code review, not by a test.** My tests and break-reverts covered
`save()`/`create()` and the global scope, but not the write paths that skip model events. The trap
is in the resumption notes: "a model hook is not a wall — check every write path, not only
save()".

**F1, the defect.** `BelongsToCompany` guarded writes only through its `creating` and `updating`
hooks, which three paths skip:
- (a) bulk writes through the builder: `insert`, `insertOrIgnore`, `insertGetId`, `insertUsing` and
  `upsert` (Laravel forwards most of them to the base query builder). Any of them could write a row
  carrying another company's id.
- (b) a builder `update(['company_id' => …])`, which could move rows to another company.
- (c) quiet writes: `saveQuietly`, `createQuietly`, `withoutEvents` and the event-dispatcher
  switches, which turn the hooks off.

**F1, the fix:**
- **`App\Support\Tenancy\CompanyBuilder`**, the builder of every company-owned model
  (`BelongsToCompany::newEloquentBuilder`). It does not rely on events:
  - `insert`, `insertOrIgnore`, `insertGetId`, `insertOrIgnoreReturning` and `upsert` (and
    `fillAndInsert*`, which call them) fill each row's `company_id` from the current company, refuse
    a different one with `CompanyMismatch`, and throw `NoCurrentCompany` without one;
  - `insertUsing`, `insertOrIgnoreUsing`, `updateOrInsert` and `updateFrom` are refused outright,
    because their rows cannot be checked;
  - `update`, `increment`, `decrement`, `incrementEach`, `decrementEach` and an upsert's update list
    refuse `company_id`, plain or table-qualified.
- **Quiet saves are walled too.** A model saved or created quietly still writes through this builder,
  so `saveQuietly()` cannot move a row and `createQuietly()` cannot write into another company.
  Tests prove both.
- **An arch test (c)** forbids, in `app/`, outside files listed under "Write paths" in tenancy.md:
  `saveQuietly`, `createQuietly`, `updateQuietly`, `deleteQuietly`, `forceCreateQuietly`,
  `restoreQuietly`, `withoutEvents`, `unsetEventDispatcher`, `setEventDispatcher`,
  `flushEventListeners`, and the builder escapes `toBase`, `getQuery` and `newQueryWithoutScopes`.
  Only `CompanyBuilder.php` is listed, because it passes checked rows to the base builder.
- **Another arch test** asserts that every company-owned model returns a `CompanyBuilder`.
- **`tenancy.md` contract lines 6 and 7** and a "Write paths" section.

**Tests:** `tests/Feature/Tenancy/WritePathsTest.php`, 31 tests:
- each of the 8 bulk paths with another company's id is refused and writes nothing;
- each with no current company throws and writes nothing;
- a bulk insert without `company_id` is filled with the current company, and one with the current
  company's own id is accepted;
- the four unverifiable paths are refused;
- a builder update of `company_id` (plain and qualified) is refused and changes nothing, and so are
  the four increment/decrement forms;
- an upsert's update list cannot include `company_id`;
- quiet save and quiet create are refused.

`TenancyArchTest` gained the quiet-write test and the `CompanyBuilder` test.

**Break-reverts** (`P1-02-break-reverts.md`), all failed as expected:
- BR25 (a): the row check removed. All 8 bulk paths are accepted.
- BR25b (a): models no longer use `CompanyBuilder`.
- BR26 (b): the update check removed. The builder updates and the quiet save move rows. The first
  BR26 run exposed a weak test, which now uses company B's real id (see the break-reverts file).
- BR27 (c): `saveQuietly()` added in `RevokeInvitation`.

**Notes:**
- With no current company, even the base builder fails closed: `toBase()` applies the global scope,
  which throws (seen in BR25b, where the "no current company" tests still passed). The arch test
  keeps `toBase()` out of `app/` anyway.
- **Honest limit:** a plain `php artisan test` (or `vendor/bin/pest`) now exceeds PHP's default
  128 MB in this suite. That was already true before F1: the P1-02 suite without the fix also failed
  at 128 MB when run that way. The gate, `composer test`, which CI also runs, passes, because
  Composer gives the PHP it starts its own raised memory limit.

**Gate board after the fix (verbatim).** It ran on `c39d21d` plus the staged review fix, which is
exactly the `P1-02: review fixes` commit. Pint prints no newline, so its `exit=0` shares a line.

```text
node v26.13.1, npm 11.20.0
$ git rev-parse --short HEAD && git status --short | grep -v '^[AM]  ' | head; true
c39d21d
exit=0

$ cd api && composer test
  Tests:    282 passed (1215 assertions)
  Duration: 12.91s
exit=0

$ cd api && composer analyse
 [OK] No errors                                                                 

exit=0

$ cd api && composer format:check
{"tool":"pint","result":"passed"}exit=0

$ cd api && composer audit --no-dev
No security vulnerability advisories found.
exit=0

$ cd web && npm ci
npm warn install-scripts
npm warn install-scripts Run `npm install-scripts ls` to review, or `npm install-scripts approve <pkg>` to allow.
exit=0

$ cd web && npm run typecheck
> vue-tsc --build

exit=0

$ cd web && npm run lint
> eslint .

exit=0

$ cd web && npm run format:check
All matched files use Prettier code style!
exit=0

$ cd web && npm run test
 Test Files  12 passed (12)
      Tests  52 passed (52)
exit=0

$ cd web && npm run i18n:check
i18n:check passed: locales in /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/src/i18n have identical keys and no empty values.
exit=0

$ cd web && npm audit --omit=dev
found 0 vulnerabilities
exit=0

$ scripts/check-contract.sh
Contract check passed: api/openapi and web/src/api/generated match the code.
exit=0

$ scripts/smoke-web.sh
PASS  build: 17 files in dist/
PASS  CSP meta tag present and strict: "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; base-uri 'self'; form-action 'self'; object-src 'none'"
PASS  referrer policy: no-referrer
PASS  GET / -> 200, contains <div id="app">
PASS  GET /assets/index-B0z_xSGl.js -> 200
PASS  GET /some/deep/link -> 200 index.html (SPA fallback)
exit=0

$ docker build -t prodmee-api:local api/
#25 DONE 1.9s
exit=0

$ scripts/smoke-image.sh prodmee-api:local
PASS  1. missing APP_KEY refused (exit 64): prodmee-entrypoint: refusing to start: required settings missing: APP_KEY
PASS  1c. missing WEB_URL refused (exit 64): prodmee-entrypoint: refusing to start: required settings missing: WEB_URL
PASS  1b. APP_DEBUG=true with APP_ENV=production refused (exit 64): prodmee-entrypoint: refusing to start: APP_DEBUG must be false when APP_ENV=production
PASS  2. migrate:  INFO Nothing to migrate. 
PASS  3. GET /api/v1/live -> 200 {"data":{"status":"ok"}}
PASS  3. GET /api/v1/health -> HTTP/1.1 200 OK {"data":{"status":"ok","checks":{"database":"ok","redis":"ok","storage":"ok"}}}
PASS  3. no X-Powered-By and no Server header
PASS  3. GET /api/v1/me without a token -> 401 {"error":{"code":"unauthenticated","message":"Sign in to continue."}}
PASS  4. GET /api/v1/health with Redis down -> 503 {"data":{"status":"failing","checks":{"database":"ok","redis":"failing","storage":"ok"}}}
PASS  4. no host, password or exception message in the response
PASS  4. GET /api/v1/live with Redis down -> 200
PASS  4. docker logs: [2026-11-12 18:00:22] production.WARNING: Health check failed {"check":"redis","exception":"RedisException","message":"Network is unreachable"} 
PASS  5. worker running after 5 s
PASS  6. runs as uid 10001
PASS  6. no HEALTHCHECK in the image ({"Test":["NONE"]})
PASS  6. no dev packages in vendor/
PASS  6. no .env, .env.example or docker/ build folder in /app
PASS  6. no log files inside the container (LOG_CHANNEL=stderr)
exit=0

$ docker run --rm -v /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform:/repo --workdir /repo rhysd/actionlint:1.7.12 -color=false && echo actionlint-ok
actionlint-ok
exit=0
```

## CI at the chunk tip (after clearance)

Run https://github.com/pedram-kh/prodmee-platform/actions/runs/43281801411 at `f3b92e3`: api, web, contract and image all `success`.
- `api` ran 282 tests (1215 assertions).
- **C4:** the two-connection last-owner test ran on GitHub's runner for the first time and passed,
  with no change to the test:
  `✓ two connections changing owners at once are serialised by the compa… 1.39s` (the 1.39 s is the
  expected one-second lock wait, plus setup).

## For Pedram's walk

Setup, once (Docker running). Your `api/.env` needs no change: `WEB_URL` defaults to
`http://localhost:5180`.

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform && git switch chunk/p1-02-companies
```

```bash
docker compose up -d --wait
```

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && composer install && php artisan migrate
```

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan company:create --name="Acme Films" --owner-email=YOUR@EMAIL
```

(Use the account you created in P1-01. `--dry-run` first if you like.)

Then three terminals:

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan serve --port=8010
```

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan queue:work
```

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/web && nvm use && npm ci && npm run dev
```

The walk:

| # | Step | Expect |
|---|---|---|
| W1 | Open <http://localhost:5180>, sign in (code in Mailpit, <http://localhost:8030>) | Home shows "Company: Acme Films · Owner" and a **Members** link |
| W2 | Members → invite a second email (any address; all mail lands in Mailpit) as **Member** | "Invitation sent to …"; it appears under Pending invitations |
| W3 | In Mailpit open the invitation, copy its link into a **private window** (the second person), sign in there with the code for that email, then **Accept and continue** | The address loses `?token=…`; home shows Acme Films · Member; the invitation leaves your pending list |
| W4 | Create a second company: `php artisan company:create --name="Beta Studio" --owner-email=YOUR@EMAIL`, then reload home in your window | The switcher lists both; switching changes what Members shows |
| W5 | On Acme's Members page, change the second person's role to **Admin** | The row shows Admin; their home (after reload) shows Acme Films · Admin |
| W6 | **Disable** the second person (confirm the dialog), then reload their private window | Their window: "You no longer have access to that company" and "not in a company yet"; your list shows Disabled with **Enable** |

Optional:
- Try Spanish, and phone width (browser dev tools).
- An admin cannot see the Owner option.
- Re-using an accepted link says it is not valid.

## Deviations and honest limits

1. **The tenancy mechanism lives in `App\Support\Tenancy`, not in `App\Domain\Tenancy`.** Every
   later domain's models must use `BelongsToCompany`, and the domain-boundary arch test
   (STANDARDS §5.1) forbids naming another domain's non-Services classes. `tenancy.md` lists the real
   paths. The Tenancy domain keeps everything company-specific: models, middleware, policies,
   actions.
2. **Members are listed by join date, not by name** (plan T7). Names live in Identity's `users`, and
   sorting by them would mean joining across the domain boundary. The list reads names through
   `Accounts::summaries()`.
3. **The listed-files existence check was narrowed during S1 and widened back in S4.** `tenancy.md`
   had to name files before they existed (D7); the check now covers every listed file.
4. **Spec fix beyond the plan:** P1-01's `DomainErrorsExtension` kept only the last code when
   several errors shared a status other than 422. `POST /company/invitations` would have documented
   only `invitation_pending` of its three 409 codes. It now merges every code. `OpenApiTest` checks
   the merged lists, and P1-01's `/auth/login` 422 is unchanged.
5. **429 from an action:** invitation limits are checked after the membership check, keyed by company.
   They can't be the throttle middleware, which runs before `SetCurrentCompany`, and keying it on the
   unchecked header would let outsiders spend a company's allowance. They throw
   `App\Support\Api\RateLimited` (same body and `Retry-After`). `ApiError` gained an overridable
   `headers()`.
6. **The account language now applies on every page** (the end-to-end run's finding 4), in `App.vue`,
   instead of the P1-01 `HomePage` mount. This is a P1-01 behaviour fix, made here because P1-02 adds
   pages that open directly.
7. **Test-helper defect found by the break-reverts:**
   - `IsolationTest` depended on a helper defined in `MembersTest.php`. The helpers moved to
     `tests/Helpers.php`, and every test file now passes on its own.
   - The auth guard caches the first request's user within a test. `signedInHeaders()` forgets the
     guards, so multi-user tests really switch user. Before that fix, two tests passed for the wrong
     reason; I found them while writing S3, not after.
8. **Honest limits:**
   - Inviting a new email costs one more insert than an existing one. The timing is not equalised
     (an authenticated, rate-limited admin action).
   - The two-connection lock test proves that the guard **waits for** the company lock. It does not
     replay two real HTTP requests racing; the second connection holds the same lock the guard takes.
   - `prodmee_smoke` showed "Nothing to migrate" in the final board's image smoke, because the
     end-to-end run had migrated it. The first smoke run in S7 showed all four P1-02 migrations
     running on it.
9. **`company:create` requires an existing account** (plan T6), so D6's options stay as written.

## Deferred (with triggers)

| Item | Where | Trigger |
|---|---|---|
| Row-level security | TD-019 | Staging chunk, before phase-8 data |
| `mail.outbound` flag | TD-020 | P1-05 |
| `user:disable` and the last-owner rule | TD-021 | Platform-admin console |
| Leaving a company yourself | TD-022 (C3) | Profile and account screens |
| Company events in the activity log | TD-011 | P1-05 |
| Logo, plan, AI and branding columns | `03-DATA-MODEL` §3 note | Their chunks |

## Spot-checks performed

- A database read-back after an end-to-end run (above).
- Every test file run on its own (break-reverts note 5).
- The spec read back for security schemes and per-status error codes (`OpenApiTest`).
- The image refuses to start without `WEB_URL` (smoke 1c, below).

_Provenance: drafted by Claude Code, to be merged by Claude_
