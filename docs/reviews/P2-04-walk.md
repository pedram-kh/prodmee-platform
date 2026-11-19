# P2-04 walk — sales, share links, showcases

Status: **Walk 1 done (desktop, EN); re-walk done at `b8ffe1a` (steps 1–12 pass); one finding, G1, fixed in `85341db`** · 2026-11-19 · Written by: Claude Code · Branch `chunk/p2-04-sales-share`,
not pushed (A-S1…A-S6 `84cf8c2`…`d275e25`, A-S7 the e2e and this package).

PROD-DATA RISK: NONE. Local stack only. `php artisan migrate` on your dev database adds five empty
tables (`buyers`, `pitches`, `project_share_links`, `showcases`, `showcase_projects`); no existing
row is written.

## Before you start: the tabs

Stop the API, Horizon and web tabs that are running from P2-03 (Ctrl-C in each), then start them
again from this branch. One command per Terminal tab:

1. Services (any tab, once):
   ```bash
   cd ~/Desktop/PROJECT/Gullio/prodmee-platform && git checkout chunk/p2-04-sales-share && docker compose up -d --wait
   ```
2. Migrate your dev database (you run this: it reads your `api/.env`):
   ```bash
   cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan migrate
   ```
3. Tab "API":
   ```bash
   cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan serve --port=8010
   ```
4. Tab "Horizon" (the worker checks every uploaded document):
   ```bash
   cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan horizon
   ```
5. Tab "Web":
   ```bash
   cd ~/Desktop/PROJECT/Gullio/prodmee-platform/web && nvm use && npm ci && npm run dev
   ```

Then open http://localhost:5180.

## People and browsers

- **Acme Films:** an **owner** (you), an **admin**, a **member on the project** you will share, a
  **member not on it**, and an **external on it**.
- **A partner company:** a **read partner** and an **edit partner** on one Acme project (as in P2-02;
  or one partner company whose access you switch between Can read and Can edit).
- **Two browsers for the client's pages:** one **not signed in** (a private window), and your own
  **signed-in** browser.
- Walk on **desktop and phone** (the browser's phone view, 375 px) and in **English and Spanish**
  (the language buttons on the client's page; your account language in the app).

## Sample files

Use only these (never a real client's script):
- `api/tests/Fixtures/documents/one-pager.pdf` (a two-page PDF): upload into **Pitch deck**.
- `api/tests/Fixtures/images/logo.png`: upload into **Files** (and as the company logo if you have
  none, so the client's page shows it).
- `api/tests/Fixtures/images/wide.png`: the project's **cover**.
- A CSV you make yourself, `budget.csv`, with two lines (`item,amount` and `Cast,120000`): upload
  into **Budget**.

## Sales (S)

| # | As | What to do | What should happen |
|---|---|---|---|
| S1 | Owner | Sidebar → **Sales** | Three tabs: Pipeline, Buyers, Showcases. The pipeline has six columns (Preparing, Sent, In review, Negotiation, Closed, Passed / No) |
| S2 | Owner | Buyers → New buyer: "Netflix", contact, role, territory, notes; Save | Listed. A second "netflix" (any case) is refused: "A buyer with this name already exists." |
| S3 | Owner | Pipeline → New pitch: a project, Netflix, status Preparing; Save. Another pitch for a second project | Both cards in Preparing, each naming its project and buyer |
| S4 | Owner | Drag one card to Sent (desktop); on the phone use the card's status menu | It moves; reload: it stays. Company activity: "moved the pitch Costa Norte → Netflix from Preparing to Sent" |
| S5 | Owner | Filter by project, then by buyer | Only the matching cards |
| S6 | Owner | Buyers → open Netflix → Delete | Refused: "This buyer has pitches. Move or delete them first." Delete a buyer with no pitch: gone |
| S7 | Member on one project | Sales | Only the pitch of the project they are on; the buyer list in full, each buyer counting only the pitches they see |
| S8 | Member | Open a buyer | No Delete (owners and admins only) |
| S9 | External | Sales is not in the sidebar; paste `/sales` | Sent home |
| S10 | Read or edit partner (in their own company) | Sales | Their own company's sales only: nothing of Acme's |

## Share a project (L)

Prepare the project first: a tagline, a logline, a concept; **notes** "Internal note"; a budget band;
the cover `wide.png`; `one-pager.pdf` in Pitch deck, `logo.png` in Files, `budget.csv` in Budget.

| # | As | What to do | What should happen |
|---|---|---|---|
| L1 | Owner | The Documents panel | **"Client-visible"** on Pitch deck and Files; **"Internal"** on Scripts, Series bible and Budget |
| L2 | Owner | **Share with client** (project header) | The dialog lists what the client sees and what never ("Never the stage, origin, budget, notes…"); "not shared" and **Create link** |
| L3 | Owner | Create link | The link, **Copy link**, **Preview as the client**; **Share documents** is **Off**, with "Clients will see and download the files in Pitch deck and Files (not your partners' uploads)."; "Expires on" empty; "Not opened yet" |
| L4 | Owner | Copy link; paste it in the **signed-out** browser | The company's name and logo, the one-pager (cover, tagline, concept…), **no** stage, budget or notes, **no documents**. "Shared through Prodmee" at the foot |
| L5 | Owner | Turn **Share documents** on; reload the client's page | Documents: one-pager.pdf and logo.png; **not** budget.csv. Open the PDF (new tab), Download it. After a minute a copied file link has expired |
| L6 | Owner | Reload the dialog | "Opened N times · last …" (no names, no places) |
| L7 | Owner | Set **Expires on** to tomorrow; then clear it | Saved each time ("Share link updated."); the client's page keeps working |
| L8 | Owner | Open the link in your **own signed-in** browser | The same client's page, not the app; your sidebar does not appear |
| L9 | Owner | **New link** → confirm | The link changes. The old link in the signed-out browser: **"This link is no longer available"** |
| L10 | Owner | **Stop sharing** → confirm | The client's page: "no longer available". The dialog: not shared, Create link |
| L11 | Owner | Share again; **archive** the project | The client's page: "no longer available". Restore it: the page is back |
| L12 | Admin | Share with client | Allowed (as the owner) |
| L13 | Member on the project | Share with client | Allowed |
| L14 | Member not on the project | Paste the project's address | "This project is not here" (nothing to share) |
| L15 | External on the project | Open it | **No Share with client**; no "Client-visible" or "Internal" badges |
| L16 | Read partner, edit partner | Open the shared project | **No Share with client**. An edit partner's upload into Pitch deck never appears on the client's page (L5) |
| L17 | Anyone | The client's page in Spanish (language buttons) | Every word in Spanish, "Este enlace ya no está disponible" when it stops |
| L18 | Owner | Company activity | "shared … with a link", "changed the share link", "made a new share link", "stopped sharing"; never the link itself |

## Showcases (W)

| # | As | What to do | What should happen |
|---|---|---|---|
| W1 | Owner | Sales → Showcases → New showcase: a title, a note, tick two projects (the order you tick is the order shown), Save | Listed with its projects "A · B"; Share documents off |
| W2 | Owner | **Preview** (or copy) → open in the signed-out browser | The title and note, the company, two cards in order; no stage, budget or notes |
| W3 | Client | Open a card | That project's one-pager; **Back to the showcase**. Documents only after you turn Share documents on in the showcase (Edit) |
| W4 | Owner | Edit: drop one project; Save | The client's page shows one card. Archive the remaining project: "no longer available" |
| W5 | Owner | New link → confirm; Delete → confirm | Each time the old link says "no longer available" |
| W6 | Member on project A only | Showcases | Only showcases whose projects they all see. Owner's showcase with A and B: **not listed**. Creating one with A: allowed |
| W7 | External, partners | Showcases | Not offered (no Sales); a partner sees only its own company's |

## Phone and languages

| # | What to do | What should happen |
|---|---|---|
| P1 | Every page above at 375 px | No sideways scroll; dialogs fit; on the project page the Share button is an icon |
| P2 | The client's pages at 375 px | The one-pager and cards in one column; Open and Download reachable |
| P3 | Spanish throughout | Ventas, Embudo, Compradores, Showcases, "Compartir con cliente", "Visible para el cliente", "Interno" |

## Sícala

No Sícala tool changed in P2-04 (DA-T16): sales, share links and showcases are not tools.
Nothing to walk for Sícala in this chunk.

## Findings

### Walk 1 — Pedram, 2026-11-18, at `6880ed1` (desktop, English)

**Passed:** S1–S10, L1–L17, W1–W7.
**Not walked yet:** phone width and Spanish (P1–P3, and L18); they are part of the re-walk.

Findings, all fixed in `d35a5be` "P2-04: walk fixes" (the review's "Walk fixes" section has each
change and its test):

| # | Finding | Fix |
|---|---|---|
| F1 | With no pitch the pipeline showed "No pitches yet" instead of the board | The six columns always show, each "— Empty —" until it has a card (as the project Board); the "No pitches yet" hint and a New pitch button sit above the board |
| F2 | The sales board did not fill the screen as the project Board does | The route fills the viewport; the board takes the height left; columns share the width (never below the Board's minimum), reach the bottom and scroll inside themselves; sideways only when they do not fit; on a phone the Board's 240 px snapping columns and a status strip. e2e geometry at 1920, 1440, 1280 and 375 px |
| F3 | The filters were not the Board's filter bar | The Board's filter bar frame (one component now): side by side, one control height, each as wide as its content, Clear and "N shown" |
| F4 | The primary action moved between tabs | New pitch, New buyer and New showcase are the header's button on every tab (top right, as New project on the Board); an empty tab repeats it under its "No … yet" text |
| F5 | The header always counted pitches | "N pitches", "N buyers", "N showcases" by tab |
| F6 | The showcase's projects were tick boxes (a company may have a hundred projects) | A searchable picker: type to filter (case and accents ignored), chosen projects as numbered removable chips in the order chosen (the showcase's order), keyboard and screen-reader usable, fits at 375 px. Also the pitch dialog's project and buyer, and the pipeline's two filters |
| F7 | (Q-T) the i18n check missed a key used in code but absent from both locales | `i18n:check` now also fails on such a key; run on the tree before the fix (`2ae9d23`) it names `ui.save` |
| F8 | The standing rule (Pedram, 2026-11-18) | Recorded in `PROCESS.md` §3 and `CLAUDE.md` §3 and §8 |

### Re-walk (for Pedram)

1. On desktop, English: F1–F6 above.
   - Sales with no pitches (a company with none, or before the first): six empty columns, the hint
     with New pitch.
   - The board fills the screen at your window size; a column with many cards scrolls inside.
   - The filters: type part of a project or buyer name, pick it; Clear; "N shown".
   - Switch tabs: the button stays in the same place; the count changes.
   - A showcase: type to find projects; the chips show the order; remove one; Save; the client's
     page shows that order.
2. The phone-width and Spanish pass not yet walked: S1, S3, L3, L4, L5, W2 at 375 px in Spanish
   (and P1–P3).

### Re-walk — Pedram, 2026-11-19, at `b8ffe1a`

**Passed: steps 1–12.** Desktop in English (F1–F6), then phone width in Spanish (S1, S3, L3, L4,
L5, W2, P1–P3). That included creating a project on the phone several times by hand; it never
failed for him (the STOP below explains why a person does not hit it).

One finding, and the answers Claude asked for, all in `85341db` "P2-04: re-walk fixes" (the
review's "Re-walk fixes" section has each change, its test and its break-revert):

| # | Finding or question | Fix |
|---|---|---|
| G1 | The add button belongs in the page, not the top bar | One add button per tab (New pitch, New buyer, New showcase) on the row of the Pipeline / Buyers / Showcases tabs, at the right, in the same place on every tab, empty or not. The top bar keeps the title and the count. The "No … yet" texts lose their buttons. At 375 px the button wraps under the tabs, still at the right, with no sideways scroll |
| STOP | The phone e2e whose Create created nothing | Proved: Create was pressed before the format list had arrived; the empty, required Formato select made the browser refuse the form. Not an animation (the dialog has none). The dialog now waits for its lists: busy, and Create cannot be pressed until they are in |
| R1 | The project id in the share page's answer | Removed (the page never read it); the showcase's cards keep it |
| R2 | A failed or rate-limited request must not count a view | Committed tests, for both pages |
| R3 | The `company` block with a logo | Asserted exactly, with a logo as well as without |

**No re-walk by Pedram for G1** (Claude's ruling): Claude checks the button's place from the
refreshed screenshots and the e2e assertion.

