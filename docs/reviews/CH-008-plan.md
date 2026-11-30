# CH-008 — Groups (inventory and plan; no code)

Status: Plan, waiting for clearance · Branch `chunk/ch-008-groups` from `main` = `060d856` (CH-007);
to be rebased onto `main` once CH-007's ruling B lands (`038e65d`, staging commands only) · Mode A (a change to the one access rule, `ProjectAccess`; new company-owned tables; a
tenancy change) · Rulings so far: G1–G4 (Pedram, 2026-11-30).

PROD-DATA RISK: NONE for the plan. When built: three new tables (structure only), no existing row
written; access widens only through rows owners and admins create.

## What we are building and why

A company's owners and admins make **groups** (for example Mexico, Spain, Service) and put their
people in one or several. A group can be **added to a project**: everyone in the group, now and
later, then sees that project exactly as if they had been added to it one by one. Leaving the group
ends that access, unless the person is also on the project themself. The board and the list can be
filtered by group. Today a project is opened to people one at a time; a team of twelve in Mexico
means twelve adds on every project, and twelve removals when someone moves on.

### PROTOTYPE COVERAGE

| Feature | Prototype (vJul23) | Notes |
|---|---|---|
| Groups on the Team page (create, rename, remove; members) | **Not in the prototype.** Its Team page (L1716–L1733) has only "Internal team" and "External collaborators"; every "group" in the file is a distribution group (L2834, L3769, L3823, L3852) or crew departments | Needed: G1 |
| A group added to a project (People tab) | **Not in the prototype** (people are added one by one, L1632) | Needed: G3 |
| Filter the board and list by group | **Not in the prototype** (its board has no people filter) | Needed: G4; beside our People filter (P2-02) |

## Inventory (read-only, at `a0ab4a4`)

Checked again at `060d856`: none of the files cited below changed since `a0ab4a4`, so every
`path:line` holds. Ruling B (`038e65d`) touches only `staging:smoke-auth` and `staging:seed`.

1. **The one rule.** `ProjectAccess` (`api/app/Domain/Slate/Services/ProjectAccess.php`): owners and
   admins see every project (`manages()`, :210); members and externals see the projects with a
   `project_members` row for them: `visible()` :55–75 (a `whereExists` on `project_members` by
   `company_id`, `project_id`, `user_id`) and `sees()` :81–97 (the same as `exists()`, :96).
   `audience()` :110 reads the role only (internal for owner/admin/member, external otherwise; a
   partner grant first). So a group changes **who is on a project**, never the audience.
2. **Places that read `project_members` themselves** (they must learn about groups too):
   - `PartnerAccess::whereOnProject()` :130–142: the board's and list's **People filter**
     (`ProjectQuery.php:90–91`).
   - `PartnerAccess::people()` :264–292, behind `ProjectPeople::of()/forProjects()` (:43, :69): the
     **people on a project** (cards' stacks, the People tab, Sícala's `get_project` :134), and
     `ProjectPeople::onVisibleProjects()` :26 (the People filter's choices).
   - `GreenlightProjects::peopleIds()` :98–100: the **Greenlight recipients**
     (`Greenlight/Services/Recipients.php:63–65`: `decided`, `needs_development`).
   - Writes: `ManageProjectPeople` :38 (add, notifies `added_to_project`) and :57 (remove);
     `CreateProject` :29 (the creator); Sícala's `add_project_people` (:87) and
     `remove_project_person` (:76) existence checks.
   - Through `ProjectAccess`, so covered by the one change: every `ProjectPolicy` check (`sees`),
     `ProjectQuery` (the board and list), `Sales` :52, `Showcases` :74/:119, `CurrentProject` :21,
     `ProjectDocuments` :37/:74/:92, Greenlight insiders (`GreenlightProjects::insider()` :65,
     `insiderIds()` :81 → `GreenlightAccess` :45, the Greenlight list, `list_greenlights`), Sícala's
     `SlateTools::project` and `search_projects`.
   - Documents' audiences (`seesDocuments` :184, `documentCollections` :195) read the audience only:
     unchanged. Slate sends no notification on comments, moves or documents; the only fan-out to
     "the people on the project" is Greenlight's.
3. **`project_members`** (`2026_11_15_200001_create_project_members_table.php`): `id`, `company_id`,
   `project_id`, `user_id`, `added_by`, timestamps; unique (`project_id`, `user_id`); composite FK to
   `projects(company_id, id)`; **no FK to `company_user`** (a row stays when someone leaves the company
   and gives nothing: the role check comes first). `ProjectMember` uses `BelongsToCompany`.
4. **Nothing designed yet:** `03-DATA-MODEL.md` has no groups or teams table (its "group" columns are
   distribution groups and conversation kinds); `PHASES.md` does not mention groups.
5. **Screens:** the People tab (`ProjectPeople.vue`: owners and admins add by `membershipId`,
   `managePeople` = `manages() && sees()`, `ProjectPolicy.php:151–153`); the Team page
   (`MembersPage.vue`: members table :266–378, Invitations :380–442).

**Premise check:** G2 says externals are never in a group; today externals are added to projects one
by one and that stays. Owners and admins see every project already, so a group changes what
**members** see; owners and admins in a group gain nothing in access, but are listed (and notified,
see P3) as on the project.

## The design

### Tables (new; structure only)

- **`groups`** (scope C, `BelongsToCompany`): `id` uuid v7, `company_id` FK, `name` varchar(80),
  `created_by` FK users (null on delete), timestamps, `deleted_at` (P1). Unique (`company_id`,
  lower(`name`)) among live rows.
- **`group_members`** (scope C): `id`, `company_id`, `group_id`, `user_id`, `added_by`, timestamps.
  Unique (`group_id`, `user_id`); composite FK (`company_id`, `group_id`) → `groups(company_id, id)`;
  **FK (`company_id`, `user_id`) → `company_user`** with cascade on delete (leaving the company
  leaves its groups); a check in the action that the membership's role is owner, admin or member (G2;
  an owner turning a member into an external removes them from every group, in the same transaction
  as the role change: `ChangeMemberRole`).
- **`project_groups`** (scope C): `id`, `company_id`, `project_id`, `group_id`, `added_by`,
  timestamps. Unique (`project_id`, `group_id`); composite FKs to `projects` and `groups`.
- No column on `project_members`; no existing row written. A partner company's people never join a
  group (another company's membership cannot satisfy the FK).

### The one access change (`ProjectAccess`)

"On the project" becomes: a `project_members` row for the person **or** a `project_groups` row for
the project whose group has a `group_members` row for the person — both in the project's company.
One helper, `ProjectAccess::onProjectSql()` (a `whereExists` union of the two), used by
`visible()` and `sees()`; and a service `ProjectPeople::onProject(project)` that returns everyone
on it (direct ∪ through groups, each marked `via`), used by every place in inventory item 2:
`PartnerAccess::people()` and `whereOnProject()`, `GreenlightProjects::peopleIds()`. The partner
paths (`partner_project_members`) are unchanged: a group never reaches across companies.

### Tenancy (rows written in `docs/security/tenancy.md` before any code)

| Table | Scope | Row |
|---|---|---|
| `groups` | C, `BelongsToCompany` | Company-owned; read and written in the company only |
| `group_members` | C | The FK to `company_user` keeps a member in their own company; G2 checked in the action |
| `project_groups` | C | Both sides in the same company (composite FKs) |

No new cross-tenant read: X5b (a partner reads the owner's `project_members` user ids for a shared
project) gains the owner's group members of that project, through the same files and test
(`PartnerAccessTest`), as **X5b amended**, not a new entry.

### Screens

- **Team page:** a "Groups" section for owners and admins (between the members table and
  Invitations): each group with its members as chips; New group, Rename, Remove; add and remove
  people (owners, admins and members only; externals not offered). Members see the groups they are
  in on their own row (P5).
- **A project's People tab:** "Add a group" beside "Add a person" (owners and admins: `managePeople`);
  the group shown as one row with its count, opening to its people; each person who is on the project
  through a group is marked "via Mexico" in the list; removing the group removes only the group.
- **Board and list:** a "Group" filter in More filters (owners and admins see every group; members
  the groups they are in, P6), `filter[group]=<id>`: projects the group is on.

### API

`GET/POST /groups`, `PATCH/DELETE /groups/{group}`, `POST/DELETE /groups/{group}/members/{user}`
(owners and admins; `GroupPolicy`); `GET/POST /projects/{p}/groups`, `DELETE
/projects/{p}/groups/{group}` (`managePeople`); `filter[group]` on `GET /projects`. Activity:
`group.created|renamed|removed`, `group.member_added|member_removed`,
`project.group_added|group_removed`.

## Sub-steps (each green on its own)

1. tenancy.md rows; migrations (structure only); models; `GroupPolicy`.
2. Groups API and the Team section (G1, G2).
3. `ProjectAccess` and the `ProjectPeople::onProject` service; every place in item 2 switched (G3).
4. The People tab's groups; notifications (P3).
5. The filter (G4).
6. Sícala's reads checked through `ProjectAccess` (P2 = A: no group tools), docs (03-DATA-MODEL, PHASES, DESIGN-SYSTEM §11/§12, 05-SECURITY), e2e.

## Tests and break-reverts (by name)

- `GroupsTest`: owners and admins create, rename, remove; a member and an external are refused; a
  name repeats → 422; an external or another company's person cannot be added (G2); a role change to
  external removes them from every group.
- `GroupAccessTest` (the heart): a member in a group added to a project sees it on the board, the
  list, its page, its documents, Sales, Greenlight (insider), Sícala `get_project` and
  `search_projects`; leaving the group → 404 everywhere; also on the project themself → still sees
  it; the group removed from the project → gone; an owner unaffected; another company's group never
  reaches.
- `GroupPeopleTest`: the people on a project list everyone once, marked `via`; the People filter
  finds a project by a person who is on it through a group; Greenlight recipients include the group.
- `GroupFilterTest`: `filter[group]` and who may use which group.
- `GroupTenancyTest`: the composite FKs refuse a cross-company row (database-level).
- web: `GroupsSection.spec.ts`, `ProjectPeople` groups spec; e2e `groups.spec.ts` (desktop EN,
  phone ES).
- **Break-reverts:** BR1 `visible()` without the group branch → `GroupAccessTest` fails; BR2 `sees()`
  without it (the page 404s while the board lists it) → `GroupAccessTest`; BR3 the G2 check removed
  → `GroupsTest`; BR4 the group's member check reads `group_members` without the company →
  `GroupTenancyTest`; BR5 `peopleIds()` not switched → `GroupPeopleTest` (Greenlight recipients).

## New translation keys (EN / ES)

`groups.{title,new,rename,remove,removeConfirm,empty,members,add,addPerson,removePerson,name,
nameTaken,count,via}`, `slate.people.addGroup`, `slate.filter.group`, the activity events'
sentences, notification texts (P3).

## Plan questions (with my recommendation)

- **P1 — Removing a group that is on projects.** A) The group goes, so do its project links; people
  keep only what they have themselves; a confirm says "on N projects, M people lose access" ✔
  B) Refused while it is on any project. C) Its people are added to those projects one by one first.
  *Recommend A:* it is what "remove" means, and the confirm makes the cost visible; C would quietly
  create access nobody chose.
- **P2 — Sícala and groups.** A) Later: Sícala's reads see the new access at once (they go through
  `ProjectAccess`), but no group tools now ✔ B) Now: `list_groups`, `add_group_to_project` (a write,
  confirmed). *Recommend A:* the access is the risky part; tools are a small follow-up once groups
  are walked.
- **P3 — Notifications.** A) Adding a group to a project tells each of its people "added to
  project" (as one by one), once; joining a group already on projects tells the person once with the
  count; leaving or removal tells nobody ✔ B) Nobody is told for groups. C) Removal from a group is
  told too. *Recommend A* (the person's view should not change silently when gaining access; losing
  it follows the existing rule: removal from a project tells nobody today).
- **P4 — Owners and admins in a group.** A) Allowed and listed (they see everything anyway; it
  matters for the filter and Greenlight recipients) ✔ B) Members only.
- **P5 — Who sees groups.** A) Owners and admins see all; a member sees the groups they are in (on
  their Team row and in the filter) ✔ B) Everyone sees all groups.
- **P6 — The filter for members.** A) Their own groups only ✔ B) None (owners and admins only).
- **P7 — A person both on the project and in its group.** A) Listed once, as on the project, with
  "also via Mexico" ✔ B) Listed twice.
- **P8 — Partners and shared projects.** A) A group is the company's own: it can be added only to
  the company's own projects, never to one shared with it ✔ B) Also to a shared project (its people
  would reach another company's project: a new cross-tenant path).

## Deploy-log entry (draft)

`CH-008 · main <sha> · migrations: create_groups, create_group_members, create_project_groups
(structure only) · deploy-staging run <id> · PENDING walk`.
