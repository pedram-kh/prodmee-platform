# CH-008 — Groups (review)

**Walk: done (Pedram, 2026-12-06; ruling S1).** CH-008's steps. Pedram walked staging, steps 1–47 of the merged list in `CH-010-review.md`; the fixes he asked for are CH-011 (`CH-011-review.md`). The Staging phase is closed.

Status: Built · Branch `chunk/ch-008-groups` on `main` = `4b97d59` · Plan `CH-008-plan.md` cleared
2026-11-30 (G1–G4; P1–P8 all = A; conditions C1–C4 by Claude) · built in one run with CH-009
(separate commits, one board, one deploy) · Pedram looks on staging.

PROD-DATA RISK: NONE. Three new tables (structure only); no existing row written; access widens only
through rows owners and admins create.

## What we built and why

A company's owners and admins make **groups** of their people (Mexico, Spain, Service) and add a
group to a project: everyone in it, now and later, sees that project as if added one by one;
leaving the group ends that unless they are on it themself. The board and list filter by group.

### PROTOTYPE COVERAGE (as built)

| Feature | Prototype (vJul23) | As built |
|---|---|---|
| Groups on the Team page | **Not in the prototype** (L1716–L1733: Internal team, External collaborators only) | A "Groups" section between the members and the invitations (owners and admins); chips on member rows |
| A group on a project | **Not in the prototype** (people one by one, L1632) | The People tab: "Add a group", the Groups block, "via Mexico" on the people it brings |
| Filter by group | **Not in the prototype** | "Group" under More filters (board and list) |

## What shipped (`b6e36b1`)

- **The one definition, `OnProject` (C4).** A person is on a project when they have a direct row, or
  a **live** group of the project's company is on it, they are in it, and their membership of that
  company is **active** with role owner, admin or member, all read in one query. `ProjectAccess`
  (`visible`, `sees`), `PartnerAccess` (the people filter, the people on projects, a shared
  project's owner people: X5b amended) and Greenlight's recipients use it. `OnProjectArchTest`
  fails if any other file reads `project_members` or `project_groups` (a named list of the writes,
  each with its reason).
- **C1:** a removed group is soft-deleted; its rows stay and give nothing; it is never listed.
- **C2:** a disabled membership, or one turned external, gets nothing through a group from that
  moment: the helper reads the membership; a role change to external also leaves every group in
  the role change's transaction (`ChangeMemberRole` → `ManageGroups::leaveAllGroups`).
- **C3:** indexes led by `company_id`: `group_members (company_id, user_id, group_id)`,
  `project_groups (company_id, project_id, group_id)` and `(company_id, group_id, project_id)`,
  `groups (company_id, lower(name)) where deleted_at is null`; the plans below.
- **Tables:** `groups`, `group_members` (key to `company_user`, cascade), `project_groups`
  (composite keys to `projects` and `groups`); the database refuses a cross-company row.
- **API:** `GET/POST /company/groups`, `PATCH/DELETE /company/groups/{g}`,
  `POST/DELETE /company/groups/{g}/members[/{user}]` (owners and admins; a member reads their own
  groups, an external 403); `GET/POST /projects/{p}/groups`, `DELETE /projects/{p}/groups/{g}`
  (`managePeople`; a shared project 403, P8); `filter[group]` (a member: their own groups only,
  else 422); the people carry `direct` and `via`.
- **Notifications (P3):** a group added to a project tells each person it brings who was not on it,
  once (`added_to_project`); joining a group already on projects tells the person once with the
  count (`added_to_group`; notification data gains a `count` kind); leaving tells nobody.
- **Activity:** `group.created|renamed|removed|member_added|member_removed`,
  `project.group_added|group_removed`; the group named in the company log.
- **Web:** `GroupsSection.vue` on the Team page; group chips on member rows (owners and admins:
  everyone's; a member: their own row); the People tab's "via" lines, the Groups block and "Add a
  group"; the Group filter; i18n EN/ES.

## Deviations and findings

- The routes are `/company/groups…` (next to `/company/members`), not `/groups` as the plan wrote.
- **BR4** as planned (the group branch without the company match) cannot fail: the database keys
  already tie group, project and membership to one company. BR4 breaks the C2 role read instead.
- **C3 at small size:** with 300 groups Postgres hashes the whole `groups` table (300 rows) rather
  than probe its index: cheaper there, and not a missing index. At 3,000 groups it probes
  `groups_pkey`; `group_members` and `project_groups` use the company-led indexes at both sizes. The
  test runs at 3,000 groups and fails on any sequential scan of the three tables. Both plans below.
- The e2e first used the run's shared member, whose "added to project" notification then broke
  `slate-people` (which counts it): the groups e2e now makes its own member.
- Tests changed by the feature (not to make code pass): the people response's two new fields
  (`ProjectPeopleTest`), the company route count +6 (`OpenApiTest`), spec fixtures and the Team
  page's mock of the new groups call.

## C3: the board's query for a member in five groups

At 3,000 groups (the test as committed; it passes):

```
-- the board's query for a member in five groups (150 projects)
select "projects"."id" from "projects" where (exists (select * from "project_members" where "project_members"."company_id" = "projects"."company_id" and "project_members"."project_id" = "projects"."id" and "project_members"."user_id" = '01a22d71-8622-70d2-b405-63fcd16050a0') or exists (select * from "group_members" as "gm" inner join "project_groups" as "pg" on "pg"."company_id" = "gm"."company_id …

Seq Scan on projects  (cost=0.00..214228.36 rows=2250 width=16) (actual rows=150 loops=1)
  Filter: ((deleted_at IS NULL) AND (company_id = '01a22d71-861c-7205-8412-47b1dd37db66'::uuid) AND ((SubPlan 1) OR (hashed SubPlan 4)))
  Rows Removed by Filter: 2850
  SubPlan 1
    ->  Seq Scan on project_members  (cost=0.00..0.00 rows=1 width=0) (actual rows=0 loops=3000)
          Filter: ((company_id = projects.company_id) AND (project_id = projects.id) AND (user_id = '01a22d71-8622-70d2-b405-63fcd16050a0'::uuid))
  SubPlan 4
    ->  Nested Loop  (cost=1.25..85.67 rows=150 width=32) (actual rows=150 loops=1)
          Join Filter: ((gm.company_id = pg.company_id) AND (gm.group_id = pg.group_id))
          ->  Nested Loop  (cost=0.84..65.28 rows=5 width=80) (actual rows=5 loops=1)
                ->  Nested Loop  (cost=0.56..23.73 rows=5 width=48) (actual rows=5 loops=1)
                      ->  Index Scan using company_user_user_id_index on company_user cu  (cost=0.28..8.30 rows=1 width=32) (actual rows=1 loops=1)
                            Index Cond: (user_id = '01a22d71-8622-70d2-b405-63fcd16050a0'::uuid)
                            Filter: (((status)::text = 'active'::text) AND ((role)::text = ANY ('{owner,admin,member}'::text[])))
                      ->  Index Only Scan using group_members_company_id_user_id_group_id_index on group_members gm  (cost=0.28..15.38 rows=5 width=48) (actual rows=5 loops=1)
                            Index Cond: ((company_id = cu.company_id) AND (user_id = '01a22d71-8622-70d2-b405-63fcd16050a0'::uuid))
                            Heap Fetches: 5
                ->  Index Scan using groups_pkey on groups g  (cost=0.28..8.30 rows=1 width=32) (actual rows=1 loops=5)
                      Index Cond: (id = gm.group_id)
                      Filter: ((deleted_at IS NULL) AND (gm.company_id = company_id))
          ->  Index Only Scan using project_groups_company_id_group_id_project_id_index on project_groups pg  (cost=0.42..3.63 rows=30 width=48) (actual rows=30 loops=5)
                Index Cond: ((company_id = g.company_id) AND (group_id = g.id))
                Heap Fetches: 150
JIT:
  Functions: 40
  Options: Inlining false, Optimization false, Expressions true, Deforming true
```

At 300 groups (the first run; the test failed on the `groups` scan, kept here as the finding):

```
-- the board's query for a member in five groups (150 projects)
select "projects"."id" from "projects" where (exists (select * from "project_members" where "project_members"."company_id" = "projects"."company_id" and "project_members"."project_id" = "projects"."id" and "project_members"."user_id" = '01a22d70-ffaa-7334-862d-e7bc9e6a870a') or exists (select * from "group_members" as "gm" inner join "project_groups" as "pg" on "pg"."company_id" = "gm"."company_id …

Seq Scan on projects  (cost=0.00..97318.37 rows=2250 width=16) (actual rows=150 loops=1)
  Filter: ((deleted_at IS NULL) AND (company_id = '01a22d70-ffa4-734c-948a-7de273098139'::uuid) AND ((SubPlan 1) OR (hashed SubPlan 4)))
  Rows Removed by Filter: 2850
  SubPlan 1
    ->  Seq Scan on project_members  (cost=0.00..0.00 rows=1 width=0) (actual rows=0 loops=3000)
          Filter: ((company_id = projects.company_id) AND (project_id = projects.id) AND (user_id = '01a22d70-ffaa-7334-862d-e7bc9e6a870a'::uuid))
  SubPlan 4
    ->  Nested Loop  (cost=12.34..55.06 rows=150 width=32) (actual rows=150 loops=1)
          Join Filter: ((gm.company_id = pg.company_id) AND (gm.group_id = pg.group_id))
          ->  Hash Join  (cost=12.05..35.25 rows=5 width=80) (actual rows=5 loops=1)
                Hash Cond: ((gm.company_id = g.company_id) AND (gm.group_id = g.id))
                ->  Nested Loop  (cost=0.56..23.73 rows=5 width=48) (actual rows=5 loops=1)
                      ->  Index Scan using company_user_user_id_index on company_user cu  (cost=0.28..8.30 rows=1 width=32) (actual rows=1 loops=1)
                            Index Cond: (user_id = '01a22d70-ffaa-7334-862d-e7bc9e6a870a'::uuid)
                            Filter: (((status)::text = 'active'::text) AND ((role)::text = ANY ('{owner,admin,member}'::text[])))
                      ->  Index Only Scan using group_members_company_id_user_id_group_id_index on group_members gm  (cost=0.28..15.38 rows=5 width=48) (actual rows=5 loops=1)
                            Index Cond: ((company_id = cu.company_id) AND (user_id = '01a22d70-ffaa-7334-862d-e7bc9e6a870a'::uuid))
                            Heap Fetches: 5
                ->  Hash  (cost=7.00..7.00 rows=300 width=32) (actual rows=300 loops=1)
                      Buckets: 1024  Batches: 1  Memory Usage: 27kB
                      ->  Seq Scan on groups g  (cost=0.00..7.00 rows=300 width=32) (actual rows=300 loops=1)
                            Filter: (deleted_at IS NULL)
          ->  Index Only Scan using project_groups_company_id_group_id_project_id_index on project_groups pg  (cost=0.29..3.51 rows=30 width=48) (actual rows=30 loops=5)
                Index Cond: ((company_id = g.company_id) AND (group_id = g.id))
                Heap Fetches: 150
```

`Seq Scan on projects` and `on project_members` are the existing tables at this size (one company's
3,000 projects, an empty `project_members`), not the new ones.

## Tests and break-reverts

New: `GroupsTest` (8), `GroupAccessTest` (8: every way in agrees, C1, C2 ×3, foreign group),
`GroupPeopleTest` (3), `GroupFilterTest` (2), `GroupTenancyTest` (4, indexes included),
`GroupQueryPlanTest` (1), `OnProjectArchTest` (3); web `GroupsSection.spec.ts` (3), `groups.spec.ts`
(4); e2e `groups-types.spec.ts` (groups test, desktop EN and phone ES). Break-reverts BR1–BR6, all
caught: `CH-008-009-break-reverts.md`.

## Gate board, CI, deploy

In `CH-009-review.md` (one board, one deploy for both).
