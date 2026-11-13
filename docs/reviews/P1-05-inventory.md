# P1-05 Notifications, activity, flags, Horizon, scheduler — inventory

Status: Read-only inventory · 2026-11-13 · Author: Claude Code · Branch
`chunk/p1-05-notifications-activity` from `main` `6ae918f` (= `origin/main`)

PROD-DATA RISK: NONE — read-only. The one database statement ran inside a transaction on a
temporary table in the throwaway `prodmee_test` database and was rolled back (I2 probe).

## I1 — Where auth and company events are logged today

Every `Log::info`/`Log::warning` with an event code, mapped to the activity events of D3.
Paths are relative to `api/`.

| D3 event | Logged today | Knows the user / company? | Note |
|---|---|---|---|
| Sign-in succeeded | `app/Domain/Identity/Actions/AttemptLogin.php:84` `auth.login.succeeded` | user, token id | — |
| Sign-in failed | `AttemptLogin.php:109` `auth.login.failed` (reason, `email_hmac`) | **email HMAC only** | A login code exists only for an existing, enabled account (`IssueLoginCode.php:26-53`). So a failure on an existing code can be tied to that account server-side; a failure with no code cannot (and must not, to reveal nothing) |
| Sign-in locked | `AttemptLogin.php:54` `auth.login.locked` (`email_hmac`) | email HMAC only | As above: the code's email identifies the account |
| Sign-out | `app/Domain/Identity/Http/Controllers/LogoutController.php:25` `auth.logout` | user | Logged in a **controller** (D2: controllers must not write activity) |
| Account disabled | `app/Domain/Identity/Actions/DisableUser.php:26` `auth.user.disabled` | user; no actor (a console command) | — |
| Company created | `app/Domain/Tenancy/Console/CreateCompanyCommand.php:88` `company.created` | company, owner | — |
| Company settings changed | `app/Domain/Tenancy/Http/Controllers/CompanyController.php:57` `company.updated` | company, actor | Logged in a **controller**; which fields changed is not recorded |
| Logo changed | **none** | — | `Actions/CompanyLogo.php` `ready()` and `remove()` log nothing |
| Member invited | `app/Domain/Tenancy/Actions/CreateInvitation.php:73` `company.invitation.created` | company, invitation, actor | — |
| Invitation resent | `Actions/ResendInvitation.php:35` | company, invitation, actor | — |
| Invitation revoked | `Actions/RevokeInvitation.php:23` | company, invitation | — |
| Invitation accepted | `Actions/AcceptInvitation.php:88` | company, invitation, user | Refusals at `:83`, `:118`, `:142` (not in D3; they stay as application-log lines) |
| Role changed | `Http/Controllers/MembersController.php:80` `company.member.role_changed` (from, to) | company, member, actor | **controller** |
| Member disabled / enabled | `MembersController.php:96`, `:111` | company, member, actor | **controller** |
| Profile visibility changed | **none** | — | `Identity/Actions/SaveProfile.php:31` writes it silently |
| Feature flag changed | **none** (no flags yet) | — | Pennant is not installed |

**Missing:** the logo change, the visibility change and flag changes have no log line today. Four
events are written in controllers; they move into actions, so a recorder service, not a
controller, writes the row (D2).

**Not in D3, kept as application-log lines only:**
- `auth.code.requested` and `auth.code.ignored` (`IssueLoginCode.php:26, 32, 53`);
- `company.access.denied` (`SetCurrentCompany.php:79`);
- the invitation mail lines (`SendInvitation.php:39, 46, 68`);
- `files.upload.rejected`.

## I2 — Append-only in Postgres

The local database role `prodmee` is a **superuser** (`docker-compose.yml:10-20`; probe below), so
privilege-based protection proves nothing locally.

| Option | Refuses UPDATE / DELETE / TRUNCATE | Binds a superuser | Tests | Retention |
|---|---|---|---|---|
| **(a) Triggers:** `BEFORE UPDATE OR DELETE … FOR EACH ROW` and `BEFORE TRUNCATE … FOR EACH STATEMENT`, both raising an error; created by a structure-only migration | yes, all three (probe) | **yes**, except `SET session_replication_role = replica`, which only a superuser can set and which disables triggers | Pest's `RefreshDatabase` rolls back transactions (no DELETE); `migrate:fresh` drops the tables (DDL, unaffected); nothing in the suites truncates | Deleting old rows is refused too. Retention means dropping whole partitions or a superuser maintenance window |
| (b) Privileges: `REVOKE UPDATE, DELETE, TRUNCATE` from the application role | yes, for that role | **no**: the owner and superusers keep every right | Needs a separate application role (none exists: TD-019) | — |
| (c) Partitioning by month (declarative) | no, on its own | — | More DDL in migrations | Old months dropped as whole partitions (DDL), without touching rows |

Probe (verbatim; a temporary table in `prodmee_test`, inside a transaction that was rolled back):

```text
ERROR:  append-only: UPDATE on probe_activity is refused
CONTEXT:  PL/pgSQL function pg_temp_4.refuse() line 2 at RAISE
ERROR:  append-only: DELETE on probe_activity is refused
CONTEXT:  PL/pgSQL function pg_temp_4.refuse() line 2 at RAISE
ERROR:  append-only: TRUNCATE on probe_activity is refused
CONTEXT:  PL/pgSQL function pg_temp_4.refuse() line 2 at RAISE
    ?column?    
----------------
 superuser=true
(1 row)

       ?column?        
-----------------------
 after replica role: c
(1 row)

 ?column? 
----------
 rows: 1
(1 row)

```

So:
- Triggers hold against the superuser used locally.
- The one bypass (`session_replication_role`) needs superuser rights. Production's application
  role must not be a superuser; that comes with TD-019 (database roles, Staging chunk).
- Privileges (b) are worth adding then too, as a second layer.

## I3 — Laravel database notifications with UUID users

Laravel's `DatabaseChannel` writes to a `notifications` table made by `make:notifications-table`:
`id` (uuid), `type`, `notifiable_type` + `notifiable_id` (`morphs`), `data` (text), `read_at`,
timestamps.

| Data model (§4) | Laravel's table | Fit |
|---|---|---|
| `user_id` (scope U) | `notifiable_type`/`notifiable_id` (polymorphic) | Our only notifiable is a user. The default `morphs()` is an **integer** id; UUID users need `uuidMorphs()`. A polymorphic owner also makes the pii-map coverage test treat the table as user-linked by name only (`*able_id`) |
| the company it concerns (`about_company_id`, the C-or-P rule) | none: only inside `data` | Needs a real column to filter and to list by company |
| `type` | the notification class name | Our types are short stable codes (`invitation_accepted`); class names change with refactoring |
| `data` jsonb | `text` | jsonb is wanted |
| `emailed_at?` | none | Ours |
| `notification_preferences` | nothing in Laravel | Ours |

**Conclusion:** keep Laravel's `Notification` classes for **mail** (queued, localised with
`locale()`), but write the in-app rows with our own `notifications` table and a small custom
channel or a recorder. Not the stock `DatabaseChannel`. The `Notifiable` trait's
`notifications()` relation is not used.

## I4 — Pennant

Not installed (`api/composer.json:10-16`). From the Laravel 13 documentation:
- **Storage:** the `database` driver uses a `features` table (published migration: `name`, `scope`,
  `value`, timestamps); there is also an `array` driver (tests) and a `redis` driver.
- **Scopes:**
  - the default scope is the authenticated user;
  - `Feature::for($scope)` names one;
  - `Feature::globally()` checks or sets an application-wide value;
  - a nullable scope must be declared in the definition, or the check returns false.
- **Outside HTTP** (commands, queued jobs): the documentation says to "explicitly specify the
  feature's scope". For `mail.outbound` that is `Feature::globally()`.
- **Caching:** an in-memory cache gives "a consistent result for the duration of the request";
  `Feature::flushCache()` clears it.
  - **The documentation does not say the cache is flushed between queued jobs** in a long-running
    worker. A flag turned off could stay "on" in a worker until it restarts. The plan flushes it
    before every job and tests that.
- **Stored defaults:** the database driver stores a resolved default the first time a scope is
  checked. A default changed later does not change a value already stored; `feature:set` does.
- **Events:** `FeatureRetrieved`, `FeatureResolved`, `UnknownFeatureResolved`, `FeatureUpdated`,
  among others. Flag changes are recorded by our own command, not by listening to events.

## I5 — Horizon

Not installed. The image already has `pcntl`, `posix` and `redis` (`php -m` on `prodmee-api:local`;
the same on the host), so **no new PHP extension**. From the Laravel 13 documentation:
- **Configuration:** `config/horizon.php` `environments` → supervisors → queues, with `minProcesses`
  and `maxProcesses`.
  - The **auto balancing strategy does not enforce priority between queues** ("the high queue is
    not prioritized … despite appearing first").
  - The documented way to keep one queue from waiting behind another is **separate supervisors**,
    for example `images` capped at one process.
- **Running:** `php artisan horizon` (one master process). Other commands: `horizon:terminate`
  (graceful, on deploy), `horizon:status`, `horizon:pause`. `horizon:snapshot` every five minutes
  feeds the dashboard's metrics only.
- **Failed jobs:** Horizon keeps them in Redis (trimmed by `trim` settings), alongside Laravel's
  `failed_jobs` table. `horizon:forget <id>` and `--all` delete them; `queue:failed` and
  `queue:retry` work as usual.
- **Dashboard:** `/horizon`, open in the `local` environment, elsewhere behind the `viewHorizon`
  gate, which receives the **session** user (dashboard middleware: `web`).
  - Our API is bearer-only with no session login, so in staging and production nobody could
    authenticate to it as built.
  - **Leaving it off** costs the web view of throughput and failures. The same facts are available
    from `horizon:status`, `queue:failed` and the logs.
- **Today's worker** is `queue:work redis` in the image (`api/docker/entrypoint.sh:53-56`) and in the
  e2e worker (`web/e2e/worker-server.mjs:7-9`). There is no scheduler (`api/routes/console.php:3`:
  "None yet").

## I6 — The prototype's notifications and activity screens

Found by a read-only agent across the main file, the Executive Producer string (line 5079) and the
Crew bundle (line 5429). I checked two of its citations myself (1529 and 4197-4204). The rendered
screens are in `docs/reviews/P1-05-screenshots/prototype-*.png`.

**There is no notification system in the prototype.** None of these exists anywhere:
- a bell;
- a notifications list, panel or page;
- mark-as-read;
- notification types;
- notification preferences.

The one "bell" match is unrelated text inside the EP string. What the prototype has instead:

| Element | Lines | What it shows | Useful for P1-05 |
|---|---|---|---|
| Sidebar count tag (`nav-tag`) | 1529 (Messages, red, `msgUnreadCount()` 6037-6040), 1517 (Content offers, orange); CSS 826 | A small mono pill with a count beside a nav item | The **unread count's look** beside the bell |
| Message thread list | 5994-6036 | Initials avatar, name, a 7px red unread dot (6003, 6010), preview, `timeAgo` on the right (6014); newest first; empty state "No conversations yet." (6026) | The **notification row** layout: unread dot, text, relative time |
| Toast | 4364, CSS 827-829 | A temporary pill | Already `PmToaster` |
| Sícala orb badge | 1296-1299, 3270 | A red "1" when the assistant replies while closed | — (Sícala is P1-06) |
| Settings → Usage → "Recent activity" | 4197-4218 (`trackUsage` 4094-4106) | A table: date and time, feature, user, tokens; the last 12 of 60; empty state "Nothing recorded yet." | The **activity table** look; it is platform-admin only and AI usage only |
| Greenlight "Decisions so far" | 6691-6694, 6716-6724 (`glLogPush` 6404-6407) | who · stage · verdict · note · time ago; the last 6, newest first | The **event line** wording (who · what · when); phase 3 |
| `timeAgo` | 5323-5329 | "now", "Nm", "Nh", "Nd" | Relative times; we use `Intl.RelativeTimeFormat` (EN/ES) |
| Phone (≤ 760px) | CSS 703-726 | The sidebar is a drawer; count tags are hidden until it opens | The bell must sit **in the header bar**, not only in the drawer, to be visible on phones |

Not found anywhere:
- a sign-in history;
- an audit trail of user or admin actions;
- a project activity feed;
- filters on any log.

## Premises overturned

1. **The prototype has no notifications or activity screens to copy** (I6). D10's bell, list,
   preferences, activity page and sign-in history are additions. They are built from the
   prototype's count pill, unread dot and usage table, and from our design system.
2. **Laravel's stock database notifications do not fit the data model** (I3): polymorphic
   `notifiable`, integer `morphs` by default, no column for the company, class names as types.
   The in-app rows use our own table; Laravel's `Notification` classes carry the mail only.
3. **Pennant's in-memory cache is not documented to reset between queued jobs** (I4). The plan
   flushes it before each job.
4. **Pennant stores a resolved default on first check** (I4). "A default per environment" decides
   only the first value a scope gets; after that, the stored value wins until `feature:set`
   changes it.
5. **Horizon's auto balancing does not give priority** (I5). Sign-in mail is kept from waiting
   behind images by separate supervisors, not by queue order.
6. **The Horizon dashboard authenticates with a session** (I5). The API is bearer-only, so as
   built it can be neither used nor protected in a deployed environment. Not exposing it is the
   only safe default.
7. **Failed and locked sign-ins log only an email HMAC** (I1). They can still be recorded against
   the account, because a code exists only for an existing account. A failure with no code is not
   recorded, so the activity log reveals nothing about unknown emails.
8. **Four D3 events are logged in controllers today** (I1). They move into actions so the recorder
   is called from one layer (D2).
9. **Privileges cannot make the log append-only locally** (I2): the local role is a superuser.
   Triggers can; the remaining bypass needs a superuser, and closes with TD-019 in production.
10. **"Append-only" and "delete old rows" conflict** (I2). Activity retention needs partitions or
    a superuser window; the plan keeps activity rows (no retention yet) and asks.
11. **No `--dry-run` on Laravel's own pruning commands** (`sanctum:prune-expired`, `model:prune`).
    D9 needs our own commands for login codes, tokens and notifications.
12. **There is no `failed_jobs` table** (no migration in `api/database/migrations/`), though
    `config/queue.php:123-126` names it. A job that exhausts its tries today cannot be recorded as
    failed. P1-05 adds it with Horizon.
