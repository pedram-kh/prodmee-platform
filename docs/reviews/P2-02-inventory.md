# P2-02 inventory — project access and co-productions

Status: Read-only inventory · 2026-11-15 · Author: Claude Code · Branch `chunk/p2-02-access` (from
`main` at `11c3ae7`, which matched `origin/main`)

PROD-DATA RISK: NONE — read-only; one new docs file. Nothing was written anywhere.

Sources:
- the prototype `docs/reference/prodmee-slate-content-crew-ep_vJul23l.html` (vJul23; "line" below
  means a line of this file). Line 5079 is one 554 KB string holding the embedded Executive Producer
  app, with its own `visibleProjects`; it is excluded;
- the old platform under `content.prodmee/`, read-only (no `.env*` opened). **A/** =
  `prodmee-slate-api/`, **W/** = `prodmee-slate-web/`, **M** =
  `A/database/migrations/2026_06_14_200000_create_slate_schema.php`;
- this repository at `11c3ae7`.

---

## Premises overturned

1. **The old platform has no companies, partners or co-producers at all.** It is single-tenant; a
   grep for compan/partner/copro finds only prose (`A/app/Services/Anthropic.php:14`,
   `A/database/seeders/DatabaseSeeder.php:52,57`, `A/config/slate.php:49`). "Co-production" there is
   either `projects.origin = externo` (M:41) or "the project has an external collaborator"
   (`W/src/components/ProjectCard.vue:20`). **Co-productions between companies come from the
   prototype only**, and the phase 8 import has nothing to map into `project_companies`.
2. **"Narrowing `ProjectAccess::visible` is enough" holds for people inside the owning company and
   fails for co-productions.** Every company-owned query is filtered by the current company
   (`api/app/Support/Tenancy/CompanyScope.php:22`), and a project's children carry the **owner's**
   `company_id` (`2026_11_15_100004…100006` migrations). A partner company's request
   (`X-Company: partner`) cannot read the owner's project row or any child row without a sanctioned
   cross-tenant path, which the tenancy contract requires to be listed and tested (contract 4;
   `TenancyArchTest.php:107,119`). Row X5 is reserved for it (`docs/security/tenancy.md`, "X5
   Co-production partner reads a shared project", phase 2) but nothing exists yet.
3. **`ProjectPolicy` ignores the project.** Every ability is the person's role in the current
   company (`api/app/Domain/Slate/Policies/ProjectPolicy.php:25-56`); per-project rights (a member
   only on their projects, a partner read-only) need the policy to consult the project, not only
   `visible()`.
4. **`CurrentCompany::runAs()` clears the role** (`api/app/Support/Tenancy/CurrentCompany.php:64-73`).
   Entering the owner company to read a co-produced project would make `ProjectAccess::seesProjects()`
   false (`ProjectAccess.php:45-49`): the existing setters cannot serve a partner's request as they
   are.
5. **The data model's `project_companies` (C: `project_id, company_id, relation, access`) breaks the
   tenancy contract as written.** If `company_id` is the partner, the row "belongs" to the partner
   and the owner cannot read it under its own scope; contract 8 says a reference to a company that
   does not own the row is named for its role (`as_company_id`, `about_company_id`). The table needs
   designing (Q12).
6. **"Co-prod" means three things in the prototype and two in the old platform.** The prototype's
   filter means external collaborators (`matchProject`, 2352–2354: `isCo=(p.collaborators&&
   p.collaborators.length>0)`); its badge means partner companies **or** externals (`cardHTML`,
   1708); its one-pager eyebrow means `origin === 'externo'` (2470). The old platform: badge and
   filter = externals (`ProjectCard.vue:20`; `W/src/views/SlateView.vue:35-37`), eyebrow = origin
   (`W/src/components/OnePager.vue:25`).
7. **In the prototype any member manages access and partners**, not only admins: the edit form opens
   for `['admin','member']` (1747, 2481) and `addAccess`, `removeAccess`, the owner select and the
   partner checkboxes check nothing (1764–1794, 2564–2571, 2629). Sícala's prompt says "Only admins
   can do any of this" (2822) but its code lets members add and remove (2969–2985). The old
   platform likewise lets any member attach or detach anyone (`A/app/Http/Controllers/
   ProjectController.php:97-119`).
8. **Externals see what is labelled internal, in both sources.** Prototype: the budget tier on cards
   (1694–1713), the budget tracker, checklist and "Internal comments" (2514–2527, 2711), and they can
   post comments (`addComment` has no type check, 2722). Old: `notes`, `shareToken` and comments in
   every response (`A/app/Http/Resources/ProjectResource.php:39-52`), comment posting with `view`
   only (`A/app/Http/Controllers/CommentController.php:14`), and the whole buyer list
   (`A/app/Http/Controllers/BuyerController.php:11-14`).
9. **Members see only their projects in both sources** (prototype `visibleProjects` 1484–1485; old
   `A/app/Models/Project.php:18-29`, `test_member_only_sees_assigned_projects`,
   `A/tests/Feature/ApiFlowTest.php:80-99`). P2-01's "every member sees every project" was the
   interim rule (P2-01 D3); P2-02 is where it narrows.
10. **Nobody is told when they are added** to a project, or when a company is made co-producer, in
    either source (prototype `addAccess` 1789, `createProject` 1823, Sícala 2969–2982, 3191; old:
    no event or notification, `A/app/Http/Controllers/ProjectController.php:97-110`).
11. **About 31 test functions encode "every member sees every project"** (I15); they change with the
    rule. The e2e suite acts as owners and is not affected by narrowing members.

---

## I1. Visibility in the prototype

| Item | Lines | Detail |
|---|---|---|
| `currentUser` | 1470 | The person chosen in "Viewing as", over members and collaborators (`allPeople` 1468) |
| `isAdmin` / `isPlatformAdmin` | 1471, 1473 | `type==='admin'`; platform admins are also `type:'admin'` (3162) |
| `activeCompanyId` | 1474 | No user: null. Platform admin: the switcher's company or null ("All companies"). Others: their `companyId`; null for externals (no company) |
| `projectCompanies` / `inCompany` | 1476, 1477 | `[p.companyId, …p.coCompanies]`; a null company matches every project |
| `visibleProjects` | 1479–1486 | External: projects listing them in `collaborators` (any company). Otherwise `base` = projects owned **or co-produced** by the active company; admin: all of `base`; member: `base` where `members` includes them |
| `visibleMembers` | 1487 | The active company's members (all members when null, e.g. for an external) |
| `visibleCollaborators` | 1488–1492 | Collaborators on any project owned or co-produced by the active company |

Callers of `visibleProjects`: the sidebar's external list (1507), the board (1586), pitches
(1869), the new pitch picker (1957), people-filter counts (2407), the board refresh (2451),
Sícala's context and resolver (2841, 2882), the showcase picker (4031), profile stats (5611).

**Reached without `visibleProjects`** (the prototype trusts the id): `openProject` (1744); stage,
save, delete, access add and remove (1755–1793); `moveProjectStage` (2171, only externals blocked);
share (2187–2232); files, links, cover, auto-fill, scripts, decks, bible, the checklist
(`toggleCheck` 3527), budget and depth sections (2321–2342, 2635–2643, 3376–3978); comments
(2722, 2732); the Team page's counts and titles across all companies (1717, 1725); the person modal
(2066–2067); a buyer's pitches (2013); Sícala's context lists of pitches, companies and showcases
(2851–2852, 2871); `deletePerson` and `deleteUser`, which strip a person from every project (2106,
2110, 4317); greenlight (6089–6516). Public share and showcase tokens (2259, 4073) bypass by
design.

## I2. People on a project (prototype)

| Item | Lines | Detail |
|---|---|---|
| Edit form "Project access" | 2598–2607 | "Only the people listed can see this project." Internal team chips with "＋ Team"; "Co-producers / external" chips with "＋ Collaborator"; × removes |
| Who reaches it | 1747, 2481, 2532 | `edit` for admins **and members**; `openEdit` checks nothing |
| `openPicker` | 1773–1788 | Pools: all members, or all collaborators, not yet on the project; **not filtered by company or active status** |
| `addAccess` / `removeAccess` | 1789–1794, 1764–1769 | Add or remove; no role check; nothing stops removing yourself or the last person |
| Creator on create | 1813, 1823–1826 | Banner "you and your company admins will have access"; `members:[creator]`; admins see it through `visibleProjects`, not membership |
| Removing a person | 2104–2111, 4310–4318 | `deletePerson` (not for admins) strips them from every project's members and collaborators; `deleteUser` the same. Moving a person to another company (3182) leaves their project rows |
| Person modal | 2063–2097 | "Project access · n" over all companies; permission row only for admins (2076) |
| Team page | 1522, 1716–1733 | Admins only in the nav (1522, not re-checked); "N PROJECT(S) WITH ACCESS" and "ACCESS: titles" counted over all companies |

## I3. External collaborators (prototype)

| Item | Lines | Detail |
|---|---|---|
| Create | 1831–1851 | `openAddCollab` (Name, Role, Email) → `createCollab`: `type:'external'`, **no company**. "They see nothing until given access per project… can work across companies." Sícala `add_external` (3144–3150) needs `isAdmin()` |
| Shell and board | 1501, 1511, 1561–1570, 1588–1597 | No nav; "Your projects" with a banner; cards without drag; no filter bar; empty "You do not have access to any project yet" |
| Card | 1694–1713 | No drag, no share icon; **still shows the budget tier**, every person's avatar and the Coprod badge |
| One-pager | 1746, 2464–2530 | `internal=false` hides Stage, Budget and Internal notes (2494–2498) and the tools; **still shows** the checklist, the budget tracker with figures, depth sections, files, links, decks and "Internal comments" (2514–2527) |
| Comments | 2693–2737 | Externals see "Internal comments" and **can post**; they delete their own (2698) |
| Checklist, files, links, budget | 3515–3527, 2281, 2300, 3970 | Read-only in the UI (`toggleCheck` itself unguarded) |
| Sícala | 1572, 2840–2875, 2901–2903 | They can chat; writes refused; the context leaks notes, budget, every person and every pitch and showcase |

## I4. Co-productions (prototype)

| Item | Lines | Detail |
|---|---|---|
| Visibility | 1476–1477, 1483 | A partner company sees the project in its own slate: its admins all of them, its members only if listed in `members` |
| Edit form | 2564–2571, 2629 | "Production company (owner)" select over all companies, and "Co-producing companies" checkboxes: "Ticked companies see this project in their own slate too. The owner above keeps control of it." With one company: "Only one production company exists so far." Any admin or member reaching the form can change the owner and the partners |
| Eyebrow and `_coLine` | 2470, 2472 | "· CO-PRODUCTION" from `origin`; "Owner × Partner · Partner" from `coCompanies` (also on share and showcase pages) |
| Card | 1708 | Owner name only under "All companies"; the Coprod badge for partners **or** externals |
| `set_project_company` | 3191–3203 | Sícala, admins, a visible project: sets the owner and replaces the partner list |
| What a partner's admin can do | 1483–1485, 1761 | Everything the owner can: edit, change the owner, untick partners (its own company too), manage access, share, delete (`deleteProject` has no check). This contradicts "The owner above keeps control of it" |
| Other reads and writes | 1825, 2873, 2963, 4222, 4271, 4461, 6758 | New projects start without partners; Sícala's context `co_producers`; Settings counts "N co-produced"; deleting a company removes it from partner lists |

The "co-prod" meanings: filter = externals (2352–2354), badge = either (1708), eyebrow = origin
(2470); premise 6.

## I5. The old platform

| Item | Path:line | Detail |
|---|---|---|
| `users.role` | `A/database/migrations/0001_01_01_000000_create_users_table.php:21-22` | `admin`, `member`, `external` (one role for the whole platform) |
| `project_user` | M:57-65 | `project_id`, `user_id` (both cascade), `relation` default `member` (`member`, `external`), unique pair; no check constraint |
| Visibility | `A/app/Models/Project.php:18-42` | Admins see all; others need a row whose `relation` matches their role (`external` for externals, `member` otherwise). **A mismatched row hides the project from that person** while others still see them on it |
| Policy | `A/app/Policies/ProjectPolicy.php:10-32` | view = visible; update and delete = admin or member and visible |
| Attach / detach | `A/app/Http/Controllers/ProjectController.php:97-119`; `A/routes/api.php:47-48` | Any member who can see the project; `syncWithoutDetaching` overwrites the relation; no check of role vs relation, status, or admin targets |
| Creator | `ProjectController.php:54-55` | Attached as `member` |
| People list | `A/app/Http/Controllers/PeopleController.php:15-31` | Writers get **every user with email and status**, disabled included |
| Invitations | `A/app/Http/Controllers/Settings/UserAdminController.php:31-76` | Admin only; platform-wide role; never tied to a project |
| Role change, disable, delete | `UserAdminController.php:78-124` | Role change leaves `project_user` rows (they may go dark); disable keeps rows; delete cascades |
| What an external receives | `A/app/Http/Resources/ProjectResource.php:39-75` | `notes`, `shareToken`, members and collaborators (names, roles), comments, links, files (signed URLs), checklist: nothing filtered by role. Externals can post comments (`CommentController.php:14`), read all buyers (`BuyerController.php:11-14`) and the pitches of their projects (`PitchController.php:13-21`); refused: Sícala (`AiController.php:26`), people, settings, writes |
| Web | `W/src/components/ProjectModal.vue:173-180, 316-340`; `W/src/components/ProjectCard.vue:18-20, 45-50`; `W/src/components/PeopleFilter.vue:15-29`; `W/src/views/SlateView.vue:35-41, 79-89` | Access chips (Internal team / Co-producers / external) for writers; avatars (4 + N); the Coprod badge = an external is attached; the people filter (union of people on visible projects, AND); the external view with a banner and read-only modal (which still shows notes and comments) |
| Notifications | — | None when someone is added; the only mails are the invitation and the sign-in code (`A/app/Mail/InvitationMail.php:22-35`) |
| Sícala | `A/app/Services/Sicala.php:115-184, 336-359` | `create_project` attaches people with relations by action, not role; `add_member`/`add_collaborator` resolve people over **all users** by substring; `remove_member` detaches any relation |
| Tests | `A/tests/Feature/ApiFlowTest.php:80-99, 101-105, 139-148, 181-187`; `ShowcaseTest.php:59-69` | No test of attach/detach, the mismatch, or what an external reads |

**For the phase 8 import** (`MIGRATION-PLAN.md`): `project_user` → `project_members` with the
relation; rows whose relation does not match the person's role (hidden today) must be listed and
decided; projects with **no** rows (visible only to admins today) must stay visible to owners and
admins; rows of disabled and invited users exist; attachment dates exist (`withTimestamps`,
`Project.php:46`); `projects.origin = externo` is not a co-production between companies; nothing
maps to `project_companies`.

## I6. This repository: every way to a project

| Caller | Path:line | Goes through |
|---|---|---|
| `{project}` binding (every project route) | `api/app/Domain/Slate/SlateServiceProvider.php:36-39` | `ProjectAccess::find` |
| Board and list | `api/app/Domain/Slate/Services/ProjectQuery.php:44` | `ProjectAccess::visible` |
| `get_project` | `api/app/Domain/Slate/Sicala/Tools/GetProject.php:80` | `ProjectAccess::find`, then `Gate::denies('view')` |
| `search_projects` | `SearchProjects.php` → `ProjectQuery::page` | `visible` |
| `CurrentProject` (Sícala context) | `api/app/Domain/Slate/Services/CurrentProject.php:20` | `ProjectAccess::find` |
| Children (checklist, comments, links) | `ProjectPages.php:22-24`; `ProjectWorkController.php:57, 83, 110`; `ManageLinks.php:48-54`; `SetChecklistItem.php:42`; `GetProject.php:88-119` | by `project_id`, **after** the project passed the binding or `find` |
| Stage move re-read | `api/app/Domain/Slate/Actions/MoveProjectStage.php:37, 49` | the bound project's id (already checked) |
| Activity titles | `api/app/Domain/Slate/Services/Projects.php:28` | **direct** (titles of any project of the company) — read only by the company activity page, owners and admins |
| Option usage counts | `api/app/Domain/Slate/Actions/ManageProjectOptions.php:93, 107` | **direct** (counts) — Settings, owners and admins |
| Policy | `ProjectPolicy.php:20-56` | the role only; `seesProjects()` / `manages()` (`ProjectAccess.php:45-55`) |

**Verdict:** for people of the owning company, narrowing `visible()` (and making the policy consult
the project, premise 3) covers every route, tool and the context; the two direct reads serve owners
and admins only, who keep seeing every project. **For a partner company it is not enough** (premise
2): the binding, the queries and every child read run under the partner's company scope.

## I7. The company scope and sanctioned cross-tenant reads

| Item | Path:line | Detail |
|---|---|---|
| The scope | `api/app/Support/Tenancy/CompanyScope.php:20-23` | `where company_id = CurrentCompany::require()` on every query; throws without a company |
| Setters | `api/app/Support/Tenancy/CurrentCompany.php:48-73`; tenancy.md S1–S6 | `enterAsMember` (S1, the middleware, with the role); `runAs` (S2–S4, S6; **clears the role**) |
| Cross-tenant files today | tenancy.md X7a–X7e, X9–X11 | `AdminCompanies.php`, `PlatformUsage.php`, `SetCurrentCompany.php`, `MyCompanies.php`, `FindInvitationByToken.php`: raw `DB::table(...)` reads of named columns, each listed |
| How it is enforced | `api/tests/Feature/Tenancy/TenancyArchTest.php:46, 107, 119, 134, 146` | Files allowed to use `withoutGlobalScope(s)`, raw SQL on company tables, setters and quiet writes must be listed in tenancy.md's Files columns |
| What a partner's request would need | — | (a) the `project_companies` row that grants it, readable without the owner's scope; (b) the owner's project row and its children (all carry the **owner's** `company_id`: `projects`, `project_checklist_items`, `project_comments`, `project_links`, and the owner's `company_project_formats`/`genres` for its format and genre names); (c) for any write a partner may make, a write in the owner's company. That is a new listed read path (X5) and possibly a new setter, with the partner's role kept |

## I8. Memberships and invitations (P1)

| Item | Path:line | Detail |
|---|---|---|
| Inviting an external | `api/app/Domain/Tenancy/Http/Requests/CreateInvitationRequest.php:18` | Any of the four roles; owners and admins invite (`InvitationPolicy.php:20-27`) |
| What an external reaches today | `MembershipPolicy.php:21-25`; `ProjectPolicy.php:20-27`; `ProjectAccess.php:35-49` | The company door (home, own profile, notifications, company Sícala); **not** the member list; the Slate door with an empty project list (P2-01 P7) |
| A disabled membership | `api/app/Domain/Tenancy/Http/Middleware/SetCurrentCompany.php:59-62` | `403 company_access_denied` at every request in that company |
| Member of A, external of B | `SetCurrentCompany` (S1, X9) | Yes: the role comes from the membership named by `X-Company` on each request; one session switches company and role |
| Account disabled by Prodmee | P2-01 walk F8 | Cannot sign in anywhere; memberships kept |

## I9. The data model against the P2-01 schema

| Table (03-DATA-MODEL §6) | Columns there | Fit with P2-01 |
|---|---|---|
| `project_members` (C) | `company_id, project_id, user_id, relation (member, external), unique(project_id, user_id)` | Fits the child pattern: (`company_id`, `project_id`) → `projects(company_id, id)` as for comments and links. `user_id` should also be an active membership of that company — not expressible as a foreign key across `company_user`'s `status`; enforced by the action (and the same composite key on `company_user(company_id, user_id)` if wanted) |
| `project_companies` (C) | `project_id, company_id, relation (owner, coproducer), access (read, edit)` | **Needs redesign** (premise 5): owner-owned row (`company_id` = owner, `partner_company_id` named for its role, unique (`project_id`, `partner_company_id`)), or no "owner" rows at all (the owner is `projects.company_id`) |

Queries with an access join:
- Board and list today: `projects where company_id = ? and deleted_at is null [filters] order by
  stage_changed_at desc, id desc`, with a correlated count of ticked items
  (`ProjectQuery.php:42-71`); index `projects_board (company_id, stage, stage_changed_at desc)
  where deleted_at is null`; capped at 500 by the web (TD-054).
- A member's board adds `exists (select 1 from project_members pm where pm.company_id = ? and
  pm.project_id = projects.id and pm.user_id = ?)`: index (`company_id`, `user_id`, `project_id`)
  plus the unique (`project_id`, `user_id`).
- A partner's board reads `projects` of other companies through `project_companies` where
  `partner_company_id = ?`: index (`partner_company_id`, `project_id`); its own projects union the
  partnered ones, so its cursor sorts a union (TD-054's cap still applies).

## I10. Internal-only fields today

| Field | Where the API returns it | Narrower audience |
|---|---|---|
| `notes` | `ProjectDetailResource.php:49`; `get_project` `internalNotes` (`GetProject.php:112`) | Hidden from externals in both sources' UIs (prototype 2494–2498); returned by the old API (premise 8) |
| Comments | `GET /projects/{id}/comments` (`ProjectWorkController.php:52-63`); `commentCount` (`ProjectDetailResource.php:53`); `get_project` `recentComments` (`GetProject.php:120`) | "Internal comments… never shown on a shared link"; externals see them in both sources |
| Checklist | `ProjectDetailResource.php:51`; `ProjectResource.php:32` (`done` count); `get_project` | Read-only for externals in both sources |
| Links | `ProjectDetailResource.php:52`; `get_project` | Shown read-only to externals in both |
| Budget tier | `ProjectResource.php:31`; `ProjectDetailResource.php:38`; `get_project` `budget` | Hidden on the prototype's one-pager for externals but shown on their cards |
| Origin | `ProjectResource.php:30`; `ProjectDetailResource.php:37`; `get_project` | Not shown to externals in the prototype |
| `createdBy`, `can` | `ProjectDetailResource.php:50, 57` | `can` must reflect per-project rights after P2-02 |

## I11. Filters (TD-053)

| Item | Where | Detail |
|---|---|---|
| Prototype people filter | `peopleFilterHTML` 2404–2443; `matchProject` 2355–2357; shown at 2397 | **Admins only**; "Projects all of the selected people can see" (AND); people = the company's members and collaborators (not the visible projects' people); counts over visible projects; inactive people included |
| Prototype co-prod filter | 2352–2354, 2393–2396 | "Co-production" / "In-house only" = has / has no external collaborator |
| Old platform | `W/src/components/FilterBar.vue:51-56`; `PeopleFilter.vue:15-29`; `SlateView.vue:35-41` | People = union of people on visible projects; AND; co-prod = has an external |
| Where they enter here | `api/app/Domain/Slate/Http/Requests/ListProjectsRequest.php:29` (the `filter` keys); `ProjectQuery.php:42-71` (one more `where exists` per person, and a co-prod clause); `web/src/doors/slate/useProjectFilters.ts:17` (`KEYS`); `ProjectFilterBar.vue:25, 125-145` (a people popover like the prototype's) |

## I12. Where the UI would change

| Place | Path:line | Today |
|---|---|---|
| Card | `web/src/doors/slate/ProjectCard.vue:74-91` | Format · genre, title, hook, footer (budget, progress), the ⋯ menu. Avatars and a Coprod badge would go in the footer (prototype 1694–1713) |
| One-pager | `web/src/doors/slate/ProjectPage.vue:144-180, 214, 263, 280` | Header actions; the eyebrow (owner × partners would go here, prototype 2472); the internal strip; then checklist, links, comments. "People and access" fits after the internal strip, or as its own section for those who manage it |
| Edit page | `web/src/doors/slate/ProjectEditPage.vue:267-269` | Ends with internal notes; the prototype's access chips and companies sit at the end of its form (2564–2607) |
| Member list API (a picker) | `api/routes/api.php:136`; `MembersController.php:36-48`; `MemberResource.php` | Owners, admins and members (not externals); paged 50; name, email, role, membership status, `accountDisabled`, profile card with photo. No search parameter (the admin console's search is separate) |
| A company picker | — | Nothing: companies are found only by platform admins (`AdminCompanies.php`); `Companies::names` resolves names by id only |

## I13. Activity and email

| Item | Path:line | Detail |
|---|---|---|
| Events | `api/app/Domain/Platform/Services/ActivityEvent.php` | P2-01's `project.*` events, ids and codes only; a recorder inside the action's transaction |
| Notifications | `api/app/Domain/Platform/Services/NotificationType.php:8-19`; `config/prodmee/notifications.php:8-17`; `Notifications::notify` (`Notifications.php:19`) | In-app and email per type and per person's preference; email from the `default` queue, gated by `mail.outbound` (default off); e.g. `added_to_company` |
| The sources | premise 10 | Neither notifies anyone added to a project or a company made co-producer |

## I14. Sícala's access actions (prototype) and what P2-02 changes in the read tools

| Action | Lines | Checks | Effect |
|---|---|---|---|
| `add_member` / `add_collaborator` (also many projects at once) | 2758, 2822, 2969–2982 | Writer (members too); person over every company; visible projects | Adds; no type check |
| `remove_member` | 2983–2985 | Writer | Removes from `members` only (no `remove_collaborator`) |
| `add_external` | 3144–3151 | Admin | Creates a collaborator |
| `invite_user`, `set_user_role`, `set_user_active`, `set_user_company`, `create_company` | 3129–3190 | Admin or platform admin | Users and companies (P1's console and Team page cover these differently) |
| `set_project_company` | 3191–3203 | Admin | Changes the owner, replaces partners |

All write actions are P2-06's. What P2-02 must still change: `search_projects` and `get_project`
follow the narrowed rule automatically through `ProjectAccess` (I6); `get_project` must apply the
same field filtering as the API for externals and partners (I10: `internalNotes`, `recentComments`,
`budget`); it should return the project's people and companies (names, roles) to those who may see
them; `currentProject` in the context stays `{id, title, stage, archived}`. The `MessagesApi`
contract and the live group re-run if a tool's output changes shape.

## I15. Tests that encode "every member sees every project"

Counted as test functions that act as a plain member on a project the member did not create (a
heuristic, checked by reading): `MoveProjectStageTest` 6, `ProjectWorkTest` 12, `ProjectsTest` 7,
`ProjectAccessTest` 1 (plus its "an owner, an admin and a member see…" dataset), `SlateToolsTest` 3 —
**about 29–31**. `ConcurrentStageMoveTest` calls the action below the access rule (unaffected);
`SlateIsolationTest` uses owners (unaffected); the e2e suite acts as owners (unaffected), except that
any new e2e for members needs a second person (the `team.spec.ts` invite flow, or a seeded member).

## I16. "All companies" and platform-admin browsing

The prototype's switcher (1539–1544, `setCompany` 1493) lets a platform admin set no company, which
widens every list to every company (1474, 1477): projects, people, showcases, Sícala's context. **This
build has no counterpart**: the company switcher lists only the person's memberships
(`MyCompanies`, tenancy.md X10), and the console reads **about** companies, never **into** them
(`docs/security/tenancy.md:120`, row X7; enforced by `AdminArchTest`). Nothing in P2-02 should add one.

---

## Prototype coverage (for the plan)

| Feature or screen | Coverage | Basis |
|---|---|---|
| Members see only the projects they are on; owners and admins see all | In the prototype | 1479–1486 (and the old platform) |
| Creator on the project | In the prototype | 1823–1826 |
| People and access on a project (internal team, externals) | Partly | 2598–2607; who may manage it is a question (Q3) |
| External collaborators: invited, see only their projects | Partly | 1831–1851, 1588–1597; what they see differs (Q4–Q5) |
| Co-producing companies on a project | Partly | 2564–2571; how a partner is added (Q6), its rights (Q7–Q9) |
| Changing a project's owner company | In the prototype | 2564–2565, 3191–3203 (Q-list: out of scope recommended) |
| Avatars and the Coprod badge on the card; owner × partners on the one-pager | In the prototype | 1694–1713, 2472 |
| People filter, co-prod filter | Partly | 2352–2443 (TD-053) |
| Telling a person they were added; a company it was made partner | Not in the prototype | Q11 |

---

## Questions for Pedram

**Q1 — Who sees which projects of their own company?**
- A) **Owners and admins see every project; members and externals see only the projects they are
  on.** (Recommended: both sources do this; P2-01's "all members" was the interim rule.)
- B) Members see every project; externals only theirs.
- C) A company setting chooses A or B.
- D) Use your judgment.

**Q2 — Is the creator put on the project automatically?**
- A) **Yes, as a member** (both sources). (Recommended: otherwise a member who creates a project
  loses it at once under Q1 = A.)
- B) No.

**Q3 — Who adds and removes people on a project?**
- A) **Owners and admins only.** (Recommended: the prototype's Sícala prompt says so, 2822; the
  prototype's and old platform's "any member" let a member add themselves anywhere they can see and
  remove colleagues.)
- B) Owners, admins, and members on that project (the prototype's and old platform's behaviour).
- C) B, but only owners and admins add externals or partner companies.

**Q4 — What does an external see on a project?**
- A) **The one-pager's creative fields, links, and the checklist read-only; never internal notes,
  the budget tier, origin or internal comments; people's names but not emails.** (Recommended: what
  the prototype's labels promise.)
- B) As the prototype: everything but stage, budget and notes on the one-pager, including comments.
- C) The company chooses per project.

**Q5 — Can an external change anything?**
- A) **No: read-only** (no ticks, comments, links, stage). (Recommended.)
- B) They may comment (on a separate thread their team also sees).
- C) They may comment in the internal thread (as both sources).

**Q6 — How is a partner company added to a project?**
- A) The owner company's owner or admin picks a company that already exists on Prodmee by exact name
  or id; it is linked at once.
- B) **As A, but the partner's owners must accept (an invitation per project) before anything is
  shared.** (Recommended: nothing crosses companies without both sides agreeing.)
- C) Only a platform admin links companies.
- D) Leave co-productions out of P2-02 (a later chunk), and build members and externals now.

**Q7 — What may a partner company do on a shared project?**
- A) **Read only, by default; the owner may grant "edit" (fields, checklist, links, comments),
  never access, archive, owner or partners.** (Recommended: the data model's `access` column; "The
  owner above keeps control of it", 2569.)
- B) Read only, always.
- C) Edit, always (the prototype's actual behaviour).

**Q8 — Which of the partner's people see a shared project?**
- A) **The partner's owners and admins; its members only if put on the project by the partner's
  owners or admins.** (Recommended: the same rule as Q1 inside the partner.)
- B) Every member of the partner company.
- C) Only people the owner company names.

**Q9 — Does a shared project appear on the partner's own board and list?**
- A) **Yes, with the owner company's name on the card and "co-production" marked.** (Recommended:
  the prototype, 2569 "see this project in their own slate too".)
- B) In a separate "Co-productions" list only.

**Q10 — What does "co-prod" mean in the badge and the filter?**
- A) **A partner company is on the project.** External collaborators show as avatars (grey), not as
  "Coprod"; `origin` stays its own field. (Recommended: one meaning.)
- B) Partner companies or externals (the prototype's badge).
- C) Externals only (the prototype's filter and the old platform).

**Q11 — Are people told when they are added?**
- A) **Yes: an in-app notification, and email by the person's preference (sent only while
  `mail.outbound` is on), to a person added to a project and to a partner's owners when invited.**
  (Recommended: the P1-05 pattern; neither source tells anyone.)
- B) In-app only.
- C) Nobody is told (both sources).

**Q12 — The shape of `project_companies` (premise 5).**
- A) **Owned by the owner company: `company_id` (owner), `partner_company_id` (named for its role),
  `project_id`, `access` (`read`, `edit`), `status` (`invited`, `active`, `declined`, `removed`),
  timestamps; no "owner" row (the owner is `projects.company_id`); composite key to the project.**
  (Recommended: contract 8.)
- B) The data model as written (a row per company, owner included).
- C) Two tables, one per side.

**Q13 — The partner's people on a shared project: where do their rows live?**
- A) **`project_members` in the owner's company, with an `as_company_id` (the partner) for people
  who belong to the partner; the partner's owners and admins manage only their own people's rows.**
  (Recommended: one list of who is on the project, read through one listed cross-tenant path.)
- B) A partner-owned table of its own people on the project.

**Q14 — A person who leaves the company, or whose membership is disabled.**
- A) **Their project rows stay but give nothing while the membership is not active; re-enabled, they
  return.** (Recommended: the P1 rule for memberships.)
- B) Rows are removed when the membership is disabled or left.

**Q15 — Comments on a co-produced project: who sees them?**
- A) **Everyone with access to the project in either company; still never on share links.**
  (Recommended.)
- B) Each company sees only its own comments.
- C) Read-only partners see none.

**Q16 — The people filter (TD-053).**
- A) **Everyone who sees the board; the people offered are those on the visible projects; AND.**
  (Recommended: the old platform; the prototype's admin-only rule hides a useful filter from members.)
- B) Owners and admins only (the prototype).

**Q17 — Changing a project's owner company** (prototype 2564–2565, 3191).
- A) **Not in P2-02** (it moves every child row between companies; a later decision). (Recommended.)
- B) Owners of both companies agree to a transfer.

**Q18 — Scope and size.** Co-productions need a new cross-tenant read path and possibly a setter
(premises 2, 4), on top of the access rule, the pickers, filters, notifications and the UI.
- A) **One chunk, built in two halves: members and externals first (S1–S4), co-productions second,
  each half green and walked.** (Recommended: STANDARDS §5.4 gives one number per chunk, no suffixes.)
- B) Members and externals in P2-02; co-productions as a new chunk number after P2-06.

## Open items I am tracking but not asking about

- The old platform's role/relation mismatch rows and projects with no rows (I5): listed in
  `MIGRATION-PLAN.md` when P2-02's docs land, decided at phase 8.
- The prototype's leaks outside access (Team counts and titles across companies, the person modal,
  a buyer's pitches, Sícala's context): this build already scopes these (P1 member list, P2-01
  tools); pitches and buyers are P2-04's (premise 8 notes the old platform's buyer list).
- Sícala's access write actions (I14): P2-06.
- Share links and showcases with co-produced projects (the `_coLine` on public pages, 2472): P2-04.
- `Projects::titles` and option usage counts read every project of the company (I6): fine while
  only owners and admins reach them; any new reader must go through `ProjectAccess`.
- The e2e suite needs a second, non-owner person in a company for member and external journeys.
- A company picker for partners (I12) does not exist; its shape depends on Q6.

---

## Rulings (Pedram, 2026-11-15)

| Q | Ruling |
|---|---|
| Q1 | A — owners and admins see every project; members and externals only the projects they are on |
| Q2 | A — the creator is put on the project as a member |
| Q3 | A — owners and admins only add and remove people |
| Q4 | A — externals never see internal notes, budget tier, origin, internal comments or emails |
| Q5 | A — externals are read-only |
| Q6 | B — the partner's owners accept first; **the partner is found by a company code** (kickoff D7), not by name |
| Q7 | A — read-only by default; the owner may grant edit (Pedram: partners can edit when the owner grants it) |
| Q8 | A — the partner's owners and admins, and members they put on the project |
| Q9 | A — on the partner's board and list, with the owner company's name and a co-production mark |
| Q10 | A — "Coprod" means a partner company |
| Q11 | A — in-app and email by preference, behind `mail.outbound` |
| Q12 | A — owned by the owner company, `partner_company_id`, no owner row |
| Q13 | **B** — the partner's people on a shared project live in a partner-owned table (kickoff D9) |
| Q14 | A — rows kept, giving nothing while the membership is inactive |
| Q15 | Partners **with edit** see and post comments; **read-only partners see none** |
| Q16 | A — the people filter for everyone who sees the board, AND |
| Q17 | A — changing the owner company is not in P2-02 |
| Q18 | A — one chunk in two halves; **half 1 reviewed and pushed before half 2 starts** |
| Q19 | Added by Claude: what a partner sees (kickoff D11) |
