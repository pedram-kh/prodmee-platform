# P1-07 Admin screens, platform-admin second factor, account security — review

Status: Cleared — walk passed; landed, closes phase 1 (2026-11-15; walk fixes F1–F8 in `6deb61a`, `P1-07-walk.md`) · 2026-11-14 · Author: Claude Code · Branch `chunk/p1-07-admin` · Not
pushed · Closes phase 1

## What we built and why

Prodmee's own staff now have an Admin area, open only to platform admins and only after a code
from an authenticator app on that device. In it they can:
- find and create companies, and suspend or reactivate one;
- find accounts, and disable or enable one;
- see what Sícala costs per company and model;
- switch feature flags;
- read the platform's activity.

The console reads **about** a company, never **into** it. Everyone else gets a Security page:
where they are signed in, signing any device out, and leaving a company. The sidebar now shows
"Powered by Prodmee" under the company. On desktop the Sícala panel sits beside the page, which
stays usable.

### Prototype coverage (as built)

Lines are in `docs/reference/prodmee-slate-content-crew-ep_vJul23l.html` (vJul23).

| Feature or screen | Coverage | As built |
|---|---|---|
| Admin console, a separate area | Partly | The prototype's Settings is platform-admin-only (1530, 1632). Built: an "Admin" sidebar item for platform admins only; tabs for Companies, Users, Usage, Flags and Activity; behind a second factor; `404` for everyone else |
| Companies: list, create | Partly | Settings → Companies (4218–4255): list with counts, add. Built: search, owners and member count, create with the first owner by email (a new owner gets an invited account and the "added to a company" email). No rename, logo or delete here: owners do that |
| Companies: suspend, reactivate | Not in the prototype | Members are refused at their next request; owners are told by notification and email; recorded in the company and on the platform |
| Users: list, disable, enable | Partly | Settings → Users (4113–4169, 4303–4309). Built: search, companies owned first, disable (signed out everywhere at once) and enable; refused for yourself, the last platform admin and the last owner of a company. No role, company or delete controls |
| Usage by company and model | Partly | Settings → Usage (4196–4216) is platform-wide only. Built: per company and model for a month, with Prodmee's own cost told apart |
| Feature flags | Not in the prototype | Every registered flag; global ones switched on Admin → Flags, company ones on the company's page; read back every time |
| Platform activity | Not in the prototype | Who created, suspended, reactivated, disabled, enabled, switched a flag or reset a second factor |
| Second factor | Not in the prototype | An authenticator app (TOTP), recovery codes, step-up after 15 minutes |
| Signed-in devices | Not in the prototype | Settings → Security: browser and system, country (behind the load balancer), signed in, last used; sign out one or every other |
| Leave a company | Not in the prototype | Settings → Security → Your companies, every role, except the last owner |
| "Powered by Prodmee" | In the prototype | 1534–1538, `.pwr` 173: the company's logo or name in the sidebar head with "Powered by" and the Prodmee mark (P14 = A) |
| "Viewing as" | Not built (decision) | 1556–1579 switches the signed-in user. Never built (P12 = A, Pedram) |
| Sícala panel beside the page | In the prototype | 1314–1331: beside the page, which stays usable (P13 = B, Pedram); full screen on phones |

## What shipped

| Sub-step | Commit | What |
|---|---|---|
| Inventory and plan | `0d944a5` | `P1-07-inventory.md`, `P1-07-plan.md`, the TD-044 screenshots |
| S1 | `4cd7460` | The second factor (our own RFC 6238), its tables and token column, enrolment by operator, the admin gate, platform activity; rulings appended (C5) |
| S2 | `10ca89d` | The console API; tenancy.md X7a–X7e and S6 written first |
| S3 | `7206b31` | Devices, sign-in "where", leaving a company |
| S4 | `537d511` | The web admin area, setup, the code prompt, step-up |
| S5 | `fc92d9f` | Security page, "Powered by Prodmee", the Sícala panel beside the page |
| S6 | `6b10035` | e2e for the console and account security |
| Docs | (this commit) | Review, break-reverts, gate board, screenshots, docs, tech debt |

**Changes for clearance, all cleared in the rulings:**
- the npm package `qrcode` 1.5.4 (runtime) and `@types/qrcode` 1.5.6 (dev);
- the command `user:second-factor --email= --open|--reset [--dry-run]`;
- `user:create --platform-admin` now opens enrolment;
- `user:disable` refuses a company's last owner;
- notification types `company_suspended`, `company_reactivated`, `member_left`;
- three structure-only migrations: `create_user_second_factors_table`,
  `create_user_recovery_codes_table`, `add_device_and_second_factor_to_personal_access_tokens`.

No environment variable, no image change, no CI change, no new flag, no PHP package.

**Routes:**
- 4 second-factor routes and 13 console routes under `/admin`;
- 3 device routes;
- `POST /company/leave` (company operations: 31).

## Rulings and conditions, and how each was met

- **P1, P2, P3:**
  - the pass is on the token (`second_factor_at`);
  - it lasts 12 hours;
  - six actions need a pass from the last 15 minutes (`second.factor:fresh`).

  `SecondFactorTest`, `AdminAccessTest`; break-reverts BR1–BR4.
- **P4, C1 (our own TOTP):**
  - `Totp` passes the RFC 6238 appendix B vectors (SHA-1, six of them);
  - one step of tolerance each side;
  - `hash_equals`, with every candidate compared.

  Replay, and the attempt limit with the lockout, are each one SQL statement bound to the
  application's clock, and the tests change the row under the code. The secret is encrypted and
  never returned after enrolment; recovery codes are HMACs and single use. Break-reverts C1a
  (lockout), C1b (replay), C1c (tolerance), BR8 (secret).
- **P5:** `qrcode` draws the QR in the browser; the key is shown too.
- **P6, P7:**
  - enrolment only in an operator's 24-hour window (BR7);
  - recovery codes;
  - `user:second-factor --reset`.
- **P8:** device label and country only; no IP, no raw User-Agent (BR16).
- **P9, P10, P11:**
  - owners are notified of suspension and reactivation;
  - disabling refuses yourself, the last platform admin and a company's last owner (BR12);
  - a new owner gets an invited account.
- **P12:** "Viewing as" is never built.
- **P13 (C4):**
  - on desktop the panel is not modal, and the page narrows beside it;
  - a click on the page keeps it open;
  - Escape and ✕ close it;
  - focus goes to the input on opening and back to the orb on closing.

  `SicalaPanel.spec` and two break-reverts (BR19 and the click-keeps-open one in S5); e2e
  `expectBeside` on desktop and `expectOverlay` on phones. **Pedram runs the live-ai group once
  before clearance (C4).**
- **P14:** "Powered by Prodmee" is in the sidebar head.
- **P15, P16:** TD-047 to TD-050.
- **P17:** TD-006 reviewed (below).
- **P18:** Leave is on Settings → Security.
- **C2:** TD-045 (a streaming turn finishes) and TD-046 (queued jobs run).
- **C3:** the table below.
- **C5:** the rulings are appended to the plan.

## Phase 1 exit (C3) — final

**Final, 2026-11-15:** phase 1 is closed. The table and the audit below are the state at P1-07's
landing. The walk passed and CI was green at `858ff2b` ([run 43654302667](https://github.com/pedram-kh/prodmee-platform/actions/runs/43654302667)), all five jobs
(api, web, contract, image, e2e).


| Exit criterion (PHASES.md) | Proven by | Break-reverts |
|---|---|---|
| Two companies cannot see each other's data | `IsolationTest`, `TenancyArchTest`, `SetCurrentCompanyTest`, `WritePathsTest`, `CompanyFilesTest` (another company's file 404), `ConversationsTest` (another company's conversation 404), `AdminArchTest` (the console reads about, never into) | P1-02 (`P1-02-break-reverts.md`: scope, setters, write paths), P1-04 (company files), P1-06 BR4–BR5 (conversations fail closed), P1-07 BR10–BR11 |
| A user in two companies switches between them | `CompanyTest` (`/me/companies`, X10), `AppShell.spec` ("choosing a company…"), e2e `switch-company.spec.ts` (desktop and phone) | P1-02 (`P1-02-break-reverts.md`) |
| Sícala streams a reply and runs a confirmed tool | `StreamTest`, `ConversationsTest` (confirm runs the stored arguments), `MessagesApiContractTest`, e2e `sicala.spec.ts` (confirmed: the invitation exists), `LiveAiTest` (real calls; Pedram's P1-06 run: 4 passed) | P1-06 BR1, BR2, C1a–C1b, W1a–W2a |

### The phase 1 closing audit, final state

| Commitment | State |
|---|---|
| Accounts, codes, tokens; profiles; companies, roles, invitations, switcher; company settings and logo; fail-closed scoping | Built (P1-01, P1-02, P1-04) |
| Branding "Powered by Prodmee" | **Built, P1-07** |
| Files: upload and download, collections | Built (P1-04) |
| Files: `visibility` | Moved: TD-050 (phase 2) |
| Notifications, activity, flags, Horizon, scheduler | Built (P1-05); console flags P1-07 |
| Usage and cost per model and company; caps | Built (P1-06); platform view P1-07 (TD-038 closed) |
| Sícala: conversations, streaming, registry, confirmation, model per company | Built (P1-06) |
| Sícala: per-door prompts | Moved: TD-049 (the Content door, phase 4) |
| Sícala: attachments | Moved: TD-048 (phase 2) |
| Sícala: navigation tool | Moved: TD-047 (phase 2; P15 = B) |
| App shell, design system, EN and ES | Built (P1-03) |
| Company admin: members, invitations, roles, API key, model, usage | Built (P1-02, P1-06) |
| Platform admin: companies, users (X7) | **Built, P1-07** |
| Platform admin second factor | **Built, P1-07** |
| Token revocation (TD-015), sign-in "where" (TD-032), leaving (TD-022), last-owner on disable (TD-021) | **Built, P1-07 (closed)** |
| Export and erasure | Not phase 1 (PHASES phase 8); TD-042 |
| Row-level security | The Staging chunk; TD-019 |

**Open tech debt, triggers checked:**
- No row's trigger has passed. TD-006's had, and is reviewed:
  - `npm audit` shows 15 moderate advisories, all dev tooling; runtime has 0;
  - the ESLint stack has non-breaking fixes, not applied (a dependency change needs clearance);
  - its new trigger is a cleared dependency update or a high advisory.
- TD-031 waits for the next change to `MembersPage` (not changed in P1-07).
- TD-035 has not recurred.

## Gate board (final, verbatim)

`P1-07-gate-board.txt` holds the full output, verbatim. It was re-run for the walk fixes on
`382c335` plus the staged walk-fix tree, with full logs in `.gate-board/2026-11-14T23-13-30Z`.
All 19 gates exit 0:
- `composer test`: 588 tests (3465 assertions);
- Larastan: no errors;
- Pint;
- `composer audit`;
- web: 151 tests in 43 files;
- `npm audit --omit=dev`: 0 vulnerabilities;
- `i18n:check`;
- the contract check;
- `e2e`: 19 passed and 1 skipped; `e2e:dev`: 19 passed and 1 skipped (1.1 min each);
- both smoke tests;
- actionlint.

The live group is excluded, and runs with Pedram's key (C4).

## Tests added

- **API:**
  - `TotpTest` (16);
  - `SecondFactorTest` (14);
  - `AdminAccessTest` (9, walking every `/admin` route);
  - `AdminCompaniesTest` (6), `AdminUsersTest` (6), `PlatformUsageTest`, `AdminFlagsTest` (3),
    `AdminActivityTest`, `AdminArchTest` (3);
  - `DevicesTest` (12), `LeaveCompanyTest` (5), an `OwnerLockTest` case (leaving waits for the
    company lock);
  - `EventsTest` updated (the sign-in's token id).
- **Web:**
  - `admin.spec` (7), `SecurityPage.spec` (3);
  - `SicalaPanel.spec` (beside the page), `AppShell.spec` (the Admin item);
  - `http.spec` (an explicit `X-Company`).
- **e2e:** `admin.spec.ts` (desktop), `security.spec.ts` (desktop and phone), and `sicala.spec.ts`
  updated.

## Break-reverts

All 21 fail as expected (`P1-07-break-reverts.md`): BR1–BR4, C1a–C1c, BR7–BR20. None survived a
first run here. During S5 the non-modal panel was also broken two ways by hand (modal again; a
page click closing it), and both failed `SicalaPanel.spec`.

## End to end and screenshots

- `npm run e2e` ×3 (58.8 s, 60.0 s, 60.0 s) and `e2e:dev` (1.1 min): **19 passed, 1 skipped**
  (`admin.spec` on phone, by design), with full output kept. Plus the two screenshot runs and the
  gate board's runs.
- Screenshots in `P1-07-screenshots/`:
  - `desktop-{en,es}-29-admin-enrol`, `30-admin-companies`, `31-admin-company`;
  - `{desktop,phone}-{en,es}-32-security`;
  - `{desktop,phone}-{en,es}-24-sicala-empty` (the panel beside the page on desktop, with
    "Powered by" in the head; full screen on phone);
  - the TD-044 pair from the plan;
  - added at the walk fixes (regenerated with all the above on 2026-11-15): `desktop-{en,es}-33-admin-flags`
    (every company with its switch), `34-admin-user` ("Last owner", "Membership", the Users tab),
    `{desktop,phone}-{en,es}-35-sidebar-powered` (F1) and `28-sicala-settings` (the switch).

## Found while building (and fixed)

1. **`$middleware->alias()` replaces the alias list.** A second call for the admin aliases removed
   `company`, and 158 tests failed. One call now names them all, with a comment.
2. **Two clocks.** The lockout SQL used Postgres's `now()`, which a test's time travel cannot
   move, so the lock seemed never to expire. The statements now bind the application's clock: one
   clock for the code and the database.
3. **The client always overwrote `X-Company`.** Leaving a company other than the active one needs
   its own header; a request may now name it, and then a 403 does not clear the active company.
4. **A 201 that Scramble documented as 200**, and a JR001 warning for a resource wrapping an array.
   Fixed with a resource and `setStatusCode(201)`, and a view class, as in P1-06.
5. **e2e: the code limit was already full.** The suite already asked for P1-01's six codes a minute
   from one IP, so two more admin sign-ins drew a 429 (the run was investigated, not retried). The
   admin spec clears the e2e cache first, as the seed does. The limit itself is unchanged.
6. **axe: "Powered by" at 80% opacity failed colour contrast.** It now uses the secondary text
   colour at full opacity.
7. **"The last platform admin" cannot happen through the console.** The acting admin is always
   another active admin. The rule stays as defence in depth and is tested at the service.

## Walk fixes (Pedram's walk at `382c335`, F1–F8)

The findings, the cause of F2, and why the e2e did not catch it are in `P1-07-walk.md`. In short:

| # | Fix | Proof |
|---|---|---|
| F1 | "Powered by Prodmee" moved to the sidebar footer, at the left, directly above "System status". The sidebar and the phone drawer are one component | `AppShell.spec` (footer order); `security.spec` e2e (position, desktop and phone); WF1 |
| F2 | **Defect.** The web Sícala store drops a status answer (and a conversation list or conversation) for a scope no longer chosen. A late personal answer showed the orb in a company where Sícala was off | `sicalaStore.spec`; `AdminFlagsTest` (the status shows a console switch at once); `admin.spec` e2e (the owner reloads; a second browser with no company stored and the personal answer held back); WF2, WF2e |
| F3 | `PmTable` takes `empty` and shows it only with no rows. The `#empty` slot, which always rendered, is removed. Six tables pass a message: company usage, platform usage, a user's companies, Security → your companies, and the Companies and Users lists (new, EN/ES) | `PmTable.spec`; `admin.spec` e2e (no empty message on the owner's page); WF3 |
| F4 | The API returns `lastOwner` for each membership, with the X7c rule read without a lock (tenancy.md v1.7, X7b updated before the code). The page marks those companies "Last owner", and the refusal points to them below (EN/ES) | `AdminUsersTest` (alone, shared, other owner disabled, member); `admin.spec` (web); e2e; WF4 |
| F5 | The column reads "Membership" / "Membresía". A disabled account shows that memberships are kept and resume when it is enabled, which the API test now asserts | `AdminUsersTest`, `admin.spec`; WF5 |
| F6 | The admin tabs mark the section by the page's path (`aria-current="page"`). The routes are flat, so the router's active class missed the detail pages | `admin.spec`; e2e (Companies on a company page, Users on a user page); WF6 |
| F7 | `PmSwitch`: a native button with `role="switch"` and `aria-checked`, named by its `<label>`, with the global focus ring and "On"/"Off" in EN/ES. Used for the global flag, each company on the Flags tab (every company is listed, values bulk-loaded; TD-051), the company page, and Settings → Sícala. The console's switches still ask for a fresh code | `PmSwitch.spec` (axe, label, keyboard semantics, ES); `AdminFlagsTest` (Flags tab equals the company page); e2e (switched on from the Flags tab, the company page shows it, the owner's orb returns); WF7, WF7s |
| F8 | Answered in the walk file: the second factor guards the admin area, not the account (D5). No change | — |

**Prototype coverage of the walk fixes:**

| Feature | Coverage |
|---|---|
| The switch | **Partly.** The prototype's `.dl-toggle .sw` (vJul23 lines 789–796): a pill track, a round thumb, red when on. Same shape and colour when on. **Differs:** off, the track is outlined in `--text3` with a `--text3` thumb, not the prototype's `--border2` fill, which is under 3:1 against the card. "On"/"Off" is written beside it. |
| "Powered by" at the bottom | **Partly.** The prototype's `.pwr` (line 173) style is kept. Its place is Pedram's decision (F1), not the prototype's head. |
| Every company on the Flags tab, "Last owner", the "Membership" note | **Not in the prototype.** The admin console is not in it (P1-07 plan). |

**Not changed:** the notification preferences (Settings → Notifications) are a grid of per-type
email and in-app checkboxes, not a single on/off setting. They stay checkboxes unless Pedram wants
switches there too.

## Deviations and honest limits

1. **The admin e2e runs on desktop only** (two admin sign-ins within the code limit). The phone
   Security page is covered.
2. **Leaving a company is exercised in e2e only as the refused last owner.** The API and web specs
   cover a successful leave.
3. **The step-up prompt is covered by web specs, not e2e** (a fresh code is always under 15 minutes
   old in one run).
4. **The country is empty locally.** It comes from the load balancer's header (TD-010), so every
   device shows "Unknown" until staging.
5. **The admin area uses its own tabs**, not nested sidebar sections.
6. **The generated client folds the disable route's 409 errors into its 200 type.** The web narrows
   on `data`.
7. **No way to make an existing account a platform admin.** `user:create --platform-admin` creates
   a new one. Locally, use a Mailpit address.
8. **"Device signed out" is account activity**, not a row in sign-in history.
9. **Suspension's limits:** TD-045 (a streaming turn finishes), TD-046 (queued jobs run).

## Tech debt

- **Closed (moved to `tech-debt-closed.md` with notes):** TD-015, TD-021, TD-022, TD-032, TD-038,
  TD-044.
- **Opened:** TD-045 to TD-050; at the walk, TD-051 (the Flags tab lists every company, unpaged)
  and TD-052 (the console's first page is empty right after the code is accepted; deferred by
  Pedram to P2-01).
- **Reviewed:** TD-006.

## For Pedram's walk

Setup (Docker running), on this branch:

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform && git switch chunk/p1-07-admin
```

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && composer install && php artisan migrate
```

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/web && nvm use && npm ci
```

The three migrations only add tables and nullable columns. Then the three usual terminals:

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan serve --port=8010
```

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan horizon
```

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/web && npm run dev
```

**Opening enrolment.** Create a platform admin; this opens second-factor enrolment for 24 hours.
A local address is fine, since the code arrives in Mailpit (http://localhost:8030):

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan user:create --email=ops@prodmee.test --name="Ops Admin" --platform-admin
```

If the window closes before you enrol, or for an existing platform admin:

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan user:second-factor --email=ops@prodmee.test --open
```

**Authenticator apps that work:** any app that reads standard TOTP codes (SHA-1, 6 digits,
30 seconds):
- Google Authenticator;
- Microsoft Authenticator;
- Authy;
- 1Password;
- Bitwarden;
- 2FAS;
- Apple Passwords (iOS 18 and macOS 15) or the iOS/macOS built-in verification codes.

Scan the QR code, or type the key shown under it.

| # | Step | Expect |
|---|---|---|
| W1 | Sign in as `ops@prodmee.test` (code in Mailpit). "Admin" is in the sidebar; open it | The setup screen: a QR code and the key |
| W2 | Scan with your app; enter its code; Confirm | Ten recovery codes, shown once. "I have saved them": the Companies tab |
| W3 | Companies: search; create one with your own owner email, and one with a new Mailpit address | Both listed; Mailpit has "You were added to …"; the new owner can sign in by code |
| W4 | Open a company you own (as your usual account): usage by model, the Sícala flag off then on | A read-back message each time; with it off, the orb is gone for that company |
| W5 | Suspend that company. In your usual account, reload | "Choose another company"; you get a notification and an email; Reactivate brings it back |
| W6 | Users: open your usual account (the only owner of a company) and Disable | Refused: it is the last owner of a company above. Disable a member instead: they are signed out at once |
| W7 | Usage; Flags (`mail.outbound` off and on); Activity | Per company and model; read-back; your actions listed |
| W8 | Wait 15 minutes, then suspend or reactivate | The app asks for a code first, then does it |
| W9 | Sign out of Admin; sign in again on the same device | The admin area asks for a code (once per device per 12 hours); try a recovery code instead |
| W10 | Settings (user menu) → Security, in two browsers | Both devices listed, this one marked; country "Unknown" locally; "Sign out" the other: it is signed out at once |
| W11 | Your companies: Leave one where you are a member; try one where you are the only owner | Left (and its owners are told); the last owner is refused |
| W12 | Desktop: open Sícala and keep clicking around the page | The page sits beside the panel and stays usable; Escape closes it. Phone: full screen |
| W13 | The sidebar head with a company chosen | The company's logo or name, "Powered by" and the Prodmee mark |

Optional: five wrong codes lock the second factor for 15 minutes (`second_factor_locked`).
`user:second-factor --email=ops@prodmee.test --reset` removes it and signs that admin out
everywhere.

**Before clearance (C4):** run the live-ai group once with your key (the Sícala panel changed):

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && read -s "KEY?Anthropic key: " && echo && ANTHROPIC_API_KEY_LIVE=$KEY php vendor/bin/pest --group=live-ai; unset KEY
```

## CI

- `858ff2b` (`P1-07: walk and clearance`) on `chunk/p1-07-admin`: [run 43654302667](https://github.com/pedram-kh/prodmee-platform/actions/runs/43654302667), all five
  jobs green (api, web, contract, image, e2e).

## Deploy-log entry

deploy-log entry: none (no environment yet). At the Staging chunk:
- trusted proxies (TD-010), for the device country;
- the first platform admin, with `user:create --platform-admin`, enrolled within the 24-hour
  window;
- TD-045 and TD-046 reviewed before the first real suspension.
