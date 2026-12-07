# P4 run 3 — Sícala in both doors, the run 2 walk fixes (V1–V3) and content lists (V4) (review)

Status: **built; board, CI, main and deploy below.** Branch `chunk/p4-run3` from `main` `210d9a5`.
Cleared: run 3 in `P4-plan.md` (P12 = A, Q6); the walk fixes and V4 by Pedram's "P4 — run 2 walk
done: fixes, content lists, and run 3 lands" (2026-12-07); V4e decided by Pedram ("Use 'Other'").
Plan: `P4-run3-plan.md`. PROD-DATA RISK: **none** (one new platform table; one database check dropped;
no row written).

## What we built and why

The writer gets their own Sícala in the Content door: it reads the writer's stories, materials and
offers (and nothing of any company beyond what the writer already sees on an offer), proposes changes
the writer confirms, and opens an offer with the counter form already filled, for the writer to review
and send. The producer's Sícala, in the company door, can now search the published stories, open one,
and propose an access request or an offer (owners and admins), each a card to confirm.

From the run 2 walk: Grant and Accept are green (V1); the offer form puts Exclusive and Window on one
line on desktop (V2); a paused offer's note now promises only what exists (V3). And V4: the formats
and genres writers choose from become **content lists** the platform admin manages under Admin →
Content lists (add, rename in English and Spanish, reorder, hide; nothing is ever deleted).

### PROTOTYPE COVERAGE (as built)

| # | Feature | Prototype (`docs/reference/prodmee-6doors_vJul23hh.html`) | As built |
|---|---|---|---|
| 1 | Sícala in the writer's door | **Partly**: N5292–5373 (`ASST_SYS_WRITER`, `buildWriterContext`) | The writer's-ally prompt and its reads match. Differs: `set_field` and `set_visibility` are proposals the writer confirms (cards); `prefill_counter` is an "Open" button that opens the offer room with the counter form filled (the writer sends it); it runs on the server with tools. Added: the writer's Sícala never receives company data (Q6): its context is the person, the pen name, the door, the screen and today |
| 2 | Sícala in the producer's Content area | **Partly**: N3160, N3196, N3213–3225 | Search and opening a story as there. Added: `content_request_access` (the card carries the confidentiality note) and `content_make_offer` (owners and admins) as confirmed proposals |
| 3 | V1 Grant and Accept in green | **Partly**: the run 2 screens | Only the variant changes (Success) |
| 4 | V2 the offer form's row | **Partly**: the run 2 offer form | Same fields; one line on desktop, stacked on a phone |
| 5 | V3 a paused offer's note | **Partly**: the run 2 lock note | Same note, true wording |
| 6 | V4 content lists | **Not in the prototype** | Admin → Content lists (after Stories). Needed because the writers' formats and genres were fixed in code; Pedram rules Prodmee manages them without a deploy |

## What shipped

### The API

- **Content lists (V4).** `content_list_options` (scope P; `kind`, `code`, `builtin`, `name_en`,
  `name_es`, `position`, `hidden_at`, `created_by`, `updated_by`). No row until the admin changes a
  list; the first change of a kind writes that kind's built-ins as rows inside the admin's own
  transaction (an advisory lock per kind). `GET /content-lists` for any signed-in person (`code`,
  `nameEn`, `nameEs`, `builtin`, `hidden`, `inUse`). Admin: `GET /admin/content-lists`; with a fresh
  second factor `POST /admin/content-lists` (`kind`, `nameEn`, `nameEs`), `PATCH
  /admin/content-lists/{kind}/{code}` (`nameEn?`, `nameEs?`, `hidden?`), `PUT
  /admin/content-lists/{kind}/order` (`codes`, every code once). Names trimmed, 1–60, unique per kind
  and language (case-insensitive); 40 options a kind; one must stay visible. Each change is a platform
  activity row (`content_list.option_added`, `…_renamed` with which names, `…_hidden`, `…_shown`,
  `content_list.reordered`), never a name in the row (ids and the kind).
- **Stories** accept a visible option or the story's own current one (`content.lists.not_offered`
  otherwise); `stories_format_check` dropped. **Discover** accepts any known code. Both checks run in
  `after()`, so the OpenAPI spec does not change with the lists' data (found by the contract test: the
  spec's enum came from the database at generation time).
- **V4e.** A deal's project takes a built-in format and genre as they are; otherwise the format is
  `other`, the genre empty, and the notes line gains "Format in Content: …" / "Genre in Content: …".
- **Sícala's Content door.** `/api/v1/me/content/sicala/…` (the writer middleware): the same
  controllers as `/me/sicala`; the route name sets the door. Conversations are personal rows with
  `door = content`; the content door lists only those, the personal door never those. `TurnRunner`
  uses the writer's prompt (`SystemPrompt::WRITER`); the context carries no company.
- **Nine tools** (`Content/Sicala/Tools/`): the writer's `content_my_stories`, `content_my_offers`,
  `content_propose_story_edit`, `content_propose_visibility`, `content_open` (Content door only); the
  producer's `content_search_stories`, `content_open_story`, `content_request_access`,
  `content_make_offer` (company door, internal people; the offer for owners and admins). Writes are
  proposals; they run through the existing actions after Confirm. The card order (`CardOrder`) gains
  the content keys; `terms.<label>` keeps the place of `terms`.

### The screens

- The shell shows Sícala on the Content door's pages for a writer, with the writer's own Sícala
  (`sicalaStore.setDoor`); no paperclip there. "Open" on an offer with a counter suggestion opens the
  offer room with the form filled (`?counter=1&termLabel=…&termValue=…&note=…`), read once.
- Admin → Content lists (`AdminContentListsPage.vue`), the seventh Admin item; the console's activity
  page names the list events.
- The story editor and Discover read the lists (`contentListsStore`, `useContentLabels`).
- V1 (`AccessRequests.vue`, `OfferRoomPage.vue`), V2 (`MakeOfferDialog.vue`), V3 (`underOption` EN/ES).
  DESIGN-SYSTEM §6, §11, §12 updated.

### Deviations and findings

- **Tool names use `_`, not `.`** (the plan's `content.*` names): the Anthropic API refuses a dot in
  a tool name. The names are otherwise as planned.
- **V4e's tests live in `ContentListsTest`** ("V4e: built-in codes go to the project; …"), not in a
  separate `DealProjectFieldsTest`; `WriterSetterTest` unchanged and green.
- **The admin change request is split** (`ContentListOptionRequest` to add, `ContentListChangeRequest`
  to rename or hide), so the generated client types PATCH's body with optional names.
- **The plan said Decline is "ghost" in the offer room**: it is the default (secondary) button, as
  run 2 built it; Accept is the one filled button. Nothing changed there.
- The full API suite once ran out of memory under a bare `php vendor/bin/pest`; the board's way
  (`composer test`) is the one recorded.

## Tests and break-reverts

(filled in below with the real outputs)

## Gate board

(filled in)

## Screenshots

(filled in)

## CI, main, deploy

(filled in)
