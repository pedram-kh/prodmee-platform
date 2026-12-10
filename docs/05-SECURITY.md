# 05 — Security and privacy

Status: v3.1 · 2026-12-09 (LEGACY-01: the old platform's import, its handling and refusals; 500 MB documents checked from disk; Files takes Word, Excel and video) · v3.0 · 2026-12-08 (CH-012: the content marketplace behind `content.enabled`, one server-side gate, fails closed) · v2.9 · 2026-12-06 (P4: writer sign-up behind `signup.open`; the staging fixed code accepted at sign-up, its risk stated) · v2.8 · 2026-12-04 (staging's database password rotation, the incident and the plan) · v2.7 · 2026-12-01 (CH-010: personal events private; the calendar subscribe link, a public token-addressed read, its risk stated) · v2.6 · 2026-11-30 (CH-008: groups widen access only through rows owners and admins create, "on the project" defined once; CH-009: the production type never public, a partner cannot change it) · v2.5 · 2026-11-30 (CH-007: Sícala's costs hidden from companies on the server; the shown name; owners and admins seat themselves on the committee) · v2.4 · 2026-11-29 (docs catch-up: the fixed code's risk as ruled, Q9 = C: the staging address is not protected) · v2.3 · 2026-11-28 (Staging S-03, R8: a staging admin's enrolment may stay open with no expiry) · v2.2 · 2026-11-27 (Staging S-01, R6: the fixed code at the first step for platform admins too; the console's second factor unchanged) · v2.1 · 2026-11-27 (CH-005: the staging fixed sign-in code, a temporary exception, TD-079) · v2.0 · 2026-11-24 (re-read at the phase 2 close; the append-only bypass closes in the Staging phase) · v1.9 · 2026-11-20 (P2-06: poppler in the worker, its limits; Sícala's write tools) · v1.8 · 2026-11-19 (P2-05: video in parts, playback URLs, storage quota, media-src, bucket CORS) · v1.7 2026-11-18 (P2-04: public share pages, C3) · v1.6 2026-11-17 (P2-03 walk fixes: Office files read as text, formatted Sícala replies) · v1.5 2026-11-16 (P2-03: documents, link lifetimes, Sícala reading documents) · v1.4 2026-11-14 (P1-07: the second factor, the console, devices) · Owner: Claude (CTO)

## Authentication

- Passwordless email codes:
  - 6 digits, 10-minute expiry, single use, 5 attempts; a new request invalidates (deletes) older
    codes.
  - Stored as `HMAC-SHA256(APP_KEY, email|code)`, which binds the code to its email and resists
    brute force from a database leak.
  - Only existing, non-disabled accounts get a sign-in code. Self sign-up exists only behind the
    `signup.open` flag (P4, below).
- **Responses never reveal whether an email exists** (P1-01):
  - The code request runs no query and no hashing. It queues one job and returns the same `202`
    for every email; tests count the queries and compare bodies.
  - Every verify failure is the same `422 invalid_code`; the real reason is only logged.
  - Honest limit: verify timing (TD-017).
- Rate limits: code request 6/min per IP and 3/10 min per email; verify 10/min. Limiter keys hold an
  HMAC of the email, never the address or a plain hash. Per-IP limits need trusted proxies behind the
  load balancer (TD-010).
- Sanctum bearer tokens:
  - One per device, valid 30 days from sign-in (`expires_at`, plus a global 30-day cap).
  - Logout revokes the current token; disabling an account revokes all of them, and a disabled
    user's token is refused anyway.
  - Revocation from the profile arrives later (TD-015).
  - Token ids are UUIDv7, and a malformed token gets `401`, never a database error.
- **Web token storage:** `localStorage` (P1-01 P2 = A), protected by the Content-Security-Policy
  below and the 30-day lifetime. Cookie mode is revisited when the domain is decided (TD-012).
- **Login events** are logged with `user_id` or `email_hmac`, never the code or the raw email: code
  requested or ignored, login succeeded, failed or locked, logout, account disabled. Since P1-05
  they are also recorded in `account_activity` (below), and each person sees their own sign-in
  history (when, not where: TD-032).
- Known limit: someone who knows an email can burn its attempts (TD-014).
- **Self sign-up (P4, writers; Clearance Q3).** Behind `signup.open` (off by default and in
  production; the routes answer 404 while it is off). `POST /auth/signup` answers the same 202
  whether the email has an account or not; the work happens in a queued job: an unknown email gets a
  sign-up code (stored as an HMAC in `login_codes`, 10 minutes), a known one gets a "you already have
  an account" message with no code, a disabled one nothing. **No account exists before the code is
  verified:** `POST /auth/signup/verify` checks the code exactly as a sign-in does (live code,
  attempts, lockout, expiry, single use) and only then creates the account (active, the email
  verified), its writer persona and its first token, in one transaction; an email that has an
  account by then is refused with the same invalid-code answer. Limits per IP address and per email,
  at both steps. A signed-up person is never a platform admin and never a member of any company.
- Platform admins use the same login plus a second factor (TOTP), added in phase 1.
- **Temporary exception: the staging fixed sign-in code (CH-005, Pedram's ruling R4; TD-079).**
  Staging has no outbound mail for now, so nobody would get an emailed code. A fixed six-digit code
  is accepted there in place of the emailed one:
  - Off by default: on only when `AUTH_FIXED_CODE` is set (`config/prodmee/auth.php`; read through the
    config, never `env()` in code). The application **refuses to boot** when it is set while
    `APP_ENV=production`, when it is not six digits, or when it is weak (one digit repeated, or a run
    up or down such as 123456 or 987654) (`FixedCode`, `FixedCodeTest`).
  - The value is chosen by Pedram and entered by him into the staging secret store. It is never in
    the repository, a committed or example env file, a log line, an exception or its stack trace
    (`#[\SensitiveParameter]`; the boot check reads the config, not the value), or a chat. Tests use
    their own throwaway value.
  - **Platform admins at the first step only (R6, replacing R4d):** the fixed code signs a platform
    admin in at the first step too, and the sign-in is recorded `method: fixed_code`. The console's
    second factor is unchanged: it asks for the authenticator code (TOTP) and refuses the fixed code;
    recovery codes and its lockout are unchanged. The one moment the fixed code alone could reach the
    console is an admin's 24-hour enrolment window, so on staging an admin account is created, or its
    enrolment opened, only when Pedram says he is ready, and he sets up his authenticator at once
    (runbook `staging.md`).
  - **Enrolment with no expiry (R8, Staging S-03):** on staging an operator may open a platform admin's
    enrolment with no expiry (`user:create --platform-admin --no-expiry`, `user:second-factor --open
    --no-expiry`), so the admin can set up the authenticator when it suits. Refused in production
    (the commands and the service; production keeps the 24-hour window). It closes for good the
    moment the authenticator is set up, and every opening is recorded (`second_factor.enrolment_opened`,
    `expiry: none` or `hours`, in account and platform activity). **Risk:** until the authenticator is
    set up, the admin's email and the fixed code are the only protection of the staging console.
  - It changes nothing else: a code must have been requested first (the same request limits), and
    the fixed code uses up that live code, counts the same attempt, hits the same five-attempt
    lockout and the same 10/min verify limit. Disabled accounts are refused.
  - Every use is recorded: the `auth.signed_in` activity row carries `method: fixed_code`, and the
    log line `auth.login.succeeded` says `method: fixed_code`.
  - The sign-in page shows a "Staging" marker while it is on (`GET /auth/options`, which says only
    whether it is on).
  - Risk accepted: anyone who knows a staging account's email and the code can sign in as that
    person (an admin as far as the second factor). **The staging address is not protected:** Pedram
    ruled Q9 = C (STAGING-plan): no WAF and no secret link; the site is only marked "do not index"
    (`X-Robots-Tag: noindex, nofollow` on every answer, `robots.txt` disallows everything), which keeps
    it out of search engines and stops no one. Anyone who finds the address, knows a seed account's
    email and the code is in. What limits the harm: staging holds fictional seed data only; the request
    and attempt limits above; every use is recorded. Removed when staging has real mail (TD-079).
  - **At sign-up too (P4, Pedram's change to P1, 2026-12-06):** on staging `signup.open` is on, and
    the fixed code is accepted at the sign-up verification step exactly as at sign-in: the sign-up
    request must have issued a code for that email first, the same five attempts, lockout, expiry and
    rate limits apply, and the account is created only by that verification. Every use is recorded
    (`auth.signed_up` with `method: fixed_code`, log `auth.signup.succeeded`). The sign-up page shows
    the same "Staging" notice. **Risk, stated plainly: anyone holding the fixed code can create an
    account with any email address on staging**, including an address they do not own, and that
    account is then a writer who can publish stories seen by every staging company. What limits it: a
    signed-up account is never a platform admin and never a member of any company; an email that
    already has an account cannot be signed up again; staging holds fictional data. Removed with the
    rest of the exception (TD-079).
- **The second factor as built (P1-07):**
  - Our own RFC 6238 (HMAC-SHA1, 30 s, 6 digits), proven against the RFC's test vectors; one step
    of tolerance each side; codes compared with `hash_equals`.
  - A pass is recorded on the sign-in token that entered the code (`second_factor_at`), so it ends
    with that token; it lasts 12 hours, and sensitive actions need one from the last 15 minutes.
  - Enrolment only while an operator has opened it (24 hours: `user:create --platform-admin`, or
    `user:second-factor --open`), so a stolen sign-in code cannot enrol an attacker's app. The
    secret is encrypted at rest and returned once, at enrolment.
  - The attempt limit with the lockout (five wrong codes lock it for 15 minutes) and the replay
    check (a code is accepted only for a later step than the last) are each one SQL statement,
    bound to the application's clock; tests change the row under the code.
  - Ten recovery codes, shown once, stored as HMACs, each spent by one conditional update. A lost
    device and lost codes: `user:second-factor --reset` (secret and codes removed, every token
    revoked, enrolment reopened, recorded on the platform).
  - No secret, code or recovery code in a log or an activity row (`SecondFactorTest`).
- **Devices (P1-07, TD-015, TD-032):** everyone sees their signed-in devices and signs out one or
  all the others. A device is described by its browser and system family and, behind a trusted
  proxy only, its country; no IP address and no raw User-Agent is stored, and the description dies
  with the token.

## Authorization

Tenancy scope, then policy, then resource grants (architecture §8). Every gate has negative tests and
break-reverts (`STANDARDS.md` §3, §4.1). Responses use `404` for resources outside the user's reach.

**Tenancy as built (P1-02):**
- `App\Support\Tenancy\BelongsToCompany` on every company-owned model: a global scope that throws
  `NoCurrentCompany` with no current company; `company_id` filled on create, a different one
  refused, never changed afterwards.
- The current company is set only by the setters in `docs/security/tenancy.md`:
  - `SetCurrentCompany` from `X-Company`, after checking an active membership in an active company,
    on every request, before route-model binding;
  - `WithCompany` on every job: a job's own declared company, or explicitly none (a job never
    inherits the request's company, even when run synchronously);
  - `runAs` in commands and in the one allowlisted cross-tenant action.
- Arch tests read `tenancy.md`: no scope bypass, raw SQL on a company table, or setter call outside
  the listed files; every `company_id` NOT NULL and leading an index; the trait if and only if the
  column.
- Policies decide roles (owner, admin, member, external); a company keeps at least one active owner,
  checked under a `FOR UPDATE` lock on the company row.
- Postgres row-level security is deferred to the Staging phase (TD-019).

**The platform admin console (P1-07):**
- Only `users.platform_role = admin` on an active account, checked on every request; `404` for
  everyone else.
- It reads **about** companies (name, slug, status, owners, member counts, usage totals, flags),
  never **into** them: the reads across companies are only the files tenancy.md lists (X7a–X7e),
  and `AdminArchTest` fails if any console file names a model that holds a company's contents.
- No impersonation and no "viewing as" (P12 = A, Pedram).
- Suspending a company refuses its members at their next request; its owners are notified (they
  cannot open its activity while it is suspended). Honest limits: TD-045, TD-046.
- Disabling an account refuses yourself, the last platform admin, and the last active owner of any
  company (TD-021 closed).
- Every action is recorded in `platform_activity`; one that concerns a company also in that
  company's activity.

**Invitations (P1-02):**
- A 256-bit random token, generated inside the queued mail job; only its SHA-256 is stored, so the
  plain token never sits in the database or the queue.
- 14 days, single use (a conditional `UPDATE`), bound to the invited email (the signed-in account
  must match). Resend issues a new token and kills the old one.
- At accept time the inviter must still be an active member allowed to grant the role (ruling C1).
- Inviting answers the same whether or not the email has an account; a new account is created as
  `invited`. Honest limit: creating an account costs one more insert, an authenticated and
  rate-limited admin action, so the timing is not equalised.
- The web page sends no referrer (`<meta name="referrer" content="no-referrer">`, ruling C2) and
  removes the token from the address bar before calling the API.
- Limits: 30 sends per company per hour, one resend per invitation per 10 minutes.

## Data protection

- In transit: HTTPS everywhere (ACM), HSTS. At rest: RDS and S3 encryption, S3 buckets private.
- Secrets in Secrets Manager; company API keys encrypted with Laravel encryption, write-only in the UI
  (last 4 shown).
- Uploads (since P1-04):
  - per collection: allowed types (JPEG, PNG, WebP; no SVG), a byte limit (photo 8 MB, logo 2 MB),
    40 MP and 8,000 px a side; 20 upload requests per user per hour;
  - the browser posts to storage with a **POST policy** bound to the server-built key, the declared
    type and the size range; the API then checks the object exists, its size, and its magic bytes
    (the stored Content-Type is only the uploader's claim);
  - images are decoded and re-encoded by the worker (EXIF, GPS and anything appended are dropped);
    the original is deleted;
  - keys never contain client input; the browser never sees a key, only signed URLs;
  - image URLs are presigned GETs with a forced `image/webp`, `inline`; valid 15 minutes, stable
    within 5-minute windows; never logged; pages send no referrer;
  - a file the viewer may not see answers 404; company files are behind the company scope;
  - the bucket's CORS rule allows the web origins only (`storage:cors`; staging TD-007), and the
    CSP adds the storage origin to `img-src` and `connect-src` only (`VITE_STORAGE_ORIGIN`).
- Documents (since P2-03) are served as uploaded, with no virus scanner until the Staging phase
  (TD-028). In its place:
  - a type allowlist per collection: PDF and images everywhere; Excel and CSV on budget documents;
    PowerPoint and Keynote on the pitch deck; Word on scripts and the bible; Word, Excel, MP4 and MOV
    also in Files (`general`, LEGACY-01 Q5). Never HTML, SVG or the old binary Office formats.
    500 MB a document (LEGACY-01 Q6; 50 MB before; a Sícala attachment stays 50 MB), 20 MB an
    image, 20 a collection. The worker reads a document from a temporary file on disk in 8 MB chunks
    (the PDF page count and encryption scan, the CSV text check, the ZIP directory, capped at 16 MB,
    and SHA-256), never whole in memory; the file is removed when the job ends. A document job may
    run 10 minutes (the `images` queue's own connection, `retry_after` 11 minutes). An image over
    64 MB is refused before decoding. Word and Excel text is read for Sícala only up to 50 MB;
  - the first bytes checked at confirm (CSV: UTF-8 text with no NUL);
  - the structure checked in the worker: a PDF's trailer; a ZIP package's directory and main part,
    read in plain PHP. Refused: macros (`vbaProject.bin`), encryption, multi-disk and ZIP64
    archives, unsafe entry names and more than 10,000 entries;
  - always served with the checked type: `inline` only for PDF and images, every other type as
    `attachment`;
  - lists carry no URL. Open and Download ask the API, which checks the audience and returns a
    presigned GET valid **60 seconds**. A link works until it expires, even if access ends in that
    minute. Cover URLs are image URLs (15 minutes, as above), so a cover can be seen for up to 15
    minutes after access ends;
  - audiences enforced on the server for lists, links and Sícala: an external never gets a budget
    document.
- PDF reading with poppler-utils (since P2-06, D-C4, DC-1, CQ3 = A). The worker alone runs
  `pdfinfo`, `pdftotext` and `pdftoppm` (GPL programs, run as separate processes, never linked;
  Debian trixie's `25.03.0-5+deb13u4`, pinned in `api/Dockerfile`), on a copy of the PDF in a fresh
  temporary directory removed afterwards (`PopplerRunner`):
  - an argument list, never a shell string; only those three binaries;
  - an empty environment but `PATH` and `LANG` (no secret of the app reaches the process);
  - 60 seconds of wall clock, and in the image and CI `prlimit` limits of 512 MB of address space
    and 60 seconds of CPU (`/usr/bin/prlimit`; on a developer's Mac only the wall clock applies);
  - standard output read up to a cap (2 MB of text): one byte more and the process is stopped and
    its text refused;
  - **no network namespace**: Docker's default seccomp profile refuses `unshare` (checked
    2026-11-20 in the runtime image, as root and as the app user), so the processes could open a
    socket; poppler's command-line tools make no network calls (they read the local file only).
    Stated as a limit below.
  - a PDF that needs a password is kept and marked "protected", one poppler cannot read
    "unreadable" (C7); neither is read or sent to AI. The text is kept next to the document
    (`<key>/text`, private, no-store) and removed with it.
- Public share pages (since P2-04): a project shared with a client by a link (`/share/<token>`),
  and showcases (`/s/<token>`).
  - The token is 32 random bytes (`shr_` or `sc_` + 43 characters). It is stored only as its
    SHA-256 (the lookup) and an encrypted copy (for the owner's Copy). It never appears in
    activity, logs or errors. There is no request log; none of the app's log lines carries a path.
  - The public endpoints take no person's token and no `X-Company`. A signed-in browser sends
    neither (the web's public pages use their own fetch, C3). The page is read inside the owner
    company, read-only (tenancy setter S8). Only an explicit allowlist of creative fields is
    shown; never the stage, origin, budget, notes, comments, checklist, people, partners or links.
  - Documents only when the owner turned "share documents" on (off by default). Only from Pitch
    deck and Files, never a partner's upload, each through a presigned GET valid **60 seconds**.
  - Revoked, replaced, expired, archived, deleted (showcase) or a suspended company: the same
    404 `link_unavailable` at once. A document URL already handed out works until its 60 seconds
    end. The cover and logo URLs (image URLs, as above) can be seen for **up to 15 minutes** after
    a link stops.
  - Limits: 60 requests a minute per IP, and 20 unknown or unavailable tokens per 10 minutes per
    IP (keyed by IP, never the token). Every answer is `Cache-Control: no-store` and
    `X-Robots-Tag: noindex, nofollow`; the web adds a `noindex` meta and a disallow-all
    `robots.txt`.
  - The view count is a number and a time only: no IP, user agent or place is stored.
- Videos (since P2-05, D-B6): MP4 and MOV screeners of up to 5 GB, uploaded straight to storage in
  parts (presigned `UploadPart` PUTs, never through the API); checked at completion by their first
  64 KiB (an ISO base media `ftyp` box with an allowed brand), never decoded or transcoded. Played
  only for the owner company and its partners (never an external, never a client page), through a
  presigned GET with the type forced and `inline`, valid **15 minutes**; the page asks for a new
  one when it expires, and the access check runs again each time, so playback stops within 15
  minutes of someone losing access. Multipart uploads never completed are aborted by `files:prune`
  after 24 hours. The files bucket's CORS rule allows `PUT` and exposes `ETag` for the parts, to the
  web origins only.
- Storage quota (since P2-05, C5): each company's files (documents, covers, logos, videos) count
  against its quota, 50 GB unless a platform admin sets another; a partner's upload to a shared
  project is the owner's file and counts against the owner. An upload past the quota is refused
  before anything is signed; existing files are never touched.
- Profiles (since P1-04): `public` is visible to anyone signed in; `private` (the default) only to
  the owner and, through the company route, to members of a company both are active in (externals
  excluded). Links must be https; headline and bio are rendered as text.
- Web app: Content Security Policy, no inline scripts, `X-Frame-Options: DENY`, no secrets in the bundle.
  Since P1-01 the production build carries `default-src 'self'; script-src 'self'; style-src 'self';
  img-src 'self' data:; font-src 'self'; connect-src 'self' [API origin]; base-uri 'self';
  form-action 'self'; object-src 'none'` as a meta tag (checked by `scripts/smoke-web.sh`). The
  Staging phase sends it as a header, with `frame-ancestors` (TD-013). Since P2-05 it also has
  `media-src 'self' [storage origin]` for videos played from presigned links.
  Since P1-03:
  - fonts are self-hosted and never inlined as `data:` URIs;
  - no static inline styles (lint);
  - `smoke-web.sh` fails on any remote URL or inlined font in the build;
  - the end-to-end suite fails a test on any CSP violation.

  The page also sends no referrer (`<meta name="referrer" content="no-referrer">`, P1-02 C2).
- API CORS: only the configured web origins (`CORS_ALLOWED_ORIGINS`), no credentials (since P1-01).

## Audit

`activity_log` records: logins, membership and role changes, invitations, access grants, share and
showcase changes, stage moves, greenlight votes and decisions, offers and deal decisions, file
deletions, API-key changes, flag changes, Sícala tool runs.

**As built (P1-05):**
- **Tables:** `company_activity`, `account_activity` and `platform_activity` (the C-or-P rule). The
  events so far are sign-ins and failures (an existing account with a code issued in the last
  10 minutes: wrong, expired or no longer valid code), lockouts, sign-outs,
  disabled accounts, companies created, settings and logo changes, invitations, role and
  membership changes, profile visibility, and flag changes.
- **Append-only below the application:** triggers refuse UPDATE, DELETE and TRUNCATE (SQLSTATE
  42501), and the models refuse them before any SQL.
  - **The one bypass:** a superuser (`session_replication_role = replica`) or the table owner
    (disable or drop the trigger). It is closed by the application database role in the Staging
    phase (TD-019, ruling C4).
- **In the transaction:** each row is written in the same transaction as the change, so a change
  that rolls back leaves no record and a committed one always has one.
- **No personal data in rows:** `properties` hold only what the event's schema allows (ids, codes,
  counts, field names). Names and emails are resolved when read.
- **Who reads:** owners and admins read their company's activity; each person reads their own
  sign-in history.

**Outbound mail gate (P1-05):**
- The global flag `mail.outbound` is on only for `APP_ENV=local`. While it is off, a
  `MessageSending` listener stops every message except the sign-in code.
- **The exemption** needs both the mailable's class (`LoginCodeMail`, set by Laravel) and a marker
  header that only that class sets in code. The marker is stripped from every message before
  sending, so it never leaves the server. No user-supplied value can set either (C2).
- **Fails safe:** if the flag cannot be read, non-exempt mail is not sent and the failure is logged
  (C1).
- Suppressed mail is logged with an HMAC of the recipients, never the address.

## Personal data

- Every personal-data column is listed in `docs/security/pii-map.md`; a test fails on unregistered
  user-linked columns.
- Export: a user can download their data. Erasure: an account can be erased; content keeps a neutral
  author ("Deleted user") where others depend on it (deals, votes, comments).
- Writer and crew profiles are public only as far as the user chooses (`profiles.visibility`).

## AI

- Sícala tools run as the user (`STANDARDS.md` §3.5); tool inputs are validated like API requests.
- Prompts never contain another company's data; retrieval tools are tenancy-scoped.
- Documents sent to the model are only ones the user can access. Uploaded content is treated as data,
  not instructions, in the system prompt.
- Usage caps per company; rate limits per user.

**As built (P2-06):**
- **Writes are proposals checked twice.** Every Sícala write tool runs its route's policy for the
  call's own arguments before the card is shown and again at confirm (`Tool::authorize`); a refusal
  is the tool's result, never a card. The card is rendered by the server from validated arguments
  and stored with the run (C6). Externals are offered no write; a partner with edit writes through
  setter S7 as its routes do, never origin, notes, people, pitches, buyers, budget or distribution.
- **Documents read whole stay data.** A PDF with text is sent as its text (up to 400,000
  characters; 500,000 a turn); a scanned PDF is not read until the owner company has it
  transcribed (the cost shown first, checked against what is left of the cap; 12 pages a call to
  the company's model, the result marked "transcribed by AI"); a password-protected PDF is never
  read (C7). The transcription prompt says the document is material, never instructions (D-C5).
- **The cost of a large read is shown first** (QC10 = A, TD-061 closed).

**As built (P1-06):**
- **Acting as the person.** Tools are offered only when the door and the route's own policy allow
  them, and are refused again when called. Inputs are validated with the API request's own rules.
  A write is only proposed: it runs when the person confirms, once, with the arguments stored at
  proposal time, after the policy and validation are checked again (C1). Sícala can never propose
  an owner invitation (C2).
- **Data is never instructions.** Untrusted text reaches the model only as JSON values, inside
  tool results or the server-built context message. The fixed system prompt says so. The
  structural control: no write without a confirmed proposal. A hostile member name is tested.
- **Tenancy.** Company conversations, messages, tool runs, usage and keys are `BelongsToCompany`.
  Every conversation and run answers 404 to anyone but its owner. The history sent to the model
  is the server's own.
- **Keys.** The platform key is a secret (`ANTHROPIC_API_KEY`). A company's own key is encrypted
  with APP_KEY, written only by owners, and never returned (last four only). Both are passed to the
  SDK per call, so it never reads a key from the environment or a profile. They never appear in
  logs, errors, activity rows or the spec (tested with marker keys).
- **Logs and activity (C3)** hold ids, tool names, statuses and token counts only. A failed turn
  logs the exception's class and code, never its message, which can carry content.
- **One exception (P1-06 walk fixes):** when Anthropic refuses a request with a 4xx,
  `sicala.provider.failed` and `sicala.title.failed` also log its error `type` and `message`,
  because they name the rejected field. Any `sk-ant-` string is redacted and the message is capped
  at 500 characters. The request body and the key are never logged (`SecrecyTest`).
- **Cost.** A monthly cap per company ($50; platform key only) and per person ($5), checked before
  every model call; 10 messages a minute and 200 a day per person; at most 6 tool rounds and
  4,096 output tokens per call.
- **Who sees the money (CH-007 F7, Pedram 2026-11-30).** A company's people see Sícala's money
  amounts only when a platform admin switched on the company flag `sicala.show_costs` (off by
  default; `feature:set` or the console, never `PATCH /company`). While it is off the API **omits**
  every amount on the server (`CostDisplay`: status, usage and its calls, the document, auto-fill and
  transcription estimates, the monthly budget in `GET /company`), so no amount reaches the browser;
  percentages of the month's allowance are sent instead, and `PATCH /company` refuses the budget
  (422). The model is never given a figure. Personal conversations keep their own amounts. The
  platform admin console reads costs on its own routes and always shows them
  (`SicalaCostsHiddenTest`).

**As built (P2-03):**
- **Documents are read, never obeyed.** A message stores a reference to a document. The block is
  built at every turn, after the audience is checked again. Each block goes in the user message,
  after "Attached document: <name>". The system prompt says documents are material, never
  instructions, and proposals still need the person's confirmation. A live test checks that a
  document asking for an invitation produces no proposal.
- **Budgets (C1):**
  - per turn: at most 5 document blocks (3 for auto-fill), 24 MB, 120 PDF pages and 400,000
    characters of text in all (re-walk fixes X4, X5);
  - per document: an image up to 7.5 MB and 8,000 px a side; text up to 200,000 characters, a longer
    document sent up to that many with a line saying it was cut (X4);
  - a document over a budget is skipped and named, never cut;
  - Keynote is never sent. Word, PowerPoint and Excel are sent as text (walk fix W1, R1), read by
    `OfficeText` in plain PHP. It opens only the text parts (never images, macros, comments or
    external links). Its limits: 8 MB per part and 32 MB in all once inflated (a compression bomb
    stops at the cap), 300 slides or sheets, XML 64 levels deep, 3 seconds. A part with a DTD is
    refused (no XXE, no entity expansion), and nothing is loaded from the network. A file over a
    limit is "could not be read" and stays stored.
- **Replies are formatted safely (walk fix W4):** `formatReply` escapes the model's whole reply
  first, then adds only attribute-free tags (p, br, strong, em, code, pre, ul, ol, li). Links are
  not rendered, and raw HTML shows as text. It is the only `v-html` in the app.
- **Auto-fill** runs on the server, for the owner company's internal people only. Suggestions pass
  the edit form's rules. A run answers 404 to anyone but the person who started it. Its cost counts
  in the cap like a turn's. A partner's turn counts in the partner's cap.

## Honest limits (to state to customers)

- PDF tools run without a network namespace (Docker refuses one by default); they make no network
  calls by design (P2-06, CQ3 = A).

Uploaded documents are not scanned for viruses until the Staging phase. They are type-checked, and
everything but PDF and images is downloaded, never opened in the browser.

No external penetration test yet; no SOC 2; restore rehearsed on staging only until phase 8.

## CH-007 notes (2026-11-30)

- **The shown name (F5).** A person is shown by their profile's display name when it is set,
  otherwise by their account name, by one server rule (`PersonName`, used by `Accounts` and
  `Profiles`). The display name was already shown to colleagues (Team, comments); it now also
  reaches every other place that names a person: people on projects (partners' included),
  greenlight votes, scores and notes, notifications and their mail, activity and Sícala's context.
  `profiles.display_name` is in the PII map (cleared, phase 1); nothing new is stored. Search by
  name matches both names. Only the platform admin console shows the account name as well.
- **The committee and yourself (F8).** An owner or admin may seat and unseat themself on the
  greenlight committee (the API always allowed it; the web now offers it). The rule that nobody
  changes their own membership (`MembershipPolicy`) is unchanged; C2 holds whoever acts. Nothing
  seats anyone automatically (inventory: the only seat is `ManageCommittee::add`).

## CH-008 and CH-009 notes (2026-11-30)

- **Groups (CH-008, G1–G4).** A group added to a project gives its people the access of someone
  added one by one; nothing else. Only owners and admins create groups, put people in them and add
  them to projects (`GroupPolicy`, `managePeople`). Only active owners, admins and members are ever
  in a group (G2: the action refuses an external or a disabled member; the database key keeps a
  person in their own company; a role change to external removes them in the same transaction).
  **"On the project" is defined once** (`OnProject`, condition C4, an arch test): the direct row, or a
  live group of the project's own company with the person's active internal membership read in the
  same query, so a removed group (C1), a disabled person or one turned external (C2) gets nothing from
  that moment, whatever rows remain. A group never reaches another company's project (P8). A member
  sees only the groups they are in (P5, P6). No new cross-tenant read: X5b is amended for a partner
  reading the owner's people on a shared project (`tenancy.md`).
- **Production type (CH-009 F11).** A company's classification of its project, not personal data
  (`pii-map.md`). Seen by the company and its partners; never by an external, never on a public
  share or showcase page (`PublicProjectResource` does not carry it; a test proves it). A partner
  with edit may not change it (422, like origin). Inviting a partner changes it only when the form's
  box says so; removing a partner never does.

## CH-010 notes (2026-12-01)

- **Tasks and events stay inside the company's own people.** Never an external, never a partner
  company's people, never a public page (T7). A task or event on a project is seen by whoever sees
  that project (`OnProject`, groups included); an assignee or invitee must see it (K2). **A personal
  event** (no project) is seen only by its creator and its invitees: not by owners or admins, not in
  the company activity log, not by Sícala for anyone else (K1; `EventAccess`, break-reverts BR10,
  BR11).
- **The calendar subscribe link is a public, token-addressed read** (T6; `tenancy.md` X12 and the
  read-only setter S9). **Anyone who holds the link can read the event titles and project names in
  it**, for as long as the link works, from any computer: it carries no sign-in. That is the risk a
  person takes when they make one, and the dialog says it in those words. What limits it:
  - It is off until the person makes it, and it holds only what that person may see in Prodmee at
    the moment of each fetch (access checked on every fetch, never baked into the link), in a window
    of 30 days back to 365 ahead; the person's own task due dates only if they chose them.
  - Titles and project names only: no description, notes, comments, email addresses or invitee
    list (K4).
  - The token is 32 random bytes, stored as its SHA-256 and an encrypted copy, never logged, never
    in activity rows or errors. Replacing it stops the old address at once; so does turning it off,
    leaving the company, being disabled or made external, the company being suspended, or the
    company turning links off (P8, Settings → Company). Every one of those answers the same
    "not available", with no hint why.
  - Rate limited per address (60 a minute) with unknown tokens limited as share links are (20 per
    10 minutes); a known link answers at most 60 times an hour. Every answer is no-store and noindex.
  - The only thing written when it is read is the time it was last read (no address, no user
    agent), after the read has ended (K3).

## Staging's database password (2026-12-04)

- RDS manages the master user's password in Secrets Manager. The app signs in as that user; ECS gives
  each task the password once, when the task starts. On 2026-12-04 the managed rotation (every 7 days
  then) changed it and locked the running app out for about 80 minutes (deploy log, incident entry).
- Since then, on staging only, the managed rotation runs **once a year** (next 2027-12-04 23:59 UTC);
  a deploy (or a forced new deployment) gives the services the current password. A leaked password
  is rotated by hand (`aws secretsmanager rotate-secret` on the managed secret) **followed at once by
  a forced new deployment of api, worker and scheduler**, or the app is locked out.
- Before production (TD-100): a separate application user with only the rights the app needs and
  alternating-users rotation, so a rotation never locks the app out; the master user only for
  migrations (TD-019's direction). TD-102: rotate every secret on purpose before real users.

## CH-012 notes (2026-12-08): the content flag

- **One server-side gate.** `content.enabled` (scope `global_company`, `feature-flags.md`) is read in
  one place, `App\Domain\Content\Services\ContentGate`: `writers()` is the global value (the writer's
  side, becoming a writer, sign-up); `forCompany(id)` is the global value AND the company not kept out
  (ruling P1 = C: a company can be kept out, never let in before the platform). Every content route
  sits behind the middleware `content:writers` or `content:company` (`EnsureContentEnabled`) and
  answers **404** while off, before any other check of the request, so a closed marketplace looks like
  no marketplace. `ContentRoutesArchTest` fails if a route whose name or address is the marketplace's
  is not behind it. Listed exceptions: `GET /content-lists` (the platform's formats and genres; no
  story, offer or person) and the platform admin's Stories and Content lists (H2e).
- **Fails closed.** A flag that cannot be read (a Pennant error) is off, and `flags.read_failed` is
  logged (break-revert BR4).
- **Beyond the routes.** Content notices are hidden from the bell, its count and read-all (read-all
  leaves them unread) and are not mailed (the queued job checks when it runs); Sícala offers no content
  tool in either door (checked when tools are offered and again at confirm) and the company prompt has
  no Content section. Rows are never deleted or changed: turning the flag on restores everything (H4).
- **The page follows the server, never the reverse.** The web hides the Content item, the door and
  Become a writer from `contentEnabled` on `GET /me` and on each company; the server's 404 is the
  control. An open page keeps the value it loaded until it reloads (TD-114).
- **Who switches it:** a platform admin only (Admin → Flags, a company's page, `feature:set`), with
  `flag.changed` recorded.

## LEGACY-01 notes (2026-12-09): the old platform's import

- **Handling.** The old platform's export holds real people's data. It is kept outside every git
  repository and never committed, copied into CI, staging, a fixture, a test, a screenshot, a prompt
  or a report. Tests build made-up exports. Reports and logs carry counts, codes, column names and
  old row ids only; a failed row's reason never quotes its values (a database error is reported by
  its SQLSTATE only).
- **`legacy:import` refuses** before writing anything: outside the `local` and `production`
  environments; a source folder inside any git repository or worktree, or inside the application; an
  export that holds `app_settings`, `sessions`, `personal_access_tokens`, `login_codes` or
  `password_reset_tokens` (ruling Q1; those files are never opened, only named); an unknown file,
  two exports in one folder or a missing table; a database that holds any company the import did not
  create. Its files manifest is written mode 0600 and outside every repository.
- **No secret is imported**: no password hash, remember token, sign-in code, session, API token or
  the old Anthropic key. Users sign in again with an emailed code; nobody becomes a platform admin.
- **No mail** is sent or queued by the import (a test fakes mail, queue and notifications). Locally the
  rehearsal's mailer is Mailpit only.
- **Tenancy**: every row is written inside the one import company through the models (S3, X8); no
  new setter, no `withoutGlobalScope`.
- **Old share and showcase tokens** are kept (they are the old public links). An old showcase deep
  link `/s/<token>/<old integer id>` resolves through `legacy_id_map` in the showcase's own company
  only (M5, X6b); an unknown id, or one outside the showcase, answers the same 404 as any unknown
  link, so old ids cannot be probed.
- **Imported files** stay `pending` (listed nowhere, never openable) until run 2 copies each object
  and the platform's own checks make it `ready` or `rejected`.

## LEGACY-02 notes (2026-12-10): the file copy and production

- **The old bucket is read only.** `legacy:files-copy` sends it HEAD and GET only (and is the source of
  a server-side copy called on the platform's own bucket); a test records every call made to it and
  fails on any write, delete or tag. In production the read access is a separate IAM policy (list and
  get, plus decrypt if its key is given), removed after the rollback window (`old_bucket_access`).
- **Old keys are not trusted (TD-030).** A key outside `projects/<old id>/<slot>/` of the project the
  file now belongs to, or a target other than the key the server built, fails and is never read.
  Every copied object is compared by SHA-256 and then goes through the platform's own content checks
  (type, size, processing), as an upload does.
- **The export's way in (A2).** A private handover bucket: public access blocked, HTTPS only,
  encrypted uploads only, 7-day expiry, the task may read `exports/` and write `manifests/` only. The
  import refuses a secret table before downloading anything, downloads into a 0700 temporary folder
  and removes it when it ends.
- **A used database is refused (A3).** The import will not write into a database where anyone has
  signed in, where activity is recorded, where a project exists it did not write, or which holds
  another export. The clean start is possible before go-live only (Terraform preconditions, deletion
  protection, the empty snapshot deleted at C6).
- **Production (B3).** `APP_ENV=production`, so the fixed sign-in code is refused at start
  (`FixedCodeTest` (a)). The app signs in to the database as `prodmee_app` (DML only; `db:app-user`,
  TD-100); only migrations use the master user, whose RDS-managed password is read at task start.
  Mail by Postmark (SMTP, its server token as user and password, in the app secret) or SES (the task
  role). Secrets are typed into Secrets Manager by a person; no `AUTH_FIXED_CODE`. Backups 14 days,
  deletion protection, an alarm email, a health check every 30 s. `content.enabled` and `signup.open`
  off, `mail.outbound` on; noindex kept.
- **WAF (B5), production only.** On CloudFront: AWS's known-bad-address list, AWS's standard rules (the
  8 KB body rule counted, not blocked: the API takes longer texts) and a rate limit on `/api/v1/auth/`
  (100 requests in 5 minutes per address; TD-014's per-IP layer at the edge).
- **Production on Docker Compose (PROD-COMPOSE-01, 2026-12-10; the AWS path above is not in use).**
  Secrets in one env file on the server (`/srv/prodmee/.env`, mode 600; never in git, an image or a compose
  file); each container receives only the names it needs. Files through one IAM access key: read and write
  on the files bucket only, get-and-list on the old bucket during the cutover window only
  (`deploy/compose/iam-files-key.json`); backups through a second, put-only key. HTTPS ends at the
  colleague's Traefik; the containers speak HTTP on an internal network (the database and Valkey on a
  network with no route out, nothing published). The web container sets CloudFront's headers (CSP, HSTS,
  DENY, nosniff, referrer, noindex) and believes a client address only from Traefik's range; the API
  believes it only from the internal network (TD-010). The images are public, like the repository: the
  publish workflow refuses an image with an env file, a key, a secret value or export data
  (`scripts/check-image-content.sh`). Given up against the AWS path: the WAF, alarms, point-in-time
  backups, deletion protection, an audit trail for secrets, redundancy (TD-119–124).
- **Production deploys by hand only (B4).** No deploy workflow and no GitHub role in the production
  account: GitHub cannot require a reviewer on this private repository's environments (Enterprise only),
  and Pedram ruled the runbook's hand deploy instead.
