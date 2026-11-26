> Detail behind `P3-plan.md` I10–I11. Written read-only by a research subagent of Claude Code, 2026-11-27, at `41afcdb`; key citations spot-checked (`MoveProjectStage.php:37-44`, `Tool.php:47`, `ToolRuns.php:108-112`, `NotificationType` 17 cases, `00-MASTER-ARCHITECTURE.md:172-173`, `ActivityEvent.php:125`).

# Phase 3 (Greenlight): repository inventory, read-only

HEAD `41afcdb` (branch `chunk/ch-002-003-signout-showcase`), equal to `origin/main` (`41afcdb`). No file
changed, no command with side effects run. Paths are relative to the repo root.

Premises the inventory overturns or sharpens are marked **NOTE**.

---

## 1. Notifications

**How one is created and sent**
- One entry point: `Platform\Services\Notifications::notify(NotificationType $type, string $recipientId, ?string $actorId, ?string $aboutCompanyId, array $data = [])` (`api/app/Domain/Platform/Services/Notifications.php:20`).
  - `data` values are checked against the type's rule: a listed code, or `'uuid'` (`Notifications.php:22-27`); anything else throws `InvalidArgumentException`.
  - Work runs in `DB::afterCommit` (`Notifications.php:29`): a rolled-back action notifies nobody.
  - Never to the actor: `if ($recipientId === $actorId) return;` (`Notifications.php:30-32`).
  - In-app row created only if the recipient's preference says `in_app` (`Notifications.php:36-44`); email dispatched as `SendNotificationMail` only if `email` (`Notifications.php:45-47`).
- Callers inject `Notifications` into an action and call `notify` inside the action's transaction, e.g. `ManageProjectPeople.php:40` (`AddedToProject`, data `['project' => $project->id]`), `ManagePartnerships.php:77,116,146,163,183`, `ChangeMemberRole.php:30`, `UsageWatcher.php:34`.
- Email: `SendNotificationMail` (`api/app/Domain/Platform/Jobs/SendNotificationMail.php:20`), queue `default` (`:35`), 3 tries (`:24`); resolves names at send time (`:40-46`), skips a disabled recipient (`:42-44`), sends in the recipient's locale (`:48-49`), sets `emailed_at` only when really sent (mail.outbound gate) (`:51-53`). Mailable `NotificationMail` (`api/app/Domain/Platform/Mail/NotificationMail.php:10`) reads subject and line from `notifications.mail.<type>.subject|line` (`:21,27`), replacements only `actor`, `company`, `role` (`:33-39`); button links to `<web_url>/notifications` (`:28`). **NOTE:** the mail cannot say a project title or stage today; only actor, company and role are substituted, and `SendNotificationMail` passes only `data['role']` (`SendNotificationMail.php:49`).
- Model `Notification` (`api/app/Domain/Platform/Models/Notification.php:23`): `user_id, about_company_id, actor_id, type, data (array), read_at, emailed_at, created_at`; no `updated_at` (`:27-34`). `NotificationPreference` (`api/app/Domain/Platform/Models/NotificationPreference.php:17`): `user_id, type, in_app, email`.
- Preferences: `preferencesFor()` merges stored rows over each type's config default (`Notifications.php:52-64`); `savePreferences()` upserts (`:67-74`). The request validates `type` against `NotificationType::cases()` (`api/app/Domain/Platform/Http/Requests/UpdateNotificationPreferencesRequest.php:17`).
- Read API (own only, 404 otherwise): `NotificationsController` index/unreadCount/read/readAll/preferences/updatePreferences (`api/app/Domain/Platform/Http/Controllers/NotificationsController.php:32-100`); names resolved at read time via `Accounts::summaries` and `Companies::names` (`:38-44`).

**The type registry**: `enum NotificationType: string` (`api/app/Domain/Platform/Services/NotificationType.php:6`), with `data()` (allowed data keys, `:34-45`) and `defaults()` read from `config('prodmee.notifications.types.'.$value)` (`:48-52`).

**All 17 existing types** (`NotificationType.php:8-31`; defaults `api/config/prodmee/notifications.php:9-25`):

| Type | Data | in_app / email default |
|---|---|---|
| `invitation_accepted` | role | on / off |
| `role_changed` | role | on / on |
| `membership_disabled` | — | on / on |
| `membership_enabled` | — | on / on |
| `added_to_company` | role | on / on |
| `sicala_usage_warning` | — | on / on |
| `company_suspended` | — | on / on |
| `company_reactivated` | — | on / on |
| `member_left` | — | on / off |
| `added_to_project` | project (uuid) | on / on |
| `coproduction_invited` | project, company (uuid) | on / on |
| `coproduction_accepted` | project, company | on / on |
| `coproduction_declined` | project, company | on / off |
| `coproduction_removed` | project, company | on / on |
| `coproduction_left` | project, company | on / on |
| `coproduction_archived` | project, company | on / off |
| `coproduction_restored` | project, company | on / off |

Retention: read 90 days, unread 365 (`notifications.php:28-31`), pruned by `notifications:prune` (`api/app/Domain/Platform/Console/PruneNotificationsCommand.php`).

**Adding a type: files to touch**
1. `api/app/Domain/Platform/Services/NotificationType.php` (case + `data()` rule).
2. `api/config/prodmee/notifications.php` (defaults). **NOTE:** no test checks that every case has a config row; a missing row makes `defaults()` return null and `preferencesFor()` break for every person (`Notifications.php:60`).
3. `api/lang/en/notifications.php` and `api/lang/es/notifications.php` (`mail.<type>.subject|line`, en at `api/lang/en/notifications.php:7-23`); parity enforced by `api/tests/Feature/TranslationsTest.php:27`.
4. Web: `web/src/i18n/en.json` + `es.json` keys `notifications.types.<type>` (`en.json:334-352`) and `preferences.types.<type>` (`en.json:363-381`); parity by `npm run i18n:check` (`web/scripts/i18n-check.ts`). The bell/list text is `notificationText()` (`web/src/shared/notifications/notificationText.ts:6-13`), again only actor/company/role.
5. Where it opens: `web/src/shared/notifications/notificationTarget.ts` (`leadsSomewhere` `:16-18`, `notificationTarget` `:33-49`; only `added_to_project` and the `COPRODUCTION_TYPES` `:5-13` lead anywhere).
6. Regenerate spec and client: the preferences enum is in `web/src/api/generated/prodmee.ts:2353-2371` (`UpdateNotificationPreferencesRequestPreferencesItemType`).
7. Tests: pattern in `api/tests/Feature/Platform/NotificationsTest.php` (e.g. `:58` actor never notified, `:95` preferences, `:115` mail locale/queue, `:184` after commit only); domain tests assert the type at the caller (e.g. `api/tests/Feature/Coproduction/PartnershipsTest.php`).

**Tenancy**: `notifications` and `notification_preferences` are scope U (`user_id`); `about_company_id` names the company and never scopes (`docs/security/tenancy.md` contract 8, "As built in P1-05"; `Notification.php:10-11`). Read by `user_id` only, no current company (`NotificationsController.php:34`). Mail job runs with no company (setter S2, `SendNotificationMail.php:18`).

---

## 2. Activity events

**Model**: three append-only tables, base `ActivityRecord` (`api/app/Domain/Platform/Models/ActivityRecord.php:15`) refusing update/delete in code (`:27-40`) and DB triggers (`api/database/migrations/2026_11_13_100004_create_activity_append_only_triggers.php`; test `api/tests/Feature/Platform/ActivityArchTest.php:10`).
- `CompanyActivity` (`company_activity`, scope C, `BelongsToCompany`): `company_id, actor_id, event, subject_type, subject_id, properties, created_at` (`api/app/Domain/Platform/Models/CompanyActivity.php:11-24`).
- `AccountActivity` (`account_activity`, scope U, `user_id`) and `PlatformActivity` (`platform_activity`, scope P).

**How events are written**: one recorder `Platform\Services\Activity` (`api/app/Domain/Platform/Services/Activity.php:23`), called from actions inside the action's transaction (`:15-17`), never from controllers.
- `company(ActivityEvent $event, ?string $actorId, ?string $subjectType = null, ?string $subjectId = null, array $properties = [])` (`Activity.php:55`); inside setter S7 it adds `as_company_id` and collects partner echoes (`:59-70`).
- `account(...)` (`:75`), `platform(...)` (`:81`).
- `write()` refuses an event not allowed in that table (`:91-93`); `checked()` validates every property against the event's rules: `enum:a,b`, `list:a,b`, `int`, `bool`, `uuid` (`:104-130`). Unknown property key throws (`:110`).
- Only the recorder and the read service may use the activity models: `ActivityArchTest.php:21`.
- Example inside one transaction: `MoveProjectStage.php:44`, `SetChecklistItem.php:54`.

**Event registry**: `enum ActivityEvent: string` (`api/app/Domain/Platform/Services/ActivityEvent.php:12`), with `tables()` (`:131-146`, default `['company']`), `properties()` (`:149-190`), `codesFor($table)` (`:204-210`). Property rules may reuse config lists through `slateEnum()` (`:193-201`: `stages`, and the flattened checklist keys). Constant `TOOLS` (`:125`) lists every Sícala tool name allowed in `sicala.tool_*` events. **NOTE:** a new Sícala tool must be added to `TOOLS`, or recording its proposal throws.

**Full list (90 cases, `ActivityEvent.php:14-118`)**
- auth/account: `auth.signed_in`, `auth.sign_in_failed`, `auth.locked`, `auth.signed_out`, `auth.disabled`, `auth.enabled`, `auth.device_signed_out`, `profile.visibility_changed`, `second_factor.enrolled|failed|locked|reset`.
- company: `company.created`, `company.settings_changed`, `company.logo_changed`, `company.ai_key_set`, `company.ai_key_removed`, `company.suspended`, `company.reactivated`, `company.partner_code_rotated`, `company.storage_quota_changed`, `flag.changed`.
- members: `invitation.created|resent|revoked|accepted`, `member.role_changed|disabled|enabled|left|added`.
- Sícala: `sicala.tool_proposed|confirmed|executed|rejected|failed` (tables company and account, `:143`).
- project: `project.created|updated|stage_changed|archived|restored|checklist_changed|comment_deleted|link_added|link_removed|document_added|document_removed|document_relabelled|documents_reordered|document_pinned|cover_set|cover_removed|person_added|person_removed|partner_invited|partner_access_changed|partner_removed|partner_accepted|partner_declined|partner_left|partner_code_failed|partner_person_added|partner_person_removed|share_link_created|share_link_changed|share_link_regenerated|share_link_revoked|budget_changed|shortlist_changed|prepro_changed|distribution_changed|notify_opened|media_link_added|media_link_removed`.
- sales: `buyer.created|updated|deleted`, `pitch.created|updated|status_changed|deleted`, `showcase.created|updated|regenerated|deleted`.
- options: `slate.option_created|renamed|hidden|shown|deleted`.

No greenlight, committee or vote event exists.

**Who reads them**
- Company log: `GET` company activity, `CompanyActivityController` (`api/app/Domain/Tenancy/Http/Controllers/CompanyActivityController.php:30`), `Gate::authorize('viewActivity', $company)` (`:33`) = owners and admins (`api/app/Domain/Tenancy/Policies/CompanyPolicy.php:29-32`). Filters: event (must be in `codesFor('company')`), actor, cursor, limit ≤100 (`api/app/Domain/Tenancy/Http/Requests/ActivityListRequest.php:15-18`). Reading: `ActivityLog::company()` (`api/app/Domain/Platform/Services/ActivityLog.php:19`), newest first, cursor paged (`:53-72`).
- Subject labels resolved at read time by `subject_type` in a `match` (`CompanyActivityController.php:60-72`): `membership`, `user`, `invitation`, `company`, `project`, `project_option`, `partnership`, `buyer`, `pitch`, `showcase`; anything else has no label. **NOTE:** a greenlight subject type would need a branch here (or use `project` as subject).
- Account log: own sign-ins (`ActivityLog::account`, `ActivityLog.php:32`); platform log: admin console (`:42`).
- **NOTE:** there is no per-project activity read; the only company read is the whole company log for owners/admins. A greenlight "decision log" readable by committee members is not served by this today (03-DATA-MODEL §8 plans a separate `greenlight_events` table).

**On the web**
- `web/src/shared/activity/CompanyActivityPage.vue` (route `company-activity`, `web/src/router/index.ts:92-94`; nav item for owners/admins `web/src/shared/layout/NavMenu.vue:110-118`). Event filter from `COMPANY_EVENTS` (`CompanyActivityPage.vue:42`).
- `web/src/shared/activity/activityText.ts`: `COMPANY_EVENTS` (`:6-85`) and `activityText()` (`:88-…`), keys `activity.events.<code>` (`en.json:423`) and `activity.eventNames.<code>` (`en.json:523`); tool names `activity.tools.<tool>`.
- `web/src/shared/activity/activityText.spec.ts:14-22`: `COMPANY_EVENTS` must equal the generated `V1CompanyActivityEvent` enum and each code needs both EN and ES `events` and `eventNames` strings. So a new company event touches: `ActivityEvent.php`, `activityText.ts`, `en.json`/`es.json`, regenerated spec/client.

---

## 3. Project access

**The one rule**: `Slate\Services\ProjectAccess` (`api/app/Domain/Slate/Services/ProjectAccess.php:23`).
- Audiences: `internal`, `external`, `partner_read`, `partner_edit`, `client` (`:25-38`).
- `visible(Builder)` (`:55-78`): inside S7 only the granted project (`:58-62`); owners/admins all (`:63-65`); members/externals only where a `project_members` row exists (`:72-75`); anything else `whereRaw('false')` (`:67-70`).
- `sees(Project)` (`:81-97`), `audience(?Project)` (`:110-118`, partner audience only from a grant; otherwise owner/admin/member = internal, all else external, fail-closed).
- Helpers: `seesNotes` (`:121`), `seesBudget` (`:127`), `seesMoney` (`:136`), `seesShortlist` (`:142`), `seesDistribution` (`:148`, internal only), `seesVideo` (`:154`), `seesComments` (`:160`), `seesDocuments($audience, $collection)` (`:183`) over the `DOCUMENT_COLLECTIONS` allowlist (`:174-180`), `documentCollections()` (`:194`).
- `internal()` owner/admin/member (`:203`); `manages()` owner/admin (`:209`); `find($id)` (`:215-222`).
- Route binding: `{project}` resolves through `ProjectAccess::find` then `PartnerAccess::find`, else 404 (`api/app/Domain/Slate/SlateServiceProvider.php:92-96`). Company middleware runs first (routes group `api/routes/api.php:197`).

**Company roles**: `enum CompanyRole` `owner, admin, member, external` (`api/app/Domain/Tenancy/Enums/CompanyRole.php:8-11`), `manages()` owner/admin (`:14-17`), `mayHandle()` (`:23-30`). Role comes from `CurrentCompany::role()` set by `SetCurrentCompany` (S1). **NOTE:** there is no permissions list (no config, no enum, no Spatie-style table); grep for "permission" in `api/app` and `api/config` finds nothing of the kind. Abilities are policy methods only. Architecture says committee membership and approver designation are "separate flags, not roles" (`docs/00-MASTER-ARCHITECTURE.md:172-173`).

**Project roles/members**: `ProjectMember` (`project_members`, scope C): `project_id, user_id, added_by` only (`api/app/Domain/Slate/Models/ProjectMember.php:14-27`); member vs external is the membership's role (`:11-12`). No per-project role column.

**Partners**: `ProjectCompany` (`project_companies`, owned by the owner company): `partner_company_id, access (read|edit), status (invited|active|declined|removed)` (`api/app/Domain/Slate/Models/ProjectCompany.php:11-37`); `PartnerProjectMember` (partner's own people). Grant value object `PartnerGrant` (`api/app/Support/Tenancy/PartnerGrant.php:10-25`, `edits()`). Reads only via `PartnerAccess` (`api/app/Domain/Slate/Services/PartnerAccess.php:22-33`, X5a–X5f); writes only via `PartnerWrite::run()` which re-reads the grant `FOR SHARE` and enters setter S7 (`api/app/Domain/Slate/Actions/PartnerWrite.php:36-56`).

**Policy for Slate projects**: `ProjectPolicy` (`api/app/Domain/Slate/Policies/ProjectPolicy.php:17`), registered at `SlateServiceProvider.php:63`.
- `view` (`:27`), `create` = internal (`:37`), `update` = internal and sees, or partner with edit (`:43-51`; covers fields, stage, checklist, links), `manageDocuments` (`:57`), `removeDocument` (`:65`), `autofill` (`:83`), `removeCover` (`:89`), `share` (`:98`), `editBudget` (`:107`), `editShortlist` (`:116`), `editPrepro` (`:125`), `setPreproCost` (`:131`), `manageDistribution` (`:140`), `comment` (`:146`), `managePeople` = manages and sees (`:152`), `managePartners` (`:158`), `coproduce` (`:167`), `archive`/`restore` = manages and sees (`:172-180`), `deleteComment` (`:183`).
- How a check is done: controllers call `Gate::authorize('<ability>', $project)` (e.g. `ProjectsController.php:130` for a stage move, `ProjectWorkController.php:46` for a checklist tick), then run the action through `PartnerWrite::run()` (`ProjectsController.php:134`, `ProjectWorkController.php:47`).
- "can see / can edit / can manage" flags reach the web as `project.can` (`api/app/Domain/Slate/Services/ProjectPages.php:40-61`: `update`, `comment`, `managePeople`, `managePartners`, `archive`, `manageDocuments`, `share`, `seeBudget`, …) emitted at `ProjectDetailResource.php:65`.

---

## 4. The Slate project model and the stage move

- Model `Project` (`api/app/Domain/Slate/Models/Project.php:49`): `BelongsToCompany, HasUuids, SoftDeletes` (`:51`); archived = soft-deleted. Fields `:19-45`; `EDITABLE` (never `stage`) `:60-64`; default `stage = 'idea'` `:68`; relations `checklistItems` `:89`, `links` `:95`; non-stored `partnerGrant` `:57`.
- Stage column: `string('stage', 20)->default('idea')` and `stage_changed_at` (`api/database/migrations/2026_11_15_100003_create_projects_table.php:33-34`), check constraint (`:62`): `idea, development, packaging, financing, preproduction, production, postproduction, delivered`. Config is the source: `api/config/prodmee/slate.php:14`. **NOTE:** no PHP enum for stages; codes are config + DB check, kept equal by `api/tests/Feature/Slate/SchemaTest.php:38`. Board index `projects_board (company_id, stage, stage_changed_at desc) where deleted_at is null` (`migration :71`).
- **P2-01 stage move decided by the database in one statement**: `api/app/Domain/Slate/Actions/MoveProjectStage.php:29-61`. Docblock gives the SQL (`:16-17`); the code:
  ```php
  $count = Project::query()->whereKey($project->id)->where('stage', $from)
      ->update(['stage' => $to, 'stage_changed_at' => $now, 'updated_at' => $now]);
  if ($count !== 1) { return false; }
  $this->activity->company(ActivityEvent::ProjectStageChanged, $actorId, 'project', $project->id, ['from' => $from, 'to' => $to]);
  ```
  (`:37-44`). Company and `deleted_at` conditions come from the global scopes. After: archived → `ProjectArchived` (409 `project_archived`), already at `to` → unchanged, else `StageConflict` (409 `stage_conflict`) (`:49-57`).
- Its tests:
  - Two processes, real row lock: `api/tests/Feature/Concurrency/ConcurrentStageMoveTest.php:70` ("two moves of one card from the same stage at once: the first wins, the second is a conflict and records nothing") and `:90`; worker `api/tests/Fixtures/stage-move-worker.php`; waits on `pg_stat_activity` lock (`:46-57`).
  - Behaviour: `api/tests/Feature/Slate/MoveProjectStageTest.php:14,29,41,56,68,81,91`.
  - Arch: only `CreateProject` and `MoveProjectStage` write `stage` (`api/tests/Feature/Slate/SlateArchTest.php:9-21`); `stage` not fillable (`:23-26`).
- Route: `POST /projects/{project}/stage` (`api/routes/api.php:224`), `MoveStageRequest` (`from`, `to`).
- **Existing checklist (not greenlight's)**: 27 items in six phases, config `api/config/prodmee/slate.php:31-38`, includes `fin_green` labelled "Greenlight" / "Luz verde" (`api/lang/en/slate.php:131`, `web/src/i18n/en.json:1216`). Table `project_checklist_items` sparse rows with `item_key`, `done`, `done_by`, `done_at`, unique `(project_id, item_key)`, composite FK to `projects(company_id, id)`, key check and done check (`api/database/migrations/2026_11_15_100004_create_project_checklist_items_table.php:17-34`). Action `SetChecklistItem` (explicit value, never flip; row lock; retry once on 23505; activity only on change) (`api/app/Domain/Slate/Actions/SetChecklistItem.php:20-56`). Route `PUT /projects/{project}/checklist/{itemKey}` (`api/routes/api.php:227`). **NOTE:** this is a different checklist from the 22-document greenlight list; the totals `27` are hard-coded in `ProjectResource.php:43` and `ProjectDetailResource.php:58`.
- **Card fields** (`api/app/Domain/Slate/Http/Resources/ProjectResource.php:30-49`): id, title, format, genre, stage, stageChangedAt, audience, sharedBy, coprod, origin (notes audience), budgetTier (budget audience), logline, tagline, checklist {done,total:27}, people, peopleCount, cover {card,hero}, createdAt, updatedAt, archivedAt. Value object `ProjectCard` (`ProjectCard.php:13-29`).
- **Page fields** (`api/app/Domain/Slate/Http/Resources/ProjectDetailResource.php:34-65`): the above plus partnership, language, episodes, territory, concept, whyNow, references, participants, packaging, notes, createdBy, checklist items, links, commentCount, `can`.

---

## 5. File collections

- Rules in config `api/config/prodmee/files.php:31-85`; registry `FileCollections` (`api/app/Domain/Platform/Services/FileCollections.php:13`) with `get()` (`:24-43`), `onReady` (`:61`), `referencedBy` (`:67`, prune never removes a referenced file; no check = everything referenced, `:99-104`), `onRejected` (`:73`). `FileCollection` value: `owner user|company`, `types`, `max_bytes`, `kind image|document` (`api/app/Domain/Platform/Services/FileCollection.php:19-34`).
- **Collections**: `profile_photo` (user), `company_logo`, `project_cover`, `project_document` (`kind => 'document'`), `sicala_attachment` (`files.php:33-84`). DB check on `company_files.collection`: `company_logo, project_cover, project_document` (`api/database/migrations/2026_11_16_100001_add_documents_to_company_files_table.php:22`; `sicala_attachment` added at `2026_11_20_100003_create_sicala_conversation_files.php:20`).
- **A "document" kind exists**: `kind => 'document'` (`files.php:64`), types and checks in `$documentTypes` (`files.php:14-28`: PDF, images, DOCX, XLSX, PPTX, Keynote, CSV, MP4, MOV).
- **How a file attaches to a project**: the storage collection is always `project_document`; the project-level "collection" is on the link row `project_documents.collection` (`ProjectDocument.php:36`: 13 values `pitch_deck, scripts, bible, budget, general, prepro_breakdown, prepro_schedule, prepro_permits, prepro_contracts, dailies, shooting_plans, post, delivery`), DB check widened in `2026_11_19_100005_add_depth_to_documents_links_and_companies.php:21`, column `string('collection', 16)` (`2026_11_16_100002_create_project_documents_table.php:23`). Per-collection types, limits and page sections in `api/config/prodmee/slate.php:46-82`.
- **Presigned upload/confirm**: two calls. `ManageDocuments::requestUpload()` (signed form; videos refused there) (`api/app/Domain/Slate/Actions/ManageDocuments.php:36-47`) → `Files::requestUpload()` (`api/app/Domain/Platform/Services/Files.php:45`). `ManageDocuments::confirm()` checks uploader, type, room, then `Files::confirmUpload()` and creates the `ProjectDocument` link and `project.document_added` in one transaction (`ManageDocuments.php:49-74`). Worker rejection removes the link (`SlateServiceProvider.php:73-75`); prune reference check (`:78-83`). Download: `GET /projects/{project}/documents/{document}/url` (`api/routes/api.php:255`) → `Files::documentUrl()` (`Files.php:214`), TTL 60 s (`files.php:90`). Routes for upload/confirm/state: `api/routes/api.php:235-237`. Videos in parts: `:272-275`.
- Reading: `ProjectDocuments::of()` (audience-filtered, live files only) (`api/app/Domain/Slate/Services/ProjectDocuments.php:35-59`), `find()` (`:67-79`).
- **How a checklist item could reference a file**: the existing precedent is a FK by `(company_id, file_id)` → `company_files(company_id, id)` (`project_documents`, tenancy.md P2-03 paragraph) or a reference to a `project_documents.id`. Two options for greenlight: (a) a nullable `project_document_id` on a checklist row pointing at a document in an existing collection, under `ProjectAccess::seesDocuments` (audience rules already apply); (b) a new project-document collection (needs: `ProjectDocument::COLLECTIONS`, the DB check, `slate.documents.collections`/`sections`, `ProjectAccess::DOCUMENT_COLLECTIONS` (`ProjectAccess.php:174-180`, fail-closed: hidden until listed), `ActivityEvent::DOCUMENT_COLLECTIONS` (`ActivityEvent.php:123`)). **NOTE:** 03-DATA-MODEL §8 says quadrant files "attach via `files`" (`docs/03-DATA-MODEL.md:345`); there is no generic polymorphic `files` table, only `company_files` + link tables.

---

## 6. Tenancy

- **Trait** `App\Support\Tenancy\BelongsToCompany` (`api/app/Support/Tenancy/BelongsToCompany.php:20-57`): global `CompanyScope` (throws `NoCurrentCompany` without a company) (`:24`), fills/refuses `company_id` on create (`:26-35`), refuses changing it (`:37-41`), forces `CompanyBuilder` for bulk writes (`:50-56`).
- **Declaring a company-owned model**: `use BelongsToCompany, HasUuids;` with a `company_id` column (e.g. `ProjectMember.php:24`, `ProjectChecklistItem.php:23`). Child tables reference the project by `(company_id, project_id)` → `projects(company_id, id)` (`create_project_checklist_items_table.php:29-30`), index led by `company_id` (`:28`).
- **Setters registry**: `docs/security/tenancy.md:132-143` (S1 middleware, S2 jobs `WithCompany`, S3 console `runAs`, S4 accept invitation, S5 Sícala stream, S6 admin actions, S7 `asPartner`, S8 `asPublicReader`); methods live only in `api/app/Support/Tenancy/CurrentCompany.php` (`tenancy.md:145-146`).
- **Rules** (`tenancy.md:5-130`): contract 1–8; `withoutGlobalScope(s)` and raw SQL on company tables only in files listed under "Cross-tenant allowlist" (`tenancy.md:173-202`); quiet writes only in "Write paths" (`tenancy.md:165-171`: only `CompanyBuilder.php`). Routes allowed to read across tenants: X5a–X5f (co-productions, `PartnerAccess.php`), X6a–X6b (public pages, `PublicPages.php`), X7a–X7e (admin console), X9 (`SetCurrentCompany`), X10 (`MyCompanies`), X11 (`FindInvitationByToken`); X1–X4, X8 are later phases. "Add a row before writing any new cross-tenant code" (`tenancy.md:202`). Each chunk adds an "As built in P…" paragraph (e.g. P2-05 `tenancy.md:86-95`).
- **Tests that fail on a new table** (they discover tables from the database, no manual list):
  - `api/tests/Feature/Tenancy/TenancyArchTest.php:21-32` `companyTables()` reads every table with `company_id` from `information_schema`; `:62` "every company_id column is not null and leads an index"; `:85` "every model on a company table uses BelongsToCompany, and every model using it has company_id" (globs `app/Domain/*/Models/*.php`); `:122` "no raw SQL names a company table outside files listed in tenancy.md"; `:110` `withoutGlobalScope(s)` only in listed files; `:49` listed files exist.
  - `api/tests/Feature/Platform/PersonalDataMapTest.php:66` "every user-linked column is registered in the personal-data map": any table with a FK to `users`, an `email` column or `*able_id` (`:35-53`) must have every column in `docs/security/pii-map.md` (`:13-30`). A greenlight table with `user_id`, `actor_id`, `scored_by`, `manager_id` or `author_id` FKs to users would trip this.
  - `api/tests/ArchTest.php:40` "migrations contain no row writes".
  - Manual list to extend: `SchemaTest.php:148-151` "every Slate model fails closed" dataset.
- **pii-map.md format** (`docs/security/pii-map.md:1-30`): table `| Table.column | Data | Export | Erasure | Phase |`; cells `table.column`, `table.a, b, c`, or `table.*`; non-personal columns go under "## Reviewed, not personal" (`pii-map.md:106`). Example rows: `pii-map.md:64` (`project_checklist_items.done_by, done_at`) and `:136` (its other columns). Test regex `PersonalDataMapTest.php:19`.

---

## 7. Sícala tool base

- **Interface** `App\Domain\Sicala\Services\Tool` (`api/app/Domain/Sicala/Services/Tool.php:22-60`): `name`, `description`, `schema` (JSON Schema, additionalProperties false), `rules` (Laravel validation), `risk`, `doors` (`company|personal`), `allowed(ToolContext)` (offered at all), `authorize(array $arguments, ToolContext)` (`:47`; null or a refusal code, checked before the card and again at confirm), `summary()` (the card, label => plain text), `run()` (calls the same action as the route; throws `ToolFailed`).
- **Read vs write**: `enum ToolRisk { Read, Write }` (`api/app/Domain/Sicala/Services/ToolRisk.php:9-13`). In the turn: a read tool runs at once and is stored executed/failed (`api/app/Domain/Sicala/Conversations/TurnRunner.php:291-292`); a write tool is only proposed: one pending change at a time (`:275-277`), card from `CardOrder::sort($tool->summary(...))` (`:283`), stored `Proposed` (`:284`).
- **Proposals** (`api/app/Domain/Sicala/Conversations/ToolRuns.php:21-33`): state machine proposed → confirmed → executed|failed; rejected (person / superseded / 30 min expired). `confirm()` (`:108-126`): conditional update on `status = proposed` (runs once), then `ToolExecutor::check()` again (door, policy, validation, `authorize()`) on the frozen arguments (`:120-123`), then `run`. Every transition audited with tool name only (`:211`; events `sicala.tool_*`). Records: `company_ai_tool_runs` / `user_ai_tool_runs` (models `CompanyToolRun`, `UserToolRun`); statuses `api/app/Domain/Sicala/Enums/ToolRunStatus.php:7-11`.
- **Checks** `ToolExecutor::check()` (`api/app/Domain/Sicala/Conversations/ToolExecutor.php:27-45`: usable → validate → `authorize`) and `run()` (`:51-60`).
- **Cards**: `CardOrder::KEYS` fixed row order (`api/app/Domain/Sicala/Services/CardOrder.php:14-25`); web labels `sicala.fields.*` must all be in `KEYS` (`api/tests/Feature/Sicala/ProjectToolsTest.php:289-295`). Web card `web/src/shared/sicala/ProposalCard.vue`; tool names `sicala.tools.<name>` and `activity.tools.<name>` in `en.json`.
- **open_page**: `OpensPage` interface (`api/app/Domain/Sicala/Services/OpensPage.php:10-17`); `OpenPageTool` read tool (`api/app/Domain/Slate/Sicala/Tools/OpenPageTool.php:22`), fixed `PAGES` (`:25`) and project `SECTIONS` (`:27`), section audience check (`:119-130`), labels `slate.pages.*` / `slate.sections.*` (`api/lang/en/slate.php:56,65`). A greenlight page or section needs adding to `PAGES`/`SECTIONS`.
- **Registry**: tools tagged `sicala.tools` in each domain's provider: Identity (`IdentityServiceProvider.php:33`), Tenancy (`TenancyServiceProvider.php:34`), Slate (`SlateServiceProvider.php:52-58`); `ToolRegistry` (`api/app/Domain/Sicala/Services/ToolRegistry.php:14`): `all()` sorted by name, `offered()`, `usable()` = door + `allowed()`, `definitions()` (not strict), `validate()`.
- **Slate helpers**: `SlateWriteTool` base (write, company door, owner/admin/member) (`api/app/Domain/Slate/Sicala/Tools/SlateWriteTool.php:16-32`); `SlateTools::project()` / `refusal($projectId, $ability, $context)` (route policy as `not_found|project_archived|forbidden`) / `guard()` (maps domain exceptions to `ToolFailed` codes) (`api/app/Domain/Slate/Sicala/SlateTools.php:44-72, 157-171`). Pattern example `MoveProjectStageTool` (`api/app/Domain/Slate/Sicala/Tools/MoveProjectStageTool.php:81-110`: `authorize` uses `refusal(..., 'update')` then stage conflict; `run` through `PartnerWrite`).
- **Testing**: `FakeProvider` (`api/app/Domain/Sicala/Provider/FakeProvider.php:23`), never a network call; `queue()` turns for feature tests, `fromFile()` JSON rules for e2e (`:8-21`); every request recorded in `$requests`. Bound in tests or with `SICALA_FAKE_SCRIPT` (`SicalaServiceProvider.php:19-34`). Recorded e2e script: `web/e2e/sicala-script.json`. Helpers `sicalaReady()` (`api/tests/Helpers.php:217-224`), `toolContext()` (`:206-211`), `asMemberOf()` (`:193-203`). Tool tests call `ToolExecutor::check` for the card and `check`+`run` for confirm (`ProjectToolsTest.php:28-56`); full proposal lifecycle in `api/tests/Feature/Sicala/ProposalsTest.php:56-138`; offline Messages API rule check `api/tests/Feature/Sicala/MessagesApiContractTest.php`; test-only tool fixtures `api/tests/Fixtures/Sicala/GuardedWrite.php`, `PageLink.php`. The tool count and per-role offer lists are pinned in `api/tests/Feature/Sicala/ToolsTest.php:50-77` (must be updated for each new tool).
- **Existing tools (24)** (`ToolsTest.php:58-61`): Identity `get_my_profile`, `update_my_profile`; Tenancy `list_team_members`, `invite_member`; Slate read `search_projects`, `get_project`, `open_page`; Slate write `create_project`, `update_project`, `move_project_stage`, `set_checklist_item`, `add_project_comment`, `add_project_link`, `add_project_people`, `remove_project_person`, `place_file`, `set_project_cover`, `add_buyer`, `create_pitch`, `update_pitch_status`, `add_budget_line`, `add_talent_candidate`, `set_talent_status`, `add_distribution_contact` (classes under `api/app/Domain/Slate/Sicala/Tools/`, `api/app/Domain/Tenancy/Sicala/Tools/`, `api/app/Domain/Identity/Sicala/`).
- Prototype's greenlight actions to map: `gl_open, gl_set_intake, gl_set_checklist, gl_designate, gl_vote, gl_quad, gl_advance_submission, gl_send_committee, gl_needs_dev, gl_note` (`docs/reference/prodmee-slate-content-crew-ep_vJul23l.html:2772-2781`); `gl_vote` "cast AS the current user" (`:2776`), handler `:2926`.

---

## 8. Web

- **Nav**: `web/src/shared/layout/NavMenu.vue`; items are hard-coded `<li><RouterLink>` entries with `v-if` role computeds (`showBoard`, `showSlate`, `showTeam`, `showSettings`, `showAdmin`, `:28-45`), icons from `@lucide/vue` (`:3-14`), labels `shell.nav.*`, `data-test="nav-…"` (`:51-160`). Adding one: a computed for who sees it, an `<li>` with `RouterLink`, a `shell.nav.<key>` string in en/es, and a route. Doors: `useDoors()` (`web/src/shared/layout/useDoors.ts:11-14`, only `slate`).
- **Routes**: flat children of `AppShell` in `web/src/router/index.ts:48-170` (e.g. `projects/:projectId` → `ProjectPage.vue`, `:135-137`; `meta: { form: true }` / `{ fill: true }`).
- **Project page tabs**: `web/src/doors/slate/ProjectPage.vue`. `TabKey` union (`:100-110`), `tabs` computed from `project.can` flags (`:111-130`), open tab in `?tab=` (`:131-137`), unknown tab falls back to Overview (`:140-147`), panels mounted on first open and kept, refreshed on re-open (`:148-169`; `web/src/doors/slate/tabRefresh.ts:11-18`). Template: `<PmTabs v-model="tab" :tabs="tabs" keep-mounted>` with one `#<key>` slot each wrapping `<ProjectTabPanel v-if="has('<key>')" :signal="refresh.<key> ?? 0">` (`ProjectPage.vue:343-413`). Adding a tab: extend `TabKey`, push it in `tabs` under the right `can` flag, add the slot and component, add `slate.project.tabs.<key>` (en.json `:1367`) in en/es. DESIGN-SYSTEM lists the approved tabs (`docs/DESIGN-SYSTEM.md:416-422`); "a restyle never removes … unless Approved moves" (§1, §12 at `:488`). Existing Overview side panel holds `ProjectChecklist` (`ProjectPage.vue:354-356`); phase selection `web/src/doors/slate/checklistPhase.ts`.
- **Status pill and the single table**: `web/src/shared/design-system/status.ts:17-96` (`STATUS` kinds: pitch, shortlist, partnership, member, invitation, document, transcription, ai, project, option, showcase, profile, company, user, health), six tones (`:8`), `statusEntry('kind.value')` (`:104-110`). `PmBadge` `status` prop renders the pill from it (`web/src/shared/design-system/PmBadge.vue:18-40`). Spec: every API status enum value and every label list in the translations must be in the table (`web/src/shared/design-system/status.spec.ts:32-60`). Rules `docs/DESIGN-SYSTEM.md:279-283` (suggested tones: approved = success, pending = warning, declined/rejected = danger, draft/archived = neutral). **NOTE:** the project stage pill is not in `STATUS`; it uses per-stage tokens `head__pill--<stage>` / `--stage-<code>` (`web/src/doors/slate/ProjectHeaderCard.vue:48-49`; `api/config/prodmee/slate.php:13`). No greenlight kind exists.
- **Generated client**: Orval from `api/openapi/openapi.json` to `web/src/api/generated/prodmee.ts`, mutator `apiFetch` in `web/src/api/http.ts` (`web/orval.config.ts`; `web/src/api/README.md`), which adds bearer, Accept-Language and `X-Company` (`http.ts:4,37-40`). Usage: `import { v1ProjectsShow, type ProjectDetailResource } from '@/api/generated/prodmee'` then `const r = await v1ProjectsShow(id); if (r.status === 200) …` (`ProjectPage.vue:7-12, 166-169`); explicit company header example `notificationTarget.ts:41`. Regenerate: `composer openapi` then `npm run api:generate`; CI `contract` job.
- **i18n**: web `web/src/i18n/en.json`, `es.json` (+ `index.ts`, `locale.ts`); check `web/scripts/i18n-check.ts` (parity, no empty values, every literal key the code uses exists). API `api/lang/{en,es}/{auth,errors,invitations,notifications,roles,slate,validation}.php`, parity `api/tests/Feature/TranslationsTest.php:27`.

---

## 9. Feature flags (Pennant)

- Registered in `api/config/prodmee/flags.php:10-17`: `mail.outbound` (global, default on in `local` only), `sicala.enabled` (company, on everywhere). Defined at boot `Feature::define($name, …environment(default_on_in))` (`api/app/Domain/Platform/PlatformServiceProvider.php:39`). Service `Flags` (`api/app/Domain/Platform/Services/Flags.php:14`: `registered()`, `active($flag, ?$companyId)`, `values()`, `set()`); company scope `company:<id>`.
- `docs/feature-flags.md:18-25` table `| Flag | Gates | Default | Off-state behaviour | How to turn on | Phase | Built |`; built rows end with the chunk id. Test `api/tests/Feature/Platform/FeatureFlagsTest.php:199-208` regex `^\| \`flag\` \|.*\| (P\d-\d\d) \|$` must equal the config keys (both ways). No greenlight flag is listed. **NOTE:** `flag.changed`'s `flag` property is an enum of the two flags (`ActivityEvent.php:163`); a new flag needs adding there.

---

## 10. Existing "greenlight / committee / vote" names

- **Code**: nothing in `api/app`, `api/config`, `api/database`, `api/routes`, `api/tests` or `web/src` (excluding generated) except:
  - `api/app/Domain/README.md:3` names a `Greenlight` domain folder (not created).
  - Checklist item `fin_green` "Greenlight"/"Luz verde" (`api/config/prodmee/slate.php:33`; `api/lang/en/slate.php:131`, `api/lang/es/slate.php:131`; `web/src/i18n/en.json:1216`, `es.json:1216`) and in the DB check (`create_project_checklist_items_table.php:33`).
  - A comment citing the prototype's greenlight log wording (`web/src/shared/activity/CompanyActivityPage.vue:27`).
  - No migration, enum, model, route, notification type, activity event, flag, status entry or Sícala tool.
- **Docs**:
  - `docs/PHASES.md:109-123` Phase 3: committee per company, approvers per stage; six stages (submission and intake, initial review, gut-check, four-quadrant analysis, ready for greenlight with the 22-document checklist, committee vote); voting rules (one yes at approver gates, majority at quadrant and committee), close early, needs development, reopen, reconsider, decision log, feed announcements; Sícala tools; one run in two parts A/B, one walk; exit "a project goes from submission to greenlit, every rule covered by tests".
  - `docs/03-DATA-MODEL.md:336-348` §8: `greenlight_committee_members`, `greenlights` (stage `submission, initial, gutcheck, quadrant, ready, committee`; status `open, committee, greenlit, passed`; `dev_loops`, `dropped_at_stage`), `greenlight_intake` (jsonb fields, `documents_provided text[]`), `greenlight_approvers` (stage `initial, gutcheck`), `greenlight_votes` (`yes, no, abstain`, `round`, unique `(greenlight_id, stage, round, user_id)`), `greenlight_quadrants` (`creative, finance, production, business`; score `strong, ok, weak`), `greenlight_checklist` (item_no 1–22, received `yes|no|na`, result `pass|flag|na`, note, manager_id; "The 22 items are config, not rows"), `greenlight_notes`, `greenlight_events` (`approved, rejected, needs_dev, reopened, reconsidered, greenlit`, tally jsonb). Diagram `:428`; Q2 checklist customisation not in v1 (`:460`). No code references §8.
  - `docs/00-MASTER-ARCHITECTURE.md:117` (Greenlight domain, phase 3), `:172-173` (committee/approver are flags, not roles), `:211` (`greenlight.cast_vote` tool), `:226` (final vote is a confirmed proposal), `:339,346-347` (vote-needed notifications; greenlight history reads from activity).
  - `docs/05-SECURITY.md:211` (votes and decisions are audited), `:247` (votes keep "Deleted user"); `docs/02-CONVENTIONS.md:17` (`CastGreenlightVote` as an action example); `docs/04-API-DESIGN.md:39` (409 `conflict` for a vote on a closed stage).
  - Prototype: comment "Majority of votes decides" (`docs/reference/prodmee-slate-content-crew-ep_vJul23l.html:6042-6046`), `GL_CL` 22 items (`:6047-6070`), intake fields `GL_INTAKE_BA/FIN/REQ/REQUIRED` (`:6071-6074`), greenlight functions from `:6075` (committee `:6257-6273`, tally `:6280`, approvers `:6284-6293`, voter pool `:6294`, stage vote `:6301`, decide `:6312`), actions `:2772-2781`.

**Premises to flag for the plan**
1. Stage values in 03-DATA-MODEL §8 (`greenlights.stage`) are separate from the Slate's eight project stages; no existing code ties a greenlit decision to a project stage move.
2. The 22-item greenlight checklist is unrelated to the 27-item production checklist (which already has an item called "Greenlight", `fin_green`).
3. No permission system: committee/approver must be new rows checked in new policy methods (architecture says flags, not roles).
4. Notification mail and text substitute only actor, company and role; a "vote needed on <project>" message needs a change to `NotificationMail`, `SendNotificationMail` and `notificationText.ts`, or wording without the title (the P2-02 precedent).
5. Activity has no per-project or committee-member read; only owners and admins read the company log.
6. "Feed announcements" (PHASES.md:117) has no feed to post into yet (no feed model or table exists in `api/app`).
