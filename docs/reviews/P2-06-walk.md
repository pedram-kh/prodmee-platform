# P2-06 walk — Sícala's Slate tools and whole-document reading

Status: **Ready to walk** · 2026-11-20 · Written by: Claude Code · Branch `chunk/p2-06-sicala` (from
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
Expect 12 tests: the P1-06 and P2-03 ones, and P2-06's three (a script that tells Sícala to change
the project makes no card; one card with several fields; a two-page scan transcribed). Paste the
result into the review.

## Findings

(Walk 1 to be recorded here.)
