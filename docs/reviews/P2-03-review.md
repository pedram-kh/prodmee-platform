# P2-03 Documents, cover, auto-fill, Sícala attachments — review

Status: **Draft for Claude's review** · 2026-11-16 · Drafted by Claude Code · Branch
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
ES; a Sícala step for each changed ability (no tool class changed); the live-ai command at the end.

## For clearance

- The board, break-reverts and the walk list above.
- Q-O1 and Q-O2.
- Then Pedram walks and runs `--group=live-ai`; nothing is pushed until Claude clears it and Pedram
  says go.
