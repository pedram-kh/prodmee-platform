# P4 run 3 — Sícala in both doors, the run 2 walk fixes (V1–V3) and content lists (V4) (review)

Status: **on staging; walked 2026-12-08 (below); its fixes Z1–Z6 in `P4-walk-fixes-review.md`.** Branch `chunk/p4-run3` from `main` `210d9a5`.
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
- **Found by axe in the run 3 e2e (a run 2 fault):** on an offer row waiting for the writer, the
  deal-type label was red on the warning tint, 4.22:1 (under AA for small text). There it now takes the
  text colour (`OfferList.vue`); nothing moves. Run 2's e2e never checked a writer's story page with
  an offer waiting.
- **The first board at `969da43` was red** (kept: `.ch010-work/p4/r3-board1-969da43.txt`). Web: two
  shell specs lacked a mock for the writer's Sícala status (7 unhandled errors, every test passing; my
  earlier check read only the pass count). API: `ProjectWorkTest` read three activity rows without an
  ORDER BY and Postgres returned another order; ordered as the file's other activity checks
  (`ProjectDocumentsTest` had the same read of two rows, ordered too). No assertion changed; fixed in
  `6e92a93`; the board re-run is green.

## Tests and break-reverts

- API: `ContentListsTest` (7: the built-ins; add, rename, reorder, hide and show with activity; names
  validated and the limits; a non-admin 404 and an admin without the second factor refused; a hidden
  option not offered but kept and named; Discover's filters; V4e), `SicalaContentToolsTest` (7:
  doors; the Content door's own conversations, prompt and tools, and no company data to the model;
  proposals only; `content_open`; producer search without materials or the concept; producer
  proposals; an offer card's order), `ToolsTest` (the lists of tools per door), `ProjectToolsTest` F2
  (every card label has its place). The full API suite: **1680 passed**.
- Web: `adminContentLists.spec.ts` (4), `contentLists.spec.ts` (3), the store's Content door
  (`sicalaStore.spec.ts`), the panel's prefill link (`SicalaPanel.spec.ts`), the counter prefill
  (`writerDeals.spec.ts`, 2), term rows on a card (`ProposalCard.spec.ts`); the admin menu's seven
  items. The web suite: **597 passed**.
- e2e: `content-run3.spec.ts` (desktop English, phone Spanish): an admin adds a format, a writer uses
  it, the admin hides it (not offered, still named and kept); V2 measured (one line on desktop,
  stacked on a phone); the producer's Sícala searches, requests access and makes an offer (cards
  confirmed); V1 Grant green; the writer's Sícala reads the stories, proposes a logline (confirmed,
  saved) and opens the offer with the counter filled; V1 Accept green. `admin.spec.ts` expects seven
  Admin items (V4a).
- Break-reverts BR1–BR8, all caught (BR1 and BR7 at the second attempt, explained):
  `P4-run3-break-reverts.md`.

## Gate board

`P4-run3-gate-board.txt`: **19 of 19** at `6e92a93` (every gate `exit=0`; the API suite 1680 passed;
the web suite 597; end to end 77 passed in each language order, 18.5 and 19.3 minutes; the image smoke
test ran the two migrations, 14.86 and 1.92 ms in the first board). Full logs in
`.gate-board/2026-12-07T06-57-19Z` (local). The `e2e:dev` gate logged TD-112's development warning
twice.

## Screenshots

`P4-run3-screenshots/` (from the board's run; desktop English, phone Spanish): `p4r3-content-lists`
(V4), `p4r3-offer-form` (V2), `p4r3-sicala-company` (the producer's Sícala, the access card),
`p4r3-grant` (V1), `p4r3-sicala-content` (the writer's Sícala, the logline card), `p4r3-accept` (V1).

## CI, main, deploy

- CI green at `8b6409e` (all six jobs): https://github.com/pedram-kh/prodmee-platform/actions/runs/47774019084
- The guard: `CI run 47774019084 at 8b6409e1434f9cccc6413acd40e32ca46511bc27: success. Fast-forwarding
  main.` (`210d9a5..8b6409e`); the main checkout fetched, `0 0`.
- Deployed: https://github.com/pedram-kh/prodmee-platform/actions/runs/47778205920 (revision 15; both
  migrations DONE; 12 of 12 smoke checks).

## The walk list (about 35 minutes; staging https://dzcir7kfa8py8.cloudfront.net)

Two browsers side by side. Accounts as in run 2 (`docs/runbooks/staging.md`, all `@example.test`, the
fixed code): **Olivia** (owner, Lumen Pictures), **Leo** (member, Lumen), the writer from run 1 or 2.
Admin steps are yours as platform admin.

Left out because a test proves them: a non-admin reaching the lists (404, BR7); a hidden option sent
by the API (BR5, BR6); a writer tool in the company door or company data in the writer's context (BR1,
BR2); a gated material from the producer's search (BR3); a member making an offer through Sícala
(BR4); V4e's project fields (BR8).

**Platform admin (you)**
1. **V4:** the left menu's Admin has **Content lists** after Stories. Add a format (English and
   Spanish names). Rename a genre; move an option up; the console's Activity names each change.

**Writer (desktop, English)**
2. New story: the format list offers the one you added; save a story with it and publish it.

**Platform admin**
3. **V4:** hide that format: Hidden, In use.

**Writer**
4. A new story no longer offers it; the published story still shows its name and keeps it in its
   editor.

**Olivia (desktop, English)**
5. **V4:** Discover's format filter still lists the hidden format (a published story uses it).
6. **V2:** open a story's **Make an offer**: Exclusive and Window on one line, the hint under Window;
   close it.
7. **Run 3:** open Sícala on Content and ask it to find the writer's story by title; then to request
   access to it (the card shows the confidentiality note; Confirm); then to make an option offer
   (the card shows the terms; Confirm). The story page shows Requested and View your offer.

**Writer**
8. **V1:** the story's access request: **Grant** is green. Grant it.
9. **Run 3:** on My content, open Sícala: it lists only your conversations here (none of the Slate's
   ones). Ask about your stories and offers; ask it to tighten a logline (a card, old → new; Confirm:
   saved). Ask it to help counter Lumen's offer: **Open** takes you to the offer with the counter form
   filled; nothing is sent until you send it.
10. **V1:** in the offer room, **Accept** is green (Counter and Decline as before). Answer as you like.

**Leo (member, Lumen)**
11. Sícala on Content can search and request access, but offers no "make an offer" (owners and
    admins only).

**Nora's paused offer or any paused one**
12. **V3:** the under-option note reads that the offer stays paused while the story is under option and
    the company can withdraw it (no "reopens if the option lapses").

**Phone, Spanish**
13. The Content lists page, the offer form (Exclusive and Window stacked), and the writer's Sícala on
    the phone.

## Walk result (Pedram, 2026-12-08)

Steps 1–6, 8–14, 16–18 done on staging. Step 7 not set up by Pedram; step 15 not reported: both proved
with screenshots instead (Z6: a paused offer's note with the V3 wording; the writer's Sícala proposing a
logline change, old and new), in `P4-walk-fixes-screenshots/`. Findings Z1–Z5, fixed in
`P4-walk-fixes-review.md`.
