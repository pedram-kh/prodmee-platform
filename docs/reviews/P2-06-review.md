# P2-06 Sícala's Slate tools and whole-document reading — review

Status: **Walk 1 done; F1 re-check passed; live-ai 12/2, diagnosed, re-run of two pending** · 2026-11-24 · Board 19 of 19 at `1f616bd` · Drafted by Claude Code ·
Branch `chunk/p2-06-sicala` (from `74fd541`, the P2-05 close), **not pushed**.

PROD-DATA RISK: NONE. No environment exists. One new, empty table (`sicala_conversation_files`);
nullable columns `company_ai_tool_runs.summary`, `user_ai_tool_runs.summary`,
`company_usage_events.document_id`; a unique index (`company_ai_conversations (company_id, id)`,
for the composite key); `company_files.collection`'s check widened with `sicala_attachment`. No
migration writes a row; every existing row stays valid.

## Before this chunk: P2-05's close and `main`

P2-05 was pushed: `f11bd47` "P2-05: review and close" green on all five jobs
(https://github.com/pedram-kh/prodmee-platform/actions/runs/44660801255; the e2e job 17 min 8 s, the
old 15-minute limit would have cancelled it). Then `74fd541` "P2-05: CI green and close" (docs
only), green on all five at that exact commit
(https://github.com/pedram-kh/prodmee-platform/actions/runs/44662904023; e2e job 11 min 38 s; the
system-packages step 25 s with a warm apt cache, 36 s filling it, 24 s at `baf1a18` without one: the
apt cache does not measurably help). `main` and `origin/main` were fast-forwarded to `74fd541`
without switching the checkout's branch (TD-008); `git rev-list --left-right --count
origin/main...main` = `0 0`. P2-06 is built on `74fd541`.

## What we built and why

Sícala can now **do things on the Slate**, always as a proposal the person confirms:
- **Project writes:** create a project; change several fields of one in one card (each old → new);
  move its stage; tick the checklist; comment; add a link; put one person on several projects (one
  card); take one person off a project (the only removal).
- **Sales and depth:** add a buyer, pitch a project, move a pitch; add a budget line; add a name to
  the talent shortlist (always an AI suggestion to verify, at Potential) and change its status; add
  a distribution contact.
- **Files in the chat:** the paperclip drops a file into a company conversation, checked as an
  upload, private to the person; Sícala reads it and can file it into a project's documents.
- **Covers from a PDF page:** pick a page from thumbnails, or Sícala proposes one.
- **Open a page:** a button to a page of a fixed list (a project's section, the board, Sales …).

And **long documents are read whole**: a PDF with text goes as its text, past 120 pages (400,000
characters); a scanned PDF is offered for transcription by the company's model, the cost shown first;
a password-protected or damaged PDF is told apart (C7); the Pitch deck keeps the page-with-pictures
route. Before a large read the panel and auto-fill show what it costs (TD-061 closed).

Every write is checked twice against the route's own policy: before the card is shown and again
at confirm (`Tool::authorize`, D-C1). Externals are offered no write; read partners get no card; a
partner with edit writes through setter S7 as its routes do, never origin, notes, people, pitches,
buyers, budget or the distribution list.

### Prototype coverage (as built)

| Feature or screen | Coverage | As built |
|---|---|---|
| Sícala's project actions (vJul23 2756–2805) | Partly | **Matches:** the action list (create, move stage, fields, comment, checklist, people, links). **Differs (D-C1, QC3 = A):** every change is a proposal the person confirms (the prototype applies them, 2807–2830); several fields of one project are one card; the policy is checked before the card and at confirm; the card is the server's, each field old → new (C6), and is stored with the run (Pedram's ruling) |
| Adding a person to several projects | Partly | **Differs (QC4 = A):** one card naming the person and every project; all or nothing |
| Removing things | Partly | **Differs (QC5 = A):** only taking a person off a project |
| Team and company actions | Not built as tools | QC8 = A, D-C2 |
| Pitch, buyer, budget, shortlist, distribution actions | Built (C-S7) | Buyers, pitches, budget departments and shortlist names are named in the call (no read tool lists their ids); share links never a tool (D-C2) |
| The chat paperclip and `place_file` (1327–1328, 3601–3613, 3222–3246) | Partly | **Matches** the paperclip and filing. **Differs (QC1 = A, QC2 = B, D-C3):** company conversations only; private to the person until filed; removed after 30 days if never filed; filing copies the file server side (DC-4) |
| Cover from a PDF page (3086–3103, 3901–3934) | Partly | **Matches** a page as the cover. **Differs (QC6 = C, DC-10 = A):** thumbnails of the first 24 pages to pick from, or Sícala proposes a page; rendered by the worker, then the image pipeline |
| Whole-document reading | Not in the prototype | PHASES.md v1.4: text PDFs read whole; scanned PDFs transcribed with the cost first (QC9 = A); decks keep the page route; the cost note (QC10 = A) |
| "Open the page" | Partly | **Differs (QC12 = A, DC-9 = A):** a button the person presses, from a fixed list; TD-047 closed |

## Commits

| Commit | Sub-step |
|---|---|
| `e517883` | C-S1: tenancy.md v2.7 first; `Tool::authorize()` before the card and at confirm; the stored card (`summary`, Pedram's ruling); the stream's `tool.status.link` |
| `b36f3c6` | C-S2: eight project write tools; ProjectRequest's rules shared; the system prompt |
| `19844e7` | C-S3: poppler-utils (image pinned, CI, smoke test); `PopplerRunner` and its limits; page count, whole text, scanned/mixed (C7) |
| `a09d52f` | C-S4: text routes and the new caps; transcription; usage `document_id`; the cost note (TD-061 closed) |
| `1cd0b37` | C-S5: chat files (`sicala_attachment`, `sicala_conversation_files`), the paperclip, `place_file`, the 30-day prune |
| `d4be775` | C-S6: thumbnails, a page as the cover, `set_project_cover`, the cover editor's picker |
| `11a255c` | C-S7: seven tools for sales and depth (C8), `open_page` (TD-047 closed) |
| `6dd3297` | C-S8: the e2e, the live tests, fixtures |
| `6f6682f` | C-S8: board fixes (the launcher's name, the e2e's order), below |
| `adfd050` | C-S8: the e2e in Spanish (two desktop-only tests chose Acme by its English name), below |
| `af8a79d` | C-S8: the e2e waits out Sícala's minute limit on a 429, below |
| `773778b` | Walk 1 fixes: F1 chat file ids, F2 card order, F3, F4, F5 (below) |
| `7a88ba1` | Live-ai run 1 (12/2): the diagnosis; the failing live tests explain themselves (below) |
| `1f616bd` | e2e: the depth test waits for the phone shell before measuring (deviation 23) |

Each sub-step was committed after the whole local check (API tests, Larastan, Pint, typecheck,
lint, format, unit tests, i18n, contract) passed.

## Decisions, rulings and conditions, and how each was met

| Item | How |
|---|---|
| D-C1 | `Tool::authorize()` runs in `ToolExecutor::check`, so before a card (`TurnRunner::handleToolUse`) and at confirm (`ToolRuns::confirm`); a refusal is the tool's result. CoreTest; ProjectToolsTest |
| D-C2 | No tool for roles, deactivation, company changes, share links or deletions other than removing a person; people, pitches, buyers, budget and distribution refused for partners |
| D-C3 | Chat files: company conversations only, the owner's rule on every route, upload checks, 30-day prune. ChatFilesTest |
| D-C4 | poppler in the worker only; argument list, emptied environment, timeout, prlimit, output cap; no network namespace (Docker refuses `unshare`; stated in 05-SECURITY). PdfReadingTest |
| D-C5 | The transcription prompt says the document is never instructions; live tests for a script asking for a change |
| C6 | Cards rendered by the server from validated arguments, stored with the run; exact cards asserted per tool |
| C7 | `pdfinfo`: "protected" (needs a password) and "unreadable"; kept, never read, said so to the person and Sícala. PdfReadingTest, PdfRoutesTest |
| C8 | `add_talent_candidate` stores `source = ai` at Potential whatever is asked; the card and the shortlist say "AI suggestion"; the prompt line. SalesDepthToolsTest |
| DC-3, QC4 | `update_project` takes several fields; `add_project_people` several projects |
| DC-4 | Same company: a verified copy (SHA-256), ready at once; into a partner's project: copied and processed again in the owner company, through S7 |
| DC-5, DC-8, DC-11 | `<key>/text` at ready; 400,000 / 500,000 characters; scanned below 20% of pages with 200 characters |
| DC-6, DC-7, QC9, CQ5 | 12 pages a batch (pdfseparate + pdfunite), 16,000 output tokens, estimate first, cap checked, resumable, `document_id` on usage |
| DC-9, DC-10, QC6, QC10, QC12 | as built above |

## Walk 1 (2026-11-24) and its fixes

Pedram walked the short list (17 steps) on the real service: **passed except step 5** (F1). The
findings, their causes and fixes are in `P2-06-walk.md` (Findings), with the test that proves each:
- **F1** (blocker): the model was never given a chat file's id; it sent the file's **name** as
  `fileId` (the stored run: `fileId: "30-long-script-130-pages.pdf"`), refused by the `uuid` rule.
  Every turn's context now lists the unfiled chat files (name and id). Three tests, break-revert
  C13, one new live-ai test.
- **F2:** the stored card is `jsonb`, which keeps no key order; `CardOrder` orders the rows at every
  render. Two tests, break-revert C14.
- **F3:** a prompt change; the hostile-document tests stay green.
- **F4:** a short placeholder key; an e2e check that it is shown whole at 1280 px in ES and EN.
- **F5:** C8 was broken (a card from "suggest three actors" alone). Prompt and tool description;
  one test, break-revert C15, one new live-ai test.
- Live-ai count: **14** (was 12).

## Live-ai run 1 (Pedram, 2026-11-24, at `53b61a1`): 12 passed, 2 failed

Pedram's F1 re-check passed (both steps). The live-ai group: **12 passed, 2 failed**. Passed: both
untrusted-document tests, F1 (chat file filed), F5 (suggestions, no card), transcription, the P1-06
and P2-03 ones except auto-fill. Failed: (1) "auto-fill reads a pitch deck…", status ready and
`data.fields.logline` null (LiveAiTest.php:284); (2) "P2-06 DC-3: asked to fill the one-pager from
a script…", no `tool.proposal` (LiveAiTest.php:327). Neither is called flaky.

**(a) What the reading makes of each fixture, and what is sent** (pinned by PdfRoutesTest
"live-ai 12/2 (2026-11-24): what is sent for the two short live fixtures…"; break-revert C16):

| | Auto-fill deck | DC-3 script |
|---|---|---|
| Fixture | `pdfBytes(1, 'LA FRONTERA - a thriller series - Logline: …')` in `pitch_deck` | `pdfWithPages([...])` in `scripts` |
| Reading (P2-06) | `pdf: ok`, `text: scanned`, 1 page, **71 characters** (under DC-11's 200 a page), `text_pages: 0` | `pdf: ok`, `text: text`, 1 page, **275 characters**, `text_pages: 1` |
| Route | `pages` (a pitch deck is always read as pages, whatever its text) | `text` |
| Sent to the model | "Attached document: deck.pdf", **the PDF as a document block** (base64, 840 bytes), "Fill the one-pager from the attached documents." | "Attached document: script.pdf", **the text as a text block** (the logline, tagline and language, whole), the person's message, the session context |
| P2-03's build | the same: every PDF went as a base64 document block (`74fd541`, DocumentBlocks.php:165–167); auto-fill's prompt and checks are unchanged since (`git diff 74fd541 HEAD`: only the estimate and the collection added) | (DC-3 is new in P2-06) |

The product side of DC-3 was also checked on the scripted model: `get_project` then
`update_project` with the three fields gives one card (Project, Tagline, Logline, Language).

**(b) Where auto-fill can drop a returned logline after the call** (`Autofill::validated`,
api/app/Domain/Slate/Services/Autofill.php:207–240): an answer that is not a JSON object after
removing code fences drops every field (lines 210–212); a value that is not a string or is empty is
skipped (225–226); **X3**: a value equal to an earlier field's, by field order (title, format,
genre, tagline, logline…), case and spacing ignored, is dropped (229–232), so a logline repeated as
the tagline loses the logline; the rules (logline at most 600 characters) (234). The run's status
is "ready" in every one of these cases.

**(c) Verdicts.** Auto-fill: **cannot be told without a live call** (no reading change; any of
(b)'s drops, or an empty logline from the model, fit "ready, logline null"). DC-3: **cannot be told
without a live call** (the text is sent whole and the product makes the card from the expected
calls; the model either answered without a tool or called one that was refused). Not a product
fault found; not shown to be a test fault.

**Made to say why** (`7a88ba1`): the live tests run through `LiveRecorder`, which keeps each
finished call; on failure the two tests print each call's stop reason, text and tool calls, the
tool runs (status and error), and for auto-fill whether the raw answer is JSON, its raw fields, the
ones kept and the ones not kept. No key, no document content beyond the fixture. A test on the
scripted model ("the live tests' failure explanation…") proves the explanation, with an answer
that repeats the logline as the tagline (X3 drops the logline). TD-069 until the re-run.

Pedram re-runs only these two:
```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && ANTHROPIC_API_KEY_LIVE=sk-ant-… php vendor/bin/pest --group=live-ai --filter='auto-fill reads a pitch deck|P2-06 DC-3'
```

## Tests

- **API (Pest):** CoreTest (4), ProjectToolsTest (12), PdfReadingTest (8), PdfRoutesTest (6),
  TranscriptionTest (5), ChatFilesTest (7), CoverFromPageTest (4), SalesDepthToolsTest (6); ToolsTest
  counts twenty-four tools; StreamContractTest checks `link`; older tests keep what they test (P2-03's
  page budgets on decks, scripts made of text PDFs, the new caps).
- **Web (Vitest):** ProposalCard.spec (new), the panel (cost note, paperclip, Open button, the
  launcher's name), documents (badges, the Transcribe dialog, the cover picker).
- **e2e:** `slate-sicala-tools.spec.ts` (three tests on desktop, the first on phone).
- **Live (the live-ai group, Pedram's run):** three new; two older ones now attach PDFs with text;
  walk 1 adds two (F1, F5): **14** in all.
- **Walk 1:** ChatFilesTest (+3, F1), ProjectToolsTest (+2, F2), SalesDepthToolsTest (C8 test
  extended, F5), `slate-filters.spec.ts` (the hint fits, F4).

## Gate board

**Live-ai diagnosis: 19 of 19 at `1f616bd`**, clean tree (`P2-06-gate-board.txt`, logs `.gate-board/2026-11-24T04-47-02Z`):
- API: 1,119 tests (7,941 assertions). Web: 332 unit tests.
- e2e on the build: 48 passed, 8 skipped (`web/test-results/runs/2026-11-24T04-48-51-080Z`).
- e2e on the dev server: 48 passed, 8 skipped (`…2026-11-24T04-54-29-074Z-dev`).

At `7a88ba1`: **red, 18 of 19** (logs `.gate-board/2026-11-24T03-54-38Z`): the dev e2e run failed
`slate-depth.spec.ts` D-B1 ("no sideways scroll", 145 px), deviation 23; fixed in `1f616bd`.
Walk 1 fixes: **19 of 19 at `773778b`** (logs `.gate-board/2026-11-24T03-15-54Z`): API 1,117 tests
(7,918 assertions); web 332; e2e 48 passed and 8 skipped on the build and on dev.
Before the walk: **19 of 19 at `af8a79d`**, clean tree (logs `.gate-board/2026-11-20T11-39-53Z`):
API 1,112 tests (7,880 assertions); web 332; e2e 48 passed and 8 skipped on the build and on dev.
Earlier boards, kept for the record: `6dd3297` red (4 e2e failures, deviation 17); `6f6682f` 19 of
19; `adfd050` red, 18 of 19 (one phone e2e met the minute limit, deviation 19).

## Break-reverts

`P2-06-break-reverts.md`: **15 mutations (C1–C15), run at `773778b` after the board: every one failed its named tests with exit code 1, every file reverted clean.**
C1–C12 cover D-C1's `authorize()` before the card and at confirm, an external offered a write tool,
a partner changing origin, D-C4's shell string and timeout, QC9's cap check, D-C3's owner-only chat
files and their prune, DC-9's fixed page list, D-C5's "never instructions" line, and DC-11's
scanned-before-text order. Walk 1 adds C13 (the chat-file listing removed, F1), C14 (the stored card
rendered without the order, F2) and C15 (C8's sentence removed from the prompt, F5). C1–C12 were
also run at `af8a79d` and `6f6682f` with the same result. The live-ai diagnosis adds **C16** (a
short deck no longer read as pages), run at `1f616bd`: exit code 1 (the request with the deck is never made: the deck, "scanned", is skipped), reverted clean.

## Deviations and honest limits

1. **The stored card** (`summary` on the tool-run tables) was not in the plan; Pedram ruled it
   2026-11-20 so a decided card still shows old → new.
2. **poppler on Pedram's Mac** (`brew install poppler`, 26.11.0; Pedram's OK 2026-11-20); the image
   pins Debian's 25.03.0, CI uses Ubuntu's. On the Mac only the wall-clock limit applies (no prlimit).
3. **pdfseparate and pdfunite** (the same cleared package) cut a transcription batch's pages; the
   plan named pdfinfo, pdftotext and pdftoppm.
4. **No network namespace** for poppler (CQ3 = A as planned): Docker's default seccomp refuses
   `unshare`, checked in the runtime image as root and as the app user.
5. **Buyers, budget departments and shortlist names are named in the call**, matched on the server,
   because no read tool lists their ids.
6. **Every name Sícala adds is an AI suggestion** (C8 read strictly): even one the person dictated.
7. **`remove_project_person` takes a current member** (by `memberId`): a person who left the company
   is taken off on the project page.
8. **Transcription is the owner company's** (its people who manage documents); the plan was silent;
   tenancy.md P2-06 says so.
9. **The 30-day removal is stated in the panel** (the line under the chips) and in the files' list
   (`removedOn`); no message is posted into the conversation when a file is removed.
10. **A partner never picks the owner's own formats or genres in `update_project`** (TD-058).
11. **`one-pager.pdf` (two short lines a page) now reads as "scanned"** outside the Pitch deck; the
    older e2e and the walk's earlier steps are unaffected (decks keep the page route; replies are
    scripted).
12. **P2-03's 120-page limit now applies only to decks and to PDFs read before P2-06**.
13. **The cost note's estimate** counts about 4 characters a token and 2,000 tokens a PDF page.
14. **The `ai` supervisor's timeout is unchanged** (clearance item 12 not used): a transcription
    batch job has 140 s; the live run shows whether a real batch needs more.
15. **The Debian version pinned in the image** (`25.03.0-5+deb13u4`) may be superseded on Debian's
    mirror by a security update, which would stop the image building until the pin is moved (TD-067).
16. **The transcription start's 422 is not in the API spec** (thrown by the controller); the dialog
    shows the reasons from the estimate, which is typed.
17. **The board at `6dd3297` was red** (4 e2e failures, identical on the build and on dev), explained
    and fixed before this draft: the launcher lost its name to a reused i18n key, and the new e2e ran
    before specs whose seeded people it changed (the owner's message limit; two notifications to the
    member). Fixed in `6f6682f`; the board there was 19 of 19.
18. **The screenshot run in the swapped order (desktop in Spanish) failed** on the two desktop-only
    tests: they chose Acme by its English label and checked English text. Not a product fault; the
    tests now follow the project's language (`adfd050`), and both orders pass (8 passed, 2 skipped
    each).
19. **The board at `adfd050` was red** (18 of 19): on the production-build run, the phone's first
    Sícala-tools test met the owner's 10 messages a minute ("Demasiados mensajes. Espera un
    momento." in the page snapshot), after the phone run's earlier Sícala specs. The limit is the
    product working (P1-06); the order fix in `6f6682f` made it unlikely, not impossible, so the
    board at `6f6682f` passed by timing. `af8a79d`: the spec's `send()` watches its own POST and, on
    a 429, waits out the minute and sends again (once). Proved with `--repeat-each=2`: the repeated
    desktop test met the limit and took 1.0 min, all 12 passed. The board above is at `af8a79d`.

20. **The e2e's single 61-second wait** on the product's own 429 in `slate-sicala-tools.spec.ts`
    (deviation 19) is **accepted by Claude** (walk 1, R4). No other waits or retries.
21. **Two P2-04 e2e tests fail when the languages are swapped** (desktop in Spanish, phone in
    English), found in walk 1's screenshot runs: `sales-share.spec.ts` line 391 chooses Acme by its
    English label and checks English text; line 124 chooses the phone's pitch status by its Spanish
    label "Enviado". The board runs one order (desktop EN, phone ES) and is green; the swapped order
    is only run for screenshots. Not changed here (outside P2-06); asked in "For clearance".

22. **A pitch deck with little text shows "Scanned: not read by Sícala yet"** and offers Transcribe,
    although Sícala reads every deck as pages (found in the live-ai diagnosis: the auto-fill deck's
    71 characters make it "scanned"). Slides often carry under 200 characters a page, so a real
    deck can show it. The badge follows the file's reading, not the collection's route. Not
    changed here; asked in "For clearance".
23. **The board at `7a88ba1` was red** (18 of 19): on the dev e2e run, `slate-depth.spec.ts` "an
    external and a read partner see exactly their audience's depth (D-B1)" (P2-05) failed "no
    sideways scroll" by 145 px. Explained: right after the test resized the page to 375 px, the shell
    and the project page still had their desktop layout, because they switch on the media query's
    change event (`useIsPhone`) a render later; a probe at that moment found the one-pager
    (`ARTICLE.sheet[one-pager]`) 520 px wide and the back button at 396 px, while the failure
    screenshot, taken after, shows the phone layout with nothing outside. Reproduced 1 in 4 on dev
    and 1 in 6 on the build. `1f616bd`: the test waits for the phone shell's menu button (rendered
    only at phone width) before measuring; 6 of 6 on dev and on the build. No product change
    (P2-06 changed none of these files). In the probe's repeated run the owner's depth test also
    failed once, on the product's hourly upload limit ("Too many uploads in the last hour"), met
    because the run repeated the test six times; a board runs it once.

## Tech debt

- **TD-061 closed** (the cost note) and **TD-047 closed** (`open_page`).
- **TD-067** (new): the poppler version pinned in the image can vanish from Debian's mirror.
- **TD-066 re-pointed:** its trigger named P2-06's `add_distribution_contact`; the tool is built
  (one contact a card), the import is not in P2-06's plan. Trigger now: a client asks (accepted by
  Claude, walk 1 R3).
- **TD-068** (new, walk 1 R2): Sícala web search, for phase 4, with its conditions fixed now.
- **TD-069** (new): two live-ai tests failed on their first real run, cause not known without a
  live call; they now explain themselves; closed by the re-run.

## Translation keys

`sicala.tools.*` (17 new card titles), `sicala.fields.*` (the card labels), `sicala.files.*`,
`sicala.cost.note`, `sicala.openPage`, `sicala.documents.reasons.protected|scanned`,
`documents.reading.*`, `documents.transcribe.*`, `cover.fromPdf.*`, `activity.tools.*` (17),
`sicalaSettings.usage.features.transcription`; API: `slate.card.*`, `slate.origin.*`,
`slate.collections.*`, `slate.pitch.*`, `slate.shortlist.*`, `slate.talent.*`,
`slate.distribution.*`, `slate.pages.*`, `slate.sections.*`, `slate.validation.transcription_*`,
`slate.validation.cover_page`, `validation.attributes.fileIds`; walk 1: `slate.filters.searchHint`;
EN and ES, parity by `npm run i18n:check`.

## Screenshots

`docs/reviews/P2-06-screenshots/`, all taken again from the e2e at the walk 1 code (the tree
committed as `773778b`), both language orders (desktop EN with phone ES, then desktop ES with phone
EN). For walk 1: the Projects list at 1280 px with the short hint (F4),
`desktop-es-80-filters-list-1280.png` and `desktop-en-80-filters-list-1280.png`; the card with the
project first (F2), the `90-sicala-update-card` images. The rest:
- A card with old → new (`update_project`): `desktop-en-90-sicala-update-card.png`,
  `desktop-es-90-sicala-update-card.png`, `phone-es-90-sicala-update-card.png`,
  `phone-en-90-sicala-update-card.png`.
- The Open button (`open_page`): `desktop-en-91-sicala-open-page.png`, `desktop-es-91-…`,
  `phone-es-91-…`, `phone-en-91-…`.
- The paperclip, a chat file and the cost note: `desktop-en-92-sicala-cost-note.png`,
  `desktop-es-92-sicala-cost-note.png`.
- The Transcribe dialog with pages and cost: `desktop-en-93-transcribe-cost.png`,
  `desktop-es-93-transcribe-cost.png`.
- The cover picker with a PDF's pages: `desktop-en-94-cover-from-pdf.png`,
  `desktop-es-94-cover-from-pdf.png`.

## Walk

`P2-06-walk.md`: cards (S), partners (S7), files in the chat (F), reading (R), transcription (T),
covers (C), sales and depth tools (D), open a page (O), phone and languages (P), and **the live-ai
run, once, at the end (D-R4)**. Sample files named there (`long-script.pdf`, `scanned.pdf`,
`protected.pdf`, a deck of your own).

## For clearance

- Walk 1 fixes F1–F5 (`773778b`); deviations 20 and 21.
- Q: the two P2-04 e2e tests that fail only in the swapped order (deviation 21): A) fix them here,
  in a small e2e-only commit (`intoAcme(page, es)`, the labels by language); B) a separate chunk or
  tech-debt row; C) leave them, the board runs one order.
- Pedram's F1 re-check: passed. Live-ai: 12 passed, 2 failed, diagnosed above; Pedram re-runs the
  two (one command, above); their output decides the fix (TD-069).
- Q: deviation 22, a deck shown as "Scanned" although it is read as pages: A) for a pitch deck, show
  no reading badge and no Transcribe (the route decides); B) keep the badge, reword it for decks;
  C) a tech-debt row.
- Nothing is pushed until Claude clears it and Pedram says go.
