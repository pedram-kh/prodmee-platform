# P2-01 inventory — projects, the stage board, checklist, comments and links

Status: Read-only inventory · 2026-11-15 · Author: Claude Code · Branch `chunk/p2-01-projects` (from
`main` at `22415ba`, which matched `origin/main`)

PROD-DATA RISK: NONE — no environment exists; nothing was written. The prototype was rendered
offline for screenshots (every non-file request aborted; `P2-01-screenshots/prototype-*.png`).

Sources:
- the prototype `docs/reference/prodmee-slate-content-crew-ep_vJul23l.html` (vJul23; "line" below
  means a line of this file);
- the old platform under `content.prodmee/`, read-only (no `.env*` file opened). **A/** =
  `prodmee-slate-api/`, **W/** = `prodmee-slate-web/`, **M** =
  `A/database/migrations/2026_06_14_200000_create_slate_schema.php`;
- this repository at `22415ba`.

---

## Premises overturned

1. **The prototype has nine stages, not eight.** `STAGES` (1342–1352) ends with `archivado`
   "Archived / dropped" (#6b7686), and the board draws a column for it. The old platform has eight
   (`A/config/slate.php:8-17`), Sícala's prompt lists eight (2809), and the data model has eight.
   In the prototype, "archive" is a stage; D6 makes it a soft delete. The plan treats the ninth
   column as the archive (plan question).
2. **Neither the prototype nor the old platform has a list view.** The Slate is the board with a
   filter bar (prototype 1674–1692, 2376–2401; `W/src/views/SlateView.vue:93-118`). The list in D6
   is new.
3. **The one-pager is a modal in both,** not a page (prototype `openProject` 1734–1741;
   `W/src/components/ProjectModal.vue:20`, driven by `?project=<id>`). D6 calls it the project
   page.
4. **Nobody records who ticked a checklist item, or when.** Prototype `checkDone` is a map of
   booleans (`toggleCheck` 3527); the old table has no user column (M:117-125). D7 adds both.
5. **Externals can read and post "internal" comments in both.** The prototype shows the block to
   anyone who opens the one-pager (2490, 2696–2708). The old API lets any viewer post
   (`A/app/Http/Controllers/CommentController.php:14`) and returns comments and `notes` to externals
   (`A/app/Http/Resources/ProjectResource.php:39-46`), although the screen says "only visible to
   your team". Not an issue in P2-01 (externals see no project, D3); a rule for P2-02.
6. **Everything is a hard delete in both,** members included (prototype `deleteProject`
   1761–1762 behind `confirm()`; `A/app/Policies/ProjectPolicy.php:24-27`,
   `A/app/Http/Controllers/ProjectController.php:77-83`, M has no soft deletes). D6 replaces it with
   archive and restore, for owners and admins only.
7. **Stage moves have no concurrency control anywhere,** and the old platform has three write
   paths for the stage (`PUT /projects/{p}` PC:68-70, `POST /projects/{p}/stage` PC:85-95, Sícala
   `A/app/Services/Sicala.php:158`). D4 makes one action the only path.
8. **No order within a column in either.** The prototype keeps array order (a deal's project is
   `unshift`ed, 4467); the old one sorts by `created_at` (PC:29). No position column exists to
   import.
9. **Format, genre and budget are free strings on the old server**
   (`ProjectController.php:121-142`: nullable strings, no allowed list); only the selects restrict
   them. The prototype's seed holds values outside its own lists ('Series · Drama', '$$$'), kept by
   the pickers as extra options (1363–1392) and migrated by `TIER_MIGRATE` (6768). The import must
   map them (I4).
10. **The old web has no way to add a link.** `linkLabel`, `linkUrl`, `addLink` exist but no
    template uses them (`ProjectModal.vue:24-25, 165-167`); links come only from the seeder. The
    prototype does have add and remove (2299–2342).
11. **No Slate strings are translated anywhere.** The prototype's Slate is English only (its one
    dictionary is inside the embedded EP app, 5079); the old platform has no i18n. Every EN and ES
    key in this chunk is new.
12. **"Ten staging-triggered tech-debt rows" is twelve.** Rows whose trigger names the Staging
    chunk: TD-004, 007, 009, 010, 013, 016, 019, 023, 027, 037, 045, 046. Five say "(end of phase
    2)" (004, 007, 009, 010 in the body; 013 in the index). The docs commit updates all twelve.
13. **Phases 3 and 4 also end "on staging"** (`PHASES.md` exits of phases 3–7). With staging
    started "before phase 5 at the latest", those exits change too (plan, docs commit).
14. **TD-052 is not one page:** all seven console pages load in `onMounted` and drop a refused
    answer silently, and a second variant appears when the 12-hour pass expires on an open page
    (I6).

---

## I1. The prototype's Slate door for this chunk

Screenshots (offline render): `P2-01-screenshots/prototype-board.png`, `prototype-board-phone.png`,
`prototype-project.png`, `prototype-project-checklist-comments.png`, `prototype-new-project.png`,
`prototype-edit-project.png`.

### Stages

| Item | Lines | Detail |
|---|---|---|
| `STAGES` | 1342–1352 | `idea` Idea #6b8299 · `desarrollo` Development #5599dd · `empaquetado` Packaging #ccbb44 · `financiacion` Financing #d98a44 · `preproduccion` Pre-production #8a86e0 · `produccion` Production #3fb6c9 · `postproduccion` Post-production #46c0a0 · `delivered` Delivered #5fcf6f · `archivado` Archived / dropped #6b7686 |
| `stageById` | 1353 | An unknown id falls back to `idea` |

### Project fields

| Item | Lines | Detail |
|---|---|---|
| Seed projects p1–p5 | 1432–1446 | All: `id, title, format, genre, logline, stage, origin, tier, companyId, coCompanies[], members[], collaborators[], notes`. p1 also: `shareToken, files[], links[{id,label,url}], coverImage, tagline, concept, whyNow, references, participants, language, episodes, territory, packaging, comments[{id,authorId,author,text,ts}]` |
| Formats | 1354–1372 | Series, Film, Vertical, Reality, Docuseries, Docufollow, Documentary; default Series; filter by regex (`FORMAT_FILTERS`); an unknown legacy value is kept as an extra option |
| Genres | 1373–1383 | 23 (Action … Western), "—" for none; a custom value is kept |
| Budgets (`tier`) | 1384–1392 | `$0–1M`, `$1–3M`, `$3–5M`, `$5–10M`, `$10–20M`, `$20M+`; default the first; `TIER_MIGRATE` (6768) maps the old `$`…`$$$$$` |
| Origin | 1813–1815, 2963, 4461 | `interno` (Internal, own idea), `externo` (External, brought by collaborator), `content` (only from a Content deal, 4452–4468) |
| Later-phase keys | 2963, 4460–4466 | `shortlist, prepro, preproDocs, production, distribution, post, delivery, budgetPlan, decks, scripts, bible, budgetDocs, files, greenlight, storyId` (not P2-01) |
| Visibility | 1470–1488 | `visibleProjects()`: externals see projects listing them as collaborators; admins see the company's (owned or co-produced); members only projects listing them (P2-02) |

### The board

| Item | Lines | Detail |
|---|---|---|
| Topbar | 1674–1681 | "Development slate", role pill, "N projects" chip, "New project" (not for externals); none visible: "No projects assigned to you" |
| `viewBoard` | 1683–1692 | One column per stage: dot, upper-case label, count of filtered projects; empty column "— Empty —" |
| `cardHTML` | 1694–1715 | Optional cover; format; title; tagline (else logline, two lines); footer: up to 4 avatars + "+N" (members red, externals grey), owner company (only under "All companies"), `Coprod` badge, budget tier, shared-link icon; checklist bar and % when at least one item is done |
| Drag and drop | 1697, 2143–2167 | Native HTML5: `draggable` only for non-externals; `onDragStart` (`effectAllowed='move'`, `setData('text/plain', id)`, `.dragging`); `onColOver` (`.dropping`); `onColDrop` → `moveProjectStage`; `onDragEnd` suppresses the click for 80 ms; `cardClick` opens the project |
| `moveProjectStage` | 2169–2173 | Externals return; same stage is a no-op; sets the stage, saves, re-renders. No order, history or confirm |
| Board CSS | 95–112, 545–548, 586–606 | Flex row; column `min-width:256px`; `.dragging` opacity .4; `.col.dropping` red border and glow; `.card-prog` |
| Phone | 703–726, 91 | Under 760px: columns `min-width:240px`, the board scrolls sideways (`.content{overflow:auto}`), the sidebar is a drawer. **No touch dragging** (`prototype-board-phone.png`) |
| Externals | 1587–1595 | "Your projects", a green banner, a flat list of cards; none: "You do not have access to any project yet" |

### Filters and search (on the board; there is no list)

| Item | Lines | Detail |
|---|---|---|
| State | 2345–2346, 2403 | `{q, format, genre, origin, tier, coprod, people[]}`; `clearFilters` |
| `matchProject` | 2347–2360 | format by regex; genre and tier exact; origin (missing = internal); co-prod from `collaborators.length > 0`; people: every selected person on the project |
| Search | 2361–2364 | `q` in title or genre, case-insensitive |
| `filterBar` | 2376–2401 | "Search by name…", All formats, All genres, Any origin, Any budget, Co-prod: all, People (admins only), Clear, "N shown" |
| People menu | 2404–2443 | "Projects **all** of the selected people can see", internal and external sections |
| Refresh | 2444–2453 | Redraws `#boardHost` only; empty: "No matches" |

### Create and edit

| Item | Lines | Detail |
|---|---|---|
| `openNew` | 1797–1818 | Modal "New project / Add to slate": Title (autofocus), Logline, Format, Genre, Origin, Budget; banner "you and your company admins will have access" |
| `createProject` | 1819–1827 | Title required (nothing else); stage `idea`; company = active; creator added to members; opens the one-pager |
| `openEdit` | 2532–2615 | Title; Auto-fill (P2-03); Cover (P2-03, 2547–2554); Tagline, Logline, Format, Genre, Language, Episodes / runtime, Territory, Owner company, Co-producing companies (P2-02, 2566–2571), Origin, Budget tier, stage pills (2578–2579, saved at once by `setStage` 1755), Concept, Why now, References (comma-separated), Cast & talent (`participants`), Packaging & production, Internal notes; files and depth blocks (later chunks); Project access (P2-02, 2596–2605); footer DELETE, "View one-pager", "Save changes" |
| `readEditFields` / `saveProject` | 2617–2631, 1756–1760 | Trimmed; blank title kept as before; no other validation |

### The project page (one-pager)

| Item | Lines | Detail |
|---|---|---|
| `openProject` | 1734–1741 | A wide modal: `onePagerHTML(p, {internal: not external, edit: admin or member})` |
| Toolbar | 2476–2489 | Greenlight (phase 3), **Edit**, Share (P2-04), Executive Producer (phase 6), close, "Ask Sícala (n docs)" (P2-03) |
| Hero and body | 2490–2529 | Cover or gradient; eyebrow: format (+ "· CO-PRODUCTION" when `externo`), stage badge, owner × co-producers; tagline as the hook; The concept; Why now / References; Cast & talent / Format (genre, language, episodes, territory); Packaging & production; internal strip: Stage, Budget, Internal notes |
| In P2-01 | 2513, 2523, 2526 | `checklistBlock`, `linksBlock` (when there are links), `commentsBlock` |
| Not in P2-01 | 2514–2525 | Budget panel, talent shortlist, pre-production, production, post and delivery buckets (P2-05); files, decks, scripts, bible, budget documents (P2-03) |

### Checklist, comments, links, delete

| Item | Lines | Detail |
|---|---|---|
| `CHECKLIST` | 3481–3498 | 27 items in six phases (keys and labels in I2; identical to the old platform's) |
| `checklistBlock` | 3499–3526 | Collapsible, summary "x/27 · y%"; ticking only for admins and members |
| `toggleCheck` | 3527 | Flips the boolean; no person, no time; fixed list, not tied to stage |
| `commentsBlock` | 2696–2708 | "Internal comments · n", "Only visible to your team — never shown on the shared client link.", textarea, Post |
| `commentsListHTML` | 2679–2695 | Newest first; initials, name (a copy), time ("25 May, 14:03", English months), text; ✕ for an admin or the author |
| `addComment` / `removeComment` | 2709–2727 | Empty text ignored; no edit; the remove permission is in the UI only |
| `linksBlock` | 2299–2318 | Label (or URL), host, new tab with `rel=noopener`; ✕ in edit; add row "Label (e.g. Trailer)" and "https://…" |
| `addLink` / `removeLink` | 2333–2342 | URL required, label optional, `https://` added when there is no scheme; no edit, no reorder |
| `deleteProject` | 1761–1762, 2610 | `confirm('Delete this project from the slate?')`, then removed from the array |

### Sícala, navigation and roles

| Item | Lines | Detail |
|---|---|---|
| Project actions | 2756–2770, 2809 | `create_project`, `move_stage`, `set_field`, `add_comment`, `set_checklist`, `add_member`, `remove_member`, `add_collaborator`, `set_project_company` (all write: P2-06) |
| Context | 2840–2875 | Every visible project with every one-pager field, links, people, checklist done/total/pending, plus later data; the team; permissions |
| Resolvers | 2882–2884 | Project by id, exact title or substring; stage by id, label or substring |
| Externals | 2900–2904 | "Read-only access — changes need an admin/member." |
| Sidebar | 1509–1531 | Feed, Content, **Slate** (the default view, 1495), Sales, Team, Share, My profile, Messages, Settings |
| Roles | 1414–1429, 1468–1475, 1677, 1739, 2686, 2397 | Create, edit, move, tick, links, delete: admin and member; comment delete: admin or author; people filter: admin only; externals read-only on their projects (they can comment) |

**Prototype coverage (for the plan):**

| Feature or screen | Coverage | Basis |
|---|---|---|
| Board with eight stage columns and counts | In the prototype | 1683–1692; the ninth column (`archivado`) becomes the archive |
| Card | Partly | 1694–1715. Built: format, title, tagline or logline, budget, checklist bar. Later: cover (P2-03), people and Coprod (P2-02), shared icon (P2-04) |
| Drag a card to another stage | In the prototype | 2143–2173 (mouse only) |
| Move by keyboard, screen-reader announcements, move menu | Not in the prototype | D5; also the touch path |
| Board at phone width | Partly | 703–726 (sideways scroll, no touch drag) |
| Filter bar and search | Partly | 2345–2453. Built: search, format, genre, origin, budget. Later: co-prod and people (P2-02) |
| Projects list | Not in the prototype | D6 |
| Create | In the prototype | 1797–1827 |
| Edit | Partly | 2532–2631, without cover, auto-fill, owner company, co-producers, access, files and depth blocks |
| One-pager | Partly | 2476–2529, as a page, without the later toolbar buttons and blocks |
| Checklist | Partly | 3481–3527; adds who and when |
| Comments | Partly | 2679–2727; delete enforced by the server |
| Links | In the prototype | 2299–2342 |
| Archive and restore | Partly | Prototype: hard delete (1761) and an "Archived / dropped" stage (1351) |
| Sícala read tools and current project | Partly | 2840–2884 (context dump and write actions); here two read tools |
| Activity for stage moves | Not in the prototype | D4 |

---

## I2. The old platform's projects

### Schema (M; bigint ids; no indexes beyond PK and `share_token` unique; no later alteration)

| Table | Lines | Columns |
|---|---|---|
| `projects` | M:33-55 | `title` string; `logline`, `tagline` text?; `format` string default `'Series'`; `genre` string?; `stage` string default `'idea'`; `origin` string default `'interno'`; `tier`, `language`, `episodes`, `territory` string?; `concept`, `why_now`, `references_text`, `participants`, `packaging`, `notes` text?; `cover_key` string?; `share_token` string? unique; timestamps. **No `created_by`, no position, no soft delete** |
| `project_user` | M:57-65 | `project_id`, `user_id` (cascade), `relation` default `member` (`member`, `external`), unique pair |
| `comments` | M:87-94 | `project_id` (cascade), `user_id?` (null on delete), `author_name` (not null), `body` text, timestamps |
| `project_links` | M:109-115 | `project_id` (cascade), `label?`, `url` string(255), timestamps; no position |
| `project_checklist` | M:117-125 | "Sparse … a row exists only for toggled items": `project_id`, `item_id`, `done` default false, timestamps, unique pair; **no user** |

### Behaviour

| Item | Path:line | Detail |
|---|---|---|
| Routes | `A/routes/api.php:41-48, 63-67` | `GET/POST /projects`, `GET/PUT/DELETE /projects/{p}`, `POST /projects/{p}/stage`, access attach/detach, `POST/DELETE` comments, `POST` checklist, `POST/DELETE` links; `GET /meta` (37) |
| Visibility | `A/app/Models/Project.php:18-42` | Admin sees all; others need a `project_user` row whose `relation` matches their global role |
| Policy | `A/app/Policies/ProjectPolicy.php:10-32` | view: visible; update and delete: admin or member and visible; create: admin or member |
| Validation | `ProjectController.php:121-142` | title required max 255; format, genre, tier, language, episodes, territory nullable strings max 255, no list; stage in config; origin `interno`/`externo`; text fields no max; camelCase keys (17-23: `whyNow`, `references` → `references_text`) |
| Stage move | `ProjectController.php:85-95` | Validated against the stage ids; no lock, no history |
| Checklist | `A/app/Http/Controllers/ChecklistController.php:13-27` | `firstOrNew(item_id)`; without `done` the server flips it (22-24); the web always sends `done` (`W/src/stores/slate.js:81-84`) |
| Comments | `CommentController.php:12-42` | Post needs only view; `author_name` copied from the user (18-22); delete by admin or author, with no view check (33-42); newest first (`Project.php:66`) |
| Links | `A/app/Http/Controllers/LinkController.php:12-37` | label ≤ 255; url required ≤ 2048 (column is 255); `https://` prepended when there is no scheme (20-23); delete checks the link's project |
| Resource | `ProjectResource.php:14-75` | All fields, `coverUrl`, `shareToken`, people, links (raw model), comments `{id, authorId, author, text, ts}`, `checkDone` map and `{done, total, pct}` |
| Card order | `ProjectController.php:29`; `W/src/stores/slate.js:48` | `latest()`; new projects first |

**Stages, lists and checklist** (`A/config/slate.php`; served by `MetaController.php:12-21`):
- Stages (8-17): the prototype's first eight, same ids, labels and colours, English only.
- Formats (28): the prototype's seven. Genres (30-34): the same 23. Budgets (36): the same six.
- Checklist (38-78), 27 items, identical to the prototype's `CHECKLIST` (3481–3498):

| Phase | Lines | Keys: labels |
|---|---|---|
| Development | 39-45 | `dev_deck` Deck · `dev_bible` Bible · `dev_script` Script / pilot · `dev_rights` Rights / option / chain of title · `dev_pkg` Packaging (showrunner/director + talent) |
| Financing | 46-52 | `fin_topsheet` Preliminary budget (top-sheet) · `fin_budget` Detailed budget / line budget · `fin_plan` Financing plan (incentives, co-pro) · `fin_deal` Platform / network deal · `fin_green` Greenlight |
| Pre-production | 53-60 | `pre_cast` Cast · `pre_crew` Crew + HODs · `pre_loc` Locations + permits · `pre_equip` Equipment · `pre_sched` Breakdown & shooting schedule · `pre_legal` Contracts / clearances / E&O |
| Production | 61-64 | `prod_shoot` Principal photography · `prod_dailies` Dailies / continuity |
| Post-production | 65-73 | `post_edit` Editing · `post_sound` Sound & mix · `post_music` Music / score · `post_color` Color · `post_vfx` VFX / titles · `post_deliver` QC & deliverables / localization · `post_mkt` Marketing (key art, trailer) |
| Delivery | 74-77 | `del_screen` Screening · `del_dist` Distribution / festivals / release |

### Web

| Screen | Path:line | Detail |
|---|---|---|
| Board | `W/src/views/SlateView.vue:93-118` | A column per stage: dot, label, count, "— Empty —" |
| Drag and drop | `SlateView.vue:54-67, 99-100`; `W/package.json:11-22` | Native HTML5, no library; same-stage drop skipped; failure toast "Could not move project." |
| Phone move | `W/src/components/ProjectCard.vue:59-65, 71-78` | "Touch fallback: dragging can't work on phones": a stage `<select>` on each card at ≤ 760px |
| Card | `ProjectCard.vue:41-57` | Format, title, tagline or logline, 4 avatars + N, Coprod, tier, progress bar once one item is done |
| Filters | `W/src/components/FilterBar.vue:28-59`; `SlateView.vue:15-46` | Search (title and genre), format (regex, also Spanish words), genre, origin, budget, co-prod, people (AND) |
| Project modal | `ProjectModal.vue:20, 30-53` | View, edit and new modes in one modal by query string |
| One-pager | `W/src/components/OnePager.vue:28-95` | Hero, hook, concept, why now, references split on commas, cast, format list, packaging, internal block |
| Create | `ProjectModal.vue:198-217, 81-98` | Title, logline, format, genre, origin, budget; then edit mode |
| Edit | `ProjectModal.vue:277-349, 113-129` | Auto-fill, all fields, stage pills (save at once), files, access chips, delete behind `confirm()` |

### Sícala and tests

- Prompt actions and context: `A/app/Services/Sicala.php:19-103` (every visible project with every
  field; **every user in the system by name and role**, 71-72). Execution 111-248: fuzzy project
  and stage resolution (336-373), `create_project` skips validation (125-149), `set_field` writes
  any value (185-194). Externals refused (`A/app/Http/Controllers/AiController.php:26`).
- Tests: `A/tests/Feature/ApiFlowTest.php` (`test_member_only_sees_assigned_projects` 80,
  `test_admin_can_move_project_stage` 107, and five on files, Sícala and shares). **None** for
  comments, links, checklist, project create, update or delete.

### Worth keeping

Sparse checklist rows with a unique (project, item); one stage-move endpoint validated against the
list; a touch path that is not dragging; `https://` normalisation for links; the people filter's
AND rule (P2-02); constants served to the web from one place; the creator recorded (here
`created_by`; P2-02 decides whether the creator becomes a project member).

---

## I3. Differences, and which wins

| Field or rule | Prototype | Old platform | Data model (§6) | Proposed |
|---|---|---|---|---|
| Stage ids | Spanish, 9 (with `archivado`) | Spanish, 8 | English, 8 | **Data model** (English codes; the importer maps). `archivado` → the archive (soft delete), not a stage |
| Stage labels | English only | English only | — | EN and ES translations, same colours as tokens |
| `format` | Picklist of 7, legacy free text kept | Free string, default `Series` | `format` (not null) | **Code from the 7** (`series`, `film`, `vertical`, `reality`, `docuseries`, `docufollow`, `documentary`), required, check constraint; translated |
| `genre` | Picklist of 23, custom kept | Free string | `genre?` | **Code from the 23**, nullable, check constraint; translated (plan question: codes vs free text) |
| `tier` | 6 bands | Free string | `budget_tier?` | **`budget_tier?` code** (`0_1m`, `1_3m`, `3_5m`, `5_10m`, `10_20m`, `20m_plus`); labels formatted, not translated |
| `origin` | `interno`, `externo`, `content` | `interno`, `externo` | `internal`, `external`, `content` | **Data model**; the API accepts `internal` and `external` only (`content` is phase 4's) |
| `language`, `episodes`, `territory` | Free text | Free strings ≤ 255 | `?` | **Free text**, nullable, ≤ 120 (import keeps the old values; no list exists in either) |
| `logline`, `tagline`, `concept`, `why_now`, `references_text`, `participants`, `packaging`, `notes` | Free text | text, no max | `?` | Text with maximum lengths (plan) |
| `cover_file_id`, `story_id` | `coverImage`, `storyId` | `cover_key` | `?` | **Not built** (P2-03, phase 4) |
| `created_by` | — | — | `created_by` | Built (`→ users`, null on delete) |
| Card order | Array order | `created_at` desc | none | Plan question (recommended: last moved first, `stage_changed_at`) |
| Delete | Hard, `confirm()` | Hard; members too | soft delete on projects | **Archive (`deleted_at`) and restore, owners and admins** |
| Checklist storage | Map of booleans | Sparse rows, no user | `checklist_templates` (C, optional `company_id`), `checklist_template_items`, `project_checklist_items` (`item_key, done, done_by?, done_at?`) | **Default checklist as code** (27 items); `project_checklist_items` sparse, with `done_by?` and `done_at?`; the template tables not built (C-or-P rule; plan question) |
| Comment author | Name copied | `user_id?` + `author_name` | `author_id?`, `author_name` | **`author_id?`** with the name read from the account; `author_name` only for imported comments whose user is gone (plan question) |
| Comment edit and delete | Delete (UI-only check) | Delete by admin or author | — | Delete (soft) by the author, owners and admins; no edit (plan question) |
| Links | No order, no edit | No position | `label?, url, position` | `position` kept (append order); no reorder or edit in P2-01 |
| Stage paths | Drag, pills, Sícala | `PUT`, `/stage`, Sícala | — | **One action** (`MoveProjectStage`); `PUT` cannot change the stage |

---

## I4. What the phase 8 import needs from this design

`MIGRATION-PLAN.md` §3 and `03-DATA-MODEL.md` §14 already list the mappings; nothing here blocks
them, provided:

1. **Stage codes map one to one:** `idea`→`idea`, `desarrollo`→`development`,
   `empaquetado`→`packaging`, `financiacion`→`financing`, `preproduccion`→`preproduction`,
   `produccion`→`production`, `postproduccion`→`postproduction`, `delivered`→`delivered`. The old
   platform has no `archivado`, so the archive (soft delete) is never needed on import.
2. **Origin:** `interno`→`internal`, `externo`→`external`.
3. **Format, genre and budget** are free strings in the old database. If the new columns are codes
   (I3), the import needs a mapping table for each, case-insensitive on the English labels (and the
   Spanish words the old filter recognises, `W/src/views/SlateView.vue:15-46`). A value that maps to
   nothing must not be lost: the import writes it into `notes` with a prefix and lists it in the
   reconciliation report. This is a phase 8 cost of choosing codes; free text would have none, but
   would not translate. Plan question.
4. **Field lengths:** old `logline`, `tagline` and the long fields are unbounded text. Limits chosen
   now must be checked against the old data before cutover (a dry-run count of values over the
   limit). The plan's limits are generous for this reason.
5. **Checklist:** the item keys are the same 27 (`project_checklist.item_id` → `item_key`); old rows
   have no user, so `done_by` is null and `done_at` is the old `updated_at`.
6. **Comments:** old `comments.user_id` may be null (user deleted) while `author_name` holds the
   name. The design keeps a nullable `author_name` for exactly those rows.
7. **Links:** old `url` is ≤ 255 characters; old `label` ≤ 255. `position` is filled in the old
   `id` order.
8. **`created_by`** is null on import (the old table has none).
9. **Card order:** if it is `stage_changed_at`, the import sets it from the old `updated_at`.
10. **Ids:** every row gets a new UUIDv7 and a `legacy_id_map` row (phase 8).

---

## I5. Drag and drop

**Constraints in this repository:**
- **CSP** `style-src 'self'` and `script-src 'self'` (`web/vite.config.ts:18-33`). A library that
  writes `style` attributes into markup or inserts `<style>` elements is blocked in the production
  build. Setting `element.style` from script (CSSOM) is not governed by CSP. Vue's `:style` binding
  is allowed; static inline styles are not (`02-CONVENTIONS.md`, `vue/no-static-inline-styles`).
- **Design system:** tokens only (`tokens.css`), one breakpoint `@media (max-width: 760px)`
  (`useIsPhone.ts`), `Pm*` components first, Reka UI for menus; overlays checked with
  `expectOverlay`.
- **Accessibility:** "keyboard support on boards and modals" (`02-CONVENTIONS.md`), axe on every page
  in e2e.
- **Domain rule:** none on the web.

**Options:**

| Option | Mouse | Touch | Keyboard and screen reader | CSP | New package |
|---|---|---|---|---|---|
| A. Native HTML5 drag and drop (as the prototype, 2143–2167, and the old web, `SlateView.vue:54-67`), plus our own keyboard mode and a "Move to…" menu | Yes | Not reliably (iOS and Android support is partial; the old web gave up: `ProjectCard.vue:59`) → the menu | Our own: focusable cards, a pick-up/move/drop mode, `aria-live` announcements, and the menu | Clean | None |
| B. Our own pointer-events drag (`setPointerCapture`) | Yes | Yes, but competes with sideways scrolling of the board on phones | Same as A | Clean (CSSOM transforms) | None |
| C. SortableJS (or `vue-draggable-plus` over it) | Yes | Yes | None built in: the keyboard and announcements are ours anyway | Moves elements and sets `element.style` (CSSOM): to be proven under the production CSP | One (two with the Vue wrapper) |
| D. Atlassian Pragmatic drag and drop | Yes (native underneath) | As A | Guidance, not built in | To be proven | Several |

Whatever the option, the keyboard mode, the announcements and the touch path are ours: no candidate
provides them in a form that fits the design system. A library would buy only mouse dragging, which
the browser already has. **Recommendation: A** (no new package), with B kept in reserve if the walk
shows that a phone user expects to drag.

**At phone width** (proposal for the plan): the prototype's sideways-scrolling columns (703–726)
with scroll snapping and a stage strip to jump between columns; no touch dragging; each card has a
"Move" button opening a `PmMenu` of stages (the old platform's touch fallback, as a proper menu).

Playwright drives native drag and drop in Chromium (`locator.dragTo`), so the e2e can prove the drag
path, the keyboard path and the menu path separately.

---

## I6. TD-052: the cause, and every page with the pattern

**Cause (confirmed in the code).** Each admin page is the parent of `AdminGate`, not its child:
`AdminCompaniesPage.vue:77` renders `<AdminGate>` around its content. The page's own `onMounted`
(`AdminCompaniesPage.vue:51`) runs when the page mounts, whatever the gate shows. While the device
has not passed the second factor, the gate shows `CodeForm` (`AdminGate.vue:73-77`) and the list
request is refused (`403 second_factor_required`); `load` drops any answer that is not 200
(`AdminCompaniesPage.vue:46`). When the code is accepted, `CodeForm` emits `passed`
(`CodeForm.vue:27`), the store's status changes (`adminStore.ts:57`), the gate's `state` becomes
`open` (`AdminGate.vue:50`) and renders the slot (93), but nothing asks the page to load again.

**Every console page has the same pattern:**

| Page | Load on mount | A refused answer |
|---|---|---|
| `AdminCompaniesPage.vue` | 51 | Dropped (46): empty table |
| `AdminUsersPage.vue` | 30 | Dropped (26): empty table |
| `AdminActivityPage.vue` | 24 | Dropped (20): "empty" state shown, which is wrong |
| `AdminFlagsPage.vue` | 29 | Ignored (27): empty |
| `AdminUsagePage.vue` | 36 (and `shift`, 29–35) | Ignored (28): empty |
| `AdminCompanyPage.vue` | 37 | `company = null` (35): blank page with the generic title |
| `AdminUserPage.vue` | 39 | `user = null` (37): blank page |

**A second variant of the same pattern.** `AdminGate`'s `state` (45–51) calls `admin.passed()`
(`adminStore.ts:48-49`), which compares `verifiedUntil` with `new Date()`. A computed property does
not re-run when time passes, so after the 12-hour pass expires on an open page the gate stays
`open`. Every read then gets `403 second_factor_required` and is dropped silently (search, "load
more", the usage month arrows, opening a company). Writes are not affected: they go through
`admin.act` (`adminStore.ts:94-104`), which already asks for a code and retries.

**Not affected:** `SecondFactorSetup.vue` (25) loads the enrolment inside the gate; the step-up
dialog (`StepUpDialog.vue`) retries its action.

**Proposed fix (plan):** pages load through the gate, not beside it: the gate provides a
`useAdminReady(load)` hook that runs `load` when the gate opens (at once if it is already open, and
again after any later pass); every console read goes through one store function that, on
`second_factor_required`, marks this device as not passed, so the gate shows the code prompt and
reloads the page once it is accepted. Web tests: the list appears right after the code without a
refresh, for each page; an expired pass brings the prompt back and then the data.

---

## Repository facts the plan relies on

- Domain boundaries: a domain may use another only through its `Services` (`api/tests/ArchTest.php:12-31`).
  Slate therefore reads the current role from `App\Support\Tenancy\CurrentCompany::role()`
  (`CurrentCompany.php:42`), not from `Tenancy\Enums`.
- Activity events and their allowed properties: `api/app/Domain/Platform/Services/ActivityEvent.php`
  (the tool list `TOOLS` at line 51 gains the two Slate tools).
- Sícala tools are classes implementing `App\Domain\Sicala\Services\Tool` (example
  `api/app/Domain/Tenancy/Sicala/Tools/ListTeamMembers.php`); the context is
  `api/app/Domain/Sicala/Conversations/ContextBuilder.php:22-43`; the request carries `screen`
  (`SendMessageRequest.php:20`), set from the route name (`web/src/shared/sicala/SicalaPanel.vue:96`).
- Concurrency tests use two real connections (`api/tests/Feature/Concurrency/OwnerLockTest.php`).
- The doors: `web/src/shared/layout/useDoors.ts:11-14` (Slate = any active company membership,
  externals included); navigation `web/src/shared/layout/NavMenu.vue`.
- The personal-data map test: `api/tests/Feature/Platform/PersonalDataMapTest.php`.
