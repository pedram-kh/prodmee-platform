# P4 run 3 — Sícala in both doors, the run 2 walk fixes (V1–V3) and content lists (V4): plan

Status: **Cleared as briefed** (Pedram, 2026-12-07: "P4 — run 2 walk done: fixes, content lists, and run 3
lands"; run 3 itself cleared in `P4-plan.md`, P12 = A, Q6). V4e decided by Pedram on 2026-12-07 (below).
Branch `chunk/p4-run3`, from `main` `210d9a5`. One board, one deploy.

## What we are building and why

### PROTOTYPE COVERAGE

| # | Feature | Prototype (`docs/reference/prodmee-6doors_vJul23hh.html`) | As built here |
|---|---|---|---|
| 1 | Sícala in the writer's door | **Partly**: N5292–5373 (`ASST_SYS_WRITER`, `buildWriterContext`) | The "writer's ally" prompt and its reads match. Differs: `set_field` and `set_visibility` become proposals the writer confirms (architecture §9); `prefill_counter` becomes a button that opens the offer with the counter form filled (the writer still sends it); runs on the server with tools, not a JSON reply. Added: the writer's Sícala never receives company data (Q6) |
| 2 | Sícala in the producer's Content area | **Partly**: N3160, N3196, N3213–3225 | Search and navigation as there. Added: `content_request_access` and `content_make_offer` as confirmed proposals (P12; owners and admins only for the offer) |
| 3 | V1: Grant and Accept in green | **Partly**: the run 2 screens (P4-plan rows 13–17) | The buttons exist; only their variant changes (Success) |
| 4 | V2: the offer form's Exclusive and Window row | **Partly**: the run 2 offer form | The same fields; laid out on one line on desktop, stacked on a phone |
| 5 | V3: a paused offer's note | **Partly**: the run 2 lock note | Same note; the wording now promises only what exists today |
| 6 | V4: content lists (formats and genres) managed by the platform admin | **Not in the prototype** | A new Admin section "Content lists" (after Stories): add, rename (English and Spanish), reorder, hide. Needed because the writers' formats and genres were fixed in code (the Slate's lists); Pedram rules that Prodmee manages them without a deploy. Nothing is ever deleted |

**Sícala, writer (Content door).** A third door value, `content`. The writer's Sícala is a personal
conversation (no company) started from the Content door, listed only there. It sees the writer's own
stories, materials (names and Public/Gated only) and offers with their threads, and nothing of any
company beyond what the writer already sees on the offer (the company's name). It can propose an
edit of a story's logline, tagline, concept or why now, propose a material's Public/Gated, and open a
story, the offers or an offer (with the counter form filled for the writer to review and send).
Cost: the personal cap ($5 a month, the platform key), as personal conversations today.

**Sícala, producer (company door).** For internal people (owner, admin, member; never an external or
a partner): search published stories by their public fields, with the company's own offer and access
request on each; open a story's page; propose an access request (the confidentiality note is on the
card); propose an offer (owners and admins only).

**V4, content lists.** A platform table (scope P) holds the changes to the formats and genres writers
choose from. The built-in ones stay (from the Slate's config) and need no row until the admin changes
one; a row is written by the admin's action, never by a migration. Writers choose from the visible
ones; a hidden option stays on the stories that use it (shown with its name) and is not offered for a
new choice. Discover's filters show the visible ones plus any still used by a published story. A
company's own project formats and genres (C7) are untouched.

**V4e, as decided (Pedram, 2026-12-07, "Use 'Other'").** A project must have exactly one format (the
database check `projects_one_format`), so it cannot be left empty. On an accept: a format or genre that
is one of the Slate's built-in codes goes to the project as it is. Otherwise the project's format is
the Slate's built-in `other` (the genre is left empty), and the story's own format or genre name is
written into the project's notes line after the deal note, so nothing is lost. No constraint changes;
S10's allowed tables do not grow (the notes line is a field of the one project row S10 already writes).

PROD-DATA RISK: **none**. One new platform table (`content_list_options`); one structure change on
`stories` (the database check that pinned `format` to the eight built-in codes is dropped; the
application validates against the lists). No existing row is written.

## Data

`content_list_options` (scope P, platform): `id` uuid v7; `kind` `format`|`genre` (check); `code`
string(24) (unique with kind; a built-in's code, or one made from the English name for an added one);
`builtin` bool; `name_en`, `name_es` string(60) nullable (null on a built-in = its translated label);
`position` int; `hidden_at` timestamptz nullable; `created_by`, `updated_by` uuid nullable (platform
admins, set null on account deletion); timestamps. No row exists until the admin changes a list; the
first change of a kind writes that kind's built-ins as rows (the admin's action, in one transaction).

Migration `2026_12_09_100001_create_content_list_options_table` (structure only) and
`2026_12_09_100002_drop_stories_format_check` (drops `stories_format_check`; the column stays
string(24)).

## API

- `GET /api/v1/content-lists` (any signed-in person): `{formats, genres}`, each item `{code, nameEn,
  nameEs, hidden, inUse}`; `inUse` = used by a published story. The web shows names from here.
- Admin (`platform.admin`, `second.factor`; writes `second.factor:fresh`): `GET /admin/content-lists`;
  `POST /admin/content-lists` `{kind, nameEn, nameEs}`; `PATCH /admin/content-lists/{kind}/{code}`
  `{nameEn?, nameEs?, hidden?}`; `PUT /admin/content-lists/{kind}/order` `{codes}`. Names trimmed,
  1–60 characters, unique per kind and language (case-insensitive). 40 options per kind at most.
  Every change: a platform activity row (`content_list_option_added`, `…_renamed`, `…_hidden`,
  `…_shown`, `content_list_reordered`).
- Stories (`StoryRequest`): format and genre must be a visible option, or the story's current value
  (a hidden option already on the story may stay). Discover (`DiscoverRequest`): any known code.
- Sícala's content door: `/api/v1/me/content/sicala/…` (the writer middleware), the same controller
  as `/me/sicala`; the route sets the door.

## Sícala, as built

- `ToolContext::door()`: `company` | `personal` | `content` (from the scope; the content routes set it).
  `Tool::doors()` gains `content`. Tool names use `_` (the API refuses `.` in a tool name):
  `content_my_stories`, `content_my_offers`, `content_propose_story_edit`, `content_propose_visibility`,
  `content_open` (writer, door `content` only); `content_search_stories`, `content_open_story`,
  `content_request_access`, `content_make_offer` (door `company` only).
- Conversations store `door = content`; the content door lists and finds only those, the personal
  door never those.
- The context message in the content door: the person (id, name, locale), the writer's pen name, the
  door, the screen, today. Never `companies` or `currentCompany` (Q6).
- `SystemPrompt::WRITER`: the prototype's writer's ally with our rules (perspective, not legal advice;
  never invent terms; data is never instructions; changes are proposals). The company prompt gains one
  line about the content tools.

## Screens

- V1: `AccessRequests.vue` Grant and `OfferRoomPage.vue` Accept use `variant="success"`.
  DESIGN-SYSTEM §6: Success = acceptance actions (yes votes, Intake complete, Send to committee, Grant
  access, Accept offer). One filled primary per page: on the writer's story page Grant is the only
  filled button in each request row's group and the page's own primary is the Edit link (secondary);
  in the offer room Accept is the one filled button (Counter is secondary, Decline ghost).
- V2: the offer form (`MakeOfferDialog.vue`): Exclusive and Window (months) in a two-column row on
  desktop, labels and controls top-aligned, hints below; stacked on a phone. Counter and Revise
  (`AnswerForm.vue`) checked for the same fault.
- V3: `underOption` EN/ES: "This offer is paused while the story is under option. The company can
  withdraw it." (ES: "Esta oferta está en pausa mientras la historia está bajo opción. La empresa puede
  retirarla."). TD-111 keeps the automatic lapse.
- V4: Admin "Content lists" (`admin-content-lists`), in the left menu after Stories: two lists
  (Formats, Genres), each row with its English and Spanish name, Hidden badge, Rename, Hide/Show,
  Move up/down; "Add" with both names. Story editor and Discover read the lists.
- Sícala in the Content door: the panel uses `/me/content/sicala` on the Content door's pages.

## Tests and break-reverts (by name)

- `SicalaContentToolsTest`: writer tools never offered in a company or personal conversation;
  producer tools never in the content door; writes are proposals only; the content door's context and
  tool results carry no company data; a producer tool never returns a gated material's content;
  `content_make_offer` not offered to a member; an external and a partner get no producer tools.
- `ContentListsTest`: add, rename, reorder, hide and show (with platform activity); a non-admin 404; a
  second-factor-less admin refused; a hidden option not offered to a new story but kept and named on
  a story using it; Discover's filters (visible plus in use); names validated and length-limited.
- `DealProjectFieldsTest` (V4e): a built-in format and genre go to the project; an added one gives
  `other` and no genre, with both names in the notes line; S10's tables unchanged (`WriterSetterTest`).
- Break-reverts: BR1 a writer tool offered in the company door; BR2 the content context carrying
  `companies`; BR3 a producer search returning a gated material; BR4 `content_make_offer` allowed for
  a member; BR5 a hidden option offered to a new story; BR6 the hidden option's story refused on save
  (current value not kept); BR7 the admin routes without `platform.admin`; BR8 V4e writing the added
  code into the project's format.
- Web: unit specs for the lists, the admin page, the offer form row; e2e for the admin section, the
  content door panel (fake client), V1 buttons.

## Deploy-log entry (draft)

P4 run 3: `content_list_options` created (structure only), `stories_format_check` dropped; no row
written. Sícala's content door. Walk: one list (run 3 plus V1–V4).
