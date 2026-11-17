# P2-03 Documents, cover, auto-fill, Sícala attachments — review

Status: **Draft for Claude's review — walked by Pedram (2026-11-17), walk fixes `344a40e`, re-walk W1–W4 pending** · 2026-11-16 · Drafted by Claude Code · Branch
`chunk/p2-03-documents` (from `main` at `2df8149`), **not pushed**.

PROD-DATA RISK: NONE. No environment exists. One new, empty table (`project_documents`); additive
columns (`company_files.original_name`, `checksum`; `projects.cover_file_id`); `company_files`'
`declared_type` and `mime_type` widened to 100 characters; its collection check constraint replaced
by a wider one. No migration writes a row; every existing row stays valid.

## What we built and why

A project now has its documents:
- **The Documents panel** on the project page has five sections: Pitch deck, Scripts, Series bible,
  Budget and Files.
  - The people who manage the project upload, rename, reorder (up and down) and remove documents.
  - Everyone who may see a document opens it (PDF and images) or downloads it (everything else).
  - Each opening asks the API for a link that lasts 60 seconds.
- **What each person sees** is decided on the server, for lists, links and Sícala alike:
  - an external sees every section except Budget;
  - partners see everything;
  - nobody gets a link to a file they may not see.
- **Partners:**
  - a partner with edit uploads (the file belongs to the owner company) and removes only what its own people added;
  - a read partner only reads.
- **A cover** image shows as a strip on the board's card and as the one-pager's hero.
- **Auto-fill** on the edit page:
  - reads up to three documents (the pitch deck first) and suggests the fields that are still empty;
  - nothing is saved until the person saves;
  - it is for the owner company's own people only, and counts against the Sícala cap.
- **Sícala reads documents:**
  - "Discuss with Sícala" on one document, "Ask Sícala (N)" with up to five;
  - the message stores only a reference, and the document is read again, and the audience rule checked, at every turn;
  - what does not fit a turn is named to the person and to Sícala.
- **Uploaded documents are served as uploaded** and there is no virus scanner until the Staging phase (D5). So:
  - only listed types are accepted, and each file's content is checked against its type (first bytes at confirm, structure in the worker: PDF trailer, ZIP directory, no macros, no encryption);
  - files are always served with their checked type;
  - Word, PowerPoint, Excel and CSV files always download, never open in the browser.

### Prototype coverage (as built)

Lines are in `docs/reference/prodmee-slate-content-crew-ep_vJul23l.html` (vJul23).

| Feature or screen | Coverage | As built |
|---|---|---|
| Documents in five collections | Partly | **Matches** the edit form's Files, Pitch deck, Scripts, Series bible and Budget blocks (2586–2591; 2281–2298, 3351–3415, 3435–3477, 3529–3595): upload, open, download, remove, a label, append order. **Differs:** a panel on the project page; stored through the presigned upload (the prototype: data URLs in one JSON blob, 1401–1405); type, size and count limits and content checks (D3); move up and down (P14); audiences on the server (D6) |
| Labels ("Episode 1") | In the prototype | 3364, 3382, 3414, 3466; "Rename" on each row |
| "Client-visible" / "Internal" badges | Partly | Not shown (no share links until P2-04); the audience rule is enforced instead |
| Cover upload and remove | Partly | **Matches** 2547–2553, 2632–2638. **Differs (D8):** the image path, two variants (card 640 × 280 cover-cropped, hero within 1,600 × 900) |
| Cover on the card and the hero | In the prototype | Card strip (1701; 105–106) kept inside the card's geometry (G3's check, with the wider font); hero (2501; 447–448) |
| Cover from a PDF page; cropping | Not in this chunk | P2-06 |
| Auto-fill | Partly | **Matches** the button and status (2542–2546), three documents with the deck first (2646–2648, 2655), PDFs and images as blocks, spreadsheets as text (2655–2660), "Review and Save" (2677). **Differs (D9, C3, C6):** on the server, queued, with the platform or company key; only empty fields, format included; validated with the edit form's rules; counted against the cap; internal people only |
| "Discuss with assistant"; "Ask Sícala (N)" | Partly | **Matches** 2291, 3415–3431, 3467–3477, 3576–3595, 3720–3754, 2486. **Differs (D11):** a stored reference, the block built at every send; the audience rule at every send; Word and presentations never sent; at most five a message |
| The chat's paperclip; `place_file` | Not in this chunk | P2-06 |
| Versions; production buckets | Not in this chunk | P2-05 |
| Type allowlist, content checks, forced type and disposition, 60-second links | Not in the prototype | D3, D5, P7 |
| Audiences for documents; partner uploads through S7 | Not in the prototype | D6, D7 |
| Activity for documents and the cover | Not in the prototype | D15: six events, both logs for a partner |
| The cap; "not sent" notices; C1 budgets | Not in the prototype | D10, C1, C2 |

## Commits

On `chunk/p2-03-documents`, not pushed:

| SHA | Commit |
|---|---|
| `426f07f` | P2-03: inventory |
| `34e2cf8` | P2-03: rulings and plan |
| `c5d5605` | P2-03: plan rulings and conditions (C1–C8 answered) |
| `c40cf12` | S1 tenancy, pii and data-model rows; the document tables |
| `e53665e` | S2 documents in the upload pipeline (types, content checks, the ZIP reader, `<key>/original`, 60-second URLs) |
| `4e73288` | S3 project documents API (list, upload, confirm, URL, rename, move, remove; audiences; partners through S7; activity) |
| `49fa781` | S4 the project cover |
| `d2d4595` | S5 auto-fill (the `ai` queue, one-shot calls, C3, C6) |
| `62cff43` | S6 Sícala reads documents (references, C1, C2, C4, C5, the `documents.not_sent` event) |
| `ef4eca4` | S7 web: documents, cover, auto-fill, Sícala attachments |
| `2f765e9` | S8 e2e documents (desktop EN, phone ES) |
| `e71a4de` | The read-partner test checks the policy's answer (after BR7 survived; test only) |
| (next) | P2-03: review draft, break-reverts, gate board, walk list; tech debt, change log, 05-SECURITY (docs only) |

## Decisions, rulings and conditions, and how each was met

| Item | How it was met | Where |
|---|---|---|
| D2, P1 = A | Five collections on one storage collection `project_document`; the kind on the link | `config/prodmee/files.php`, `config/prodmee/slate.php` `documents.collections` |
| D3, P3 = A | Types per collection; 50 MB a document, 20 MB an image (per type, `maxBytesFor`); 20 a collection; no `.doc/.xls/.ppt` | `FileCollection`, `ManageDocuments`, `DocumentFilesTest`, `ProjectDocumentsTest` |
| D5 | Magic bytes at confirm (CSV: UTF-8 text with no NUL); the worker's structure check; `<key>/original`; forced type; `inline` only for PDF and images | `ConfirmUpload`, `DocumentChecker`, `Files::documentUrl` |
| D6, D17 | One rule, `ProjectAccess::seesDocuments`, behind the list, `find` (the URL) and `readable` (Sícala) | `ProjectDocuments`; tests "D6, D17" (API and Sícala) |
| D7, P16 = A | `manageDocuments` = `update`; partners write through S7; `added_as_company_id` from the grant; a partner removes only its own | `ProjectPolicy`, `ManageDocuments`; tenancy.md S7, X5b |
| D8, P9 = A | The cover through the image path; card and hero variants; a partner sets it, never removes it | `ProjectCover`, `ProjectCoverTest` |
| D9, D10, P5/P10/P11 = A | Queued job on `ai` (timeout 150, tries 1); the result in the cache 15 minutes; the company key or the platform key, as Sícala | `AutofillProject`, `Autofill`, `OneShot`; `config/horizon.php`, `config/queue.php` |
| D11, P12/P13 = A | `prodmee_document` references stored; `Attachments::expand` every turn; at most five a message; no detach | `Attachments`, `TurnRunner`, `SendMessageRequest` |
| D12 | Four live tests (PDF, image, auto-fill, C5) | `LiveAiTest`; Pedram runs the group (walk list) |
| D13 | The three migrations; composite foreign keys; checks | `DocumentsSchemaTest` |
| D14 | Soft removal; `files:prune` deletes after 30 days and keeps a file any live link or cover names | `referencedBy`; "D14" test, cover prune test |
| D15 | Six activity events, both logs for a partner | `ActivityEvent` |
| D16 a, P8 = A | No quota; TD-059 | `docs/tech-debt.md` |
| D16 b, P7 = A | Lists carry no URL; 60-second links on demand; stated in 05-SECURITY | `ProjectDocumentsController::url`; 05-SECURITY |
| P4 = A | XLSX read as text: shared strings and the first sheet's cells, plain PHP, 60,000 characters | `SpreadsheetText`; the DocumentBlocks XLSX test |
| P6 = A | Images in document collections kept as uploaded (decoded to prove the type) | `DocumentChecker::image` |
| P14, P15 = A | Move up and down; uploader names for the owner company's people only | `ProjectDocuments.vue`; `DocumentResource` |
| C1 | The budgets in `config/prodmee/sicala.php` `documents.*`; skipped, never cut; boundary tests | `DocumentBlocks`; `DocumentBlocksTest`; BR17–BR21 |
| C2 | Newest message first, within a message in the order attached; the rest as a note in place | `Attachments`; the C2 test |
| C3 | `autofill` policy: owner company, internal, on the project | `ProjectPolicy::autofill`; the C3 test |
| C4 | The partner's conversation, cap and usage in the partner's company | the C4 test |
| C5 | System prompt bullet; "Attached document: <name>" before every block in the user message; live test | `SystemPrompt`, `DocumentBlocks`; DocumentBlocks C5 test; `LiveAiTest` |
| C6 | Suggestions through `ProjectRequest`'s rules; codes only for format and genre; the run keyed to person, project and company | `Autofill::validated`; the C6 test |
| C7 | Every listed refusal with crafted fixtures; the macro check break-reverted | `ZipDirectory`; the C7 tests; BR16 |
| C8 | `MIGRATION-PLAN.md` v1.4 | `c40cf12` |

## Tests

API 935 tests (5,745 assertions); web 234 unit tests (50 files); e2e 32 passed and 4 skipped by
design, on the production build and on the dev server. New:
- `Feature/Documents/` Schema, ProjectDocuments, ProjectCover, Autofill, DocumentBlocks, SicalaDocuments;
- `Feature/Platform/DocumentFilesTest`;
- M15 and M16 in `MessagesApi.php` (the Messages API rules for document blocks);
- the stream contract's new event;
- four live tests (the `live-ai` group, opt-in);
- `web/src/doors/slate/documents.spec.ts` and additions to the Sícala specs;
- `web/e2e/slate-documents.spec.ts`.

Screenshots from the e2e run (desktop EN, phone ES): `P2-03-screenshots/` (60 documents, 61 Sícala
with a document, 62 edit with auto-fill and cover, 63 the card with its cover, 64 the external's
documents).

## Gate board

**Final: `P2-03-gate-board.txt`, at `e71a4de`, run at the commit with a clean tree** (the header
shows the SHA and no modified file): **19 of 19 commands exit 0** (I read every step's `exit=`).
- API: 935 tests (5,745 assertions), Larastan max with no errors, Pint, composer audit.
- Web: `npm ci`, typecheck, lint, format, 234 unit tests (50 files), i18n parity, npm audit.
- The contract check.
- e2e: 32 passed and 4 skipped by design on the production build; the same on the dev server.
- Web and image smoke tests; actionlint.

Full logs are in `.gate-board/2026-11-16T03-30-15Z`; the e2e runs are in
`web/test-results/runs/2026-11-16T03-31-32-510Z` and `…03-34-32-794Z-dev`.

Earlier board, kept verbatim: `P2-03-gate-board-run1.txt`, at `2f765e9` (S8, before BR7's test
change), also 19 of 19 (935 tests, 5,741 assertions).

While it was written, the new e2e spec failed in eight runs. Each is kept whole in
`web/test-results/runs/`, and every failure was in the spec, not the product:

| Run | Failure | Cause and change |
|---|---|---|
| `2026-11-16T03-02-08-564Z` | Strict mode: the row locator matched two elements | `[data-test^="document-"]` also matched the row's buttons; narrowed to `li[data-test^="document-"]` |
| `…03-02-49-007Z` | The new tab's URL was empty when read (`popup.url()` = `""`) | Read before the `noopener` tab committed its navigation; the spec now reads the link from the API's `/url` response |
| `…03-03-42-747Z` | Phone: "Send" click timed out after 60 s; a toast intercepted it | O1 |
| `…03-10-10-495Z` | Phone: four toasts did not close within 15 s (waiting for them) | O1 |
| `…03-11-38-429Z`, `…03-12-41-517Z` | The same, after moving the pointer away | O1 |
| `…03-14-54-410Z`, `…03-15-33-308Z` | The same, with a probe: pointer on the panel's header, focus in the textarea, the toasts still up | O1 diagnosed |

O1's diagnosis: the stack's `mouseenter` fired during a full-page review screenshot, and no
`mouseleave` followed. Passing the pointer over the stack and off it resumes the timers
(`…03-16-23-374Z`, passed). The product's toast code is unchanged. Since then the spec has been
green in four runs in a row (twice with screenshots on, then the board's two e2e steps).

## Break-reverts

`P2-03-break-reverts.md`: **21 mutations**.
- Mutations 1–15 are the plan's list; BR16 is C7's macro check; BR17–BR21 are C1's boundaries
  (24 MB, 100 pages, the image bytes, 60,000 characters, five blocks).
- At `2f765e9`, **20 of 21 made the named tests fail**, and every file reverted clean.
- **BR7 survived.** With `manageDocuments` allowing a read partner, the upload was still refused
  (403) by setter S7, which re-reads the grant and refuses a write under a read grant (P2-02 C2).
  The product held, but the test could not tell which layer refused.
- `e71a4de` (test only) makes the test also check the policy's answer: the list's `can` and the
  project's `can.manageDocuments`.
- **BR7 re-run at `e71a4de`: failed as expected**, reverted clean.

## Deviations and honest limits

1. **`company_files.declared_type` and `mime_type` widened to 100 characters.** The Office types
   (`application/vnd.openxmlformats-officedocument.wordprocessingml.document`, 71 characters) do not
   fit the 32 the column had. Structure only; no row changes.
2. **Only `company_files`' collection check was replaced.** The plan's clearance named both file
   tables, but documents and covers are company files; `user_files` keeps its check unchanged.
3. **A partner with edit sets the cover but never removes it** (`removeCover`). The plan said
   "who manages documents" for the cover; removal is kept to the owner company. A partner who sets
   a wrong cover replaces it.
4. **Auto-fill's error responses are not in the OpenAPI spec.** Scramble does not see the codes
   thrown by `OneShot` (`sicala_disabled` 403, `sicala_not_configured` 503, `sicala_cap_reached`
   422, `project_archived` 409); they are listed in the controller's docblock and tested.
5. **The "not sent" report is a stream event, `documents.not_sent`,** not a `documentsNotSent`
   field on the answer as C1 wrote: a turn's answer is the event stream. The event is in the shared
   contract (`contracts/sicala-stream-events.json`, type `list<object<string>>`) and both sides
   are tested against it.
6. **A stored PDF over Sícala's limits is kept, opened and downloaded, and never sent.** 50 MB and
   any page count are accepted for storage; over 100 pages, or 24 MB in a turn, the document is
   skipped and named.
7. **The C1 limits in the inventory were corrected** before the build (128 MB request; 600 pages,
   or 100 under a 1M context; 10 MB base64 and 8,000 px per image), as recorded in the plan's C1.
8. **A PDF whose page count cannot be read counts as 100 pages** (compressed object streams), so it
   is sent alone. Stated in C1; noted here because such a PDF never shares a turn.
9. **No Sícala tool changed.** `get_project` does not list documents; Sícala reads only what is
   attached. A tool to list or search a project's documents is not in D11.
10. **Cover URLs live 15 minutes after access ends, document URLs 60 seconds** (D16 b). Covers are
    images signed like photos; 05-SECURITY states both.
11. **The confirm step dispatches the worker after the commit** (`afterCommit`), so a partner's
    confirm inside setter S7 never runs the job within S7.

### Observations for Claude

- **O1. The toast stack can stay over the phone's Sícala composer.** `PmToaster` (P1-era) pauses
  every toast's 5-second close on `mouseenter` and resumes on `mouseleave`. On a phone the stack is
  full width over the composer. In e2e, a full-page screenshot fired the enter without the leave
  and the toasts stayed up for 60 seconds, covering "Send". A real tap on the stack has the same
  effect until the next tap elsewhere. Not changed: it is outside this chunk. The e2e spec passes
  the pointer over the stack and off it. Q-O1: A) pause only for a real hover (`pointerType ===
  'mouse'`, or `@media (hover: hover)`) in a small fix chunk; B) on the phone, lift the stack above
  an open Sícala panel's composer; C) leave as is.
- **O2. TD-057's trigger fired.** TD-057 (Markdown shown raw in Sícala) says "the next chunk that
  touches the Sícala panel"; S7 touched it (chips, document names, the notice). It was not in the
  plan and is not built. Q-O2: A) build it in P2-03 as a review fix; B) re-point it to P2-06; C) its
  own small chunk.

## Tech debt

- **TD-028** (no virus scanning): re-pointed to the Staging phase, with the mitigations built here.
- **TD-048** (Sícala attachments): closed; reading project documents is built (the paperclip upload is P2-06).
- **TD-050** (no `visibility` on files): closed; the audience rule in code (`seesDocuments`).
- **TD-059** (new): no total storage quota per company; trigger the Staging phase, or any company
  above 20 GB.
- **TD-007**: its wording corrected (`storage:cors` sets `POST` and `GET`, not `PUT`).

## Translation keys

`documents.*`, `cover.*`, `autofill.*`, `sicala.documents.*`, six activity events and their
collection names, the `autofill` usage feature, the rejection reasons; EN and ES, parity checked
by `npm run i18n:check` (on the board). API: `errors.*` for the new codes, `slate.validation.*` and
the attribute names, EN and ES (`ValidationMessagesTest`).

## Walk

`P2-03-walk.md`: owner, member, external, read partner and edit partner; desktop and phone; EN and
ES; a Sícala step for each changed ability (no tool class changed). Walked 2026-11-17; the walk
fixes and the re-walk list are below and at the end of the walk file.

## For clearance

- Q-O1 and Q-O2 were answered at the walk: O1 = A and B (W3), O2 = A (W4).
- Pedram walked at `3ff68af`; the live-ai group is not run (R2).
- Still open: Q-W5, and the re-walk of W1–W4 (`P2-03-walk.md`, end).
- Nothing is pushed until Claude clears it and Pedram says go.

---

# Walk and walk fixes

## Walk (Pedram, at `3ff68af`, 2026-11-17)

**Passed:** D1–D14, C1–C4, A1, A3, S1–S3, S5–S8, phone width, Spanish.
**Not walked:** A2 (covered by `AutofillTest`) and S4 (optional).
The record is in `P2-03-walk.md`.

**Rulings (Pedram, 2026-11-17):**
- **R1:** Word, PowerPoint and Excel are read by Sícala and auto-fill, as text only; Keynote stays
  stored only. This changes D3 and Q2, and ends P4's "first sheet only".
- **R2:** the live-ai group is not run for P2-03. The real-service evidence is the walk: S1, an
  image question, A1 and S8. The live tests stay in the repository. This changes D12.
- **R3:** the chat paperclip stays in P2-06.

## Walk fixes, `344a40e` (one code commit)

### W1 (R1): Word, PowerPoint and Excel read as text

`OfficeText` (`api/app/Domain/Platform/Documents/OfficeText.php`) replaces `SpreadsheetText`.

**No new package, extension or library.** I checked the production image before building:
`zlib`, `SimpleXML`, `xmlreader`, `dom` and libxml 2.9.14 are already in `prodmee-api:local`.

**What it reads:**
- Word: `word/document.xml`.
- PowerPoint: the slides in the presentation's order, from `ppt/presentation.xml`'s `sldIdLst`
  through its relationships, not the file names.
- Excel: the shared strings and every sheet, in the workbook's order, each named.
- Nothing else is opened: embedded images, macros, comments, headers, notes and external links
  (external relationship targets are dropped).

**Limits** (`config/prodmee/files.php` `office_text`):

| Limit | Value |
|---|---|
| Per part, once inflated | 8 MB |
| All parts, once inflated | 32 MB |
| Slides or sheets | 300 |
| XML depth | 64 |
| Time per file | 3 s |

A compression bomb stops at the cap, because `gzinflate` gets the cap as its maximum. A part whose
header understates its size is refused.

**XML handling:**
- `XMLReader` with `LIBXML_NONET`, and without `LIBXML_DTDLOAD` or `LIBXML_NOENT`.
- A part carrying `<!DOCTYPE` or `<!ENTITY` is refused before parsing, which covers XXE and
  billion laughs.
- Malformed XML is refused.

**Text cap:** the same 60,000 characters as CSV. Reading stops just past it, and the document is
skipped as `too_large`, never cut.

**Budgets and access:**
- Office files count in C1's total by their file size, and in the five-a-turn rule like any block.
- The audience rule is unchanged: an external still never gets a budget spreadsheet. The Sícala D6
  test now uses an XLSX.

**A file that cannot be read** is skipped with the new reason `unreadable` ("could not be read" /
"no se pudo leer"). It stays stored, opens and downloads.

**The interface:**
- `aiReadable` now includes Word and PowerPoint, so "Ask Sícala (N)", the Discuss icon and
  auto-fill's order include them.
- The "Not read" lines remain for Keynote and for files over a limit.
- The pitch deck's empty text now names only Keynote.

**Where:** at send time, as XLSX already was, not in the worker. Nothing new is stored, so no
column or migration is needed. The text block follows C5's "Attached document: <name>", exactly as
CSV does.

**Tests:**
- `OfficeTextTest`, 10 tests with crafted, deflated fixtures:
  - the parts that must not be opened;
  - slide order;
  - sheets;
  - the cap stop;
  - a bomb at the per-part cap, and at the total cap;
  - an understated header;
  - XXE, billion laughs and an external DTD;
  - depth 60 read and depth 70 refused;
  - malformed XML; too many sheets; the time limit; Keynote.
- `DocumentBlocksTest`: the three types sent as text; 60,000 characters sent and 60,001 skipped;
  `unreadable` with the file still stored; five a turn.
- `ProjectDocumentsTest`: `aiReadable` per kind.

### W2: the card's cover fades

A `mask-image` gradient on the strip's lower edge (opaque to 45%, transparent at the bottom), so it
fades into the card's own colour, hover included, on every width.

The geometry check (`expectCardFits`) still passes. The e2e spec checks the mask is set.

The refreshed screenshots are in `P2-03-screenshots/` (63 desktop and phone, 43 the board).

### W3: toasts on the phone

**`PmToaster`:**
- It pauses on `pointerenter` only when `pointerType` is `mouse`, and on focus only when the target
  is `:focus-visible` (keyboard).
- A tap or a pen never pauses it.
- Its distance from the bottom is `--pm-toaster-bottom` (default `--sp-7`).

**`SicalaPanel`:** on a phone, while it is open, it measures its composer (ResizeObserver) and sets
`--pm-toaster-bottom` so the stack sits above the composer. It resets on close.

**Found while building:** on a phone the panel is modal, so a tap on a toast counted as a tap
outside it and **closed Sícala** (the first e2e run of the fix,
`web/test-results/runs/2026-11-17T12-16-47-509Z`). `keepOpen` now ignores interactions on the toast
stack.

**Tests:**
- PmToaster: a touch or a pen does not pause the toasts.
- e2e phone:
  - the stack sits above the composer;
  - after a tap on a toast, the toasts still close on their own;
  - the panel stays open.

### W4 (TD-057): Sícala's replies formatted

`web/src/shared/sicala/formatReply.ts`, about 100 lines, no library.

**The order of work:**
1. `escapeHtml` escapes `& < > " '` in the whole reply first.
2. Then Markdown markers become `p`, `br`, `strong`, `em`, `code`, `pre`, `ul`, `ol` and `li`, none
   with an attribute.

**What it does with the rest:**
- Links are **not** rendered as links; a URL stays plain text.
- `#` headings show as a bold line.
- An unclosed code fence (a reply still streaming) runs to the end.
- Underscore italics only at word edges, so `snake_case` stays as written.

**Where it is used:** only the assistant's bubble, through `v-html`, with an
`eslint-disable vue/no-v-html` block and a comment naming the guarantee. The person's own messages
stay plain text.

**Tests:**
- `formatReply.spec.ts`, 15 tests: formatting, and ten payloads (script, img onerror, an attribute
  break-out, HTML inside bold, a code span and a code block, `javascript:` and https links,
  entities, style). Each output is parsed and every element checked against the allowed set with
  no attribute.
- `SicalaPanel.spec.ts`: a formatted reply, a hostile reply shown as text, nothing run, axe clean.

TD-057 closes.

### W5 (D5): the expired-link page (report only)

**What happens today:** after 60 seconds, the storage answers its own XML error ("Request has
expired", `AccessDenied`). The person sees raw XML because the tab holds the storage URL itself.

**A friendlier page is possible without lengthening the 60 seconds or proxying the file:**
- **A) An in-app viewer route.** `/projects/:id/documents/:doc` is an app page.
  - Each load asks the API for a fresh 60-second link, and shows a PDF in an `<iframe>` and an
    image in an `<img>`.
  - The address bar shows the app's URL. A reload, or a bookmark opened later, gets a new link, or
    a friendly "This document is no longer available to you" when access has ended.
  - Downloads (everything but PDF and images) keep the direct link, since they never show a page.
  - Costs:
    - The CSP gains `frame-src <storage origin>`. That is a security change, so it needs
      clearance.
    - On iOS Safari a PDF in an iframe shows its first page only, so the phone would keep opening
      the file directly, with the XML error after 60 seconds there.
- **B) A CDN error page.** CloudFront in front of the bucket, with a custom 403 error response. That
  is the Staging phase's infrastructure: it needs CloudFront signed URLs in place of S3 presigned
  ones.

**Not built.** TD-060 records it, with A and B as resolutions. **Q-W5:**
- A) build the viewer route as its own small chunk;
- B) wait for the Staging phase's CDN;
- C) leave it as the row.

### W6: recorded

- D3: the file picker hides types a section does not accept, as designed.
- A1: the "Not read" lines stay.
- A2 was not walked (automated).
- S4 is optional.

## Gate board (walk fixes)

**`P2-03-gate-board-walk.txt`, at `344a40e`, clean tree: 19 of 19 commands exit 0.**
- API: 948 tests (5,796 assertions), Larastan max with no errors, Pint, audit.
- Web: typecheck, lint, format, 251 unit tests (51 files), i18n parity, audit.
- The contract check.
- e2e: 32 passed and 4 skipped by design on the production build, and the same on the dev server.
- Smoke tests and actionlint.

First lines:

```
node v26.13.1, npm 11.20.0
full logs: .gate-board/2026-11-17T12-23-59Z

$ git rev-parse --short HEAD && git status --short | grep -v "^[AM]  " | head; true
344a40e
exit=0
```

**About the commit.** `344a40e` is the walk-fixes commit amended once before any board. Its first
form, `2c00ede`, had a board started and then stopped, because three of the planned break-reverts
would have survived:
- the bomb test could not tell the per-part cap from the total cap;
- no test checked `aiReadable` for Word and PowerPoint;
- no test checked the fade.

The tests were added to the same commit, as Pedram asked for one code commit. No board result
exists for `2c00ede`.

## Break-reverts (walk fixes)

`P2-03-break-reverts.md`, section "Walk fixes": **15 mutations, 15 of 15 made the named tests fail; all reverted clean** (WF1–WF15: W4's escaping; W1's DTD refusal, depth, per-part and total caps, time limit, the character-cap stop, the slide or sheet limit, `aiReadable`, sending Word and PowerPoint, the `unreadable` reason; W2's mask; W3's hover-only pause, the raised stack, the tap that keeps the panel open).

## Tech debt (walk fixes)

- **TD-057** (Markdown raw in Sícala) closed by W4.
- **The XLSX row:** there was none to close. P4 = A had XLSX read already (its first sheet), so no
  row was opened at the plan; R1 widens it to every sheet and adds Word and PowerPoint.
- **TD-060** (new, W5): an expired document link shows the storage's XML error.

## Docs

- 03-DATA-MODEL v1.9: what AI reads (R1). Text is extracted at send time; nothing new is stored.
- The plan's type table has a dated R1 note under it.
- 05-SECURITY v1.6: the Office text reader's limits.
- Tech debt v1.5.
