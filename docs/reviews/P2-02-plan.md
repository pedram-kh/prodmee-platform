# P2-02 plan — project access and co-productions

Status: **Half 1 cleared with conditions** (C6, C7); half 2 cleared in outline only (addendum after half 1 is pushed: C1, C2, C5) · 2026-11-15 · Author:
Claude Code · Branch `chunk/p2-02-access` · Inventory and rulings Q1–Q19: `P2-02-inventory.md`

PROD-DATA RISK: NONE — no environment exists; new empty tables only; no existing row written; no
existing table altered (the company code lives in a new table, P5).

## What we are building and why

### Prototype coverage

| Feature or screen | Coverage | Detail |
|---|---|---|
| Members see only the projects they are on; owners and admins see all | In the prototype | `visibleProjects` 1479–1486 (members filtered by `p.members`, admins see the company's). The old platform does the same (`Project.php:18-29`) |
| The creator is on the project | In the prototype | `createProject` 1823–1826 (`members:[creator]`) |
| People on a project: add and remove (owners and admins) | Partly | **Matches** the edit form's "Project access" (2598–2607). **Differs (D4):** only owners and admins manage it (the prototype lets any member, 1747, 1764–1794); the picker offers only the company's active members and externals (the prototype offers every company's people, 1773–1788); `member` or `external` follows the person's membership |
| People on the card (avatars) and on the project page | In the prototype | `cardHTML` 1694–1713 (four avatars and "+N"; externals grey); the one-pager's people |
| External collaborators: see only their projects, read-only | Partly | **Matches** the board's "Your projects" (1588–1597) and no edit or drag (1698, 2170). **Differs (D5):** the server hides internal notes, budget tier, origin, comments and emails (the prototype shows externals the budget tier on cards, the budget tracker and "Internal comments", and lets them post, 1694–1713, 2514–2527, 2722) |
| Co-producing companies on a project | Partly | **Matches** "Ticked companies see this project in their own slate too. The owner above keeps control of it." (2569). **Differs (D7, D8):** a partner is invited by its **company code**, its owners accept first, the owner grants read or edit; the prototype ticks any company with no consent and lets the partner change everything (1483–1485, 1761) |
| A partner's own people on the shared project | Partly | **Matches** the prototype's rule that a partner's members see a project only if listed (1485). **Differs (D9):** the partner's owners and admins manage their own people, in a table the partner owns |
| Shared project on the partner's board and list | In the prototype | `inCompany` 1476–1477; the owner's name (`card-co`, 1708, shown here always on a shared project) |
| Owner × partners on the one-pager | In the prototype | `_coLine` 2472 |
| "Coprod" badge and filter | Partly | **Differs (D12):** one meaning, a partner company. The prototype's filter means externals (2352–2354), its badge partners or externals (1708) |
| People filter for everyone, AND | Partly | **Matches** `peopleFilterHTML` (2404–2443: AND). **Differs (D12):** everyone who sees the board, not admins only (2397); people offered are those on the visible projects (the old platform, `PeopleFilter.vue:15-29`) |
| Company code in Settings | Not in the prototype | D7: a partner is found by a code its owners give out, so nobody can search or probe which companies exist |
| Partner invitations: accept, decline, remove, leave | Not in the prototype | D7: nothing is shared before the partner's owners accept |
| Notification and email when added or invited | Not in the prototype | D13: neither source tells anyone (inventory premise 10) |
| Activity rows for access and partner writes | Not in the prototype | D8: every partner write recorded in the owner company's log with the person and their company |
| The cross-company read and write path (X5) | Not in the prototype | D15: the prototype has one in-browser store; here a listed, tested door |

- **What it does:**
  - **Half 1 (members and externals):** owners and admins put people on a project from the
    company's members and externals, and take them off. Members then see only the projects they
    are on; externals see only theirs, read-only, without internal notes, budget, origin or
    comments. Cards show the people; everyone can filter the board by people. A person added gets a
    notification (and an email, by preference, while outbound mail is on).
  - **Half 2 (co-productions):** a company gives its code to a partner. The owner company's owners
    or admins invite that partner onto a project with read or edit access; the partner's owners
    accept or decline. Once accepted, the project appears on the partner's board with the owner's
    name; its owners and admins see it and choose which of their own members do too. With edit, the
    partner changes the project's fields, checklist, links and stage (P11) and takes part in its
    comments; read-only partners see no comments. Either side can end it.
- **How it works:**
  - One rule (`ProjectAccess`) still decides which projects a person sees, for routes, Sícala's
    tools and the context alike; the policy now asks it about the project, not only the role.
  - Responses are filtered on the server by audience (internal, external, partner read, partner
    edit), so the browser never receives a field it should not show.
  - Half 2 adds one cross-company door (tenancy row X5): a partner's request finds its grant, then
    reads the owner's project and children through listed files, and writes through a narrow setter
    used only by the partner's own actions, which keeps the partner's role and records its company.
- **Why this way:**
  - **The membership decides `member` or `external`**, not a stored relation: the old platform
    stored both and drifted, hiding projects from people silently (inventory I5).
  - **A company code, not a name search:** a search would let anyone list the companies on Prodmee.
  - **A partner-owned table for the partner's people:** the partner never writes into the owner's
    company, and ending the partnership ends those rows' access at once.
  - **Two halves:** the cross-company path is new territory for the tenancy contract; it is
    reviewed alone, on closed code (D1).
- **What it does not do yet:** changing the owner company; share links and showcases of shared
  projects (P2-04); partners' documents, buyers and depth (their chunks, through this door); Sícala
  write tools (P2-06); a partner's people on comments as "internal" to the partner (comments are one
  thread).
- **Risk:** PROD-DATA RISK: NONE. The real risk is the cross-company door (half 2): every read and
  write through it is listed in tenancy.md and has negative tests, break-reverts, and a third
  company that sees nothing.

---

## Locked decisions (kickoff, copied)

- **D1** Two halves, one chunk, one plan. Half 1: members and externals. Half 2: co-productions.
  Half 1 is built, walked, reviewed and pushed (CI green) before any half 2 code. *Intent: the
  cross-company path is reviewed alone, on closed code.*
- **D2** Visibility: owners and admins see every project of their company; members and externals
  only the projects they are on. `ProjectAccess` stays the one rule; `ProjectPolicy` consults the
  project, not only the role. *Intent: one place decides, for routes, Sícala tools and the context.*
- **D3** The creator is put on the project as a member in the same transaction as the create.
  *Intent: a member never loses the project they just made.*
- **D4** Only owners and admins add and remove people on a project. A person on a project must be an
  active membership of that company; `member` or `external` follows the membership. *Intent: nobody
  adds themselves or removes a colleague; easy to widen later.*
- **D5** Externals are read-only and see the creative one-pager fields, links, the checklist,
  people's names; never internal notes, budget tier, origin, comments, emails. Filtered on the
  server (resources and Sícala tools). *Intent: what is labelled internal is internal.*
- **D6** A disabled or departed membership keeps its project rows; they give nothing while the
  membership is not active. *Intent: the P1 rule; re-enabling restores access without re-adding.*
- **D7** A partner company is invited per project by the owner company's owners or admins, using a
  code from the partner's Company settings. An unknown code and a valid one answer the same way. The
  partner's owners accept or decline; nothing is shared before acceptance. The owner can remove a
  partner; a partner can leave. *Intent: nothing crosses companies without both sides agreeing, and
  nobody can probe which companies exist.*
- **D8** A partner is read-only by default; the owner company's owners or admins may grant "edit":
  fields, checklist, links, comments. Never people and access of the owner company, partners,
  archive, restore, owner company. Stage: plan question P11. Every partner write goes through one
  listed cross-tenant path and is recorded in the owner company's activity log with the person and
  their company. *Intent: the owner keeps control; one narrow, audited door.*
- **D9** At the partner: its owners and admins see a shared project; its members only if its owners
  or admins put them on it. Those rows live in a partner-owned table tied to the partnership row.
  *Intent: the partner manages its own people without writing into the owner's company.*
- **D10** A shared project appears on the partner's board and list with the owner company's name and
  a co-production mark.
- **D11** A partner sees creative fields, links, the checklist, budget tier, people's names; never
  internal notes, emails. Comments only with edit (reads and posts); a read-only partner sees none.
  *Intent: internal notes stay with the owner; a thread is shared only with those who can answer.*
- **D12** "Coprod" (badge and filter) means a partner company is on the project. Externals show as
  avatars. The people filter is for everyone who sees the board, AND (TD-053 closes).
- **D13** A person added to a project, and a partner's owners when invited, get an in-app
  notification and an email by preference, sent only while `mail.outbound` is on.
- **D14** Schema, additive, structure only: `project_members`; `project_companies` owned by the owner
  company (`company_id` owner, `partner_company_id`, `access` read|edit, `status`
  invited|active|declined|removed; no owner row); the partner-owned people table (D9). Composite
  keys to the project as for comments and links. 03-DATA-MODEL.md updated.
- **D15** Tenancy: X5 built as listed files with tests and tenancy.md rows. The partner's role is
  kept on the request; no general "run as another company" setter. TenancyArchTest lists every new
  file.
- **D16** Sícala's `search_projects`, `get_project` and `currentProject` follow D2, D5 and D11
  exactly. Access write tools are P2-06.
- **D17** Out of scope: changing the owner company; the "All companies" switcher; share links and
  showcases for co-productions (P2-04); partner access to documents, buyers and depth.
- **D18** Tests: "eligible in every way but one" for each rule; a third company sees nothing; a
  partner sees nothing before acceptance and after removal; a read-only partner cannot write; an
  external cannot write; break-reverts for each. e2e gains a non-owner person and a second company,
  desktop and phone, EN and ES. The existing tests that change are listed (below).
- **D19** Docs in the docs commit: pii-map.md, tenancy.md, 03-DATA-MODEL.md, MIGRATION-PLAN.md, tech
  debt rows.

---

## Design — half 1: members and externals

### Data

**`project_members`** (C): `id`, `company_id`, `project_id`, `user_id`, `added_by?` → users (null on
delete), `created_at`, `updated_at`.
- (`company_id`, `project_id`) → `projects(company_id, id)` restrict (as comments and links).
- `user_id` → `users` (restrict). **Not** a composite key to `company_user` (C6, below): the add
  action checks that the person has an **active** membership of the company (D4), and the visibility
  rule only ever runs for an active membership, because the company door refuses everyone else (D6).
- Unique (`project_id`, `user_id`); index (`company_id`, `user_id`, `project_id`) for "my projects".
- **No `relation` column** (P1): `member` or `external` is the membership's role, read when needed.
- **C6 — when a `company_user` row is deleted.** Memberships **are** hard-deleted: leaving a company
  deletes the row (`api/app/Domain/Tenancy/Actions/LeaveCompany.php:45`; `Membership` has no soft
  delete, `api/app/Domain/Tenancy/Models/Membership.php:24`). A composite key from `project_members`
  to `company_user` would therefore make leaving fail (restrict) for anyone on a project, or delete
  their rows (cascade), which D6 forbids. So: no key to `company_user`; the person's
  `project_members` rows **stay** when they leave and give nothing (they cannot enter the company).
  If they join the company again, the rows give access again (D6's intent). Disabling a membership
  keeps both the membership and the rows (`SetCurrentCompany.php:59-60` refuses the person). Tests:
  `a person who leaves keeps their project rows, which give nothing; rejoining restores access`;
  `a disabled membership's rows give nothing; re-enabled, they give access again`. A person from
  another company still cannot be added: the action requires an active membership of this company
  (API 422), tested "same person, other company".
- Removing a person deletes the row (P2) and records `project.person_removed`.

### The rule

`ProjectAccess` (the one place):
- `visible($query)`: owner or admin → every project; member or external → `where exists
  (project_members where company_id = current and project_id = projects.id and user_id = me)`.
- `audience($project)`: `internal` (owner, admin, member on it) or `external` (external on it); half
  2 adds `partner_read` and `partner_edit`.
- `ProjectPolicy` asks it about the project: `view` (visible), `update` (internal audience and not an
  external; owners, admins, members on it), `managePeople` (owner, admin), `archive`/`restore`
  (owner, admin), `deleteComment` (author on it, or owner, admin), `comment` (internal).
- `{project}` binding, the board and list, `get_project`, `search_projects`, `CurrentProject` already
  go through it (inventory I6); nothing else reads projects for members.

### Field filtering (D5)

- `ProjectResource` (card, list) and `ProjectDetailResource` (page) gain `audience`; for `external`
  they return `null` for `notes`, `budgetTier`, `origin`, and `commentCount` 0; `can` says what the
  person may do (`update`, `archive`, `restore`, `managePeople`, `comment`).
- `GET /projects/{id}/comments` answers 404 to an external (comments are not theirs to know about).
- People lists return id, name, photo and whether the person is external; **never emails** (D5).
- `get_project` and `search_projects` use the same filter (D16).

### People on a project

- `GET /projects/{id}/people`: id, name, photo, `external`; for those who see the project.
- `POST /projects/{id}/people {membershipId}` (owners, admins): an **active** membership of the
  company, not already on it → `422` otherwise; records `project.person_added`; notifies the person
  (`added_to_project`, D13).
- `DELETE /projects/{id}/people/{userId}` (owners, admins); records `project.person_removed`.
- Creating a project adds the creator in the same transaction (D3).
- The picker: the existing member list (owners and admins may list members, `MembersController`),
  filtered on the web to active members not on the project.

### Card, page, filters, notifications

- Card: up to four avatars and "+N" (externals in a distinct tone, as 1694–1713); the list endpoint
  returns `people` (first four and a count) in one extra query per page (P8).
- Project page: a "People" section: names and avatars for everyone who sees the project; Add and
  remove for owners and admins.
- People filter (TD-053, D12): `filter[people][]` (AND: one `exists` per person); the bar offers the
  people on the projects the viewer can see (`GET /projects/people`, P9); for everyone who sees the
  board.
- Notification type `added_to_project` (in-app and email on by default; the person's preferences),
  mail EN and ES, sent from the queue only while `mail.outbound` is on.

### Sícala (half 1)

`get_project` returns `people` (names, `external`) and drops notes, budget, origin and comments for an
external; `search_projects` drops budget for an external; `currentProject` unchanged (D16). The
offline Messages API contract test covers the new shape; the live group re-runs before clearance.

---

## Design — half 2: co-productions

### Data

- **`company_partner_codes`** (C): `company_id` (unique), `code_hmac` (lookup), `code_encrypted`
  (shown to the company's owners and admins), `rotated_by?`, timestamps (P5). No change to
  `companies`.
- **`project_companies`** (C, owned by the owner): `id`, `company_id` (owner), `project_id`,
  `partner_company_id` → companies, `access` (`read`, `edit`), `status` (`invited`, `active`,
  `declined`, `removed`), `ended_by?` (`owner`, `partner`), `invited_by?`, `decided_by?`,
  `decided_at?`, timestamps. (`company_id`, `project_id`) → `projects`; unique (`id`,
  `partner_company_id`) for the partner table's key; a partial unique (`project_id`,
  `partner_company_id`) where `status in (invited, active)`; check `partner_company_id <>
  company_id`.
- **`partner_project_members`** (C, owned by the partner): `id`, `company_id` (partner),
  `partnership_id`, `user_id`, `added_by?`, timestamps. (`partnership_id`, `company_id`) →
  `project_companies(id, partner_company_id)`: **the database refuses a row for a partnership that
  is not this company's**; (`company_id`, `user_id`) → `company_user`; unique (`partnership_id`,
  `user_id`). Gives access only while the partnership is `active` (the read joins it).

### The door (X5) and the setter

- **Reads** (`Slate\Services\PartnerAccess`, listed): with `X-Company` = the partner, find the active
  grant for the project id (`project_companies` where `partner_company_id = current` and `status =
  active`, read without the owner's scope); then the owner's project row, its children and its
  format/genre names, by that project id only. Partner owners and admins see every granted project;
  partner members only those in `partner_project_members` (D9).
- **Writes** (P10): one setter, **S7 `CurrentCompany::asPartner($grant, fn)`**: for the duration of one
  listed partner action it enters the owner company **and keeps** the partner's company id, membership
  and role on `CurrentCompany` (no role is cleared, unlike `runAs`). Only the partner write actions
  call it (field update, checklist, links, comments, stage per P11); `TenancyArchTest` lists them.
- The `{project}` binding: own project via `ProjectAccess::find`; otherwise `PartnerAccess::find`; the
  bound project carries its grant, and every controller and tool gets the audience from it.
- Activity: partner writes record in the **owner's** log, with `actor_id` and `as_company_id` (the
  partner, P13); invitations, acceptances, removals and leaving are recorded in both companies'
  logs.

### Flows

- **Code:** Company settings → "Partner code": owners and admins see it and can rotate it (the old code
  stops working; pending invitations made with it stay).
- **Invite** (owner's owners and admins): `POST /projects/{id}/partners {code, access}` → always `202`
  "If the code is right, the company has been invited" (D7); a valid code creates an `invited` row and
  notifies the partner's owners (`coproduction_invited`); an unknown code creates nothing. The
  owner's "Partners" list shows a pending row as "Invitation pending" without the company's name until
  it is accepted (P6). Rate limit: 10 code attempts per company per hour (P7).
- **Accept / decline** (partner's owners and admins): `GET /company/partner-invitations`; `POST
  …/{id}/accept|decline`. On accept the project appears on the partner's board.
- **Change access, remove** (owner's owners and admins); **leave** (partner's owners and admins). An
  ended partnership gives nothing at once, and its partner rows stop giving access.
- **Partner's people** (partner's owners and admins): `GET/POST/DELETE
  /projects/{id}/partner-people` with their own active members.

### What a partner sees (D11) and the UI

- `audience` `partner_read`: creative fields, links, checklist, budget tier, people's names (both
  companies'); never notes, emails, comments. `partner_edit`: the same, plus comments (read, post,
  delete own) and the edits of D8.
- Card: the owner company's name and the "Coprod" mark on a shared project, on both boards; "Coprod"
  on the owner's card when a partner is active (D12); `filter[coprod]=yes|no`.
- Project page: "Owner × Partner" under the title (prototype 2472); a "Partners" section for the
  owner's owners and admins (invite by code, access, remove); for the partner, "Shared by <owner>"
  with Leave and its people.

---

## Sub-steps (each green on its own)

| # | Half | Sub-step |
|---|---|---|
| S1 | 1 | `project_members`; the creator added on create; `company:add-member` command for seeds (P15) |
| S2 | 1 | `ProjectAccess` narrowed, `audience`, `ProjectPolicy` per project; field filtering in resources and tools; the existing tests updated (below) |
| S3 | 1 | People endpoints, activity, `added_to_project` notification and mail |
| S4 | 1 | People filter API (`filter[people][]`, `GET /projects/people`) |
| S5 | 1 | Web: people section, avatars, the external view, the people filter |
| S6 | 1 | e2e (a member and an external), gate board, break-reverts, review — **walk, review, push** |
| S7 | 2 | `company_partner_codes`, `project_companies`, `partner_project_members`; tenancy.md X5 and S7 rows first |
| S8 | 2 | Codes, invitations, accept, decline, remove, leave; notifications |
| S9 | 2 | `PartnerAccess` reads: binding, board and list union, children, option names |
| S10 | 2 | Setter S7 and partner writes (fields, checklist, links, comments, stage) |
| S11 | 2 | Partner people; Sícala tools for partners |
| S12 | 2 | Web: partner code, partners section, invitations, shared cards |
| S13 | 2 | e2e with a second company, gate board, break-reverts, review — walk, review, push |

---

## Tests

**Existing tests that change (inventory I15):** about 29–31 test functions where a plain member acts
on a project the member did not create: `MoveProjectStageTest` (6), `ProjectWorkTest` (12),
`ProjectsTest` (7), `ProjectAccessTest` (1 plus the "owner, admin and member see…" dataset),
`SlateToolsTest` (3). Each is changed to put the member on the project (a `onProject($user,
$project)` helper), so it keeps testing what it tested; the visibility change gets its own tests.

**Half 1 (each "eligible in every way but one"):**
- `a member sees only the projects they are on; an owner and an admin see all`;
- `an external sees only the projects they are on, read-only (403 on every write)`;
- `an external never receives notes, budget tier, origin, comments or emails (API and tools)`;
- `the creator is on the project they create, in the same transaction`;
- `only owners and admins add and remove people; a member cannot add themselves`;
- `a person on a project must be an active membership of that company` (API 422; raw insert 23503 for
  another company's person);
- `a disabled membership's rows give nothing; re-enabled, they give access again`;
- `same person, other company: their project rows in company A give nothing in company B`;
- `the people filter is AND and offers only people on visible projects`;
- `adding a person notifies them; the email leaves only while mail.outbound is on`;
- Sícala: `search_projects and get_project for a member, an external and an owner`.

**Half 2:**
- `an unknown code answers 422 code_not_recognised and creates nothing; a valid code creates one
  invitation; failed attempts are logged and limited to 10 per company per hour` (D7 amendment a);
- `the partner's owners and admins accept, decline and leave; its members cannot` (D7 amendment b);
- `a partner sees nothing before acceptance, after decline, after removal and after leaving`;
- `a third company sees nothing of a shared project` (API, tools, context);
- `a read-only partner cannot write (each write route); a partner with edit can edit fields,
  checklist, links, comments, and never people, partners, archive, restore`;
- `a read-only partner sees no comments; a partner with edit reads and posts`;
- `a partner never receives notes or emails`;
- `the partner's members see the project only when its owners or admins add them`;
- `a partner row for another company's partnership is refused by the database`;
- `every partner write is in the owner's activity log with the person and the partner company`;
- `S7 is used only by the listed partner actions` (TenancyArchTest);
- concurrency: `a partner's stage move and the owner's at once: one wins` (the P2-01 test, through
  S7).

**e2e (D18):** a member and an external seeded into Acme (P15); a second company (Beta Studio, already
seeded); desktop EN and phone ES; `expectOverlay` on the people picker, the invite dialog and the
confirmations.

### Break-reverts (planned)

Half 1: the member clause of `visible` removed; the policy back to role-only; notes returned to
externals; the comments route open to externals; the creator not added; a member allowed to manage
people; the composite key to `company_user` dropped. Half 2: the grant's `status = active` removed;
the partner table's composite key on the partnership dropped; S7 used outside a listed action; a
read-only partner's write allowed; comments shown to a read-only partner; the code-attempt rate limit
removed; a partner's member allowed to accept; a third company's request through `PartnerAccess`;
and C1's one break-revert per internal check (below).

## Translation keys (EN and ES, about 90)

`slate.people.*` (section, add, remove, picker, empty, external), `slate.partners.*` (section, code,
invite, access read/edit, pending, accepted, declined, removed, leave, shared by, owner × partner),
`slate.filters.people.*`, `slate.filters.coprod.*`, `companySettings.partnerCode.*`,
`notifications.types.added_to_project`, `notifications.types.coproduction_invited` (and their mail
subjects and bodies), `activity.events.project.person_added|person_removed`,
`activity.events.coproduction.*`, `errors.*` for the new codes.

## For clearance

- **New packages, environment variables, images, CI changes:** none.
- **New artisan command:** `company:add-member --company= --email= --role= [--dry-run]` (P15).
- **Flags:** none new; mail uses `mail.outbound` (default off).
- **Cross-tenant:** none in half 1. Half 2: X5 (reads) and setter S7 (writes), rows written in
  tenancy.md before their code.
- **Personal data:** `project_members.user_id, added_by`; `partner_project_members.user_id,
  added_by`; `project_companies.invited_by, decided_by`; `company_partner_codes.rotated_by`.
- **deploy-log entry:** none (no environment).

---

## Plan questions

**P1 — `member` or `external` on a project.**
- A) **Not stored: read from the membership's role.** (Recommended: D4; the old platform's stored
  relation drifted, inventory I5.)
- B) A `relation` column copied at add time, kept in step when a role changes.

**P2 — Removing a person from a project.**
- A) **Delete the row; the activity log keeps who removed whom and when.** (Recommended: an access
  row is not user content; STANDARDS §2.5 is about content.)
- B) Soft-delete it.

**P3 — Externals and comments.**
- A) **The comments route answers 404 to an external; the page shows no comment section.**
  (Recommended: D5.)
- B) 403.

**P4 — Owners and admins on the project's people list.**
- A) **They may be added (to show who works on it); they see every project anyway.** (Recommended.)
- B) They cannot be added.

**P5 — Where the company code lives.**
- A) **A new table `company_partner_codes` with an HMAC for lookup and the code encrypted for display;
  rotatable.** (Recommended: no change to `companies`; a code is a credential.)
- B) A column on `companies`.

**P6 — What the owner sees of a pending invitation.**
- A) **"Invitation pending" with no company name until accepted;** declined shows "Declined" with no
  name. (Recommended: a valid and an unknown code must look alike, D7.)
- B) The company's name at once (the code is proof enough).

**P7 — Guessing codes.**
- A) **Codes of 12 characters from a 32-letter alphabet (60 bits), and 10 attempts per company per
  hour.** (Recommended.)
- B) 8 characters and 5 attempts a day.

**P8 — People on cards.**
- A) **The list returns the first four people and a count, in one extra query per page.**
  (Recommended.)
- B) Only a count.

**P9 — The people filter's choices.**
- A) **`GET /projects/people`: people on the projects the viewer can see.** (Recommended: the old
  platform; nobody learns of people they share no project with.)
- B) The member list (owners, admins, members only).

**P10 — How a partner writes into the owner's company.**
- A) **Setter S7 `asPartner($grant, fn)` around each listed partner action, keeping the partner's
  identity and role.** (Recommended: D15; existing actions are reused unchanged.)
- B) Partner writes as raw queries in listed files, without the scope.

**P11 — Does "edit" include moving the stage?**
- A) **Yes: the stage is part of the project; the same `MoveProjectStage`, through S7.** (Recommended:
  co-producers develop the project together; read-only partners cannot.)
- B) No: only the owner company moves the stage.

**P12 — A partner's view of the owner's people.**
- A) **Names and avatars of everyone on the project (both companies), never emails.** (Recommended:
  D11.)
- B) Only its own people.

**P13 — Recording partner writes.**
- A) **In the owner's company log, `actor_id` the person, a new `as_company_id` property (uuid) for the
  partner;** partnership events in both logs. (Recommended: D8.)
- B) In both logs for every write.

**P14 — A partner's board order and cap.**
- A) **Its own projects and its shared ones in one list, the same sort, the same 500 cap (TD-054).**
  (Recommended.)
- B) Shared projects in a separate column or list.

**P15 — Seeding a member and an external for tests and e2e.** (C7: the command refuses to run when
the environment is production, `RuntimeException` before any query; test `company:add-member
refuses in production`.)
- A) **`company:add-member` (an existing account; `--dry-run`), for seeds only.** (Recommended:
  STANDARDS §2.3; the invitation flow stays the product's way.)
- B) The e2e invites through the UI each run.

**P16 — Partner people and the partner's externals.**
- A) **The partner may add its members and its externals (read-only, as D5) to a shared project.**
  (Recommended: the same rule as inside a company.)
- B) Members only.

**P17 — Notifications to a partner on accept, remove and leave.**
- A) **The owner's owners and admins are told when an invitation is accepted or declined and when a
  partner leaves; the partner's owners when they are removed.** (Recommended.)
- B) Only the invitation (D13).

**P18 — The prototype's "Coprod" on externals.**
- A) **Externals no longer mark a project "Coprod"; they show as avatars.** (Recommended: D12.)
- B) Keep the prototype's mixed badge.

## Open items I am tracking but not asking about

- The old platform's role/relation mismatch rows and projects with no rows: `MIGRATION-PLAN.md`
  (D19); P1 = A means the import reads the person's role, not the old relation.
- Share links and showcases of shared projects: P2-04 (D17).
- Partners' access to documents, buyers and depth: each chunk uses X5 and S7.
- Sícala's access write tools: P2-06.
- `Projects::titles` and option usage counts read every project of the company (inventory I6):
  owners and admins only.
- A partner's members on a shared project's comments are one thread with the owner's (Q15).
- TD-054 (500 cap) now covers a partner's union too.
- TD-053 closes with half 1 (the people filter) and half 2 (the co-prod filter).

---

## Rulings and conditions (2026-11-15)

**Rulings (Pedram):** P1–P15 A · **P16 B** (a partner adds its members only, not its externals) ·
P17 A · P18 A.

**Amendments to D7 (Claude):**
- (a) An unknown code may answer `422 code_not_recognised`; the protection is the 60-bit code and the
  rate limit (P7); failed attempts are logged.
- (b) The partner's owners **and admins** accept, decline and leave.
- P6 = A stays: no company name on a pending or declined invitation.

**Conditions:**
- **C6 (half 1)** — what happens to `project_members` when a `company_user` row is deleted: answered
  in the half 1 design above (memberships are hard-deleted on leave; no key to `company_user`; rows
  kept, giving nothing).
- **C7 (half 1)** — `company:add-member` refuses to run in production, with a test: answered under P15.
- **C1 (half 2 addendum)** — inside `asPartner`, `CurrentCompany::role()` returns a distinct `partner`
  value that no internal check accepts (`ProjectAccess::seesProjects`, `manages`, every policy); the
  person's role at the partner is a separate accessor. The setter is bound to the granted project id.
  Tests: a partner owner with edit, inside S7, cannot archive, manage people or options, delete
  another's comment, or reach any other project of the owner company. One break-revert for each.
- **C2 (half 2 addendum)** — the grant (status active; access edit for a write) is re-read inside the
  write's transaction; a test where the owner removes the partner while a write waits.
- **C5 (half 2 addendum)** — what a partner sees of an archived project; what archive and restore do
  to a partnership.

The kickoff message named C1, C2, C5, C6 and C7 and asked for "the half 2 test and break-revert lines
that C3 changes"; C3's text (and C4's) was not in the message. I took C3 to be D7 amendment (a) — the
unknown-code answer — and changed the half 2 test and break-revert lines for it above. Claude to
confirm or send C3 and C4.

