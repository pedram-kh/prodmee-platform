# P2-01 plan — projects, the stage board, checklist, comments and links

Status: Cleared with conditions C1–C7 (2026-11-15); C7 addendum cleared (2026-11-15); built · Author: Claude Code · Branch `chunk/p2-01-projects` ·
Inventory: `P2-01-inventory.md`

PROD-DATA RISK: NONE — no environment exists; four new empty tables; no migration writes a row; no
existing table is altered.

## What we are building and why

### Prototype coverage

| Feature or screen | Coverage | Detail |
|---|---|---|
| The board: eight stage columns with counts | Partly | **Matches** `viewBoard` 1683–1692 and stages 1342–1350. **Differs (P5 = A, confirmed by Pedram as a difference from the prototype):** the prototype has a ninth column, "Archived / dropped" (1351). Here there is no ninth column; archiving is a separate action with restore (row "Archive and restore") |
| Card order within a column | Partly | **Matches:** the prototype has no manual order either (cards keep array order; a deal's project goes first, 4467). **Differs (P3 = A):** the most recently moved or created card is first, so a card you just moved is at the top of its new column |
| The card | Partly | **Matches** `cardHTML` 1694–1715: format, title, tagline (else logline), budget, checklist bar and % once an item is done. **Later:** cover (P2-03), people and "Coprod" (P2-02), the shared-link icon (P2-04) |
| Drag a card to another stage | In the prototype | 2143–2173 (native drag and drop, mouse only) |
| Move by keyboard, screen-reader announcements, a "Move to…" menu | Not in the prototype | D5. The menu is also the touch path: the prototype cannot move a card on a phone at all |
| Two people moving the same card at once | Not in the prototype | D4: the second move is refused and the card shows where it really is (P4) |
| Board at phone width | Partly | **Matches** 703–726: columns side by side, scrolled sideways. **Adds:** snap to a column, a stage strip to jump to one |
| "Move to…" on a phone | Not in the prototype | The prototype cannot move a card on a phone at all (no touch dragging, 703–726). Each card gets a "Move" button with a menu of stages (P11 = A); the old platform had a stage select for the same reason (`ProjectCard.vue:59`) |
| Search and filters | Partly | **Matches** `filterBar` 2376–2401: search, format, genre, origin, budget, Clear, "N shown". **Later:** co-production and people (P2-02, tech-debt row). **Differs:** filters are kept in the address, so a filtered board can be shared or reloaded |
| Projects list | Not in the prototype | D6: the prototype's Slate is the board only (1674–1692). A table of every project with the same search and filters plus stage and "Archived", for finding a project without scanning eight columns, and the only place archived projects are listed |
| Create a project | Partly | **Matches** `openNew` / `createProject` 1797–1827: title (required), logline, format, genre, origin, budget, in a dialog. **Differs:** afterwards it opens the project's own page, not a modal (P6) |
| Format and genre choices | Partly | **Matches** the 7 formats and 23 genres (1363–1383; the old platform's `slate.php:28-34`). **Adds (C7):** "Other" in each list, Spanish labels, and the company's own formats and genres. The prototype kept an unknown typed value as an extra option (1366–1380); here there is never free text |
| Settings → project formats and genres | Not in the prototype | C7: owners and admins add, rename, hide and (when unused) delete their company's own formats and genres. The prototype's fixed lists cannot describe every company's work (a company making podcasts or telenovelas would otherwise choose "Other") |
| Edit a project | Partly | **Matches** `openEdit` 2532–2631: tagline, logline, format, genre, language, episodes, territory, origin, budget, concept, why now, references, cast and talent, packaging, internal notes. **Differs:** a page, not a modal; the stage is changed on the board or project page, not by pills in the form. **Later:** cover and auto-fill (P2-03), owner and co-producing companies, access (P2-02), files and depth blocks (P2-03, P2-05) |
| The one-pager (project page) | Partly | **Matches** 2476–2529: hero with format, stage and title; hook, concept, why now, references, cast and talent, format details, packaging; the internal strip (stage, budget, notes). **Differs (P6 = A, confirmed by Pedram as a difference from the prototype):** its own page with an address, not a modal over the board (`openProject` 1734–1741). A project that is not in the current company, or is archived, has its own designed state (C3). **Later:** Greenlight (phase 3), Share (P2-04), Executive Producer (phase 6), "Ask Sícala about documents" (P2-03), cover (P2-03) |
| Checklist | Partly | **Matches** 3481–3527: the same 27 items in six phases, "x/27 · y%". **Adds:** who ticked each item and when |
| Comments | Partly | **Matches** 2679–2727: "Internal comments", newest first, author and time, delete for the author or an admin. **Differs:** the server enforces who may delete (the prototype checks only in the UI); deleted comments are kept, hidden |
| Links | In the prototype | 2299–2342: label (optional) and URL, `https://` added when missing, host shown, opens in a new tab, remove |
| Archive and restore | Partly | **Differs (P5 = A, confirmed by Pedram):** the prototype deletes for good behind `confirm()` (1761) and has an "Archived / dropped" stage column (1351). Here owners and admins archive (nothing is deleted); archived projects leave the board, are listed under "Archived", and restore to the stage they had |
| Sícala: find a project, read a project, knows the open project | Partly | The prototype pastes every project into every prompt (2840–2875). Here two read tools and the current project in the context (P1-06 rule). Write actions (move, create, comment, tick) wait for P2-06 |
| Stage moves in the company's activity log | Not in the prototype | D4: who moved which project from which stage to which, ids and codes only |
| Slate in the sidebar | In the prototype | 1509–1531 ("Slate" is the default view). Here "Board" and "Projects", only for people with the Slate door |
| Console pages empty after the code (TD-052) | Not in the prototype | D9: a P1-07 defect; the fix covers all seven console pages and an expired pass |
| Four tables, the stage action, the access rule | Not in the prototype | Back-end work: `projects`, `project_checklist_items`, `project_comments`, `project_links` |

Screenshots of the prototype: see "What it will look like" below.

- **What it does:**
  - People in a company (owners, admins and members) keep their development slate here. They:
    - create projects and fill in the one-pager fields;
    - see them on an eight-column board, and move them by dragging, by keyboard, or with a
      "Move to…" menu (the way to move on a phone);
    - find them in a list with search and filters;
    - tick the 27-item production checklist, comment for the team, and keep links (trailer,
      bible, reel).
  - Owners and admins archive a project and restore it. Nothing is ever deleted.
  - Every stage move is in the company's activity log.
  - Sícala can find a project and read one, and knows which project is open on screen.
  - The console's pages show their data as soon as the second-factor code is accepted.
- **How it works:**
  - A project belongs to one company, behind the same fail-closed wall as everything else: another
    company's project does not exist for you (404).
  - One rule decides who sees which project (`ProjectAccess`). Today it says "everyone in the
    company except externals"; P2-02 narrows that one rule to per-project access, and nothing that
    calls it changes.
  - A stage move names the stage the person saw (`from`) and the stage they want (`to`). The
    database changes the row only if it is still at `from`, in one statement. If two people move the
    same card at once, the first wins and the second is told where the card now is. The activity
    row is written in the same transaction, so a refused move leaves no trace and an accepted one
    always does.
  - Stages, formats, genres, budget bands and the checklist are fixed lists in the code
    (`config/prodmee/slate.php`), stored as English codes and shown in English or Spanish.
- **Why this way:**
  - **Refusing the second move** rather than letting the last one win: a producer who drags a card
    to Financing should not see it jump back to Packaging because a colleague's older screen sent a
    move a second later. The alternative (last writer wins) is simpler but silently undoes work.
  - **Doing that check in the database, not in PHP:** reading the stage, checking it, then writing
    is exactly the P1-01 defect (two requests both pass the check). One `UPDATE … WHERE stage = from`
    cannot be raced.
  - **Native drag and drop with our own keyboard mode and menu**, not a library: every library
    still leaves the keyboard, the announcements and the phone to us, and the browser already
    drags with a mouse. No new package.
  - **The checklist as code, not a table:** the data model's template table had an optional
    company, which the C-or-P rule forbids. The 27 items are the same in the prototype and the old
    platform; companies customising them is an open question (data model Q2) and gets its own
    company table when it is ruled.
- **What it does not do yet:**
  - per-project access, members and externals on a project, co-productions, the people and
    co-production filters (P2-02);
  - cover, documents, auto-fill, Sícala attachments (P2-03);
  - buyers, pitches, share links, showcases (P2-04);
  - budget, talent and the other depth sections (P2-05);
  - Sícala changing anything (P2-06);
  - reordering cards inside a column; editing a comment; editing or reordering links;
  - live updates: a board open on two screens shows the other person's move after a refresh (or
    the moment either tries to move that card).
- **Risk:** PROD-DATA RISK: NONE (above). The real risk is the board's accessibility and phone
  behaviour, which tests prove only partly: the walk at desktop and phone width decides it.

### What it will look like

The prototype, rendered offline:

| Screen | Screenshot |
|---|---|
| The board (desktop) | `P2-01-screenshots/prototype-board.png` |
| The board at phone width (columns scroll sideways; no touch move) | `P2-01-screenshots/prototype-board-phone.png` |
| The one-pager | `P2-01-screenshots/prototype-project.png` |
| Checklist, links and comments at the foot of the one-pager | `P2-01-screenshots/prototype-project-checklist-comments.png` |
| New project | `P2-01-screenshots/prototype-new-project.png` |
| Edit | `P2-01-screenshots/prototype-edit-project.png` |

What is built follows them in the app shell's design system (the same dark palette, already
ported in P1-03), with these differences: the project page is a page, not a modal; each card has a
small "Move" button (⋯) for the menu; the board's toolbar has a "Board / List" pair; the toolbar of
the project page shows only Edit, Archive (owners and admins) and Back. The built screens are
screenshotted in the review, desktop and phone, EN and ES.

---

## Design

### Data (D2, D12) — four new tables, scope C

All four use `BelongsToCompany`, UUIDv7 keys and the `CompanyBuilder` write paths. Each child
table refers to its project by **(company_id, project_id) → projects(company_id, id)**, so the
database itself refuses a comment, link or tick that points at another company's project.

**`projects`**

| Column | Type | Rule |
|---|---|---|
| `id` | uuid | UUIDv7 |
| `company_id` | uuid → companies | not null; unique (`company_id`, `id`) for the child keys |
| `title` | varchar(200) | required |
| `format`, `format_option_id?` | varchar(20)?, uuid? | **Superseded by the addendum (C7):** a built-in code or a company option, exactly one |
| `genre`, `genre_option_id?` | varchar(20)?, uuid? | **Superseded by the addendum (C7):** a built-in code, a company option, or neither |
| `stage` | varchar(20) | required, default `idea`; check in `idea, development, packaging, financing, preproduction, production, postproduction, delivered` |
| `stage_changed_at` | timestamptz | not null; set on create and on every move (card order, P3) |
| `origin` | varchar(10) | required, default `internal`; check in `internal, external, content` (the API accepts the first two; `content` is phase 4's) |
| `budget_tier` | varchar(10)? | check in `0_1m, 1_3m, 3_5m, 5_10m, 10_20m, 20m_plus` |
| `language`, `episodes`, `territory` | varchar(120)? | free text (inventory I3) |
| `logline` | varchar(600)? | |
| `tagline` | varchar(300)? | |
| `concept`, `why_now`, `references_text`, `participants`, `packaging`, `notes` | text? | at most 10,000 characters each (validation) |
| `created_by` | uuid? → users | null on delete |
| `created_at`, `updated_at`, `deleted_at?` | timestamptz | `deleted_at` = archived |

Indexes: (`company_id`, `stage`, `stage_changed_at` desc) where `deleted_at is null` (the board);
(`company_id`, `deleted_at`); (`company_id`, `created_at`). Not built from §6:
`cover_file_id` (P2-03), `story_id` (phase 4).

**`project_checklist_items`** — one row per item ever ticked (sparse, as the old platform):
`id`, `company_id`, `project_id`, `item_key` varchar(30) (check in the 27 keys), `done` boolean,
`done_by?` → users (null on delete), `done_at?`, timestamps; unique (`project_id`, `item_key`).
Unticking sets `done = false` and clears `done_by` and `done_at`; the activity log keeps the history.

**`project_comments`**: `id`, `company_id`, `project_id`, `author_id?` → users (null on delete),
`author_name?` varchar(200) (null for every comment written here; only the phase 8 import fills it,
for old comments whose author is gone, P8), `body` text (at most 5,000), timestamps, `deleted_at?`,
`deleted_by?` → users. Index (`company_id`, `project_id`, `created_at` desc).

**`project_links`**: `id`, `company_id`, `project_id`, `label?` varchar(120), `url` varchar(2048),
`position` integer (append order), `created_by?` → users, timestamps, `deleted_at?`. At most 50 live
links per project (validation). Index (`company_id`, `project_id`, `position`).

**Not built (P1):** `checklist_templates` and `checklist_template_items`. The default checklist is
the 27 items in `config/prodmee/slate.php` (keys and phases; labels are translation keys).

**Differences from `03-DATA-MODEL.md` §6** (each a plan question or recorded "as built" in the docs
commit): `stage_changed_at` added (P3); `genre` and `format` are codes (P2); `author_name` nullable
and import-only (P8); `deleted_by` on comments, `created_by` on links, `deleted_at` on comments and
links (STANDARDS §2.5); no template tables (P1); `cover_file_id` and `story_id` later.

### Config and meta (02-CONVENTIONS)

`config/prodmee/slate.php`: stages (code, colour token name), formats, genres, budget tiers, the
checklist (phase code, item keys). `GET /api/v1/slate/meta` returns those codes; the web shows them
through `slate.stage.*`, `slate.format.*`, `slate.genre.*`, `slate.checklist.*` keys. A web test
checks that every code in the meta fixture has an EN and ES label (the `codes.spec.ts` pattern), and
an API test that the fixture equals the endpoint.

### Access (D3)

`App\Domain\Slate\Services\ProjectAccess` is the one rule:
- `visible(Builder $query, actor)`: today, all of the current company's projects for an owner,
  admin or member; none for an external. **P2-02 changes only this method** (and adds
  `project_members`).
- `ProjectPolicy` (every route, every tool): `viewAny` (everyone with a membership: an external gets
  an empty list, not an error), `view` (visible), `create`, `update`, `moveStage`, `tick`,
  `comment`, `manageLinks` (owner, admin, member, on a visible, not archived project), `archive` and
  `restore` (owner or admin), `deleteComment` (the author, or an owner or admin).
- Route binding resolves a project through `visible`, so a project you cannot see, another
  company's, or a made-up id all answer **404** (the same body). An archived project is visible
  (read-only) to the same people; changing it answers `409 project_archived`.
- The role comes from `CurrentCompany::role()` (Support), not from Tenancy's enums (domain boundary,
  `ArchTest`).

### The stage move (D4)

`App\Domain\Slate\Actions\MoveProjectStage`, the only code that writes `projects.stage` after
creation (an architecture test: no other file in `app/` assigns `stage`; `PATCH` refuses the field).

```
POST /api/v1/projects/{project}/stage   { "from": "packaging", "to": "financing" }
```

Inside one transaction:
```sql
update projects
   set stage = :to, stage_changed_at = :now, updated_at = :now
 where id = :id and company_id = :company and stage = :from and deleted_at is null
returning id
```
- One row: the activity row `project.stage_changed {from, to}` (subject the project) is written in
  the same transaction; `200` with the project.
- No row: the action reads the project again and answers `409 stage_conflict` with
  `{currentStage}` (someone moved it first), `409 project_archived`, or `200` unchanged when it is
  already at `to` (two people made the same move: one activity row, no error).
- `from == to` is refused by validation; unknown codes are `422`.
- The clock is bound into the statement (P1-07 trap: one clock).
- **Why `from`:** in Postgres's default isolation, a second `UPDATE` waiting on the row lock
  re-checks its `WHERE` against the committed row, so exactly one of two simultaneous moves from the
  same stage matches. `ConcurrentStageMoveTest` proves it with two real connections.

### Card order (P3)

Within a column, the most recently moved (or created) card is first: `stage_changed_at desc, id`.
No manual ordering in P2-01 (neither the prototype nor the old platform has one).

### Other actions (D7)

| Action | Route | Rule | Activity (company) |
|---|---|---|---|
| `CreateProject` | `POST /projects` | title, format required; stage `idea`; `created_by` = you | `project.created` |
| `UpdateProject` | `PATCH /projects/{project}` | any field but `stage`; partial | `project.updated {fields}` (field names only) |
| `ArchiveProject` / `RestoreProject` | `POST /projects/{project}/archive`, `/restore` | owner, admin; restore keeps its stage | `project.archived`, `project.restored` |
| `SetChecklistItem` | `PUT /projects/{project}/checklist/{itemKey}` `{done}` | an explicit value, never a flip (the old platform's flip races); an upsert on (`project_id`, `item_key`) | `project.checklist_changed {item, done}` |
| `AddComment` | `POST /projects/{project}/comments` `{body}` | 1–5,000 characters after trimming | none (the row records who and when) |
| `DeleteComment` | `DELETE /projects/{project}/comments/{comment}` | author, owner, admin; soft | `project.comment_deleted` |
| `AddLink` | `POST /projects/{project}/links` `{label?, url}` | `http` or `https` only (`https://` added when there is no scheme, as both sources); host required; at most 50 | `project.link_added` |
| `RemoveLink` | `DELETE /projects/{project}/links/{link}` | soft | `project.link_removed` |

Reads: `GET /projects` (below), `GET /projects/{project}` (fields, checklist state with who and
when, links, comment count), `GET /projects/{project}/comments?cursor=` (newest first, 20 a page,
the author's name and photo resolved through Identity's services when read).

### List, search and filters (D6)

`GET /api/v1/projects?filter[q]=&filter[stage]=&filter[format]=&filter[genre]=&filter[origin]=&filter[budgetTier]=&filter[archived]=only&sort=&cursor=&limit=`
(04-API-DESIGN):
- `q`: words matched case-insensitively against title, logline and tagline (`ILIKE` with escaped
  wildcards; no index needed at the scale targets, revisited with the import);
- `archived=only` lists archived projects; otherwise they are excluded;
- sort: `-stageChangedAt` (default, the board order), `title`, `-createdAt`, `-updatedAt`;
- cursor-paged, at most 100 a page; the board asks for `limit=100` and follows the cursor up to 500
  projects, then shows a notice (P10).

Each item carries what a card needs: id, title, format, genre, stage, stageChangedAt, logline,
tagline, budgetTier, origin, `checklist {done, total}`, archivedAt.

### Sícala (D8)

- Tools in `App\Domain\Slate\Sicala\Tools`, both `ToolRisk::Read`, door `company`:
  - `search_projects` `{query?, stage?, format?, archived?, limit ≤ 25, cursor?}` → id, title,
    stage, format, genre, logline, budget tier, checklist done/total, updated date;
  - `get_project` `{projectId}` → every field of the one-pager, the checklist (done, total, the
    pending item keys with labels in the person's language), links (label and URL), the last 10
    comments (author name, date, text).
  Both call `ProjectPolicy` and the same queries as the routes; an external gets an empty search
  and `not_found`.
- **The current project:** the message request gains `projectId?` (uuid). The server adds
  `currentProject {id, title, stage}` to the context only if the person can see it (through
  `ProjectAccess`); otherwise nothing. Names inside are JSON values, as today.
- The prompt's tool list grows by two; `ActivityEvent::TOOLS` gains them.
- **Tests:** `MessagesApiContractTest` covers a request offering both tools and a request with
  each tool's result (the exact bytes); `LiveAiTest` gains "a project look-up" (search, then get),
  which Pedram runs with his key before clearance.

### Web (D5, D6, D10)

- `web/src/doors/slate/` (02-CONVENTIONS): `board/`, `projects/`, `project/`, a `slateStore` (meta
  and lists) and `useProjectMove`.
- **Routes:** `/slate` (board), `/projects` (list), `/projects/:projectId` (page),
  `/projects/:projectId/edit`. Create is a dialog from either view (prototype 1797).
- **Navigation (D10):** "Board" and "Projects" under the Slate door, for anyone with the door
  (`useDoors`). An external sees "Projects" only, with the prototype's empty state "You do not
  have access to any project yet" (1595) and no create button (P7). The door switcher still shows
  nothing with one door.
- **Board:**
  - columns as the prototype (dot, label, count, "— Empty —"); a card is a link to the page;
  - **drag:** native drag and drop; the dragged card dims, the target column is outlined;
  - **keyboard:** each card is focusable; `Space` picks it up ("Picked up *Title*, in Packaging.
    Use left and right arrows to choose a stage, Space to drop, Escape to cancel."), arrows move
    between columns (announced), `Space` drops, `Escape` cancels; announcements in a polite live
    region (`PmLiveRegion`, a new design-system component);
  - **Move menu:** a ⋯ button on each card (a `PmMenu` of the other stages); the only move control
    on touch devices;
  - **phone width:** columns scroll sideways with snapping; a stage strip above jumps to a column;
    no touch dragging (P11);
  - the move is shown at once; on `409 stage_conflict` the card goes to the stage the server names,
    a toast says "Someone moved *Title* to Financing before you", and the live region announces the
    same (C2); on any other error it goes back, with a toast and an announcement;
  - no control for a later chunk (no people, cover, share or co-production).
- **List:** a `PmTable` (title, stage, format, genre, budget, updated), the same filters plus stage
  and "Archived"; filters live in the address on both views.
- **Project page:** the one-pager layout of the prototype; the checklist (collapsible, "x/27 ·
  y%", each ticked item with "Ana · 12 Nov"), links (add and remove for those who may), comments
  (post; delete for the author, owners and admins, with a confirm), and Edit, Archive or Restore.
  An archived project shows a notice and Restore (owners and admins), and nothing editable.
- **States of the project page (C3):** loading (skeleton); not found, which is what a project of
  another company, an external's view, or a wrong address all get (`PmEmptyState` "This project
  isn't here", with links to the board and the list; the API's 404 does not say which case it is);
  archived (above); a network error (a notice with Retry). **Switching company** while on a project
  page or its edit page goes to the board of the new company (the old project's id means nothing
  there).
- **Edit page:** the prototype's fields in its order, with the server's field messages
  (`useFieldErrors`).
- Sícala's panel sends `projectId` when the route has one.

### TD-052 (D9)

Inventory I6. `AdminGate` provides `useAdminReady(load)`: the page's load runs when the gate opens
(at once if open, and after every later pass), never before. Console reads go through
`adminStore.read(run)`: on `403 second_factor_required` it marks this device as not passed, so the
gate shows the code prompt, and the ready hook reloads the page after the code. All seven pages move
to the hook; none calls the API in `onMounted`.

---

## Sub-steps (each green on its own)

| # | Sub-step | Green means |
|---|---|---|
| S1 | Schema: four migrations, models, factories, `config/prodmee/slate.php`, `pii-map.md` rows, `tenancy.md` (new C tables, no new cross-tenant read) | migrations up and down; tenancy suite and `PersonalDataMapTest` pass; `composer analyse` |
| S2 | Projects API: `ProjectAccess`, `ProjectPolicy`, create, show, update, list with filters, archive, restore, meta; activity events; OpenAPI and client | feature tests, contract gate |
| S3 | `MoveProjectStage`, its route, the architecture rule, `ConcurrentStageMoveTest` | all API gates |
| S4 | Checklist, comments, links API | all API gates |
| S5 | Sícala: two tools, `projectId` context, contract and live tests | all API gates; Pedram's live run listed as owed |
| S6 | Web: navigation, list, create, project page, edit, checklist, comments, links, archive, restore; EN and ES | typecheck, lint, format, unit tests, i18n parity |
| S7 | Web: the board, drag, keyboard, Move menu, live region, phone width | the same |
| S8 | TD-052: `useAdminReady`, `adminStore.read`, all seven pages | web tests; the P1-07 admin e2e unchanged and green |
| S9 | e2e: the Slate journey, desktop and phone, EN and ES; gate board | `scripts/gate-board.sh` all green, e2e ×3 and `e2e:dev` |

Then the review package and two commits (feature, docs). Nothing is pushed.

---

## Tests (D11)

**Tenancy** (`tests/Feature/Tenancy/SlateIsolationTest.php`), for each of `projects`,
`project_checklist_items`, `project_comments`, `project_links`, through the API and the tools:
- `company B cannot list, read, update, move, archive, restore, tick, comment on or link company A's project (404)`;
- `a child row cannot point at another company's project` (the composite key; raw insert, SQLSTATE 23503);
- `a project query without a current company throws`;
- `same user, other company: the project is 404 with X-Company of the other company`.

**Access, "eligible in every way but one"** (`tests/Feature/Slate/ProjectAccessTest.php`):
- `an owner, an admin and a member can create, edit, move, tick, comment and add links`;
- `an external sees an empty list and gets 404 for every project and 403 for create`;
- `a disabled member is refused at the company door (403 company_access_denied)`;
- `a member cannot archive or restore; an owner and an admin can`;
- `an archived project is readable and refuses edit, move, tick, comment and links (409 project_archived)`;
- `only the author, an owner or an admin can delete a comment; a member cannot delete another's`;
- `PATCH refuses stage`; `origin content is refused`; `unknown format, genre, budget and stage codes are 422`.

**Stage move** (`tests/Feature/Slate/MoveProjectStageTest.php`):
- `a move records one activity row with from and to codes only`;
- `a move from a stage the project is not in is 409 stage_conflict with the current stage, and writes nothing`;
- `the same move twice answers 200 and records one row`;
- `from equal to to is 422`;
- `the stage is written only by MoveProjectStage` (architecture).

**Concurrency** (`tests/Feature/Concurrency/ConcurrentStageMoveTest.php`, two real connections, the
`OwnerLockTest` pattern):
- `two moves of one card from the same stage: one succeeds, the other is a conflict, one activity row`;
- `a move waiting on another move's row lock re-checks the stage when it gets the row`.

**Checklist, comments, links** (`tests/Feature/Slate/`):
- `ticking records who and when; unticking clears them; the activity row says which item and the value`;
- `setting the same value twice changes nothing and records nothing`;
- `an unknown item key is 422`;
- `comments are newest first, paged, and a deleted one is gone from the list but kept in the table`;
- `a comment's author name is read from the account, and shows Deleted user once the account is erased` (simulated with a null author);
- `a link without a scheme gets https; javascript:, data: and ftp: are refused; the 51st is refused`.

**List and filters:** `each filter narrows the list`; `q matches title, logline and tagline, and a % or _ in q is literal`; `archived projects appear only with archived=only`; `the cursor pages without repeats`.

**Sícala** (`tests/Feature/Sicala/SlateToolsTest.php`): `search_projects and get_project return only
visible projects`; `an external gets an empty search and not_found`; `another company's project id is
not_found`; `the context includes currentProject only when visible`; `MessagesApiContractTest` cases
for both tools; `LiveAiTest` "a project look-up".

**Meta and translations:** `the meta endpoint equals the shared fixture`; web `every stage, format,
genre and checklist code has an EN and ES label`.

**Web unit** (Vitest, each ending with axe): `ProjectBoard` (columns, counts, empty columns),
`useProjectMove` (optimistic move, conflict, error), keyboard mode (pick up, move, drop, cancel,
announcements), `ProjectCard` Move menu, filters in the address, `ProjectChecklist`,
`ProjectComments`, `ProjectLinks`, `AdminGate` ready hook (`the list loads once the code is
accepted`, for each page; `an expired pass shows the prompt, then reloads`).

**e2e** (`web/e2e/slate.spec.ts`, desktop EN and phone ES, `expectOverlay` on the create dialog, the
Move menu, the comment delete confirm and the archive confirm):
create a project; move it by drag (desktop) and by keyboard; move it with the Move menu (phone);
filter by search and format; open it; tick two checklist items; comment; add a link; archive it and
find it under Archived; restore it. `admin.spec.ts` gains "the companies list shows right after the
code". Screenshots with `PRODMEE_E2E_SHOTS`.

### Break-reverts (logged verbatim in `P2-01-break-reverts.md`)

| # | Mutation | Expected failure |
|---|---|---|
| BR1 | Remove `and stage = :from` from the move | `ConcurrentStageMoveTest`, `a move from a stage the project is not in …` |
| BR2 | Read the stage in PHP, check, then update (the P1-01 shape) | `ConcurrentStageMoveTest` |
| BR3 | Write the activity row outside the transaction (after commit) | `a move from a stage … writes nothing` |
| BR4 | `ProjectAccess::visible` returns every project for externals | `ProjectAccessTest` external cases, `SlateToolsTest` |
| BR5 | Drop `BelongsToCompany` from `Project` | `SlateIsolationTest` |
| BR6 | Drop the composite foreign key on `project_comments` | `a child row cannot point at another company's project` |
| BR7 | `archive` allowed to members | `a member cannot archive or restore` |
| BR8 | `deleteComment` allows any member | `only the author, an owner or an admin …` |
| BR9 | `PATCH` accepts `stage` | `PATCH refuses stage`, the architecture rule |
| BR10 | The tools skip `ProjectPolicy` | `SlateToolsTest` |
| BR11 | The context adds `currentProject` without the visibility check | `the context includes currentProject only when visible` |
| BR12 | Link scheme check removed | `… javascript:, data: and ftp: are refused` |
| BR13 | `q` without escaping wildcards | `a % or _ in q is literal` |
| BR14 | `AdminCompaniesPage` loads in `onMounted` again | `the list loads once the code is accepted` and the e2e |
| BR15 | The board ignores `409 stage_conflict` (keeps the optimistic stage) | `useProjectMove` conflict test |

---

## Translation keys (EN and ES, new; about 170)

- `shell.nav.board`, `shell.nav.projects`
- `slate.stage.<8 codes>`, `slate.format.<7>`, `slate.genre.<23>`, `slate.budget.<6>`,
  `slate.origin.internal|external`
- `slate.checklist.title`, `slate.checklist.progress`, `slate.checklist.doneBy`,
  `slate.checklist.phase.<6>`, `slate.checklist.item.<27 keys>`
- `slate.board.title`, `.empty`, `.emptyColumn`, `.count`, `.shown`, `.tooMany`, `.move`,
  `.moveTo`, `.moved`, `.conflict`, `.moveFailed`, `.stageStrip`
- `slate.board.a11y.instructions`, `.pickedUp`, `.over`, `.dropped`, `.cancelled`
- `slate.filters.search`, `.format`, `.genre`, `.origin`, `.budget`, `.stage`, `.archived`,
  `.clear`, `.noMatches`
- `slate.list.title`, `.columns.<title|stage|format|genre|budget|updated>`
- `slate.project.new`, `.create`, `.created`, `.edit`, `.save`, `.saved`, `.back`, `.archive`,
  `.archiveConfirm`, `.archived`, `.archivedNotice`, `.restore`, `.restored`,
  `.notFound`, `.externalEmpty`, `.externalEmptyText`
- `slate.project.fields.<title|logline|tagline|format|genre|origin|budgetTier|language|episodes|territory|concept|whyNow|references|participants|packaging|notes>`
  and `.hints.<references>`
- `slate.project.sections.<hook|concept|whyNow|references|cast|format|packaging|internal|stage|budget|notes>`
- `slate.comments.title`, `.hint`, `.placeholder`, `.post`, `.delete`, `.deleteConfirm`,
  `.deletedUser`, `.empty`, `.loadMore`
- `slate.links.title`, `.label`, `.url`, `.add`, `.remove`, `.invalid`, `.tooMany`
- `activity.event.project.<created|updated|stage_changed|archived|restored|checklist_changed|comment_deleted|link_added|link_removed>`
- `errors.stage_conflict`, `errors.project_archived`

Stage, format, genre and checklist labels are translated (they are Spanish words in the old data,
English in the UI; inventory premise 11). The budget bands are shown as written (`$1–3M`).

---

## Plan questions

**P1 — The checklist template (D2, the C-or-P rule).** The data model's `checklist_templates` has an
optional `company_id`, which the rule forbids.
- A) **The default checklist is code (`config/prodmee/slate.php`); no template tables now. When
  companies may customise it (data model Q2), a company table (C) holds a company's own copy, and
  rows keep their `item_key`.** (Recommended: the 27 items are the same in both sources and nobody
  can change them yet; a table would hold one fixed row set.)
- B) A platform table (P) seeded by a command, and a company table (C) later.

**P2 — Format and genre: codes or free text.** The old server stores any string.
- A) **Codes with check constraints (7 formats, 23 genres), translated; the phase 8 import maps
  English labels and Spanish words, and puts an unmapped value into `notes` and the reconciliation
  report.** (Recommended: filters and Spanish labels need codes; nothing is lost on import.)
- B) Free text, as the old platform, shown untranslated.

**P3 — Card order within a column.**
- A) **The most recently moved or created first (`stage_changed_at`); no manual order.**
  (Recommended: neither source has an order to keep; manual order adds a second concurrent write.)
- B) Manual order by dragging within a column (`position`), later or now.
- C) By creation date, as the old platform.

**P4 — Two people moving one card (D4).**
- A) **The move names its `from` stage; the database applies only the first; the second gets
  `409 stage_conflict` and the board shows the real stage.** (Recommended: no silent undo.)
- B) Last writer wins; both moves are recorded.

**P5 — The prototype's ninth column, "Archived / dropped".**
- A) **No ninth column. Archive is the soft delete (D6): archived projects leave the board and
  appear in the list under "Archived"; restore returns a project to the stage it had.**
  (Recommended: one way to put a project aside, and the data model's eight stages.)
- B) A ninth stage `dropped` as well as archive.

**P6 — Project page or modal.**
- A) **A page with its own address (`/projects/:id`), edit on its own page, create in a dialog.**
  (Recommended: a link to a project can be sent, the back button works, Sícala knows the project.)
- B) A modal over the board, as the prototype and the old platform.

**P7 — Externals and the Slate navigation (D3, D10).** An external has the Slate door but sees no
project until P2-02.
- A) **They see "Projects" with the prototype's empty state ("You do not have access to any project
  yet", 1595) and no create; no board.** (Recommended: matches the prototype; P2-02 then fills it.)
- B) No Slate navigation for externals until P2-02.

**P8 — The comment author's name.** The data model copies the name into `author_name`.
- A) **Store `author_id`; read the name from the account when shown ("Deleted user" once erased);
  `author_name` is nullable and filled only by the import for old comments whose author is gone.**
  (Recommended: the same rule as activity; erasure touches one place, not every comment.)
- B) Copy the name on every comment, as the data model.

**P9 — Editing comments.**
- A) **No edit; delete (soft) by the author, owners and admins.** (Recommended: as the prototype.)
- B) The author may edit, marked "edited".

**P10 — How the board loads.**
- A) **One list request per filter change, following the cursor up to 500 projects; above that a
  notice and a tech-debt row.** (Recommended: a slate is tens of projects; columns stay correct.)
- B) Each column pages on its own.

**P11 — The board at phone width (D5).**
- A) **The prototype's sideways columns, snapping, a stage strip, and the Move menu; no touch
  dragging.** (Recommended: the old platform found dragging unreliable on phones,
  `ProjectCard.vue:59`.)
- B) One stage at a time, chosen from a select.

**P12 — The drag mechanism (inventory I5).**
- A) **Native drag and drop with our own keyboard mode, announcements and menu; no package.**
  (Recommended.)
- B) Our own pointer-events drag (touch dragging too).
- C) SortableJS (one package, to be proven under the CSP).

**P13 — TD-047, the Sícala navigation tool.** Its trigger is "phase 2"; D8 allows two read tools.
- A) **Re-trigger it to P2-06 (Sícala's Slate tools).** (Recommended.)
- B) Build an `open_page` tool now.

**P14 — Search.**
- A) **Title, logline and tagline.** (Recommended: the prototype's genre search becomes the genre
  filter.)
- B) Title and genre, as the prototype.

### Open items I am tracking but not asking about

- The board is not live (P2-01 has no realtime); polling or Reverb is not planned for it.
- `project_links.position` is filled but no reorder control exists (no dead controls).
- Free-text fields (`participants` names cast and crew) can hold third parties' personal data; it is
  company content, registered in `pii-map.md` as such (not exported or erased with a user).
- `created_by` does not yet grant anything; P2-02 decides whether the creator becomes a project
  member (as the old platform, `ProjectController.php:55`).
- The "by person" and co-production filters: a tech-debt row triggered by P2-02.
- The import's mapping tables (P2) and the length check against old data (inventory I4): recorded
  in `MIGRATION-PLAN.md` in the docs commit.

---

## For clearance

- **New packages:** none (web or API).
- **New environment variables, secrets, services, images:** none.
- **CI changes:** none (the new specs run in the existing jobs).
- **Feature flags:** none (nothing outbound).
- **Cross-tenant reads:** none new. `tenancy.md` gains the four tables under contract 8's "as built".
- **Personal data (D12)** in `pii-map.md`: `projects.created_by`; `project_checklist_items.done_by,
  done_at`; `project_comments.author_id, author_name, body, deleted_by`; `project_links.created_by`;
  the project text fields as company content; the rest under "Reviewed, not personal".
- **deploy-log entry:** none (no environment exists).

### The docs commit (Pedram's decisions of 2026-11-15)

- `PHASES.md`: phase 2 split into six chunks (P2-01 projects, board, checklist, comments, links ·
  P2-02 project access and co-productions · P2-03 documents, cover, auto-fill, Sícala attachments ·
  P2-04 buyers, pitches, share links, showcases · P2-05 depth · P2-06 Sícala's Slate tools); the
  Staging chunk leaves phase 2 and becomes its own phase, started when Pedram says and before phase 5
  at the latest; phase 2's exit becomes "proven locally and in CI"; phases 3 and 4 likewise unless
  staging exists by then (inventory premise 13).
- `00-MASTER-ARCHITECTURE.md`: decision **A14** (supersedes A13): no staging in phase 2. **Accepted
  risk:** twelve staging-triggered tech-debt rows wait, and nothing has run on real infrastructure.
  **Mitigation:** the image job (the production image smoke-tested on every push against real
  Postgres, Redis and S3 stand-ins). §14's environment paragraph follows.
- `services.md`: "Needed by the Staging phase" in place of "the Staging chunk (end of phase 2)".
- `tech-debt.md`: TD-004, 007, 009, 010, 013, 016, 019, 023, 027, 037, 045, 046 re-pointed to the
  Staging phase (inventory premise 12: twelve rows, not ten); TD-047 per P13; TD-052 closed; new
  rows (the people and co-production filters, the board's 500 cap, the import mappings).
- `05-SECURITY.md` and `04-API-DESIGN.md`: the mentions of "the Staging chunk".
- `CLAUDE.md`: re-read; re-dated for phase 2.
- `03-DATA-MODEL.md` §6 "as built", `04-API-DESIGN.md` (projects), `07-TESTING.md` (the board),
  `tenancy.md`, `pii-map.md`, change log, resumption Part 2.

---

## Addendum (C7) — formats and genres: built-in lists plus company additions

Status: Addendum, awaiting Pedram's check of the lists and Claude's check of the storage design ·
2026-11-15. It replaces P2 = A's "codes only" wherever the sections above say format or genre.

### A1. The built-in lists (for Pedram to check)

**Sources.** The English labels are the same in both sources: the prototype (`FMT_LABELS` 1363,
`GENRES` 1373) and the old platform (`content.prodmee/prodmee-slate-api/config/slate.php:28-34`).
Neither has Spanish, so **every ES label below is my proposal**. "Other" is new in both lists (C7).
The order is the sources' order (alphabetical for genres), with "Other" last; dropdowns show the
built-in items in this order, then the company's own items alphabetically.

**Formats (8):**

| Code | EN | ES (proposed) | Source |
|---|---|---|---|
| `series` | Series | Serie | prototype 1363; old `slate.php:28` |
| `film` | Film | Película | same |
| `vertical` | Vertical | Vertical | same |
| `reality` | Reality | Reality | same |
| `docuseries` | Docuseries | Docuserie | same |
| `docufollow` | Docufollow | Docufollow | same |
| `documentary` | Documentary | Documental | same |
| `other` | Other | Otro | new (C7) |

**Genres (24):**

| Code | EN | ES (proposed) | Source |
|---|---|---|---|
| `action` | Action | Acción | prototype 1373; old `slate.php:30-34` (all 23) |
| `adventure` | Adventure | Aventura | |
| `animation` | Animation | Animación | |
| `anthology` | Anthology | Antología | |
| `biopic` | Biopic | Biopic | |
| `comedy` | Comedy | Comedia | |
| `coming_of_age` | Coming of age | Coming of age | |
| `crime` | Crime | Policíaco | |
| `documentary` | Documentary | Documental | |
| `drama` | Drama | Drama | |
| `family` | Family | Familiar | |
| `fantasy` | Fantasy | Fantasía | |
| `historical` | Historical | Histórico | |
| `horror` | Horror | Terror | |
| `musical` | Musical | Musical | |
| `mystery` | Mystery | Misterio | |
| `romance` | Romance | Romance | |
| `sci_fi` | Sci-Fi | Ciencia ficción | |
| `sports` | Sports | Deportes | |
| `suspense` | Suspense | Suspense | |
| `thriller` | Thriller | Thriller | |
| `war` | War | Bélico | |
| `western` | Western | Western | |
| `other` | Other | Otro | new (C7) |

**For Pedram to choose (my default in bold):**
- "Reality", "Docufollow", "Biopic", "Coming of age", "Thriller" and "Western" are kept in English
  in Spanish, as the industry uses them; **keep** (or: "Telerrealidad", "Biográfico", "De
  iniciación").
- "Suspense" is Spain's word; Latin America says "Suspenso". **Suspense** (or Suspenso).
- "Crime": **Policíaco** (or "Crimen", or "Criminal").
- "Documentary" is both a format and a genre in both sources; **keep both** (a documentary
  series may be filed as Docuseries · Documentary), or drop the genre.

### A2. Storage (for Claude to check)

**Two company tables (scope C), one per kind**, sharing one implementation (`CompanyProjectOption`
base): `company_project_formats` and `company_project_genres`. Two tables, not one table with a
`kind` column, so that a project's foreign key can only reach an option of the right kind without a
generated column in the key.

| Column | Type | Rule |
|---|---|---|
| `id` | uuid | UUIDv7 |
| `company_id` | uuid → companies | not null; unique (`company_id`, `id`) for the projects' composite key |
| `name` | varchar(60) | trimmed, 1–60 characters; shown as typed in every language |
| `hidden_at?` | timestamptz | set: not offered for new choices; projects that have it keep it |
| `created_by?` | uuid → users | null on delete |
| `created_at`, `updated_at` | timestamptz | |

- Unique (`company_id`, `lower(name)`), so "Telenovela" and "telenovela" cannot both exist.
- At most 50 options of each kind per company (validation).
- A name equal to a built-in label in EN or ES (case-insensitive) is refused (`422
  option_matches_builtin`): the built-in item already exists.

**On `projects`**, in place of the single columns:

| Column | Type | Rule |
|---|---|---|
| `format` | varchar(20)? | check in the 8 built-in format codes |
| `format_option_id` | uuid? | composite key (`company_id`, `format_option_id`) → `company_project_formats(company_id, id)` **on delete restrict** |
| `genre` | varchar(20)? | check in the 24 built-in genre codes |
| `genre_option_id` | uuid? | composite key (`company_id`, `genre_option_id`) → `company_project_genres(company_id, id)` **on delete restrict** |

Check constraints: `num_nonnulls(format, format_option_id) = 1` (a format is required, built-in or
the company's, never both); `num_nonnulls(genre, genre_option_id) <= 1`.

What the database enforces, and how:
- **Never free text:** the code columns accept only the built-in codes; the option columns accept
  only ids of option rows.
- **Never another company's option:** the composite key includes `company_id`, so a project of
  company A cannot reference company B's option even by a raw insert (SQLSTATE 23503). The API
  refuses it before that (`422`, the option does not exist in the current company's scope).
- **An option in use cannot be deleted:** `on delete restrict`. The delete action answers
  `409 option_in_use`; the database refuses it even if the action's check were removed.
- **Rename applies everywhere:** projects hold the id; the name is read when shown.

**Hidden options.** A hidden option is refused for a new project, and for changing a project's
format or genre to it (`422 option_hidden`). A project that already has it keeps it: saving the
project with the same value is accepted, and the edit form shows it (marked "hidden") as the
current choice. Hidden options stay in the filters while any project uses them.

**API shape.**
- Request (create and `PATCH`): `format` is either `{"code": "series"}` or `{"optionId": "<uuid>"}`;
  `genre` the same, or `null`.
- Response: `format: {"code": "series"}` or `{"optionId": "…", "name": "Telenovela",
  "hidden": false}`; the web translates codes and shows names as typed.
- Filters: `filter[format]=series` or `filter[format]=<option uuid>`; the same for genre.
- `GET /api/v1/slate/options` (every member): the company's formats and genres (id, name, hidden).
  `GET /api/v1/slate/meta` keeps the built-in codes.
- Settings (owners and admins): `POST /api/v1/slate/options/{kind}` `{name}`,
  `PATCH /api/v1/slate/options/{kind}/{option}` `{name?, hidden?}`,
  `DELETE /api/v1/slate/options/{kind}/{option}` (`409 option_in_use` when any project, archived
  ones included, uses it). `kind` is `formats` or `genres`.
- Each response lists how many projects use the option, so the settings screen can show it and
  offer Hide instead of Delete.
- Deleting an unused option removes its row (it is configuration, not content, and nothing refers
  to it; the database's `restrict` is the proof that it is unused). The test proves that deleting
  one option removes exactly that row.

**Activity (company):** `slate.option_created`, `slate.option_renamed`, `slate.option_hidden`,
`slate.option_shown`, `slate.option_deleted`, each with `kind` (`format`, `genre`) and the option's
id; never the name.

**Sícala.** `search_projects` and `get_project` return labels, not codes: a built-in item in the
person's language, a company item as typed. `search_projects` accepts `format` as a label or code
of a built-in item, or a company item's name, matched exactly (no fuzzy matching, the old
platform's trap, inventory I2).

**Import (phase 8, recorded in `MIGRATION-PLAN.md` in the docs commit).** An old format or genre is
matched case-insensitively against the built-in EN labels and the Spanish words the old filter knew
(`W/src/views/SlateView.vue:15-46`). A value that matches nothing becomes a custom option of the
import company (one per distinct value, trimmed, case-folded for uniqueness) instead of going into
`notes`; the reconciliation report lists each option created and how many projects use it. Inventory
I4 item 3 is superseded.

**Personal data.** `company_project_formats.created_by` and `company_project_genres.created_by` in
`pii-map.md`; `name` under "Reviewed, not personal".

### A3. The settings screen

- **Where:** Company settings (`/company/settings`, owners and admins, P1-04), a new section
  "Project formats and genres" with two lists side by side (stacked on phones).
- **Each list:** the built-in items first, read-only, with their label in the current language
  (so a company sees what it already has); then the company's items: name, "used by N projects",
  Rename (inline), Hide or Show, and Delete only when N is 0 (a confirm dialog; with N > 0 the
  button is not shown and the row says "Hide it to stop offering it").
- **Add:** a field and "Add" under each list; the server's messages for a duplicate, a built-in
  name, the 50 limit.
- **Everywhere else:** the format and genre dropdowns (create, edit) show built-in items, then a
  divider, then the company's visible items; the filters show built-in items and every company item
  in use. Members, admins and owners see them; only owners and admins manage them.
- **Prototype coverage:** "Not in the prototype" (the row "Settings → project formats and genres"
  above).

### A4. Tests and break-reverts added

**Tests** (`tests/Feature/Slate/ProjectOptionsTest.php` and the tenancy suite):
- `an owner and an admin can add, rename, hide, show and delete an option; a member and an external cannot (403)`;
- `a name that equals a built-in label in English or Spanish is refused`;
- `two options with the same name in different case are refused; the same name in another company is accepted`;
- `the 51st option of a kind is refused`;
- `a project can use a built-in format or a company format, never both and never neither` (API and raw SQL: the check constraint);
- `a project can have no genre`;
- `a free-text format is refused` (API 422; raw SQL: the code check);
- **"eligible in every way but one":** `a project cannot use another company's format or genre` — same user, member of both companies, the option visible to them in company B, the project in company A: API 422, and a raw insert fails on the composite key (SQLSTATE 23503);
- `a hidden option is refused for a new project and for a change, and kept when the project is saved unchanged`;
- `an option in use cannot be deleted (409 option_in_use), including by an archived project`; `deleting an unused option removes exactly that row`;
- `the database refuses deleting an option in use even without the action's check` (raw SQL);
- `renaming an option changes the name on every project that uses it`;
- `filters accept a built-in code and an option id`;
- `option activity rows carry kind and id, never the name`;
- `company B cannot list, rename, hide or delete company A's options (404)` (tenancy suite);
- Sícala: `the tools return labels in the person's language and company names as typed`;
- web: `the dropdown lists built-in items then the company's visible items`; `the settings list offers Delete only for unused options`; axe on the settings section;
- e2e (`slate.spec.ts`): an owner adds a format "Telenovela" in Settings, creates a project with it, sees it in the filter, renames it and sees the new name on the project; Delete is not offered; Hide removes it from the create dialog but not from the project.

**Break-reverts (BR16–BR21):**

| # | Mutation | Expected failure |
|---|---|---|
| BR16 | Drop `company_id` from the projects' option foreign keys (a plain key on `id`) | `a project cannot use another company's format or genre` (raw insert) |
| BR17 | Option validation reads options without the company scope | the same test (API) |
| BR18 | `on delete restrict` → `on delete set null` | `the database refuses deleting an option in use …` |
| BR19 | Remove the `num_nonnulls(format, format_option_id) = 1` check | `… never both and never neither` |
| BR20 | Accept a hidden option for a new project | `a hidden option is refused …` |
| BR21 | Members may manage options | `… a member and an external cannot (403)` |

**Translation keys added (EN and ES):** `slate.format.other`, `slate.genre.other`,
`slate.options.title`, `.formats`, `.genres`, `.builtIn`, `.yours`, `.add`, `.name`, `.usedBy`,
`.rename`, `.hide`, `.show`, `.hidden`, `.delete`, `.deleteConfirm`, `.hideInstead`, `.empty`;
`errors.option_in_use`, `errors.option_hidden`, `errors.option_matches_builtin`;
`activity.event.slate.option_<created|renamed|hidden|shown|deleted>`.

**Sub-steps:** S1 gains the two option tables and the projects' option columns; S2 gains the
options API; S6 gains the settings section and the dropdowns. No new package, variable, image or CI
change.

---

## Rulings

Cleared to build on 2026-11-15 (Claude, with Pedram's rulings), subject to C1–C7 and to the C7
addendum being cleared first.

| Question | Ruling |
|---|---|
| P1 | A — the checklist in code |
| P2 | A, as changed by C7 — built-in format and genre codes plus company additions (addendum) |
| P3 | A — the most recently moved or created card first |
| P4 | A — the move names its `from` stage; the second gets `409 stage_conflict` |
| P5 | A — no ninth column; archive with restore (confirmed by Pedram as a difference from the prototype) |
| P6 | A — a project page with its own address; create in a dialog (confirmed by Pedram as a difference from the prototype) |
| P7 | A — externals see "Projects" with the empty state |
| P8 | A — `author_id`, the name read when shown |
| P9 | A — no comment edit |
| P10 | A — one request per filter change, up to 500 |
| P11 | A — sideways columns and the Move menu at phone width |
| P12 | A — native drag and drop, no package |
| P13 | A — TD-047 re-triggered to P2-06 |
| P14 | A — search in title, logline and tagline |

No new packages, variables, image or CI changes.

**Conditions:**
- **C1.** The prototype coverage table marks P5, P6, the projects list, phone "Move to…" and card
  order as "Partly" or "Not in the prototype" with the reason. *Done in this addendum's commit.*
- **C2.** A stage conflict (409) is shown to the person: a clear message and the card at its real
  stage, announced to screen readers; e2e covers it with two browser contexts.
- **C3.** A project page whose project is not in the current company, or is archived, has a
  designed state; switching company while on a project page goes to the board. *Designed above
  ("States of the project page").*
- **C4.** TD-052: both forms on all seven console pages, one shared mechanism, an e2e that enters
  the code and sees the list without a reload.
- **C5.** Live-ai: the project look-up joins the opt-in group; Pedram runs it before clearance.
- **C6.** These rulings appended here; Pedram's decisions of 2026-11-15 (six chunks; staging as its
  own phase before phase 5, decision A14; all twelve staging-triggered rows and the phase 3 and 4
  exits) recorded in the docs commit.
- **C7.** Formats and genres: a built-in list plus company additions (the addendum above).

**C2 and C4 tests added to the plan:**
- C2 e2e (`slate.spec.ts`, desktop): two browser contexts signed in as two members open the board;
  A moves a card to Financing; B, whose board still shows it in Packaging, drags it to Production:
  B sees the message, the card in Financing, and the live region's text; the activity log has one
  move. Web unit: `a conflict announces the real stage`.
- C4 web unit, for each of the seven pages: `loads once the code is accepted, without a reload` and
  `an expired pass brings back the code prompt, then reloads`; e2e (`admin.spec.ts`): enter the
  code, the Companies list is shown without a reload. Break-revert BR14 stays; BR22: `adminStore.read`
  ignores `second_factor_required` → the expired-pass test fails.

**The C7 addendum, cleared 2026-11-15:**
- Claude clears the storage design (A2) as written: two company option tables, the composite keys,
  the two check constraints, on delete restrict, hidden options, the API shape, activity events with
  ids only, the import rule.
- Pedram confirms the lists (A1) and the four choices as proposed: the English terms kept in
  Spanish; "Suspense"; "Policíaco"; Documentary kept as both a format and a genre.
