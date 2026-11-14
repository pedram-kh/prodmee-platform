# P1-07 inventory — admin screens, platform-admin second factor, account security

Status: Read-only inventory · 2026-11-14 · Author: Claude Code · Branch `chunk/p1-07-admin` (from
`main` at `52d851e`, which matched `origin/main`)

PROD-DATA RISK: NONE — no environment exists; nothing was written. The prototype was rendered
offline once for a screenshot (every network request blocked).

Sources:
- the prototype `docs/reference/prodmee-slate-content-crew-ep_vJul23l.html` (vJul23; line numbers
  below);
- the old platform `content.prodmee/prodmee-slate-api` and `prodmee-slate-web`, read-only (no
  `.env*` file opened);
- this repository at `52d851e`.

---

## I1. The prototype's admin and settings screens

The prototype has no server. A platform admin is a member with `platformAdmin: true` (seed, 1414;
"the first admin becomes platform admin", 6757). `isPlatformAdmin()` (1473) gates the whole
Settings area: the nav item (1530) and the view guard ("Platform admins only", 1632). Settings has
four tabs, Users, API Key, Usage and Companies (`settingsTab`, 1866).

| Screen or control | Lines | What it does | Who sees it |
|---|---|---|---|
| Settings → Companies | 4218–4249 (view); 4250–4276 (handlers); CSS 363–377 | Add a company; list companies with logo, inline rename, and counts of projects owned, co-produced and members; upload or remove a logo; delete a company (blocked if it owns projects or is the last company; members move to the first company) | Platform admin (1638, 1641) |
| Company switcher with "All companies" | 1539–1544; `setCompany` 1493; CSS 348–351 | A platform admin chooses a company, or "All companies", which widens every list to all companies (`activeCompanyId`, 1474) | Platform admin; others see a fixed company tag |
| Settings → Users | 4113–4169; handlers 4277–4319; CSS 378–407, 423 | Every user, grouped by company (or the active company's); name, email, a PLATFORM badge, company (a select), role (platform / admin / member), status; Deactivate / Activate; Delete; an "Invite a user" card; externals listed separately. No search | Platform admin |
| User guards | `setUserRole` 4291–4302; `toggleUserActive` 4303–4309; `deleteUser` 4310–4319 | At least one platform admin remains; each company keeps a company admin; you cannot deactivate yourself or the last active admin | — |
| Settings → Usage | 4196–4216; `trackUsage` 4094–4109; reset 4326; CSS 413–422 | Totals, by feature, by user, the last 12 calls, "Reset counters". **Platform-wide only**: no company, no model | Platform admin |
| Settings → API Key and model | 4171–4194; 4320–4325 | One key in the browser; one model for everyone | Platform admin |
| "Viewing as" | 1556–1559 (select); 1577–1579 (listener); list 1509; CSS 42–48 | **Switches the signed-in user** (and with it their role and company) among all members and collaborators of every company. It is the prototype's stand-in for login: no banner, no way back, no record. Read everywhere through `currentUser()` (1470) | Everyone (all users listed) |
| Branding | Sidebar co-brand with "Powered by" 1534–1538 (CSS 344–347, `.pwr` 173); share and showcase pages 2244–2256, 2258, 4068 | The company's logo or name, with "Powered by Prodmee" under it. Logo only; no colours | Everyone |
| Doors and per-door prompts | Door gate 5029–5053; `chooseDoor` 5054; `ASST_SYS` (Slate) 2750–2838; `ASST_SYS_WRITER` (Content) 4944–4971; chosen at 3285; chats per door and user 2747–2749 | Slate and Content each have their own Sícala prompt and context; Crew has none in the main file | — |
| Sícala attachments | Panel 1323, 1327–1328; 3599–3614; project documents 3350, 3415–3755; `place_file` 3225–3244 | Attach files (sent as document or image blocks) and project documents | — |
| Sícala admin actions | `invite_user` 3129, `set_user_role` 3152, `set_user_active` 3169, `set_user_company` 3176, `create_company` 3184 | The assistant can create companies and move users (platform admin) | — |

**Not in the prototype:** suspending a company, searching companies or users, usage by company or
model, feature flags, a platform activity log, any second factor, sessions or devices, signing
out, leaving a company, deleting your own account, transferring ownership, and impersonation with
an audit trail. The embedded EP app (line 5079) has a password login with hard-coded credentials
and an "Administration" modal (keys, allowed emails); it is not a model for anything here.

**Prototype coverage (for the plan):**

| Feature | Coverage | Basis |
|---|---|---|
| Admin console, a separate area for platform admins | Partly | Settings is platform-admin-only (1530, 1632); here it is its own area with its own second factor |
| Companies: list, create | Partly | 4218–4255. Differs: create names an owner by email; no rename, logo or delete from the console (owners do that in their company's settings); counts are members and owners (no projects yet) |
| Companies: search, suspend, reactivate | Not in the prototype | Operating a platform needs to find a company and stop one without deleting it |
| Users: list, disable, enable | Partly | 4113–4169, 4303–4309. Differs: no role or company editing (owners manage their members), no delete (TD-042), search added, the last-owner rule (TD-021) |
| Platform usage by company and model | Partly | 4196–4216 is platform-wide with no company or model; here per company and model (TD-038) |
| Feature flags | Not in the prototype | Registered flags, global and per company, with a read-back |
| Platform activity log | Not in the prototype | Who did what on the platform |
| Second factor (TOTP, recovery codes) | Not in the prototype | 05-SECURITY: platform admins need a second factor |
| Signed-in devices; sign out one or all others | Not in the prototype | TD-015, TD-032 |
| Leave a company | Not in the prototype | TD-022 |
| "Viewing as" | Not built (decision) | 1556–1579 is the prototype's login stand-in; D3: no impersonation |

## I2. The old platform's admin code

**The old platform is single-tenant.** There is no company table, no tenant scoping and no role
above a company. One global `users.role` (`admin | member | external`) and `users.status`
(`database/migrations/0001_01_01_000000_create_users_table.php:22-23`) serve the single install,
with `User::isAdmin()` (`app/Models/User.php:28-41`) and an `EnsureAdmin` middleware
(`app/Http/Middleware/EnsureAdmin.php:11-18`, alias `admin`, `bootstrap/app.php:16-18`) on
`routes/api.php:93-105`.

| What | Where | Keep as behaviour? |
|---|---|---|
| User list, admins first | `app/Http/Controllers/Settings/UserAdminController.php:16-24`, fields `:126-136` | Keep: admins listed first |
| Invite: account `invited`, a record of who invited, a mail failure does not fail the invite | `UserAdminController.php:31-76` | Already ours (P1-02) |
| Update name, role, status; an admin cannot remove their own admin role | `UserAdminController.php:78-94`, guard `:87` | Keep the self guard. **Do not carry over:** a status change here does not revoke tokens, and an admin can disable themselves through it |
| Deactivate: status `disabled` and every token deleted; not yourself | `UserAdminController.php:99-108` | Keep (ours does this: `user:disable`, P1-01) |
| Delete: tokens, then a hard delete | `UserAdminController.php:115-124` | Do not carry over (erasure is TD-042) |
| Usage: per-call rows, by period and feature, install-wide | `app/Http/Controllers/Settings/UsageController.php:17-95` | Keep the idea, per company (ours since P1-06) |
| API key: write-only, encrypted, last four shown | `app/Http/Controllers/Settings/ApiKeyController.php:20-52` | Already ours (P1-06) |
| Feature flags, audit log, two-factor, device list, sign-out of other devices, login history, impersonation, company management, leaving a company | — | **Do not exist** (no 2FA package in `composer.json:8-15`) |
| Tokens never expire, kept in `localStorage` | `config/sanctum.php:53`; web `src/api/client.js:10-22` | Do not carry over (ours expire after 30 days; storage is TD-012) |
| Frontend-only admin guards with server checks behind them | web `src/router/index.js:16-17,37-40` | Keep the pattern: the server decides |
| Known gaps | No audit trail for role changes or deletes; an external can list all buyers (`BuyerController.php:11-14`); upstream AI errors returned to the client (`ApiKeyController.php:48`) | Do not carry over |

Nothing in the old platform shows how to administer several companies; the console is new design.
What carries over is behaviour: an admin cannot lock themselves out, disabling revokes tokens, and
secrets are write-only.

## I3. A second factor with bearer tokens

The web holds one Sanctum bearer token per device (30 days, `localStorage`, `AttemptLogin.php:91`).
There is no server session. The question is where "this person passed the second factor" lives.

**Options for binding the verified state:**

| | How | For | Against |
|---|---|---|---|
| A | A timestamp on the token row, `personal_access_tokens.second_factor_at`, set when this token verifies a code; the admin middleware checks the current token's value is recent enough | One token, as today. The state dies with the token (sign-out, revoke, expiry). Nothing new in the browser | Adds a column to the token table |
| B | After the code, issue a second, short-lived token with an `admin` ability; the web holds two | Ability checks are built into Sanctum | Two tokens in `localStorage` to keep apart; a second sign-out path; easier to get wrong |
| C | A server session cookie for the admin area | Familiar | The API has no sessions and no CSRF handling; a second auth system |

**Threats and the control for each** (with option A):

| Threat | Control |
|---|---|
| A stolen token (XSS, a shared computer) | The verified state is bound to that one token and lasts a limited time (proposed 12 hours). Sensitive actions (suspend, disable, a flag switch, create a company) need a code entered in the last 15 minutes ("step-up"). The admin can sign that device out (D6), and disabling the account revokes every token |
| A stolen sign-in code (the attacker reads the admin's email) | They get a token but not the second factor: the admin area answers `403 second_factor_required`. **But** an admin who has not enrolled yet could be enrolled by the attacker. Control: enrolment is possible only while an operator has opened it with a command (a window of 24 hours); outside it, the admin area says "enrolment closed" |
| A lost authenticator device | Ten single-use recovery codes, shown once at enrolment and stored hashed. If they are lost too, an operator resets the second factor with a command: secret and codes removed, the admin's tokens revoked, a new enrolment window opened, the reset recorded |
| Guessing codes | Five wrong codes in 15 minutes lock the second factor for 15 minutes. The counter and the lock are one conditional `UPDATE` (the P1-01 trap: a limit enforced in SQL, tested by changing the row under the code), plus a route rate limit |
| Replaying a code seen over a shoulder | The last accepted time step is stored; a code is accepted only for a later step (a conditional `UPDATE … WHERE last_step < :step`) |
| A database leak | The secret is encrypted with `APP_KEY` (an encrypted cast) and never returned after enrolment; recovery codes are stored as HMACs |
| Someone without the role probing the admin area | `404` on every admin route: the area does not exist for them |
| An admin demoted while holding a verified token | The role is checked on every request, not only at verification |

TOTP itself: RFC 6238 (HMAC-SHA1, 30-second steps, 6 digits, one step of drift either way). It is
small enough to write and test against the RFC's own test vectors, or a package can be used
(`pragmarx/google2fa`). The QR code for enrolment needs either a web package (`qrcode`), a PHP
package (`bacon/bacon-qr-code`), or no QR (the key typed by hand). These are plan questions.

**The first admin:** `user:create --platform-admin` exists (P1-01). It can open the enrolment window
as it creates the account; a separate command opens one for an existing admin.

## I4. The cross-tenant reads the console needs

`companies` and `users` are platform tables (scope P): reading them is not cross-tenant. The X7
reads are the company-scoped tables, `company_user` (`Membership` uses `BelongsToCompany`,
`app/Domain/Tenancy/Models/Membership.php:24`) and `company_usage_events`. Each one, smallest
first:

| # | Need | Smallest query |
|---|---|---|
| X7a | Member counts and owners for one page of companies | `select company_id, count(*) filter (where status='active'), …` from `company_user` where `company_id in (:page)` group by `company_id`; owners: `select company_id, user_id` where `role='owner' and status='active' and company_id in (:page)`. Names from `users` |
| X7b | A user's companies (the user list, and "affected companies first" when disabling) | `company_user` where `user_id in (:page)` (or `= :user`), joined to `companies (id, name, status)`: like X10, but for someone else |
| X7c | The last-owner check when disabling a user | For each company where the user is an active owner: a lock on the company row (`FOR UPDATE`, as P1-02) and a count of the other active owners |
| X7d | Platform usage by company and model for a month | `company_usage_events` where `created_at` in the month, group by `company_id, model`: counts, token sums, cost. No `user_id`, no `conversation_id` |
| X7e | Company totals in the company detail | The same as X7d for one company, plus X7a for it |
| X7f | Writes into a company: suspension's and reactivation's activity rows, creating a company | Not reads, but they run inside that company: `runAs` (a new setter row, S6), as `company:create` does today (S3) |

Not cross-tenant:
- feature flags (Pennant's `features` table is P; a company override is a row whose scope names
  the company);
- `platform_activity` (P);
- suspension itself (`companies.status`, P).

Already in place: the middleware refuses a suspended company on every request
(`SetCurrentCompany.php:62-63`), and accepting an invitation to a suspended company is refused
(`AcceptInvitation.php:138-139`).

**"About, not into":** none of the X7 queries reads conversations, messages, tool runs, files,
profiles, invitations, API keys, company activity or settings.

## I5. What can be stored about a device

| Item | Personal data? | Proposal |
|---|---|---|
| Browser and system family ("Firefox on macOS"), parsed from the User-Agent at sign-in | Yes, but minimal | Store as `device_label` (64 characters) on the token row. Never the raw User-Agent |
| Coarse place: country | Yes, minimal | Store `country_code` (2 letters) on the token row, **only from a trusted edge header** (CloudFront's `CloudFront-Viewer-Country`) once behind the load balancer (TD-010). Locally there is no edge, so it is empty and shown as "Unknown" |
| IP address, even truncated | Yes (an IP prefix can still identify a household or office) | Do not store |
| City or region | Needs a GeoIP database (a new service with a licence) | Do not store |
| When | Already stored: `created_at` (signed in), `last_used_at`, `expires_at` | Keep |

Law and our rules:
- The lawful basis is the account's security, a legitimate interest the person expects. Only
  what a person needs to recognise a device is kept.
- Retention is the token's life: deleted at sign-out, revocation or expiry (`auth:prune`), and
  with the account at erasure (TD-042).
- Nothing goes into the append-only activity tables. A sign-in event may carry the token's id (an
  id, allowed by P1-05's property rule), so sign-in history can show "where" while the token
  exists, and nothing once it is gone.
- The columns go in `pii-map.md`.

## I6. The phase 1 closing audit

### PHASES.md Phase 1, bullet by bullet

| Commitment | Status | Where |
|---|---|---|
| Accounts, passwordless codes, tokens | Built | P1-01 (`LoginTest`, `TokenTest`, `user:create`, `user:disable`) |
| Public profile: roles, languages, locations, skills, links, credits, photo | Built | P1-04 (`ProfileTest`, e2e `profile.spec.ts`) |
| Companies, memberships, roles, invitations, switcher | Built | P1-02 (`CompanyTest`, `InvitationsTest`, `AcceptInvitationTest`, `MembersTest`, e2e `team.spec.ts`, `switch-company.spec.ts`) |
| Branding: company logo | Built | P1-04 (logo beside the switcher; `CompanyFilesTest`, e2e `company-settings.spec.ts`) |
| Branding: "Powered by Prodmee" | **Not built** | The prototype has it under the company's logo in the sidebar (1534–1538). Propose: build it here (a line in the sidebar under the company), or record a TD row |
| Company settings | Built | P1-04 (`CompanyTest`, e2e `company-settings.spec.ts`) |
| Fail-closed scoping and its suite | Built | P1-02 (`TenancyArchTest`, `WritePathsTest`, `SetCurrentCompanyTest`, break-reverts) |
| Files: presigned upload and download | Built | P1-04 (`FilesTest`, `StorageContractTest`) |
| Files: collections, visibility | Partly | Collections exist (`profile_photo`, `company_logo`); no `visibility` column (`03-DATA-MODEL` "as built": no visibility yet). Moved to the first document collection in phase 2 (with TD-028); no TD row records it. Propose a row |
| Notifications (in-app, polling) | Built | P1-05 (`NotificationsTest`, bell) |
| Activity log | Built | P1-05 (three tables, triggers, `ActivityTest`) |
| Feature flags | Built | P1-05 (Pennant, `feature:set`, `FeatureFlagsTest`); console here |
| Usage and cost per model and per company; caps | Built | P1-06 (`CostTest`, `LimitsTest`, `SicalaSettingsTest`; usage by model added on the walk) |
| Sícala: conversations, streaming, tool registry, confirmation, model per company | Built | P1-06 (`ConversationsTest`, `StreamTest`, `ProposalsTest`, `MessagesApiContractTest`, live group) |
| Sícala: per-door prompts | Partly | One prompt, for the only door that exists (Slate). The prototype has a writer prompt (4944–4971); the Content and Crew doors arrive in phases 4 and 7. No TD row records it. Propose a row (trigger: the Content door) |
| Sícala: attachments | **Moved** | P1-06 ruling P8 = A: phase 2, with document collections and the virus scan (TD-028). **No TD row records the move.** Propose a row |
| Sícala: "first tools are profile and navigation only" | Partly | Built: profile (read, update) and team (list, invite; C6). **No navigation tool** (open a page). Propose: a small `open_page` tool here, or move it with a TD row |
| Door switcher, layout, design system, EN and ES | Built | P1-03 (`AppShell.spec`, `DoorSwitcher`, `tokens.spec`, `i18n:check`) |
| Admin: company admin (members, invitations, roles, API key, model, usage) | Built | P1-02, P1-06 |
| Admin: platform admin (companies, users) | This chunk | X7 |
| Exit: two companies cannot see each other's data | Proven | `IsolationTest`, `TenancyArchTest`, `SetCurrentCompanyTest`, break-reverts P1-02 and later |
| Exit: a user in two companies switches | Proven | `switch-company.spec.ts`, `CompanyTest` |
| Exit: Sícala streams and runs a confirmed tool | Proven | e2e `sicala.spec.ts`; the live group with a real key |

### Phase 1 commitments in the architecture documents

| Commitment | Status |
|---|---|
| 05-SECURITY: platform admins use a second factor (TOTP), added in phase 1 | This chunk |
| 05-SECURITY: token revocation from the profile (TD-015) | This chunk |
| 03-DATA-MODEL §2–5 (identity, tenancy, platform, Sícala core) | Built, with "as built" notes per chunk |
| 00-MASTER §6: X7 platform admin console | This chunk |
| 05-SECURITY: export and erasure | Not phase 1 (PHASES phase 8: "account export and erasure working"); TD-042 |
| Row-level security | Staging chunk (TD-019) |

### Open tech-debt rows and their triggers

| Row | Trigger | Passed? |
|---|---|---|
| TD-004, TD-007, TD-009, TD-010, TD-013, TD-016, TD-019, TD-023, TD-027, TD-037 | Staging chunk | No |
| **TD-006** moderate npm advisories (dev tooling) | "A non-breaking fix upstream. Review at P0-02" | **Yes, passed.** P0-02 is long done; the review was not recorded. Propose: re-run `npm audit` and record the result here |
| TD-008 `main` not protected | A second contributor or phase 8 | No |
| TD-012 token in `localStorage` | Domain decided | No |
| TD-014, TD-017 sign-in attempt burning, verify timing | Abuse, or a review before phase 8 | No |
| **TD-015** device list and revocation | P1-07 | **Due now** (D6) |
| **TD-021** disabling an owner skips the last-owner rule | The console | **Due now** (D4) |
| **TD-022** leaving a company | P1-07 | **Due now** (D6) |
| TD-024 EP and Crew styles | Phases 6, 7 | No |
| TD-028 virus scanning | First document collection | No |
| TD-029 crop tool | Feedback | No |
| TD-030 old platform's S3 key | Recorded decision until phase 8 | — |
| **TD-031** "mounted hook" warning on the Team page | "The next change to `MembersPage`" | Not yet: `MembersPage.vue` has not changed since P1-04. This chunk's leave-company button may touch the Team page; if it does, fix it then |
| **TD-032** sign-in history "where" | With TD-015 | **Due now** (D6) |
| TD-033, TD-034 | Volume, an incident | No |
| TD-035 the one unexplained e2e failure | Its next occurrence | Not recurred. P1-06's e2e failure was explained (a test race) and is not this one |
| TD-036, TD-039, TD-040, TD-041, TD-043 | Phase 5, a price change, `laravel/ai` 2.0, refusals, a second stream | No |
| **TD-038** platform usage view | P1-07 | **Due now** (D4) |
| TD-042 export and erasure | That work | No |
| **TD-044** the Sícala panel modal or beside the page | Pedram's answer, P1-07 at the latest | **Due now** (D7) |

## Premises overturned

1. **"Suspending a company: its members lose access at once" is already true at the API**, per
   request (`SetCurrentCompany.php:62-63`). Invitations to it are refused too
   (`AcceptInvitation.php:138-139`). The chunk adds the switch and the record, not the gate.
   Honest limits: a Sícala reply already streaming finishes its turn, and queued jobs of that
   company still run.
2. **The owners of a suspended company cannot read its activity.** The page is a company route,
   and the company is refused. "Visible to that company's owners" therefore needs an account-level
   notification to each owner (a new notification type), not only a company activity row. Plan
   question.
3. **The prototype's "Viewing as" is not impersonation.** It switches the signed-in user, standing
   in for login, which the prototype lacks. Not building it loses no function.
4. **The old platform has no multi-company admin to keep.** It is single-tenant; only behaviours
   carry over.
5. **Three phase 1 items were moved or left without a tech-debt row:** Sícala attachments (P8),
   per-door prompts (one door exists), and file visibility. The navigation tool was never built.
   "Powered by Prodmee" was never built.
6. **TD-006's trigger passed** without a recorded review.
7. **The TD-044 screenshots look almost the same.** Both draw the panel over the right of the page.
   The difference is behaviour: in the prototype the page stays usable (non-modal); ours makes the
   page inert while the panel is open. Screenshots:
   - `docs/reviews/P1-07-screenshots/td044-prototype-beside-page.png`;
   - `docs/reviews/P1-07-screenshots/td044-built-modal.png`.
8. **"Where" cannot be shown locally.** A coarse location needs an edge header, which arrives with
   the load balancer (TD-010); locally every device shows "Unknown" unless an IP is stored, which
   I5 advises against.
