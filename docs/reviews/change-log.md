# Change log

One entry per chunk or change (template in `PROCESS.md` §10). Newest first.

---

### Carbon 3.15.2 — two advisories of 2026-12-10 — In review
- Why: `composer audit` red in CI (runs 48460702437, 48464483265): GHSA-2v85-79j8-g549 and the
  `CarbonInterval::fromString` advisory, `nesbot/carbon` ≤ 3.15.1. Pedram: "Yes, update Carbon".
- What: `api/composer.lock` only, 3.15.1 → 3.15.2. Locally: audit clean, `composer test` 1725 passed, analyse clean.
- Touched: the lock file · Migrations: none · Flags: none · PROD-DATA RISK: none
- Commit: `6043517` on `chunk/carbon-3-15-2` from `c6b9643` · CI: https://github.com/pedram-kh/prodmee-platform/actions/runs/48468972032
- Deploy obligation: rides the next staging deploy

### PROD-COMPOSE-01 — production on Docker Compose, two published images — In review
- Why: rulings C1–C8 (Pedram with the colleague, 2026-12-10): one server, compose, Traefik, S3 by an access key.
- What: the web image (`web/Dockerfile`, nginx: CloudFront's routes, headers and SPA rules, streaming
  unbuffered, the storage origin at start); `publish-images` (ghcr.io, full-SHA tags, scans, content check);
  `deploy/compose` (data, app, `.env.example`, IAM policies, backup lifecycle); nightly encrypted backups;
  `deploy-compose.md`; the AWS path marked not in use; a route test (`WebProxyRoutesTest`); TD-119–125.
- Touched: a test, scripts, CI, a workflow, docs · Migrations: none · Flags: none · PROD-DATA RISK: none in the
  build (the local proof used the export on a throwaway stack; counts only)
- Deploy obligation: none (staging untouched; production is the colleague's, by hand)
- Review: docs/reviews/PROD-COMPOSE-01-review.md

### LEGACY-02 rulings — B5 WAF, the checksum test, B4 by hand — In review
- Why: Pedram's LEGACY-02 rulings (2026-12-10): Postmark A, TD-100 A, B4, B5, ruling 5, landing, staging once.
- What: a basic WAF on production's CloudFront (`waf.tf`); `LegacyFilesCopyTest` for the SHA-256 mismatch
  (BR10); B4: a deploy workflow was built, then removed on Pedram's ruling (GitHub cannot require a
  reviewer on this private repository; production deploys stay by hand, runbook 2.4); runbook v2.
- Touched: infra (production only), a test, docs · Migrations: none · Flags: none · PROD-DATA RISK: none
- Deploy obligation: none. No staging deploy (Pedram, 2026-12-10): staging stays on `5081397`, behind `main` on
  purpose (deploy-log)
- Review: docs/reviews/LEGACY-02-review.md

### LEGACY-02 — Run 2: the file copy, the walk fixes, production Terraform and the cutover runbook — In review
- Why: Pedram's LEGACY-02 run 2 brief and rulings R1–R7 (2026-12-10); the addition on Postmark.
- What: `legacy:files-copy` (A1); the export through a private handover bucket (A2); the import refuses a used
  database, and the clean start before go-live only (A3); R3 (`files:prune` keeps pending imported files), R4
  (the Greenlight test, own commit `a8461b5`), R5 (production type from origin: 37 / 80); A5 honest large PDFs;
  `db:app-user` (TD-100) and `db:counts`; R1 help text; `infra/terraform/production` (validated, never
  applied); `docs/runbooks/deploy-cutover.md` for the colleague.
- Touched: console commands and `App\Console\Legacy`, Platform (prune, PDF reading, document pages, object
  store, upload checks), config (database), web (two help strings, both languages), CI (validate production),
  `.gitignore`, infra (a new production folder; staging untouched) · Migrations: none · Flags: none
- PROD-DATA RISK: HIGH for handling (counts and codes only leave the machine); none for existing rows
- Deploy obligation: none to staging (no migration; staging deploy of `main` proposed, waiting for "go");
  production is the colleague's, from the runbook
- Commits: on `6043517` (Carbon 3.15.2, its own branch); `a8461b5` (R4) and the run 2 commit · CI: pending · break-reverts BR1–BR9 · closes TD-115, TD-116,
  TD-117, TD-118; TD-084–086, TD-100–102 built for production
- Review: docs/reviews/LEGACY-02-review.md

### LEGACY-01 — The old platform's import, rehearsed locally (run 1 of 3) — Landed
- Why: Pedram's LEGACY-01 brief and rulings Q1–Q15 (2026-12-09); Q6 "stream the checks, this run".
- What: `legacy:import` (refusals, value maps, the rulings, dry run, re-run, resume, report, files manifest);
  `legacy_id_map` and old showcase deep links (M5, Q13); Files takes Word, Excel, MP4 and MOV (Q5); 500 MB
  documents, checked from a file on disk in chunks (Q6); `prodmee_rehearsal` allowed beside the test databases.
  Rehearsed locally: dry run, import, re-run; Failed 0.
- Touched: Platform (documents, storage, jobs, `legacy_id_map`), Slate (public showcase page, media playback,
  video requests), Content (material size), a console command, config (files, slate, queue, horizon), web
  (limits, both languages), the spec and client · Migrations: `2026_12_09_200001_create_legacy_id_map_table`
  · Flags: none
- PROD-DATA RISK: HIGH for handling (the export holds real people's data; nothing of it leaves the machine);
  none for existing rows (a new table only)
- Deploy obligation: none to staging from this chunk alone (the migration rides the next deploy; no real data on
  staging, Q12); production is run 2
- Landed: 2026-12-10 (Pedram walked the rehearsal: passed); `main` through the guard
- Commits: `c6b9643` · CI: https://github.com/pedram-kh/prodmee-platform/actions/runs/48381519828 (green at `c6b9643`) · break-reverts BR1–BR7 · TD-115, TD-116, TD-117, TD-118
- Review: docs/reviews/LEGACY-01-review.md

### CH-012 — A flag that hides the content marketplace — Landed
- Why: Pedram's "CH-012 — a flag that hides the content marketplace" (2026-12-08), rulings H1–H5; P1 = C
  (the company override only switches off).
- What: `content.enabled` (new kind `global_company`, off everywhere); one gate (`ContentGate`, the
  `content:writers` / `content:company` middleware, 404 while off, an arch test over every content route);
  sign-up closed with it; content notices hidden (not deleted) and not mailed; Sícala's content tools and
  the prompt's Content section gated; the web without the Content item, door or Become a writer, and a
  writer-only page "The Content door is not available yet"; the console and `feature:set` for the new
  kind. Turning it on restores everything (H4).
- Touched: Content (gate, middleware, tools), Platform (flags, notifications, mail job, activity),
  Sícala (registry, prompt), Identity and Tenancy (resources, sign-in options), Admin, web · Migrations:
  none · Flags: `content.enabled` (new)
- PROD-DATA RISK: none
- Deploy obligation: met (deploy-log DEPLOYED, 2026-12-08; H5: `content.enabled` off, `signup.open` off, read back)
- Landed: board 19 of 19 at `8194ca8`; CI green at `5081397` (run 48099573643); `main` through the guard;
  deployed (run 48106207733, revision 17, 12 of 12)
- Commits: `8526d40`, `b814db2`, `e55fb55`, `8194ca8`, `5081397` · break-reverts BR1a, BR1b, BR2–BR6 · TD-114
- Review: docs/reviews/CH-012-review.md

### P4 walk fixes (Z1–Z6) — the run 3 walk's findings; phase 4 closes — Landed
- **Phase 4 closed 2026-12-08**: Pedram's short look (Z1, Z2, Z4) done, fine. Phase 5 not started.
  Then docs only: CLAUDE.md re-read and re-dated at the boundary; TD-113.
- Why: Pedram's run 3 walk (2026-12-08): "P4 run 3 — Pedram's walk: fixes, then phase 4 closes".
- What: Z1 Admin as one expandable nav item (`NavGroup.vue`, reusable; sidebar and drawer); Z2 a new
  story's materials from the start (the draft saved first; a title is enough); Z3 one "Request access
  to gated materials"; Z4 Sícala's offer tool refuses an optioned story, a second offer from the same
  company and an own story before a card (the rules were already in the action; the accepted-deal test
  added; `staging:offer-report`, read-only, X15); Z5 the writer's Sícala suggestions and subtitle; Z6
  proof screenshots.
- Touched: web (nav, story editor, materials, producer story page, Sícala panel), Content (the offer
  tool), a staging command · Migrations: none · Flags: none
- PROD-DATA RISK: none
- Deploy obligation: met (deploy-log DEPLOYED, 2026-12-08)
- Landed: board 19 of 19 at `03b8169`; CI green at `dc991c5` (run 47972749920); `main` through the guard;
  deployed (run 47977656173, revision 16, 12 of 12); Z4's staging report read
- Commits: `452f3a0`, `4b83c90`, `3c239cc`, `c3be924`, `03b8169`, `dc991c5` · break-reverts BR1–BR6
- Review: docs/reviews/P4-walk-fixes-review.md

### P4 run 3 — Sícala in both doors, the run 2 walk fixes (V1–V3) and content lists (V4) — Landed
- Why: phase 4, run 3 as cleared (P12 = A, Q6); Pedram's "P4 — run 2 walk done: fixes, content lists,
  and run 3 lands" (2026-12-07) with the run 2 walk findings V1–V4; V4e decided by Pedram ("Use
  'Other'").
- What: the writer's own Sícala in the Content door (its own conversations; the writer's stories,
  materials and offers only, no company data; proposals to edit a story or a material's visibility;
  opening an offer with the counter filled); the producer's Sícala content tools in the company door
  (search, open a story, request access, make an offer; internal people only, offers by owners and
  admins). V1 Grant and Accept are Success; V2 the offer form's Exclusive and Window on one line on
  desktop; V3 a paused offer's note says only what exists; V4 Admin → Content lists (add, rename in
  both languages, reorder, hide; nothing deleted), read by the writers' editor, Discover and Sícala;
  V4e a deal's project takes a built-in code as it is, otherwise `other` and the names in its notes.
- Touched: Sícala (door `content`, scope, context, prompt, card order), Content (lists, nine tools,
  requests, deal → project), Platform (activity), web (the panel's door, the offer room's counter
  prefill, the admin page, the lists store, V1–V3) · Migrations: two, structure only · Flags: none
- PROD-DATA RISK: none (one new platform table; `stories_format_check` dropped; no row written)
- Deploy obligation: deploy-log PENDING (P4 run 3)
- Landed: board 19 of 19 at `6e92a93`; CI green at `8b6409e` (run 47774019084); `main` through the guard; deployed (run
  47778205920, revision 15, 12 of 12)
- Commits: `048567a`, `f35e38f`, `5af6d1a`, `982ee28`, `f10cec3`, `3a00c08`, `969da43`, `6e92a93` ·
  break-reverts BR1–BR8
- Review: docs/reviews/P4-run3-review.md

### P4 run 2 — Access and deals, with the run 1 walk fixes — Landed
- Why: phase 4, run 2 as cleared (P1–P14 = A; Q1–Q6); Pedram's "P4 RUN 2 — BUILD NOW" (2026-12-06)
  with the run 1 walk findings W1–W3.
- What: access requests and grants (per company, for the whole story; the confidentiality note;
  grant, decline, revoke), interest, offers (six deal types, exclusive, window, terms), the thread both
  ways, the accept (one project in the offer's company, setter S10), paused offers (exclusive accept,
  Prodmee's unpublish, the writer's withdraw; resumed on republish), ten notification types, activity,
  the badges; screens for the producer and the writer. W1 back buttons; W2 Discover's Clear and "N
  shown"; W3 the admin sections in the left menu.
- Touched: Content (tables, actions, services, routes), Support/Tenancy (S10), Slate (a project from
  a deal), Tenancy (first active owner), Platform (activity, notifications), web (Content door, Slate
  Content page, deal rooms, admin menu) · Migrations: five, structure only · Flags: none
- PROD-DATA RISK: none (four new company-owned tables, nullable `projects.story_id`; no row written)
- Deploy obligation: deploy-log PENDING (P4 run 2)
- Landed: board 19 of 19 at `856dcd0`; CI green at `09c25fa`; `main` through the guard; deployed (run
  47725317135, revision 14, 12 of 12).
- Walked (Pedram, 2026-12-07): steps 1–17 done, fine; findings V1–V4 built in run 3. **Closed.**
- Commits: `2097d10`, `62331dd`, `1aacd5f`, `856dcd0`, `09c25fa` · break-reverts BR1–BR8
- Review: docs/reviews/P4-run2-review.md

### P4 run 1 — The writer's side and discovery — Landed
- Why: phase 4 (content marketplace), cleared 2026-12-06 (P1–P14 = A; P1 changed; Q1–Q6).
- What: writer self sign-up behind `signup.open` (on on staging only); Become a writer and
  `writer:create`; the Content door; stories (draft, publish, withdraw) and their materials (documents
  and video, Public/Gated, 20 a story, 2 GB per writer); Discover and the producer's story page (public
  materials only; X13); the console's Stories (unpublish with a reason, republish).
- Touched: Identity (sign-up, `ConsumeCode`), Platform (user files take documents, the user quota,
  flags, activity, a notification), Content (new), web (sign-up, the Content door, writer screens,
  Discover, the console) · Migrations: four, structure only · Flag: `signup.open` (new; off)
- PROD-DATA RISK: none (new tables; nullable and wider `user_files` columns; no row written)
- Deploy obligation: deploy-log PENDING (P4 run 1), with `feature:set signup.open on` on staging
- Landed: board 19 of 19 at `99dbb6e`; CI green at `493cefb`; `main` through the guard; deployed (run
  47639522943, revision 13, 12 of 12); `signup.open` on on staging, read back.
- Walked (Pedram, 2026-12-06): steps 1–16 done, fine; findings W1–W3 built in run 2. **Closed.**
- Commits: `36ee6de`, `04cbe08`, `fec3a6b`, `99dbb6e`, `493cefb` · break-reverts BR1–BR9
- Review: docs/reviews/P4-run1-review.md

### CH-011 — Fixes from the staging walk (X1–X10); the Staging phase closed — Landed
- Why: Pedram's walk of staging (steps 1–47), rulings S1, S2, X1–X10 (2026-12-06).
- What: the task card opens on a click, no ⋯ menu (X1); "+ Add a task" opens the dialog (X2);
  several people per task, the rules per person (X3); the month cell adds a timed hour (X4);
  Delivery's own colour (X5); the greenlight button's height (X6); collapsible board columns (X7);
  the greenlight start confirmed, an empty one cancellable (X8); the partner icon (X9); TD-104 (X10).
  Docs: the Staging phase closed (S1), the walks recorded done; DESIGN-SYSTEM §11, §12; 03-DATA-MODEL
  (CH-010's tables, added late, and `task_assignees`); TD-103, TD-104.
- Touched: Slate (tasks, partners), Greenlight (cancel), Platform (activity), web (tasks, calendar,
  boards, greenlight, cards) · Migrations: `create_task_assignees_table` (structure only) · Flag: none
- PROD-DATA RISK: LOW (a new table; `tasks:copy-assignees` copies each task's one assignee)
- Deploy obligation: deploy-log PENDING (CH-011), with `tasks:copy-assignees` on staging
- Landed: board 19 of 19 at `a50e683`; CI green at `364d3cc`; `main` through the guard; deployed (run
  47610545108, revision 12, 12 of 12); `tasks:copy-assignees` on staging 2, 2, 0.
- Looked at (Pedram, 2026-12-06): the look list X2, X3, X7, X8 done, fine. **Closed.**
- Commits: `950272f` … `364d3cc` · break-reverts BR1–BR11
- Review: docs/reviews/CH-011-review.md

### SEC 2026-12-05 — laravel/framework and vue-i18n security updates; the guard on main; audit retry — Landed
- Why: new advisories failed CI at `a2aff0e`, which was fast-forwarded to `main` anyway.
- What: `laravel/framework` 13.42.0 → 13.45.0 alone (R2; the earlier wide update undone);
  `vue-i18n` 11.4.18 → 11.4.22 with its four pinned `@intlify` packages (R1); `sicalaModels()`
  rename; `scripts/fast-forward-main.sh` (STANDARDS §4.9); STANDARDS §5.7 (the smallest set);
  `scripts/retry-audit.sh` (R3: retry only a failed download).
- Landed: board 19 of 19 at `722f6fb`; CI green at `10a57ff`; `main` through the guard; deployed
  (run 47574763292, revision 11, 12 of 12). CI also refreshes the image's Debian packages daily.
- Review: docs/reviews/SEC-2026-12-05-review.md

### CH-010 Part C — The subscribe link — Landed (part 3 of 3)
- Why: T6 (Pedram's ruling, conditions a–i); P8, P13, P14; K3, K4.
- What: a private, read-only iCalendar link per person per company, read as that person on every
  fetch (X12, the read-only setter S9); make, choose, copy, replace, turn off; a company switch;
  one "not available" answer for every case; limits; safe RFC 5545 text; 05-SECURITY's risk line.
- Touched: Slate (feeds, the writer, the controller), Support (S9 in CurrentCompany), Tenancy
  (company settings), web (the dialog, Settings) · Migrations: `create_calendar_feeds_table`,
  `add_calendar_feeds_allowed_to_company_settings` (structure only; a default; no row written) ·
  Flag: none
- PROD-DATA RISK: LOW (a new table; one column with a default)
- Deploy obligation: deploy-log PENDING (CH-010 Part C)
- Commits: the feature commit, the docs commit · break-reverts BR16–BR21
- Review: docs/reviews/CH-010-review.md (Part C)

### CH-010 Part B — Calendar — Landed (part 2 of 3)
- Why: T4, T5; plan P2, P10, P12 = A; K1.
- What: events (six types, a project or personal, all-day or timed, invitees); month, week and day;
  add from a day or an hour; drag to move; the tasks layer; the phone agenda; time zones end to end;
  `event_invited`; activity for project events only; Sícala's list_events and create_event. K1: a
  personal event is its creator's and its invitees' only.
- Touched: Slate (events), Platform (activity, notification type), Tenancy (activity labels), web
  (calendar door, shell, tokens, PmInput time) · Migrations: `create_events_table`,
  `create_event_invitees_table` (additive; no row written) · Flag: none
- PROD-DATA RISK: LOW (new tables only)
- Deploy obligation: deploy-log PENDING (CH-010 Part B)
- Commits: the feature commit, this docs commit · break-reverts BR10–BR15
- Review: docs/reviews/CH-010-review.md (Part B)

### CH-010 Part A — Tasks — Landed (part 1 of 3)
- Why: Pedram's kickoff T1–T11; plan cleared 2026-12-01 (P1–P15 = A, K1–K6).
- What: tasks for the company's own people: board (drag, keyboard, menu; quick add per column), list,
  detail with comments, filters (person, project, group, overdue), tiles; Tasks in the menu with my
  open count; a project's Tasks tab; Home's "Due this week"; notices (assigned, due tomorrow at 08:00
  in the person's zone, commented, the assignee lost access, K2); a time zone on My profile; Sícala's
  search_tasks, create_task, complete_task, delete_task.
- Touched: Slate (tasks), Identity (time zone), Notifications, Platform (activity), Sícala tools, web
  (tasks door, shell, Home, profile, project page) · Migrations: `create_tasks_table`,
  `create_task_comments_table`, `add_time_zone_to_users` (additive; no row written) · Flag: none ·
  Schedule: `tasks:due-tomorrow` hourly
- PROD-DATA RISK: LOW (new tables and one nullable column)
- Deploy obligation: deploy-log PENDING (CH-010 Part A)
- Commits: `55f1cf9` (A1), `a8ae355` (API), the web commit, this docs commit · break-reverts BR1–BR9
- Review: docs/reviews/CH-010-review.md (Part A)

### CH-009 — The greenlight pill names itself (F10); production type (F11) — Landed
- Why: Pedram's rulings 2026-11-30.
- What: "Greenlight · <status>" with the gavel outside the pipeline page. A project's production type
  (Proprietary, Co-production, Service): Details, forms, "Prod type" filter (replaces co-production;
  old links mapped), the card tag, the invite's offer (ticked by default; never silent), Sícala;
  never for an external or a public page; `projects:production-type` for the projects shared today.
- Touched: Slate (model, request, resources, query, partnerships, Sícala tools, a command), web
  (pill, Details, forms, filter, card, invite) · Migration: `add_production_type_to_projects`
  (additive, default; no row written) · Flag: none
- PROD-DATA RISK: LOW (one column with a default; the command run on staging after its dry run)
- Deploy obligation: done: deployed `e1c4451` (run 46501887365), 12 of 12 smoke checks;
  `projects:production-type` on staging: 1 project set, then 0
- Commits: `f7c9b7c` (feature), `bc379c8`, `0938ecf` (docs read by tests; e2e hygiene; docs), then
  the docs and close commits · break-reverts CH-009 BR1–BR4 · Gate board 19 of 19 at `0938ecf`
- Review: docs/reviews/CH-009-review.md

### CH-008 — Groups — Landed
- Why: Pedram's rulings G1–G4 (2026-11-30); plan cleared with P1–P8 = A and conditions C1–C4.
- What: owners and admins make groups of owners, admins and members and add them to projects; a
  group gives the same access as being on the project; leaving ends it. "On the project" defined
  once (`OnProject`, an arch test); removed groups, disabled people and externals get nothing through
  a group; indexes led by company_id with query plans; Team page Groups, the People tab's groups and
  "via", the Group filter; notifications and activity.
- Touched: Tenancy (groups, policy, action, role change), Slate (OnProject, access, people,
  partnerships' people, Greenlight recipients), Platform (notification `count`), web · Migrations:
  `create_groups_table`, `create_group_members_table`, `create_project_groups_table` · Flag: none
- PROD-DATA RISK: NONE (new tables; no existing row written)
- Deploy obligation: done: deployed `e1c4451` with CH-009 (run 46501887365)
- Commits: `8007baa` (plan), `b6e36b1` (feature), then the shared ones above · break-reverts
  CH-008 BR1–BR6 · tenancy.md rows before the code
- Review: docs/reviews/CH-008-review.md

### CH-007 — Pedram's feedback round (F1–F9), TD-010 and TD-013 — Landed
- Why: Pedram's look at staging (rulings 2026-11-30): nine changes, and how TD-010 and TD-013 close.
- What: F1 the prototype's blue-tinted dark surfaces (tokens; four text tones lifted for AA). F2 the
  board's ninth column, Archived (collapsed to its count; drag in asks and archives, drag out restores
  onto that stage; keyboard and menu the same; owners and admins only). F4 one menu item, Slate, with
  the tabs Board | List | Greenlight. F5 one shown name on the server (display name, else account
  name; the console shows both). F6 Greenlight leaves the project tabs: a header button ("Start
  greenlight" or the status) opens the pipeline page. F7 `sicala.show_costs` (off, platform admin
  only): no Sícala money amount reaches a company while off, percentages instead. F8 owners and admins
  seat themselves on the committee (C2 holds). F9 Sícala's panel floats over the page. TD-010 closed
  by a staging probe (30 × 200 then 10 × 429 with a spoofed header, the same without); TD-013 closed:
  the meta tag stays, a deploy check keeps the header and the tag equal.
- Touched: api (Identity, Sicala, Slate, Tenancy, Greenlight, Admin), web (shell, Slate, Greenlight,
  Sícala, Team, admin), `deploy-staging`, `scripts/check-csp-parity.sh`, docs · Migration: none ·
  Flag: `sicala.show_costs` (new, off)
- PROD-DATA RISK: NONE (no migration, no row written; staging seed data only)
- Deploy obligation: done: deployed `4b97d59` (run 46477718884), all 12 smoke checks passed, the
  signed-in one included. The first run (46370338644, `060d856`) had failed it after a rename on
  staging; ruling B fixed the check and the seed
- Tech debt: TD-010, TD-013 closed; TD-087 (the console cannot set a company's cap), TD-088 (a past
  month's usage percent)
- Commits: `a0ab4a4` (feature), `6de5199` (e2e fixes), `1860a82` (spec and client), `211cf5d` (F6 on
  phones), `ab2cf54` (docs), `060d856` (close), `038e65d` (ruling B: smoke-auth and the seed by owner) ·
  break-reverts BR1–BR9, all caught · Gate board:
  19 of 19 at `211cf5d` (`CH-007-gate-board.txt`) · CI green at `ab2cf54`:
  https://github.com/pedram-kh/prodmee-platform/actions/runs/46364100322
- Review: docs/reviews/CH-007-review.md

### Docs: the six built Staging rows reviewed — four closed, two open — Landed
- Why: Pedram's ruling (2026-11-29): close TD-004, 007, 009, 010, 013, 027, each with its proof,
  only where the row's own wording is met.
- What: closed with the commit, the test, the break-revert and the staging proof by name: TD-004 (`EdgeTest`,
  BR4, BR5, the image smoke step 4), TD-007 (the preflight from the staging address allowed, 403 from
  another; the browser upload is the walk's W7), TD-009 (Trivy in CI and the deploy, BR7, 0 failing; 107
  without a fix reported; base image bumps carried by TD-082), TD-027 (BR6; the rule listed on the
  bucket; unfinished multipart uploads aborted after 2 days, not 1). Open, the missing step named:
  TD-010 (no staging proof: the app logs no client address), TD-013 (the meta tag is not removed). PHASES
  v1.7, resumption close.
- Touched: docs only · Migration: none · Flag: none
- PROD-DATA RISK: NONE (docs only; no code, no AWS change, no deploy)
- Deploy obligation: none
- Tech debt: TD-004, TD-007, TD-009, TD-027 closed; TD-010, TD-013 open (notes added); TD-082 extended
- Commits: one docs commit · No gate board (docs only) · CI: see the report

### Docs catch-up at `494c107` — found by Claude during the Project snapshot — Landed
- Why: the docs had fallen behind S-01 to S-03 and CH-006 (Claude's Project snapshot at `494c107`).
- What: `ACTIVE-PHASE.md` brought up to date (what is on `main` and deployed, the address, the fixed
  code, the admin with no email, R7's deferred rows, the walk open). Resumption Part 2 has a new close
  with its traps; the previous close is kept and the older one moved to `resumption-history.md`.
  `05-SECURITY` v2.4: the fixed code's risk as ruled (Q9 = C, the address is not protected).
  `tenancy.md` v2.9: `greenlight_quadrant_scores` as built, `greenlight_quadrants` dropped
  (`03-DATA-MODEL` and `pii-map` already name the same ten tables). `deploy-log.md` reordered newest
  first (same lines). `PHASES.md` v1.6: the Staging section as built (no SES, sixteen rows reviewed,
  six waiting). S-03's entry here marked Landed.
- Touched: docs only · Migration: none · Flag: none
- PROD-DATA RISK: NONE (docs only; no code, no AWS change, no deploy)
- Deploy obligation: none
- Tech debt: none changed. Built but not closed: TD-004, 007, 009, 010, 013, 027 (named in PHASES.md)
- Commits: one docs commit · No gate board (docs only) · CI: see the report

### CH-006 — Sícala replies longer than 30 seconds (TD-037) — Landed
- Why: S-03 measured a long Sícala reply cut at 30 s by PHP's web limit (Pedram: fix it now).
- What: the stream's own request may run 270 s (the turn stops itself at 240 s with "that took too long",
  EN and ES, the conversation usable); keep-alive beats between rounds, after tools and before calls;
  the image smoke test streams a 35 s reply through the real web server (step 5e).
- Touched: `SicalaStream`, `TurnRunner`, `FakeProvider` (`pause`), `config/prodmee/sicala.php`,
  `staging:measure`, `scripts/smoke-image.sh`, i18n · Migration: none · Flag: none
- PROD-DATA RISK: NONE
- Deploy obligation: done: deployed `d55cd7a` (run 46187975202); the long reply 49.9 s, clean; TD-037 closed
- Commits: `0ced764` (feature), `e4c4e25` (docs), `018e18f` (close) · break-reverts 4 of 4 · CI green at `018e18f`:
  https://github.com/pedram-kh/prodmee-platform/actions/runs/46183437311
- Review: docs/reviews/CH-006-review.md

### S-03 — Staging, reduced (R7): TD-045, TD-046, enrolment with no expiry (R8), measurements, the admin — Landed
- Why: Pedram's "STAGING — S-03 (reduced)" (2026-11-28), rulings R7 and R8.
- What: a suspended company's Sícala turn stops before the next provider call (TD-045) and its jobs are
  skipped (TD-046); `--no-expiry` for a staging admin's enrolment, refused in production (R8b); every
  enrolment opening recorded; TD-084–TD-086 (R7); the Staging walk list.
- Touched: `TurnRunner`, `WithCompany`, `SecondFactors`, `user:create`, `user:second-factor`,
  `ActivityEvent`, i18n (EN, ES) · Migration: none · Flag: none
- PROD-DATA RISK: NONE
- Deploy obligation: done: deployed `aa05071` (run 46172714756); the staging admin created (R8c); TD-016 closed
- Tech debt: TD-045, TD-046 closed; TD-084, TD-085, TD-086 (R7); TD-079 updated (R8).
- Commits: `bd2a897`, `d59e909` (feature), the docs commits · Final board 19 of 19 at `089226d`; break-reverts
  6 of 6 · CI: green at `1f7c7db`, https://github.com/pedram-kh/prodmee-platform/actions/runs/46168074648
- Review: docs/reviews/S-03-review.md (walk `STAGING-walk.md`)

### S-02 — Staging first deploy (staging:seed, the authenticated smoke check, TD-027's incoming prefix) — Landed
- Deployed to staging at `312ba96` (run https://github.com/pedram-kh/prodmee-platform/actions/runs/46144944698);
  seeded; C1, TD-007, TD-013, TD-027 proven (deploy log). `app:check-key` added after (CI green at `2faccc4`,
  https://github.com/pedram-kh/prodmee-platform/actions/runs/46154926495).
- Why: Pedram's "S-01 CLOSE-OUT, THEN S-02 FIRST DEPLOY" (2026-11-28; "secrets in").
- What: `staging:seed` (fictional, staging only, idempotent, `--dry-run`); `staging:smoke-auth` (C1: an
  authenticated call through CloudFront, never a cache hit) in the deploy's smoke checks; `sicala:prices`
  after migrate; incoming uploads under `incoming/` and the lifecycle rule written (its apply needs a
  "go").
- Touched: `api/app/Console/Commands/`, `StoredFile::incomingKey()`, `files:check-worker`,
  `deploy-staging.yml`, `infra/terraform/staging/storage.tf`, `docs/security/tenancy.md` (S3 lists the
  seed) · Migration: none · Flag: none
- PROD-DATA RISK: NONE
- Deploy obligation: the first application deploy (deploy-log PENDING); the TD-027 lifecycle plan
- Commits: `9383baf` (feature), `84427ff` (docs), `cd4c1e6` (TagOnCreate) · Final board 19 of 19 at
  `cd4c1e6`; swapped e2e (build) 61 passed; break-reverts 6 of 6 · Applied (2 in place) before `main`
  moved (Pedram's ruling) · CI: green at `46dee55`, all six jobs: https://github.com/pedram-kh/prodmee-platform/actions/runs/46097881470
- Review: docs/reviews/S-02-review.md (break-reverts `S-02-break-reverts.md`)

### S-01 — Staging foundations (Terraform planned; TD-004, TD-009, TD-010; R6) — Proposed ("go" given)
- Why: the Staging phase (A14), Pedram's kickoff and rulings Q1–Q11, R5, R6 (2026-11-27).
- What: TD-010 trusted proxies (the load balancer's subnets, `X-Forwarded-For` only); TD-004 `/health`
  per address (fails open); the entrypoint refuses `APP_DEBUG` on staging; TD-009 the image scan (fails
  until Q12 = A: Debian's security updates in the build, TD-082); C1 (`CachingDisabled` on the API);
  G1 (no manual GitHub environment, TD-083); R6 (the fixed code at the first step for platform admins; the second factor unchanged);
  Terraform `bootstrap/` and `staging/` (CloudFront VPC origin to an internal ALB; ECS Fargate; RDS;
  Valkey; S3; Secrets Manager; GitHub OIDC); the CI `terraform` job and tag check; `deploy-staging`
  (written).
- Touched: `api/app/Http/Middleware/`, `api/config/prodmee/http.php`, `api/bootstrap/app.php`,
  `api/routes/api.php`, `api/docker/entrypoint.sh`, `FixedCode`, `infra/terraform/`, `.github/workflows/`,
  `scripts/` · Migration: none · Flag: none
- PROD-DATA RISK: NONE
- Deploy obligation: the first apply (92 resources) on Pedram's "go"; the deploy-log entry PENDING
- Tech debt: TD-004, TD-009 (pending Q12), TD-010 close when staging runs them; TD-079 updated (R6).
- Commits: `6ae09c3` (feature), `583d7dc` (docs), `2d075a2` (the go's changes) · Final board 19 of 19 at
  `2d075a2`; swapped e2e (build) 61 passed; break-reverts 9 of 9 · CI: green at `100ca5a`, all six jobs:
  https://github.com/pedram-kh/prodmee-platform/actions/runs/46072992617
- Review: docs/reviews/S-01-review.md (break-reverts `S-01-break-reverts.md`; plan `STAGING-plan.md`)

### CH-005 — The staging fixed sign-in code (R4, TD-079) — Landed
- CI green at `12398d2`, all five jobs: https://github.com/pedram-kh/prodmee-platform/actions/runs/46059027004 (after the test fix; green at `6f5bf17`
  before it, red at `52fabe5`). `main` fast-forwarded to the "CI green and close"
  commit after CI is green at it.
- Why: staging has no outbound mail for now (STAGING PHASE kickoff, Pedram's ruling R4).
- What: `AUTH_FIXED_CODE` (off unless set) signs in anyone but a platform admin in place of the
  emailed code, with the same live code, attempts, lockout and rate limits; recorded `method:
  fixed_code`; refused at boot in production and when weak; a "Staging" marker on the sign-in page
  (`GET /auth/options`).
- Touched: `api/app/Domain/Identity/` (`FixedCode`, `AttemptLogin`, `SignInOptionsController`, the
  provider), `config/prodmee/auth.php`, `ActivityEvent`, `routes/api.php`, the spec and client, the
  sign-in page · Migration: none · Flag: none (a setting)
- PROD-DATA RISK: NONE
- Deploy obligation: none locally; on staging, Pedram enters the value in Secrets Manager (STAGING-plan)
- Tech debt: TD-079.
- Commits: `7932ef0` (feature), `367efcb` (docs), `08ae0cb` (R5) · Final board 19 of 19 at `08ae0cb`
  (`CH-005-final-gate-board.txt`); swapped e2e on the build 61 passed (`CH-005-final-gate-board-swapped-e2e.txt`);
  break-reverts 6 of 6 · CI: green at `12398d2`
- Review: docs/reviews/CH-005-review.md (break-reverts `CH-005-break-reverts.md`, look `CH-005-look.md`)
- Deviation (R5, Pedram, 2026-11-27): no local look; L1–L5 are walked on staging at the end of S-03.
- CI failure at `52fabe5` (https://github.com/pedram-kh/prodmee-platform/actions/runs/46019887437): an
  un-awaited tab-row check from CH-001 (`9c87759`), stale since P3 added the Greenlight tab
  (`85295be`). Both awaits and a lint guard (`no-floating-promises` on the tests) in `0a38bae`; the
  desktop check made exact without naming a tab (ruling Option 1, after ruling A's Distribution check
  failed in Spanish); TD-080 the phone check. Review "CI failure at 52fabe5".
- Closed — push cleared by Pedram ("CH-005 CLOSE, THEN STAGING S-01", 2026-11-27); `main` is fast-forwarded
  after CI is green.

### P3 — Greenlight (phase 3): the committee flow and Sícala's greenlight tools — Landed
- CI green at `53df3f4`, all five jobs: https://github.com/pedram-kh/prodmee-platform/actions/runs/45974219571. `main` fast-forwarded to the "CI green and close"
  commit after CI is green at it.
- Why: phase 3 (PHASES.md): a project goes from submission to greenlit. Plan `P3-plan.md`, cleared
  2026-11-27 (P1–P12, P3's quorum and the "Not approved" wording, C1–C6). PROD-DATA RISK: none.
- What: a project's greenlight pipeline (six stages, the voting rules, close early with a quorum at
  Quadrant and Committee, needs development, reopen and reconsider in a new round, the 22-item
  check-list, quadrants with files, notes, the decision log); the committee on the Team page; the
  Greenlight tab, the pipeline-only page, the Greenlight page; five notification types; sixteen Sícala
  tools (two reads, fourteen confirmed proposals).
- Touched: `api/app/Domain/Greenlight/` (new), ten tables, `project_documents` (the `greenlight`
  collection, `unique(company_id, id)`), the documents upload guard, `web/src/doors/greenlight/` (new) ·
  Migration: two, structure only · Flag: none
- PROD-DATA RISK: NONE
- Deploy obligation: none (no environment yet; the two migrations when there is one)
- Tech debt: TD-076, TD-077, TD-078.
- Walk (2026-11-27): fixes F1–F7 and each person's own quadrant score (D1–D7) in `4651ac2`; the
  migration drops the shared `greenlight_quadrants` (structure only).
- Commits: `a4ed2d1`, `0a241ad`, `5c19c14`, `fa5b0b9`, `85295be`, `4651ac2`, the docs commits · Final
  board 19 of 19 at `2e13ddf`; swapped e2e (build) 61 passed · CI: green at `53df3f4`
- Review: docs/reviews/P3-review.md (break-reverts `P3-break-reverts.md`, walk `P3-walk.md`,
  screenshots `docs/reviews/P3-screenshots/`)
- Closed — Pedram's look done, all ok; push cleared by Pedram ("go", 2026-11-27). `main` is
  fast-forwarded after CI is green.

### CH-004 — Symfony 8.1.12 (security) — Landed
- CI green at `657f2a4`, all five jobs: https://github.com/pedram-kh/prodmee-platform/actions/runs/45906987772. `main` fast-forwarded to the "CI green and close"
  commit after CI is green at it.
- Why: CI's `composer audit` at `31a36a4` reported five advisories (published 2026-11-25):
  CVE-2026-133743 (http-kernel), CVE-2026-133751 and CVE-2026-133755 (mailer), CVE-2026-133746 and
  CVE-2026-133754 (routing). Rulings A, then "exactly these six" (2026-11-26).
- What: symfony/http-kernel, mailer, routing, http-foundation, mime and var-dumper to 8.1.12, nothing
  else (egulias/email-validator stays 4.0.4, symfony/polyfill-php85 stays 1.43.0).
- Touched: `api/composer.lock` only · Migration: none · Flag: none
- PROD-DATA RISK: NONE
- Deploy obligation: none (no environment yet)
- Tech debt: none new.
- Deviation (ruled): the full local board is not re-run; the API gates, contract and image smoke test
  were (`CH-004-gates.txt`); CI's e2e job is the end-to-end evidence.
- Commits: `3712dc8` (feature), `657f2a4` (docs) · CI: green at `657f2a4`
- Review: docs/reviews/CH-004-review.md

### CH-003 — The client showcase as a carousel; Show all as before — Landed
- CI green at `657f2a4`, all five jobs: https://github.com/pedram-kh/prodmee-platform/actions/runs/45906987772. `main` fast-forwarded to the "CI green and close"
  commit after CI is green at it.
- Why: Pedram asked for a carousel on the client's showcase page and approved the mockup
  (2026-11-26). Not in the prototype (its grid, 3982–4068, stays as Show all).
- What: two views, a switch above the list: Carousel (default) and Show all (the grid, unchanged),
  kept as `?view=all` (replaced). Our own Vue and CSS 3D: the centre card faces the viewer, ±1 and ±2
  aside, set back, turned and faded, further cards hidden and inert; no loop, no automatic movement.
  Moves by drag or swipe, round Previous and Next, the arrow keys, a side card; the centre card opens
  the project. Small cards with `aria-current`, "3 of 8" and the title in a live region; a glow from
  the centre cover. One project: one card. The 480 ms turn is the one motion exception (§8).
- Touched: `web/src/public/` (page, `ShowcaseCarousel.vue`), tokens, i18n (nine keys, EN and ES),
  DESIGN-SYSTEM.md §8, §11, §12 · Migration: none · Flag: none
- PROD-DATA RISK: NONE — web and docs only
- Deploy obligation: none
- Assertions changed: `sales-share.spec.ts`'s showcase step follows the carousel (review, Tests).
- Q1 ruled A (Claude, 2026-11-26): the contrast exception inside the side cards only (DESIGN-SYSTEM.md
  §11). Fixes `cc2d752`: side cards opaque, dimmed by a dark layer, the nearer on top (F1); the centred
  project kept in the address, so Back and a reload keep the place (F2); the ring was the focus ring
  (F3).
- Pedram's look (`c1a126e`): a landscape card, 420 wide, its 16:9 photo the cover's hero; 16:9
  small cards (L1); the switch on the title row, a smaller gap, the card's size following the window's
  height so 1280 by 720 shows it all (L2).
- Commits: `3ebd610` (feature), `cc2d752` (fixes), `c1a126e` (look fixes), `cf85978` (the 1280 by
  720 check picks Spanish again), the docs commits, the close `31a36a4` · Board 19 of 19 at `cf85978`, swapped e2e 59
  passed ×2 · CI: red at `31a36a4` (audit only; CH-004), green at `657f2a4`
- Review: docs/reviews/CH-002-003-review.md (break-reverts `CH-002-003-break-reverts.md`,
  screenshots `docs/reviews/CH-003-screenshots/`)
- Closed — Pedram's look done, all ok; push cleared by Pedram ("go", 2026-11-26). CH-002 and CH-003
  land together on `main` (fast-forward after CI is green).

### CH-002 — Sign out on a 401 only (TD-074) — Landed
- CI green at `657f2a4`, all five jobs: https://github.com/pedram-kh/prodmee-platform/actions/runs/45906987772. `main` fast-forwarded to the "CI green and close"
  commit after CI is green at it.
- Why: a sign-in check that got no answer (a page left while it was in flight, a dropped network)
  signed the person out (TD-074).
- What: `loadMe()` forgets the token on a 401 only; status 0 and 5xx keep it and the next page checks
  again. The router guard reads "signed in" from the stored token: never Sign in for a check with no
  answer, no loop. The `slate-tabs.spec.ts` workaround wait removed.
- Touched: `web/src/shared/auth/authStore.ts`, `web/src/router/index.ts`, tests · Migration: none ·
  Flag: none
- PROD-DATA RISK: NONE — web only
- Deploy obligation: none
- Tech debt: TD-074 closed.
- Commits: `6eb4d65` (feature), the docs commits · CI: green at `657f2a4`
- Review: docs/reviews/CH-002-003-review.md
- Closed — push cleared by Pedram ("go", 2026-11-26), with CH-003.

### CH-001 — Design system: icon hover and final polish — Landed
- Why: Claude's prompt "CH-001 — Icon hover, final polish and push clearance" (Pedram's icon hover;
  the CTO's last polish items). PROD-DATA RISK: none (web only; no file under `api/`, no
  migration). Look and motion only; Rule 0 holds, no §12 row added.
- Mode B. Stop-gate log: no translation key, schema, API field, route, permission or Sícala tool.
- What:
  - **Icon hover (`df8a474`):** icon-only buttons lift and grow on hover, press down; sidebar icons
    grow; transform only, 150 ms, none when disabled or under reduced motion (DESIGN-SYSTEM.md §8,
    `/_gallery`).
  - **One primary (`4d421fd`):** Post is the new Soft variant; "at most one filled primary per page"
    in §6.
  - **Titles (`263b82a`):** the old red-capitals titles outside the project page take the H4 title
    (Members, Sícala panel and settings, My profile, share dialog, the client one-pager).
  - **Stage bar (`85f1681`):** on phones no scrollbar and an edge fade, as the tab row (one shared
    `edgeFade.ts` and `.pm-edge-fade`).
  - **§11 (`5f5a024`):** the stage → phase mapping written down.
  - Board 19 of 19 at `5f5a024`, both orders (`CH-001-polish-gate-board*.txt`).
- Assertions changed: none; new ones only (`iconMotion.spec.ts`; `slate-tabs.spec.ts` Post Soft,
  one primary, the phone's stage bar).
- Tech debt: none new.
- Review: `CH-001-review.md` §10. Break-reverts: `CH-001-polish-break-reverts.md`. Screenshots:
  `docs/reviews/CH-001-screenshots/polish/`.
- Closed — Pedram's last look done; push cleared by Pedram ("go", 2026-11-25). All CH-001 parts land
  together on `main` (fast-forward after CI is green).
- CI green at `788f301`, all five jobs: https://github.com/pedram-kh/prodmee-platform/actions/runs/45708323457. `main` fast-forwarded to the "CI green and close"
  commit after CI is green at it.

### CH-001 — Design system: Pedram's look (findings W1–W3, F1–F3) — Landed
- Why: Pedram looked at part 5 (2026-11-25); Claude's prompt "CH-001 — Pedram's look: findings and
  fixes" adds the CTO's own findings from the screenshots. PROD-DATA RISK: none (templates, CSS,
  tests). Rule 0: nothing removed; every action, accessible name and data-test kept; two moves added
  to DESIGN-SYSTEM.md §12 (the checklist accordion, the phone's icon-only Edit and Archive).
- Mode B. Stop-gate log: new translation keys (`slate.checklist.phaseDone`, `slate.people.heading`)
  and one value changed (`slate.links.title`, "Links · {count}" → "Links", the count now a caption);
  labels only. No schema, API field, route, permission or Sícala tool.
- What:
  - **W1 (`37101ea`):** every page fills the width; form pages (route meta `form`) keep 1,120; the
    `wide` meta removed (now the default); Overview's paragraphs capped at 72ch.
  - **W2 (`517823e`):** the tab row draws no scrollbar; when cut it fades at the cut edge (`data-cut`)
    and keeps the open tab clear of the fade.
  - **W3 (`614a8db`):** the checklist as an accordion; the stage's phase open at first (idea and
    packaging → development, delivered → delivery); the choice kept across tabs; no storage.
  - **F2 (`863892f`):** the project page's section titles in the H4 style, counts as captions.
  - **F1 (`0e87181`):** Share with client is the one primary button.
  - **F3 (`3604dc2`, TD-073, Pedram: A):** Edit and Archive icon-only on phones; an icon-only
    button's label is also its tooltip.
  - **Tests (`9c87759`, `cc3bed5`):** `slate-tabs.spec.ts` "Pedram's look" (desktop at 1920 and
    1280, phone) and the external's read-only accordion in the audiences test; `cc3bed5` made the
    fade check settle (one failure on unchanged code, explained; TD-035 note) and asserts the row's
    `scrollbar-width: none`.
  - Board 19 of 19 at `cc3bed5`, both orders (`CH-001-look-gate-board*.txt`).
- Assertions changed: `people.spec.ts` "People · 2" → the title and `people-count` "2" (F2).
  Geometry: none changed; new ones only.
- Tech debt: TD-073 closed; TD-075 (an open tab Sícala changed); TD-074 routed to CH-002; TD-035
  note.
- Review: `CH-001-review.md` §9. Break-reverts: `CH-001-look-break-reverts.md`. Screenshots:
  `docs/reviews/CH-001-screenshots/look/`.

### CH-001 — Design system, part 5: the project page with tabs — Landed
- Why: the project page was one long column; Pedram approved the page with tabs (DESIGN-SYSTEM.md
  §11, `docs/design/project-page.png`). Plan `CH-001-part5-plan.md`, cleared 2026-11-25 (P1–P7 = A,
  conditions C1–C5). Rule 0: nothing removed, hidden, shortened or merged; the moves are §12's.
- Mode B. Stop-gate log: one Mode A trigger hit and recorded as a deviation: new translation keys
  (`slate.project.tabs.{label, overview, people, talent, distribution}`, `slate.project.stageBar`),
  labels only. No schema, API field, route, permission or Sícala tool.
- What:
  - **Step 1 (`fbcd43b`):** ten tabs, each shown by today's flags; the open tab is `?tab=` on the
    existing route, replaced (P6 = A); panels mount when first opened and stay mounted (C2); a tab
    opened again reloads its sections and the project quietly (C1).
  - **Step 2 (`32f85fa`):** the header card (cover, format and genre, title, stage pill, archived
    pill, co-production line) and the eight-stage bar, display only (P2 = A); the notices above it
    (P1 = A); Overview in two columns: the story, internal notes and comments (P7 = A) in the main
    column; Details (no Origin, P4 = A), the full checklist (P5 = A) and the links in the 360 panel.
    Found on the way: the tab row widened phone pages; the orb covered a short page's last button
    (the shell's content now scrolls its end clear of the orb); the links form wraps.
  - **Step 3 (`59679d4`):** Sícala's Open button opens the section's tab (`shortlist` → Talent) and
    focuses it (C3).
  - **Step 4 (`83e2373`, `e4cf5fa`, `3fba58d`):** `slate-tabs.spec.ts` (the address, the keyboard, axe on every
    tab, C1, C2, each of the five audiences); a hidden tab is dropped from the address; the tab's
    focus ring drawn inside the tab. The first board run at `e4cf5fa` was stopped: the spec, then
    `project-tabs.spec.ts`, ran before specs that count seeded state; renamed (`3fba58d`). It also
    surfaced TD-074 (an aborted sign-in check signs out; not changed, a ruling is asked).
- Assertions changed: `slate.spec.ts` the title in `project-header` (was `one-pager`);
  `slate-sicala-tools.spec.ts` the Open button lands on `?tab=budget` with the tab focused (was the
  plain address). Tests that reached a section by scrolling open its tab first (30 openings in six
  specs, listed in the review); the audiences test also checks hidden tabs are absent.
- Translation diffs: the six keys above (EN, ES). API-shape diffs: none.
- Tech debt: TD-073 (phone top bar: Archive over the bell), TD-074 (an unfinished sign-in check
  signs out); TD-035 note (part 5's failures, all explained).
- Board: 19 of 19 at `3fba58d`, both language orders (`CH-001-gate-board.txt`, `-swapped.txt`).
- Review: `CH-001-review.md` (parts 0–5). Screenshots: `docs/reviews/CH-001-screenshots/part5/`.

---

### CH-001 — Design system, part 4: components and shell — Landed
- Why: every shared component and the app's frame in the design system's look (Pedram accepted part
  3, 2026-11-24). Rule 0: nothing a screen shows is removed, hidden, shortened, merged or moved.
- Mode B, visual only. Stop-gate log: the Mode A triggers were checked before each item; none was hit
  (no schema, API, route, permission, Sícala tool or translation key; `Tab.count` is an optional field
  of a component's own type, unused yet).
- What:
  - **Item 0 (`640ca49`):** Sales columns at least 248 (then 244, item 2), Inter "+N", the applied
    style on the Sales filters; and a part 3 regression fixed: the column body's negative side margin
    pushed the last column 4px past the board.
  - **1a (`59e1f29`) controls:** canvas fill, 1px border, radius 8, focus on accent-text with the
    2px ring; labels in Caption strong; errors with an icon; checkbox 18 (radius 4, a white check on
    the accent); switch 32 by 18.
  - **1b (`391fb25`) status:** `status.ts`, the ONE table (each status the app shows, its tone and
    label); `PmBadge` draws a status as a pill (dot, word, 15 % tint) and anything else as a chip;
    Sícala's own marks use the ai tone. `status.spec.ts`; tokens.spec.ts checks every tone at AA on
    its tint.
  - **1c (`2ba0686`) surfaces, 1d (`169e565`) overlays, 1e (`a1ffd03`) tabs, table and page header,
    1f (`e037923`) text and the gallery.**
  - **Item 2 (`1033181`) the shell:** sidebar 280, nav items 44, top bar 65 on its own fill, content
    padding 32, Team and Activity full width; Sícala's panel and proposal card; the centred pages.
- Assertions changed (where the prompt changes the design): `sales-share.spec.ts` every column at
  least 244 and six fit at 1920 (part 3: at least 256); `slate.spec.ts` the conflict test drags at
  1920 (at 1280 the Financing column's middle is now off screen).
- Rulings (CH-001 part 4): the Projects list's Stage filter moves under "More filters" (Pedram: A, his
  P2-05 rule; DESIGN-SYSTEM.md §12), so its bar fits one line at 1280 px in both languages
  (`slate-filters.spec.ts`: the list's bar is the Board's; the More panel holds Stage on the list;
  `people.spec.ts`: "More filters · 4"). The accent is not a status tone: pitch In review info,
  Negotiation warning; a user's Disabled neutral (`status.spec.ts`). New test: at 1280 px a card
  reaches an off-screen column by the Move menu and by the keyboard (`slate.spec.ts`). The
  ERR_NETWORK_CHANGED run recorded under TD-035. The gallery's numbered labels show sample values.
  Accepted: the conflict drag at 1920, Sales columns 244, avatars 32, the toast's position, no drop
  area.
- Translation and API-shape diffs: none.

---

### CH-001 — Design system, part 3: the board — Landed
- Why: the board and the Sales pipeline in the design system's look (Pedram approved the mockup,
  `docs/design/board.png`, and chose option A for the column width, 2026-11-24). Rule 0: nothing a
  screen shows is removed, hidden, shortened, merged or moved.
- Mode B, visual only. Stop-gate log: before each item the Mode A triggers were checked; none was hit
  (no schema, API, route, permission, Sícala tool or translation key).
- What:
  - **Item 0:** done in `c44fc30` (button and control heights from the control tokens, TD-006's
    picomatch exception removed, the document corrected to the app).
  - **Item 1 (`44755a8`), the project card:** the system's card with a 2px accent line; the cover
    flush to the card's edges (its fade, walk fix W2, kept); a label row (accent dot, format and genre
    in the accent, Coprod as a neutral chip, the ⋯ button round 28px on accent-subtle); the owner
    company; the title 15/20 600; the hook; an inset strip with the people and the budget; the
    progress. `ProjectCard.spec.ts`: every field of today's card, in today's order.
  - **Item 2 (`419ea7c`), the columns (option A):** at least 256px, growing (gap 20); sideways
    scrolling inside the board, never the page; no box around a column; the stage as a pill (its
    tone at 15 %, AA checked); the empty placeholder dashed; phone columns 256.
  - **Item 3 (`ee844cd`), the filter row:** the applied-chip style; the search at most 360 wide;
    "N shown" at the far right in Inter. The Spanish row at 1280 px had stopped fitting one line
    since part 2 (14px text, 8px gaps): the selects take the buttons' text size, People and More
    filters the selects' side padding, the search's minimum is 152 so its hint stays whole.
  - **Item 4 (`98de87a`), the Sales board:** the same column rule and style; each pitch in the card
    frame, every field in today's order.
- Geometry assertions changed (where the prompt changes the design): `support.ts` the budget on its
  own line right-aligned to the inset strip (was the link's edge); `slate.spec.ts` at 1920, 1440 and
  1280 every column at least 256, the board scrolls sideways, the page does not (was: at 1920 all
  eight inside, no sideways scroll); `sales-share.spec.ts` every column at least 256 (was: at 1920
  all six fit).
- Translation and API-shape diffs: none.
- Screenshots: `docs/reviews/CH-001-screenshots/` (the board at 1440 and 1920, desktop EN; the board
  on phone ES; the Sales pipeline).

---

### CH-001 — Design system, part 1 — Landed
- Why: Pedram adopted a design system for every screen (2026-11-24): dark, flat, one red accent,
  Inter, the 4px scale. Part 1 is the document and the token values; components, the shell, the
  board card and the project page's tabs come in later parts, each after Pedram has looked.
- Mode B (PROCESS.md §3), visual only. Stop-gate log: before each item the Mode A triggers were
  checked; none was hit (no schema, API, route, permission, Sícala tool or translation key). 0c would
  have been a dependency change and was not made.
- What:
  - **Part 0 (`a465807`):** TD-070 closed (both language orders pass); `main` = `39f085e` written
    where it was still "pending"; 05-SECURITY's last "Staging chunk"; 00-MASTER-ARCHITECTURE §9
    Sícala as built in phase 2; foundation docs re-dated at the phase 2 close.
  - **Part 1 (`7f6155e`):** `docs/DESIGN-SYSTEM.md` (one fact corrected: the font families),
    `docs/design/` (the two reference screens), CLAUDE.md §1, KB-INDEX, 02-CONVENTIONS.
  - **Part 2 (this):** `tokens.css` takes the document's dark values under the existing names (the
    "Token map", DESIGN-SYSTEM.md §14); new tokens `--bg-topbar`, `--status-neutral`,
    `--status-neutral-glow`, `--r-xl`, `--fs-h1`, `--fs-display`, `--ls-chip`; `tokens.spec.ts`
    checks the new values, AA for every text pair (with white on the accent and the accent as text
    on the active nav fill), no size below 10.5px, spacing on the 4px scale. TD-071 (the light
    theme).
- Translation and API-shape diffs: none.
- **Part 2 rulings (this commit's follow-up):** the new values made every medium button 42.9 px and
  one-line inputs and selects 46 px (padding plus the label's line past the 40 px minimum), so
  `sales-share.spec.ts` "Clear the same height" failed by 2.89 px. Fixed in the component, the test
  unchanged: `PmButton` and the one-line controls (`control.css`) take their height from the control
  tokens (40; small 32, `--control-h-sm` 30 → 32) with no vertical padding; icon-only buttons stay
  square; every control in the filter rows measured 40.0 px. TD-006: the picomatch exception removed
  (GitHub withdrew GHSA-fc5q-39xc-vjpf on 2026-11-18). DESIGN-SYSTEM.md v1.1, corrected to the app
  (Rule 0): the sidebar head keeps the company's logo or name; Auto-fill stays on the Edit page; the
  shared-project panel on the People and partners tab (an approved move); phone navigation stays a
  drawer; the top bar keeps today's content (no search, TD-072; no theme toggle, TD-071); one
  breakpoint, 760 px.
- Screenshots: `docs/reviews/CH-001-screenshots/` (board, project page, Projects list, Team, Sales,
  the Sícala panel; desktop EN and phone ES).
- Built on `39f085e` (`main`, phase 2 closed).

---

### P2-06 — Sícala's Slate tools and whole-document reading — Landed
- Why: Sícala proposes the changes people ask for on Slate (each a card they confirm), reads whole
  PDFs as text when it can, says what reading costs, and transcribes scans on request.
- What:
  - **`Tool::authorize()`** before the card and again at confirm (D-C1); the card stored with the
    run (`summary`, Pedram's ruling on C6); the stream's `tool.status.link` for `open_page`.
  - **Seventeen write tools** through the routes' own rules, policies and actions: project fields,
    stage, checklist, comment, link, people (several projects in one card), a chat file filed,
    a cover from a PDF page, buyer, pitch and its status, budget line, talent (an AI suggestion at
    Potential, C8), talent status, distribution contact; plus `open_page` (TD-047 closed).
    Partners with edit write through S7; never pitches, buyers, budget or distribution.
  - **PDF reading in the worker** with poppler-utils (D-C4's limits: argument list, empty
    environment, timeout, memory and output caps): pages, whole text, scanned and mixed (C7).
  - **Text routes and caps** (400k/500k characters), the cost note before a message and before
    auto-fill (TD-061 closed); **transcription** of scans in 12-page batches, checked against the
    cap and recorded as usage with `document_id`.
  - **Files in the chat** (`sicala_attachment`, `sicala_conversation_files`): the paperclip, only
    the sender sees them, pruned after 30 days unless filed.
  - **A cover from a PDF page**: thumbnails and the cover editor's picker.
  - tenancy v2.7; 05-SECURITY (poppler); TD-067.
- Touched: `api/app/Domain/Sicala` (core, chat files, transcriptions), `Slate/Sicala/Tools`,
  `Platform/Documents` (poppler), `Slate` (cover from a page, sales, budget, shortlist helpers);
  `web/src/doors/slate`, Sícala panel, settings, i18n; Dockerfile and CI (poppler-utils),
  `smoke-image.sh`; e2e `slate-sicala-tools.spec.ts`; fixtures `long-script.pdf`, `scanned.pdf`,
  `protected.pdf`.
  Migrations: `2026_11_20_100001`–`100003` (structure only) · Flag: none · Package: poppler-utils
  (system, image and CI).
- Walk: walk 1 (2026-11-24) passed except F1; walk 1 fixes `773778b` (F1 chat file ids in every
  turn's context, F2 card row order, F3, F4 short search hint, F5 suggestions never a card, C8).
  F1 re-check passed. Live-ai run 1: 12 passed, 2 failed (auto-fill, DC-3); diagnosed without a key
  in `7a88ba1` (the two tests now explain themselves; TD-069). Run 2 (the two): L1 the deck's text
  ran off the page, L2 not the script's project (test faults), L3 the files list read as what Sícala
  can read (`filesToFile`), L4 no scan badge or Transcribe on decks (Pedram's ruling); fixed in
  `f7998c5`. The whole live-ai group at `2b08634`: 14 passed (117 assertions), 38.5 s (Pedram,
  2026-11-24; 35 calls, US$0.00724 on Haiku 5.5); TD-069 closed. Closed — approved; push cleared by Claude; CI green at `fd2664a`
  (https://github.com/pedram-kh/prodmee-platform/actions/runs/45363735354); `main` fast-forwarded to
  the close commit after CI is green at it (TD-008).
- Review: `P2-06-review.md`. Gate board 19 of 19 at `f7998c5`; break-reverts 18 (C1–C18, all fail).
- Built on `74fd541` (`main`, fast-forwarded after CI was green at it: https://github.com/pedram-kh/prodmee-platform/actions/runs/44662904023).

---

### P2-05 — A project's depth: budget, shortlist, pre-production, production, video, notify — Landed
- Why: a project carries its production work in one place: money, talent, pre-production,
  production documents, screeners and the people to notify, each seen only by the audience it is
  for.
- What:
  - **Budget plan:** departments and lines (budgeted, spent) in any of nine currencies, minor units
    summed by the server; standard departments; linked pre-production costs. Partners read it.
  - **Talent shortlist** by category with a status menu; partners with edit add through S7.
  - **Pre-production:** four lists with costs (an external sees no costs; a partner never sets one,
    C4) and four document folders (contracts hidden from externals).
  - **Production documents:** dailies (dated) and shooting plans (one current, pinned or newest);
    removal by owners and admins.
  - **Post and delivery:** viewing links, documents and MP4/MOV screeners up to 5 GB uploaded in
    parts and played for the company and partners (15-minute URLs, access checked again).
  - **Distribution list and notify:** a draft in the person's own mail program, BCC; nothing sent.
  - **Storage quota** per company (TD-059 closed): checked before any upload is signed; settings
    card; the console sets it.
  - tenancy v2.6, pii-map v2.1, 03-DATA-MODEL v2.1, 05-SECURITY v1.8; TD-027 extended, TD-063, TD-064.
- Touched: `api/app/Domain/Slate` (budget, shortlist, pre-production, media, distribution,
  documents' sections and pinning), `Platform` (multipart video, storage quota, prune, CORS),
  `Tenancy` (currency exponent, quota setting), `Admin`; `web/src/doors/slate`, settings, admin,
  i18n; CSP and `smoke-web.sh`; e2e `slate-depth.spec.ts`, `web/scripts/make-sample-video.mjs`.
  Migrations: `2026_11_19_100001`–`100005` (structure only) · Flag: none · Package: none.
- Walk: passed (Pedram, 2026-11-20). Walk fixes `44d4df4`: the filter bars on one line with a
  More filters menu (F1), compact shortlist rows (F2), document visibility an allowlist per audience
  (R1), CI's e2e limit 30 minutes and its system packages cached (R3).
- Review: `P2-05-review.md`: closed — approved by Claude at `a31627d`; CI green at `f11bd47`
  (https://github.com/pedram-kh/prodmee-platform/actions/runs/44660801255); `main` fast-forwarded to the close commit after CI
  is green at it (TD-008). Gate board 19 of 19 at `44d4df4`;
  break-reverts 15 + 3 (R1a, R1b, B12c re-run, all fail).
- Built on `baf1a18` (`main`, fast-forwarded after CI attempt 2 was green: https://github.com/pedram-kh/prodmee-platform/actions/runs/44431018142).

---

### P2-04 — Sales, share links, showcases — Landed
- Why: a company sells its slate (pitches to buyers) and shows projects to clients outside the
  platform, safely, with no account and nothing internal exposed.
- What:
  - **Sales** in the Slate door: Pipeline (six statuses; drag, keyboard, menu; searchable filters),
    Buyers, Showcases. Owners and admins see every pitch, a member those of their projects;
    externals and partners nothing (QA2, QA3, D-A6).
  - **Share with client:** one live link per project; documents off until turned on (C1); expiry;
    copy, preview, new link, stop; a view count and the last time only (QA8).
  - **Showcases:** several projects behind one link, in the order chosen.
  - **Public pages** `/share/<token>`, `/s/<token>`, `/s/<token>/<project>`: read inside the owner
    company, read-only (setter S8), through an explicit allowlist (D-A1); 60 requests a minute, 20
    misses per 10 minutes; `no-store`, `noindex`; one "no longer available" page (D-A4); no person
    token or `X-Company` sent (C3).
  - "Client-visible" and "Internal" badges on document sections (QA5).
  - Design system: `PmCombobox` (searchable single and multi-select), `PmTabs` `fill` and
    `#actions`, `PmDialog` `busy`, `FilterBar`. `i18n:check` also fails on keys the code uses that
    the locales lack.
  - TD-062 re-pointed (DA-T15).
- Touched: `api/app/Domain/Slate` (buyers, pitches, share links, showcases, `PublicPages`, public
  resources and controller), `Support/Tenancy` (setter S8), `Tenancy` (`Companies::branding`);
  `web/src/doors/slate`, `web/src/public`, `web/src/shared/design-system`, i18n,
  `web/scripts/i18n-check.ts`; e2e `sales-share.spec.ts`; docs (tenancy X6a, X6b, S8; pii-map;
  03-DATA-MODEL; 05-SECURITY C3; PROCESS v1.3 and CLAUDE.md, the "before a walk" rule).
  Migrations: `2026_11_18_100001`–`100005` (five new tables, structure only) · Flag: none ·
  Package: none.
- Review: `P2-04-review.md`. Board 19 of 19 at `79bbe6f`; break-reverts BR1–BR18.
- Walk (Pedram, `6880ed1`, 2026-11-18, desktop EN): S1–S10, L1–L17, W1–W7 passed. Walk fixes
  F1–F8 (`d35a5be`): board 18 of 19 (an e2e STOP); break-reverts BW1–BW10.
- Re-walk (Pedram, `b8ffe1a`, 2026-11-19): steps 1–12 passed, desktop EN and phone ES. Re-walk
  fixes `85341db`: G1 (add button on the tab row), the STOP proved (Create pressed before the
  format list arrived; the dialog now waits), R1 (no project id on the share page), R2 and R3
  (tests). Board 19 of 19; break-reverts BX1–BX8.
- Approved by Claude at `17c4f67`; push cleared, Pedram's go.
- CI green at `f2feacb` (https://github.com/pedram-kh/prodmee-platform/actions/runs/44429599709). At `baf1a18` the first attempt was cancelled (the e2e job's 15-minute limit, after an 8.5-minute package install); attempt 2 green (https://github.com/pedram-kh/prodmee-platform/actions/runs/44431018142); `main` fast-forwarded to `baf1a18` (TD-008).

---

### P2-03 — Documents, cover, auto-fill, Sícala attachments — Landed
- Why: a project's pitch deck, scripts, bible, budget and files live with it; Sícala and auto-fill
  read them; each audience sees only what it may, and documents served as uploaded are safe
  without a virus scanner until the Staging phase.
- What:
  - **Documents** in five collections: upload (presigned POST), rename, move up and down, remove
    (soft, 30 days); open (PDF and images) or download through 60-second links on demand.
  - **Content checks:** a type allowlist per collection; first bytes at confirm; structure in the
    worker (PDF trailer; ZIP directory read in plain PHP with C7's refusals; no macros or encryption);
    the checked type and disposition forced.
  - **Audiences:** externals never see budget documents (list, link, Sícala); partners see all;
    a partner with edit uploads through setter S7 and removes only its own.
  - **Cover** through the image path (card 640 × 280, hero within 1,600 × 900) on the card and the
    one-pager.
  - **Auto-fill**: a queued job on the new `ai` queue reads up to three documents and suggests the
    empty fields, validated; internal people only; counted in the cap.
  - **Sícala reads documents**: references stored, blocks built and access checked at every turn;
    C1's budgets; C2's order; the `documents.not_sent` event; a partner's turn in the partner's cap.
  - Activity: six events, both logs for a partner. TD-028 re-pointed to the Staging phase; TD-048
    and TD-050 closed; TD-059.
- Touched: `api/app/Domain/Platform` (Documents, upload pipeline, Files, activity events), `Slate` (documents,
  cover, auto-fill, policy, resources), `Sicala` (Attachments, DocumentBlocks, OneShot, TurnRunner,
  SystemPrompt); config `files`, `slate`, `sicala`, `queue`, `horizon`;
  `contracts/sicala-stream-events.json`; `web/src/doors/slate`, `web/src/shared/sicala`, i18n; e2e
  `slate-documents.spec.ts`; docs (tenancy v2.3, pii-map v1.9, 03-DATA-MODEL v1.8, MIGRATION-PLAN
  v1.4, 05-SECURITY v1.5). Migrations: `2026_11_16_100001`–`100003` (structure only) · Flag: none ·
  Package: none · Horizon: a new `ai` supervisor.
- Review: `P2-03-review.md` (draft). Gate board 19 of 19 at `e71a4de`; break-reverts 21, 20 failed
  at first, BR7 survived (a second layer refused) and fails after `e71a4de`'s test change.
- Walk (Pedram, `3ff68af`, 2026-11-17): D1–D14, C1–C4, A1, A3, S1–S3, S5–S8, phone, Spanish passed.
- Rulings R1 (Word, PowerPoint and Excel read as text), R2 (live-ai not run; the walk is the
  evidence), R3 (paperclip in P2-06).
- Walk fixes `344a40e`:
  - W1 `OfficeText` (plain PHP, limits, no DTD);
  - W2 the cover fades;
  - W3 toasts pause for a mouse hover only, and sit above the phone's Sícala composer;
  - W4 formatted Sícala replies (escape first; TD-057 closed).
- W5 reported (TD-060).
- Gate board 19 of 19 at `344a40e`; break-reverts 15 of 15.
- Re-walk (Pedram, `d58798a`): RW2–RW10 passed. Re-walk fixes `87c97ef`:
  - X1 the "Suggested by Sícala" look;
  - X2 what auto-fill read and why the rest was not;
  - X3 no repeated text;
  - X4 long text cut at 200,000 characters, 400,000 a turn;
  - X5 120 PDF pages.
- Break-reverts 12 of 12.
- The board at `87c97ef` was red, 18 of 19: npm audit, GHSA-fc5q-39xc-vjpf (picomatch, high, no
  fix published). Ruling A with conditions: a listed exception until 2026-12-01 with
  `npm run audit:check` in the board and CI (`320d656`, TD-006). Board 19 of 19 at `320d656`.
- Q-W5: wait for Staging (TD-060). Push held for Claude's clearance and Pedram's go.
- Second re-walk (Pedram, `52dfb1b`, 2026-11-18): RX1–RX7 passed. TD-061 added.
- CI red at `4df9f1b` (https://github.com/pedram-kh/prodmee-platform/actions/runs/44198773957): a product race. With no company stored, a page's requests went out
  before the company was chosen.
- Fixed in `ebed584` (the guard chooses the company first) and `78a6912` (a session end forgets the
  company store). TD-062 added.
- CI green at `24a0275` (https://github.com/pedram-kh/prodmee-platform/actions/runs/44210208825); `main` fast-forwarded (TD-008).

---

### P2-02 half 2 — Co-productions — Landed
- Why: a company co-produces a project with another company, the owner keeping control, without
  either seeing the other's rows beyond that one project.
- What:
  - **Partner code** (owners and admins) and **invitations** by code, read or edit; an unknown code
    creates nothing (10 attempts an hour); a pending invitation shows only C9's fields and never
    names the company until accepted (P6).
  - **Accept, decline, leave** by the partner's owners and admins; **change access, remove** by the
    owner's. Archiving keeps the partnership read-only (C5); a suspended owner's projects leave the
    partner (C8).
  - **The partner's board and project:** "Coprod" and the owner's name; read partners see creative
    fields, budget and people; edit partners also write (fields, checklist, links, stage,
    comments), each write through setter S7 with the grant re-read (C2); never notes, origin or
    emails. The partner puts its own members on a shared project (P16 = B).
  - **Logs:** partnership events in both companies' logs; a partner's write in the owner's log with
    `as_company_id` and in the partner's own (P13 = B, walk G2; X5f).
  - **Walk fixes:** People grouped by company (G1); the new card (G3); notifications open in the
    recipient's company (G4); `apiFetch` never rejects (the unhandled-error warnings).
  - **Review fixes:** R5 a 2xx with an unreadable body is a failure; R6 `as_company_id` only inside
    S7; R7 an external opening the board's address is sent to Projects.
  - TD-053 closed (the co-production filter); TD-058 recorded.
- Touched: `api/app/Domain/Slate` (PartnerAccess, PartnerWrite, partnerships, partner people,
  policy, resources, tools), Tenancy (`CurrentCompany::asPartner`, partner codes, activity),
  Platform (activity, notification types); `web/src/doors/slate`, `web/src/api/http.ts`,
  notifications, activity, i18n; e2e `slate-coproduction.spec.ts`; docs. Migrations:
  `create_company_partner_codes_table`, `create_project_companies_table`,
  `create_partner_project_members_table` (structure only) · Flag: none · Package: none
- Decisions recorded (Pedram, 2026-11-16): P13 changed to B (both logs); **live-ai ruling**:
  automated Sícala tests keep the recorded replies, a chunk's real-API evidence is Pedram's walk
  (a Sícala step for each tool the chunk changes, on his dev server against the real service), and
  the live-ai group is run by Pedram only when Sícala's core changes (streaming, proposals, usage
  recording), as the kickoff says (`PROCESS.md` §3, `07-TESTING.md`).
- Walk (Pedram, `d9941d4`): H1–H24 passed; G1–G4 fixed in `606cfc9`; re-walk passed; H25 walked
  2026-11-16, passed. Live AI: H24 against the real service, passed; the live-ai group not run for
  half 2, by the ruling.
- PROD-DATA RISK: NONE — no environment exists; three new empty tables; no migration writes a row
- Deploy obligation: none
- Review: approved with conditions by Claude at `2327a18`; review fixes `f385183`; closed —
  approved. Push cleared by Claude at `4104000`, Pedram's go
- Commits: `8f78765`, `49be30d` (addendum, rulings), `7708e13` … `4c460b4` (S7–S13), `821f117`,
  `d9941d4` (review draft), `606cfc9`, `2327a18` (walk fixes), `f385183` (review fixes), `P2-02:
  half 2 review and close` (`4104000`, docs), `10b7eb7` (CI fix: the card's row wraps; the geometry
  check with a wider font), `ae074db` (docs), `P2-02: CI run recorded and close` (docs) · Gate board:
  19 of 19 exit 0 at `f385183` and at `10b7eb7` · CI: **red** at `4104000` (the card check at
  1440 px, the runner's fonts), https://github.com/pedram-kh/prodmee-platform/actions/runs/43783482686; **green** at `ae074db`, https://github.com/pedram-kh/prodmee-platform/actions/runs/43785948088

### P2-02 half 1 — Project access: members and externals — Landed (half 1)
- Why: members and externals should see only the projects they are on, and externals only what
  they need, before co-productions (half 2) share projects across companies.
- What:
  - **Who sees a project:** owners and admins all; members and externals the projects they are on;
    the creator is on it. One rule (`ProjectAccess`) for routes, the binding, the policy, Sícala
    and the context; `audience()` fails closed (R1).
  - **Externals read-only**, without internal notes, budget, origin or comments (left out by the
    server; their origin and budget filters ignored); Projects list, no Board (Pedram's ruling).
  - **People on a project:** owners and admins add an active member or external of the company and
    remove them; the person added is told (in-app, email EN/ES while `mail.outbound` is on); the
    notification opens the project (R2); activity names the person (F3).
  - **Cards and list** show four people and "+N"; **the people filter** (AND) for everyone.
  - **Sícala** follows the same rule; for an external the hidden fields are left out (F6).
  - TD-053 half closed (people filter); TD-057 (Markdown in the Sícala panel) recorded.
- Touched: `api/app/Domain/Slate` (access, people, query, tools), Tenancy (activity resource,
  `CurrentCompany` user id, `company:add-member`), Platform (notification type, activity events),
  lang; `web/src/doors/slate`, notifications, activity, i18n; e2e `slate-people.spec.ts`; docs.
  Migration: `create_project_members_table` (structure only) · Flag: none · Package: none
- Decision recorded (Pedram, 2026-11-15): externals keep the Projects list and get no Board (P2-01
  P7; prototype 1511, 1588–1597).
- Walk (Pedram, `8c2e0a7`, `P2-02-walk.md`): F1, F3, F6 fixed with R1 and R2 in `P2-02: walk fixes
  (half 1)`; F2 a walk-list correction; F4 = DX1 and F5 = DX2 diagnosed as no defect; F7 → TD-057.
  Re-walk at `827c0d6` passed. Live-ai: 5 passed, 19 calls, US$0.00188.
- PROD-DATA RISK: NONE — no environment exists; one new empty table; no migration writes a row
- Deploy obligation: none
- Review: approved by Claude; re-walk passed (Pedram, 2026-11-15); push cleared by Claude at
  `c1d0e18`, Pedram's go. Half 1 closed; half 2 (co-productions) not built, its addendum next
- Commits: `6804843` … `fe836a7` (inventory, plan, S1–S6), `8c2e0a7` (review draft), `3d3870f` (walk
  fixes), `ddc9374`, `827c0d6` (gate board at the walk-fix commit), `c1d0e18` (half 1 review and
  close, docs), `P2-02: half 1 CI run recorded` (docs) · Gate board: 19 of 19 exit 0 at `ddc9374` ·
  CI: green at `c1d0e18`, https://github.com/pedram-kh/prodmee-platform/actions/runs/43729056029

### P2-01 — Projects, the stage board, checklist, comments and links — Landed
- Why: the first chunk of phase 2 (Slate): producers keep their development slate in Prodmee.
- What:
  - **Projects** (company-owned): create, edit, the one-pager page, archive and restore (owners and
    admins); the list with search and filters; one visibility rule (`ProjectAccess`) that P2-02
    narrows.
  - **The board:** eight stages; move by drag, keyboard (announced) or the ⋯ menu (the phone's
    way); a stage move names its `from` stage and the database applies only the first of two
    simultaneous moves (`409 stage_conflict`, shown and announced); every move in the activity log.
  - **Checklist** (27 items, who and when), **internal comments**, **links**.
  - **Formats and genres:** 8 and 24 built-in codes (EN/ES) plus each company's own, by composite
    keys, never free text (C7).
  - **Sícala:** `search_projects` and `get_project` (read), the project on screen in the context.
  - **TD-052 closed** (both forms, seven console pages); Company settings' direct-load defect (F1).
- Touched: `api/app/Domain/Slate` (new), Sicala (context, prompt, request), Platform (activity
  events), Tenancy (activity labels), lang, six migrations; `web/src/doors/slate` (new), admin pages,
  settings, nav, router, i18n, tokens, `PmLiveRegion`; `contracts/slate-meta.json`; docs.
  Migrations: `create_company_project_formats_table`, `create_company_project_genres_table`,
  `create_projects_table`, `create_project_checklist_items_table`, `create_project_comments_table`,
  `create_project_links_table` (structure only) · Flag: none · Package: none
- Decisions recorded (Pedram, 2026-11-15): phase 2 in six chunks; **A14** — no staging in phase 2,
  staging its own phase before phase 5 at the latest (twelve tech-debt rows re-pointed; phase 3 and 4
  exits).
- Walk (Pedram, `4ee1005`, `P2-01-walk.md`): F1–F8 fixed in `P2-01: walk fixes` — the board fills
  the viewport (width and height), one control height in the filter row, "Projects" highlighted on
  a project page, back button by origin, format and genre each under its name (F6, a defect), the
  keyboard hint, and "Account disabled" on the Team page (F8, phase 1 behaviour found in the walk).
  Live-ai: 5 passed, US$0.00195.
- PROD-DATA RISK: NONE — no environment exists; new empty tables; no migration writes a row
- Deploy obligation: none
- Review: approved with conditions by Claude; re-walk passed (Pedram, 2026-11-15)
- Commits: `e37be63` … `dbb90cf` (feature), `4ee1005` (docs), `664f687` (walk fixes), `3241c69`
  (walk gate board and screenshots), `b2fe66e` (review and close), `P2-01: CI run recorded` (docs) ·
  CI: green at `b2fe66e`, https://github.com/pedram-kh/prodmee-platform/actions/runs/43675890685
- Review: docs/reviews/P2-01-review.md

### Phase 0 and phase 1 (P0-00 to P1-07)
Moved unchanged to `docs/reviews/change-log-history.md` (repository only) on 2026-11-26 (CH-003
housekeeping, C1): the change log was too long for the Project snapshot.
