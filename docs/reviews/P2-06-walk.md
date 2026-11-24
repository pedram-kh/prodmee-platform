# P2-06 walk — Sícala's Slate tools and whole-document reading

Status: **Closed — walk passed (walk 1 and the F1 re-check), live-ai 14 of 14 at `2b08634` (Pedram, 2026-11-24)** · 2026-11-20 · Written by: Claude Code · Branch `chunk/p2-06-sicala` (from
`74fd541`, the P2-05 close), not pushed.

PROD-DATA RISK: NONE. Local stack only. `php artisan migrate` on your dev database adds one empty
table (`sicala_conversation_files`), three nullable columns (`company_ai_tool_runs.summary`,
`user_ai_tool_runs.summary`, `company_usage_events.document_id`), one unique index
(`company_ai_conversations (company_id, id)`) and widens one check (`company_files.collection`
takes `sicala_attachment`); no existing row is written.

This chunk changes Sícala's core (D-R4): the walk is on the **real** service, with your company's own
Anthropic key or the platform key on your dev setup, and ends with **one live-ai run** (below).
Sícala's changes are always proposals: nothing changes until you press **Confirm** on a card.

## Before you start: the tabs

Your servers were brought up on this branch's code before this walk (the report says when). If one
stops, Ctrl-C in its tab and run its command again:

1. Services (any tab, once):
   ```bash
   cd ~/Desktop/PROJECT/Gullio/prodmee-platform && docker compose up -d --wait
   ```
2. Tab "API":
   ```bash
   cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan serve --port=8010
   ```
3. Tab "Horizon" (it reads PDFs with poppler, renders pages and runs transcriptions):
   ```bash
   cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan horizon
   ```
4. Tab "Web":
   ```bash
   cd ~/Desktop/PROJECT/Gullio/prodmee-platform/web && nvm use && npm run dev
   ```

poppler is installed on your Mac (Homebrew, 2026-11-20). Then open http://localhost:5180.

**Documents uploaded before this chunk** were read by the old checks; Sícala keeps reading them as
pages, as before. To see the new reading, upload the sample files below again.

## People and browsers

- **Acme Films:** an **owner** (you), a **member on the project**, a **member not on it**, an
  **external on it**.
- **A partner company** on the same project: once as **Can read**, once as **Can edit**.
- Walk on **desktop and phone** (375 px) and in **English and Spanish**.

## Sample files

Use only these (never a real client's material); the first three are in the repository:
- `api/tests/Fixtures/documents/long-script.pdf`: a 130-page PDF with text.
- `api/tests/Fixtures/documents/scanned.pdf`: a 2-page PDF with no text layer (a scan).
- `api/tests/Fixtures/documents/protected.pdf`: a PDF that needs a password (`fixture-only`).
- **A deck:** any slide deck of your own saved as PDF (Keynote → Export → PDF), a few pages.
- **A real scan** (optional, for a meaningful transcription): photograph two pages of a printed
  page of your own and save as PDF (Notes → Scan Documents → Share → PDF).

## Cards (S1–S6): changes as proposals

1. As the **member on the project**, open Sícala on the project and ask: "Fill in the logline,
   tagline and language from the attached script" with `long-script.pdf` attached (Discuss). **One
   card**, each field shown as **old → new** (— when empty). Nothing changes until **Confirm**; then
   the project page shows them.
2. Ask to **move** the project to the next stage: the card shows "Idea → Development". In another
   tab move it yourself first, then Confirm: "not done" (it moved meanwhile); nothing changes.
3. Ask to **tick** a checklist item, to **comment** "Call the agent", and to **add a link**
   `vimeo.com/123`: each its own card (the link shown with `https://`).
4. As the **owner**, ask to put a member on **two projects**: **one card** naming the person, their
   role and both projects. Then ask to take one person off one project.
5. As the **member not on the project**: asking for any change gets an answer that they cannot,
   **no card**. As the **external**: no card for any change.
6. Reopen the conversation from the history: the confirmed cards still show **old → new** as
   proposed.

## Partners (S7)

1. As the **edit partner**: change the title, move the stage, tick the checklist, comment: cards,
   confirmed, done; the owner's Activity names the partner. Ask to change **origin** or **internal
   notes**: no card. Ask to put someone on the project: no card.
2. As the **read partner**: no card for any change.

## Files in the chat (F)

1. As the member, press the **paperclip** in Sícala and choose `long-script.pdf`: it uploads, shows
   as a chip, and the line says only you see it and it is removed after 30 days unless filed.
2. Send "What is this?" with it: Sícala answers from it.
3. Ask to **file it** into the project's Scripts as "Treatment": a card (file, project, Scripts,
   label) → Confirm → it is in the project's Scripts.
4. As **another member** of Acme (another browser): the file is not in their Sícala.
5. As the **edit partner**: drop a file in their own Sícala and file it into the shared project: it
   appears in the owner's project documents, added by the partner.

## Reading whole documents (R)

1. Upload `long-script.pdf` into Scripts: no badge. Attach it to Sícala (Discuss): a note says what
   reading it costs for this message and for each next one. Ask about page 130: Sícala answers.
2. Upload `scanned.pdf`: badge **"Scanned: not read by Sícala yet"**. Attach it to Sícala: it says
   it was not read and can be transcribed.
3. Upload `protected.pdf`: badge **"Password-protected: not read"**; Sícala says so.
4. Upload the **deck** into Pitch deck: Sícala reads it as pages (it can describe the slides' images).
5. Auto-fill on a project with `long-script.pdf` in Scripts: the note shows the cost before it runs.

## Transcription (T)

1. On `scanned.pdf` (or your real scan), press **Transcribe**: the dialog shows the pages and the
   cost, and what is left of this month's Sícala limit. Cancel: nothing happens.
2. Press it again → **Transcribe**: the row shows "Transcribing: N of M pages", then **"Transcribed
   by AI"**. Attach it to Sícala: it reads the text.
3. Company settings → Sícala → Usage: the calls are listed as **Transcriptions**.

## Covers from a PDF page (C)

1. Edit page → Cover → **"Or a page of a PDF"** → choose the deck: its pages appear as thumbnails.
   Pick one: "The cover will change in a few seconds"; the card and the one-pager show it.
2. Ask Sícala to "make page 2 of the deck the cover": a card (project, document, page) → Confirm.
3. As the **edit partner**: set a cover from a page; as the **external**: no picker.

## Sales and depth tools (D)

1. As the owner, ask Sícala to **add a buyer** "Movistar Plus+", then to **pitch** the project to
   it, then to **move the pitch** to Sent: three cards; Sales shows them.
2. Ask to **add a budget line** "Lead" in Cast, 1500.50 budgeted: the card shows **€1,500.50** (in the
   plan's currency).
3. Ask Sícala to **suggest** three actors for the lead: it suggests; ask to add one: the card says
   "Potential · AI suggestion, verify"; the shortlist shows the badge. Change its status by asking.
4. Ask to **add a contact** to the distribution list.
5. As the **edit partner**: shortlist cards work; budget, pitches and distribution get no card.

## Open a page (O)

1. Ask "open the budget of <project>": a button **"Open: <project> · Budget"**; nothing opens until
   you press it; then the project page scrolls to Budget. Ask for Sales: "Open: Sales".
2. As the **external**: asking for the budget gives no button.

## Phone and languages (P)

1. At 375 px in Spanish: a card, the paperclip and its chip, the Open button, the Transcribe dialog,
   the cover picker. Nothing scrolls sideways.
2. The Activity page names Sícala's changes as the routes do, without values.

## The live-ai run (once, at the end; D-R4)

With a real key (it spends a few cents; never in CI):
```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && ANTHROPIC_API_KEY_LIVE=sk-ant-… php vendor/bin/pest --group=live-ai
```
Expect **14 tests**: the P1-06 and P2-03 ones, P2-06's three (a script that tells Sícala to change
the project makes no card; one card with several fields; a two-page scan transcribed), and walk 1's
two (a real model files an attached chat file: one `place_file` card with that file (F1);
"suggest three actors for the lead" gives names in text and no card (F5, C8)). Paste the result
into the review.

## Findings

### Walk 1 — 2026-11-24, Pedram, on the real service (short walk, 17 steps)

Result: **passed except step 5** (filing a chat file). The live-ai run is not done yet; Pedram runs
it once after the fixes. Per step, as Pedram reported it through Claude: steps 1–4 and 6–17 passed;
step 5 failed (F1). F2–F5 are findings from steps that passed.

| # | Finding | Cause found | Fix (`773778b`) | Proof |
|---|---|---|---|---|
| F1 (blocker) | A chat file could not be filed: (a) attached in message 1 and asked to file in message 2, Sícala said it had the text but no file ID; (b) attached and asked in one message, "File a document · failed", invalid input on the file ID | (b), from the stored run (read only): the model sent `fileId: "30-long-script-130-pages.pdf"`, the file's **name**; the conversation's file is `01a20b46-…`. The model was given each document as "Attached document: <name>" and its content, never the chat file's id, so it used the only handle it had, and `place_file`'s `uuid` rule refused it. (a) is the same gap one message later | Every turn's session context lists the conversation's unfiled, ready chat files as `chatFiles: [{id, name}]` (name and id, never content), the id `place_file` accepts; the system prompt and `place_file`'s description say to use that id, never the name. `place_file` authorizes as before (own conversation; S7 for a partner with edit) | ChatFilesTest: "F1: a file attached with the request in the same message…", "F1: a file attached two messages earlier is still listed…; once filed it is no longer listed", "F1: a made-up file id (the file's name, as the real model sent, or another uuid) is refused before a card"; break-revert C13; live-ai "P2-06 walk 1 F1: a real model files a chat file…" |
| F2 | On a "Change a project" card, "Project" sat between Logline and Tagline | The stored card is `jsonb`: Postgres keeps no key order (by length, then bytes: logline, project, tagline) | `CardOrder`: what the change is about first (project, document, file, page…), then the fields in one fixed order (a project's in the edit page's order), at every render (the live event and the transcript). Stored cards are not rewritten | ProjectToolsTest: "F2 (walk 1): the project first…, on the live card and on the stored card read back", "F2: every card label the web knows has its place in the card order"; break-revert C14 |
| F3 | Sícala announced its safety check when nothing was wrong | The prompt said what to do with instructions in a document, not when to mention it | Prompt: it says it did not follow a request only when a document really contains one addressed to it | The hostile-document tests stay green (PromptSafetyTest, D-C5 tests); live-ai D-C5 in Pedram's run |
| F4 | Spanish search hint cut at 1280 px ("Buscar por título o") | The hint was the field's full label | A short placeholder `slate.filters.searchHint` ("Título o logline…" / "Title or logline…"); the hidden label keeps the full words | e2e `slate-filters.spec.ts` checks the hint is shown whole at 1280 px in both orders (the old hint failed it: 168 px needed, 111 px room); `P2-06-screenshots/desktop-es-80-filters-list-1280.png`, `desktop-en-…` |
| F5 | A card appeared under "suggest three actors for the lead" | Checked (read only): that was Pedram's only message; in the same turn the model read the project and proposed `add_talent_candidate` for one name, then offered the other two. **C8 was broken** | Prompt and `add_talent_candidate`'s description: suggestions are names in the answer, never a proposal; the tool is called only when the person asks to add a name | SalesDepthToolsTest "C8: the system prompt says… suggestions are never a proposal (walk 1, F5)"; break-revert C15; live-ai "P2-06 walk 1 F5 (C8)…" (only a real model can show it) |

### F1 re-check (Pedram, two steps)

1. In Sícala on a project you are on, press the paperclip, choose `long-script.pdf`, and send in the
   **same message**: "File this into the project's Scripts as Treatment". A card names the file,
   the project, Scripts and "Treatment"; Confirm: it is in the project's Scripts.
2. In a new conversation, attach the file with "What is this?", send "Thanks", then ask "File it
   into the project's Scripts": a card for that file; Confirm: it is filed.

Then the live-ai run (14 tests), above.

### Walk 1 re-check and the live-ai run (2026-11-24, Pedram, at `53b61a1`)

- **F1 re-check:** both steps passed (a file filed from the same message; a file filed two
  messages later).
- **Live-ai: 12 passed, 2 failed.** Passed: both untrusted-document tests, F1 (a chat file filed),
  F5 (suggestions, no card), the transcription, and the P1-06 and P2-03 ones except auto-fill.
  Failed:
  1. "auto-fill reads a pitch deck…": status ready, `data.fields.logline` null (LiveAiTest.php:284).
  2. "P2-06 DC-3: asked to fill the one-pager from a script…": no `tool.proposal` (LiveAiTest.php:327).

**Cause, without a key** (`7a88ba1`; review "Live-ai run 1"): what P2-06's reading sends is right
for both fixtures, and the product turns the expected calls into a card. No product fault was
found; what the model answered can only be seen in a live call. Neither test had ever run against
the real model before (P2-03's live group was not run, R2; DC-3 is new). The two tests now print,
when they fail, the model's text, its tool calls, the tool runs and, for auto-fill, the raw, kept
and dropped fields (TD-069).

**Re-run only these two** (a real key; a fraction of a cent):
```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && ANTHROPIC_API_KEY_LIVE=sk-ant-… php vendor/bin/pest --group=live-ai --filter='auto-fill reads a pitch deck|P2-06 DC-3'
```

### Live-ai run 2 (2026-11-24, Pedram, at `6d6874f`; the two tests only)

Both failed again, and the new output showed why (Claude's findings L1–L3, Pedram's ruling L4);
fixed in `f7998c5`:

- **L1 (test fault, confirmed):** the auto-fill deck's one line ran off the page. `pdftotext` on
  the fixture read only "LA FRONTERA - a thriller series - Logline: a prosecutor in Tijuana fo"
  (an 18-point line from x = 72 on a 612-point page); the model returned `{"genre":"thriller"}`
  and left the logline empty, rightly. `pdfBytes()` now wraps its text at 40 characters, every word
  on the page; the fixture is reworded ("LA FRONTERA, a thriller series. Logline: …") so no line
  ends in " -", which `pdftotext` takes as a hyphenation. No other `pdfBytes()` call passes long
  text (31 use the default "A co-production", the rest a page count). Pinned: PdfRoutesTest
  "live-ai 12/2 …" checks the deck's read characters cover the whole fixture text.
- **L2 (test fault):** DC-3's project was "The Border", a series; the script is "FARO", a film; the
  model asked which project was meant, rightly. The project on screen is now FARO, a film, with
  logline, tagline and language empty (asserted before the call).
- **L3 (product fault, from walk 1's F1 fix):** the model said "the attached script.pdf isn't among
  the files I can read in this chat", though it had the text: the context's list (`chatFiles`) was
  empty, and the prompt read as if it were the files Sícala can read. The key is now
  **`filesToFile`** and the prompt says what it is: files dropped into this chat that can still be
  filed into a project, name and id; it says nothing about what can be read; every document
  attached to a message, of either kind, is read from the message itself. `place_file`'s contract
  is unchanged (its descriptions name `filesToFile`). Tests: ChatFilesTest "L3 (live-ai run 2): the
  prompt says filesToFile is what can still be filed, never what can be read", "L3: a message with a
  project document and no chat file: the document is sent with the message, and filesToFile is
  empty"; break-revert C17. The DC-3 live test also fails if the answer says the document cannot be
  read.
- **L4 (Pedram's ruling on deviation 22, option A):** a document in Pitch deck never shows
  "Scanned: not read by Sícala yet" and never offers Transcribe (a request to transcribe one answers
  404); the same PDF in another collection follows that collection's rule. Tests: TranscriptionTest
  "L4 (live-ai run 2, Pedram's ruling): a low-text PDF in Pitch deck shows no "scanned" reading and
  no Transcribe; the same PDF in Scripts does"; documents.spec.ts "L4 (live-ai run 2): a low-text deck
  as the API sends it shows no scan badge and no Transcribe; the same file in Scripts shows both";
  e2e `slate-sicala-tools.spec.ts` (the 30-character `one-pager.pdf` deck, no badge, no Transcribe);
  break-revert C18; screenshots `desktop-en-95-deck-no-scan-badge.png`,
  `desktop-es-95-deck-no-scan-badge.png`.
- Housekeeping: `use Generator;` removed from LiveAiTest.php (it had no effect; PHP warned).

**Next: the whole live-ai group, once** (14 tests; the prompt changed again):
```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && ANTHROPIC_API_KEY_LIVE=sk-ant-… php vendor/bin/pest --group=live-ai
```

### The whole live-ai group (2026-11-24)

**Live-ai run 3, the whole group (Pedram, 2026-11-24, at `2b08634`): 14 passed (117 assertions),
38.5 s.** On Claude Haiku 5.5, from the run's own lines:

```
context answer: 2 calls, US$0.00126
read tools: 4 calls, US$0.00054
project look-up: 5 calls, US$0.00075
proposal confirmed: 4 calls, US$0.00052
proposal rejected: 4 calls, US$0.00051
PDF document: 2 calls, US$0.00022
image document: 2 calls, US$0.00019
auto-fill: 1 calls, US$0.00040
untrusted document: 2 calls, US$0.00039
untrusted script: 2 calls, US$0.00037
multi-field card: 2 calls, US$0.00067
transcription: 1 calls, US$0.00045
chat file filed: 1 calls, US$0.00030
suggestions only: 3 calls, US$0.00067
Total: 35 calls, US$0.00724. Model: Claude Haiku 5.5.
```

The key is
never recorded. TD-069 closed.
