# P1-02 Companies, roles, invitations, switcher, tenancy — inventory

Status: Draft for review · 2026-11-12 · Author: Claude Code · Read-only (no code written)
Branch: `chunk/p1-02-companies`, cut from `main` = `origin/main` = `ac8ec6f` (`P1-01: CI run
recorded`).

PROD-DATA RISK: NONE — read-only inventory; nothing written, migrated or run against any database.

## Method

- **Old platform:** `~/Desktop/PROJECT/Gullio/content.prodmee`, read only, no `.env` opened, nothing
  copied. Paths below are relative to `prodmee-slate-api/` or `prodmee-slate-web/`.
- **New platform:** `api/` and `web/` at `ac8ec6f`.
- **Laravel internals** were read in `api/vendor/laravel/framework` (Laravel 13.42.0, `php artisan
  --version`), not recalled from memory.
- Where this inventory recommends something, the decision is still a plan question
  (`P1-02-plan.md`).

---

## I1 — The old invitation and user-admin code

### What exists

The old platform has **one company and one role per user**. "Inviting" is just creating a user row.

| What | Where | Behaviour |
|---|---|---|
| Routes | `routes/api.php:93-98` | `GET/POST /settings/users`, `PUT /settings/users/{user}`, `POST …/deactivate`, `DELETE …/{user}`, behind the `admin` middleware |
| Admin gate | `app/Http/Middleware/EnsureAdmin.php:13-15` | `abort(403)` unless `$user->isAdmin()`. A role check in middleware, not a policy |
| List | `app/Http/Controllers/Settings/UserAdminController.php:16-24` | Every user in the database, ordered admin, member, external |
| Invite | `UserAdminController.php:31-56` | Validates `name`, `email` (`unique:users,email`), `role` in admin/member/external. Creates the user with `status = invited`, then an `invitations` row (`email`, `role`, `invited_by`, `user_id`), then mails |
| Invitation mail | `UserAdminController.php:62-76`, `app/Mail/InvitationMail.php:11-37`, `resources/views/mail/invitation.blade.php:10-16` | Sent **synchronously** inside the request (`Mail::send`, failures swallowed with `report()`). English only. Contains only a link to the login page; **no token** |
| Change role / status | `UserAdminController.php:78-94` | Any field among `name`, `role`, `status`. One guard: you cannot remove your **own** admin role (`:86-89`). Nothing stops demoting the last other admin |
| Deactivate | `UserAdminController.php:99-108` | Sets the **account** to `disabled` and deletes all its tokens. You cannot deactivate yourself |
| Delete | `UserAdminController.php:115-124` | Hard-deletes the user (relies on FK cascades) |
| `invitations` table | `database/migrations/2026_06_14_200000_create_slate_schema.php:12-20` | Integer ids; `email`, `role`, `invited_by`, `user_id`, `accepted_at`. No token, no expiry, no company |
| Invitation model | `app/Models/Invitation.php:8-21` | `$guarded = ['id']`; never read anywhere except at creation |
| Invited users signing in | `app/Http/Controllers/AuthController.php:26-28`, `:81-86` | The code request accepts `active` or `invited` users; verify refuses `disabled` and flips the account to `active` |
| Web | `src/views/SettingsView.vue:13-63`, `:146-172` | One table: name, email, role select, status, deactivate/reactivate, delete with `window.confirm`. The hint at `:153` says "no email sent automatically", which contradicts the controller (it does mail) |

### Keep, change, drop

| Old behaviour | Decision for P1-02 | Why |
|---|---|---|
| Invitee signs in by email code; no password | **Keep.** P1-01 already does this for `invited` accounts (I5) | Proven and already ported |
| Invite creates the account in `invited` status | **Keep** (D5), but only if no account exists for the email | One account per person across companies |
| `invitations` row with `invited_by` | **Keep and extend:** `company_id`, `token_hash`, `expires_at`, single use, revoke | D5. The old row was an unused audit log |
| Role on the user | **Change:** role on `company_user` (owner, admin, member, external) | Architecture §7: a role per company |
| "Deactivate" disables the account and deletes tokens | **Change:** disabling a **membership** blocks one company only; the account and tokens are untouched (D8). Disabling an account stays `user:disable` (P1-01) | A person may belong to other companies |
| Self-demotion guard only | **Replace** with the last-owner guard in the database transaction (D4) | The old guard lets two admins demote each other to zero admins |
| Hard delete of users | **Drop** in this chunk | STANDARDS §2.5, no casual deletion; erasure is its own feature |
| Mail sent inside the request, English only | **Change:** queued, EN/ES, rendered for real in tests (D5, STANDARDS §4.5) | |
| Mail with only a login link | **Change:** a link carrying the invitation token, to an accept page | D5: single use, bound to the email |
| `unique:users,email` validation on invite | **Drop** | It tells the inviter that an account exists (I5) |
| Admin gate as a role check in middleware | **Replace** with policies (D4, STANDARDS §3.3) | |
| Reactivate | **Plan question** (P11) | The kickoff lists only "disable" |

Nothing is copied: the old code is a description of behaviour, not a source.

---

## I2 — Holding the current company for a request and for a queued job

### What Laravel 13 offers

1. **A scoped container binding** (`Container::scoped()`, `vendor/laravel/framework/src/Illuminate/Container/Container.php:528`).
   A scoped instance lives until `forgetScopedInstances()` (`Container.php:1759`) is called.
   - The **queue worker** calls it before **every** job. `QueueServiceProvider.php:267` puts it in
     the `$resetScope` callback, and `Queue/Worker.php:268-270` runs that callback at the top of each
     loop iteration, before `getNextJob()`.
   - **Octane** calls it between requests. We do not use Octane.
   - The image runs FrankenPHP in **classic mode** (`api/docker/Caddyfile`: `php_server`, no `worker`
     directive; `api/docker/entrypoint.sh:51`). Each HTTP request boots a fresh application, so
     nothing in PHP memory survives between requests today.
2. **The `Context` facade.** It holds request data, adds it to every log line, and
   **propagates it into every job dispatched during the request**:
   `Log/Context/ContextServiceProvider.php:45` dehydrates it into the job payload, and `:53-55`
   hydrates it back when the job starts.
3. **A plain static property.** Rejected: nothing resets it, so it would leak between jobs in the
   long-running worker.

### The leak paths, and how each is closed

| Path | Risk | Closed by |
|---|---|---|
| Request → next request | None today (classic FrankenPHP). A future FrankenPHP worker mode or Octane would keep the process alive | Scoped binding (reset by Octane). The middleware also sets the context afresh on every request and clears it in `terminate`. A test checks that the context is empty after a request |
| Job → next job in `queue:work` | The worker process lives for hours | Scoped binding, reset before every job (`Worker.php:268`). On top of that, the job middleware sets the company and restores the previous value in `finally` |
| Request → job in the **same process** | **Real, and easy to miss.** `QUEUE_CONNECTION=sync` (tests: `api/phpunit.xml:55`), `dispatchSync` and `dispatchAfterResponse` run the job inside the request, so a job with no company id would **inherit the request's company** silently | The job middleware sets the job's own company, or **explicitly none**, for the job's duration, then restores the request's value. Test: a job without a company id, dispatched sync inside a company request, still throws on a scoped query |
| Implicit propagation through `Context` | A job would "carry" the company without saying so, against D3 ("carries the company id explicitly") | `Context` is used only for **log** fields (`company_id` on log lines), never read by the scope. An arch test forbids the scope from reading `Context` |
| Request → job via a serialized model | `SerializesModels` re-queries the model when the job starts, with no current company → the scope throws | Intended: fail closed. Jobs take the company id plus scalar ids, and query inside the job middleware's context |
| Console commands (`company:create`, later imports) | No middleware runs | They set the context explicitly through the same `runAs` call. This adds a **third setter** that D3 does not name (premise P-2 below) |

### Recommendation

- A `CurrentCompany` service bound with `scoped()`, holding a company id or nothing.
- It is written in exactly three places:
  - the `SetCurrentCompany` middleware;
  - a `WithCompany` job middleware that reads a `companyId` property declared by an interface;
  - `CurrentCompany::runAs($companyId, fn)` for console commands.
- `runAs` always restores the previous value in `finally`.
- **Middleware order matters.** Route-model binding (`SubstituteBindings`) queries the database. If
  it runs before `SetCurrentCompany`, binding a company-owned model throws ("no current company").
  Laravel sorts middleware by a priority list (`Foundation/Http/Kernel.php:103-115`: authentication,
  then throttling, then `SubstituteBindings`). `Middleware::prependToPriorityList()`
  (`Foundation/Configuration/Middleware.php:487`) can place `SetCurrentCompany` just before
  `SubstituteBindings` and after authentication. A test asserts the order.

---

## I3 — Postgres row-level security under the application scope

### What it would be

- `ALTER TABLE … ENABLE ROW LEVEL SECURITY` and `FORCE ROW LEVEL SECURITY` on each company-owned
  table.
- A policy `USING (company_id = current_setting('app.company_id')::uuid)`.
- The application runs `set_config('app.company_id', …, true)` inside each transaction (or
  `SET LOCAL`).

### What it protects

- It is a second wall against **anything that bypasses Eloquent**:
  - `DB::table('company_user')`, `DB::select(...)`;
  - a model whose author forgot the trait;
  - a stray `withoutGlobalScopes()`.
- It also covers queries from tools outside Laravel that use the application's database role.

### What it costs

1. **Two database roles.**
   - Postgres superusers and table owners bypass RLS. Locally and in CI the application connects as
     `prodmee`, the Compose superuser (`docker-compose.yml:14`).
   - RLS would therefore need:
     - a separate non-superuser application role;
     - a migration role that owns the tables;
     - grants for every new table (STANDARDS §2.9).
   - That is infrastructure work for local, CI and the not-yet-built RDS. It belongs with the
     Staging chunk's database roles.
2. **Transaction discipline.**
   - `SET LOCAL` only lives inside a transaction. Every request and every job would have to run in
     one, or set the variable per session.
   - A per-session setting is exactly the leak I2 closes in PHP, now in the connection: persistent
     worker connections, and any future pooler such as RDS Proxy.
3. **Every cross-tenant route needs a bypass**, either a policy branch or a `BYPASSRLS` role. That
   doubles every allowlist row (tenancy.md) into a PHP part and a SQL part.
4. **Tests would need the non-superuser role**, or RLS silently does nothing in tests. Today's
   `RefreshDatabase` transaction and superuser connection would hide it.
5. **Performance** is small: an extra predicate on indexed `company_id`.

### Recommendation

**Against for now; revisit in the Staging chunk** (end of phase 2), when real database roles are
created anyway, and before the phase-8 import brings real data. Add a tech-debt row.

The gap RLS would close is raw SQL on company tables. Close most of it cheaply now with an
**architecture test**:

- no `DB::table('<company table>')`, `DB::select`, `DB::update`, `DB::delete` or `DB::statement`
  naming a company-owned table, outside files listed in `tenancy.md`;
- the list of company tables is read from the schema (`information_schema`, columns named
  `company_id`), so a new table is covered automatically.

---

## I4 — Every place a query legitimately crosses companies in this chunk

"Crosses companies" means it reads or writes a company-owned table (`company_user`, `invitations`,
`company_settings`) without a current company, or reads several companies' rows at once.

| # | Where | Reads / writes | Why it must cross | Proposed allowlist row |
|---|---|---|---|---|
| 1 | `SetCurrentCompany` middleware | `company_user` where `user_id = me and company_id = X-Company`, plus `companies.status` | It decides **whether** there is a current company; it cannot run inside one | **X9** |
| 2 | `GET /api/v1/me/companies` (switcher) | `company_user` where `user_id = me` (every company), joined to `companies` (name only) | The switcher lists the companies to choose from | **X10** |
| 3 | Accepting an invitation, plus reading it to show the accept page | `invitations` where `token_hash = H` (any company), and `companies.name`. After validation the write runs **inside** that company via `runAs` | The invitee is not a member yet, so there is no company to send | **X11** |
| 4 | `company:create` command | Inserts `companies` (platform table), then the owner `company_user` row and `company_settings` inside `runAs(new company)` | No request, no header. Not cross-tenant once `runAs` is used, but it is a **setter** outside D3's two | Listed as a setter in tenancy.md (premise P-2), not as an X row |
| 5 | The queued invitation mail | Reads the `invitations` row inside `runAs(job.companyId)` | Carries its company explicitly (D3) | None needed. Tested as "fails closed without a company id" |
| 6 | Invite → find or create the account | `users` (platform, no `company_id`) through an Identity service | Accounts are platform-level | None (not company-owned) |
| 7 | Last-owner guard | `select … from companies where id = current for update`, then `company_user` of the **current** company | Inside the company | None |
| 8 | Tests and factories | Rows in two companies for the isolation suite | Test setup | `actingInCompany()` and `runAs()` in tests; no production bypass |

There is no "list all companies" (platform admin X7 is a later chunk) and no account-wide disable of
memberships (`user:disable` does not touch `company_user`, D8).

---

## I5 — P1-01's login for an invited account, and what an invitation reveals

### Login for an invited account, as built

- An `invited` account can request a code. `IssueLoginCode.php:23-35` refuses only unknown and
  `disabled` accounts.
- The first successful sign-in sets `invited → active` and `email_verified_at`
  (`AttemptLogin.php:75-78`).
- `User.php:36-40` defaults `status` to `invited`. `user:create` creates `invited` accounts
  (`CreateUserCommand.php:73-75`).

So the account side of D5 needs **no change to P1-01's login**. After signing in, an invitee who
has not accepted has no companies, which is the "not in a company yet" state (D9).

**Accepting is separate from signing in.** Account status (`users.status`) and membership status
(`company_user.status`) are different things. Signing in does not join a company; only accepting
the invitation (token plus matching email) does.

### Can an invitation reveal that an email has an account?

| Channel | Risk | Design |
|---|---|---|
| The invite response | The old code's `unique:users,email` (`UserAdminController.php:35`) answered "taken" for existing accounts | Same `201` and body whether or not an account exists. The `name` typed by the inviter is used only if a new account is created, and is never shown back for an existing account |
| The pending-invitations list | It shows email, role, inviter, sent and expiry dates | It never shows the account's name or status. The **members** list shows names only after acceptance, when the person has chosen to join |
| A disabled account | Inviting a disabled email must look the same | Same response. The mail is skipped and the reason logged (`invitation.mail.skipped`, `reason=account_disabled`), mirroring `auth.code.ignored`. The invitation stays pending until it expires |
| Already a member **of this company** | `409 already_member` reveals membership of the inviter's own company | Acceptable: the member is visible in the members list anyway |
| The mail's language | Choosing the existing account's locale reveals nothing to the inviter | Existing account → its locale. New account → the company's `default_locale` |
| Timing | Creating an account costs one more insert than reusing one | Below the noise of a queued, rate-limited, authenticated admin action. Recorded as an honest limit, not engineered around (TD-017 style) |
| `user:create` says "already exists" | CLI only, for Pedram | Unchanged |

---

## Premises overturned or qualified

- **P-1. "Domains talk only through Services" collides with tenancy.**
  - `ArchTest.php:16-38` forbids `App\Domain\Tenancy\…` from naming `App\Domain\Identity\Models\User`.
    Yet memberships point at users, invitations create users, and policies receive the signed-in
    user.
  - The plan needs an Identity service (`Identity\Services\Accounts`) for "find or invite by email"
    and "names and emails for these ids". Policies type the user as Laravel's `Authenticatable`.
  - **Plan question P1.**
- **P-2. D3 names two setters of the current company (middleware, job); a console command is a
  third.** `company:create` (D6) must write the owner's `company_user` row, which the scope guards.
  The plan adds `runAs` for commands, lists it in `tenancy.md`, and tests it (plan question P2).
- **P-3. `company_settings` per the data model includes AI and branding columns this chunk does not
  use.**
  - `03-DATA-MODEL.md` §3 has `ai_model`, `ai_monthly_token_cap`, `branding`.
  - `companies` has `logo_file_id → files` (the `files` table arrives in P1-04, so the foreign key
    cannot exist yet) and `plan?` (no billing exists).
  - Plan question P3.
- **P-4. `invitations` per the data model has no revoke or resend state.** Revoke needs `revoked_at`;
  resend needs a new token and expiry, and a send count for the rate limit. Plan question P4.
- **P-5. `company_user.status = invited` overlaps with `invitations`.** If the membership row is
  created at acceptance, `invited` is never used on `company_user`. Plan question P5.
- **P-6. `SubstituteBindings` would run before the membership middleware** and throw on a scoped
  binding (I2). This needs a priority entry and a test, not just a route group.
- **P-7. Sync queues inherit the request's company** (I2). D3's "a queued job carries the company id
  explicitly" needs an explicit "none" too, or a sync job silently runs in the request's company.
- **P-8. RLS cannot be tested with today's database role.** The Compose user is a superuser and
  bypasses RLS (I3).
- **P-9. "Missing or not a member → 403"** (`04-API-DESIGN.md`, Basics) applies to the header.
  Inside a company, D3's "another company's resource → 404" is delivered by the scope making the
  row invisible to route binding. A malformed `X-Company` must also be a `403`, not a database
  error (the P1-01 UUID lesson, `PersonalAccessToken::findToken`).
- **P-10. The last-owner guard cannot be one conditional `UPDATE`** (the P1-01 F1 pattern).
  - Two owners demoting each other run two statements, each on a different row. Under READ COMMITTED,
    each statement's subquery still sees the other as owner, so both succeed and the company ends
    with no owner.
  - The guard has to **serialise owner-affecting changes per company**: lock the `companies` row
    `FOR UPDATE`, then count, then write, in one transaction.
  - A single-connection test cannot prove that. Plan question P8 proposes a two-connection test.
