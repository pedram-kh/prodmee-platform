# Tenancy contract

Status: v3.8 · 2026-12-10 (LEGACY-02: X8b `legacy:files-copy` under S3; `files:prune` reads `legacy_id_map` in each company; no new setter, no bypass) · v3.7 · 2026-12-09 (LEGACY-01: X8 filled in, `legacy:import` under S3; X6b reads `legacy_id_map` for an old showcase link (M5); `legacy_id_map` scope C) · v3.6 · 2026-12-08 (P4 walk fixes Z4, written before its code: X15, the read-only staging offer report) · v3.5 · 2026-12-07 (P4 run 3, written before its code: `content_list_options` scope P, the content door of Sícala personal with no company and its tools on the writer's own rows and X1, the producer's Sícala tools in S1/S5 without X13, V4e inside S10's existing project row) · v3.4 · 2026-12-06 (P4 run 2, written before its code: S10 names its files and its two further uses, the freeze of a competing offer on an exclusive accept and the pause and resume of open offers when the writer withdraws and publishes again; X1 adds the open-offer count that keeps a story's status; X14 new, an admin's unpublish and republish pause and return a story's open offers inside each company (S6 extended)) · v3.3 · 2026-12-06 (P4 content marketplace, written before the code: `writer_profiles` U, `stories` and `story_documents` P, the four company tables C; X1 and X2 filled in, X13 new, setter S10 new) · v3.2 · 2026-12-06 (CH-011 X3: `task_assignees` scope C, the task's people; `tasks:copy-assignees` under S3; written before the code) · v3.1 · 2026-12-01 (CH-010: tasks, task_comments, events, event_invitees, calendar_feeds scope C; X12 the subscribe link's lookup; S9 the feed reader, read-only; written before the code) · v3.0 · 2026-11-30 (CH-009 F11a: `projects:production-type` under S3. CH-008: `groups`, `group_members`, `project_groups` scope C; "on the project" defined once in `OnProject`; X5b amended for the owner's groups on a shared project; no new setter or cross-tenant read. CH-007 ruling B: X7b names `staging:seed`) · v2.9 · 2026-11-29 (docs catch-up: the P3 tables as built, `greenlight_quadrant_scores` in place of the dropped `greenlight_quadrants`) · v2.8 · 2026-11-27 (P3: the greenlight tables, scope C; no new setter or cross-tenant read) · v2.7 · 2026-11-20 (P2-06 C-S1: Sícala's write tools under the routes' rules and S7, the chat files `sicala_conversation_files` scope C, `place_file` into a partner's project under S7, transcription and covers from a PDF page in the owner company; written before their code) · v2.6 · 2026-11-19 (P2-05 B-S1: the depth tables, scope C; X5b and S7 extended for them, the storage quota read; written before their code) · v2.5 2026-11-18 (P2-04 A-S4, A-S6: X6a names its one write, the view counter after S8; v2.4 A-S1: public share and showcase pages, X6a, X6b and setter S8, written before their code) · v2.3 2026-11-16 (P2-03 S1: project documents and the cover, X5b and S7 extended, written before their code) · v2.2 2026-11-16 (P2-02 half 2 close: the X5 and S7 rows checked against the code, their test names corrected, S7's re-read names the person, X5c the People list's companies; v2.1 walk G2: X5f, the partner's own log names its shared projects; v2.0 2026-11-15 P2-02 half 2: co-productions, setter S7 and X5a–X5e, written before their code; v1.9 P2-02 half 1: `CurrentCompany` carries the member's user id; `project_members` is scope C; no new cross-tenant read; v1.8 P2-01: the Slate tables, scope C, no new cross-tenant read; v1.7 P1-07 walk F4: X7b also says which companies block disabling an account; v1.6: the platform admin console, X7a–X7e and setter S6, written before their code) · Owner: Claude (CTO)

## Contract

1. Every company-owned table has `company_id not null` (`03-DATA-MODEL.md`, scope **C**), and an index
   that starts with it.
2. Company-owned models use `BelongsToCompany`; queries without a current company throw
   (`NoCurrentCompany`). Creating a row fills `company_id` from the current company and refuses a
   different one (`CompanyMismatch`); `company_id` never changes after creation.
3. The current company is set only by the setters listed below.
4. `withoutGlobalScope(s)()` and raw SQL on company tables are allowed only in the files listed in the
   allowlist below, each with a test.
5. Responses for resources outside the user's reach are `404`. A missing, malformed, unknown,
   not-a-member, disabled-membership or suspended-company `X-Company` is
   `403 company_access_denied`.

6. **A model hook is not a wall** (P1-02 review F1). Every write path of a company-owned model goes
   through `App\Support\Tenancy\CompanyBuilder`, which does not rely on model events:
   - `insert`, `insertOrIgnore`, `insertGetId`, `insertOrIgnoreReturning`, `upsert` (and
     `fillAndInsert*`, which call them) fill each row's `company_id` from the current company,
     refuse a different one, and throw `NoCurrentCompany` without a current company;
   - `insertUsing`, `insertOrIgnoreUsing`, `updateOrInsert` and `updateFrom` are refused (their rows
     cannot be checked);
   - `update`, `increment`, `decrement`, `incrementEach`, `decrementEach` and an upsert's update list
     refuse `company_id`.

   A model saved without events (`saveQuietly`) still writes through this builder.
7. **Quiet writes and builder escapes** (`saveQuietly`, `createQuietly`, `updateQuietly`,
   `deleteQuietly`, `forceCreateQuietly`, `restoreQuietly`, `withoutEvents`,
   `unsetEventDispatcher`, `setEventDispatcher`, `flushEventListeners`, `toBase`, `getQuery`,
   `newQueryWithoutScopes`) appear in `app/` only in the files listed under "Write paths" below.

8. **No optional company** (P1-04, P1 = A). A row is owned by a company (`company_id` not null) or by
   a person, never optionally both: a domain that needs both gets two tables sharing one
   implementation (`company_files` and `user_files`; the rule for later tables is in
   `03-DATA-MODEL.md` §4). A reference to a company that does not own the row is named for its role
   (`as_company_id`, `about_company_id`) and never scopes.

   **As built in P1-05:**
   - `company_activity` is scope C (`BelongsToCompany`, fail-closed). Every row is written by
     `Platform\Services\Activity` inside the current company: a request's (S1), a command's
     `runAs` (S3) or the accept action's (S4).
   - `account_activity`, `notifications` and `notification_preferences` are scope U (`user_id`).
     A notification names the company it is about in `about_company_id`, which never scopes. A
     person's notifications are read by `user_id` only, with no current company.
   - `platform_activity` and `features` are scope P.
   - No new cross-tenant read. Notification text resolves company names by id from `companies`, a
     platform table, through `Tenancy\Services\Companies::names`.

   **As built in P1-06 (Sícala):**
   - `company_ai_conversations`, `company_ai_messages`, `company_ai_tool_runs`,
     `company_usage_events` and `company_api_keys` are scope C (`BelongsToCompany`).
   - Their personal twins (`user_*`) are scope U; `ai_model_prices` is P.
   - A Sícala stream's body runs after the middleware has cleared the company, so it re-enters the
     verified company (setter S5).
   - The context message lists the person's own companies through the switcher's query (X10). No
     new cross-tenant read.

   **As built in P2-01 (Slate):**
   - `projects`, `project_checklist_items`, `project_comments`, `project_links`,
     `company_project_formats` and `company_project_genres` are scope C (`BelongsToCompany`).
   - The child tables refer to their project by (`company_id`, `project_id`) →
     `projects(company_id, id)`, and a project to a company format or genre by (`company_id`,
     `*_option_id`) → the option's (`company_id`, `id`): the database refuses a row that points
     into another company (`SchemaTest`).
   - Which of its company's projects a person sees is one rule, `Slate\Services\ProjectAccess`
     (P2-02 narrows it to per-project access). A project outside it, or of another company,
     answers 404.
   - No new cross-tenant read.
   - Walk F8: the member list (and Sícala's `list_team_members`) also says whether each member's
     **account** is disabled (`accountDisabled`), read from `users` (a platform table) through
     `Identity\Services\Accounts::summaries`, as the names and emails already were. Only for those
     the member-list rule allows (owners, admins, members); only the current company's members.

   **P2-03 (documents):** `project_documents` is scope C (`BelongsToCompany`); it refers to its
   project by (`company_id`, `project_id`) → `projects(company_id, id)` and to its file by
   (`company_id`, `file_id`) → `company_files(company_id, id)`, and `projects.cover_file_id` by
   (`company_id`, `cover_file_id`) → `company_files(company_id, id)`: the database refuses a link or
   a cover in another company (`DocumentsSchemaTest`). `added_as_company_id` names the partner
   company for its role and never scopes (contract 8). A partner's reads are X5b; its writes S7.
   Sícala and auto-fill run in the person's own company (a partner's turn is recorded and capped in
   the partner company, C4) and read a shared document only through X5b.

   **P2-05 (depth):** `budget_plans`, `budget_categories`, `budget_items`, `talent_candidates`,
   `prepro_items` and `distribution_contacts` are scope C (`BelongsToCompany`). Each refers to its
   project by (`company_id`, `project_id`) → `projects(company_id, id)`; a category to its plan and an
   item to its category by (`company_id`, `*_id`) → the parent's (`company_id`, `id`): the database
   refuses a row that points into another company (`DepthSchemaTest`). `added_as_company_id` names a
   partner company for its role and never scopes (contract 8). A partner's reads are X5b; its writes
   S7. The distribution list is never read or written for a partner (DB-7 = A). The storage quota
   (D-B6, C5) is counted inside the owner company: a partner's upload under S7 is the owner's file and
   counts against the owner's quota. No new cross-tenant read.

   **P2-06 (Sícala's Slate tools and whole-document reading):** every Sícala write tool calls the
   same action as its API route, as the person, inside the person's current company, after the
   route's policy (`authorize()` before the card and again at confirm, D-C1). A partner with edit's
   tool write runs through **S7** exactly as the route does (`update_project` without origin or
   notes, `move_project_stage`, `set_checklist_item`, `add_project_comment`, `add_project_link`,
   `place_file`, `set_project_cover`, the shortlist tools); the tools that write people, pitches,
   buyers, the budget or the distribution list are never offered to a partner. The chat-file link
   table `sicala_conversation_files` is scope C (`BelongsToCompany`): it refers to its conversation by
   (`company_id`, `conversation_id`) → `company_ai_conversations(company_id, id)` and to its file by
   (`company_id`, `file_id`) → `company_files(company_id, id)`, so the database refuses a link into
   another company (`ChatFilesTest`); a row is read only for the conversation's owner (the
   conversation's own rule). Chat files exist in company conversations only. `place_file` into a
   project of the person's own company copies the file inside that company. Into a **partner's**
   project (DC-4 = B): the chat file is read in the partner's own company (its own row, before S7
   is entered); inside S7 a new `company_files` row of the **owner** is created from a server-side
   copy of the object, with `uploaded_by` the partner person and `added_as_company_id` the partner,
   and is processed again by the worker in the owner company; no row of the partner is written
   inside S7 and no row of the owner is read outside it. A document's extracted or transcribed text
   is stored next to the owner's object (`<key>/text`) with its facts in that file's `meta`, written
   only by the worker in the owner company; a transcription is started only by the owner company
   (members who may manage the project's documents), and its usage row is the starting company's.
   Thumbnails and the cover from a PDF page are rendered by the worker in the owner company (a
   partner with edit sets the cover through S7, the job queued in the owner company). No new
   cross-tenant read.

   **P3 (Greenlight):** the ten greenlight tables (`greenlight_committee_members`, `greenlights`,
   `greenlight_intake`, `greenlight_approvers`, `greenlight_votes`, `greenlight_quadrant_scores`,
   `greenlight_quadrant_documents`, `greenlight_checklist`, `greenlight_notes`, `greenlight_events`)
   are scope C (`BelongsToCompany`). `greenlight_quadrants` (one shared score per quadrant) was
   dropped by `2026_11_27_100002_per_person_quadrant_scores` (the P3 walk, D1–D7) and replaced by
   `greenlight_quadrant_scores`: one row per pipeline, quadrant and person, referring to its pipeline
   by (`company_id`, `greenlight_id`) → `greenlights(company_id, id)` (cascade) and to its person by
   `user_id` → `users` (null on erasure, "Deleted user"), like a vote; not to the membership. A
   pipeline refers to its project by (`company_id`, `project_id`) → `projects(company_id, id)`;
   every child row to its pipeline by (`company_id`, `greenlight_id`) → `greenlights(company_id, id)`;
   a committee seat and an approver to the person's membership by (`company_id`, `user_id`) →
   `company_user(company_id, user_id)`; a quadrant document by (`company_id`, `project_document_id`) → `project_documents(company_id, id)`: the database refuses
   a row that points into another company or at a non-member (`GreenlightSchemaTest`). **No new setter,
   no cross-tenant read, no S7:** a pipeline is read and written only inside its own company. A partner
   (its own company's scope never holds the owner's rows), an external and a client never reach it
   (P4 = A; `GreenlightIsolationTest`). The `greenlight` document collection is listed for the internal
   audience only (`ProjectAccess::DOCUMENT_COLLECTIONS`).

   **CH-008 (groups):** `groups`, `group_members` and `project_groups` are scope C
   (`BelongsToCompany`), each with an index that starts with `company_id`. A person in a group refers
   to their membership by (`company_id`, `user_id`) → `company_user(company_id, user_id)` (cascade:
   leaving the company leaves its groups); a group on a project refers to both by (`company_id`,
   `project_id`) → `projects(company_id, id)` and (`company_id`, `group_id`) → `groups(company_id, id)`:
   the database refuses a row that points into another company (`GroupTenancyTest`). **"On the
   project" has one definition**, `api/app/Domain/Slate/Services/OnProject.php` (C4): a
   `project_members` row, or a live group of the project's company on the project whose
   `group_members` row is the person's, with an **active** membership of that company as owner, admin
   or member (read in the same query: a removed group, a disabled membership or a role changed to
   external gives nothing through a group, C1–C2). `ProjectAccess`, `PartnerAccess` and Greenlight's
   recipients use it; an arch test fails if another file reads `project_members` or `project_groups`
   to decide access (`OnProjectArchTest`). **No new setter, no new cross-tenant read:** a group never
   reaches another company's project (P8 = A); for a shared project, X5b's read of the owner's people
   now includes the owner's groups on that project (X5b amended).

   **CH-010 (tasks and calendar; rows written before the code):** `tasks`, `task_comments`,
   `events`, `event_invitees` and `calendar_feeds` are scope C (`BelongsToCompany`), each with an
   index that starts with `company_id`. A task's assignee, an invitee and a feed's owner refer to their
   membership by (`company_id`, `user_id`) → `company_user(company_id, user_id)` (a task's assignee
   **set null on that column only** when the membership goes; an invitee and a feed cascade); a task or
   an event refers to its project by (`company_id`, `project_id`) → `projects(company_id, id)`; a
   comment to its task and an invitee to its event inside the company: the database refuses a row that
   points into another company (`TaskSchemaTest`, `EventSchemaTest`). Who sees a task or an event is the
   project's rule (`ProjectAccess`, `OnProject`) for project rows; a personal event (no project) is
   seen only by its creator and its invitees, never by owners or admins (K1). Never an external or a
   partner company's people (T7). **New:** the subscribe link's lookup X12 and the read-only setter S9
   (below); no other cross-tenant read.
   **CH-011 X3 (several assignees; written before the code):** `task_assignees` is scope C
   (`BelongsToCompany`), one row per task and person (unique), indexes leading with `company_id`. It
   refers to its task by (`company_id`, `task_id`) → `tasks(company_id, id)` (cascade) and to the
   person's membership by (`company_id`, `user_id`) → `company_user(company_id, user_id)` (cascade:
   a person who leaves the company leaves their assignments). The database refuses a row pointing into
   another company (`TaskSchemaTest`). `tasks.assignee_id` is no longer read or written (TD-103).
   No new setter and no cross-tenant read.
   **P4 (content marketplace; written before the code, run 1's first commit):**
   - `writer_profiles` is scope **U** (`user_id`, unique): the writer persona. `stories` and
     `story_documents` are scope **P** (the writer's own works, owned through `writer_id`; no
     `company_id`); a story's files are the writer's `user_files` (collection `story_document`).
   - `story_access_requests`, `story_interest`, `offers` and `offer_messages` (run 2) are scope **C**
     (`BelongsToCompany`): each company's rows about a story are that company's. Composite keys with
     `company_id`; indexes lead with `company_id`, except the writer's lookups by `story_id`, which run
     only through X1 and X2.
   - The writer's routes (`/me/writer`, `/me/stories…`, `/me/offers…`, `/me/requests…`) run with
     **no current company** (`X-Company` is ignored; the routes are outside the company group). They
     read the writer's own U and P rows by `user_id` / `writer_id`, and a company's rows only through
     X1 and X2; they write into a company only inside setter S10.
   - The producer's routes (`/content/…`) are inside the company group (S1) for internal roles only
     (owner, admin, member): never an external, never a partner (S7 is never entered for content),
     never a suspended company (S1 refuses it). A published story (`available`, `negotiating`,
     `optioned`) of an active writer whose account is not disabled is a platform-wide record (scope P),
     so Discover's read of `stories` is not cross-tenant; its gated materials are reached only through
     X13.
   - Sign-up (`/auth/signup`, flag `signup.open`) creates a `users` row and a `writer_profiles` row
     and nothing in any company (never a membership, never a platform admin).
   - A platform admin's Stories list (console) reads `stories` and `writer_profiles` (P and U) and
     never a company's content rows, gated materials or threads (X7 rule, `AdminArchTest`).

   **P4 run 3 (written before its code):**
   - `content_list_options` (the formats and genres writers choose from, V4) is scope P. Read by any
     signed-in person (`GET /content-lists`, the names and whether each is hidden or in use, `inUse`
     being an aggregate over published stories' codes, scope P); written only by a platform admin
     with the second factor (the admin console, X7 rule), each change recorded in `platform_activity`.
     No company row is read or written.
   - A deal's project (V4e) takes the story's format and genre as data: a code that is one of the
     Slate's built-ins as it is, otherwise `other` (the genre empty) and the names in the notes line.
     S10's allowed tables and rows are unchanged (the notes line is a field of its one `projects` row).
   - Sícala's content door (`/me/content/sicala/…`, the writer middleware) is personal: its
     conversations, messages and tool runs are the `user_ai_*` rows (scope U) with `door = content`,
     with **no current company**. Its tools read only the writer's own `stories` and `story_documents`
     (P, by `writer_id`), and offers and threads only through X1 (`WriterOffers`); they write only
     through the writer's own actions (`ManageStories`, `ManageStoryDocuments`). The context message
     in this door carries no companies and no current company (Q6). Writer tools are offered only in
     this door; producer tools only in the company door.
   - Sícala's producer tools (company door) run inside the current company (S1, S5) for owners,
     admins and members, never an external or a partner grant: Discover's published stories (P), the
     company's own `offers` and `story_access_requests` (C), and the writes through `RequestAccess` and
     `ManageOffers`. They never read a `story_documents` file row or a material's name (no X13 use).

   Company files: `CompanyFile` uses `BelongsToCompany`; its processing job declares its company
   (`RunsInCompany`); another company's upload or file answers 404
   (`api/tests/Feature/Tenancy/CompanyFilesTest.php`). Colleagues' profiles are read through the
   company route under the member-list rule, so externals are refused (C1,
   `MemberProfileTest.php`); no cross-tenant read is involved.

**Enforced by** `api/tests/Feature/Tenancy/TenancyArchTest.php`. It reads the **Files** columns of
both tables below. A file not listed there may not call `withoutGlobalScope(s)`, raw SQL that names a
company table, `runAs()`, `enterAsMember()`, or a quiet write or builder escape (contract 7).
`api/tests/Feature/Tenancy/WritePathsTest.php` proves contract 6.

## Who sets the current company

| # | Setter | How | Files | Test |
|---|---|---|---|---|
| S1 | `SetCurrentCompany` middleware (alias `company`) | From `X-Company`, after checking an active membership in an active company (X9); cleared when the request ends | `api/app/Domain/Tenancy/Http/Middleware/SetCurrentCompany.php` | `SetCurrentCompanyTest` |
| S2 | `WithCompany`, applied to **every** job through `Bus::pipeThrough` | The job's own `companyId()` (`RunsInCompany`), or explicitly **no company** for any other job. The previous value is restored afterwards, so a sync job never inherits the request's company | `api/app/Support/Tenancy/WithCompany.php` | `CompanyJobsTest` |
| S3 | `CurrentCompany::runAs($id, …)` in console commands | The command names its company explicitly. `files:prune` (P1-04 C2) lists company ids from `companies` (a platform table) and works inside each one in turn. `feature:set --company` (P1-05) records a company flag change inside that company. `sicala:prune` (P1-06) removes each company's deleted conversations inside that company. `projects:production-type` (CH-009 F11a) sets Co-production on each company's Proprietary projects that have an active partner, inside that company. `tasks:due-tomorrow` (CH-010 K5, hourly) tells each company's assignees about tasks due tomorrow where they are, inside that company (CH-011: each assignee once per task and due date). `tasks:copy-assignees` (CH-011 X3, one-off, `--dry-run`, `--limit`) copies each task's old single assignee into `task_assignees`, inside each company in turn. `staging:seed` (Staging S-02; staging only) works inside each of the two fictional companies it names (Lumen Pictures, Northlight Studio), one at a time. `legacy:import` (LEGACY-01, X8; local and production only) creates one company and writes every imported row inside it, through the models; it refuses a database holding any company it did not create | `api/app/Domain/Tenancy/Console/CreateCompanyCommand.php`, `api/app/Domain/Tenancy/Console/AddMemberCommand.php`, `api/app/Domain/Platform/Console/PruneFilesCommand.php`, `api/app/Domain/Platform/Console/FeatureSetCommand.php`, `api/app/Domain/Sicala/Console/PruneConversationsCommand.php`, `api/app/Console/Commands/StagingSeedCommand.php`, `api/app/Domain/Slate/Console/ProductionTypeCommand.php`, `api/app/Domain/Slate/Console/TasksDueTomorrowCommand.php`, `api/app/Domain/Slate/Console/CopyTaskAssigneesCommand.php`, `api/app/Console/Legacy/LegacyImporter.php`, `api/app/Console/Legacy/LegacyFilesCopier.php` | `CompanyCommandsTest`, `PruneFilesTest`, `FeatureFlagsTest`, `SicalaSettingsTest`, `StagingSeedTest`, `ProductionTypeCommandTest`, `TaskNoticesTest`, `CopyTaskAssigneesTest`, `LegacyImportTest`, `LegacyFilesCopyTest` |
| S4 | `runAs()` inside an allowlisted cross-tenant action, after it has validated access | Only the company of the row it has validated | `api/app/Domain/Tenancy/Actions/AcceptInvitation.php` | `AcceptInvitationTest` |
| S6 | An admin action that changes a company (P1-07, D4) | The console's create, suspend, reactivate, company-flag switch and (P2-05) storage quota write that company's own activity row (and notify its owners) inside the company the admin named; `company:create` and `feature:set --company` share the same actions, after `RequirePlatformAdmin` and the second factor. Only that company **P4 run 2 (X14):** a story's unpublish pauses each open offer on it, and its republish returns the offers that unpublish paused, inside each offer's company in turn (`runAs`); only `offers` and `offer_messages` rows of that story are written there, after they are re-read `FOR UPDATE` in that company | `api/app/Domain/Tenancy/Actions/CreateCompany.php`, `api/app/Domain/Tenancy/Actions/SetCompanyStatus.php`, `api/app/Domain/Tenancy/Actions/SetStorageQuota.php`, `api/app/Domain/Platform/Actions/SwitchFlag.php`, `api/app/Domain/Content/Actions/ModerateStories.php` | `AdminCompaniesTest`, `AdminFlagsTest`, `CompanyCommandsTest`, `FeatureFlagsTest`, `TenancyArchTest` |
| S7 | `CurrentCompany::asPartner($grant, …)` around one partner write (P2-02 half 2, P10, C1, C2) | Only after the grant was **re-read inside the write's transaction** (`FOR SHARE`, status `active`, the owner company active, the caller's company the partner, a partner member still on it; C2, C8). Every event the write records is recorded again in the partner's own log after S7 ends (walk G2), and `as_company_id` is accepted only inside S7, as the grant's partner company (review R6). For the closure it enters the **owner** company with `role() = 'partner'` (no internal check accepts it), keeps the person's membership id, user id and their role at the partner (`partnerRole()`), and exposes the grant (`partnerGrant()`); `ProjectAccess` then sees **only the granted project**. Nested `runAs` or `asPartner` is refused. Restored on exit. **P2-03:** a partner with edit's document upload (request and confirm), relabel, reorder and removal run inside it, so the `company_files` row and the `project_documents` link are the **owner's**, `uploaded_by`/`added_by` the partner person and `added_as_company_id` the partner (from `partnerGrant()`, never input); the processing job is queued in the owner company, never run sync inside S7. **P2-05:** a partner with edit adds, edits, reorders and removes `talent_candidates` and `prepro_items` (never a cost: `cost_minor` is refused with 403, C4) and uploads, relabels, reorders and removes its own documents in the new collections (a video included; it counts against the owner's storage quota, C5); never the budget plan (read only) or the distribution list. **P2-06:** a partner with edit's confirmed Sícala write runs inside it as the matching route does (the tools above); `place_file` into the shared project creates the owner's `company_files` row and `project_documents` link inside it from a copy of the partner's own chat file (read before S7, in the partner company), queued for processing in the owner company; `set_project_cover` from a shared PDF queues the render in the owner company | `api/app/Domain/Slate/Actions/PartnerWrite.php` | `PartnerSetterTest`, `PartnerWritesTest`, `ConcurrentPartnerWriteTest` |
| S8 | `CurrentCompany::asPublicReader($companyId, …)` around one public page read (P2-04, DA-T4, D-A1) | Only the company that owns the share link or showcase found by X6a. There is no user and no membership: `role() = 'public'`, `userId()` null, and **every write is refused** while it is set (`CompanyBuilder` throws on insert, update, increment, decrement, delete and force delete; a model save goes through the same builder). Nested setters (`runAs`, `asPartner`, `asPublicReader`) are refused inside it, and it cannot start inside S7. Restored on exit | `api/app/Domain/Slate/Services/PublicPages.php` | `PublicSetterTest`, `PublicPagesTest` |
| S9 | `CurrentCompany::asFeedReader($companyId, $userId, $role, …)` around one calendar feed read (CH-010 T6) | Only the company and the person that X12 found for the token, with the role their **active** membership has at that moment (owner, admin or member; anything else is refused before S9). The person's own visibility rules apply unchanged (access checked on every fetch, never baked into the link, T6a). **Every write is refused** while it is set (as S8); the link's `last_used_at` is written after S9 has ended (K3). Refused inside S7 and S8, and inside itself; nothing nests in it | `api/app/Support/Tenancy/CurrentCompany.php`, `api/app/Domain/Slate/Services/CalendarFeeds.php` | `CalendarFeedTest` |
| S10 | `CurrentCompany::asWriter($companyId, $userId, …)` around one writer write into a company (P4, run 2; Clearance Q1) | Only the company of the offer or request the write is about, **after** that row was re-read `FOR UPDATE` inside the write's transaction with its story's `writer_id` the caller's active writer profile and its state still open. `role() = 'writer'` (no internal check accepts it), `userId()` the writer, no membership. Writes allowed inside it: `offers`, `offer_messages` and `story_access_requests` rows of that one story; on an accept exactly one `projects` row (production type `proprietary`, the story's fields as data, `origin = content`, `story_id`), its first `project_members` row, and the activity rows; anything else is refused. The activity is echoed to the writer's account log after S10 ends (the S7 pattern). Nested setters are refused, and it cannot start inside S7, S8 or S9. **Run 2, as built:** the setter carries the story id; inside it every company-owned write is refused unless its table is one of `offers`, `offer_messages`, `story_access_requests`, `projects`, `project_members`, `company_activity`; an `offers` or `story_access_requests` row must be of that story, an `offer_messages` row of an offer of that story, a `projects` row must carry that story and only one may be created, a `project_members` row only for that project (CurrentCompany checks each model write; bulk writes check the table). Also entered, under the same re-read: (a) on an **exclusive** accept, once per competing open offer of the same story (each in its own company, re-read `FOR UPDATE`), to freeze it with a `freeze` message (Clearance Q1, P6); (b) when the writer **withdraws** a published story, once per open offer, to pause it the same way, and when the writer **publishes it again**, once per offer that withdrawal paused, to return it to `frozen_from` (Clearance Q2). On an accept the one read beyond the offer is the offer author's membership (active, internal) or else the company's first active owner, to choose the project's first person (P8) | `api/app/Domain/Content/Actions/WriterWrite.php`, `api/app/Support/Tenancy/CurrentCompany.php` | `WriterSetterTest`, `ConcurrentAcceptTest` |
| S5 | A Sícala stream's body (P1-06) | The body of a streamed response runs after the middleware has cleared the company. It re-enters exactly the company, membership and role that S1 verified for the same request, and clears them when the stream ends; a personal stream enters none | `api/app/Domain/Sicala/Stream/SicalaStream.php` | `ConversationsTest`, `SicalaTenancyTest` |

`api/app/Support/Tenancy/CurrentCompany.php` defines these methods and is the only other file
that may contain them.

**Partnership actions that write in both companies (P2-02 half 2).** Inviting, accepting,
declining, removing and leaving record the event in the owner's log and in the partner's log. The
second write runs inside the other company with `runAs` (setter S4: only the company of the
partnership row the action has just validated), in `api/app/Domain/Slate/Actions/ManagePartnerships.php`
(`PartnershipsTest`).


**The member's user id (P2-02 half 1).** With the company, `CurrentCompany` now carries the
verified member's **user id** (`userId()`), beside the membership id and role. It is set only where
the membership is set: by S1 (`enterAsMember`, after X9) and by S5 (a stream re-entering what S1
verified). `runAs` (S2–S4, S6) and `clear` set it to null. No setter is added. `ProjectAccess`
reads it to limit members and externals to the projects they are on; with no user id or no role,
the rule gives nothing, and `audience()` falls back to the most restrictive audience (review R1).
`project_members` is a scope C table under `BelongsToCompany`. **Half 1 adds no cross-tenant
read:** a person's projects are read inside the current company only; partner companies (X5) are
half 2.

## Write paths

Files allowed to use a quiet write or builder escape (contract 7).

| File | Why | Test |
|---|---|---|
| `api/app/Support/Tenancy/CompanyBuilder.php` | It is the guard: it hands rows it has checked to the base query builder (`toBase`) | `WritePathsTest`, `TenancyArchTest` |

## Cross-tenant allowlist

| # | Route / job | Reads | Why | Files | Test |
|---|---|---|---|---|---|
| X1 | Writer: my offers (P4, run 2) | `offers` and their `offer_messages` of any company, only where the offer's `story_id` is a story whose `writer_id` is the reader's active writer profile (joined in the same query; the story id never comes from input alone); the offering company's name from `companies` (P). Never another company row, never the company's members beyond the author's name (through Identity's `Accounts`) | The writer is the other party to the deal. **Run 2:** also the competing open offers of the writer's own story (ids and company ids, `FOR UPDATE`) for an exclusive accept's freeze and a withdrawal's pause (S10 then writes each inside its company), and the **count** of open offers on a story (no row, no company), read by the producer's offer actions to keep the story's status `available` / `negotiating` | `api/app/Domain/Content/Services/WriterOffers.php` | `WriterOffersIsolationTest` |
| X2 | Writer: requests and interest on my stories (P4, run 2) | `story_access_requests` of any company where the story's `writer_id` is the reader's (joined), with the requesting company's name and the requester's name; the **count** of `story_interest` rows per story (companies, no names) | The writer decides who sees the gated materials | `api/app/Domain/Content/Services/WriterRequests.php` | `WriterRequestsIsolationTest` |
| X3 | Crew: list open job postings | `job_postings` where `status = open` and `kind = crew` | Postings are published to crew | (phase 7) | (phase 7) |
| X4 | Crew: my applications | `applications` where `applicant_user_id = me` | The applicant is the other party | (phase 7) | (phase 7) |
| X5 | Co-productions (P2-02 half 2): split into X5a–X5f below. A partner never reads the owner company's rows except through these files, and only for a project an **active** grant gives it, while **the owner company is active** (C8) | — | Co-producing companies work on one project | see X5a–X5f | `PartnerReadsTest`, `PartnerSetterTest` |
| X5a | A partner's grant and the shared project | One `project_companies` row where `partner_company_id = current`, `status = active` and the owner `companies.status = active` (joined); for a partner **member**, also their `partner_project_members` row (the partner's own, scoped); then that one `projects` row (`company_id = owner`, `id = grant.project_id`); `FOR SHARE` inside a write's transaction (C2) | The `{project}` binding, the board and list, Sícala's tools | `api/app/Domain/Slate/Services/PartnerAccess.php` | `PartnerSetterTest`, `PartnerReadsTest` |
| X5b | A shared project's children | `project_checklist_items`, `project_links`, `project_comments` (partner with edit only), the project's `company_project_formats` / `company_project_genres` name, the owner's `project_members` (user ids) and their active role in the owner's `company_user`, **CH-008:** and the owner's `project_groups` of that project with their live `groups` and `group_members` (the same active-role rule, read together by `OnProject`), all `company_id = owner` and `project_id = grant.project_id`. **P2-03:** the project's live `project_documents` in the collections the audience may see (budget documents never for an external; partners see all; **P2-05:** the new collections, partners all of them), **P2-05:** the project's `budget_plans`, `budget_categories` and `budget_items` (read only, QB2 = B), `talent_candidates` and `prepro_items` (costs included), never `distribution_contacts`, and the `company_files` rows those links and `projects.cover_file_id` name (name, type, size, status, key, page count), `company_id = owner`; a download URL is signed only after that row was read for that audience | The project page, the card, `get_project`; P2-03 the documents list, a document's download URL, the cover, and Sícala reading a shared document | `api/app/Domain/Slate/Services/PartnerAccess.php`, `api/app/Domain/Tenancy/Services/Companies.php` (the roles: Slate reads memberships only through Tenancy's service), `api/app/Domain/Platform/Services/Files.php` (`documentsIn`: the owner's file rows, called by PartnerAccess only), `api/app/Domain/Slate/Services/OnProject.php` (CH-008: the one definition of "on the project"; for a shared project, the owner's people and groups on it, with their active role read in the same query) | `PartnerReadsTest`, `GroupAccessTest` |
| X5c | The owner's view of its partners | For the owner's own project: the partners' `partner_project_members` user ids and their active role in the partner's `company_user` (names and avatars on the People list, P12), and the partner companies' names (`companies`, a platform table) in the order they joined, for the People list's headings (walk G1); a partner's list names only the owner and itself | The owner sees who works on its project | `api/app/Domain/Slate/Services/PartnerAccess.php`, `api/app/Domain/Tenancy/Services/Companies.php` (the roles: Slate reads memberships only through Tenancy's service) | `PartnerReadsTest` |
| X5d | A partner's pending invitations | `project_companies` where `partner_company_id = current` and `status = invited`, the owner active; the project's **title** only and the inviter's name (C9) | The partner's owners and admins decide before anything is shared | `api/app/Domain/Slate/Services/PartnerAccess.php` | `PartnershipsTest` |
| X5e | A company code and the other company's managers | `company_partner_codes` by `code_hmac` (any company: the code names the company); the active owners and admins of the other company of a partnership (`company_user`), to notify them | Invite by code (D7); notifications both ways (P17) | `api/app/Domain/Tenancy/Services/PartnerCodes.php`, `api/app/Domain/Tenancy/Services/Companies.php` | `PartnerCodesTest`, `PartnershipsTest` |
| X5f | The partner's own activity log (walk G2, P13 = B) | For the current company's own rows about a partnership (subject `partnership`): `project_companies` where `partner_company_id = current`, `status` invited or active, the owner `companies.status = active`, joined to that one `projects` row (`company_id = owner`); the **title** only. Any other partnership has no title ("a project no longer shared"). The partner's row itself is written in the partner company after setter S7 has ended (no cross-tenant write) | A partner's people see their own writes on a shared project in their own log | `api/app/Domain/Slate/Services/PartnerAccess.php` (called by `CompanyActivityController`) | `PartnerWritesTest` (G2) |
| X6 | Public share and showcase pages (P2-04): split into X6a and X6b below. No session, no `X-Company`; a client reads only what X6b allows (D-A1, D-A3) | — | A company shares a project or a showcase with a client | see X6a–X6b | `PublicPagesTest` |
| X6a | The link or showcase by its token | One `project_share_links` row by `token_hash` (SHA-256 of the token; a malformed token never reaches the database), `revoked_at is null`, not expired; or one `showcases` row by `token_hash`, `deleted_at is null`, not expired; any company. Then that company's `status = active` (`companies`, a platform table). The one write: after S8 has ended, on a shown share page or showcase page (not a showcase's project page, not a document), that same row's `view_count + 1` and `last_viewed_at` (QA8; no IP, agent or place) | The client has no company to send; the token names the company | `api/app/Domain/Slate/Services/PublicPages.php` | `PublicLookupTest`, `PublicPagesTest` |
| X6b | What the client sees, inside setter S8 | In the owner company only (`company_id = X6a's`): the shared project, or the showcase's `showcase_projects` and their projects, each live (not archived); their creative fields through `PublicProjectResource` (D-A1); the cover's image URLs; the project's live `project_documents` in `pitch_deck` and `general` **without** `added_as_company_id`, only when the link or showcase has `share_documents` on, and their `company_files` rows; the company's name and logo; LEGACY-01 M5 (ruling Q13): for an old link's integer project id, that company's `legacy_id_map` row for the old project, then the same showcase check (an unknown id, or one not in the showcase, is the same 404). Nothing else is read | The client's page | `api/app/Domain/Slate/Services/PublicPages.php` | `PublicPagesTest`, `LegacyShowcaseLinkTest` |
| X7 | Platform admin console (P1-07): split into X7a–X7e below. Only these files read company-owned rows for the console; the console reads **about** companies, never **into** them (D3: no conversations, messages, tool runs, files, profiles, invitations, API keys, company activity or settings; `AdminArchTest`) | — | Operating the platform | see X7a–X7e | `AdminAccessTest`, `AdminArchTest` |
| X7a | Console: companies list and detail | `company_user` where `company_id in (:page)`: active member count per company, and the active owners (`user_id`, `role = owner`, `status = active`). Names from `users` (P) | A platform admin finds a company and sees who owns it | `api/app/Domain/Tenancy/Services/AdminCompanies.php` | `AdminCompaniesTest` |
| X7b | Console: a user's companies | `company_user` where `user_id = :user` (or `in (:page)`), joined to `companies (id, name, status)`: role and status per company, owned companies first; for each company it actively owns, whether another active owner exists in `company_user` (`lastOwner`, the X7c rule read without a lock; walk F4) | Before disabling an account, the admin sees which companies it affects and which ones block the disable. Also `staging:seed` (staging only, CH-007 ruling B): a seed owner's active owner memberships, any company status, so the seed finds its company by its owner, never by a name, and a suspended one is not created twice | `api/app/Domain/Tenancy/Services/AdminCompanies.php`; `api/app/Console/Commands/StagingSeedCommand.php` | `AdminUsersTest`; `StagingSeedTest` |
| X7c | Disabling an account: the last-owner rule (TD-021) | For each company where the user is an active owner: that company's row `FOR UPDATE`, then the count of its other active owners | A company must keep an owner, whoever disables the account | `api/app/Domain/Tenancy/Services/AdminCompanies.php` | `AdminUsersTest`, `UserCommandsTest` |
| X7d | Console: platform usage by company and model | `company_usage_events` where `created_at` in the month, grouped by `company_id, model`: calls, token sums, cost. Never `user_id` or `conversation_id` | Operating cost per customer (TD-038) | `api/app/Domain/Sicala/Services/PlatformUsage.php` | `PlatformUsageTest` |
| X7e | Console: one company's usage and flags | X7d for one `company_id`; that company's flag overrides from `features` (P) | The company detail page | `api/app/Domain/Sicala/Services/PlatformUsage.php` | `AdminCompaniesTest` |
| X8 | `legacy:import` command (LEGACY-01) | Writes into the import company only, under S3: the company it creates, or the one it created before (its `company` row in `legacy_id_map`); refuses any database holding another company. `users` are platform rows, matched by email or created. Reads `legacy_id_map` in that company to skip what is done. No new setter, no `withoutGlobalScope` | One-time import of the old platform (MIGRATION-PLAN) | `api/app/Console/Commands/LegacyImportCommand.php`, `api/app/Console/Legacy/LegacyImporter.php` | `LegacyImportTest` |
| X8b | `legacy:files-copy` command (LEGACY-02) | Reads the manifest's company (a platform `companies` row) and checks it is the import of that export (its `company` row in `legacy_id_map`), then works under S3 in that company only: its `company_files` rows by the manifest's ids, its `project_documents` and projects through the scoped models, `ProcessUpload` as for an upload. `files:prune` reads `legacy_id_map` inside each company it prunes (R3). No new setter, no `withoutGlobalScope` | The one-time file copy of the old platform (MIGRATION-PLAN §3) | `api/app/Console/Commands/LegacyFilesCopyCommand.php`, `api/app/Console/Legacy/LegacyFilesCopier.php` | `LegacyFilesCopyTest`, `PruneFilesTest` (R3) |
| X9 | `SetCurrentCompany`: the membership check on every company request | One `company_user` row where `company_id = X-Company` and `user_id = me` and `status = active`, and its company's `status` | It decides whether there is a current company, so it cannot run inside one | `api/app/Domain/Tenancy/Http/Middleware/SetCurrentCompany.php` | `SetCurrentCompanyTest` (P1-02) |
| X10 | `GET /api/v1/me/companies` (the switcher) | `company_user` rows where `user_id = me` and `status = active`, joined to active `companies` (id, name, role, and the logo's image URLs signed from `companies.logo_file_id` by key convention, so no `company_files` row is read across companies; P1-04) | The switcher lists the companies to choose from, before one is chosen | `api/app/Domain/Tenancy/Queries/MyCompanies.php` | `CompanyTest` "me/companies …" (P1-02) |
| X11 | `POST /api/v1/invitations/lookup` and `/accept` | One `invitations` row by `token_hash` (any company), then the inviter's `company_user` row in that company (C1). The accept write runs inside that company (setter S4) | The invitee is not a member yet, so there is no company to send | `api/app/Domain/Tenancy/Actions/FindInvitationByToken.php` | `AcceptInvitationTest` (P1-02) |
| X12 | `GET /api/v1/public/calendar/{token}.ics`, the subscribe link (CH-010 T6) | One `calendar_feeds` row by `token_hash` (SHA-256 of the token; a malformed token never reaches the database), any company; then that person's `users` row (active, not disabled), their `company_user` row in that company (active, role owner, admin or member) and the company (`companies.status = active`), and the company's setting that allows subscribe links (P8). Any miss: the same "not available" answer (status, body and headers identical, no hint why, T6c). The read itself runs inside setter S9 as that person | A calendar app has no session and no company to send; the token names both | `api/app/Domain/Slate/Services/CalendarFeeds.php` | `CalendarFeedTest` |
| X13 | A story's materials for a producer (P4; run 1: public; run 2: granted and deal) | One `story_documents` row of a **published** story (pinned to the story id of the route), then the `user_files` row it names (the writer's, scope U; status ready). A link is signed only when the document is `public`, or (run 2) the current company's `story_access_requests` row for that story is `granted` (read on **every** request; a revoke stops new links at once), or the current company holds an `accepted` offer on it. The link lives 60 seconds. A gated document's name is listed (with its lock) but its file row is never read without the grant; search never reads document names or text (Q4) | A producer opens what the writer shared | `api/app/Domain/Content/Services/StoryMaterials.php` (its one caller: `api/app/Domain/Content/Http/Controllers/DiscoverController.php`, which passes the current company) | `StoryMaterialsTest` |
| X14 | A platform admin unpublishes or republishes a story (P4 run 2; P10, Clearance Q2) | The ids and company ids of the story's offers that are open (unpublish) or that its unpublish paused (`frozen` with `frozen_reason = unpublished`; republish), pinned to the story id; nothing else of any company. Each company's rows are then re-read and written inside that company (S6) | Prodmee's unpublish must pause the deals in flight and its republish must give them back (Q2: a frozen offer always has a way out) | `api/app/Domain/Content/Actions/ModerateStories.php` | `ModerationOffersTest` |
| X15 | `staging:offer-report --run=` (P4 walk fixes Z4; staging and testing only, refused elsewhere) | One Sícala tool run by id (`company_ai_tool_runs`: tool, status, error code, company id, the story id from its arguments); that story's `status`; the story's `offers` of every company: id, status, exclusive, deal type, created at, and whether its company is the run's company (a yes/no, never another company's id or name). Prints ids, codes and dates only: no names, terms, notes or messages. Writes nothing | Pedram's walk Z4: which rule refused a Sícala offer on staging, read without opening the database | `api/app/Console/Commands/StagingOfferReportCommand.php` | `StagingOfferReportTest` |

Add a row before writing any new cross-tenant code.
