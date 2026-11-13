# P1-05 Notifications, activity log, feature flags, Horizon and the scheduler — plan

Status: Plan, awaiting clearance · 2026-11-13 · Author: Claude Code · Branch
`chunk/p1-05-notifications-activity` from `main` `6ae918f` (= `origin/main`) · Inventory:
`P1-05-inventory.md`

## What we are building and why

### Prototype coverage

Lines are in `docs/reference/prodmee-slate-content-crew-ep_vJul23l.html` (vJul23). The prototype has no notifications, activity or sign-in screens
(inventory I6); the screens borrow its pieces. Added after clearance, for review A2 (Pedram's rule
of 2026-11-13).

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

- **What it does:**
  - **An audit record.** Every important action is written to an activity log that nobody can
    change afterwards, not even the application: who signed in (or failed to), who invited whom,
    who changed a role, disabled a member, changed the company's settings or logo, a profile's
    visibility, or a feature flag. Owners and admins see their company's activity on a page they
    can filter by event and by person. Everyone sees their own sign-in history.
  - **Notifications.** A bell in the header shows how many unread notifications you have and
    opens your latest ones. There is a full list with "mark as read" and "mark all as read". The
    first notifications:
    - your invitation was accepted;
    - your role changed;
    - you were disabled or enabled in a company;
    - you were added to a company.

    You are never notified of your own action. A preferences page lets you turn each type on or off
    in the app and by email. Emails go out in your language.
  - **A switch for outgoing email** (`mail.outbound`). In a new environment, no email except
    sign-in codes leaves until someone turns it on, with a read-back. Locally, email still reaches
    Mailpit.
  - **A sturdier background worker.** Horizon replaces the plain queue worker. Sign-in emails have
    their own lane, so they never wait behind photo processing.
  - **A scheduler** runs the daily clean-ups: old uploads and deleted files, expired sign-in codes
    and tokens, old read notifications.
- **How it works:**
  - **Activity:** two tables, following the "company or person, never both" rule:
    `company_activity` (company-owned, behind the fail-closed company scope) and
    `account_activity` (a person's). A third, `platform_activity`, holds platform-wide changes such
    as a global flag (P4).
    - **The database itself refuses** any change or deletion of a row. A trigger raises an error on
      UPDATE, DELETE or TRUNCATE; I tested this against the local superuser.
    - **Rows hold codes and ids only, never names or emails.** Names are looked up when a page is
      shown, so erasing a person never means rewriting the log.
    - **One recorder service** writes every row, inside the same database transaction as the
      change. If the change is saved, so is its record.
  - **Notifications:** our own table, with the company it concerns as a reference, never as the
    owner. They are created after the change is committed, never for the person who acted, and
    filtered by preferences. Emails are queued.
    - The web app asks for the unread count every 30 seconds while the tab is visible. It stops
      when the tab is hidden and asks again as soon as it is visible.
  - **Feature flags:** Laravel Pennant, stored in the database.
    - `feature:set <flag> <on|off>` changes a flag and reads it back, and the change is recorded
      as activity.
    - When `mail.outbound` is off, every email except sign-in codes is still rendered (so a broken
      template still fails) but logged instead of sent.
    - A test fails if a flag exists in code but not in `docs/feature-flags.md`, or the other way
      round.
  - **Worker and scheduler:**
    - The image's `worker` role runs Horizon, with three lanes: `critical` (sign-in codes),
      `default` (invitations, notification emails) and `images` (photo processing, one at a time).
    - A new `scheduler` role runs Laravel's scheduler.
    - Horizon's web dashboard is not exposed: our API has no browser sessions to protect it with.
- **Why this way:**
  - **A database trigger, not just application rules.** "Append-only" enforced only in PHP would be
    one bug or one console command away from an edited audit trail. Database privileges alone do
    nothing here, because the local database user is a superuser. A trigger binds it.
  - **Our own notifications table, not Laravel's stock one.** Laravel's is polymorphic, has no place
    for the company a notification is about, and stores class names as types. Laravel still sends
    the emails.
  - **Polling, not websockets.** Websockets (Reverb) arrive in phase 5. A small count request every
    30 seconds, only while the tab is visible, is cheap and simple.
  - **Separate Horizon lanes.** Horizon's automatic balancing does not give one queue priority over
    another (its own documentation says so). A dedicated lane does.
- **What it does not do yet:**
  - No websockets or push notifications (phase 5); no digests.
  - No admin console (P1-07): flags are changed with the command.
  - No Sícala and no usage tracking (P1-06).
  - No public status page.
  - No retention on the activity log (P2).
  - No Horizon dashboard.
- **Risk:**
  - PROD-DATA RISK: NONE (line below).
  - Two new packages for clearance: `laravel/horizon` and `laravel/pennant`.
  - Changes to the image's entrypoint (the `worker` role runs Horizon; a new `scheduler` role) and
    to the CI workflow (the `e2e` job's PHP extensions).
  - Four events are written in controllers today and move into actions: a small refactor of P1-01
    and P1-02 code, with their tests unchanged.

PROD-DATA RISK: NONE — no environment exists. Seven new empty tables (`company_activity`,
`account_activity`, `platform_activity`, `notifications`, `notification_preferences`, Pennant's
`features`, Laravel's `failed_jobs`) plus triggers and functions created by
structure-only migrations. No migration writes a row; no data command.

## What it will look like

The prototype has no notifications or activity screens (inventory I6). These screens borrow its
pieces:
- the count pill: `nav-tag`, line 1529;
- the unread dot and relative time of the message list: 5994-6036;
- the "Recent activity" table of Settings → Usage: 4197-4218;
- the "who · what · when" lines of the greenlight log: 6691-6694.

The prototype renderings are in `P1-05-screenshots/prototype-*.png`.

| Prototype | Borrowed | New |
|---|---|---|
| ![Messages](P1-05-screenshots/prototype-desktop-messages.png) **Messages** (5994-6036) | A list of rows: avatar, bold name, grey text, a red dot when unread, the time on the right; the empty state | The notification row: an icon per type, "Lucía Pérez accepted your invitation to Acme Films", relative time ("3 min ago" / "hace 3 min") |
| ![Usage](P1-05-screenshots/prototype-desktop-settings-usage.png) **Settings → Usage** (4197-4218) | The red mono section label, a table of time · event · person, the empty state | The company activity page: filters (event, person), "Load more"; owners and admins of the current company, not platform admins |
| ![Greenlight](P1-05-screenshots/prototype-desktop-greenlight-log.png) **Greenlight log** (6691-6694) | "who · what · when" wording | Each activity row reads: "**Ana García** changed **Lucía Pérez**'s role from Member to Admin · 2 h ago" |

```
Header bar (desktop and phone)                 Bell popover (PmPopover)
┌ ☰ │ Team  OWNER          [🔔 3] [+ Invite] ┐  ┌───────────────────────────────────────┐
└───────────────────────────────────────────┘  │ NOTIFICATIONS          Mark all as read│
                                                │ ● Lucía Pérez accepted your     3 min │
Sidebar: … Team · Activity (owners/admins)      │   invitation to Acme Films            │
         · My profile · Settings                │ ● Your role in Beta Studio is   1 h   │
User menu: … Notification settings              │   now Admin                           │
           · Sign-in history · Sign out         │   You were added to Acme Films  2 d   │
                                                │                     View all →        │
                                                └───────────────────────────────────────┘
```

## Design

### Activity (D2, D3; P1, P2, P4, P14)

Platform domain; three tables, one implementation (the C-or-P rule):

| Table | Scope | Columns |
|---|---|---|
| `company_activity` | C (`BelongsToCompany`) | `id`, `company_id`, `actor_id?` → users, `event`, `subject_type?`, `subject_id?`, `properties` jsonb, `created_at` |
| `account_activity` | U | `id`, `user_id` → users, `actor_id?`, `event`, `properties`, `created_at` |
| `platform_activity` | P | `id`, `actor_id?`, `event`, `subject_type?`, `subject_id?`, `properties`, `created_at` |

- **No `updated_at`.**
- **Foreign keys to `users` have no ON DELETE action.** A cascade or set-null would be an UPDATE the
  trigger refuses; accounts are anonymised, never deleted (pii-map).
- **Indexes:** `(company_id, created_at desc)`, `(company_id, event)`, `(company_id, actor_id)`;
  `(user_id, created_at desc)`.
- **Append-only (P1 = A proposed):**
  - **A migration (structure only) creates `prodmee_refuse_change()`** and, on each activity table,
    `BEFORE UPDATE OR DELETE … FOR EACH ROW` and `BEFORE TRUNCATE … FOR EACH STATEMENT` triggers.
    They raise `append-only: <op> on <table> is refused` (SQLSTATE 42501).
  - **The models refuse it as well:** `ActivityRecord::performUpdate`, `delete`, `forceDelete` and
    `truncate` throw before any SQL.
  - **Arch test:**
    - every `*_activity` table has both triggers (`pg_trigger`);
    - only the recorder creates rows (no `::create`, `->save`, `->insert` on activity models outside
      it);
    - no code calls `update` or `delete` on them.
  - **The remaining bypass** is `SET session_replication_role = replica`, superuser only, and is
    named in `05-SECURITY.md` until TD-019 gives production a non-superuser role. That role also
    gets `REVOKE UPDATE, DELETE, TRUNCATE`.
- **What a row holds:**
  - an **event code** from the `ActivityEvent` enum;
  - ids;
  - **`properties` that are validated per event:** each event declares its allowed keys and their
    value types (an enum value, an id, a bool, a list of field names). The recorder refuses
    anything else, so a name, an email, a token or free text cannot be stored by mistake.

  Names are resolved when a page is shown (Identity `Accounts::summaries`), so erasure never needs
  to rewrite a row.
- **One recorder:** `Platform\Services\Activity` with `company(...)`, `account(...)` and
  `platform(...)`.
  - **It is called from actions, inside the action's transaction** (P14 = A): if the change commits,
    so does its record, and if it rolls back, no record says it happened.
  - **Controllers never call it.** The four controller-logged events move into actions:
    - `Logout` (Identity);
    - `UpdateCompany`;
    - `ChangeMemberRole`, `DisableMember` and `EnableMember` (Tenancy).

**Events (D3).** Each is recorded where it already logs (inventory I1), or in the new place.

| Event code | Table | Actor | Subject / properties |
|---|---|---|---|
| `auth.signed_in` | account | the user | — |
| `auth.sign_in_failed` | account | — | `reason` ∈ {wrong_code, expired, already_used} (only when a code exists for an account: I1) |
| `auth.locked` | account | — | — |
| `auth.signed_out` | account | the user | — |
| `auth.disabled` | account | — (console) | `tokens_revoked` (int) |
| `company.created` | company | — (console) | owner → `subject` user |
| `company.settings_changed` | company | actor | `fields` ⊂ {name, default_locale, default_currency} |
| `company.logo_changed` | company | actor | `change` ∈ {set, removed} |
| `invitation.created` / `resent` / `revoked` / `accepted` | company | actor (accepted: the invitee) | subject invitation; `role` |
| `member.role_changed` | company | actor | subject membership; `from`, `to` |
| `member.disabled` / `member.enabled` | company | actor | subject membership |
| `profile.visibility_changed` | account | the user | `from`, `to` |
| `flag.changed` | company (with `--company`) or platform | — (console) | `flag`, `from`, `to` |

The application-log lines stay (D3); the rows are the audit record.

**Reading (D4, P13):**
- `GET /api/v1/company/activity`:
  - owners and admins only (`CompanyPolicy::viewActivity`); members and externals get 403;
  - newest first, cursor pages of 50;
  - filters: `event` (from the enum) and `actor` (a member's user id);
  - the response carries the actor's and subject's display names, resolved now.
- `GET /api/v1/me/sign-ins`: your own `auth.*` rows, newest first, cursor-paged.
- Another company's rows are invisible through the company scope (the tenancy suite).

### Notifications (D5, D6; P7–P9, P15)

| Table | Scope | Columns |
|---|---|---|
| `notifications` | U | `id`, `user_id` → users, `about_company_id?` → companies (a named reference, never `company_id`: tenancy contract 8), `actor_id?` → users, `type`, `data` jsonb (ids and codes only), `read_at?`, `emailed_at?`, `created_at` |
| `notification_preferences` | U | `id`, `user_id`, `type`, `in_app` bool, `email` bool, unique (`user_id`, `type`). Only changed preferences are stored; the defaults live in config |

**Types and defaults (P7 = A proposed):**

| Type | Recipient | When | In-app | Email |
|---|---|---|---|---|
| `invitation_accepted` | the inviter | someone accepts their invitation | on | off |
| `role_changed` | the member | an owner or admin changes their role | on | on |
| `membership_disabled` | the member | they are disabled in a company | on | on |
| `membership_enabled` | the member | they are enabled again | on | on |
| `added_to_company` | the new member | `company:create` makes them owner (later: the admin console) | on | on |

- **Never the actor.** Accepting an invitation adds you to a company by your own action, so it
  gives you no `added_to_company`; your inviter gets `invitation_accepted`.
- **Flow:** the action dispatches `Notify` **after commit**. The notifier skips the actor, applies
  preferences, writes the in-app row, and queues a localised Laravel `Notification` (mail channel
  only, recipient's locale) on the `default` queue.
- **Mail and the flag:** the mail goes through the `mail.outbound` gate. `emailed_at` is set only
  when it is actually sent.
- **API:**
  - `GET /me/notifications` (cursor, newest first; the actor and company names resolved);
  - `GET /me/notifications/unread-count`;
  - `POST /me/notifications/{id}/read`;
  - `POST /me/notifications/read-all`;
  - `GET` and `PUT /me/notification-preferences`.
- **Polling (P8 = A proposed):**
  - the shell asks for the unread count every **30 s while `document.visibilityState` is
    `visible`**;
  - on `visibilitychange` to hidden it clears the timer; on visible again it fetches at once and
    restarts;
  - after an error it backs off to 120 s;
  - opening the bell fetches the latest 8.

  The count request is one indexed `count(*)` on `(user_id) where read_at is null`.

### Feature flags (D7; P5, P6)

- **Installation:** `laravel/pennant`, database driver (the `features` table).
- **Defined flags:** `config/prodmee/flags.php` lists them; P1-05 defines `mail.outbound` only.
  - **A registry test:** the flags defined in code equal the rows of `docs/feature-flags.md`; a new
    flag missing from either side fails.
- **`mail.outbound`** (global scope):
  - **Default (P5 = A proposed):** on when `APP_ENV=local` (Mailpit locally and in e2e); off in
    every other environment (staging, production, and `testing`, where tests set it explicitly). No
    new environment variable.
  - **When the default applies:** Pennant stores the default the first time it is checked (premise
    4). A new deployed environment therefore starts off, and turning it on is a deliberate
    `feature:set` with a read-back.
- **The gate (P6 = A proposed):** a `MessageSending` listener.
  - When `mail.outbound` is off, it returns false. Laravel then stops the send after the message
    is rendered, so a broken template still fails.
  - It logs `mail.suppressed` with the mailable type and the recipient's email HMAC, never the
    address or the body.
  - **Exempt:** sign-in code mail, marked by an `X-Prodmee-Mail: login-code` header set only by
    `LoginCodeMail`.
- **Workers:** `Queue::before(fn () => Feature::flushCache())`, so a long-running worker never acts
  on a stale flag (premise 3).
- **The command:** `php artisan feature:set <flag> <on|off> [--company=] [--dry-run]`.
  - It refuses an unknown flag or a company that does not exist.
  - It prints the value before and the value read back after.
  - It records `flag.changed` (company or platform activity) and logs it.
  - `--dry-run` prints and changes nothing.

### Horizon and the scheduler (D8, D9; P10–P12)

- **Installation:** `laravel/horizon`; `config/horizon.php`.
- **Supervisors (P11 = A proposed):**

| Supervisor | Queues | Processes (production / local) | Jobs |
|---|---|---|---|
| `critical` | `critical` | 1–2 / 1 | `SendLoginCode` |
| `default` | `default` | 1–3 / 1 | `SendInvitation`, notification mail, everything unassigned |
| `images` | `images` | 1 / 1 | `ProcessUserFile`, `ProcessCompanyFile`, `CheckImageWorker` |

- **Retries and failures:**
  - `tries` 3 and `backoff` [10, 60] by default; `timeout` 60 s, 120 s for images.
  - Failed jobs are kept: Horizon trims failed jobs after 7 days, and Laravel's `failed_jobs` table
    keeps them until pruned. They are inspected with `queue:failed` and retried with
    `queue:retry`.
- **The dashboard (P10 = A proposed): not exposed anywhere.** `Horizon::auth(fn () => false)`, so
  `/horizon` answers 403 even locally; a test proves it. `horizon:snapshot` is not scheduled (it
  only feeds the dashboard).
- **Scheduler** (`routes/console.php`), every task with `withoutOverlapping()` and `onOneServer()`:
  - `files:prune --limit=5000` daily at 03:10 (TD-026);
  - `auth:prune` daily at 03:20: login codes 24 h after they expire, tokens 7 days after they
    expire (P12);
  - `notifications:prune` daily at 03:30: read notifications after 90 days, unread after 365 days
    (P12).

  Each new command has `--dry-run` and `--limit`, prints and logs its counts, and has a test that
  it removes nothing it should keep (STANDARDS §2.5).
- **Image entrypoint** (`api/docker/entrypoint.sh`):
  - `worker` runs `exec php artisan horizon` (was `queue:work`);
  - **new `scheduler`** runs `exec php artisan schedule:work`;
  - the usage line is updated.

### Web (D10)

- **The bell** sits in the shell's header bar, right side, on desktop and phone. A count pill
  (capped "9+") opens a `PmPopover` with the latest 8, "Mark all as read" and "View all"; it is
  covered by `expectOverlay`.
- **Pages:**

| Route | Page | Who |
|---|---|---|
| `/notifications` | All notifications, mark read, mark all read | You |
| `/settings/notifications` | Preferences: in-app and email per type | You |
| `/company/activity` | The company activity table, with event and person filters, "Load more" | Owners and admins (nav item "Activity") |
| `/account/sign-ins` | Your sign-in history (signed in, failed, locked, signed out) | You |

- **The user menu** gains "Notification settings" and "Sign-in history".
- **Times** are relative with `Intl.RelativeTimeFormat` (EN/ES); the full date is in a `title`.

### Personal data (D12)

- **pii-map rows:**
  - `notifications.*` (export: yes; erasure: deleted);
  - `notification_preferences.*` (export: yes; erasure: deleted);
  - `account_activity.user_id, actor_id` (export: yes, the person's own rows; erasure: kept, they
    hold ids and codes only and the account row is anonymised);
  - `company_activity.actor_id` (export: the person's own actions; erasure: kept as an id);
  - `platform_activity.actor_id`.
- **The existing planned row `activity_log.actor_id, properties`** ("properties scrubbed of
  names") is replaced. Scrubbing is impossible on append-only rows, and unnecessary because
  `properties` can hold no names (validated per event).
- **Pennant's `features`** holds flag names and scope ids (a company id or global): reviewed, not
  personal.

## Sub-steps (each one ends green on its own)

### S1 — The activity core (Platform)

- **Migrations:**
  - `create_company_activity_table`, `create_account_activity_table`,
    `create_platform_activity_table`;
  - `create_activity_append_only_triggers` (function and triggers; structure only).
- **Code:** models (`ActivityRecord` base that refuses updates and deletes); the `ActivityEvent`
  enum with property schemas; `Services\Activity`.
- **Arch test:** triggers present; writes only in the recorder; no update or delete calls.
- **pii-map rows; tenancy suite for `company_activity`.**
- **Green when:** the API suite, Larastan and Pint pass.

### S2 — Record every D3 event (Identity, Tenancy)

- **Actions:** `Logout`, `UpdateCompany`, `ChangeMemberRole`, `DisableMember`, `EnableMember`.
  Controllers keep only HTTP: the tests of P1-01 and P1-02 stay unchanged and green.
- **Recorder calls** at each event, inside the transaction:
  - the sign-in paths of `AttemptLogin`;
  - `DisableUser`;
  - `CreateCompanyCommand`;
  - `CompanyLogo`;
  - the invitation actions;
  - `SaveProfile` (only when visibility changes).
- **Close TD-011.**
- **Green when:** the API suite, Larastan and Pint pass.

### S3 — Pennant, `mail.outbound`, `feature:set` (Platform)

- **Install:** `laravel/pennant`; publish its config and migration.
- **Flags:** `config/prodmee/flags.php`; the `MessageSending` gate; the `LoginCodeMail` header; the
  `Queue::before` flush.
- **The command:** `feature:set`, recording `flag.changed`.
- **The registry test** against `docs/feature-flags.md`.
- **Close TD-020.**
- **Green when:** the API suite, Larastan and Pint pass.

### S4 — Notifications (Platform, with Identity and Tenancy triggers)

- **Tables:** `create_notifications_table`, `create_notification_preferences_table`.
- **Code:** the types config, the `Notifier` (after commit, skips the actor, applies preferences),
  the mail notifications in EN and ES, `notifications:prune`.
- **API** routes above; OpenAPI and the client.
- **Triggers:** the invitation accept, role change, disable and enable actions, and
  `CreateCompanyCommand`, dispatch `Notify` after commit.
- **Green when:** the API suite, Larastan, Pint and the contract check pass.

### S5 — Horizon, queues, scheduler, image (D8, D9)

- **Install:** `laravel/horizon`; `config/horizon.php` with the three supervisors.
- **Migration:** `create_failed_jobs_table` (T2).
- **Jobs on their queues;** `Horizon::auth` false.
- **Commands and schedule:** `auth:prune`; the schedule in `routes/console.php`.
- **Entrypoint:** `worker` runs Horizon; new `scheduler` role.
- **`smoke-image.sh`:**
  - check 5 waits for `horizon:status` to say running;
  - 5b (`files:check-worker`) now runs through the `images` supervisor;
  - new 5c: the `scheduler` role stays up for 5 s, and `schedule:list` names the three tasks.
- **E2E worker:** `web/e2e/worker-server.mjs` runs `artisan horizon`.
- **Close TD-026.**
- **Green when:** the API suite, the image build and both smoke scripts pass.

### S6 — Web

- **Components:** the bell (`NotificationBell` with `PmPopover`), and `useUnreadCount` (polling
  with visibility).
- **Pages:** notifications, preferences, company activity, sign-in history.
- **Navigation:** the nav item and the user-menu items.
- **i18n:** EN and ES.
- **Green when:** typecheck, lint, format, Vitest and `i18n:check` pass.

### S7 — End to end, screenshots, CI

- **e2e:**
  - `notifications.spec.ts`: an invitation is accepted in a second browser, and the inviter's
    bell shows 1 within one poll; the popover is checked with `expectOverlay`; mark all read.
  - `activity.spec.ts`: the owner's activity page lists the invite, accept and role change, and
    filters by event.
  - Sign-in history; preferences.
- **Screenshots** in EN and ES at both widths.
- **CI:** the `e2e` job's `setup-php` gains `pcntl, posix` (explicit, for Horizon on the runner).
- **Green when:** `npm run e2e` and `npm run e2e:dev` pass three times in a row, and actionlint
  passes.

### S8 — Docs

- `03-DATA-MODEL.md` §4 "as built" (activity split, notifications).
- `00-MASTER-ARCHITECTURE.md` §10 (Horizon, queues, scheduler) and §12.
- `05-SECURITY.md` "Audit" (append-only, its one bypass).
- `feature-flags.md` (`mail.outbound` defaults and the command).
- `tenancy.md` (`company_activity`; `about_company_id`).
- `pii-map.md`; `CLAUDE.md` §7 (`horizon`, `schedule:work`, `feature:set`, the prune commands).
- `07-TESTING.md`.
- Tech debt: TD-011, TD-020 and TD-026 closed; new rows (activity retention; Horizon dashboard if
  ever needed).
- The review, break-reverts, change log, resumption notes; the deploy log (none).

## Tests (by name)

**Activity core** (`tests/Feature/Platform/ActivityTest.php`, `ActivityArchTest.php`):
1. `the database refuses UPDATE, DELETE and TRUNCATE on every activity table` (raw SQL as the
   superuser; SQLSTATE 42501)
2. `activity models refuse update and delete before any SQL`
3. `the recorder refuses properties outside the event's schema` (a name, an email, an unknown key,
   free text)
4. `every activity table has the append-only triggers; only the recorder writes activity rows`
   (arch)
5. `a failed change records nothing; a committed change records exactly one row` (transaction)

**Events** (`tests/Feature/Activity/EventsTest.php`), one per D3 event, for example:

6. `signing in records auth.signed_in; a wrong code records auth.sign_in_failed for that account;
   an unknown email records nothing`
7. `the fifth wrong code records auth.locked`
8. `signing out, disabling an account, creating a company each record their event`
9. `settings changes record the changed fields only; logo set and removed are recorded`
10. `invite, resend, revoke and accept are recorded with the right actor`
11. `role changes record from and to; disable and enable are recorded`
12. `a profile save records profile.visibility_changed only when visibility changes`

**Reading activity** (`tests/Feature/Tenancy/CompanyActivityTest.php`, `SignInsTest.php`):

13. `owners and admins read company activity; a member and an external get 403`
14. `another company's activity is invisible (same user, owner in both)` (tenancy suite)
15. `activity filters by event and actor and pages by cursor, newest first`
16. `names are resolved at read time; no row holds a name or an email`
17. `sign-in history shows only my own auth events`

**Feature flags** (`tests/Feature/Platform/FeatureFlagsTest.php`):

18. `with mail.outbound off no invitation or notification mail is sent, and it is logged`
19. `with mail.outbound off a sign-in code is still sent`
20. `with mail.outbound on, mail is sent`
21. `the default is on in local and off elsewhere`
22. `feature:set reads back, records flag.changed, refuses an unknown flag or company, and
    --dry-run changes nothing`
23. `every flag in code is in docs/feature-flags.md and the reverse`
24. `a worker sees a flag change between two jobs` (`Queue::before` flush)

**Notifications** (`tests/Feature/Platform/NotificationsTest.php`):

25. `accepting an invitation notifies the inviter, not the invitee`
26. `a role change, disable and enable notify the member, never the actor`
27. `company:create notifies the new owner`
28. `preferences turn in-app and email off per type; defaults apply without a row`
29. `notification mail is in the recipient's language and queued on default`
30. `unread count, list (newest first, cursor), mark read, mark all read; another user's
    notification is 404`
31. `notifications are created after commit only`

**Scheduler and Horizon** (`tests/Feature/Platform/SchedulerTest.php`, `PruneTest.php`):

32. `the schedule runs files:prune, auth:prune and notifications:prune daily without overlap`
33. `auth:prune removes only expired codes and tokens past retention; --dry-run changes nothing`
34. `notifications:prune removes only read ones after 90 days and unread after 365`
35. `the Horizon dashboard answers 403, even locally`
36. `jobs run on their queues: login code critical, invitation default, images images`

**Web** (Vitest; every spec ends with axe):

37. `NotificationBell shows the count (9+), opens the latest, marks all read`
38. `useUnreadCount polls every 30 s while visible, stops when hidden, refetches on visible, backs
    off on error`
39. `NotificationsPage, PreferencesPage, CompanyActivityPage (filters, load more), SignInsPage`
40. `Activity is offered to owners and admins only`

**End to end** (desktop EN, phone ES):

41. `notifications: the inviter's bell shows the accepted invitation; mark all read`
42. `activity: the owner sees invite, accept and role change; filter by event`
43. `sign-in history lists this sign-in; preferences save`

## Break-reverts

| # | Mutation | Expected failure |
|---|---|---|
| BR1 | Drop the UPDATE/DELETE trigger in its migration | 1, 4 |
| BR2 | Drop the TRUNCATE trigger | 1, 4 |
| BR3 | `ActivityRecord` allows `update` | 2 |
| BR4 | The recorder skips the property schema | 3, 16 |
| BR5 | Record after commit instead of in the transaction | 5 |
| BR6 | `BelongsToCompany` removed from `CompanyActivity` | `TenancyArchTest`, 14 |
| BR7 | `CompanyPolicy::viewActivity` allows members | 13 |
| BR8 | Record `auth.sign_in_failed` for an unknown email too | 6 |
| BR9 | The mail gate ignores the flag | 18 |
| BR10 | The gate does not exempt login codes | 19 |
| BR11 | Remove the `Queue::before` flush | 24 |
| BR12 | A flag defined in code but not documented | 23 |
| BR13 | The notifier does not skip the actor | 25, 26 |
| BR14 | Preferences ignored | 28 |
| BR15 | `Horizon::auth` allows local | 35 |
| BR16 | `auth:prune` without the expiry condition | 33 |
| BR17 | Polling ignores visibility | 38 |
| BR18 | The bell popover styles scoped | 41 (`expectOverlay`) |
| BR19 | A Spanish key removed | `i18n:check`, `TranslationsTest` |
| BR20 | A pii-map row removed | `PersonalDataMapTest` |

## Translation keys (EN | ES), new

| Key | en | es |
|---|---|---|
| `notifications.title` | Notifications | Notificaciones |
| `notifications.bell` | Notifications ({n} unread) | Notificaciones ({n} sin leer) |
| `notifications.markAllRead` | Mark all as read | Marcar todo como leído |
| `notifications.markRead` | Mark as read | Marcar como leída |
| `notifications.viewAll` | View all | Ver todas |
| `notifications.empty` | You're all caught up. | No tienes notificaciones. |
| `notifications.types.invitation_accepted` | {actor} accepted your invitation to {company} | {actor} aceptó tu invitación a {company} |
| `notifications.types.role_changed` | Your role in {company} is now {role} | Tu rol en {company} ahora es {role} |
| `notifications.types.membership_disabled` | Your access to {company} was disabled | Se desactivó tu acceso a {company} |
| `notifications.types.membership_enabled` | Your access to {company} was enabled again | Se reactivó tu acceso a {company} |
| `notifications.types.added_to_company` | You were added to {company} | Te añadieron a {company} |
| `preferences.title` | Notification settings | Ajustes de notificaciones |
| `preferences.inApp` / `email` | In the app / By email | En la aplicación / Por correo |
| `preferences.saved` | Settings saved | Ajustes guardados |
| `activity.title` | Activity | Actividad |
| `activity.filters.event` / `person` / `all` | Event / Person / All | Evento / Persona / Todos |
| `activity.loadMore` | Load more | Cargar más |
| `activity.empty` | Nothing recorded yet. | Aún no hay actividad. |
| `activity.events.*` | one sentence per event code (D3), e.g. `member.role_changed`: "{actor} changed {subject}'s role from {from} to {to}" | "{actor} cambió el rol de {subject} de {from} a {to}" |
| `signIns.title` | Sign-in history | Historial de inicios de sesión |
| `signIns.events.*` | Signed in / Wrong code / Code expired / Locked after too many tries / Signed out | Inicio de sesión / Código incorrecto / Código caducado / Bloqueado por demasiados intentos / Cierre de sesión |
| `userMenu.notificationSettings` / `signIns` | Notification settings / Sign-in history | Ajustes de notificaciones / Historial de inicios de sesión |
| `shell.nav.activity` | Activity | Actividad |
| `time.relative` | handled by `Intl.RelativeTimeFormat` | — |

**API:**
- **Mail subjects and bodies** for the five notification types, in EN and ES
  (`lang/{en,es}/notifications.php`).
- **Validation messages** for the preferences request.
- **Activity event names** for the email text, where used.

## Dependencies and changes for clearance

| Change | Kind | Why |
|---|---|---|
| `laravel/pennant` (^1) | Composer, runtime | Feature flags (D7). Publishes the `features` migration and `config/pennant.php` |
| `laravel/horizon` (^5) | Composer, runtime | Queues (D8). Publishes `config/horizon.php`; its service provider with `Horizon::auth` false |
| `api/docker/entrypoint.sh` | image | `worker` → `php artisan horizon`; new `scheduler` → `php artisan schedule:work`; the usage line |
| `scripts/smoke-image.sh` | script | Checks 5 (Horizon running), 5b (through `images`), 5c (scheduler) |
| `.github/workflows/ci.yml` | workflow | The `e2e` job's `setup-php` extensions gain `pcntl, posix` (Horizon on the runner). No new job, service or secret |
| `web/e2e/worker-server.mjs` | e2e | Runs `artisan horizon` instead of `queue:work` |

- No new PHP extension (`pcntl`, `posix` and `redis` are in the image).
- No new environment variable (P5 uses `APP_ENV`).
- No npm package.

## Plan questions

**P1 — How "append-only" is enforced (D2, inventory I2).**
- A) **Database triggers** refusing UPDATE, DELETE and TRUNCATE (proven against the superuser), plus
  models that refuse updates and an arch test. `REVOKE` for the production role arrives with
  TD-019.
- B) Privileges only (`REVOKE`): no effect locally, where the role is a superuser.
- C) A, with monthly partitions now (for P2).
- **Recommendation: A.** It is the only option that binds every role we have today.

**P2 — Activity retention.**
- A) **Keep every row for now;** a tech-debt row to partition by month and set a retention period
  before volume matters (trigger: the Staging chunk or 1 M rows).
- B) Monthly partitions now, dropping months older than 24.
- **Recommendation: A.** Volume is tiny until phase 8, and partitioning complicates every migration
  today.

**P3 — What a sign-in row holds.**
- A) **The event, the time and a reason code only:** no IP address and no device.
- B) Also a truncated IP (/24, /48) and a coarse device family.
- **Recommendation: A.** An IP or a device string is personal data. In an append-only table it
  could never be erased (D2 says rows never need rewriting). The history therefore shows when, not
  where; that is an honest limit.

**P4 — Where a global flag change is recorded.**
- A) **`platform_activity`** (scope P, same implementation and triggers), read by the admin console
  in P1-07. A company-scoped change goes to `company_activity`.
- B) The application log and the deploy log only.
- **Recommendation: A.** D3 asks for an audit row, and a platform-wide change belongs to no company
  and no person.

**P5 — The `mail.outbound` default.**
- A) **On when `APP_ENV=local`; off everywhere else** (staging, production, testing). Tests set it
  explicitly.
- B) A new environment variable, `MAIL_OUTBOUND_DEFAULT`.
- **Recommendation: A.** No new setting, and a deployed environment can never start on by
  accident.

**P6 — How the gate works.**
- A) **A `MessageSending` listener** that cancels non-exempt mail when off, after rendering, and
  logs the type and the recipient's HMAC. Sign-in codes are exempt by a header that only their
  mailable sets.
- B) A wrapper that every send goes through.
- **Recommendation: A.** It catches every mail, including future ones, without anyone remembering a
  wrapper.

**P7 — Notification types and defaults** (Design table).
- A) **In-app on for all; email on except `invitation_accepted`.**
- B) Email off for all until the user opts in.
- **Recommendation: A.** Losing or changing access is worth an email; an accepted invitation is
  seen in the app.

**P8 — Polling.**
- A) **30 s while visible;** stop when hidden; fetch at once when visible again; 120 s after an
  error.
- B) 60 s.
- **Recommendation: A.**

**P9 — Where the bell lives.**
- A) **In the header bar,** right side, on every width (the drawer hides the sidebar on phones).
- B) A sidebar nav item with a count, as the prototype's Messages tag.
- **Recommendation: A.** It is visible on phones without opening the drawer.

**P10 — The Horizon dashboard.**
- A) **Not exposed anywhere** (403 even locally). Use `horizon:status`, `queue:failed` and the logs.
- B) Locally only.
- **Recommendation: A** (the kickoff's default). It can be revisited with the admin console's
  session design.

**P11 — Queues and supervisors** (Design table).
- A) **`critical`, `default` and `images` as separate supervisors.**
- B) One supervisor with `balance: false` and ordered queues.
- **Recommendation: A.** B lets a burst of images still delay mail on the same process.

**P12 — Retention of codes, tokens and notifications.**
- A) **Login codes 24 h after expiry; tokens 7 days after expiry; read notifications 90 days;
  unread 365 days.**
- B) Use your judgment.
- **Recommendation: A.**

**P13 — Who reads company activity, and how.**
- A) **Owners and admins;** filters by event and person; cursor pages of 50.
- B) Owners only.
- **Recommendation: A.** It matches who manages members.

**P14 — When the activity row is written.**
- A) **Synchronously, inside the action's transaction.**
- B) Queued after commit.
- **Recommendation: A.** A record cannot be lost or reordered, and a rolled-back change leaves no
  record.

**P15 — The notifications table.**
- A) **Our own table and notifier; Laravel `Notification` for mail only.**
- B) Laravel's `DatabaseChannel` with `uuidMorphs` and the company in `data`.
- **Recommendation: A** (inventory I3).

**P16 — Erasure and export** (D12). As in "Personal data" above.
- Notifications and preferences are deleted on erasure.
- Activity rows are kept (ids and codes only), with the account row anonymised.
- Export includes your notifications, preferences and your own activity.
- **Recommendation: accept.**

## Open items I am tracking but not asking about

- **T1:** the invitation mail (`SendInvitation`) moves to the `default` queue and becomes subject
  to `mail.outbound`. The e2e suite needs it on: `APP_ENV=local`, so it is.
- **T2:** there is **no `failed_jobs` migration** (`api/database/migrations/`), though
  `config/queue.php:123-126` sends failed jobs to that table. Today a job that fails all its tries
  cannot be recorded. S5 adds `create_failed_jobs_table` (structure only) and a test that a failing
  job lands there.
- **T3:** Horizon stores its data in Redis under the app's prefix. The e2e suite uses its own Redis
  databases (11/12), so a developer's Horizon is never touched.
- **T4:** the e2e bell test relies on one 30 s poll at most. The spec reloads the page instead of
  waiting, to stay fast.
- **T5:** the `ActivityEvent` enum is the single list for the API, the filters and the
  translations. A test checks every event has an EN and ES sentence.

## Deploy-log entry

deploy-log entry: none (no environment yet).

## Rulings

Cleared to build on 2026-11-13 by Claude (CTO), relayed by Pedram.

- **P1–P16 = A throughout:**
  - database triggers for append-only;
  - keep all activity for now;
  - sign-in rows hold no IP or device;
  - `platform_activity` for global flag changes;
  - `mail.outbound` on for `APP_ENV=local` and off elsewhere;
  - a `MessageSending` listener;
  - notification defaults as proposed;
  - 30 s polling, paused when hidden;
  - the bell in the header bar;
  - the Horizon dashboard not exposed;
  - three supervisors;
  - retention as proposed;
  - owners and admins read company activity;
  - activity written in the action's transaction;
  - our own notifications table;
  - erasure as proposed.
- **Cleared changes:**
  - `laravel/horizon` and `laravel/pennant`;
  - the entrypoint change (`worker` runs Horizon; a new `scheduler` role);
  - the smoke checks;
  - the e2e worker change.

Conditions:
- **C1. `mail.outbound` fails safe.** If the flag cannot be read (the store is down, an exception),
  non-exempt mail is not sent and the failure is logged; sign-in codes are still sent. Tests for
  both, and a break-revert.
- **C2. The sign-in-code exemption cannot be forged.**
  - The exempting marker is set only by that mailable, in code.
  - It is stripped before sending, so it never leaves the server.
  - No user-controlled value (a name, a company name, a subject, any field) can set it.
  - A negative test with a hostile value, and a break-revert.
- **C3. A tech-debt row:** the sign-in history shows when, not where (P3). The "where" arrives with
  the device list (TD-015, P1-07), in an erasable table.
- **C4. The trigger's superuser bypass** (inventory I2) is recorded against TD-019, so it is closed
  with the application's database role at the Staging chunk.
- **C5. The scheduler role:** the smoke test proves that it starts, that it runs one scheduled
  command in dry-run, and that two scheduler containers do not run a command twice. If that cannot
  be proven locally, it becomes a tech-debt row for Staging.
- **C6.** These rulings are appended here.

Process: build on this branch, each sub-step green. The CI workflow change needs workflow clearance
before any push. Nothing is pushed.

**Walk ruling (2026-11-13, W6, option A):** a sign-in attempt that finds no live code is recorded
as `auth.sign_in_failed` with reason `code_not_valid` when the account had a code issued in the
last 10 minutes. With no recent code it stays unrecorded (inventory I1).
