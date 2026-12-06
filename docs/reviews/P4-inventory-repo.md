# P4 inventory I2 and I3: what phase 4 can reuse, and what assumes a company

Read-only inventory, 2026-12-06. Checkout read: `/Users/pedram/Desktop/PROJECT/Gullio/prodmee-ch008`, branch
`chunk/ch-011-walk-fixes`, HEAD `950272f`; the 03-DATA-MODEL and pii-map cites re-checked at `a50e683` (CH-011 added 34 lines to 03-DATA-MODEL before §9).
Paths below are relative to that checkout.

---

## 0. What the foundation docs already decide for phase 4

| Decision | Where |
|---|---|
| Goal and exit: a writer and a producer complete a deal end to end, each from their own door | `docs/PHASES.md:146-157` |
| Content door = writer persona (`writer_profiles`). Writers and crew are platform users, not company users | `docs/00-MASTER-ARCHITECTURE.md:18`, `:32`, `:155-167` |
| Sign-up: "open sign-up for writers and crew behind a flag" | `00-MASTER-ARCHITECTURE.md:175-176`; flag `signup.open` (off, not built) `docs/feature-flags.md:21`; open question Q1 `docs/03-DATA-MODEL.md:501` |
| Stories are platform-level (P); offers, requests, grants and interest belong to a company (C), readable by the writer only through named routes | `00-MASTER-ARCHITECTURE.md:140-147` |
| The tables | `03-DATA-MODEL.md:392-408`: `writer_profiles` (U), `stories` (P), `story_co_writers` (P), `story_documents` (P), `story_access_requests` (C), `story_access_grants` (C), `story_interest` (C), `offers` (C), `offer_messages` (C) |
| Accept is one transaction: offer `accepted`, story `optioned`, open exclusive offers `frozen`, project created in the producer's company with `origin = content` and `story_id` | `03-DATA-MODEL.md:406-408` |
| Stories are visible to every company by default | `03-DATA-MODEL.md:503` (Q3) |
| Cross-tenant rows reserved: **X1** "Writer: list offers on my stories" (`offers`, `offer_messages` of any company where `story.writer = me`). **X2** "Writer: list access requests on my stories" (`story_access_requests` of any company). Files and tests are "(phase 4)" | `docs/security/tenancy.md:232-233` |
| Personal data: `writer_profiles.*`, `stories.*` (erasure: stories withdrawn and anonymised, deals kept with "Deleted user"); `offer_messages.note` (kept, contract record) | `docs/security/pii-map.md:114` |
| Sícala: per-door assistants; "A writer's Sícala cannot see company data"; the tool `content.make_offer` is named; making or accepting an offer is a confirmed proposal | `00-MASTER-ARCHITECTURE.md:206-227` |
| `projects.story_id` is not built yet (phase 4) | `03-DATA-MODEL.md:209` |

**Notes on these decisions**

- The data model's `files` table (one table, `03-DATA-MODEL.md:94`) was built as two: `user_files` and `company_files`.
- The data model's deal type ids `writing_fee` and `profit_share` are `commission` and `partnership` in the prototype.
- X1 and X2 do not cover what the writer also has to read and write:
  - X1 is a read row, but the writer must also **write** into a company's rows: an accept or counter message on `offers` and `offer_messages`, a grant into `story_access_grants`, and a project into the producer's company. That needs a write setter row (like S4 or S7), not only a read row.
  - X1 and X2 do not name the interest rows or the grants.

---

## I2. What phase 4 can reuse

### I2.1 Accounts and profiles (Identity)

| What exists | path:line | Use in phase 4 / gap |
|---|---|---|
| One account per email, no password, `status` invited/active/disabled | `03-DATA-MODEL.md:42-48`; `api/app/Domain/Identity/Services/Accounts.php:31-50` (`findOrInvite`) | A writer is a `users` row plus a `writer_profiles` row (a new table, scope U) |
| Shared public profile: display name, headline, photo, bio, availability, languages (6), skills (20), links, roles (5), locations (3), credits (50), visibility | `03-DATA-MODEL.md:73-80`; routes `api/routes/api.php:116-123`; `api/app/Domain/Identity/Http/Requests/UpdateProfileRequest.php:13,32,75` | Matches the prototype's writer profile almost field for field (prototype N6284-6345). The writer variant only changes labels and stats ("Content published", "Offers received") |
| Another person's profile is visible only if it is theirs or **public** (default `private`; `connections` refused until phase 5) | `api/app/Domain/Identity/Policies/ProfilePolicy.php:19`; `api/app/Domain/Identity/Http/Controllers/ProfileController.php:97-99` | A producer cannot see a writer's profile unless the writer makes it public. Onboarding must ask, or the story shows only the pen name |
| Sícala tools `get_my_profile`, `update_my_profile` offered in both "company" and "personal" | `api/app/Domain/Identity/Sicala/Tools/GetMyProfile.php:43-45` | Usable as they are in the writer's Sícala |

### I2.2 Files and document gating (Platform)

| What exists | path:line | Use / gap |
|---|---|---|
| Presigned upload, confirm, background check, then ready. Two owners per collection: `user` or `company` | `api/app/Domain/Platform/Services/FileCollection.php:12-44`; `api/app/Domain/Platform/Services/Files.php:45-105`; `api/app/Domain/Platform/Actions/RequestUpload.php:32-50` | Story documents belong to the writer (03 says `company_id` null for story docs) → a **user-owned document collection** such as `story_document` |
| Collections in config: only `profile_photo` is user-owned. `company_logo`, `project_cover`, `project_document` and `sicala_attachment` are company-owned. Document types: PDF, images, DOCX, XLSX, PPTX, Keynote, CSV, MP4/MOV | `api/config/prodmee/files.php:15-27`, `:31-84` | The type list and checks can be reused. **Gaps:** the user-file path stores no `original_name` (`RequestUpload.php:44-50`, company only), and the document check and text extraction have only run on company files so far |
| Video in parts (multipart upload) | `api/app/Domain/Platform/Actions/VideoUpload.php:46` | **Refuses any collection that is not company-owned.** Proof reels, pilots and screeners (prototype stages proof to completed) need it opened for a user collection |
| Storage quota: per company only | `api/app/Domain/Platform/Services/StorageQuota.php:14-47`; `RequestUpload.php:33-34`; `VideoUpload.php:53` | No per-person quota exists. A writer's uploads would be unlimited. Needs a ruling |
| Download URL, 60 seconds, inline only for PDF and images | `Files.php:214` | Reuse for gated documents after a grant check |
| Reading another company's file rows through one pinned method | `Files.php:198-208` (`documentsIn`, X5b) | The pattern for "a producer reads a writer's gated document after a grant": a method pinned to the story, called only by the access service |
| Audience-based document lists (project documents per audience; partners; externals never see budget) | `docs/security/tenancy.md` X5b (`:238`); P2-03 | The model for public versus gated: decide visibility on the server before signing a URL |
| Public page reads `share_documents` only when switched on | `tenancy.md` X6b (`:245`) | Same shape as "gated unless granted" |
| Sícala reads documents by reference (extracted text, page images) | `Files.php:229-260` (`documentBytes`, `documentText`) | The writer's Sícala could read the writer's own story documents (a user-owned scope) |

### I2.3 Notifications

| What exists | path:line | Use / gap |
|---|---|---|
| `Notifications::notify(type, recipientId, actorId, ?aboutCompanyId, data)`, written after commit; mail per preference | `api/app/Domain/Platform/Services/Notifications.php:20-44` | Works for a writer as recipient (`aboutCompanyId` is nullable) |
| Types are an enum: membership, co-production, greenlight, tasks, events | `api/app/Domain/Platform/Services/NotificationType.php:8-50` | New types needed: offer received, countered, revised, accepted, declined, withdrawn, frozen; access requested, granted |
| `/me/notifications`, unread count, preferences: always the person's own, no company | `api/routes/api.php:141-146` | Reusable as they are |
| Web: opening a notification's target selects the notification's company and asks with `X-Company` | `web/src/shared/notifications/notificationTarget.ts:61-71`, `:95-109` | A writer's "offer received" names the producer's company, but the writer is not a member there. The target must open the writer's offer page with no company |

### I2.4 Activity log

| What exists | path:line | Use / gap |
|---|---|---|
| `Activity::company(...)`: needs a current company | `api/app/Domain/Platform/Services/Activity.php:50-55` | Producer actions: offer made, revised, withdrawn; access requested |
| `Activity::account(event, userId, actorId, props)` | `Activity.php:74-78` | Writer actions with no company: story published, grant, counter, accept |
| `Activity::platform(...)` | `Activity.php:80-83` | Platform-level story events |
| The partner-echo pattern: a write recorded in one company's log, then echoed in another's after the setter ends (S7, walk G2) | `Activity.php:19-48` | The model for an accept recorded in the producer company's log and the writer's account log, with no cross-tenant write |
| Company activity page: owners and admins only | `api/routes/api.php:193` | — |

### I2.5 Sícala: doors and the tool registry

| What exists | path:line | Use / gap |
|---|---|---|
| A tool is a class with schema, rules, risk, `doors()`, `allowed()`, `authorize()`, `summary()`, `run()`; registered with the `sicala.tools` tag | `api/app/Domain/Sicala/Services/Tool.php:22-60`; `api/app/Domain/Sicala/Services/ToolRegistry.php:14-70` | Marketplace tools (search stories, request access, propose an offer) and writer tools fit this |
| `doors()` returns only `'company'` or `'personal'`; `ToolContext::door()` is "company" when there is a company id, otherwise "personal" | `Tool.php:36-37`; `api/app/Domain/Sicala/Services/ToolContext.php:27-30`; `ToolRegistry.php:38-41` | **There is no "content" (writer) door.** A writer's Sícala today runs as "personal". A door value is needed so writer tools are offered only to people with the writer persona |
| Proposals: writes are stored and confirmed (confirm/reject routes) | `api/routes/api.php:136-137`, `:184-185`; `00-MASTER-ARCHITECTURE.md:225`, `:246` | The prototype's `set_field` and `set_visibility` apply at once (prototype U18). Here they become proposals |
| Personal conversations exist (`/me/sicala/...`, no company), with their own usage | `api/routes/api.php:127-140`; `api/app/Domain/Sicala/Support/ScopeResolver.php:18-24` | The base for the writer's Sícala |
| `open_page` tool (company only) | `api/app/Domain/Slate/Sicala/Tools/OpenPageTool.php:66-68` | The prototype's `open_story`, `open_offers` and `open_market_story` map to an open-page tool. The writer's needs a personal-door version |
| Every existing tool is grouped by domain (`Slate`, `Greenlight`, `Identity`, `Tenancy`) | `api/app/Domain/*/Sicala/Tools/` | A new `Content` domain registers its tools the same way (architecture §5: `Content` domain, `00-MASTER-ARCHITECTURE.md:118`) |

### I2.6 The door switcher (web)

| What exists | path:line | Gap |
|---|---|---|
| `type Door = 'slate' \| 'content' \| 'crew'`; `useDoors()` returns `['slate']` only when the person has a company, otherwise `[]` | `web/src/shared/layout/useDoors.ts:5-14` | Add `content` when the person has a writer profile (from `/me` or a new endpoint) |
| `DoorSwitcher` renders only with two or more doors; the buttons have **no click handler** | `web/src/shared/layout/DoorSwitcher.vue:8-32` | Needs routing and a "current door" |
| The sidebar passes `current="slate"` (fixed) | `web/src/shared/layout/SidebarContent.vue:39` | — |
| i18n keys `shell.doors.content` exist; the gate tagline still reads "One platform · three doors" | `web/src/i18n/en.json:206-228` | — |

### I2.7 Tenancy rows and setters to build on

| Item | path:line | Relevance |
|---|---|---|
| X1, X2 reserved for phase 4 | `docs/security/tenancy.md:232-233` | Fill in files and tests; extend (see section 0) |
| S4: `runAs()` inside an allowlisted cross-tenant action after validating access (invitation accept) | `tenancy.md:193`; `api/app/Domain/Tenancy/Actions/AcceptInvitation.php:47`, `:65` | The model for a writer's accept, counter, decline or grant written into the producer's company |
| S7: `asPartner` re-reads the grant `FOR SHARE` inside the write's transaction | `tenancy.md:195`; `api/app/Support/Tenancy/CurrentCompany.php:146` | The model for re-checking the offer, and locking the story, inside the accept transaction (freezing the competing offers) |
| S8 and S9: read-only setters, every write refused | `CurrentCompany.php:182`, `:213`; `tenancy.md:196-197` | The model for a writer reading X1 and X2 rows without being able to write through them |
| X6a and X12: lookup by token hash; a malformed token never reaches the database | `tenancy.md:244`, `:256` | Only if writers get share links for stories |

### I2.8 Share-link tokens

| What exists | path:line | Use / gap |
|---|---|---|
| `ShareTokens`: `shr_` and `sc_`, 32 random bytes as base64url, stored as SHA-256 plus an encrypted copy, never logged | `api/app/Domain/Slate/Services/ShareTokens.php:7-38` | It lives in **Slate**. A writer-side link (for example sending a story to a producer by link) would need it moved to Platform or Support, or a Content copy. The prototype has no story share link, so this is not required by phase 4 |

### I2.9 Projects (deal → project)

| What exists | path:line | Use / gap |
|---|---|---|
| `projects.origin` check allows `content` | `api/database/migrations/2026_11_15_100003_create_projects_table.php:35`, `:67`; list filter `api/app/Domain/Slate/Http/Requests/ListProjectsRequest.php:39` | Ready |
| The origins a person may choose exclude `content` ("phase 4's") | `api/app/Domain/Slate/Services/SlateLists.php:36-39` | Keep it unchoosable; only the accept sets it |
| `CreateProject`: in the current company, stage `idea`, the creator put on the project, `project.created` in the same transaction | `api/app/Domain/Slate/Actions/CreateProject.php:11-30` | The accept runs without the producer's session. It needs the company set (S4-like) and an actor: the offer's `created_by` (the prototype uses `byUserId`). Stage: the prototype says development, `CreateProject` says idea |
| Fixed formats: `series, film, vertical, reality, docuseries, docufollow, documentary, other` | `api/config/prodmee/slate.php:16` | The prototype's story formats ("Series · Drama") map to these kinds by the part before `·`. Make `stories.format` one of these codes, plus a genre |
| `projects.story_id` not built | `03-DATA-MODEL.md:209` | A migration in phase 4 (structure only) |

### I2.10 Design system and components

| What exists | path:line | Use |
|---|---|---|
| Principles: nothing shown is removed; one accent; status is a pill; four async states | `docs/DESIGN-SYSTEM.md:11-23` | Every new screen |
| Components: status pill, chip, card, tabs, table, banner, empty state, file upload | `DESIGN-SYSTEM.md:290-350`; `web/src/shared/design-system/` (`PmBadge`, `PmCard`, `PmTabs`, `PmTable`, `PmNotice`, `PmEmptyState`, `PmDialog`, `PmConfirm`, `PmSelect`, `PmField`, `PmTextarea`, `PmChipsInput`, `PmImageUpload`) | Story card, materials list, deal room, offer form |
| Prodmee patterns: none yet for Content or the writer door | `DESIGN-SYSTEM.md:405-665` | The completion meter, deal-type cards, deal thread and materials rows are new patterns |
| Approved moves: none for Content (all new screens) | `DESIGN-SYSTEM.md:666-692` | — |
| Feature flag `signup.open` (off, admin console) | `docs/feature-flags.md:21` | Open sign-up for writers |

---

## I3. Everything that assumes a person is in a company

For each item: what it does today, and what a writer (signed in, no company) would need.

| # | Assumption | path:line | What it does today | Needed for writers |
|---|---|---|---|---|
| C1 | **`X-Company` and `SetCurrentCompany` (S1, X9)** | `api/app/Domain/Tenancy/Http/Middleware/SetCurrentCompany.php:25-75`; route groups `api/routes/api.php:153-154`, `:222`, `:365`, `:371` | Every company route refuses without a valid header and an active membership ("missing", "not_member", …) | Writer routes live outside the `company` group (as `/me/...` does), guarded by a writer-persona middleware and policies. Producer marketplace routes stay inside `company` |
| C2 | **Fail-closed scope** on scope C models | `api/app/Support/Tenancy/CompanyScope.php:9-20`; `api/app/Support/Tenancy/BelongsToCompany.php:22-50`; `CurrentCompany.php:52` (`require`) | Any query on a scope C model with no current company throws | The writer's reads of `offers`, `offer_messages`, `story_access_requests` (and grants, interest) go through named X1/X2 files with a pinned `withoutGlobalScope` (allowlisted, tested). The writer's writes need a setter row (C10) |
| C3 | **Web HTTP client** adds `X-Company` from storage to every request; a 403 `company_access_denied` clears the company and shows "lost access" | `web/src/api/http.ts:35-41`, `:62-71`; `web/src/api/session.ts:8-66`; `web/src/api/sicalaStream.ts:131-132` | A writer with no company sends none, which is fine for `/me/...`. A writer who is also a member sends a company header on writer routes | Writer routes must ignore the header (or the client must not send it there), so a producer-writer's two doors do not mix |
| C4 | **Company store and router guard** | `web/src/shared/company/companyStore.ts:13-68`; `web/src/router/index.ts:275-281` | Every signed-in page first loads `/me/companies` and picks a company | Harmless with no companies, but the shell has nothing else to show (C5) |
| C5 | **Shell, menu and home are company-shaped** | `web/src/shared/layout/NavMenu.vue:30-56` (Slate, Board, Team, Settings shown only with an active company); `web/src/shared/layout/SidebarContent.vue:17-39` (company logo, switcher, `current="slate"`); `web/src/shared/home/HomePage.vue:46-47` ("not in a company yet" empty state); `web/src/shared/layout/AppShell.vue:70-78` | A person with no company sees Home (with "no company"), profile, notifications and personal Sícala | A Content door shell: its own nav (Feed later; My content, Offers, My profile; Messages in phase 5), its own home, and door-aware sidebar and switcher |
| C6 | **Doors derived from companies only** | `web/src/shared/layout/useDoors.ts:11-14`; `api/app/Domain/Identity/Http/Resources/UserResource.php:27-33` (`/me` has no personas) | `useDoors` is `['slate']` or nothing | `/me` (or a new endpoint) returns the person's personas; `useDoors` adds `content` |
| C7 | **Sícala's context and doors** | `api/app/Domain/Sicala/Conversations/ContextBuilder.php:25-47` (context `door: slate \| personal`, `companies`, `currentProject` only in a company); `api/app/Domain/Sicala/Services/ToolContext.php:27-30`; `api/app/Domain/Sicala/Conversations/Conversations.php:22-25` (`create(... $door = 'slate')`); `conversations.door varchar(16)` (`api/database/migrations/2026_11_14_200001_create_company_ai_conversations_table.php:20`, `..._200002_create_user_ai_conversations_table.php:19`); `api/app/Domain/Sicala/Conversations/SystemPrompt.php:17-40` (one prompt, "a platform for film and television companies"; project and team rules) | A writer gets the company-shaped system prompt in "personal" mode, with only profile tools | A writer-door system prompt, as the prototype's "writer's ally" (prototype N5293-5320). A door value (`content`) in context, conversations and `Tool::doors()`. Writer tools that read only the writer's own stories and offers ("cannot see company data", architecture §9) |
| C8 | **Sícala spending** | `api/app/Domain/Sicala/Usage/Budget.php:20-29` (company cap, or a personal cap of $5); `api/app/Domain/Sicala/Usage/KeyResolver.php:20-31` (personal always on the platform key); console usage reads company usage only (X7d, `tenancy.md:250`); `sicala.enabled` gates only company scope (`feature-flags.md:22`) | A writer's Sícala costs count against the $5 personal cap, on the platform key, and are not shown in the console by company | Ruling: the writer cap (keep $5 or set a writer cap), and whether the console shows personal or writer usage |
| C9 | **Rate limits** | `api/app/Domain/Sicala/SicalaServiceProvider.php:49-58` (Sícala: per person, 10/min, 200/day); `api/app/Domain/Identity/IdentityServiceProvider.php:66-86` (login code per IP and email; login per IP; options; second factor per person); `api/app/Domain/Slate/SlateServiceProvider.php:82` (public pages per IP) | The limits are per person or IP, not per company: they work for writers | No limits exist for the new write actions (publish, access request, offer, counter). Add per-person and per-company limits (for example access requests per company per day) |
| C10 | **Writes into a company by someone who is not a member** | `tenancy.md:190-198` (setters S1-S9); `api/app/Domain/Tenancy/Actions/AcceptInvitation.php:47-65` (S4) | Only invitation accept (S4), partner writes (S7) and admin writes (S6) enter a company without S1 | A new setter row for the writer's offer writes (accept, counter, decline) and grants, entered only after the offer or request has been re-read for `story.writer = me` inside the transaction; and the accept's project creation in the producer's company |
| C11 | **Accept → project assumes a member actor** | `api/app/Domain/Slate/Actions/CreateProject.php:20-30` (actor put on the project; `Activity::company`) | The person creating is a member of the company | The actor is the producer who made the offer (`offers.created_by`), who may since have left the company. Rule needed: fall back to an owner (the prototype falls back to the first admin, N4807) |
| C12 | **Files assume a company for documents and video, and for the quota** | `api/config/prodmee/files.php:31-84`; `api/app/Domain/Platform/Actions/VideoUpload.php:46`; `api/app/Domain/Platform/Services/StorageQuota.php:23-47`; `api/app/Domain/Platform/Actions/RequestUpload.php:33-50` | Document and video collections are company-owned; the quota is per company; user files have no original name | A user-owned story-document collection with video allowed, its own quota rule, and the original name kept (registered in the pii-map) |
| C13 | **Activity log** | `api/app/Domain/Platform/Services/Activity.php:50-55` | The company log needs a current company | Writer events go to the account log (`Activity.php:74-78`) or the platform log; an accept is echoed into the producer's company log (the S7 echo pattern) |
| C14 | **Notifications open in a company** | `web/src/shared/notifications/notificationTarget.ts:61-71`, `:95-109`; `api/app/Domain/Platform/Services/Notifications.php:20` | A notification's target opens in the notification's company with `X-Company` | Writer notifications point to the Content door with no company |
| C15 | **Sign-in needs an existing account** | `api/app/Domain/Identity/Actions/IssueLoginCode.php:25-29` (unknown email: no code, silently); `api/app/Domain/Identity/Actions/AttemptLogin.php:94` (`no_account`), `:97-99` (invited → active) | Only existing accounts get a code | Writers need an account before they can sign in: open sign-up behind `signup.open`, or an invitation (Q1) |
| C16 | **The fixed sign-in code on staging** | `api/app/Domain/Identity/Services/FixedCode.php:9-21` (staging only; refuses to boot in production), `:69-78` (`matches` only for an existing account); `api/app/Domain/Identity/Http/Controllers/SignInOptionsController.php:12-19` | Works for any existing account, company or not | No change for writers. But if self sign-up is built, the fixed code must still not create an account: its check needs a user (`FixedCode.php:72-74`). Keep that, and decide whether staging sign-up is allowed at all while mail is off (TD-079) |
| C17 | **Account creation is command- or admin-only and company-bound** | `api/app/Domain/Identity/Console/CreateUserCommand.php:20-28` (`user:create`, no company); `api/app/Domain/Tenancy/Console/CreateCompanyCommand.php:13-20` (the owner's account must exist); `api/app/Domain/Tenancy/Console/AddMemberCommand.php:23`; admin console creates **companies** with an owner email (`api/routes/api.php:421`; `api/app/Domain/Admin/Http/Controllers/CompaniesController.php:88`), not bare users; invitations create invited accounts (`Accounts.php:31-50`); `staging:seed` creates two companies and eight people (`api/app/Console/Commands/StagingSeedCommand.php:31-35`, `:53`) | A writer can be created today only with `user:create`. There is no self sign-up, no writer invitation, no admin "create user" and no writer seed | A sign-up flow (email → code → account → writer profile), behind `signup.open`. Or an admin or command route for writer accounts. And a staging writer seed if staging is shown |
| C18 | **Profile visibility default** | `UpdateProfileRequest.php:75` (default `private`); `ProfilePolicy.php:19` | Private profiles are 404 to others | A writer's onboarding sets a pen name and asks for public visibility, or stories show the pen name only |
| C19 | **The Slate's lists and Sícala are company-scoped** | `api/app/Domain/Slate/Services/SlateLists.php:19-39`; company formats and genres (`company_project_formats`, X5b) | Formats and genres can be a company's own | Story format and genre must use the fixed platform codes only (no company to own a custom one) |

---

## Short list for the plan's questions (from the inventory, not proposals)

- **Q-sign-up:** open sign-up behind `signup.open` (C15-C17), or invitation only (03 Q1)?
- **Q-door:** a third Sícala door value `content`, and a persona list on `/me` (C6, C7)?
- **Q-files:** a user-owned story document collection with video, and a quota for writers (C12)?
- **Q-writes:** a new setter row for the writer's writes into a company, extending X1 and X2 (C10, section 0)?
- **Q-frozen:** competing offers `frozen` (03) or `declined` (prototype); does a lapse unfreeze (prototype section 6)?
- **Q-actor:** who the project's creator is when the offer's author has left (C11)?
- **Q-stage:** the project from a deal starts at `development` (prototype) or `idea` (`CreateProject`)?
