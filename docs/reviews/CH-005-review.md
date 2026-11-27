# CH-005 — The staging fixed sign-in code — review

Status: Closed (push cleared 2026-11-27; local look moved to the staging walk, R5) · Branch `chunk/ch-005-fixed-code` from `main` = `f3396b5` · Mode A ·
Claude's prompt "STAGING PHASE — KICKOFF", Part 1, with Pedram's ruling R4 a–h, is the cleared plan ·
Not pushed.

PROD-DATA RISK: NONE. No migration, no table, no row. A setting that is off unless set, and the
application refuses to boot with it in production.

## What we are building and why

Staging will have no outbound mail for now, so nobody there would receive a sign-in code. Pedram
ruled (R4) a fixed six-digit code, set only on staging and chosen by him, that works in place of the
emailed code for everyone except platform admins, with the same limits and lockouts, recorded on
every use, and a visible "Staging" marker on the sign-in page. It is a temporary exception
(05-SECURITY, TD-079), removed when staging has real mail.

### Prototype coverage

| Feature or screen | Coverage | As built |
|---|---|---|
| The fixed sign-in code | Not in the prototype | A staging-only exception (R4); the prototype has no environments |
| The "Staging" marker on the sign-in page | Not in the prototype | A `PmNotice` (info) above the form while the setting is on; nothing removed (Rule 0) |
| `GET /api/v1/auth/options` | Not in the prototype | Tells the sign-in page whether the marker shows; never the value |

## Inventory: every step that asks for an emailed code

| Step | Where | Fixed code |
|---|---|---|
| Request a sign-in code | `POST /auth/login-code` (`api/routes/api.php:73`) → `SendLoginCode` (queue `critical`) → `IssueLoginCode` (`api/app/Domain/Identity/Actions/IssueLoginCode.php:37` makes the code, `:49` mails it) | Unchanged: still issues a live code (needed for the attempt count and the lockout, R4e) |
| Enter the code (sign in) | `POST /auth/login` (`api/routes/api.php:76`) → `AttemptLogin` (`api/app/Domain/Identity/Actions/AttemptLogin.php:69-72`); web `web/src/shared/auth/LoginPage.vue:108` (code step) | **Accepted here**, the one step that asks for an emailed code |
| Invitations | A link with a token (`api/app/Domain/Tenancy/Jobs/SendInvitation.php:63-64`); accepting needs a signed-in person (`api/routes/api.php:353`, under `auth:sanctum`), who signs in by the code above | No code of its own; covered by the sign-in |
| Password reset | None: there are no passwords (sign-in is passwordless, 05-SECURITY "Authentication") | R4f's password case does not arise: nothing to ask Pedram |
| Platform admin's second factor | TOTP from an authenticator app (`POST /admin/second-factor/verify`, `api/routes/api.php:365`), not emailed | Not accepted (R4d); tested |
| Other mail (notifications, invitations, Sícala usage) | `NotificationMail`, `InvitationMail`, `UsageWatcher` | No codes |

Premises the inventory overturns: none. One note for staging (STAGING-plan): `IssueLoginCode` mails
every code it makes, whatever `mail.outbound` says. Staging must use a mailer that keeps nothing (the
`array` mailer), never `log`, or real codes would land in the logs.

## What shipped

- `api/config/prodmee/auth.php`: `fixed_code` from `AUTH_FIXED_CODE` (read through the config, R4a).
- `App\Domain\Identity\Services\FixedCode`:
  - `assertBootable()`, called while the Identity provider registers: refuses to boot when set with
    `APP_ENV=production` (R4a), when it is not six digits, or when it is weak: one digit repeated, or a
    run up or down, wrapping (123456, 987654, 890123) (R4c). It reads the config, not the value, so
    the value never appears in a stack trace (found by the test: the first version printed it in the
    trace's arguments).
  - `enabled()`.
  - `matches()`: never for a platform admin (R4d). `hash_equals`; `#[\SensitiveParameter]`.
- `AttemptLogin`: the fixed code is checked where the emailed code is compared, after the live code is
  found, the attempt counted and the expiry checked, so the same limits, lockout and single use apply
  (R4e); a disabled account is refused as before. A fixed-code sign-in adds `method: fixed_code` to the
  `auth.signed_in` activity row (the property allowlist in `ActivityEvent`) and to the log line.
  `$code` is a `#[\SensitiveParameter]`.
- `GET /api/v1/auth/options` (`SignInOptionsController`): `{ "fixedCode": bool }`; public (added to
  `PublicRoutesTest`), 60 a minute per IP. Spec and client regenerated.
- Web: the sign-in page shows a `PmNotice` (info) "Staging" with one line, EN and ES, when the API says
  so; no marker if the call fails. New keys: `auth.login.staging.title`, `auth.login.staging.body`.
- Docs: 05-SECURITY v2.1 "Temporary exception: the staging fixed sign-in code" (R4h); TD-079.

## Tests

`api/tests/Feature/Identity/FixedCodeTest.php`, 36 tests (with datasets), each with its throwaway value:

- (a) off by default and with an empty value; refuses to start in production (a real `php artisan`
  process; it boots on staging with the same value, and in production without it); the boot check
  refuses production for any value.
- (b) the value is not in the refusal's output, the response, or any log line.
- (c) a weak value refuses to start (a real process); ten weak values; five malformed values; five
  ordinary values boot.
- (d) a platform admin is refused at sign-in (it counts as a wrong code; their emailed code then
  works); the second factor refuses the fixed code and the console stays closed (403).
- (e) signs in after a request and is recorded `method: fixed_code`; an emailed-code sign-in has no
  `method`; refused without a request, after expiry, and once used; five wrong codes lock it out like
  the emailed code (and four leave the fifth attempt); the eleventh attempt in a minute from one address
  is 429; a disabled account is refused.
- (g) the options route says on or off, never the value.

Web: `LoginPage.spec.ts`, two new tests (the marker in EN and ES only when on; no marker when the
call fails; the form unchanged).

## Break-reverts

Six, all caught: `CH-005-break-reverts.md` (a: the production refusal; c: the weak check; d: admins
allowed; e: the lockout skipped, the rate limit removed, the sign-in not recorded).

## Gates (affected; the full board runs at the final commit after Pedram's look)

`CH-005-gates.txt`: API 1314 passed; Larastan no errors (after three test-typing fixes); Pint; web
typecheck, lint, Prettier, 419 unit tests, i18n parity; the contract check; e2e on the build for
`auth.setup.ts`, `session.spec.ts`, `admin.spec.ts`, `security.spec.ts`: 9 passed, 1 skipped.

## Deviations and honest limits

1. A new public route, `GET /auth/options`, so the page can show the marker (R4g says "when the
   setting is on"; the web cannot read the API's settings otherwise). It says only on or off. The
   marker itself tells a stranger that a fixed code exists; R4 asks for it; the staging address's
   protection is a plan question (STAGING-plan Q9).
2. The fixed code still needs a code requested first: it replaces the emailed code, it does not skip
   the request. That keeps R4e exact (the attempt counter and lockout live on the live code).
3. The boot check is in the application (every web, worker, scheduler and artisan process). The
   image's entrypoint does not repeat it.
4. `php artisan config:show prodmee.auth` would print the value to whoever runs it on a staging
   container; nobody runs artisan there except migrations (the runbook says so).
5. No e2e test with the fixed code on: the e2e API runs without it. The look covers it by hand.
6. **No local look (R5, Pedram, 2026-11-27):** Pedram does not do the local look. Steps L1–L5 of
   `CH-005-look.md` move into the one staging walk at the end of S-03 (STAGING-plan, "Proofs on
   staging"). CH-005 is pushed on its tests, break-reverts and the full gate board.

## Pedram's look

Not done locally (R5): L1–L5 of `CH-005-look.md` are walked on staging at the end of S-03.

## Final gate board and close

Full board **19 of 19** at `08ae0cb` with a clean tree (`CH-005-final-gate-board.txt`): API 1314 passed,
Larastan no errors, Pint, composer audit, web typecheck, lint, Prettier, 419 unit tests, i18n parity, npm
audit, the contract, e2e on the build 61 passed (11 skipped) and on the dev server 61 passed, the web
smoke test, the image build and smoke test, actionlint. The swapped language order, e2e on the
production build only (PROCESS v1.6): 61 passed, 11 skipped, `e2e: exit 0`
(`CH-005-final-gate-board-swapped-e2e.txt`). Pushed on Pedram's clearance; CI and the run URL follow
in "CH-005: CI green and close".

CI green at `6f5bf17`, all five jobs: https://github.com/pedram-kh/prodmee-platform/actions/runs/46016223095 (e2e 23m11s, api 5m20s, web 4m23s, image 4m13s,
contract 1m45s). `main` is fast-forwarded to "CH-005: CI green and close" after CI is green at it.

## CI failure at `52fabe5` and the tab-row check (2026-11-27)

1. **The failure.** CI at "CH-005: CI green and close" (`52fabe5`) failed one e2e test, the desktop
   run of `slate-tabs.spec.ts:292` ("Pedram's look …"):
   `1280: Distribution open, cut at the start — Expected "start", Received "end"`
   (https://github.com/pedram-kh/prodmee-platform/actions/runs/46019887437; api, web, contract and image
   green; e2e 60 passed, 1 failed, 11 skipped). `main` was not fast-forwarded.
2. **The cause, part 1 (from CH-001, `9c87759`).** Two `expect.poll` checks of the tab row were not
   awaited (`:362` desktop, `:448` phone): they ran beside the rest of the test, so they passed or
   failed by timing.
3. **Ruling A (fix the test).** Both awaited (`0a38bae`). The guard: `@typescript-eslint/no-floating-promises`
   on every `*.spec.ts` and e2e file (`web/eslint.config.ts`); it found these two and nothing else in
   the repository. Three files outside the tsconfig projects use TypeScript's default project, so lint
   covers the same files as before. Break-revert: one `await` removed → `npx eslint` exit 1,
   `362:9 … @typescript-eslint/no-floating-promises`; restored.
4. **The cause, part 2 (from P3, `85295be`).** Awaited, the desktop check failed every time (5 of 5
   repeats): P3 added the Greenlight tab after Distribution, so opening Distribution leaves the row cut
   at both ends. The app is right; the check was stale, hidden by the missing `await`.
5. **Ruling A (last tab → "start", Distribution → "both") failed in Spanish.** Measured at 1280 px,
   from Overview: in English Distribution leaves the row cut at both ends and Greenlight at the start;
   in Spanish (longer labels) Delivery leaves it cut at both ends and Distribution at the start. A
   check that names a tab depends on the labels' widths.
6. **The fix (ruling Option 1, Pedram).** The desktop check names no tab. At each width where the row
   overflows, each tab in `ALL` is opened from Overview; once the scroll has settled (scrollLeft
   steady over three animation frames, inside an awaited poll), the cut the app shows (`data-cut`)
   must equal the cut the row's own scrollLeft, clientWidth and scrollWidth call for (1 px tolerance;
   worked out in the test, not read from the app), and the open tab must be clear of the fade; the last
   tab in `ALL` must give "start" and at least one tab "both". This test's time limit: 240 s → 420 s.
   The phone check (`:448`) keeps "both or start" (TD-080).
7. **Break-revert of the new check.** `edgeFade.ts` made to ignore the scroll position (`cutStart`
   always false, `cutEnd` whenever the row overflows) → the desktop test fails:
   `1280 distribution: the cut shown matches the scroll position — Expected "match", Received "shown
   end, scroll both (71 of 113)"`; restored. With the app as it is, the test passes on desktop in
   English and in Spanish.
8. **The runs at `6545547`:** lint and typecheck pass; the full e2e suite on the production build,
   61 passed, 11 skipped, in each language order; `slate-tabs.spec.ts` three more times on desktop in
   each language order, 16 passed each. The mail wait and the checklist count seen once in modified
   probe runs did not recur: TD-081 records the observation.

## CI green and close

CI green at `12398d2`, all five jobs: https://github.com/pedram-kh/prodmee-platform/actions/runs/46059027004 (e2e 22m59s, web 4m27s, api 4m03s, image 3m38s, contract
1m46s). `main` is fast-forwarded to "CH-005: CI green and close" after CI is green at it.

_Provenance: drafted by Claude Code_
