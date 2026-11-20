# P2-05 walk — a project's depth

Status: **Walk passed, Pedram, 2026-11-20** (at `03f464a`; two findings, fixed in `44d4df4`) · 2026-11-19 · Written by: Claude Code · Branch `chunk/p2-05-depth` (from
`baf1a18`), not pushed (D-R2: nothing of P2-05 is pushed before P2-04 is closed).

PROD-DATA RISK: NONE. Local stack only. `php artisan migrate` on your dev database adds six
empty tables (`budget_plans`, `budget_categories`, `budget_items`, `talent_candidates`,
`prepro_items`, `distribution_contacts`) and nullable columns
(`project_documents.pinned_at`, `project_links.collection`, `companies.storage_quota_bytes`), and
widens one check (`project_documents.collection`); no existing row is written.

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
3. Tab "Horizon" (the worker checks every uploaded document):
   ```bash
   cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan horizon
   ```
4. Tab "Web":
   ```bash
   cd ~/Desktop/PROJECT/Gullio/prodmee-platform/web && nvm use && npm run dev
   ```

**One step for you, once, before the video steps:** the files bucket's CORS rule must now allow
`PUT` (video parts) and expose `ETag`. It changes your dev bucket's settings (no file), so you run
it yourself; `--dry-run` first shows what it will set:
```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan storage:cors --dry-run && php artisan storage:cors
```

Then open http://localhost:5180.

## People and browsers

- **Acme Films:** an **owner** (you), a **member on the project**, a **member not on it**, and an
  **external on it**.
- **A partner company** on the same project: walk it once as **Can read** and once as **Can edit**
  (switch the access on the project's Partners list).
- **Your platform admin account** (the console, with its code) for one step.
- Walk on **desktop and phone** (the browser's phone view, 375 px) and in **English and Spanish**.

## Sample files

Use only these (never a real client's material):
- `api/tests/Fixtures/documents/one-pager.pdf`: daily reports, shooting plans, a contract.
- `web/e2e/fixtures/screener.mp4`: a 2-second MP4 screener (made by `node web/scripts/make-sample-video.mjs`).
- **A short MOV:** any clip of a few seconds saved as `.mov` (QuickTime Player → File → New Screen
  Recording, or an iPhone clip AirDropped to the Mac). Never a client's footage.
- **Not a video:** copy any text file and rename it `fake.mp4`.
- **A DOCX:** a few lines of your own saved as `.docx` (Pages → Export → Word), for the breakdown.

## Budget (B)

1. As the owner, open a project. **Budget** sits after the checklist; "No departments yet".
2. **Load standard departments**: eleven appear, Cast, Crew, Locations and Equipment marked
   "Linked to the … list".
3. In Cast, **Add line**: "Lead", budgeted 1500.50 (or 1500,50), spent 200. The department and
   the plan show 200 of 1,500.50, 13%.
4. Change a line's spent amount to more than its budget: the bar turns red, "… over".
5. Change the **currency** to CLP: the figures show without decimals; nothing is converted.
   Change it back.
6. Remove a department (asked first); **Load standard departments** again brings it back at the end.
7. As the **read partner** and the **edit partner**: the plan shows, nothing to edit.
8. As the **external**: no Budget section.

## Shortlist (T)

1. As the member, add a **cast** name "Ana Torres", role "Lead"; a director; a producer.
2. Change Ana's status from the **menu** (Potential → Attached); no tap cycles it.
3. As the **edit partner**: add a name; change a status; remove only the name the partner added
   (no remove button on the owner's names).
4. As the **read partner**: the list, statuses as badges, no forms. As the **external**: no Shortlist.

## Pre-production (R)

1. Add a cast item "Ana Torres" with a cost of 1000. Back in Budget (reload): Cast's linked line
   shows 1,000.00, counted as spent.
2. As the **edit partner**: add a crew item (no cost field); the owner's costs are shown, not editable.
3. As the **external**: the lists with names and details, **no costs**.
4. Folders: upload `one-pager.pdf` into **Contracts & insurance** and the DOCX into **Script
   breakdown**. As the **external**: Breakdown, Schedule and Permits show; **Contracts & insurance
   does not**.

## Production (D)

1. Upload `one-pager.pdf` twice into **Daily reports** (rename them Day 1, Day 2): newest first, no
   "Current".
2. Upload two **Shooting plans**: the newest is **Current**, the other **Superseded**. Pin the older
   (pin button): it becomes "Current (pinned)". Unpin: the newest is current again.
3. As the **member**: no remove button on production documents. As the **owner**: remove one
   (asked first).
4. As the **external**: Production shows; nothing to edit.

## Post-production and delivery (V)

1. In **Post-production**, upload `screener.mp4`: the progress shows, then it is listed as a video.
   Press **Play**: it plays in the page.
2. Upload the **MOV** the same way; it plays in Safari (in Chrome only if H.264), and "download it"
   is offered under the player.
3. Upload `fake.mp4`: refused, "This file is not an MP4 or MOV video"; nothing is listed.
4. Add a **viewing link** to Delivery (`vimeo.com/…`): `https://` is added; it opens in a new tab.
5. As the **read partner**: both sections; the screener plays. As the **edit partner**: upload too.
6. As the **external**: no Post-production, no Delivery.
7. Leave a video playing more than 15 minutes (or pause it that long, then seek): it carries on
   (the page asked for a new link). Optional.

## Distribution and notify (N)

1. As the owner, add three contacts: two **cast** with emails, one **crew** without email.
2. Add one with an email already on the list in other capitals: refused, "already on the list".
3. **Notify cast and crew** → Who: Cast → **Prepare the email** → **Open the draft…**: your own
   mail program opens a new message with the two addresses in **BCC**, the project named in the
   subject and body, and no attachment mentioned. Close it without sending. Prodmee sent nothing
   (Mailpit http://localhost:8030 stays empty for it).
4. **Copy addresses**: they are in the clipboard.
5. As **either partner** and as the **external**: no Distribution list section.

## Storage (Q)

1. **Company settings → Storage**: the use against 50 GB, the screener counted; remove a document
   in a project, reload: "… freed on <30 days later>".
2. In the console (your platform admin, with its code), open Acme Films → **Storage quota (GB)**:
   type 100 → Save; the company's Activity shows it. Empty it → Save (back to the default).

## Phone and languages (P)

1. At 375 px in Spanish: Budget (add a line in one department; one form opens at a time),
   Shortlist, Pre-production, Production, Post-production (play the screener), Distribution
   (prepare the email). Nothing scrolls sideways.
2. The Activity page names each change without names, emails or amounts (EN and ES).

## Sícala

No Sícala tool changes in P2-05 (DB-14). One check: on a project with depth, **Auto-fill** still
fills only the one-pager fields and writes nothing in Budget, Shortlist or Pre-production.

## Findings

**Walk 1 — Pedram, 2026-11-20, at `03f464a`: passed.** B1–B6, T1–T3, R1–R4, D1–D3, V1–V6, N1–N3,
Q1–Q2 and P1–P2 all pass, on desktop in English and at phone width in Spanish. Two findings, both
fixed in `44d4df4` ("P2-05: walk fixes"); Claude checks them on the screenshots (no re-walk).

| # | Finding | Fix |
|---|---|---|
| F1 | The Projects list's filter bar wraps to two lines even at 1900 px (nine controls) | The list uses the Board's content width. Both bars keep Search, Format, Genre, People (and Stage on the list); Origin, Budget, Co-production and Archived are under **More filters**, whose button counts the ones set; Clear resets them. One row at 1280, 1440 and 1920 px in EN and ES (ruling, Pedram and Claude, 2026-11-20) |
| F2 | The talent shortlist's rows are tall and loose | One compact line per name on desktop; the status menu as wide as its content; a normal-sized Add beside its two fields; wraps at 375 px |
