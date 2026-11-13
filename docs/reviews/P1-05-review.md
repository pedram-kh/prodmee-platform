# P1-05 Notifications, activity log, feature flags, Horizon and the scheduler — review

Status: Cleared — walk passed · 2026-11-13 · Author: Claude Code · Branch
`chunk/p1-05-notifications-activity` · Walk: `P1-05-walk.md`

## What we built and why

### Prototype coverage

Lines are in `docs/reference/prodmee-slate-content-crew-ep_vJul23l.html` (vJul23). The prototype has no notifications, activity or sign-in screens
(inventory I6); the screens borrow its pieces. As built; the same rows as the plan's table (review A2).

| Feature or screen | Coverage | Detail |
|---|---|---|
| Unread count on a bell in the header bar | Partly | **Matches:** the red count pill (`nav-tag`) beside Messages in the sidebar, 1529 (and the EP door's 4747). **Differs:** it sits on a bell button in the header bar, not on a nav item, and shows "9+" above 9. **Added:** the bell itself; the prototype has none |
| Notification panel (opened from the bell) | Partly | **Matches:** the message list's rows: a red unread dot (6010), grey text, the relative time on the right (`timeAgo`), 5994–6036. **Added:** the popover around them, "Mark all as read" and "View all" |
| Notifications page | Partly | **Matches:** the same message-list rows, 5994–6036. **Added:** a page of its own with "Mark all as read" and "Load more"; rows are system events, not messages |
| Notification settings (in the app / by email, per kind) | Not in the prototype | A settings table of five kinds × two channels. Needed so people choose which emails they get, before any real mail is sent. The prototype's only "notify" is a producer emailing cast and crew through `mailto:` (3766–3796), a different feature |
| Notification emails, in the recipient's language | Not in the prototype | The prototype sends no mail of its own (it opens the user's mail client, 3770). Needed so people learn of a role change or an accepted invitation when they are not signed in |
| Company activity page (filters, "Load more") | Partly | **Matches:** Settings → Usage's "Recent activity" table (time · what · who) and its empty state "Nothing recorded yet.", 4197–4218; the greenlight log's "**who** · what · when" lines, 6691–6694. **Differs:** it lists security and membership events, not AI calls. **Added:** filters by event and person, "Load more", owners and admins only |
| "Activity" in the sidebar, for owners and admins | Partly | **Matches:** the nav items and their admin-only gating (Team shows only for admins, 1522–1523). **Added:** the Activity entry |
| Sign-in history | Not in the prototype | The prototype has no sign-in at all. Needed so a person can see their own sign-ins, failed codes and lockouts (when, not where: TD-032) |
| "Notification settings" and "Sign-in history" in the user menu | Partly | **Matches:** the user menu built in P1-03 from the sidebar's user row. **Added:** the two entries |
| Append-only activity tables, recorded in each action's transaction | Not in the prototype | The prototype keeps its logs as arrays in browser state that anyone can change (`state.usage.log`, 4197; `gl.log`, 6691). Needed for an audit trail that cannot be rewritten (TD-011) |
| `mail.outbound` flag, `feature:set` | Not in the prototype | Server-side. Needed so no environment sends real mail until someone turns it on (TD-020) |
| Horizon queues, the scheduler role, the nightly prunes | Not in the prototype | Server-side; the prototype runs everything in the browser. Needed to send mail and process images off the request, and to clean up expired codes, tokens, uploads and notifications (TD-026) |

The screens as built are in `P1-05-screenshots/` (18–23), next to the prototype renderings
(`prototype-*.png`).

The platform now remembers who did what, tells people when something concerns them, and keeps
outbound mail switched off until it is turned on on purpose.

- **An activity log nobody can rewrite.** Sign-ins, invitations, role and membership changes,
  company settings, logo and profile visibility, and flag changes are recorded. They go to three
  tables, one per owner kind: company, account and platform. The database refuses to change or
  delete a row. Owners and admins see their company's activity; everyone sees their own sign-in
  history.
- **Notifications.** A bell in the header shows the unread count, and a full page lists them.
  Settings choose, per kind, in the app and by email. Email goes in the recipient's language.
- **A switch for outbound mail.** `mail.outbound` is on only on a developer's machine. Elsewhere
  nothing is sent except sign-in codes, until an operator turns it on.
- **Horizon and the scheduler.** Three queues (sign-in codes first, then mail, then images). A new
  `scheduler` role in the image runs the nightly clean-ups. TD-011, TD-020 and TD-026 are closed.

## What shipped

| Sub-step | Commit | What |
|---|---|---|
| Inventory and plan | `8c9eeea` | `P1-05-inventory.md`, `P1-05-plan.md` |
| Rulings | `4e961bb` | P1–P16 = A, C1–C6 appended to the plan |
| S1 | `a948e5b` | Activity core: three tables, append-only triggers, `ActivityRecord`, `ActivityEvent` schema, one recorder |
| S2 | `a5616fb` | Every D3 event recorded in its action's transaction; new actions `Logout`, `UpdateCompany`, `ChangeMemberRole`, `DisableMember`, `EnableMember` |
| S3 | `6fd542c` | Pennant, `mail.outbound`, the `MessageSending` gate (C1, C2), `feature:set` |
| S4 | `f613cd7` | Notifications, preferences, `SendNotificationMail`, `notifications:prune`, the API |
| S5 | `11272bf` | Horizon (three supervisors), `failed_jobs`, `auth:prune`, `jobs:prune-failed`, `scheduler:heartbeat`, the schedule, image roles `worker` (Horizon) and `scheduler`, smoke checks (C5) |
| S6 | `8246409` | Activity read API (`GET /company/activity`, `GET /me/sign-ins`); web: bell, notifications, settings, activity and sign-in pages, EN/ES |
| S7 | `2dc29cf` | e2e spec; the activity page fix found by e2e; the rollback test; CI `pcntl, posix` |
| Tests | `c303dec` | Tests for the three break-revert survivors (BR8, BR13, BR17); the Larastan fix in the rollback test |
| Docs | (this commit) | Review, break-reverts, gate board, screenshots, docs and tech debt |

New routes (all `/api/v1`, signed in):
- `GET /me/sign-ins`;
- `GET /me/notifications`, `GET /me/notifications/unread-count`, `POST /me/notifications/read-all`,
  `POST /me/notifications/{id}/read`;
- `GET /me/notification-preferences`, `PUT /me/notification-preferences`;
- `GET /company/activity` (owners and admins).

Migrations (structure only; none writes a row):
- `create_company_activity_table`, `create_account_activity_table`,
  `create_platform_activity_table`, `create_activity_append_only_triggers`;
- `create_features_table`, `create_notifications_table`, `create_notification_preferences_table`,
  `create_failed_jobs_table`.

Dependencies (cleared): `laravel/horizon` 5.51 (it brings `laravel/sentinel`) and
`laravel/pennant` 1.27.

## Decisions and how each was met

| Ruling | As built |
|---|---|
| P1 database triggers | `prodmee_refuse_change()`: per-row UPDATE/DELETE and per-statement TRUNCATE, SQLSTATE 42501; the models refuse first (BR1–BR3) |
| P2 keep all activity | No prune for activity; TD-033 (retention and partitions) |
| P3 no IP or device | Sign-in rows hold the account id and a reason code only; TD-032 (C3) |
| P4 `platform_activity` for global flags | `feature:set` records `flag.changed` there; with `--company`, in `company_activity` |
| P5 on for local only | `Feature::define` per registered flag: on when `APP_ENV` is in `default_on_in` |
| P6 `MessageSending` listener | `App\Support\Mail\OutboundMailGate` (C1, C2 below) |
| P7 defaults | `config/prodmee/notifications.php`: in-app on for all; email off for "invitation accepted" |
| P8 30 s polling, paused when hidden | `notificationsStore`: 30 s while visible, 120 s after an error, nothing while hidden (BR17) |
| P9 bell in the header bar | `AppShell` header, after the page header slot; phone check in e2e |
| P10 dashboard not exposed | Routes removed after boot and `Horizon::auth` refuses (BR15); TD-034 |
| P11 three supervisors | `critical`, `default`, `images` (deviation 3: images timeout 80 s) |
| P12 retention | Codes 24 h after expiry, tokens 7 days after expiry, notifications read 90 / unread 365 days, failed jobs 7 days |
| P13 owners and admins | `CompanyPolicy::viewActivity` (BR7) |
| P14 in the action's transaction | Every recorder call is inside the action's `DB::transaction` (BR5) |
| P15 our own table | `notifications` with `about_company_id` and `actor_id` |
| P16 erasure | `pii-map.md` v1.4: activity keeps ids only; notifications and preferences are deleted |

## Conditions

- **C1 — fails safe.** `Flags::mailOutbound()` catches any error, logs `flags.read_failed` and
  answers off. Test: `FeatureFlagsTest` "if the flag cannot be read, non-exempt mail is not sent
  and the failure is logged; a sign-in code is still sent". Break-revert C1 (a failed read answers
  on) fails it.
- **C2 — the exemption cannot be forged.**
  - It needs both the `X-Prodmee-Mail: login-code` header, which only `LoginCodeMail::headers()`
    sets, and Laravel's own `__laravel_mailable` record of the class. Laravel merges that record
    last, so view data cannot override it.
  - The header is removed from every message before sending.
  - Test: "the sign-in exemption cannot be forged by a header, a subject or a hostile name (C2)".
    A forged mailable sets the header, and an invitee name holds CRLF and the header text.
  - Break-reverts C2a (header alone) and C2b (header not stripped) both fail.
- **C3 —** TD-032 (when, not where), cross-referenced on TD-015.
- **C4 —** TD-019 widened: the superuser and table-owner bypass, closed by the application role
  (`SELECT, INSERT` only) at the Staging chunk.
- **C5 — the scheduler role.** `smoke-image.sh` proves each part:
  - 5c: the four prunes run in `--dry-run`, plus `schedule:list`;
  - 5d: two `scheduler` containers produce one heartbeat per minute, for example
    `{"…1115":0,"…1116":0,"…1117":1}`;
  - `SchedulerTest` pins `onOneServer` and `withoutOverlapping` on every command.

  The honest result of the container break-revert is in the break-reverts file (C5b): with only
  `onOneServer` removed, `withoutOverlapping`'s shared lock still prevented the double run. With
  both removed, the check fails (`"…146":2`). No tech-debt row was needed.
- **C6 —** appended to the plan in `4e961bb`.

## Gate board (final, verbatim)

Run at `c303dec` with the docs staged, on Node 26: **19 of 19 green**. The first attempt ran
under Node 22, because the script's `nvm use` was in a subshell. `npm ci` refused it
(`engine-strict`), and that board also caught a Larastan error in the new rollback test (fixed in
`c303dec`). That board was discarded and the whole board run again. The image smoke test was then
rerun alone, because the filter had dropped the 5b, 5d and 6 lines. File:
`docs/reviews/P1-05-gate-board.txt`.

```text
node v26.13.1, npm 11.20.0
$ git rev-parse --short HEAD && git status --short | grep -v "^[AM]  " | head; true
c303dec
AM docs/reviews/P1-05-gate-board.txt
exit=0

$ cd api && composer test
  Tests:    425 passed (2174 assertions)
  Duration: 20.22s
exit=0

$ cd api && composer analyse
 [OK] No errors                                                                 
exit=0

$ cd api && composer format:check
{"tool":"pint","result":"passed"}
exit=0

$ cd api && composer audit --no-dev
No security vulnerability advisories found.
exit=0

$ cd web && npm ci
added 525 packages, and audited 526 packages in 4s
exit=0

$ cd web && npm run typecheck
> vue-tsc --build
exit=0

$ cd web && npm run lint
> eslint . && stylelint "**/*.{css,vue}"
exit=0

$ cd web && npm run format:check
All matched files use Prettier code style!
exit=0

$ cd web && npm run test
 Test Files  36 passed (36)
      Tests  113 passed (113)
exit=0

$ cd web && npm run i18n:check
> prodmee-web@0.0.0 i18n:check
> node scripts/i18n-check.ts
i18n:check passed: locales in /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/src/i18n have identical keys and no empty values.
exit=0

$ cd web && npm audit --omit=dev
found 0 vulnerabilities
exit=0

$ scripts/check-contract.sh
Contract check passed: api/openapi and web/src/api/generated match the code.
exit=0

$ cd web && npm run e2e
  14 passed (43.9s)
exit=0

$ cd web && npm run e2e:dev
  14 passed (51.2s)
exit=0

$ scripts/smoke-web.sh
== Web smoke test passed.
exit=0

$ docker build -t prodmee-api:local api/
#25 naming to docker.io/library/prodmee-api:local done
exit=0

$ scripts/smoke-image.sh prodmee-api:local
# (rerun alone with every PASS line; the board's first filter dropped 5b, 5d and 6)
== Image: prodmee-api:local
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
PASS  4. docker logs: [2026-11-13 11:58:36] production.WARNING: Health check failed {"check":"redis","exception":"RedisException","message":"Network is unreachable"} 
PASS  5. worker running Horizon after 5 s:  INFO Horizon is running. 
PASS  5b. worker processed an image (images supervisor): The worker processed an image: 80×40 JPEG (EXIF orientation 6) → 40×40 WebP.
PASS  5c. the four prune commands run in --dry-run; schedule:list names them and the heartbeat
PASS  5d. two scheduler containers, one run per minute: {"202611131157":0,"202611131158":1,"202611131159":1}
PASS  6. gd (JPEG, PNG, WebP), exif, pcntl and posix loaded: {"gd":true,"webp":true,"jpeg":true,"png":true,"exif":true,"pcntl":true,"posix":true}
PASS  6. runs as uid 10001
PASS  6. no HEALTHCHECK in the image ({"Test":["NONE"]})
PASS  6. no dev packages in vendor/
PASS  6. no .env, .env.example or docker/ build folder in /app
PASS  6. no log files inside the container (LOG_CHANNEL=stderr)
== Image smoke test passed.
exit=0

$ docker run --rm -v "$PWD":/repo --workdir /repo rhysd/actionlint:1.7.12 -color=false && echo actionlint-ok
actionlint-ok
exit=0
```

## Break-reverts

All 26 cases fail their check as expected; `docs/reviews/P1-05-break-reverts.md` has the log.
The first run had three survivors (BR8, BR13, BR17). Each was a missing test, and each now has
one. BR5's planned check could not catch its mutation, which is why the rollback test was added
in S7.

## CI

The workflow change below was cleared by Claude on 2026-11-13.

`chunk/p1-05-notifications-activity` pushed at `ff80d1e` (`P1-05: walk and clearance`): https://github.com/pedram-kh/prodmee-platform/actions/runs/43475678665,
**all five jobs green on the first run**. It was the first CI run with Horizon as the e2e worker,
the scheduler smoke checks and the `pcntl`/`posix` extensions.
- api: 1 m 41 s (Pest 426 passed)
- web: 1 m 33 s
- contract: 1 m 03 s
- e2e: 3 m 20 s (14 passed in 1.6 m; no failure, so TD-035 did not recur)
- image: 4 m 05 s

The image log shows:
- `PASS  5. worker running Horizon after 5 s`;
- `PASS  5b. worker processed an image (images supervisor)`;
- `PASS  5c. the four prune commands run in --dry-run`;
- `PASS  5d. two scheduler containers, one run per minute: {"…1745":0,"…1746":0,"…1747":1}`;
- `PASS  6. gd (JPEG, PNG, WebP), exif, pcntl and posix loaded`.

The e2e job's worker output is not in the log, because Playwright keeps its web servers' output
to itself. Every sign-in in the suite needs a code from the `critical` queue, which only Horizon
serves, and all 14 tests passed. The e2e job also printed "Failed to save" for the Composer cache:
another job had already saved that key, so this is harmless.


The change:

```diff
-          extensions: pdo_pgsql, redis, gd, exif
+          extensions: pdo_pgsql, redis, gd, exif, pcntl, posix
```

The change is in the `api`, `contract` and `e2e` jobs. The plan named only `e2e`, but Horizon's
`composer.json` requires `ext-pcntl` and `ext-posix`, so every job that runs `composer install`
needs them. setup-php usually builds them in; declaring them makes it explicit. `actionlint`
passes (gate board). The production image already loads both (smoke check 6).

## End to end and screenshots

- `web/e2e/notifications-activity.spec.ts`, desktop EN and phone ES:
  - the owner invites, and the invitee accepts in a second browser;
  - a member gets no Activity link, and the page refuses;
  - the invitee's sign-in history, and their notification settings (email off for role changes,
    saved, still off after a reload);
  - the owner's bell counts the acceptance; the panel passes `expectOverlay`; mark all read;
  - a role change reaches the invitee's notifications page;
  - the owner's activity lists invite, accept and role change, newest first, and the filter by
    event keeps only role changes;
  - on phones, the header holds the bell in the same row.
- Runs on the final spec, all 14 of 14:
  - `npm run e2e` three times in a row: 43.6 s, 46.6 s, 46.5 s;
  - `npm run e2e:dev`: 48.3 s;
  - the two screenshot runs: 47.3 s, 44.0 s;
  - the gate board's `e2e` (43.9 s) and `e2e:dev` (51.2 s).

  Before the invitee language change, the same suite had passed three times, plus `e2e:dev` once
  and the swapped screenshot run (deviation 10 covers the one failure).
- Screenshots `docs/reviews/P1-05-screenshots/`: `{desktop,phone}-{en,es}-{18-sign-ins,
  19-notification-settings,20-notification-panel,21-notifications,22-activity,
  23-activity-filtered}.png` (24 files), plus the three prototype references from the plan.

## For Pedram's walk

Setup, once (Docker running):

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform && git switch chunk/p1-05-notifications-activity
```

```bash
docker compose up -d --wait
```

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && composer install && php artisan migrate
```

The migrations add eight tables and write no rows. Your PHP needs the `pcntl` and `posix`
extensions for Horizon (`php -m | grep -E 'pcntl|posix'`).

Then three terminals. The worker is now **Horizon**: `queue:work` alone would only process the
`default` queue, and sign-in codes are on `critical`.

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan serve --port=8010
```

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan horizon
```

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/web && nvm use && npm ci && npm run dev
```

`mail.outbound` is on only when your `api/.env` has `APP_ENV=local`. I have not read your
`.env`. If invitation mail does not reach Mailpit (http://localhost:8030), check its status with
the command below. If it says off, turn it on with `feature:set mail.outbound on`.

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan feature:set mail.outbound on --dry-run
```

The walk:

| # | Step | Expect |
|---|---|---|
| W1 | Sign in; choose a company you own | A bell in the header bar, at the right |
| W2 | **Team** → **Invite**: an address only Mailpit sees (for example `walk-b@example.test`), as Member. Open the mail in Mailpit, open its link in a private window, sign in by code (from Mailpit) and accept | The invitee lands on home in your company |
| W3 | Back in your window, wait up to 30 s (or reload) | The bell shows a count; it opens on its own surface with "… accepted your invitation to …"; **Mark all as read** clears the count |
| W4 | **Team**: change the invitee's role to Admin. In the private window, reload | Their bell shows "Your role in … is now Admin"; Mailpit has the mail, in their language |
| W5 | Sidebar → **Activity** | Role change, acceptance, invitation, newest first, with names; **Event** → "Role changed" keeps only that row |
| W6 | Private window: user menu → **Sign-in history** | Their sign-in, with its time (when, not where: TD-032). Try a wrong code once in another sign-in: it is listed as a failed attempt |
| W7 | Private window: user menu → **Notification settings**: untick **By email** for "Your role changes", **Save**. In your window change their role back to Member | Their bell shows it; no new mail in Mailpit |
| W8 | `php artisan feature:set mail.outbound off`, then invite another address; then sign out and request a sign-in code | No invitation mail in Mailpit; the sign-in code still arrives. Turn it back on with `feature:set mail.outbound on` |
| W9 | Phone width (375px): Notification settings and the bell | Menu button, title, Save and the bell on one row; the panel above the page |

W8 writes a flag value and a `flag.changed` row in your local database; that is the command's
purpose.

Optional:

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan schedule:list
```

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/web && npm run e2e
```

## Review additions (A1, A2)

After the code review passed (CI workflow change cleared), two additions in one docs and tooling
commit:
- **A1 — e2e evidence is never discarded.**
  - `npm run e2e` runs `web/scripts/e2e-run.mjs`. Each run gets its own
    `web/test-results/runs/<time>/` folder with:
    - `output.log`, the whole list-reporter output;
    - `results.json`, each test with its error;
    - `artifacts/`, with the traces, screenshots and error context of failed tests.
  - Traces are kept on failure (`retain-on-failure`), and a later run no longer deletes them. CI's
    artifact path (`web/test-results`) is unchanged.
  - The gate-board script is committed as `scripts/gate-board.sh`. It prints the e2e gates' whole
    output, any failing gate's whole output, and keeps every full log in `.gate-board/<time>/`.
  - Proof: the forced BR18 failure ran through `npm run e2e`, and then a passing run. The first
    run's folder kept `output.log`, naming
    `✘ [desktop] › e2e/notifications-activity.spec.ts:31:1 › notifications, …`. It also kept
    `results.json`, with `Error: notification panel background is opaque (rgba(0, 0, 0, 0))`,
    and `artifacts/…/trace.zip`, after the second run.
  - The whole board was run again through `scripts/gate-board.sh` with these changes staged:
    **19 of 19 green**, with every e2e test listed (`docs/reviews/P1-05-gate-board-a1.txt`).
  - Deviation 10's failure stays **unexplained and unreproduced**. It is TD-035, and its next
    occurrence is a STOP: investigate before anything else.
- **A2 — prototype coverage first.** It is now a required part of "What we are building and why"
  (`PROCESS.md` §4, `CLAUDE.md` §3). It is applied to `P1-05-plan.md` and to this review (above).

## Walk (2026-11-13, at `3a377ba`) and walk fixes

Pedram's walk: W1–W5 and W7–W9 passed. **W6 failed:** after a wrong code was entered for an
account, and the account then signed in, its Sign-in history showed only "Signed in".

**Found in Pedram's walk, not by any test.**

**Cause (F1).** The suspected cause was a failure record rolled back together with the failure.
It is not the cause:
- `AttemptLogin` runs no transaction at all.
- The only D3 events that record a failure or refusal are `auth.sign_in_failed` and
  `auth.locked`, and neither is written inside one. A refused invitation is logged, not a D3
  event.
- Reproduced in the browser against the dev server (sign out, request a code, wrong code, right
  code, Sign-in history): a wrong 6-digit code **is** sent, refused (422), recorded
  (`{"reason": "wrong_code"}`) and listed as "Wrong code".

The server log of the walk shows what happened instead:
- At 17:01–17:03 UTC, three sign-ins **consumed their code and then failed** with a 500. The
  P1-05 tables were not migrated yet.
- I then told Pedram the same code "should still be valid, because a failed sign-in rolls back".
  **That was wrong:** the code had already been consumed.
- The retries at 17:04:58 and 17:05:00 found no live code (reason `no_code`). Inventory I1 had
  ruled that reason unrecorded, so that nobody could write to someone's history without a code
  being issued. A new code was requested, and the sign-in at 17:05:36 was the only row.

From the user's side that was a refused code, and the history did not show it.

**Fix (F2), ruled 2026-11-13** (option A, recorded in the plan's Rulings):
- An attempt with no live code is recorded as `auth.sign_in_failed {"reason": "code_not_valid"}`
  ("Code no longer valid" / "Código ya no válido") **when the account had a code issued in the
  last 10 minutes**, the code's lifetime.
- With no recent code it stays unrecorded, so I1's protection holds: writing to someone's history
  still requires sending them a code first (3 per 10 minutes).
- A successful sign-in and its record are unchanged.
- No transaction was added: a failure's record is a plain insert that the refusal cannot undo.

**Test gap (F3).** `EventsTest` "signing in records auth.signed_in; a wrong code records
auth.sign_in_failed for that account; an unknown email records nothing" passed, and was right
about what it tested:
- it asserted a `wrong_code` row after a 422;
- it asserted no row for an unknown email, and (since review S7) for an account with no code.

No test, API or e2e, entered a code that had been used, which was the walk's path. The e2e suite
never entered a wrong code at all. Added:
- **API:** `EventsTest` "every refused sign-in leaves its record in the database after the 422
  (walk W6)". It reads `account_activity` directly after each response: wrong code, a used code
  (`code_not_valid`), an expired code, and none after 10 minutes with no code.
- **e2e:** the invitee enters a wrong code first (refused, 422), signs in, and then retries the
  used code. The request is sent directly, because the page never offers a used code back and
  another code request would pass the suite's per-IP code limit. Sign-in history must then list
  "Code no longer valid" and "Wrong code".
- **Break-reverts** (in `P1-05-break-reverts.md`):
  - W6a, the old behaviour restored: both the API test and the e2e fail.
  - W6b, the suspected cause (a failure's record written inside a transaction that the refusal
    rolls back): the API test fails.

Gate board after the walk fixes, run with `scripts/gate-board.sh` and the fixes staged: **19 of 19
green**. Pest has 426 tests, Vitest 113, and e2e and e2e:dev each pass 14 of 14
(`docs/reviews/P1-05-gate-board-walk.txt`).

## Deviations and honest limits

1. **One e2e spec, not two.** The plan named `notifications.spec.ts` and `activity.spec.ts`. One
   spec, `notifications-activity.spec.ts`, covers both, because the activity and the
   notifications come from the same invite, accept and role change.
2. **The Horizon dashboard does not exist** (test 35 asked for 403). Its routes are removed after
   boot, because `PublicRoutesTest` allows only `/api/v1` routes, and `Horizon::auth` refuses
   anyway. Test: "the Horizon dashboard does not exist, even locally".
3. **The `images` supervisor's timeout is 80 s**, not the planned 120 s. A timeout must stay below
   the Redis `retry_after` (90 s), or a slow job would be handed to a second worker.
4. **`laravel/sentinel`** arrived as Horizon's own dependency.
5. **Additions:**
   - `scheduler:heartbeat`, the command that makes C5 provable;
   - `jobs:prune-failed`, because the new `failed_jobs` table holds a failed sign-in-code job's
     email (`pii-map.md`).
6. **Notification mail is a Mailable**, not a Laravel Notification class. P15 chose our own table,
   and the mailable goes through the same gate.
7. **CI extensions in three jobs**, not only `e2e` (see CI).
8. **A defect found by e2e and fixed in S7.** On a direct page load the companies arrive after the
   activity page mounts. The page decided "not allowed" too early and never loaded. It now loads
   when the role is known. A Vitest regression test was added (BR21).
9. **Break-revert gaps** found and closed (BR5, BR8, BR13, BR17); C5b's honest result (above).
10. **One unexplained e2e failure.** In the first screenshot run (EN desktop / ES phone), 1 of 14
    tests failed and the run took 1.3 min instead of ~47 s. The output filter kept only the
    summary, so the failing test and its message were lost; the trace was overwritten by the next
    run. It did not recur in any of the later runs (10 runs since, all green). The concurrent Pest run
    at that moment uses separate databases (`prodmee_test`, Redis 14/15), so it is not the cause.
    Retries stay 0, so if it recurs, CI fails. Since review A1 the whole output and trace are kept.
    It is unexplained and unreproduced; TD-035 makes its next occurrence a STOP.
11. **Screenshots in Spanish.** An invited account starts in the company's language (English
    here), so in the Spanish runs the invitee picks Español from the user menu first.
12. **What the history does not show:** where a sign-in came from (TD-032). The append-only
    triggers can be bypassed by a superuser or the table owner, as the local role is (TD-019, C4).
13. **Existing companies have no history.** Activity starts with this chunk; nothing is
    backfilled, by design (no data writes).

## Deferred (with triggers)

- TD-032 sign-in "where" (P1-07, with TD-015).
- TD-033 activity retention and partitions (one million rows, or the phase 8 import).
- TD-034 a Horizon dashboard (the first incident that needs it).
- TD-019 widened (C4).
- TD-035 the unexplained e2e failure (its next occurrence: STOP and investigate).
- After a sign-in that consumes its code and then fails on the server, the code is gone and the
  person must request another (no transaction around sign-in; seen in the walk, harmless).

## Deploy-log entry

deploy-log entry: none (no environment yet). At the Staging chunk:
- run the `worker` (Horizon) and `scheduler` roles, one scheduler is enough but two are safe;
- `mail.outbound` stays off until Pedram turns it on with `feature:set mail.outbound on`;
- the application database role gets `SELECT, INSERT` only on the activity tables (TD-019).

## Spot-checks performed

- Read every screenshot of the bell panel, activity and settings at both widths before committing.
  That is how the English invitee pages in the Spanish runs were found (deviation 11).
- `git status` clean after each break-revert restore (the log shows each).
- The contract check passes after staging (it compares the regenerated files with the index).
