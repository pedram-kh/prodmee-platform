# P1-07 plan — admin screens, platform-admin second factor, account security

Status: Plan, awaiting clearance · 2026-11-14 · Author: Claude Code · Branch `chunk/p1-07-admin` ·
Inventory: `P1-07-inventory.md`

## What we are building and why

### Prototype coverage

| Feature or screen | Coverage | Detail |
|---|---|---|
| Admin console: a separate area for platform admins | Partly | **Matches:** the prototype's Settings is for platform admins only (1530, 1632). **Differs:** here it is its own area ("Admin"), invisible to everyone else, behind a second factor |
| Companies: list, create | Partly | **Matches:** Settings → Companies lists companies with counts and adds one (4218–4255). **Differs:** create names the first owner by email; counts are members and owners (projects arrive in phase 2); no rename, logo or delete from the console (owners do that in their company's settings) |
| Companies: search, suspend, reactivate | Not in the prototype | Operating a platform means finding a company and stopping one without deleting anything. Its members lose access at once; its owners are told |
| Users: list, search, disable, enable | Partly | **Matches:** Settings → Users lists everyone and deactivates or activates (4113–4169, 4303–4309), never yourself. **Differs:** search added; no role, company or delete controls (owners manage their own members; erasure is TD-042); a user who is the last owner of a company cannot be disabled, and those companies are shown first (TD-021) |
| Platform usage by company and model | Partly | **Matches:** a usage screen (4196–4216). **Differs:** the prototype's is platform-wide only; here each company and each model, for a month (TD-038) |
| Feature flags | Not in the prototype | Every registered flag, on or off globally and per company, read back after each change (the `feature:set` command stays) |
| Platform activity log | Not in the prototype | Who did what on the platform: companies created, suspended, users disabled, flags switched, second-factor resets |
| Second factor for platform admins | Not in the prototype | An authenticator app (TOTP) with recovery codes. The admin area is closed until it is passed (05-SECURITY) |
| Signed-in devices; sign out one or all others | Not in the prototype | Everyone sees where they are signed in and can end any of those sessions (TD-015, TD-032) |
| Leave a company | Not in the prototype | Anyone can leave a company, unless they are its last owner (TD-022) |
| "Powered by Prodmee" under the company's logo | In the prototype | Sidebar co-brand 1534–1538 (`.pwr` 173). A phase 1 commitment never built (inventory I6). Plan question P14 |
| "Viewing as" | Not built (decision) | The prototype's user switcher (1556–1579) stands in for a login it does not have. No impersonation (D3). Plan question P12 records it for Pedram |
| Sícala panel: modal or beside the page | Decision | TD-044, plan question P13, with a screenshot of each |

- **What it does:**
  - Prodmee's own staff (platform admins) get an Admin area. There they can:
    - find and create companies, and suspend or reactivate one;
    - find users, and disable or enable an account;
    - see what Sícala costs per company and model;
    - switch feature flags;
    - read the platform's activity log.
  - The Admin area opens only after a code from an authenticator app.
  - Everyone gets a Security page listing their signed-in devices, with "sign out" for any of them
    or for all the others. Everyone can leave a company.
- **How it works:**
  - The console reads *about* companies (name, status, owners, member counts, usage totals,
    flags), never *into* them. Every read across companies is listed in
    `docs/security/tenancy.md` before it is written, and a test fails if the console touches
    conversations, files, profiles, invitations or keys.
  - The authenticator check is recorded on the sign-in token of the device that passed it. It
    lasts 12 hours, and sensitive actions ask again after 15 minutes.
  - A device is described by its browser and system ("Firefox on macOS") and, behind the load
    balancer, its country. It is kept only as long as that sign-in lasts.
- **Why this way:**
  - **Binding the check to the token** keeps one token per device, as today. The alternative, a
    second admin token in the browser, doubles what can leak and what must be signed out.
  - **Storing no IP address** keeps the device list useful without keeping data we do not need.
  - **No impersonation**, because seeing a company as its users is exactly the access the console
    must not have.
- **What it does not do yet:**
  - billing and plans;
  - impersonation;
  - editing a company's content;
  - account export and erasure (TD-042);
  - a public status page;
  - staging.

  The country of a device appears once the load balancer exists (TD-010). Locally it shows
  "Unknown".
- **Risk:** PROD-DATA RISK: NONE — no environment exists; new empty tables and nullable columns on
  `personal_access_tokens` only; no migration writes a row. The larger risk is security: a second
  factor done wrong, or a console that can read into companies. Both have negative tests and
  break-reverts below.

---

## Design

### Second factor (D5)

**Tables** (scope U; structure only):
- `user_second_factors`: `user_id` (unique), `secret_encrypted` (an encrypted cast, `APP_KEY`),
  `confirmed_at?`, `enrolment_open_until?`, `last_step?` (bigint), `failed_attempts`
  (smallint, default 0), `locked_until?`, timestamps.
- `user_recovery_codes`: `user_id`, `code_hmac` (`HMAC-SHA256(APP_KEY, code)`), `used_at?`,
  `created_at`; unique `(user_id, code_hmac)`.
- `personal_access_tokens.second_factor_at?`: when this token last passed the second factor.

**TOTP:** RFC 6238 (HMAC-SHA1, 30-second steps, 6 digits, ±1 step), a 160-bit secret in base32,
in `App\Domain\Identity\SecondFactor\Totp`. Tested against the RFC's test vectors (P4).

**Flow:**
1. **Enrolment opens only by an operator.**
   - `user:create --platform-admin` opens a 24-hour enrolment window.
   - `user:second-factor --email= --open [--dry-run]` opens one for an existing admin.
   - Outside a window, an unenrolled admin sees "Enrolment is closed. Ask an operator" (P6).
2. **`POST /admin/second-factor/enrol`** (in the window, not yet confirmed) returns the secret and
   the `otpauth://` URI once. The web shows a QR (P5) and the key.
3. **`POST /admin/second-factor/confirm {code}`:**
   - confirms the enrolment, closes the window, and marks this token verified;
   - returns ten recovery codes once.

   After this the secret is never returned again.
4. **`POST /admin/second-factor/verify {code}`** (or `{recoveryCode}`) marks *this* token verified
   (`second_factor_at = now()`). A recovery code is spent in the same statement
   (`UPDATE … SET used_at = now() WHERE used_at IS NULL`).
5. **Reset:** `user:second-factor --email= --reset [--dry-run]` removes the secret and the
   recovery codes, revokes the admin's tokens, opens a new window, and records
   `second_factor.reset` (P7).

**Gate:** every `/api/v1/admin/*` route runs `auth:sanctum`, then:
- **`RequirePlatformAdmin`:** `users.platform_role = 'admin'` and the account active, checked on
  every request; otherwise `404`. The area does not exist for anyone else.
- **`RequireSecondFactor`:**
  - the current token's `second_factor_at` within 12 hours (P2), otherwise
    `403 second_factor_required`;
  - only the status, enrol, confirm and verify routes are exempt.
- **Step-up:** suspend, reactivate, disable, enable, a flag switch and create company need
  `second_factor_at` within 15 minutes (P3), otherwise `403 second_factor_stale`. The web asks for
  a code and retries.

**Limits, enforced in SQL:**
- **Lockout:** a wrong code runs
  `UPDATE user_second_factors SET failed_attempts = failed_attempts + 1, locked_until = CASE WHEN failed_attempts + 1 >= 5 THEN now() + interval '15 minutes' END …`.
  A code is checked only `WHERE locked_until IS NULL OR locked_until < now()`. A success resets
  the counter.
- **Replay:** a code is accepted only by `UPDATE … SET last_step = :step WHERE last_step IS NULL OR last_step < :step`.
- **Route limit:** `throttle:6,1` per user on verify and confirm.
- Each limit is tested by changing the row under the code (the P1-01 lesson).

**Activity** (account; reset also platform):
- `second_factor.enrolled`;
- `second_factor.failed`;
- `second_factor.locked`;
- `second_factor.reset`.

No codes, secrets or recovery codes in any row or log.

### Admin console (D2–D4)

**Code:** a new domain, `App\Domain\Admin`: HTTP only (controllers, requests, resources, the two
middleware). It reaches the others through their `Services` namespace (the domain-boundary arch
test):
- `Tenancy\Services\AdminCompanies`: the X7 reads, and suspend, reactivate and create;
- `Identity\Services\AdminUsers`: list, disable and enable;
- `Sicala\Services\PlatformUsage`;
- `Platform\Services\Flags`;
- `Platform\Services\PlatformActivityLog`.

**Cross-tenant reads, added to `tenancy.md` before the code** (inventory I4). X7 becomes X7a–X7f,
each with its file and test:

| # | Read | File | Test |
|---|---|---|---|
| X7a | Member counts and active owners for a page of companies (`company_user` where `company_id in (:page)`, grouped) | `api/app/Domain/Tenancy/Services/AdminCompanies.php` | `AdminCompaniesTest` |
| X7b | A user's memberships with company name and status (`company_user` where `user_id = :user`) | same file | `AdminUsersTest` |
| X7c | The last-owner check when disabling: for each company the user owns, the company row `FOR UPDATE` and a count of other active owners | `api/app/Domain/Tenancy/Actions/OwnerGuard.php` (exists) | `AdminUsersTest`, `OwnerLockTest` |
| X7d | Usage per company and model for a month (`company_usage_events`, grouped; no `user_id`, no `conversation_id`) | `api/app/Domain/Sicala/Services/PlatformUsage.php` | `PlatformUsageTest` |
| X7e | One company's totals (X7a and X7d for one id) | the two files above | `AdminCompaniesTest` |
| S6 (setter) | An admin action enters a company to write that company's activity row (suspend, reactivate, create) | `api/app/Domain/Tenancy/Actions/{SuspendCompany,ReactivateCompany,CreateCompany}.php` | `AdminCompaniesTest`, `TenancyArchTest` |

**"About, not into" (D3).** `AdminArchTest` fails if any file under `app/Domain/Admin`, or any X7
file, names:
- a conversation, message, tool run, file, profile, invitation, API key or notification model;
- `CompanyActivity`;
- `CompanySettings`, except the company name, which comes from `companies`.

A route test walks every `/admin` response and finds none of those fields: no `token`, no
`content`, no `email` of a non-owner member.

**Endpoints:**

| Route | What |
|---|---|
| `GET /admin/second-factor` | `enrolled`, `enrolmentOpen`, `verifiedUntil`, `lockedUntil` |
| `POST /admin/second-factor/{enrol,confirm,verify}` | Above |
| `GET /admin/companies?query=&cursor=&limit=` | Name, slug, status, created, owners (name, email), active member count |
| `POST /admin/companies` `{name, ownerEmail}` | Create with its first owner (P11); step-up |
| `GET /admin/companies/{id}` | The same, plus this month's usage by model and the company's flag overrides |
| `POST /admin/companies/{id}/suspend`, `/reactivate` | Step-up. Records `company.suspended` / `company.reactivated` in company and platform activity; notifies the owners (P9) |
| `GET /admin/users?query=&cursor=&limit=` | Name, email, status, platform role, number of companies |
| `GET /admin/users/{id}` | The same, plus memberships, owned companies first |
| `POST /admin/users/{id}/disable`, `/enable` | Step-up. Disable refuses yourself, the last platform admin, and the last active owner of any company (`409 last_owner`, with those companies) (TD-021, P10). `user:disable` uses the same action |
| `GET /admin/usage?month=` | Per company and model: calls, tokens, cost; totals |
| `GET /admin/flags` | Each registered flag: scope, default, global value, company overrides |
| `PUT /admin/flags/{flag}` `{value, companyId?}` | Step-up; returns the value read back; records `flag.changed` (as `feature:set`) |
| `GET /admin/activity?cursor=` | `platform_activity`, newest first, names resolved when read |

### Account security (D6)

- **On the token row** (structure only):
  - `device_label?`: browser family + system family, parsed from the User-Agent at sign-in by a
    small parser of our own. At most 64 characters; never the raw string.
  - `country_code?`: from `CloudFront-Viewer-Country` only when the request comes through
    trusted proxies (TD-010). Empty locally (P8).
  - No IP address.
- **`GET /me/devices`:** this person's tokens:
  - `id`, `deviceLabel`, `countryCode`;
  - `signedInAt` (`created_at`), `lastUsedAt`, `expiresAt`;
  - `current` (true for the token making the request).
- **`DELETE /me/devices/{id}`:** signs that device out (`404` for anyone else's token). Records
  `auth.device_signed_out` (account; `scope: one`).
- **`POST /me/devices/sign-out-others`:** revokes every token but the current one. Records
  `auth.device_signed_out` (`scope: others`, `count`).
- **Sign-in history "where" (TD-032):**
  - `auth.signed_in` gains the property `token_id` (an id, allowed by the P1-05 property rule);
  - the history shows that token's device and country while it exists, and "Signed out" after;
  - nothing personal goes into the append-only table.
- **`POST /company/leave`:** a company route. Leaves the current company:
  - any role may leave;
  - the last active owner is refused (`409 last_owner`), through `OwnerGuard`'s lock;
  - it records `member.left` and notifies the owners (`member_left`, in-app).

  It is on the account Settings page, under "Your companies", one button per company (P18).

### Web

- **Admin area** `/admin` (its own sidebar section, shown only when `me.platformRole = admin`):
  - Companies, Company, Users, User, Usage, Flags and Activity pages;
  - the second-factor page (enrol: QR and key, confirm, the recovery codes once; verify);
  - a step-up dialog that asks for a code on `second_factor_stale` and retries the action.
- **Settings → Security:**
  - the devices list ("This device" marked), with "Sign out" on each and "Sign out everywhere
    else";
  - "Your companies", with Leave.
- **Sign-in history:** device and country columns.
- **"Powered by Prodmee"** under the company in the sidebar, if P14 = A.
- **The Sícala panel non-modal**, if P13 = B.

### Data and personal data (D10)

- **Migrations** (structure only; none writes a row):
  - `create_user_second_factors_table`;
  - `create_user_recovery_codes_table`;
  - `add_device_and_second_factor_to_personal_access_tokens`.
- **`pii-map.md` rows:**
  - `user_second_factors.secret_encrypted`: secret, encrypted; deleted with the account or a
    reset;
  - `user_recovery_codes.code_hmac`;
  - `personal_access_tokens.device_label` and `country_code`: kept for the token's life.
- **New activity events:**
  - `company.suspended`, `company.reactivated`;
  - `auth.enabled`;
  - `auth.device_signed_out`;
  - `member.left`;
  - `second_factor.enrolled`, `second_factor.failed`, `second_factor.locked`,
    `second_factor.reset`.

  `auth.disabled`, `auth.enabled` and `company.created` also go to platform activity when an admin
  does them.
- **New notification types:**
  - `company_suspended` (in-app and email);
  - `company_reactivated` (in-app and email);
  - `member_left` (in-app).

## Sub-steps (each green on its own)

| # | What | Done when |
|---|---|---|
| S1 | Second factor, back end: tables, `Totp`, the four routes, both middleware, step-up, lockout and replay in SQL, `user:second-factor`, `user:create --platform-admin` opening enrolment, activity | `TotpTest`, `SecondFactorTest`, `AdminAccessTest` (gate part) |
| S2 | Console API: the X7a–e and S6 rows in `tenancy.md` **first**; companies, users, usage, flags, activity; `CreateCompany` extracted from the command; suspend and reactivate with notifications; disable and enable with the last-owner rule (TD-021, also `user:disable`) | `AdminCompaniesTest`, `AdminUsersTest`, `PlatformUsageTest`, `AdminFlagsTest`, `AdminActivityTest`, `AdminArchTest`, `AdminAccessTest`, `TenancyArchTest` |
| S3 | Account security API: device label and country at sign-in; devices routes; `token_id` on sign-in; leave company (TD-015, TD-022, TD-032) | `DevicesTest`, `CompanyActivityTest` (its sign-in history cases, extended), `LeaveCompanyTest` |
| S4 | Web admin area: second-factor page, step-up dialog, the six pages; EN/ES | Specs for each page and the dialog |
| S5 | Web account: Security page, Your companies with Leave, sign-in "where"; "Powered by" (P14); the Sícala panel per P13 | Specs |
| S6 | e2e: admin enrols (the test computes the TOTP from the key shown), creates a company, suspends it (its member's next page is refused), switches a flag (read back), reactivates; a person with two sessions signs the other out (its next request is refused). Screenshots, desktop and phone, EN and ES | `admin.spec.ts`, `security.spec.ts`, 3× green, `e2e:dev` |
| S7 | Docs: 00 §6–8, 03, 04, 05, 07, `tenancy.md`, `pii-map.md`, `feature-flags.md`, `CLAUDE.md` §7, tech debt; review, break-reverts, gate board | — |

## Tests (D9)

- **`AdminAccessTest`**, every `/admin` route:
  - a company owner, a company admin, a member, an external and a signed-in user with no company
    each get `404`;
  - a platform admin without the second factor gets `403 second_factor_required` (except the four
    second-factor routes);
  - a disabled platform admin gets `401`;
  - a demoted one gets `404` with a token that had passed the second factor.

  "Eligible in every way but one" for each.
- **`SecondFactorTest`:**
  - enrolment only in a window;
  - the secret returned once and never after confirmation;
  - recovery codes returned once and each usable once;
  - verification binds to the token that verified (another token of the same admin is still
    refused);
  - the 12-hour lifetime and the 15-minute step-up (time travel);
  - five wrong codes lock for 15 minutes, with the counter changed under the code;
  - a replayed code is refused;
  - the reset command, `--dry-run` writing nothing;
  - no secret, code or recovery code in logs or activity.
- **`TotpTest`:** the RFC 6238 vectors (SHA-1), the drift window, base32.
- **`AdminCompaniesTest`:**
  - list, search and counts;
  - create (an existing and a new owner, P11);
  - suspend: a member's next company request is `403 company_access_denied`, the owners are
    notified, and both activity rows are written;
  - reactivate;
  - no content in any response.
- **`AdminUsersTest`:**
  - list and search;
  - disable revokes tokens;
  - disable refuses yourself, the last platform admin and the last owner (listing the companies);
  - enable.
- **`PlatformUsageTest`:** totals per company and model match the usage rows; a month filter; no
  user or conversation ids.
- **`AdminFlagsTest`:** global and per-company switches read back; an unregistered flag is `404`;
  activity.
- **`AdminActivityTest`.**
- **`AdminArchTest`:** about, not into.
- **`DevicesTest`:**
  - the person's own tokens only;
  - label and country (with and without the trusted header);
  - signing out one device, and another person's token is `404`;
  - signing out every other device keeps the current one.
- **`CompanyActivityTest`** (sign-in history): where, while the token exists.
- **`LeaveCompanyTest`:**
  - a member, an admin and an external leave;
  - the last owner is refused, under the lock with a second connection;
  - the owners are notified.
- **`PersonalDataMapTest`** (existing) covers the new columns.

**Break-reverts:**

| # | Claim | Mutation |
|---|---|---|
| BR1 | The admin area needs the second factor | `RequireSecondFactor` removed |
| BR2 | Verification binds to one token | The check reads the user, not the token |
| BR3 | The 12-hour lifetime | No lifetime |
| BR4 | Step-up for sensitive actions | Step-up removed from suspend |
| BR5 | Lockout in SQL | The `locked_until` condition dropped |
| BR6 | No replay | The `last_step` condition dropped |
| BR7 | Enrolment only in a window | The window check removed |
| BR8 | The secret is never returned after enrolment | The status route returns it |
| BR9 | The area is invisible (`404`) | `RequirePlatformAdmin` answers `403` |
| BR10 | X7 allowlist | A count query moved into a controller (not listed) |
| BR11 | About, not into | The company detail adds the latest conversation title |
| BR12 | The last-owner rule on disable (TD-021) | The guard skipped |
| BR13 | Suspension cuts access at once | The middleware's status check removed (the existing gate, re-proven here) |
| BR14 | Another person's device cannot be signed out | The `user_id` condition dropped |
| BR15 | Leaving refuses the last owner | The guard skipped |
| BR16 | No IP stored | An `ip` column written (`PersonalDataMapTest`) |
| BR17 | EN/ES parity | — |

## Translation keys (EN and ES)

- `admin.*`: nav, companies, company, users, user, usage, flags, activity, the confirm texts, and
  the errors `last_owner`, `cannot_disable_self`, `last_platform_admin`.
- `secondFactor.*`: enrol, scan, key, confirm, recovery codes, verify, step-up, locked, enrolment
  closed; errors `second_factor_required`, `second_factor_stale`, `second_factor_invalid`,
  `second_factor_locked`, `enrolment_closed`.
- `security.*`: devices, this device, sign out, sign out everywhere else, unknown place, your
  companies, leave, the leave confirmation.
- `activity.events.*` for the new events; `notifications.types.*` for `company_suspended`,
  `company_reactivated`, `member_left`.
- `shell.poweredBy` (if P14 = A).

## Plan questions

**P1 — Where "passed the second factor" lives.**
- A) **A timestamp on the token row of the device that passed it.** (Recommended.)
- B) A second, short-lived admin token in the browser.
- C) A server session cookie for the admin area.

**P2 — How long a pass lasts.**
- A) **12 hours** (a working day), then a new code. (Recommended.)
- B) 8 hours.
- C) The token's life (30 days).

**P3 — Step-up for sensitive actions.**
- A) **Suspend, reactivate, disable, enable, a flag switch and create company need a code entered
  in the last 15 minutes.** (Recommended.)
- B) No step-up.

**P4 — TOTP implementation.**
- A) **Our own RFC 6238 code (about 40 lines), tested with the RFC's vectors; no package.**
  (Recommended.)
- B) `pragmarx/google2fa`.

**P5 — The enrolment QR code.**
- A) **The npm package `qrcode`, which draws the QR in the browser from the `otpauth://` URI; the
  key is also shown as text.** (Recommended.)
- B) `bacon/bacon-qr-code` (PHP), returning an SVG.
- C) No QR; the key is typed into the app by hand.

**P6 — Who can start enrolment.**
- A) **Only while an operator has opened a 24-hour window** (`user:create --platform-admin`
  opens one; `user:second-factor --open` for an existing admin). A stolen sign-in code cannot
  enrol a new authenticator. (Recommended.)
- B) Any platform admin, any time, on first visit.

**P7 — A lost authenticator.**
- A) **Ten recovery codes, then an operator reset by command** (recorded; tokens revoked; a new
  window). (Recommended.)
- B) Also a reset by another platform admin in the console.

**P8 — "Where" for a device.**
- A) **Browser and system, and the country from the load balancer's header only; no IP address.
  Locally the country shows "Unknown".** (Recommended.)
- B) Also a truncated IP address (works locally; personal data we would rather not keep).
- C) A GeoIP database (a new service with a licence).

**P9 — Telling the owners of a suspended company.** They cannot open the company's activity while
it is suspended.
- A) **A notification to each owner (in-app and email), on suspension and on reactivation.**
  (Recommended.)
- B) Activity rows only.

**P10 — Disabling an account.**
- A) **Refused for yourself, for the last platform admin, and for the last active owner of any
  company (those companies are listed first, so the admin can ask for another owner first).**
  (Recommended.)
- B) Allowed for a last owner, leaving the company without an owner.

**P11 — Creating a company in the console when the owner has no account.**
- A) **Create the account as invited and mail the owner that their company is ready; they sign in
  by code** (the mail is gated by `mail.outbound`). (Recommended: this is the daily case the
  console replaces `company:create` for.)
- B) Refuse; the owner's account must exist first, as with the command.

**P12 — "Viewing as" (for Pedram).** The prototype's switcher stands in for login; a real "view as"
would let Prodmee staff see inside a customer's company.
- A) **Never build it; support works from what the console shows and from the customer's own
  screen.** (Recommended.)
- B) Later, as consented impersonation (the company owner grants it for a time), fully recorded.

**P13 — TD-044, the Sícala panel (for Pedram).** Screenshots:
- `P1-07-screenshots/td044-prototype-beside-page.png` (the prototype);
- `P1-07-screenshots/td044-built-modal.png` (built).

They look almost the same; the difference is what happens behind the panel.
- A) Keep it modal: while the panel is open, the page behind cannot be clicked or scrolled; Escape
  closes it.
- B) **Beside the page, as in the prototype: the page stays usable while Sícala is open (read a
  page while asking about it); on phones it stays full screen.** (Recommended.)

**P14 — "Powered by Prodmee".**
- A) **Build it now: a small line under the company in the sidebar, as in the prototype
  (1534–1538).** (Recommended: a phase 1 commitment.)
- B) Record a tech-debt row and do it with share pages in phase 2.

**P15 — Sícala's navigation tool** (PHASES: "first tools are profile and navigation only").
- A) Build `open_page` now: Sícala offers a link to a page it names (home, team, activity, profile,
  settings, Sícala settings); a read tool with no data.
- B) **Move it to phase 2 with a tech-debt row**, where there are projects to navigate to.
  (Recommended: with only six pages, a link adds little; phase 2's project navigation is the real
  need.)

**P16 — Phase 1 items moved without a record.**
- A) **Add tech-debt rows now:**
  - Sícala attachments (phase 2, with TD-028);
  - per-door prompts (the Content door, phase 4);
  - file `visibility` (the first document collection, phase 2).

  (Recommended.)

**P17 — TD-006, whose trigger passed.**
- A) **Run `npm audit` in this chunk and record the result in the row, closing it or setting a new
  trigger.** (Recommended.)

**P18 — Where to leave a company.**
- A) **Settings → Security → "Your companies": every company you belong to, your role, and
  Leave.** Every role can reach it, externals included. (Recommended.)
- B) A button on the Team page (externals cannot open it).

## For clearance

- **Packages:**
  - none for PHP if P4 = A (`pragmarx/google2fa` if B);
  - **`qrcode`** (npm, web, runtime) if P5 = A; `bacon/bacon-qr-code` (Composer) if B.
- **Environment variables:** none. The country uses the load balancer's header once it exists.
- **Image:** no change. **CI:** no change (the e2e computes TOTP with Node's `crypto`).
- **Commands:**
  - `user:second-factor --email= --open|--reset [--dry-run]` (new);
  - `user:create --platform-admin` opens enrolment;
  - `user:disable` gains the last-owner check (TD-021).
- **Flags:** none new.
- **Notification types:** `company_suspended`, `company_reactivated`, `member_left`.
- **Tech debt:**
  - closed: TD-015, TD-021, TD-022, TD-032, TD-038, TD-044 (per P13);
  - reviewed: TD-006;
  - new rows per P15 and P16.
- **Migrations:** the three above, structure only.

deploy-log entry: none (no environment yet). At the Staging chunk: trusted proxies (TD-010) for the
device country; the first platform admin created there with `user:create --platform-admin`, then
enrolled within the window.

## Rulings

Cleared to build, 2026-11-14 (Claude; Pedram's decisions marked).

- P1 = A (a timestamp on the token row), P2 = A (12 hours), P3 = A (15-minute step-up), P4 = A
  (our own RFC 6238), P5 = A (npm `qrcode`, cleared), P6 = A, P7 = A, P8 = A, P9 = A, P10 = A,
  P11 = A, P15 = B, P16 = A, P17 = A, P18 = A.
- P12 = A: "Viewing as" is never built (Pedram).
- P13 = B: the Sícala panel sits beside the page as in the prototype; the page stays usable; full
  screen on phones (Pedram). Closes TD-044.
- P14 = A: "Powered by Prodmee" now (Pedram).
- Cleared: the command `user:second-factor`, the three notification types, the three
  structure-only migrations.

**Conditions:**
- **C1.** TOTP is our own code, so prove it:
  - the RFC 6238 test vectors (SHA-1) pass;
  - at most one time step of tolerance each side;
  - constant-time comparison;
  - an accepted code cannot be accepted again (replay);
  - the attempt limit and the lockout are each one SQL statement, and the tests change the row
    under the code (P1-01 F1);
  - the secret is encrypted at rest and never returned after enrolment;
  - recovery codes are stored hashed and are single use.

  Break-reverts for replay, the lockout and the tolerance.
- **C2.** Suspension's honest limits become tech-debt rows: a Sícala turn already streaming
  finishes; a suspended company's queued jobs still run. Trigger: the Staging chunk or the first
  real suspension.
- **C3.** Phase 1 exit, in the review: a table of the three exit criteria in PHASES.md, each with
  the test names and break-reverts that prove it, and the closing audit's final state (built, moved
  with its row, or not built).
- **C4.** P13 touches the Sícala panel:
  - the overlay checks (`expectOverlay`) are updated for a non-blocking panel;
  - focus and Escape behaviour are stated and tested;
  - Pedram runs the live-ai group once before clearance (the standing rule).
- **C5.** These rulings, appended here.
