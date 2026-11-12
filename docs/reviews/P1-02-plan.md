# P1-02 Companies, roles, invitations, switcher, tenancy — plan

Status: Cleared 2026-11-12 (rulings below) · Author: Claude Code · Mode A (schema, routes, validation,
policies, tenancy scoping, queued job, outbound email, translation keys, security-relevant)
Inventory: `docs/reviews/P1-02-inventory.md`

## What we are building and why

- **What it does:** after this chunk, Prodmee has companies, and people work inside them.
  1. You create the first company with a command, naming an existing account as its owner.
  2. The owner (or an admin) opens a **Members** page and invites people by email, choosing a role:
     owner, admin, member or external.
  3. The invitee gets an email in English or Spanish with a link. They sign in with the usual email
     code and click **Accept**. Now they are in the company.
  4. Anyone in several companies picks the active one in a **company switcher**. Someone signed in
     but in no company sees "You are not in a company yet".
  5. Owners and admins can change roles, disable a member (that company only, at once), resend or
     revoke an invitation, and edit the company name, language and currency.
- **How it works:**
  - Every company-owned row carries its company's id.
  - Each API request names the active company in a header. The server checks that the person is an
    active member of it **before anything else runs**, and then every database query is
    automatically limited to that company.
  - If code ever asks for company data without a company being set, it **crashes instead of
    returning everyone's rows**. That is the "fail closed" rule. A crash is caught by tests; a quiet
    leak would not be.
  - Rows from another company are simply invisible, so asking for one gets "not found", never
    "forbidden". That way nobody can probe which ids exist elsewhere.
  - Background jobs carry their company explicitly. A job without one fails.
  - Who may do what (roles) is decided in one place per kind of thing (policies), not scattered in
    controllers.
  - "Every company keeps at least one owner" is enforced while the database row is locked, so two
    owners demoting each other at the same moment cannot leave a company ownerless.
- **Why this way:**
  - **One shared database with a company id on rows**, as decided in A4 (architecture §17). The
    marketplace and co-productions later need cross-company reads, which separate databases would
    make hard.
  - **A crash rather than an empty result when the company is missing.** A missing scope must show
    up in development and tests, never as a silent leak in production (architecture §6).
  - **Database row-level security as a second wall: not now.** It needs separate database roles,
    which arrive with the Staging chunk. Until then a cheaper test forbids raw SQL on company tables
    (inventory I3, P13).
  - **Invitations bound to the invited email.** A forwarded link is useless to anyone else, and
    signing in proves they own the email.
- **What it does not do yet:**
  - No projects, profiles, files or company logos (phase 2, P1-04).
  - No company API keys (P1-06), AI settings or branding (later chunks).
  - No platform-admin screens and no self-serve company creation.
  - No activity log: events go to the application log (P1-05, TD-011).
  - No `mail.outbound` flag yet: it arrives with Pennant in P1-05; locally all mail goes to Mailpit.
  - Externals do not get project-level access yet (phase 2).
  - The pages look plain (the design system is P1-03).
- **Risk:**
  - PROD-DATA RISK: NONE (line below).
  - The main risk is a tenancy bug: one company seeing another's data. Every company-owned model gets
    isolation tests (list, read, update, delete across companies). Every gate gets negative tests and
    a break-revert, including removing the scope itself.
  - No new packages. One new setting, the web address used in invitation links (P14).

PROD-DATA RISK: NONE — no environment exists; four new empty tables (`companies`, `company_user`,
`company_settings`, `invitations`); no migration writes a row; `company:create` writes rows only when
run and has `--dry-run`.

## Locked decisions (copied from the kickoff)

- **D1:** branch `chunk/p1-02-companies`; nothing pushed until cleared.
- **D2:** domain `app/Domain/Tenancy`. Tables as `03-DATA-MODEL.md` §3: `companies`,
  `company_user`, `invitations`, `company_settings`. **Not** `company_api_keys` (P1-06). Any
  difference from the data model is a plan question.
- **D3:** the tenancy mechanism (architecture §6, `security/tenancy.md`):
  - The current company is set **only** by `SetCurrentCompany` (from `X-Company`, after checking
    active membership) or by a queued job that carries the company id explicitly.
  - `BelongsToCompany` adds a global scope. A query with no current company **throws**. Creating a
    row fills `company_id` from the context and refuses a mismatch.
  - Not a member or membership disabled → `403`. Another company's resource → `404`, never `403`.
  - Arch/schema tests: every `company_id` column is NOT NULL and indexed, and its model uses the
    trait. `withoutGlobalScopes()` appears only in files listed in `tenancy.md`.
- **D4:** roles owner, admin, member, external.
  - Owners and admins invite, change roles and disable members.
  - An admin cannot create, change or remove an owner.
  - A company always keeps at least one active owner, enforced in the database transaction, not only
    in PHP.
  - Policies only; no inline role checks in controllers.
- **D5:** invitations.
  - By email and role. The token is stored hashed; 14-day expiry; single use; resend and revoke.
  - Bound to the invited email: a signed-in user with a different email cannot accept.
  - Inviting creates the account (`invited`) if none exists.
  - The mail is in EN/ES, sent on the queue, and carries the company context.
  - A per-company rate limit on sending.
- **D6:** `php artisan company:create --name= --owner-email= [--dry-run]`. No self-serve creation and
  no platform-admin screens.
- **D7:** endpoints:
  - my companies (switcher);
  - company detail and settings (name, default locale, default currency);
  - members (list, change role, disable);
  - invitations (list, create, resend, revoke);
  - accept invitation.

  The cross-company reads are added to `tenancy.md` as named allowlist rows, each with a test,
  **before** their code.
- **D8:** disabling a membership blocks that company at once, because the middleware checks on every
  request. It does not disable the account or revoke tokens.
- **D9:** web: a company switcher, a members page (list, invite, change role, disable, pending
  invitations), an accept page, and a "not in a company yet" state. `X-Company` is sent by the API
  layer only. EN/ES. Plain.
- **D10:** tests, following the 07-TESTING tenancy suite:
  - cross-company list, read, update and delete for every company-owned model;
  - "eligible in every way but one" for each role rule;
  - a queued job without a company id fails closed.
- **D11:** new columns in `pii-map.md`; the P1-01 coverage test stays green.
- **D12:** events (invited, accepted, role changed, disabled) go to the application log under TD-011.
  A tech-debt row for the `mail.outbound` flag (P1-05).
- **D13:** out of scope: projects, profiles, API keys, AI settings UI, platform admin, self-serve
  sign-up, project-level access for externals.

## Dependencies (for clearance)

- No new Composer or npm packages, services or secrets.
- **One new non-secret environment variable,** `WEB_URL`, for the link in the invitation email
  (P14).

## Schema (structure only; every difference from the data model is marked ◆ and asked in P3–P5)

| Table | Columns | Constraints and indexes |
|---|---|---|
| `companies` (P) | `id` uuid, `name` varchar(120), `slug` varchar(80), `status` varchar(16) default `active`, `created_by` uuid null, timestamps. ◆ No `logo_file_id` (no `files` table until P1-04) and no `plan` (no billing) | `slug` unique; check `status in ('active','suspended')`; `created_by → users on delete set null` |
| `company_user` (C) | `id` uuid, `company_id` uuid, `user_id` uuid, `role` varchar(16), `job_title` varchar(120) null, `status` varchar(16) default `active`, timestamps | unique (`company_id`, `user_id`); index (`user_id`); checks on `role` (owner, admin, member, external) and `status` (invited, active, disabled); `company_id → companies` and `user_id → users`, both `on delete restrict` |
| `invitations` (C) | `id` uuid, `company_id` uuid, `email` varchar(254), `role` varchar(16), `invited_by` uuid null, `token_hash` char(64) null, `expires_at`, `accepted_at` null, ◆ `revoked_at` null, ◆ `last_sent_at` null, ◆ `send_count` smallint default 0, timestamps | `token_hash` unique; **partial unique** (`company_id`, `email`) where `accepted_at is null and revoked_at is null` (one live invitation per email per company); index (`company_id`, `created_at`); check `email = lower(email)`; role check; `invited_by → users on delete set null` |
| `company_settings` (C) | `id` uuid, `company_id` uuid, `default_locale` varchar(5) default `en`, `default_currency` char(3) default `EUR`, timestamps. ◆ No `ai_model`, `ai_monthly_token_cap` or `branding` yet | `company_id` unique (also its index); `company_id → companies on delete restrict`; check `default_locale in ('en','es','pt','fr')`; check `default_currency ~ '^[A-Z]{3}$'` |

- No cascades. Deleting a company is not a feature, and `restrict` makes an accidental delete fail
  loudly (STANDARDS §2.5).
- `token_hash` stays null until the mail job generates the token (T3 below), so a plain token never
  sits in Redis.

## API surface

The paths are P6. Every route below needs a bearer token. **C** marks a route that requires
`X-Company` (the `company` middleware).

| Method and path | C | Body | Success | Errors |
|---|---|---|---|---|
| `GET /api/v1/me/companies` | | — | `200 {data:[{id,name,role}]}`, active memberships in active companies, sorted by name | `401` |
| `GET /api/v1/company` | C | — | `200 {data: company}` | `401`, `403 company_access_denied` |
| `PATCH /api/v1/company` | C | `{name?, defaultLocale?, defaultCurrency?}` | `200 {data: company}` | `403 forbidden` (member, external), `422` |
| `GET /api/v1/company/members` | C | `?cursor&limit` | `200 {data:[member], meta:{nextCursor}}` | `403` (external) |
| `PATCH /api/v1/company/members/{member}` | C | `{role}` | `200 {data: member}` | `403`, `404` (other company), `409 last_owner`, `422` |
| `POST /api/v1/company/members/{member}/disable` | C | — | `200 {data: member}` | `403`, `404`, `409 last_owner` |
| `POST /api/v1/company/members/{member}/enable` | C | — | `200 {data: member}` | `403`, `404` (P11) |
| `GET /api/v1/company/invitations` | C | `?cursor&limit` | `200 {data:[invitation], meta}`, live only (not accepted, not revoked; expired ones flagged) | `403` |
| `POST /api/v1/company/invitations` | C | `{email, name, role}` | `201 {data: invitation}`, identical whether or not an account exists | `403`, `409 already_member`, `409 invitation_pending`, `409 member_disabled`, `422`, `429` |
| `POST /api/v1/company/invitations/{invitation}/resend` | C | — | `200 {data: invitation}`, a new link (older ones stop working) and 14 more days | `403`, `404`, `409 invitation_closed`, `429` |
| `POST /api/v1/company/invitations/{invitation}/revoke` | C | — | `200 {data: invitation}` | `403`, `404`, `409 invitation_closed` |
| `POST /api/v1/invitations/lookup` | | `{token}` | `200 {data:{company:{id,name}, role, invitedBy:{name}, expiresAt}}` | `404 invitation_not_found`, `403 invitation_email_mismatch` |
| `POST /api/v1/invitations/accept` | | `{token}` | `200 {data:{company:{id,name}, role}}` | `404 invitation_not_found`, `403 invitation_email_mismatch`, `409 member_disabled` |

- **Resources:**
  - `company`: `{id, name, defaultLocale, defaultCurrency, myRole}`.
  - `member`: `{id, user:{id,name,email}, role, status, jobTitle}`. The `id` is the membership id.
  - `invitation`: `{id, email, role, invitedBy:{id,name}|null, expiresAt, expired, lastSentAt,
    sendCount}`.
- **`invitation_not_found`** is one answer for unknown, expired, already used and revoked tokens. The
  real reason is logged, as with P1-01 `invalid_code`.
- **`403 company_access_denied`** is one answer for a missing, malformed, unknown, not-a-member,
  disabled-membership or suspended-company `X-Company` (P12). A malformed value never reaches the
  database.
- **Lookup and accept use `POST`,** so the token is never in a URL the API logs.

## Roles (P7)

| Action | owner | admin | member | external |
|---|---|---|---|---|
| See the company (name, settings) | ✓ | ✓ | ✓ | ✓ |
| Edit name, locale, currency | ✓ | ✓ | ✗ | ✗ |
| List members | ✓ | ✓ | ✓ | ✗ |
| Change a role, between admin, member and external | ✓ | ✓ | ✗ | ✗ |
| Make someone an owner, or change or disable an owner | ✓ | ✗ | ✗ | ✗ |
| Disable or enable a non-owner | ✓ | ✓ | ✗ | ✗ |
| Change your own role or disable yourself | ✗ (P11) | ✗ | ✗ | ✗ |
| List, create, resend or revoke invitations for admin, member or external | ✓ | ✓ | ✗ | ✗ |
| The same for an **owner** invitation | ✓ | ✗ | ✗ | ✗ |

- Last-owner rule: any change that would leave the company with **zero active owners** gets
  `409 last_owner`. That is checked under a row lock, whoever asks.
- Policies: `CompanyPolicy`, `MembershipPolicy` and `InvitationPolicy` in `Tenancy/Policies`. Each
  reads the actor's role from the membership loaded by `SetCurrentCompany`. Controllers call
  `Gate::authorize()` only.

## Sub-steps (each one ends green on its own)

### S1 — Tenancy core, allowlist first (D3, D7)

1. **Docs before code (D7):** `docs/security/tenancy.md` gains:
   - rows **X9** (membership check in `SetCurrentCompany`), **X10** (`GET /me/companies`) and
     **X11** (invitation lookup and accept), each naming its file and test;
   - a "Who sets the current company" section (middleware, `WithCompany` job middleware,
     `CurrentCompany::runAs` in commands; P2);
   - a **Files** column that the arch test reads.
2. **Migrations** for the four tables (schema above).
3. **Tenancy core:**
   - `CurrentCompany`: a scoped binding with `id()`, `require()`, `membership()`, `set()` (middleware
     only), `runAs(?string $companyId, Closure)` (restores in `finally`) and `clear()`.
   - `BelongsToCompany` and `CompanyScope`:
     - a query throws `NoCurrentCompany` when none is set;
     - `creating` fills `company_id`, and throws `CompanyMismatch` when a given `company_id` differs
       from the context;
     - `updating` refuses any change to `company_id`.
   - `SetCurrentCompany` middleware, alias `company`:
     - validates the UUID format;
     - does one query: membership plus company status (X9);
     - `403 company_access_denied` otherwise;
     - sets the context, adds `company_id` to the log `Context`, clears the context in `terminate`;
     - placed in the priority list before `SubstituteBindings` (inventory I2, P-6).
   - `WithCompany` job middleware and a `RunsInCompany` interface (`companyId(): ?string`):
     - runs the job inside `runAs($job->companyId())`;
     - a `null` id means **no company, explicitly**, so the job never inherits a request's company
       (P-7).
4. **Models** with the trait: `Membership` (`company_user`), `Invitation`, `CompanySettings`.
   `Company` has no trait (platform table) and is reached through its policy.
5. **Arch and schema tests** (D3):
   - every `company_id` column is NOT NULL and leads an index;
   - every model whose table has `company_id` uses the trait, and every model using the trait has the
     column;
   - `withoutGlobalScope(s)` appears only in files listed in `tenancy.md`;
   - no raw SQL (`DB::table`, `DB::select`/`update`/`delete`/`statement`) names a company table
     outside listed files (P13).
6. **PII:** new columns in `pii-map.md`.
7. **Green when:** the tenancy-core tests below pass (a test-only route stands in for real company
   routes), plus every existing gate.

### S2 — Identity service and `company:create` (D6, P1, P2)

- `App\Domain\Identity\Services\Accounts` (P1):
  - `findOrInvite(email, name, locale): AccountRef` (creates an `invited` account when none exists);
  - `find(email): ?AccountRef`;
  - `summaries(ids): array<id, {id,name,email}>`;
  - `isUsable(id)` (not disabled).

  Tenancy uses only this, so the boundary arch test stays as it is.
- `company:create --name= --owner-email= [--dry-run]`:
  - the owner's account must already exist (open item T6);
  - in one transaction: the company (slug from the name, with a numeric suffix if taken), then
    inside `runAs(company)` the active owner membership and the settings row;
  - prints a summary and the counts; `--dry-run` writes nothing.
- **Green when:** the command tests pass.

### S3 — Companies and members API (D4, D7, D8)

- The controllers and form requests for `me/companies`, `company`, and members (list, role, disable,
  enable), plus the policies.
- `OwnerGuard`: a transaction that locks `companies` row `FOR UPDATE`, then counts the active owners
  **from the database**, then writes (P-10, P8). Every action that can reduce owners goes through it.
- Log events with ids only: `company.member.role_changed`, `company.member.disabled`,
  `company.member.enabled`.
- **Green when:** the company, member, policy, isolation and owner-guard tests pass.

### S4 — Invitations (D5)

- `CreateInvitation`:
  - checks: already a member → 409; disabled member → 409; a live invitation exists → 409;
  - `Accounts::findOrInvite` (a new account gets the company's default locale);
  - inserts the invitation and dispatches `SendInvitation(companyId, invitationId)`;
  - the same response whether or not an account existed.
- `SendInvitation` (`RunsInCompany`):
  - inside the company it generates a 256-bit token and stores its SHA-256 (T3), sets
    `last_sent_at`, increments `send_count`, and mails the link `{WEB_URL}/invitations/accept?token=…`
    in the account's locale;
  - a disabled account → no mail, `invitation.mail.skipped` logged.
- Resend: 14 more days and a new token (old links die). Revoke: sets `revoked_at`.
- Rate limit `invitations` (P9): 30 sends (create plus resend) per hour per company, and one resend per
  invitation per 10 minutes.
- Lookup and accept (X11), in `AcceptInvitation`:
  - find by token hash with the scope bypassed, in this file only;
  - check that the email matches the signed-in user;
  - inside `runAs(invitation.company)`, a single conditional
    `UPDATE … SET accepted_at = now() WHERE id = ? AND accepted_at IS NULL AND revoked_at IS NULL AND
    expires_at > now() RETURNING id` (the P1-01 F1 lesson);
  - then create the membership (role from the invitation, `active`). A user who is already active
    keeps their membership unchanged; a disabled membership → `409 member_disabled`.
- Mail `InvitationMail`: EN/ES, with the inviter's name, company name, role, button, expiry and an
  "ignore" line. Rendered for real in tests.
- Log events: `company.invitation.created`, `.sent`, `.resent`, `.revoked`, `.accepted`,
  `.mail.skipped`. They hold ids and `email_hmac`, never a token or raw email.
- **Green when:** the invitation tests pass.

### S5 — Contract

- A Scramble extension:
  - adds a `company` security scheme (apiKey, header `X-Company`) to routes with the `company`
    middleware;
  - documents `403 company_access_denied`, and the domain errors through `#[ApiErrors]` (the 409 codes
    merge into one response, as in P1-01).

  An apiKey scheme, not a parameter, so Orval does not add an argument to every function: the header
  stays in `http.ts` (D9).
- `OpenApiTest` asserts the new routes' shapes. Run `composer openapi` and `npm run api:generate`.
- **Green when:** `scripts/check-contract.sh` passes.

### S6 — Web (D9)

- `session.ts`: `prodmee.company` in `localStorage`, cleared at sign-out.
- `http.ts`: sends `X-Company` when one is chosen. On `403 company_access_denied`, it clears it and
  notifies the company store.
- `companyStore` (Pinia):
  - loads `me/companies` after sign-in;
  - with exactly one company, selects it;
  - keeps the stored choice only if it is still in the list.
- **Home:** a company switcher (a select) above the greeting. With no companies it shows "You are not
  in a company yet", with a hint to open an invitation link.
- **`/members`** (needs an active company and a role that may list members):
  - a table with name, email, role select and status, plus disable/enable;
  - an invite form (email, name, role);
  - a pending-invitations table with resend and revoke.

  Options the actor may not use are hidden, though the server decides.
- **`/invitations/accept?token=…`** (signed-in; the login redirect keeps the query):
  - moves the token to `sessionStorage` and strips it from the address bar;
  - looks the invitation up, shows "Join {company} as {role}", and accepts;
  - on success it selects that company and goes home;
  - errors: invalid or expired, or signed in with another email (with a "sign out" button).
- Vitest tests for the store, `http.ts` (the header, and clearing on 403), the router guard, the
  members page, and the accept page.
- **Green when:** typecheck, lint, Prettier, Vitest and `i18n:check` pass.

### S7 — End-to-end run and smoke

- No change to the smoke scripts. The image job already runs every migration on `prodmee_smoke`.
- A manual end-to-end run, as in P1-01: the production web build against `prodmee_smoke`, EN and ES,
  desktop and phone width. It covers create company, invite, accept as the invitee, switch company,
  change role, disable (the member loses access at once), and the no-company state. Screenshots go
  in `docs/reviews/P1-02-screenshots/`.

### S8 — Docs

- `04-API-DESIGN.md`: company routes as built.
- `05-SECURITY.md`: tenancy as built, the invitation rules, RLS deferred.
- `tenancy.md`: final.
- `pii-map.md`.
- `CLAUDE.md` §7: `company:create`.
- Tech debt:
  - TD-011 widened to company events;
  - **TD-019** RLS deferred (I3);
  - **TD-020** no `mail.outbound` flag until P1-05 (D12);
  - **TD-021** disabling an owner's **account** does not check the last-owner rule (open item T9).
- Review, break-reverts, change log, and resumption Part 2.

## Tests (by name)

**Tenancy core** (`tests/Feature/Tenancy/TenancyCoreTest.php`):
1. `a query on a company-owned model with no current company throws NoCurrentCompany` (for each of
   Membership, Invitation, CompanySettings)
2. `a query inside a company returns only that company's rows`
3. `creating a row fills company_id from the current company`
4. `creating a row with another company's id throws CompanyMismatch`
5. `changing company_id on an existing row is refused`
6. `runAs restores the previous company after the callback, also when it throws`
7. `the current company is empty after a request completes`

**Middleware** (`SetCurrentCompanyTest.php`):
8. `a company route without X-Company answers 403 company_access_denied`
9. `a malformed X-Company answers 403 and runs no query`
10. `an unknown company id answers 403`
11. `a company the user is not a member of answers 403` (same body as 10)
12. `a disabled membership answers 403 on the very next request` (D8)
13. `a suspended company answers 403`
14. `an active member gets 200 and the scope is set to the header's company`
15. `route model binding of a company-owned model runs after the membership check` (priority)
16. `X-Company is ignored on routes that are not company routes` (`/me`)

**Jobs** (`CompanyJobsTest.php`):
17. `a job that carries a company id runs inside that company`
18. `a job without a company id fails closed on a scoped query, even when dispatched sync inside a
    company request` (P-7)
19. `a job leaves no current company behind for the next job`

**Arch and schema** (`tests/TenancyArchTest.php`):
20. `every company_id column is not null and leads an index`
21. `every model on a company table uses BelongsToCompany, and every model using it has company_id`
22. `withoutGlobalScope(s) appears only in files listed in tenancy.md`
23. `no raw SQL names a company table outside files listed in tenancy.md`

**Isolation suite** (`IsolationTest.php`): for each of members, invitations and company settings, a
user of company B (sending `X-Company: B`) cannot:
24. list company A's rows (A's rows are absent)
25. read one of A's rows by id → `404`
26. update one of A's rows by id → `404`, and the row is unchanged
27. delete or revoke one of A's rows by id → `404`, and the row is unchanged
28. `the same user, member of both companies, sees only the company named in X-Company` ("same user,
    other company")

**Companies and members** (`CompanyTest.php`, `MembersTest.php`):
29. `me/companies lists active memberships in active companies only, without X-Company`
30. `me/companies omits a disabled membership and a suspended company`
31. `an owner and an admin can edit the company name, locale and currency; a member and an external
    cannot` (dataset)
32. `an unknown currency or inactive locale is refused`
33. `members list is visible to owner, admin and member, not to external`
34. `an admin can change a member to admin, member or external`
35. `an admin cannot make anyone an owner` (everything else eligible)
36. `an admin cannot change an owner's role` (everything else eligible)
37. `an admin cannot disable an owner`
38. `an owner can make a member an owner, and demote another owner while one active owner remains`
39. `nobody can change their own role or disable themselves`
40. `a member and an external cannot change roles or disable` (dataset)
41. `demoting the last active owner answers 409 last_owner`
42. `disabling the last active owner answers 409 last_owner`
43. `a disabled owner does not count as an owner`
44. `the guard counts owners from the database, not from models loaded earlier` (changes the database
    under the code, as in P1-01 F1)
45. `two connections demoting the two owners at once cannot both succeed` (P8: the second connection
    waits on the company row lock; `lock_timeout` proves the wait)
46. `disabling a membership leaves the account active and its tokens intact` (D8)
47. `enabling a disabled membership restores access` (P11)

**Invitations** (`InvitationsTest.php`, `AcceptInvitationTest.php`, `InvitationMailTest.php`):
48. `inviting a new email creates an invited account and a live invitation, and queues one mail`
49. `inviting an email that has an account answers byte-identically and creates no account`
50. `inviting a disabled account answers the same and sends no mail`
51. `inviting an active member answers 409 already_member`
52. `inviting a disabled member answers 409 member_disabled`
53. `inviting an email with a live invitation answers 409 invitation_pending`
54. `an admin cannot invite an owner; an owner can`
55. `a member and an external cannot list, create, resend or revoke invitations` (dataset)
56. `the token is stored only as a hash and the queued job payload holds no token`
57. `the 31st send in an hour for one company answers 429; another company is unaffected`
58. `a resend within 10 minutes of the last send answers 429`
59. `resend issues a new token, extends expiry by 14 days, and the old link no longer works`
60. `revoke closes the invitation and its link no longer works`
61. `the invited user accepts with the right token and becomes an active member with the invited role`
62. `a signed-in user with a different email cannot accept (403 invitation_email_mismatch), and
    nothing changes`
63. `an expired invitation cannot be accepted` (404 `invitation_not_found`)
64. `a revoked invitation cannot be accepted`
65. `an invitation can be accepted once: the second accept answers 404`
66. `single use is enforced by the database update, not by the value read earlier`
67. `accepting when already an active member keeps the membership unchanged`
68. `accepting onto a disabled membership answers 409 member_disabled`
69. `lookup returns company, role, inviter and expiry, and the same errors as accept`
70. `an unknown, expired, used and revoked token give the same 404 body` (dataset)
71. `the invitation mail renders in English and in Spanish with company, inviter, role and link`
72. `the mail job without its company id fails closed`

**Command** (`CompanyCommandsTest.php`):
73. `company:create creates the company, the active owner membership and the settings`
74. `company:create --dry-run writes nothing`
75. `company:create refuses an unknown owner email and writes nothing`
76. `company:create gives a unique slug when the name is taken`

**Kept green:** `PublicRoutesTest` (no new public routes), `PersonalDataMapTest`, `TranslationsTest`,
`OpenApiTest`, `ArchTest` (domain boundaries) and every P1-01 test.

**Web (Vitest):**
77. `http.ts sends X-Company when a company is chosen, and not otherwise`
78. `a 403 company_access_denied clears the stored company and reloads the list`
79. `the company store selects the only company, and drops a stored id not in the list`
80. `home shows the switcher with several companies and the no-company state with none`
81. `the members page hides owner options from an admin and shows the invite form`
82. `the accept page moves the token out of the URL, shows the company and accepts`
83. `the accept page shows the wrong-email message with a sign-out button`
84. `signing out clears the stored company`

## Break-reverts (verbatim in `P1-02-break-reverts.md`)

| # | Mutation | Expected failure |
|---|---|---|
| BR1 | **The global scope removed** from `BelongsToCompany` | 2, 24–28 (isolation) |
| BR2 | The scope returns all rows instead of throwing when no company is set | 1, 18, 72 |
| BR3 | **The membership check removed** from `SetCurrentCompany` (any company id accepted) | 10, 11 |
| BR4 | The disabled-membership check removed from the middleware | 12 |
| BR5 | The UUID format guard removed | 9 (database error instead of 403) |
| BR6 | `SetCurrentCompany` taken out of the priority list | 15 |
| BR7 | The creating hook no longer refuses a mismatched `company_id` | 4 |
| BR8 | **The last-owner guard removed** | 41, 42 |
| BR9 | The guard counts from loaded models instead of the database | 44 |
| BR10 | The `FOR UPDATE` lock removed from the guard | 45 |
| BR11 | The policy branch "admin cannot touch owners" removed | 35, 36, 37 |
| BR12 | **An invitation accepted by a different email** (email check removed) | 62 |
| BR13 | Single use read-then-write instead of the conditional update | 65, 66 |
| BR14 | Expiry not checked on accept | 63 |
| BR15 | Resend keeps the old token | 59 |
| BR16 | The invite response includes the existing account's name | 49 |
| BR17 | The per-company invitation limit removed | 57 |
| BR18 | `WithCompany` no longer clears the company for a job without an id | 18 |
| BR19 | A `withoutGlobalScopes()` call added in an unlisted file | 22 |
| BR20 | A raw `DB::table('company_user')` added in an unlisted file | 23 |
| BR21 | A `company_id` made nullable in a scratch migration | 20 |
| BR22 | Web: `http.ts` stops sending `X-Company` | 77 |

## Translation keys

**API errors (`lang/{en,es}/errors.php`):**

| Key | en | es |
|---|---|---|
| `company_access_denied` | You don't have access to this company. | No tienes acceso a esta empresa. |
| `last_owner` | A company needs at least one active owner. | Una empresa necesita al menos un propietario activo. |
| `already_member` | This person is already a member. | Esta persona ya es miembro. |
| `member_disabled` | This person's membership is disabled. Enable it instead. | La membresía de esta persona está desactivada. Actívala en su lugar. |
| `invitation_pending` | There is already a pending invitation for this email. Resend it instead. | Ya hay una invitación pendiente para este correo. Reenvíala en su lugar. |
| `invitation_closed` | This invitation was already accepted or revoked. | Esta invitación ya fue aceptada o revocada. |
| `invitation_not_found` | This invitation link is not valid or has expired. | Este enlace de invitación no es válido o ha caducado. |
| `invitation_email_mismatch` | This invitation was sent to a different email. Sign in with that email to accept it. | Esta invitación se envió a otro correo. Inicia sesión con ese correo para aceptarla. |

**API mail and roles (`lang/{en,es}/invitations.php`, `lang/{en,es}/roles.php`):**

| Key | en | es |
|---|---|---|
| `invitations.mail.subject` | {inviter} invited you to {company} on Prodmee | {inviter} te ha invitado a {company} en Prodmee |
| `invitations.mail.intro` | {inviter} invited you to join {company} as {role}. | {inviter} te ha invitado a unirte a {company} como {role}. |
| `invitations.mail.button` | Accept the invitation | Aceptar la invitación |
| `invitations.mail.how` | You'll sign in with a one-time code sent to this email. No password needed. | Iniciarás sesión con un código de un solo uso enviado a este correo. Sin contraseña. |
| `invitations.mail.expires` | The link works once and expires on {date}. | El enlace funciona una vez y caduca el {date}. |
| `invitations.mail.ignore` | If you weren't expecting this, you can ignore this email. | Si no esperabas esta invitación, puedes ignorar este correo. |
| `roles.owner`, `.admin`, `.member`, `.external` | Owner, Admin, Member, External | Propietario, Administrador, Miembro, Externo |

**Web (`src/i18n/en.json`, `es.json`):**

| Key | en | es |
|---|---|---|
| `company.switcher.label` | Company | Empresa |
| `company.none.title` | You are not in a company yet | Todavía no perteneces a ninguna empresa |
| `company.none.body` | Ask an owner or admin to invite you, then open the link in the email. | Pide a un propietario o administrador que te invite y abre el enlace del correo. |
| `company.lost` | You no longer have access to that company. | Ya no tienes acceso a esa empresa. |
| `home.membersLink` | Members | Miembros |
| `roles.owner` / `admin` / `member` / `external` | Owner / Admin / Member / External | Propietario / Administrador / Miembro / Externo |
| `members.title` | Members | Miembros |
| `members.columns.name` / `email` / `role` / `status` | Name / Email / Role / Status | Nombre / Correo / Rol / Estado |
| `members.status.active` / `disabled` | Active / Disabled | Activo / Desactivado |
| `members.actions.disable` / `enable` | Disable / Enable | Desactivar / Activar |
| `members.actions.confirmDisable` | {name} will lose access to this company at once. Continue? | {name} perderá el acceso a esta empresa de inmediato. ¿Continuar? |
| `members.you` | (you) | (tú) |
| `members.invite.title` | Invite someone | Invitar a alguien |
| `members.invite.email` / `name` / `role` | Email / Name / Role | Correo / Nombre / Rol |
| `members.invite.submit` | Send invitation | Enviar invitación |
| `members.invite.sent` | Invitation sent to {email}. | Invitación enviada a {email}. |
| `members.invitations.title` | Pending invitations | Invitaciones pendientes |
| `members.invitations.expires` | Expires {date} | Caduca el {date} |
| `members.invitations.expired` | Expired | Caducada |
| `members.invitations.resend` / `revoke` | Resend / Revoke | Reenviar / Revocar |
| `members.invitations.none` | No pending invitations. | No hay invitaciones pendientes. |
| `invitation.accept.title` | Join {company} | Unirte a {company} |
| `invitation.accept.body` | {inviter} invited you to join {company} as {role}. | {inviter} te ha invitado a unirte a {company} como {role}. |
| `invitation.accept.submit` | Accept and continue | Aceptar y continuar |
| `invitation.accept.invalid` | This invitation link is not valid or has expired. Ask for a new one. | Este enlace de invitación no es válido o ha caducado. Pide uno nuevo. |
| `invitation.accept.wrongEmail` | This invitation was sent to a different email. Sign out and sign in with that email. | Esta invitación se envió a otro correo. Cierra sesión e inicia sesión con ese correo. |
| `invitation.accept.memberDisabled` | Your membership in this company is disabled. Ask an owner or admin. | Tu membresía en esta empresa está desactivada. Pregunta a un propietario o administrador. |
| `errors.lastOwner`, `errors.alreadyMember`, `errors.memberDisabled`, `errors.invitationPending`, `errors.rateLimited`, `errors.forbidden`, `errors.generic` | The API messages above, reworded for the page | Translated |

## Plan questions

**P1 — How Tenancy reaches accounts across the domain boundary (inventory P-1).**
- A) An `Identity\Services\Accounts` service (find, find-or-invite, summaries by id). Tenancy stores
  `user_id` only. Policies type the actor as `Authenticatable`. The boundary arch test is unchanged.
- B) An arch-test exception: any domain may name `Identity\Models\User`.
- C) Move `User` out of the domain to `App\Models`.
- **Recommendation: A.** It keeps STANDARDS §5.1 intact on its first real test. The service is four
  methods, and later domains (Content, Crew) need the same thing.

**P2 — A third setter of the current company: console commands (inventory P-2).**
- A) `CurrentCompany::runAs($id, fn)` for commands, listed in `tenancy.md` under "Who sets the current
  company", with a test.
- B) Commands write membership rows with the scope bypassed (a listed file).
- **Recommendation: A.** The command then goes through the same creating hook (fill and mismatch check)
  as everything else. B would add a bypass for convenience.

**P3 — Data-model columns not built yet (inventory P-3).**
- A) Build only the columns this chunk uses. Omit `companies.logo_file_id` (P1-04 adds it with
  `files`), `companies.plan` (billing), and `company_settings.ai_model`, `ai_monthly_token_cap` and
  `branding` (each added, nullable or defaulted, by the chunk that uses it). `03-DATA-MODEL.md` §3
  gets a note on which chunk adds each.
- B) Build every column now: `logo_file_id` without its foreign key, the AI columns with defaults,
  `branding` as empty jsonb.
- **Recommendation: A** (CLAUDE.md §2, "build for active"). Adding a nullable column later is free.
  A foreign key without its table, or an AI default chosen before Sícala exists, is a guess.

**P4 — `invitations` columns beyond the data model (inventory P-4).**
- A) Add `revoked_at`, `last_sent_at`, `send_count`, and make `token_hash` nullable (null until the
  first send). Update `03-DATA-MODEL.md` §3.
- B) Revoke deletes the row; resend overwrites `token_hash` and `expires_at` only, with no send
  tracking.
- **Recommendation: A.** No casual deletion (STANDARDS §2.5). The resend limit needs `last_sent_at`.
  The audit history matters to an admin asking "did they get it?".

**P5 — `company_user.status = invited` (inventory P-5).**
- A) The membership row is created at acceptance, as `active`. The check constraint still allows
  `invited` (data model), but nothing writes it in this chunk; the pending state lives in
  `invitations`.
- B) Create the membership as `invited` at invitation time and flip it to `active` at acceptance.
- **Recommendation: A.** One source of truth for "pending". With B, every membership query would have
  to exclude `invited` rows, and a revoked invitation would leave a dead membership behind.

**P6 — Paths: the current company implicit or in the path.**
- A) `/company/...` with the company from `X-Company` only.
- B) `/companies/{company}/...`, with the header required to match.
- **Recommendation: A.** One source of truth for the company per request. With B, every route needs a
  "path equals header" check that can drift. Project routes later stay `/projects/{id}`, scoped by
  the header too.

**P7 — The role matrix above.** In particular: externals can see the company but not the member
list, and members can see the member list but change nothing.
- A) As in the table.
- B) Externals also see the member list.
- C) Members cannot see the member list.
- **Recommendation: A.** Externals are co-producers or collaborators who will get project-level
  access (phase 2), not the staff list. Members work together and need to see who is in.

**P8 — Proving the last-owner lock.**
- A) A **two-connection test** (test 45). It runs outside `RefreshDatabase` (with truncation in its
  own file), uses a second PDO connection, and sets `lock_timeout = 1s`. Connection 2 holds the
  company lock in an open transaction; connection 1's guarded demotion must time out waiting.
  Break-revert BR10 removes `FOR UPDATE` and the test fails.
- B) Only the single-connection test (44), with the lock recorded as an honest limit.
- **Recommendation: A.** The P1-01 lesson is that a guard which only works sequentially is not a
  guard. It costs one slower test file.

**P9 — Invitation rate limits.**
- A) 30 sends (creates plus resends) per company per hour, and one resend per invitation per 10
  minutes.
- B) Other numbers.
- **Recommendation: A.** It is generous for onboarding a team and stops a compromised admin account
  from mailing thousands of strangers through Prodmee's domain. Limits key on the company id, not the
  IP.

**P10 — Inviting an email that already has a live invitation, or a disabled membership.**
- A) `409 invitation_pending` (the UI offers "resend") and `409 member_disabled` (the UI offers
  "enable").
- B) Silently resend, or silently re-enable.
- **Recommendation: A.** Explicit, so a second admin doesn't unknowingly re-send someone's link or
  re-enable someone another admin disabled.

**P11 — Membership status changes.**
- A) Disable **and enable** (the kickoff names disable). Nobody changes their own role or disables
  themselves: another owner or admin does it.
- B) Disable only. Re-adding someone means a new invitation, which `409 member_disabled` would block,
  so B would also need a rule change.
- **Recommendation: A.** Enable is the natural undo for a mistaken disable; without it, a disabled
  member could never come back. Forbidding self-changes avoids accidental lock-outs (the old
  platform's one guard, `UserAdminController.php:86-89`), and the last-owner rule still covers
  everything else.

**P12 — The error for a bad `X-Company`.**
- A) A new code `403 company_access_denied`, one body for missing, malformed, unknown, not a member,
  disabled or suspended.
- B) The generic `403 forbidden`.
- **Recommendation: A.** The web app must tell "this company is gone, pick another" (clear the stored
  company) from "you may not do this action" (show a message). One body for all six reasons reveals
  nothing about other companies.

**P13 — Row-level security (inventory I3).**
- A) Not now. Add TD-019 (revisit in the Staging chunk, with the database roles) and add the raw-SQL
  arch test (23) now.
- B) RLS now, with a non-superuser application role locally and in CI.
- **Recommendation: A.** B needs roles, grants and transaction discipline before any real data
  exists, and the tests would need a second role to see it work at all. Test 23 closes most of the
  same gap today.

**P14 — The web address in the invitation link (a new environment variable, CLAUDE.md §4).**
- A) A new non-secret setting `WEB_URL`:
  - `config('app.web_url')`, default `http://localhost:5180`;
  - added to `api/.env.example`, `phpunit.xml`, the CI env and the image's required settings in
    production (the entrypoint refuses to start without it, like `APP_KEY`);
  - your own `api/.env` needs one line, which I won't edit; the review says so.
- B) Derive it from the first entry of `CORS_ALLOWED_ORIGINS`.
- **Recommendation: A.** Explicit, and it can't change by accident when an origin is added to CORS.
  The entrypoint check means a production image can't send links pointing at localhost.

## Open items I am tracking but not asking about

- **T1:** the context is a `scoped()` binding, reset by the worker before every job
  (`Worker.php:268`). Laravel's `Context` holds `company_id` for log lines only; the scope never reads
  it.
- **T2:** `company_id` in the scope is compared as a string UUID. The middleware validates the format
  first, so a malformed value never reaches the database (the P1-01 `findToken` lesson).
- **T3:** an invitation token is 32 random bytes (base64url) stored as SHA-256, like Sanctum tokens.
  Not HMAC: a 256-bit random token cannot be guessed, and rotating `APP_KEY` would otherwise silently
  void every pending link. The plain token exists only inside the mail job and the email.
- **T4:** the accept link's base URL is plan question P14. No such setting exists today (checked:
  nothing in `api/config/*.php` or `api/.env.example`).
- **T5:** default settings for a new company: locale `en` and currency `EUR`, editable on the page.
  Currencies are a PHP enum allowlist (EUR, USD, GBP, MXN, COP, ARS, CLP, PEN, BRL); one line to add
  more.
- **T6:** `company:create` requires an existing owner account (`user:create` first), so D6's options
  stay exactly as written. The error says so.
- **T7:** members and invitations lists use cursor pagination (04-API, max 100), ordered by name and by
  `created_at`.
- **T8:** `SendInvitation` has `$tries = 3`. A failed send leaves the invitation live with `last_sent_at`
  null, which the list shows as "not sent yet", so the admin can resend.
- **T9:** `user:disable` (P1-01) doesn't check the last-owner rule. A company whose only owner's
  **account** is disabled has no usable owner. TD-021, triggered by the platform-admin console (which
  can fix it).
- **T10:** inviting a new email costs one more insert than inviting an existing account. The timing
  difference is not engineered around; it is an authenticated, rate-limited admin action. Recorded as
  an honest limit in the review.
- **T11:** the web switcher sends `X-Company` on every request once a company is chosen, including
  `/me`; the API ignores it on non-company routes (test 16).
- **T12:** factories: `CompanyFactory`, `MembershipFactory` (states for each role and for disabled),
  `InvitationFactory`. The `actingInCompany($user, $company)` helper from 07-TESTING sets the token
  and the header.

## Deploy-log entry

deploy-log entry: none (no environment yet).

## Rulings

Cleared to build S1–S8 on 2026-11-12 by Claude (CTO), relayed by Pedram.

- **P1–P14 = A.** P7 (the role matrix as in the plan) is confirmed by Pedram. T1–T12 are accepted.
- **C1. Accept-time authority check.** Accepting an invitation re-checks the inviter at accept time:
  - the inviter must still be an active member of that company;
  - their current role must still be allowed to grant the invitation's role (an owner invitation
    needs an active owner).

  If not, or if `invited_by` is null, the answer is `invitation_not_found`, and the real reason is
  logged.
  - Negative tests: the inviter disabled; the inviter demoted from owner with a pending owner
    invitation; the inviter demoted from admin to member.
  - A break-revert for the check.
  - The invitations list shows such an entry as "inviter no longer allowed", so an admin can revoke
    it, or re-send it under their own name.
- **C2. No referrer.** The web app sends no referrer: the built page carries a referrer policy of
  `no-referrer`, asserted by `smoke-web.sh`. An invitation token in the address therefore never
  leaks to another site.
- **C3. Tech-debt row:** a member cannot leave a company on their own. Trigger: the profile and
  account screens (P1-04 or later).
- **C4. The two-connection last-owner test.** If it is flaky, or behaves differently on GitHub's
  runners, STOP and report. Do not loosen or skip it.
- **C5.** These rulings are appended here.
