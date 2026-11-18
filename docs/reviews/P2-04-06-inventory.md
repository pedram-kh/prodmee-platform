# P2-04–06 inventory — buyers, pitches, share links, showcases; depth; Sícala's Slate tools

Status: Read-only inventory · 2026-11-18 · Author: Claude Code · Branch `chunk/p2-04-sales-share`
(from `main` at `a945f35`, which matched `origin/main`; the first commit on it, `e180815`, corrected
P2-06's wording and the P2-03 review header)

PROD-DATA RISK: NONE — read-only; one new docs file. Nothing was written anywhere else.

One combined run (Pedram, 2026-11-18): one inventory, one round of rulings, one plan; then three
builds (P2-04, P2-05, P2-06), each with its own walk, review and push.

Sources and how they are cited:
- **vJul23 N**: line N of the prototype `docs/reference/prodmee-slate-content-crew-ep_vJul23l.html`.
  The embedded apps from 5079 and 5429 on are excluded.
- The old platform under `content.prodmee/`, read only, with no `.env*` file opened:
  - **A/** = `prodmee-slate-api/`;
  - **W/** = `prodmee-slate-web/`;
  - **M** = `A/database/migrations/2026_06_14_200000_create_slate_schema.php`;
  - **MS** = `A/database/migrations/2026_07_07_000000_create_showcases_tables.php`;
  - **vJun30 N** = `content.prodmee/prodmee-slate_vJun30.html`.
- This repository at `e180815`, cited by path from the repository root.
- The production image `prodmee-api:local`, inspected read-only (`docker run --rm --entrypoint sh`).
- Anthropic's documentation, read 2026-11-17 and 2026-11-18 where cited.

How it was made: four read-only research passes (parts A, B, C and the cross-cutting facts),
consolidated here. Before writing, these claims were checked again against their sources:
- the six pitch statuses (vJul23 1855–1862);
- the old API returning every buyer (`A/app/Http/Controllers/BuyerController.php:11-14`);
- the four public routes (`api/tests/Feature/PublicRoutesTest.php`);
- no PDF tool in the image (`which pdftotext mutool gs` finds none);
- one proposal a turn (`api/app/Domain/Sicala/Conversations/TurnRunner.php:270-278`);
- the `mail.notify_cast_crew` flag (`docs/feature-flags.md:25`);
- the pre-registered pii rows (`docs/security/pii-map.md:71-73`);
- tenancy row X6 (`docs/security/tenancy.md:152`).

Question and decision labels are per part:
- questions for Pedram **QA1–QA12**, **QB1–QB12**, **QC1–QC12**;
- decisions for Claude **DA-…**, **DB-…**, **DC-…**.

Both lists are at the end, kept apart.

---

## The premises that change the plan most

Each is shown with evidence in its part's "Premises overturned".

1. **Sales leak in both sources.**
   - Prototype buyers are global: a buyer's pitch chips and its delete cascade ignore who may see
     them (vJul23 1999, 2029–2035).
   - The old API sends every buyer, and the pitches of their projects, to externals
     (`A/app/Http/Controllers/BuyerController.php:11-14`, `PitchController.php:13-22`,
     `W/src/stores/slate.js:25-29`). P2-02's premise 8 is confirmed (A2, A7).
2. **A pitch has no price, no next-step date and no company.** It has six statuses (vJul23
   1855–1862), a last-contact date and one "Next step / notes" text (A1).
3. **The share page's own promise is wrong both ways** (vJul23 2195).
   - It leaks the origin ("CO-PRODUCTION") and partner names, and hides the stage.
   - It always appends decks, general files and all links (A3).
4. **Old share tokens are plain, unthrottled and never expire.** They are `shr_`/`sc_` plus 24
   random characters, with no noindex. MIGRATION-PLAN keeps them "unchanged", which fixes the token
   validator and the public paths now. A hash-only token cannot be copied again later, so the token
   scheme is a decision (A5, A8, DA-T1).
5. **This repository's audience rule is a deny-list.** `ProjectAccess::seesDocuments` hides only
   budget from externals, so a new `client` audience added to it would see budget documents. Public
   pages need their own field and collection allowlist (A6).
6. **Externals see all of B1–B6 in the prototype**, budget tracker and distribution emails included
   (vJul23 2515–2526, 1742–1748). This repository already hides the budget tier and budget documents
   from them, so each new section needs an audience ruling (B8).
7. **"Notify cast and crew" sends nothing from the server.**
   - It opens the person's own mail client with a `mailto:?bcc=` draft (vJul23 3767–3794).
   - The flag `mail.notify_cast_crew` ("Off → opens a mail draft") is registered and not built.
   - Sending from the platform needs SES, unsubscribe, suppression, bounces and limits; none exists
     (B5, X2).
8. **"Version" is a stack of separate files per bucket**, one marked CURRENT (pinned, else newest),
   not a version chain (vJul23 3804–3851). P2-03's 20-per-collection limit cannot hold a shoot's
   dailies (B4).
9. **Post and delivery are video** in the prototype. This repository accepts no video, caps a file
   at 50 MB, has no `media-src` in the CSP and no storage quota (TD-059) (B6).
10. **The old platform has none of B1–B6.** Phase 8 imports nothing for P2-05 beyond the budget
    file slot P2-03 already maps (B7).
11. **The production image has no PDF reader.** There is no poppler, mutool, gs or imagick. Page
    counts come from a regex that gives no count for object-stream PDFs
    (`api/app/Domain/Platform/Documents/DocumentChecker.php:52`). P2-06's whole-document reading
    needs a clearance item (C4).
12. **Sícala's write path is not ready for project tools.**
    - Its `allowed()` check sees no project.
    - One proposal is allowed a turn (`TurnRunner.php:274`).
    - A pre-proposal policy hook and multi-field proposals are needed. This is a change to Sícala's
      core, so the live-ai group is run for P2-06 (C2, C7).
13. **A feature script read as text is about 216k–300k characters**, over today's 200k cap. Read
    whole as text it costs about $0.30 on a first turn and $0.012 cached, against about $1.35 as a
    120-page PDF (C4).
14. **Chat files have nowhere to live:** no collection or table exists (C5).

---

# Part A — P2-04: buyers, pitches, share links, showcases

Citation keys as at the top of this file.

---

### A1. Pitches

#### The prototype

**Data.** A pitch is `{id, projectId, buyerId, status, lastContact, next}`: seed vJul23 1456–1464,
create vJul23 1990–1991. Nothing else is stored. There is **no amount, price or deal value, no
next-step date, no owner or author, no company, and no created or updated time**.
- `lastContact` is an ISO date string or `''`.
- `next` is one free-text field labelled **"Next step / notes"** (vJul23 1933, 1976). The
  placeholder is "e.g. Send one-sheet, schedule meeting…" (vJul23 1976).

**Statuses** (`PSTAGES`, vJul23 1855–1862), in this order, with their colours:

| id | label | colour |
|---|---|---|
| `preparando` | Preparing | #6b8299 |
| `enviado` | Sent | #5599dd |
| `revision` | In review | #ccbb44 |
| `negociacion` | Negotiation | #d98a44 |
| `cerrado` | Closed | #4dcc88 |
| `pasado` | Passed / No | #9a5a5a |

`pstageById` falls back to the first status, Preparing (vJul23 1863).

**Where it lives.** The nav item "Sales" (◇) goes to `activeNav='ventas'` (vJul23 1520–1521).
- The page title is "Platform sales", with the role pill and two tabs, **Pipeline** and **Buyers**
  (vJul23 1612–1628).
- The action button is "New pitch" on Pipeline and "Add buyer" on Buyers (vJul23 1614–1616).
- `ventasTab` defaults to `'pipeline'` (vJul23 1865).

**The pipeline board** (`viewPipeline`, vJul23 1875–1885) has one column per status.
- Each column header shows a dot, the label and a count. An empty column reads "— Empty —".
- With no pitches at all the page says "No pitches yet / Create one to start tracking"
  (vJul23 1876). With filters that match nothing it says "No matches / Try adjusting filters or
  search" (vJul23 1626).
- Cards keep the array's insertion order. Nothing sorts them.

**The pitch card** (`pitchCard`, vJul23 1886–1898):
- the buyer's platform, plus " · territory" when there is one (in the `fmt` slot);
- the project title;
- `next`, when set;
- a footer reading `LAST CONTACT · 20 may` or `NO CONTACT`. `fmtDate` uses the **Spanish month
  abbreviations** (`MES`, vJul23 1872–1873) even in the English UI, which is an i18n defect.

**Drag.** A card is draggable only when `currentUser().type!=='external'` (vJul23 1889).
- A drop calls `movePitchStatus` (vJul23 2161–2166), which returns early for an external and when
  the status has not changed, then saves (vJul23 2173–2177).
- A click straight after a drag is suppressed (vJul23 2150–2152, 2168).
- The shared drag code is vJul23 2143–2166.

**The pitch modal** (`openPitch`, vJul23 1913–1936):
- the subtitle "Pitch · {format}" and the project title as heading;
- **Buyer**: a select of every `state.buyers` entry ("platform — territory"), plus "+ Add new
  buyer…", which shows a "New buyer / platform name" input (`onBuyerSel`, vJul23 1994);
- **Last contact** (date input);
- **Status** as pills. A pill **saves at once** (`setPitchStatus`, vJul23 1937), without Save;
- **Next step / notes** (textarea);
- DELETE (with `confirm('Delete this pitch?')`, vJul23 1952), Close and Save.

`savePitch` (vJul23 1938–1950) can create a buyer inline with **only a platform**. Contact, role and
territory are then stored as the literal string `'—'` (vJul23 1945).

**New pitch** (`openNewPitch`, vJul23 1956–1980):
- **Project**: a select of `visibleProjects()`. With none, an alert says "You have no projects
  available to create a pitch." (vJul23 1958);
- **Buyer**, with "+ Add new buyer…";
- **Initial status** (select of all six);
- **Last contact**;
- **Next step / notes**.

Create is `createPitch` (vJul23 1981–1993) and moves to the Pipeline tab. **No uniqueness**: the same
project can be pitched to the same buyer twice.

**Filters.** The pipeline reuses the **Slate filter bar** (`filterBar`, vJul23 2376–2401) through
`filterPitches` (vJul23 2365–2375):
- search matches the project **title** or the buyer **platform**;
- format, genre, **origin**, **budget tier**, co-production and **People** (People for admins only,
  vJul23 2397) all filter on the pitch's **project** (`matchProject`, vJul23 2346–2360);
- "N shown" and Clear.

There is **no filter by status, buyer, territory or date**: the columns are the statuses. A live
search refreshes through `refreshSales` (vJul23 2445–2461). A pitch whose project is gone is kept
unless a format filter is set (vJul23 2370).

**Who sees pitches.** `visiblePitches()` returns the pitches whose project is in `visibleProjects()`
(vJul23 1868–1871). `visibleProjects` (vJul23 1479–1486) gives:
- an admin: every project of the active company, **co-produced ones included** (`inCompany` checks
  `projectCompanies` = owner plus `coCompanies`, vJul23 1476–1477). So **a partner company's admin
  sees the owner's pitches** on a shared project;
- a member: the projects they are a member of;
- an external: the projects they collaborate on. But **externals have no nav at all**
  (`const nav = u.type==='external' ? '' : …`, vJul23 1511), so they never reach Sales.

**Who changes pitches.** Only drag and `movePitchStatus` check the role (external blocked).
`openPitch`, `savePitch`, `setPitchStatus`, `deletePitch` and `createPitch` check nothing
(vJul23 1913–1993). Any non-external who can reach the page can create, edit and delete pitches.

**Sícala** (P2-06 scope):
- the context includes every pitch (`project`, `buyer`, `status`, …, vJul23 2851) and every buyer
  (vJul23 2849), **unfiltered**;
- the prompt describes `create_pitch` and `update_pitch` (vJul23 2819);
- the executor is vJul23 2991 (create) and 3057–3063 (update). It finds a pitch by project and
  buyer; with several pitches and no buyer given it answers "Multiple pitches for … — specify the
  buyer" (vJul23 3061).

#### The old platform

- **Table `pitches`** (M:77–84): `id`, `project_id` FK cascade, `buyer_id` FK **cascade**,
  `status` string default `'preparando'`, `last_contact` date nullable, `next` text nullable,
  timestamps. No unique, no company.
- **Statuses** are in `A/config/slate.php:19-26`, the same six ids, labels and colours as the
  prototype.
- **Model** `A/app/Models/Pitch.php:12-25`: casts `last_contact` to date; belongsTo project and buyer.
- **Controller** `A/app/Http/Controllers/PitchController.php`:
  - `index` (:13-22) returns the pitches of `Project::visibleTo($user)` with `buyer` (**the whole
    buyer row, notes included**) and `project:id,title,format`. **No writer check: externals get
    them**;
  - `store` (:24-38), `update` (:40-53), `setStatus` (:55-63) and `destroy` (:65-72) need
    `isWriter()` (admin or member, `A/app/Models/User.php:38-41`) and a visible project (:84-88);
  - the status rule is `Rule::in(config ids)` (:74-77).
- **Routes**: `A/routes/api.php` (Pitches block): GET/POST `/pitches`, PUT/DELETE
  `/pitches/{pitch}`, POST `/pitches/{pitch}/status`.
- **Web**: `W/src/views/SalesView.vue` has the tabs Pipeline and Buyers (:99-100), the board with
  native drag (`draggable="true"`, :115; `onDrop` :20-28), the pitch modal (Project, Buyer, Status
  pills, Last contact, **"Next step"**, :151-162) and the buyer modal (:175-181). It has **no filter
  bar and no inline "add buyer"**.
- The router limits Sales to writers (`W/src/router/index.js:14`, `meta.writer`; :38 sends externals
  back to the slate). The sidebar hides Sales from externals (`W/src/components/AppSidebar.vue:41`).
  **But the store loads `/buyers` and `/pitches` for everyone at start-up**
  (`W/src/stores/slate.js:24-35`), externals included.

#### This repository

Nothing is built yet:
- 03-DATA-MODEL §6 plans `pitches` (C) with `company_id, project_id, buyer_id, status (preparing,
  sent, in_review, negotiation, closed, passed), last_contact_on?, next_step?`
  (`docs/03-DATA-MODEL.md:184`);
- the importer maps the old Spanish ids to the English ones (`docs/MIGRATION-PLAN.md:58-59`;
  `docs/03-DATA-MODEL.md:400`);
- "Not built from §6: buyers, pitches, project_share_links, showcases, showcase_projects (P2-04)"
  (`docs/03-DATA-MODEL.md:269-270`);
- no route, model or web file mentions pitch, buyer or showcase (grep of `api/app` and `web/src`).

---

### A2. Buyers

#### The prototype

**Data.** A buyer is `{id, platform, contact, role, territory, notes}` (seed vJul23 1448–1455;
create vJul23 2055–2057).
- There is **no company on a buyer**: `state.buyers` is one global list across every company.
- There is no email, no phone and no link to a person account.

**The add-buyer modal** (`openAddBuyer`, vJul23 2037–2053):

| Label | Placeholder | Required |
|---|---|---|
| Platform / company | "Netflix, Prime Video, Movistar+…" | Yes (focus when empty) |
| Contact | "Contact name" | No |
| Position | "Acquisitions, Originals…" (stored as `role`) | No |
| Territory | "LatAm, Spain, Global…" | No |
| Notes | — | No |

Empty contact, role and territory are stored as **`'—'`** (vJul23 2056). After saving, the page
moves to the Buyers tab.

**The Buyers tab** (`viewBuyers`, vJul23 1900–1910):
- the heading "Buyers · {count of ALL buyers}";
- cards with an initials avatar of the platform, the platform name, "contact · role", and
  `TERRITORY · N PITCH(ES)`. N counts `visiblePitches()` only.

**The buyer modal** (`openBuyer`, vJul23 1997–2022):
- the subtitle "Buyer · territory"; the platform is editable in the heading;
- Contact, Position, Territory and Notes;
- **"Pitches with {platform}"**: chips with a status dot and "project title · status label". A chip
  opens that pitch. **This list is `state.pitches.filter(p=>p.buyerId===id)`, every pitch, not
  `visiblePitches()`** (vJul23 1999). So a member sees the titles and statuses of pitches on
  projects they cannot see;
- DELETE, Close and Save.

`saveBuyer` (vJul23 2023–2028) keeps the old platform when the new one is empty.

**Delete** (`deleteBuyer`, vJul23 2029–2035) asks "This buyer has N associated pitch(es), which will
also be deleted. Continue?". N counts all pitches, not the visible ones. It then **cascades: every
pitch of that buyer is removed**, including pitches on projects the person cannot see. There is no
role check.

**Sícala** has a `buyer` action that creates or updates (vJul23 3051–3056). It refuses a duplicate
name ("Buyer already exists"; `asstResolveBuyer` matches the name exactly, then by substring,
vJul23 2885). The UI itself allows duplicates.

#### The old platform

- **Table `buyers`** (M:67–75): `platform` string, `contact`, `role` and `territory` nullable
  strings, `notes` text nullable. No company (single tenant), no unique.
- **Controller** `A/app/Http/Controllers/BuyerController.php`:
  - `index` (:11-14) is `Buyer::orderBy('platform')->get()`, **with no role check**;
  - store, update and destroy need a writer (:16-39, :41-44). Validation (:46-55): `platform`
    required (max 255), the rest optional; notes unbounded;
  - `destroy` says "cascades to pitches" (:36; FK cascade M:80).

**The P2-02 premise is verified.** P2-02 inventory premise 8
(`docs/reviews/P2-02-inventory.md:60-65`) says the old platform gives externals "the whole buyer
list (`A/app/Http/Controllers/BuyerController.php:11-14`)". It is correct, and it is worse than
stated:
1. `BuyerController::index` (:11-14) has no `ensureWriter` and returns every column (contact name,
   role, territory, notes).
2. `PitchController::index` (:13-22) returns the pitches of the external's projects with the full
   `buyer` relation.
3. The web store requests both for every signed-in user (`W/src/stores/slate.js:25-29`). The data
   reaches an external's browser even though the route guard and the sidebar hide the page.

P2-02 inventory line 157 also records it ("read all buyers (`BuyerController.php:11-14`) and the
pitches of their projects (`PitchController.php:13-21`)").

#### This repository (planned)

- `buyers` (C): `company_id, platform, contact?, contact_role?, territory?, notes?`
  (`docs/03-DATA-MODEL.md:183`). `role` is renamed `contact_role`.
- pii-map already lists `buyers.contact` ("Third-party contact | Company export | Company decides |
  2", `docs/security/pii-map.md:72`). `contact_role` and `notes` are not listed.

---

### A3. The single-project share link

#### Managing it (the prototype)

**The entry point** is the one-pager's "Share" or "Shared" button. It shows only when
`opts.edit && canShareProject()` (vJul23 2482), and its title is "Client link active — manage it"
or "Create a client link". `canShareProject()` is `['admin','member'].includes(u.type)`
(vJul23 2876).
- The project card shows a link icon ("A client link is active") when
  `canShare && p.shareToken` (vJul23 1699, 1709).
- For co-productions: a partner company's admin or member sees the shared project
  (`visibleProjects`), so **a partner can create, regenerate and revoke the owner's share link**.

**The modal** (`openShare`, vJul23 2186–2221). The ✕ returns to the project. The subtitle is
"Share · read-only".
- Banner: "Anyone with this link opens a read-only client view of this project — **format, genre,
  stage and logline only**. Internal notes, budget and team are never shown." (vJul23 2195).
- **On:**
  - a read-only "Share link" input (click selects it) and **Copy** (`copyShare` uses execCommand
    plus `navigator.clipboard`; "LINK COPIED" flashes for 1.6 s; vJul23 2225–2231);
  - a green banner: "Sharing is ON. Send this link to a platform or network. Once deployed it
    becomes a real public link; revoke it any time to cut access.";
  - the footer: **REVOKE LINK**, **Regenerate**, **Preview** and "Back to project".
- **Off:** the banner "Sharing is OFF. Generate a link to give a platform or network read-only
  visibility of this project.", with Cancel and **Generate link**.

The actions:
- **Enable**: `enableShare` sets `p.shareToken=genToken()` (vJul23 2222).
- **Regenerate**: `regenShare` asks "Generate a new link? The current one will stop working."
  (vJul23 2223).
- **Revoke**: `revokeShare` asks "Revoke this link? Anyone who has it will lose access." and sets
  the token to null (vJul23 2224).
- **Preview**: `previewShare` sets `_previewing`, goes to `#p/<token>` and shows a
  "← Exit preview" button (vJul23 2232–2233, 2260).
- **The token**: `'shr_'+Math.random().toString(36).slice(2,10)+Date.now().toString(36).slice(-4)`
  (vJul23 2184). That is about 41 bits from a non-cryptographic generator plus a time suffix.
  Prototype only.
- **The link**: `origin+pathname+'#p/'+token` (vJul23 2185), a **fragment**, so it never reaches a
  server. The router is vJul23 2235–2243.
- **Sícala**: `share_link` generates, regenerates or revokes (vJul23 3045–3050).

#### What the client page shows (`renderShareView`, vJul23 2258–2265)

When the token is unknown, the page reads "This link is no longer available. The project may have
been unshared or the link revoked." (vJul23 2262), with no company branding.

Otherwise it is `shareShell(onePagerHTML(p,{internal:false,edit:false,close:false,share:true}) +
shareMaterialsHTML(p), company)`.

**1. Shell** (`shareNav` and `shareFooter`, vJul23 2247–2255):
- nav: the company logo, or its name when there is no logo, then "Powered by [Prodmee]". The tag is
  "Confidential · Private presentation";
- footer: "Presented by {company name or Prodmee} · Confidential", and "Powered by" when there is a
  company.

**2. The one-pager in share mode** (`onePagerHTML`, vJul23 2464–2530). In order:

| Element | Shown? | Source line | Notes |
|---|---|---|---|
| Tools row (Greenlight, Edit, Share, Executive Producer, Ask Sícala, ✕) | No | 2476–2486 | Each needs `opts.edit` or `opts.close` |
| Cover in the hero | **Yes** (`p.coverImage`), or a gradient | 2501 | |
| Eyebrow: format | **Yes** | 2470 | |
| Eyebrow: " · CO-PRODUCTION" | **Yes when `origin==='externo'`** | 2470 | **Leaks `origin`**, which this repo hides even from externals |
| Stage badge | **No** (`badge = opts.share ? ''`) | 2473–2474 | The banner says "stage"; the page does not show it |
| Company line `_coLine` | **Yes**: "Owner × Partner · Partner" | 2471–2472 | Partner company names are public |
| Title | Yes | 2504 | |
| Hook: tagline, **else** logline | Yes, one of the two | 2467, 2508 | The logline is hidden when there is a tagline |
| "The concept" | Yes, when set | 2509 | |
| "Why now" and "References" (a list split on commas and newlines) | Yes | 2488–2489, 2510 | |
| "Cast & talent" (`participants`) and "Format" (genre, language, episodes, territory) | Yes | 2490–2491, 2511 | Genre is in the Format list |
| "Packaging & production" | Yes | 2512 | |
| Internal block: Stage, Budget (tier), Internal notes | No (`opts.internal` false) | 2493–2498 | |
| Checklist, budget tracker, shortlist, pre-production, production, post and delivery buckets | No (`!opts.share`) | 2514–2520 | |
| Files, links, decks, scripts, bible, budget docs blocks | No (`!opts.share`) | 2521–2526 | Decks, files and links come back through Materials |
| Comments | No | 2527 | |
| Foot | "SHARED WITH YOU BY PRODMEE · PRIVATE READ-ONLY VIEW" | 2528 | |

**3. Materials** (`shareMaterialsHTML`, vJul23 4057–4067). These are **always appended on the
single-project link**: there is no option (vJul23 2264).
- every **pitch deck** (tag "Deck") and every **general file** (tag "File"). Each row shows an icon,
  the label or name, "tag · size", and **Open** and **Download** buttons when `url` is set;
- every **link** ("label or url", "Link", Open);
- the card heading is "Materials"; nothing is rendered when there are none.

Scripts, the bible and budget documents are never included.

#### Where the badges disagree with the page

P2-03 inventory premises 1 and 2 (`docs/reviews/P2-03-inventory.md:21-34`) cover part of this.
- **"👁 Client-visible"** ("Shown to the client in shared links") is hard-coded on the Files
  heading (vJul23 2284) and the Pitch deck heading (vJul23 3390). No per-file flag drives it. It
  matches what Materials includes (decks and files).
- **"Internal"** ("Never shown to clients") appears on Scripts (vJul23 3358), Series bible
  (vJul23 3442) and Budget (vJul23 3536). These are indeed excluded from share pages, but in the
  prototype externals still see them in the app (P2-03 premise 1).
- **Links carry no badge** (`linksBlock`, vJul23 2300–2303), yet **every link goes to the client**
  (vJul23 4066). This is an undeclared exposure: a Drive or Frame.io link meant for the team becomes
  public.
- **The share modal's banner** (vJul23 2195) promises "format, genre, stage and logline only". The
  page shows **more**: cover, concept, why now, references, cast, packaging, language, episodes,
  territory, co-production line and partner names, decks, files and links. It also shows **less**:
  no stage, and no logline when there is a tagline.
- **The old platform's banner** is accurate for the old page: "Anyone with the link sees a clean
  one-pager — no budget, internal notes, comments or team. Nothing else is exposed."
  (`W/src/components/ShareModal.vue:42-45`).
- In this repository the badges are not shown (P2-03 plan, prototype coverage row,
  `docs/reviews/P2-03-plan.md:20`). "P2-04 decides what a client sees"; "Share links and showcases
  (P2-04) add a `client` audience to the rule; the prototype's 'Client-visible' badges return then"
  (`docs/reviews/P2-03-plan.md:563-564`). The comments hint already promises "never shown on a
  shared link" (`web/src/i18n/en.json:1179`).

#### The old platform's share modal

`W/src/components/ShareModal.vue`:
- **Enable share link** (:59), then a "Public link" field with Copy (:48-50), **Regenerate** (:53;
  confirm "Generate a new link? The old one will stop working.") and **DISABLE SHARING** (:54;
  confirm "Disable sharing for this project?");
- the URL is `${origin}/share/${token}` (:16), a **path** and not a fragment;
- there is **no Preview**.

The public page is `W/src/views/ShareView.vue`. It fetches `/api/share/:token` (:14), renders
`OnePager` with `share` (:35), and shows "Link not found / This share link is invalid or has been
disabled." on error (:29-33). OnePager in share mode shows the eyebrow with "· CO-PRODUCTION" when
`origin === 'externo'` and a "READ-ONLY" badge (`W/src/components/OnePager.vue:25, 35-37`). **The old
single-project link has no materials at all** (A5).

---

### A4. Showcases

#### The prototype

**Data.** A showcase is `{id, token, title, note, projectIds[], shareDocs, companyId, created}`
(vJul23 4051; Sícala 3208).
- `companyId` is the active company, or else the company of the first project (vJul23 4051).
- `created` is `Date.now()`.

**Where it lives.** The nav item "Share" (↗) (vJul23 1524–1525), for every non-external, members
included.
- The page is titled "Client shares" with a "New showcase" button (vJul23 1665–1669).
- With none: "No client shares yet / Create a showcase to present a chosen set of projects to a
  client — they see only what you pick, nothing else." (vJul23 3989).

**The list** (`viewShowcases`, vJul23 3985–4029) is filtered by the active company
(`!sc.companyId||sc.companyId===scope`, vJul23 3987–3988). Each card shows:
- the title, or "Untitled showcase", and the note;
- the **titles of every project in it** (`state.projects`, **not filtered by what the viewer can
  see**, vJul23 3996, 4003). A member sees the titles of projects they are not on;
- tags: "N project(s)", "Documents shared" or "No documents", the company name and the created
  date;
- the link with a Copy icon (`copyText`, vJul23 3983), and the hint "The full link works once the
  app is deployed…" inside the preview (vJul23 4020);
- actions: **Preview** (vJul23 4056), **Edit**, **Regenerate** ("Generate a new link (revokes the
  old one)"; confirm "Generate a new link? The current link will stop working.", vJul23 4055) and
  **Delete** (confirm "Delete this showcase? Its link will stop working.", vJul23 4054).

There is no separate revoke or disable: removing access means deleting the showcase.

**The create and edit modal** (`showcaseModal`, vJul23 4030–4041). The subtitle is "New showcase" or
"Edit showcase", the heading "Client share".

| Field | Detail |
|---|---|
| Title | Placeholder "e.g. Slate for Netflix — Q3". **Not required**: an empty title saves and shows "Untitled showcase" (vJul23 4046, 4006) |
| Note | "Note (optional, shown to the client)", placeholder "A line of context for the client" |
| Documents | Checkbox "Let the client view & download documents (pitch deck and files)", **on by default** (vJul23 4037) |
| Projects to include · N | Checkboxes of `visibleProjects()`, each with title and "format · stage" (vJul23 4032, `scStageLabel` 3984) |

The buttons are Cancel and "Create link" or "Save" (vJul23 4040).

- **Order**: the projects keep the checkbox order (the order of `visibleProjects()`,
  vJul23 4048). There is no reorder control.
- **Data-loss premise**: `saveShowcase` (vJul23 4045–4053) replaces `projectIds` with the ticked
  boxes, and the picker lists only `visibleProjects()`. **When a member edits a showcase that holds
  projects they cannot see, those projects are silently dropped.**
- **Co-productions**: `visibleProjects()` includes co-produced projects for an admin, so **a partner
  can put the owner's project into the partner's showcase**, documents included.

**The client's page** (`renderShowcaseView`, vJul23 4068–4082). A showcase that is gone shows "This
link is no longer available. The showcase may have been deleted or the link revoked."
(vJul23 4072).
- **Gallery** (`#s/<token>`):
  - the hero has the company logo or name and "Powered by", the eyebrow "Curated slate · N
    project(s)", the title (or "Selected projects") and the note;
  - a grid of cards: cover (or a two-letter monogram) with a format chip, the title, the tagline or
    logline, and "View project →";
  - "No projects in this showcase." when it is empty;
  - the same nav and footer as the share page (vJul23 2247–2256).
- **Drill-down** (`#s/<token>/<projectId>`, vJul23 4075): "← Back to the slate", then the share-mode
  one-pager (identical to A3, so CO-PRODUCTION, the partner names and everything else), and
  **Materials only when `shareDocs !== false`**.
  - Materials are the same as A3: decks, general files and links.
  - Showcase branding comes from the showcase's company; the drill-down falls back to the project's
    company (vJul23 4073, 4075).
  - The project ID in the URL is checked against the showcase's list: a project outside it falls
    through to the gallery (vJul23 4075).

**Sícala**: `create_showcase` and `update_showcase`, with add, remove, set, `share_docs` and note
(vJul23 2797–2798, 2824, 3204–3221).

#### The old platform

- **Tables** (MS:14–31):
  - `showcases`: `id`, `token` string **nullable unique**, `title` (required), `note` text nullable,
    `share_docs` boolean default true, `created_by` FK users null on delete, timestamps;
  - `showcase_project`: `showcase_id` cascade, `project_id` cascade, `position` unsigned int
    default 0, timestamps, unique (`showcase_id`, `project_id`).
- **Controller** `A/app/Http/Controllers/ShowcaseController.php`:
  - `index` (:18-27) gives a writer **every showcase** (single tenant);
  - `store` (:29-45) and `update` (:47-61) validate `title` required max 255, `note`, `shareDocs`
    boolean and `projectIds.*` existing (:166-175). `ensureProjectsVisible` returns 422 "One or more
    projects are not available to you." (:178-185). `syncProjects` sets `position` from the array
    order (:187-194);
  - **an update without `shareDocs` turns it back on** (`$data['shareDocs'] ?? true`, :56);
  - `regenerate` (:63-69); `destroy` removes only the showcase and its pivot rows (:71-77);
  - the token is `'sc_'.Str::random(24)` (:196-199); the URL is `${FRONTEND_URL}/s/${token}`
    (:212).
- **Web**: the routes are `/s/:token/:projectId?` (public) and `/shares` (writer)
  (`W/src/router/index.js:7, 15`). The views are `W/src/views/ShowcasesView.vue` and
  `W/src/views/ShowcaseView.vue`.
- **Tests**: `A/tests/Feature/ShowcaseTest.php`: create and list (:34), externals and guests refused
  (:59-69), materials hidden with docs off (:141), drill-down 404 outside the showcase (:155).

#### This repository (planned)

- `showcases` (C): `company_id, token (unique), title, note?, share_docs boolean, created_by`.
- `showcase_projects` (C): `company_id, showcase_id, project_id, position, unique(showcase_id,
  project_id)` (`docs/03-DATA-MODEL.md:186-187`).
- The importer keeps the tokens (`docs/03-DATA-MODEL.md:401`).

---

### A5. The old platform: tokens, public routes, public JSON, limits

**Tokens:**
- project: `'shr_'.Str::random(24)` (`A/app/Http/Controllers/ShareController.php:77-80`);
- showcase: `'sc_'.Str::random(24)` (`ShowcaseController.php:196-199`);
- `Str::random` uses a CSPRNG and an alphabet of 62 characters, so each token has about 143 bits.

**Storage is plain text**: `projects.share_token` string nullable unique (M:53) and
`showcases.token` nullable unique (MS:16). Lookup is `where('share_token', $token)`
(`ShareController.php:19`) and `where('token', $token)` (`ShowcaseController.php:89, 114`).

**Lifecycle:**
- `enable` is idempotent and keeps an existing token (:51-59); `regenerate` (:61-67); `revoke` sets
  null (:69-75);
- all three need `authorize('update')`, which is a writer who sees the project
  (`A/app/Policies/ProjectPolicy.php` `update`);
- the response is `{shareToken, url}` (:82-90);
- showcases: regenerate and destroy only, never null.

**There is no expiry, no view count, no logging of views, and no noindex** (grep of W/src,
W/index.html and W/public found no `robots` or `noindex`).

**Public routes** (`A/routes/api.php`, "Public" block):
- `GET /api/share/{token}`, `GET /api/showcase/{token}` and
  `GET /api/showcase/{token}/projects/{projectId}`;
- **no throttle** on any of them. Only `auth/request-code` (6/min) and `verify-code` (10/min) are
  throttled. `A/bootstrap/app.php` adds no API throttle;
- the old project ID in the drill-down path is an **integer** (`ShowcaseController.php:112`).

**The public JSON:**
- **Share** (`ShareController.php:30-48`): `title, logline, tagline, format, genre, origin,
  concept, whyNow, references, participants, packaging, language, episodes, territory, coverUrl`.
  - `coverUrl` is an S3 `temporaryUrl` valid **1 hour** (:21-28).
  - **`origin` is exposed.**
  - **No documents and no links.**
- **Showcase gallery** (:87-106): `title, note, projects[{id (integer), title, tagline, logline,
  format, coverUrl (1 h)}]`.
- **Showcase project** (:112-155): the same fields as share, plus, when `share_docs`,
  `materials.files` (**only `slot='file'`**: `id, name, label, mimeType, size, url` with a 1-hour
  S3 URL) and `materials.links` (`id, label, url`).
  - The old platform has **no deck slot** (`FileController::SLOTS = ['file','cover','script',
    'bible','budget']`, `A/app/Http/Controllers/FileController.php:16`). So the old "materials" are
    generic files and links only, never a deck.
- **Inside the app**: `ProjectResource` returns `shareToken` to everyone who can see the project,
  externals included (`A/app/Http/Resources/ProjectResource.php:41`; P2-02 premise 8).

**Old tests**: `A/tests/Feature/ApiFlowTest.php:217-241` (enable, public sanitisation, revoke → 404).

**MIGRATION-PLAN on keeping tokens:**
- "**Links keep working.** Project share tokens and showcase tokens are imported unchanged, and the
  old URL paths (`/share/<token>`, `/s/<token>/<projectId>`) are served by the new web app."
  (`docs/MIGRATION-PLAN.md:19-20`);
- "Projects with all fields, cover, share tokens" (:31); buyers and pitches, showcases (:34-35);
  order (:51-52); spot check "every share and showcase token resolves" (:109); cutover smoke test
  (:132);
- **M5** (:158): old deep links carry the **integer** project ID. They are kept working by
  resolving legacy IDs through `legacy_id_map` "in the public showcase route, which means that table
  is read at runtime, not only by the import";
- 03-DATA-MODEL: "`share_token` kept as-is so links keep working" (:394); "Tokens kept" (:401);
  `00-MASTER-ARCHITECTURE.md:370`.

**Consequence:** if P2-04 stores only a hash, the import must hash the old plain tokens; that is
possible, because the importer reads them in plain. The new lookup must also accept the legacy
formats `shr_[A-Za-z0-9]{24}` and `sc_[A-Za-z0-9]{24}` beside the new format. The web app must serve
the paths `/share/:token` and `/s/:token/:projectId?`. None of this is phase-8-only: the route shape
and the token validator are fixed in P2-04.

---

### A6. This repository: public routes, CSP, rate limits, X6, TD-062, audiences

**Public routes as built** (`api/routes/api.php:47-60`): `GET /health`, `GET /live`,
`POST /auth/login-code` (`throttle:login-code`) and `POST /auth/login` (`throttle:login`).
- Everything else is under `auth:sanctum` (:64) and mostly also `company` (:113, :165).
- The prefix is `api/v1` (`api/bootstrap/app.php:17`).
- The allowlist is enforced by `api/tests/Feature/PublicRoutesTest.php:15-20` (`PUBLIC_ROUTES`),
  which fails on any route without `auth:sanctum` that is not listed, and on a stale entry
  (:43-53). **P2-04 must add its public routes there.**
- `docs/04-API-DESIGN.md:92-95` already names them: `/api/v1/public/share/{token}`,
  `/api/v1/public/showcase/{token}`, `/api/v1/public/showcase/{token}/projects/{id}`.
- The `company` middleware runs before route-model binding (`api/bootstrap/app.php:31`), so a public
  route must not bind a company-owned model by ID. It resolves by token, then enters the company.

**Rate limiting:**
- the limiters are defined in the domain service providers: `login-code` (6/min per IP, 3/10 min per
  email HMAC), `login` (10/min per IP) and `second-factor` (6/min per user)
  (`api/app/Domain/Identity/IdentityServiceProvider.php:66-78`), and `sicala` (per user per minute
  and per day, `api/app/Domain/Sicala/SicalaServiceProvider.php:42-49`);
- **there is no default API throttle**: `bootstrap/app.php` adds none, and there is no
  RouteServiceProvider;
- `health` and `live` are unthrottled until the Staging phase (TD-004, `api/routes/api.php:50`);
- **trusted proxies are not configured** (no `trustProxies` in `bootstrap/app.php` or `app/`), so
  `$request->ip()` behind a load balancer would be the balancer's address. That matters only from
  the Staging phase, but per-IP limits on public pages depend on it.

**CSP** (`web/vite.config.ts:18-33`, a build-time `<meta>`): `default-src 'self'`,
`script-src 'self'`, `style-src 'self'`, `img-src 'self' data: <VITE_STORAGE_ORIGIN>`,
`font-src 'self'`, `connect-src 'self' <API origin> <storage origin>`, `base-uri 'self'`,
`form-action 'self'`, `object-src 'none'`.
- There is **no `frame-src`/`frame-ancestors`** (a meta CSP cannot set `frame-ancestors` anyway).
  So clickjacking or embedding of public pages is not controlled until a header-based CSP
  (Staging).
- Covers from storage are allowed by `img-src`. A document opened by top-level navigation to a
  presigned URL is not subject to the CSP; an in-page viewer would need `frame-src` (TD-060 A).
- `web/index.html:7-8` has `<meta name="referrer" content="no-referrer">`, which protects tokens
  in the address bar from leaking through outbound links (Materials links).
- **There is no robots meta, `robots.txt` or `X-Robots-Tag` anywhere** (grep of `web/`,
  `api/app`, `api/docker`; `web/public` holds only `favicon.ico`).
- Caddy has no access-log directive (`api/docker/Caddyfile`), so the API image does not log request
  paths today. Whatever hosts the web app at Staging (CloudFront or S3 logs) would log
  `/share/<token>` paths.

**The web router** (`web/src/router/index.ts`):
- the public meta is `public: true` (:9, 174, 185). The guard sends non-public pages to login and
  loads the company store only for signed-in non-public pages (:193-209);
- a public share page can sit outside `AppShell` (signed-in pages are children of `/`, :41-45);
- the API client adds `Authorization` and `X-Company` to every call (`web/src/api/http.ts:4`;
  `http.spec.ts:37, 75-98`). A public page opened by a signed-in person would send both, so **the
  public endpoints must ignore them** (no auth middleware, no `company` middleware).

**tenancy.md X6, quoted** (`docs/security/tenancy.md:152`):
> `| X6 | Public share and showcase pages | Sanitized project fields by token | Public links | (phase 2) | (phase 2) |`

Files and tests are not filled in. The similar built precedent is **X11**: one `invitations` row by
`token_hash` in any company (`FindInvitationByToken` uses `withoutGlobalScope(CompanyScope::class)`
after a format regex, `api/app/Domain/Tenancy/Actions/FindInvitationByToken.php`), then a write
inside that company through setter **S4** (`runAs` after validation, `tenancy.md:103`).
- A public page must similarly find the link row by token hash across companies, then **read inside
  the owner company**: the project, its documents (Pitch deck and General), the cover file and the
  company's name and logo.
- That needs either a new setter row (S8: "`runAs` the company of the share link the public action
  has just validated, read only") or X6 spelled out per table, like X5a and X5b.
- The prohibition "Never call `withoutGlobalScopes()` except in a route listed in tenancy.md"
  (CLAUDE.md §5) applies.

**TD-062** (`docs/tech-debt.md:700-722`): "A project link does not say which company it belongs to".
- The web route is `/projects/:projectId`, and a request uses the current company. A person in two
  companies who opens a link to the other company's project sees "This project is not here" (e2e
  `web/e2e/slate.spec.ts:254`).
- "Triggered by: P2-04 (links leave the app: share links, emails)". Resolution: "links carry the
  company (or the project resolves it for a person who is a member), and the app switches to it
  before opening the project, saying so."
- **How public links differ:** a share or showcase token names exactly one company through its row,
  so the public page needs no `X-Company` and never switches company. TD-062 still bites P2-04 in
  three places:
  1. **"Back to project"** and any in-app link printed next to a share (a project link copied from
     the share modal);
  2. **Preview**, if it opens the real public route in a new tab, works. If it opens an in-app
     preview, it stays inside the current company;
  3. **notifications or emails** P2-04 might add ("your link was viewed"). P2-04 adds none unless
     Pedram asks.

  So TD-062's trigger fires only if P2-04 adds an in-app link that leaves the app. Otherwise the
  row is re-pointed.

**The D6 audience rule** (`api/app/Domain/Slate/Services/ProjectAccess.php`):
- the audiences are `internal`, `external`, `partner_read` and `partner_edit` (:25-32);
  `audience()` (:104-112) takes them from the grant, else from the role (owner, admin, member are
  internal; everything else is external, failing closed);
- `seesNotes` (internal only, :115-118, notes **and origin**); `seesBudget` (internal and partners,
  :121-124); `seesComments` (internal and partner_edit, :127-130);
- `seesDocuments` (:133-136) is `$collection !== 'budget' || $audience !== self::EXTERNAL`.
  **This is a deny-list**: a new audience `'client'` passed to it would see **every collection,
  budget included**. `documentCollections` (:143-149) inherits the same flaw. Notes, budget and
  comments are allow-lists, so `'client'` would correctly be refused those.
- The phpdoc types pin `'internal'|'external'|'partner_read'|'partner_edit'` in `ProjectCard.php:17`
  and `ProjectDetail.php:22`.

**A "client" audience** would be the public viewer of a share or showcase:
- no identity, no company, read only;
- fields: an allowlist of one-pager fields (no notes, origin, budget, stage unless ruled, comments,
  checklist, people or `createdBy`);
- documents: only the "client-visible" collections (prototype: `pitch_deck` and `general`), and for
  showcases only when `share_docs`;
- links: per ruling;
- cover: yes.

Safer design: do **not** route public pages through `audience()`, because there is no membership.
Use a dedicated `PublicProject` resource with an explicit field allowlist, and a
`clientCollections()` allowlist. If `'client'` is added to the rule, `seesDocuments` must first be
rewritten as an allowlist (a break-revert candidate).

---

### A7. Audiences for pitches and buyers

**What the sources do:**

| Audience | Prototype | Old platform | This repo today |
|---|---|---|---|
| Owner or admin | Every pitch of every visible project (co-produced included); every buyer of every company (global list) | Every pitch; every buyer | Nothing built |
| Member on the project | Pitches of their projects; **all** buyers; a buyer's chips list pitches on projects they cannot see (vJul23 1999); showcase cards list projects they cannot see (vJul23 3996) | Pitches of visible projects; all buyers | — |
| External | No nav, so never sees Sales or Share (vJul23 1511) | **API returns all buyers and their projects' pitches with full buyer rows, and the web loads them** (A2) | — |
| Partner, read | Prototype has no read/edit split; a partner admin sees the shared project's pitches and can edit, delete and share | No companies | — |
| Partner, edit | Same | — | — |

**What each must never see (proposal):**
- **Externals** (writers and talent on the project): no pitches, no buyers, no showcases, no share
  link or token, no "Shared" state. The pipeline is the company's commercial pipeline. It parallels
  P2-02 D5 (no budget, notes, origin or comments for externals) and fixes the old leak.
- **Partners (read and edit)**: not the owner's buyers (contact names, roles, notes are the owner's
  CRM, third-party personal data) and not the owner's pitches (which platforms the owner is talking
  to, the status, the next steps). A partner company is another business, possibly competing for
  the same buyers. Whether a partner sees a pitch summary on a shared project, or keeps its own
  pitches for it, is a product question (QA3).
- **Members**: the pitches of their projects only; never the project titles of projects they are
  not on (fixing vJul23 1999 and 3996). The buyer list: company-wide, as it is the company's CRM
  (QA2).
- **"Prices"**: no source has a price, amount or deal value on a pitch or buyer. The only money-like
  value is the budget tier on the project, already hidden from externals. Nothing to hide unless a
  field is added (out of scope: design for final, build for active).

**How this repo hides fields today (the pattern to follow):**
- `ProjectResource` (card and list): `'origin' => seesNotes ? origin : null`,
  `'budgetTier' => seesBudget ? budget_tier : null`
  (`api/app/Domain/Slate/Http/Resources/ProjectResource.php:36-40`);
- `ProjectDetailResource`: `$notes = seesNotes(audience)`; origin, budget tier and notes are nulled
  per audience; `commentCount` is 0 when comments are not seen
  (`api/app/Domain/Slate/Http/Resources/ProjectDetailResource.php:30, 39-45, 57`;
  `ProjectPages.php:33-34`);
- Sícala tools: `GetProject.php:104-150` drops notes, budget and comments per audience;
  `SearchProjects.php:132` drops the budget;
- documents: `ProjectDocumentsController.php:61, 74, 179-184` lists only `documentCollections(audience)`;
- the web: the filter bar hides origin and budget filters from externals
  (`web/src/doors/slate/ProjectFilterBar.vue:26, 139`); the nav hides Team and the board from
  externals (`web/src/shared/layout/NavMenu.vue:28-33`);
- the permission flags (`can`) are computed server-side (`api/app/Domain/Slate/Services/ProjectPages.php:40-52`).
  `ProjectPolicy::update` is "internal and sees", or "partner with edit" (`api/app/Domain/Slate/Policies/ProjectPolicy.php:43-50`);
  `manages` is owner or admin (:97-124).

**Implementation consequences:**
- Pitches are read through `ProjectAccess::visible()` (a join on projects), so members see only
  their projects' pitches. Buyers are a C table read by every internal role.
- Externals get 403 or 404 on every sales and share route (`internal()` check). The web hides
  Sales and Share for externals.
- A partner never reaches the owner's buyers or pitches: no X5 row is added for them. If QA3 = B,
  pitches become a partner-owned table.

---

### A8. Public page safety

**Tokens:**
- Prototype: about 41 bits, `Math.random` (vJul23 2184).
- Old: 143 bits, plain (A5).
- This repo's precedents:
  - **invitations**: 32 random bytes, base64url without padding (43 characters), generated in the
    mail job (`api/app/Domain/Tenancy/Jobs/SendInvitation.php:54`). **Only SHA-256 is stored**
    (`Invitation::hashToken`, `api/app/Domain/Tenancy/Models/Invitation.php:13-14, 68-70`;
    `docs/05-SECURITY.md:91-93`). The lookup validates the format, then compares hashes
    (`FindInvitationByToken.php`);
  - **partner codes**: 12 characters of Crockford base-32 (60 bits), stored as an **HMAC** for
    lookup (`Hmac::partnerCode`, keyed with `APP_KEY`, `api/app/Support/Security/Hmac.php:25-29`)
    **and encrypted** (`Crypt::encryptString`) so it can be shown again to owners and admins
    (`api/app/Domain/Tenancy/Services/PartnerCodes.php:11-15, 31-40`);
  - **sign-in codes**: HMAC bound to the email (`Hmac::loginCode`).
- **Premise for the UI:** the prototype and the old platform keep showing the link in the share
  modal and on every showcase card, with Copy, at any time. **A hash-only token cannot be shown
  again**, so it would force "copy it now or regenerate". The partner-code pattern (a hash for
  lookup plus an encrypted copy for display) keeps the prototype's UX. Note: HMAC and `Crypt` both
  depend on `APP_KEY`, so rotating it would break lookups (HMAC) or display (Crypt). A plain SHA-256
  for lookup (fine for 256-bit random tokens, as invitations do) avoids the lookup dependency.
- The data model (`docs/03-DATA-MODEL.md:185-186`) says `token (unique)` in plain. That is a premise
  for Claude to overturn or confirm.

**Revocation:**
- prototype: token null; old: null for projects, regenerate or delete for showcases;
- `project_share_links.revoked_at?` is planned (03-DATA-MODEL:185); `project_id (unique)` means one
  row per project, so regenerate overwrites the token. History of old tokens is lost unless rows are
  kept per token (DA-T3);
- what should also stop a link (none of this exists in either source): the project archived (soft
  deleted), the company suspended (as C8 stops partnerships), a showcase project archived (drop it
  from the gallery), and a project removed from a showcase.

**Expiry:** none in either source. Optional `expires_at` (QA7).

**What is logged:**
- 05-SECURITY: "activity_log records … share and showcase changes" (`docs/05-SECURITY.md:159-160`);
- the `ActivityEvent` enum has no share, showcase, buyer or pitch events yet
  (`api/app/Domain/Platform/Services/ActivityEvent.php:14-82`);
- views: nothing in either source. Logging a public view with IP and user agent would be personal
  data of an unknown third party. A per-link counter and `last_viewed_at` hold no personal data
  (QA8);
- tokens must never be logged (as with image URLs, "never logged", `docs/05-SECURITY.md:118-119`).
  Exceptions and limiter keys must use the token hash, never the token.

**Search engines:** none in either source.
- Recommendation: `<meta name="robots" content="noindex, nofollow">` on public pages (or app-wide:
  nothing in the SPA should be indexed), `X-Robots-Tag: noindex` and `Cache-Control: no-store` on
  the public API responses, and a `robots.txt` that disallows everything.
- `no-referrer` is already app-wide (`web/index.html:8`).

**File links on a public page:**
- this repo's rule: a document URL is presigned for **60 seconds** (`config/prodmee/files.php:72-73`
  `document_url_ttl_seconds => 60`; `Files::documentUrl`, `api/app/Domain/Platform/Services/Files.php:148-164`),
  issued only on Open or Download, and **lists carry no URL** (TD-060 mitigation,
  `docs/tech-debt.md:655-672`). `inline` only for PDF and images, `attachment` otherwise;
- for public pages that means a public endpoint per document, for example
  `POST|GET /api/v1/public/share/{token}/documents/{id}/url`, that re-checks the token, the
  collection allowlist (`pitch_deck` and `general`, per ruling) and for showcases `share_docs`, then
  signs 60 s;
- old: 1-hour URLs embedded in the JSON (`ShowcaseController.php:229-236`). Prototype: `fl.url`
  data URLs;
- **TD-060 is more visible on a public page**: a client who reloads a tab or forwards the opened URL
  gets storage's raw XML "Request has expired". The page should always fetch a fresh link on click.
  Consider re-pointing TD-060 to note public pages.

**Covers:** image URLs are presigned **15 minutes from a 5-minute window** (`url_window_seconds 300`,
`url_ttl_seconds 900`, `config/prodmee/files.php:94-96`; `Files::urlsForKey`, `Files.php:270-277`;
`ProjectCover::urls`, `api/app/Domain/Slate/Actions/ProjectCover.php:87`). Those can go in the public
JSON (old: 1 h). The company logo for branding is signed the same way (`companies.logo_file_id`,
P1-04; X10 signs it by key convention).

**View counts:** none in either source (QA8).

**Other:**
- **Enumeration**: unknown, revoked and malformed tokens must give the same 404 and the same
  "no longer available" page, with the same timing class (format check, then one indexed lookup).
- **Showcase drill-down** must check the project is in that showcase (old 404 test,
  `ShowcaseTest.php:155`). Use the project UUID in the URL; legacy integers come through
  `legacy_id_map` in phase 8 (M5).
- **Partner documents on the owner's share link**: `project_documents.added_as_company_id` marks a
  partner's uploads. A public link of the owner's project would publish a partner's deck or files.
  No source addresses it (QA3 or DA-T9).
- **Rate limit**: a new `public-share` limiter per IP (for example 60/min) plus a tighter limiter on
  misses (for example 20 failed lookups per 10 min per IP). TD-004's trusted-proxy note applies at
  Staging.

---

### Premises overturned

1. **The share modal's promise is wrong both ways.** "Format, genre, stage and logline only"
   (vJul23 2195): the page shows much more (cover, concept, why now, references, cast, packaging,
   language, episodes, territory, co-production line, partner names, decks, files, links) and does
   not show the stage, nor the logline when a tagline exists (vJul23 2467, 2473, 2508–2512,
   4057–4067).
2. **Links go to clients without any badge.** Every project link is appended to Materials
   (vJul23 4066), yet the Links block has no "Client-visible" badge (vJul23 2300–2303).
3. **The public page leaks `origin` and partner names.** " · CO-PRODUCTION" comes from
   `origin==='externo'` (vJul23 2470; old `W/src/components/OnePager.vue:25` and
   `A/app/Http/Controllers/ShareController.php:37`), and "Owner × Partner" from `coCompanies`
   (vJul23 2471–2472). This repo treats origin as internal-only, hidden even from externals
   (`ProjectAccess::seesNotes`, `ProjectResource.php:39`).
4. **The old single-project link shows no documents.** The prototype's always shows decks, files and
   links. Old showcases show only `slot='file'` and links, and **the old platform has no deck slot
   at all** (`FileController.php:16`). The sources disagree on what "materials" are.
5. **Pitches have no price, no next-step date and no owner.** "Next step and date" in a brief means
   `next` (free text, "Next step / notes") and `lastContact` (a past date). There is no due date for
   the next step.
6. **Buyers are global in the prototype.** `state.buyers` has no company (vJul23 1448–1455,
   1901–1902). The data model makes them company-owned (C).
7. **A buyer's pitch list ignores visibility.** `openBuyer` lists every pitch of the buyer
   (vJul23 1999), and `deleteBuyer` counts and cascades all of them (vJul23 2030–2033). A member sees
   titles of projects they are not on, and deleting a buyer deletes pitches on projects they cannot
   see. The old platform cascades too (M:80; `BuyerController.php:36`).
8. **The showcase list ignores visibility, and editing loses data.** Cards list every project title
   (vJul23 3996). Saving from a member's picker silently drops the projects they cannot see
   (vJul23 4032, 4048–4050).
9. **Partners can share the owner's project.** `canShareProject` checks only the role
   (vJul23 2876), and `visibleProjects` includes co-produced projects (vJul23 1476–1477, 1482). A
   partner can make the owner's project public, alone or in its own showcase. Composite FKs here
   (`(company_id, project_id) → projects(company_id, id)`, for example
   `api/database/migrations/2026_11_16_100002_create_project_documents_table.php:33-34`) make "a
   partner's showcase holding the owner's project" structurally impossible unless it goes through
   the partnership, like `partner_project_members` (`…300003…:28-29`).
10. **The old platform gave externals every buyer and their projects' pitches**, through the API
    and the web store (`BuyerController.php:11-14`, `PitchController.php:13-22`,
    `W/src/stores/slate.js:25-29`). This is P2-02 premise 8, confirmed and extended.
11. **A hashed token breaks the prototype's "copy the link any time".** The modal and showcase cards
    show the link permanently (vJul23 2199–2203, 4013–4016). A SHA-256-only scheme (the invitations
    pattern) cannot show it again. The data model's plain `token (unique)`
    (`docs/03-DATA-MODEL.md:185-186`) predates the invitation and partner-code patterns.
12. **"Imported unchanged" constrains the token format.** Old tokens (`shr_`+24 and `sc_`+24) must
    be accepted by the new validator, and their paths (`/share/…`, `/s/…/<int>`) served
    (`docs/MIGRATION-PLAN.md:19-20, 158`). That is fixed now, not in phase 8.
13. **`seesDocuments` is a deny-list.** Adding a `client` audience to `ProjectAccess` as it stands
    would expose budget documents (`ProjectAccess.php:133-136`).
14. **The prototype's links are fragments (`#p/`, `#s/`); the old platform's are paths.** Paths reach
    server logs and CDN logs. The fragment form never leaves the browser. The old paths must be
    served anyway (MIGRATION-PLAN 1.4).
15. **There is no rate limit, noindex or view log anywhere**, in either source or here. The old
    public routes are unthrottled (`A/routes/api.php`, "Public" block).
16. **Old showcase updates turn documents back on** when `shareDocs` is omitted
    (`ShowcaseController.php:56`). This matters only to an importer that "fixes" values: import
    `share_docs` as stored.
17. **The prototype stores `'—'` as data** for empty buyer fields (vJul23 1945, 1987, 2056). The old
    platform stores null. The importer must not treat `'—'` as real, and the new UI must not write it.
18. **Showcase titles are optional in the prototype** (vJul23 4046, "Untitled showcase") and required
    in the old platform (`ShowcaseController.php:169`).
19. **Members can share in both sources** (prototype `canShareProject` admin and member; old
    `authorize('update')` = writer who sees it). Externals cannot.

---

### Proposed new tables and columns (additive only)

All scope C (`BelongsToCompany`), UUIDv7, timestamps, no writes to existing rows. Nothing changes on
existing tables.

**`buyers`**
- `id`, `company_id` → companies;
- `platform` varchar(120) not null; `contact` varchar(120)?; `contact_role` varchar(120)?;
  `territory` varchar(120)?; `notes` text? (cap for example 2,000);
- `created_by` → users (set null); `deleted_at`? (only if QA11 = C);
- unique (`company_id`, `id`); unique (`company_id`, `lower(platform)`) if DA-T12 = A.

**`pitches`**
- `id`, `company_id`;
- `project_id`, with (`company_id`, `project_id`) → `projects(company_id, id)` restrict;
- `buyer_id`, with (`company_id`, `buyer_id`) → `buyers(company_id, id)` restrict;
- `status` check in (`preparing`, `sent`, `in_review`, `negotiation`, `closed`, `passed`), default
  `preparing`;
- `last_contact_on` date?; `next_step` text? (cap for example 2,000); `status_changed_at`
  timestamptz;
- `created_by` → users (set null);
- index (`company_id`, `status`), index (`company_id`, `project_id`), index (`company_id`,
  `buyer_id`).

**`project_share_links`**
- `id`, `company_id`, `project_id` → projects (composite, restrict);
- `token_hash` char(64) unique; `token_encrypted` text;
- `share_docs` boolean default true (if QA9 = B);
- `created_by` → users (set null); `revoked_at`?; `revoked_by` → users (set null)?;
- `view_count` int default 0 and `last_viewed_at`? (if QA8 = B);
- `expires_at`? (only if QA7 = B);
- a partial unique index on (`project_id`) where `revoked_at is null`.

**`showcases`**
- `id`, `company_id`;
- `token_hash` char(64) unique; `token_encrypted` text;
- `title` varchar(120) not null; `note` varchar(500)?; `share_docs` boolean default true;
- `created_by` → users (set null);
- `view_count` and `last_viewed_at` (if QA8 = B);
- `deleted_at`? (soft delete, so a deleted showcase answers "no longer available"; or hard delete).

**`showcase_projects`**
- `id`, `company_id`;
- `showcase_id`, with (`company_id`, `showcase_id`) → `showcases(company_id, id)`, cascade only
  from the showcase;
- `project_id`, with (`company_id`, `project_id`) → `projects(company_id, id)` restrict;
- `position` int; unique (`showcase_id`, `project_id`).

**Not now:** partner-owned pitches (only if QA3 = A), per-document client flags (only if QA5 = C),
per-link flags (only if QA6 = C).

**The ActivityEvent enum** gains the events in DA-T13 (code, not schema).

---

### Personal data (pii-map rows to add or extend)

| Table.column | Data | Export | Erasure |
|---|---|---|---|
| `buyers.contact`, `contact_role` | Third-party contact name and job title | Company export | Company decides (already listed for `contact`, `docs/security/pii-map.md:72`; add `contact_role`) |
| `buyers.notes` | Free text about a third party (may hold emails or phone numbers) | Company export | Company decides |
| `buyers.platform`, `territory` | Company and region: not personal (Reviewed, not personal) | — | — |
| `buyers.created_by` | Who added the buyer (id) | No | Set null on account deletion |
| `pitches.next_step` | Free text that may name people at the buyer | Company export | Company decides |
| `pitches.created_by` | Who created it (id) | No | Set null |
| `pitches.last_contact_on`, `status`, `status_changed_at` | Not personal | — | — |
| `project_share_links.created_by`, `revoked_by` | Who shared or revoked (ids) | No | Set null |
| `project_share_links.token_hash`, `token_encrypted`, `view_count`, `last_viewed_at`, `expires_at` | Secrets and counters, not about a person | — | — |
| `showcases.created_by` | Who made it (id) | No | Set null |
| `showcases.title`, `note` | Company content shown to a client (may name a buyer contact: "for Paola") | Company export | Company decides |

The coverage test (`api/tests/Feature/Platform/PersonalDataMapTest.php`) covers every table with an
FK to `users`. With `created_by` and `revoked_by`, **every column** of `buyers`, `pitches`,
`project_share_links` and `showcases` must appear in one of the two tables. `showcase_projects` has
no user FK, so it is not covered, but it is harmless.

Public viewers: no personal data is stored about them if QA8 = A or B. No IP is stored. Rate-limit
keys are transient in Redis and must not hold the token.


---

# Part B — P2-05: depth

Citation keys as at the top of this file.

Headline facts:

1. **The old platform has none of B1–B6.** Its whole schema (M:12–145) has no budget plan, shortlist,
   pre-production, production, distribution, post or delivery table. The only related thing is the
   `budget` file slot (M:100, `A/app/Http/Controllers/FileController.php:16`), which P2-03 already
   maps to the `budget` collection. Phase 8 has **nothing to import** for P2-05 (B7).
2. In the prototype, **an external sees all of B1–B6 read-only**, including the budget tracker,
   the budget documents and every distribution email. Only the `share` view hides them
   (vJul23 2515–2526, `openProject` 1742–1748: `share:false` for externals). This repo already
   decided otherwise for budget (`ProjectAccess::seesBudget`, `seesDocuments`). B8 needs rulings.
3. The prototype's "notify" **sends nothing from the server**: it opens the person's own mail client
   with a `mailto:?bcc=…` URL (vJul23 3767–3771, hint 3787 "Opens your mail client with the chosen
   group in BCC"). A flag for server sending is already registered but not built:
   `mail.notify_cast_crew`, "Off → Opens a mail draft instead" (`docs/feature-flags.md:25`).
4. "Version" in the prototype is **not a version chain of one document**: it is a time-ordered
   stack of separate files per bucket (dailies, shooting plans), one marked CURRENT (pinned, else
   newest) and the rest SUPERSEDED (vJul23 3804–3810, 3846, 3850).
5. Post and delivery are **video** buckets (`.mov .mp4 .mxf .wav .zip`, inline `<video>`;
   vJul23 2596–2597, 3876). This repo accepts no video type and caps a document at 50 MB
   (`api/config/prodmee/files.php:58–63`); the CSP has no `media-src` (`web/vite.config.ts:22–32`).

---

### B1. Budget plan ("Budget tracker")

#### Prototype

Shape (`ensureBudgetPlan`, vJul23 3939):

```
p.budgetPlan = { currency: 'USD', categories: [ { id, name, budget: <number>, items: [ { id, label, amount, date } ] } ] }
```

- **Default categories** (`BUDGET_CATS_DEFAULT`, vJul23 3938), 11: Cast, Crew, Locations,
  Equipment, Art & wardrobe, Production, Post-production, Music & sound, VFX, Marketing & delivery,
  Contingency. They are **not seeded automatically**: a new plan has `categories: []` (3939), and the
  editor offers a button "+ Load standard departments" (3965) that adds the missing ones by
  case-insensitive name (`bpAddStandard`, 3973). Empty state: "No departments yet — add them below
  or load the standard list." (3955).
- **Add a category** (department): free-text name, "Add department (e.g. Stunts)" (3965,
  `bpAddCategory` 3974). No rename, no reorder, no duplicate check on manual add.
- **Category budget**: number input, min 0, whole number in practice (3956, `bpSetCatBudget` 3975:
  `Math.max(0, Number(val))`).
- **Remove a category**: `confirm('Remove this department and its records?')` then deletes it and
  its items (3976). Hard delete.
- **Line items** ("What closed (e.g. 10 lead actors)" + Amount, 3962; `bpAddItem` 3977): `label`
  (defaults to "Cost"), `amount` (number), `date: Date.now()` stored but **never displayed**. Needs
  a label or an amount. No edit after adding; only remove (✕) (3958, `bpRemoveItem`).
- **Sícala's `add_cost`** (3120–3127) can give `percent` instead of `amount`
  (`amount = round(category.budget * percent / 100)`), and auto-creates a missing category by name.
  `set_category_budget` (3115) also auto-creates. (Sícala tools are P2-06, not P2-05.)
- **Currency**: editor buttons **USD / MXN / EUR only** (3953); Sícala's `set_budget_currency` takes
  any code upper-cased (3119). One currency per plan; changing it **does not convert** amounts.
- **Money format**: `Intl.NumberFormat('en-US', {style:'currency', maximumFractionDigits:0})`
  (3945): always the en-US locale, no cents.
- **"Spent" is "committed"**: the total header reads "Committed vs budget" (3952); items are "what
  closed" (deals), not paid invoices. Section title "BUDGET TRACKER (spend vs budget by
  department)" (3937 comment).
- **Totals** (`bpStats`, 3943): budget = Σ category budgets; spent = Σ `catSpent`; `pct` =
  round(spent/budget×100), 100 when budget 0 and spent > 0; `remaining` = budget − spent.
- **Per category** (3956–3957): "x% used", remaining or "over by" (truncated at 3957), progress bar
  `bpBar` (3946): green, **amber at ≥ 90 %** (`near`), red overflow segment with a marker at the
  budget when over.
- **Links from the pre-production lists** (`budgetLinkKey`, `linkedEntries`, 3940–3941):
  a category whose **name** is exactly `cast`, `crew`, `locations`/`location` or `equipment`
  (case-insensitive, trimmed) adds every entry of the matching pre-production list with
  `cost > 0` as a read-only "linked" line (tag with the list key, 3959–3960). They count in
  `catSpent` (3942). Note in the editor: "Linked to the cast list — those costs are included here
  automatically (edit them in Pre-production)." (3961). In the pre-production list: "Costs entered
  here feed the "Cast" budget line automatically." (3680). Prompt rule (2825): prefer
  `set_prepro_cost` for booked talent/crew/locations/gear, `add_cost` for the rest.
  - The link is **computed by category name at read time, never stored**. Renaming isn't possible
    in the UI, but a user-made "Cast " or "Talent" category is not linked; removing the "Cast"
    category hides the linked costs (they stay on the pre-production list); two categories named
    "Cast" both count the same entries (double counting).
  - The pre-production costs use the **plan's currency** (`preproListHTML`, 3674), with no
    currency of their own.
- **Read view** (`budgetPanelRead`, 3968): a collapsible "Budget tracker" with mini bar and
  "spent / budget · pct" on the one-pager, shown when `budgetHasAny` (any category with budget > 0
  or items; 3944), for everyone except a share (2515). **Edit view** (`budgetEditEntry`, 3969): an
  entry card "Open budget tracker" with the count of categories; editing happens in a modal
  (`openBudget`, 3970) allowed for `admin`/`member` only.
- **Budget documents** (separate, already built in P2-03): `budgetBlock` (3529–3551), upload PDF,
  images, xlsx/xls/csv (3537), label, Discuss with assistant, Open, Download, Remove; "Internal"
  badge with title "Never shown to clients" (3535). The tracker and the budget documents are **not
  connected** (no import from the spreadsheet in the UI; only Sícala reading the file and calling
  `set_category_budget`, prompt 2824).

#### This repo

- Designed, not built: `docs/03-DATA-MODEL.md:276–278`: `budget_plans` (project_id unique,
  currency), `budget_categories` (name, budget_minor, position; "The 11 default categories seed a
  new plan"), `budget_items` (label, amount_minor, `source_type?`, `source_id?`, `spent_on?`;
  "source links an item to a prepro cost").
- Money rule: `amount_minor bigint` + `currency char(3)` (`03-DATA-MODEL.md:20`). Open question QB5
  (`03-DATA-MODEL.md` §15): "Per budget plan, defaulting to the company currency".
- Company default currency exists: `company_settings.default_currency`, default `EUR`
  (`api/app/Domain/Tenancy/Models/CompanySettings.php:27`); allowed list
  `api/app/Domain/Tenancy/Enums/Currency.php:6–16`: EUR, USD, GBP, MXN, COP, ARS, CLP, PEN, BRL.
  **CLP has no minor unit (ISO exponent 0)**; COP is commonly shown without decimals. `amount_minor`
  must use each currency's exponent, or the UI must enter whole units and the server multiply.

#### Premises overturned (B1)

- "11 default categories seed a new plan" (03-DATA-MODEL §7) vs the prototype: **not seeded; a
  button loads them**. Seeding creates 11 rows per project on first open; the button creates none
  until asked.
- `budget_items.source_type/source_id` (designed) vs prototype: **linked lines are not items**;
  they are computed from the pre-production list by category name. Storing a copy as an item
  creates two sources of truth.
- Prototype currencies USD/MXN/EUR vs this repo's nine (`Currency` enum).
- "Spent vs budget" (PHASES.md:76) is "committed vs budget" in the prototype's own words (3952).

---

### B2. Talent shortlist ("Packaging shortlist")

#### Prototype (vJul23 3617–3649)

- **Categories** (`TALENT_CATS`, 3624): `director` "Directors", `cast` "Cast", `producer` "Producers".
- **Statuses** (`TALENT_STATUS`, 3617–3623), in order, with colours:
  `idea` "Potential" #6b8299 · `contacted` "Contacted" #d98a44 · `interested` "Interested" #5599dd ·
  `attached` "Attached" #5fcf6f · `passed` "Passed" #a05555.
- **Record**: `{ id, name, note, status, source }` (`addTalent` 3646: `note:''`, `status:'idea'`,
  `source:'manual'`; Sícala `add_talent` 2995–3001: `source:'ai'`, `note` = why they fit).
- **Controls** (editor only): per category an input "Add director/cast/producer name…" + Add
  (Enter works, 3647); **tap the status chip to advance it cyclically** (`cycleTalent` 3649:
  index + 1 mod 5, so Passed → Potential); ✕ remove (hard delete, 3648). Hint: "Potential directors,
  cast and producers. Tap a status to advance it." (3632).
- **No UI to write or edit a note**, no rename, no reorder, no link to a person's profile, no
  contact details, no dates. The note appears only when Sícala wrote one (3637).
- **"AI" flag**: `source === 'ai'` shows a small red "AI" badge after the name (3637; CSS `.sl-ai`
  556). The prompt says "they are flagged as AI suggestions to verify … Only propose real, plausible
  names; never invent fake people" (2828). The flag never clears (no "verified" action); a manual
  edit does not exist.
- Sícala `set_talent_status` (3069; 2820) moves a candidate by label.
- **Read view**: `shortlistBlock(p,false)` when any candidate exists (2516), for every non-share
  viewer, **externals included**. Status shown as a static chip.

#### This repo

- Designed: `talent_shortlist` (`03-DATA-MODEL.md:279`): category (`director`, `cast`, `producer`),
  name, `profile_id?` → profiles, note?, status (`potential`, `contacted`, `interested`, `attached`,
  `passed`), source (`manual`, `sicala`), position.
- `pii-map.md:73` already lists `talent_shortlist.name, note` as "Third-party names · Company export
  · Company decides · 2".
- `profiles` are phase 1 identity rows; `profile_id` would link a candidate to a platform person.
  No P2-05 need (no talent directory until later phases); building it is "design for final, build
  for active" territory — leave the column out or nullable and unused.

#### Premises overturned (B2)

- Status id `idea` (prototype) → `potential` (design). Label "Potential" is the same. No import
  exists, so no mapping is needed.
- Source `ai` (prototype) → `sicala` (design). In P2-05 nothing writes `sicala` (the tools are
  P2-06); the column and the badge can be built now, the writer later.
- The cycling tap includes Passed → Potential; a select or a menu is more explicit (Q-P).

---

### B3. Pre-production

#### Prototype (vJul23 3651–3727)

- **Four lists** (`PREPRO_LISTS`, 3653–3658), each with a "detail" label:
  `cast` "Cast list" (detail "Role") · `crew` "Crew list" ("Department / role") ·
  `locations` "Locations" ("Address / status") · `equipment` "Equipment" ("Notes").
- **List item**: `{ id, name, detail, cost }` (`preproListAdd` 3709; cost `Number()||0`).
  Controls (editor): Name + detail + "Cost <currency>" + Add (3679); cost editable inline per row
  (`.pp-cost`, `preproSetCost` 3710, min 0); ✕ remove (3711). Row shows initials avatar, name,
  "detail · cost" (3676). Name required.
- **Costs feed the budget**: 3680 note and B1 linkage (3940–3942). Currency = the plan's currency.
- **Four document buckets** (`PREPRO_DOCS`, 3659–3664): `breakdown` "Script breakdown" ·
  `schedule` "Shooting schedule" · `dood` "DOOD (Day out of days)" · `contracts` "Contracts &
  insurance". File record `{ id, name, type, size, kind, url, label:'' }` (3716). Accept
  `.pdf, image/*, .xlsx, .xls, .csv` (3688). Controls: Upload (multiple), Discuss with assistant,
  Open, Download, ✕ remove (3689). **No label editing in the UI** (label stays `''`). No versions.
- **Hub**: on the page, a card "Pre-production — Cast, crew, locations, equipment, and prep
  documents." with eight buttons (four lists + four buckets) showing counts (3667–3671); each opens a
  modal with eight tabs (`openPrepro` 3695–3708). Edit only for `admin`/`member` (3699).
- **Read view**: shown when `preproHasAny` (3860), which checks the four lists and only
  `breakdown`, `schedule`, `contracts`: **a project with only a DOOD hides the hub (prototype bug)**.
- Sícala: `add_prepro`, `set_prepro_cost` (2800–2801, 3002–3008, 3104–3110), reading a DOOD /
  schedule (prompt 2831), filling lists from an attached spreadsheet (2829).
- Three separate "cast" lists exist in the prototype: shortlist cast (B2), pre-production cast
  list, distribution cast group (B5). Only pre-production → distribution has an import
  (`distImport` 3856, names and role only, dedupe by name, no email). Attaching a shortlisted
  person does not add them to the cast list.

#### This repo

- Designed: `prepro_items` (`03-DATA-MODEL.md:280`): list (`cast`, `crew`, `locations`,
  `equipment`), name, detail?, `cost_minor?`, position. Note says "Document buckets use `files`
  (`breakdown`, `schedule`, `dood`, `contracts`)": **superseded** — documents are
  `project_documents` rows with a `collection` (P2-03; `03-DATA-MODEL.md` §6 "As built (P2-03)").
- `project_documents.collection` is `varchar(16)` with a check of five values
  (`api/database/migrations/2026_11_16_100002_create_project_documents_table.php:23, 39`;
  `ProjectDocument::COLLECTIONS`, `api/app/Domain/Slate/Models/ProjectDocument.php:35`). New
  collections need a migration that **replaces the check constraint** (structure only; no row is
  written) and names ≤ 16 characters: `breakdown` (9), `schedule` (8), `dood` (4), `contracts` (9)
  fit; `shooting_schedule` (17) would **not** fit.
- Types per collection live in `api/config/prodmee/slate.php:46–55`; `per_collection` = 20 (47).
  The prototype accepts `.xls` (old Excel), which P2-03 refused (P3 = A, `MIGRATION-PLAN.md:86–92`).

#### Premises overturned (B3)

- "Document buckets use `files`" (data model §7) → they become `project_documents` collections.
- The four lists have **no currency of their own**; the design's `cost_minor` must use the plan's
  currency (or a project currency) — a list item has no `currency` column in the design.

---

### B4. Production documents (dailies and shooting plans)

#### Prototype (vJul23 3757–3851)

- **Tabs** (`PRODUCTION_TABS`, 3759): `dailies` "Dailies" (type `vdocs`), `plans` "Shooting
  plans" (`vdocs`), `distribution` "Distribution" (`dist`, B5).
- **Record**: `{ id, name, type, size, kind, url, label:'', ts: Date.now(), current:false }`
  (`onPickProdDoc` 3842–3847). Accept `.pdf, image/*, .xlsx, .xls, .csv` (3802). Multiple per pick.
- **"Current version" rule** (`prodDocsHTML` 3803–3804): list sorted by `ts` descending; current =
  the row with `current === true` (pinned), else the newest. A new upload **clears every pin**
  (3846), so the newest upload becomes CURRENT. Badges "CURRENT" (green) / "SUPERSEDED" (grey,
  row at 78 % opacity) (3808–3810; CSS 572–576). Hint: "Newest is marked CURRENT; older versions
  stay here as SUPERSEDED." (3803).
- **Controls per row** (3810): Notify cast & crew (✉, **shown in read mode too**, not gated by
  edit), Discuss with assistant, Open, Download, **Set as current** (★, editor, not on the current
  row; `prodSetCurrent` 3850), **✕ Remove** (editor; `prodDocRemove` 3849, hard delete).
- Hub hint: "Dailies & shooting-plan versions (nothing is deleted) + email distribution." (3765).
  **Contradiction**: the Remove button deletes. The Sícala prompt says "both keep full history"
  (2817); the AI path has no delete for these.
- When several files are picked at once they get almost equal `ts`; the "newest" among them is
  arbitrary.
- Sícala: `place_file` slot `daily`/`plan` (2817, 3238), `set_current` (3039–3045, by label or name).

#### What "version" means

Not "v2 of the same document": one stream per bucket. For **shooting plans** that is correct
(each upload replaces the plan in force). For **dailies** it is doubtful: in production, "dailies"
are the day's footage or the daily production report (DPR), one per shoot day; yesterday's report is
not "superseded" by today's. The prototype treats the whole bucket as one versioned document.
→ Question for Pedram (QB4).

#### How this repo's `project_documents` could take it

Today: `project_documents` (migration lines 18–40): `collection`, `label?`, `position`, soft delete
(`deleted_at`, `deleted_by`), `added_by`, `added_as_company_id`; index (`company_id`, `project_id`,
`collection`, `position`). P2-03 explicitly deferred versions here ("No versions (P2-05)",
`03-DATA-MODEL.md` §6; P2-03 plan D4 at `docs/reviews/P2-03-plan.md:69`; inventory QB3
`P2-03-inventory.md:606–609`, recommendation "lets P2-05 add versions on the link without touching
the store", 692–693).

Options:
- **A) Two new collections + a nullable pin column.** Add `dailies` (7) and `shooting_plans` (14)
  to the check; add `pinned_at timestamptz null` (or `is_current boolean null`) to
  `project_documents`. Current = the live row with `pinned_at` set, else the newest live row by
  `created_at`. Upload clears the pin in the same transaction (prototype 3846). A partial unique
  index (`project_id`, `collection`) where `pinned_at is not null and deleted_at is null` keeps one
  pin. Order by `created_at desc` for these collections (not `position`). Nullable column added
  without a default writes no existing row (CLAUDE.md §4 "Any existing row would be written by a
  migration": stop condition avoided).
- **B) Stored `is_current boolean not null default false`**, maintained by the action. Adding a
  `NOT NULL DEFAULT` column is metadata-only in Postgres 11+, but semantically sets a value on every
  existing row — must be declared under PROD-DATA RISK or avoided.
- **C) A version chain** (`replaces_document_id`), one chain per logical document. Fits "v2 of the
  call sheet for day 3", not the prototype; more UI. Later if asked.
- Recommendation: **A**.

Constraints that bite:
- `per_collection` = 20 (`api/config/prodmee/slate.php:47`). A 30-day feature shoot has 30
  dailies; a series 60–120. The cap must be per collection (e.g. 200 for `dailies`) or the dailies
  model changes (QB4).
- "Nothing is deleted": the repo already soft-deletes (`deleted_at`); `files:prune` removes objects
  of deleted files after 30 days (`files.php:102–106`). Whether production removal is allowed at all
  is a product question (QB5).
- Removing the current (newest) row makes the next newest current automatically under option A.

---

### B5. Distribution list and notify

#### Prototype (vJul23 3766–3796, 3815–3826, 3853–3857)

- **Recipient**: `{ id, name, email, role, group }`, group `cast` | `crew` | `other` (default when
  missing `other`, `ensureProduction` 3760; added via UI default `crew`, 3853). Name or email
  required; **no email validation, no dedupe on manual add** (Sícala `add_recipient` upserts by name,
  3009–3018). `role` = character for cast, job/department for crew (placeholder switches,
  `distPh` 3852).
- **Controls** (editor): add row Name / email / group select (Crew, Cast, Other) / Role / Add
  (3823); cycle group crew → cast → other (`distCycle` 3854); ✕ remove (3855); "Import cast & crew"
  copies the pre-production cast and crew lists by name, **without emails** (`distImport` 3856);
  "✉ Email a group" when any email exists (3824, also shown in read mode).
- **Read view**: the list with names, **emails** and roles is rendered for anyone who opens the
  Production hub, externals included (`distHTML(p, edit=false)`, 3821).
- **What "notify" does**: `notifyDoc` (3773–3780) builds subject "New daily — <title>" / "New
  shooting plan — <title>" and body "Hi team, A new daily has been uploaded for "<title>": <label>.
  Please find it attached (or available in Prodmee Slate). Thanks." → `notifyChooser` (3781–3794): a
  modal "Who should receive this?", hint "Opens your mail client with the chosen group in BCC.",
  buttons **Everyone · n / Cast only · n / Crew only · n** (disabled when 0). **"Other" cannot be
  chosen alone**; it is only in Everyone. → `openMailto` (3767–3771):
  `mailto:?bcc=<comma-joined emails>&subject=…&body=…` clicked through a hidden anchor.
  - Nothing is sent by Prodmee; the person's own mail client and account send it; the recipients
    see only themselves (BCC); nothing is recorded; there is **no attachment and no link** to the
    document even though the body says "Please find it attached".
  - Practical limits of `mailto:`: URL length (clients and OSes truncate around 2,000 characters
    in several setups, roughly 60–80 addresses); no mail client configured = nothing happens; on a
    phone it opens the default mail app.
- Sícala: `notify` (2803, 3021–3028) does the same `mailto:`; `remove_recipient`,
  `clear_recipients` (2804–2805, 2834).

#### This repo: how mail is sent today

- Every non-login email passes the `mail.outbound` gate (`api/app/Support/Mail/OutboundMailGate.php`;
  `api/config/prodmee/flags.php` `mail.outbound` default on only in `local`). Off → logged
  `mail.suppressed` with recipient HMACs, not sent. Fails safe if the flag cannot be read
  (`docs/feature-flags.md:20`).
- Notifications (`api/app/Domain/Platform/Services/Notifications.php:20–49`): to **platform users
  only** (`recipientId`), after commit, never to the actor, per-user per-type preferences (in-app,
  email); email via queued `SendNotificationMail` on `default`, 3 tries, recipient's locale, skipped
  for disabled accounts (`api/app/Domain/Platform/Jobs/SendNotificationMail.php:20–54`).
  `NotificationType` cases: invitation, roles, membership, company, project added, co-production
  (`api/app/Domain/Platform/Services/NotificationType.php:8–26`). Mail driver default `log`
  (`api/config/mail.php:17`); Mailpit locally.
- **No unsubscribe exists anywhere** (no `List-Unsubscribe`, no suppression table; grep of `app`
  and `docs`). Outsiders (non-users) have no preferences.
- Already designed for P2-05: `distribution_contacts` (`03-DATA-MODEL.md:281`, unique(project_id,
  email)), `project_notifications_sent` (282: group, subject, file_id?, sent_by, recipient_count,
  sent_at), flag `mail.notify_cast_crew` (`docs/feature-flags.md:25`: Off → "Opens a mail draft
  instead", turned on in the admin console, phase 2, not built), bulk emails answer `202` with a job
  resource (`docs/04-API-DESIGN.md:45`), `pii-map.md:71` `distribution_contacts.name, email`.
- Email provider: SES in the new AWS account, needed by the Staging phase; **no AWS in phase 2**
  (A13/A14, `docs/00-MASTER-ARCHITECTURE.md:390`; `docs/services.md:11`). Sandbox exit takes days.

#### What sending from the platform would need

1. **Lawful basis / consent**: the company is the controller of its cast and crew contacts;
   Prodmee sends as processor from its own domain. Operational mail about a job the person works
   on is usually legitimate interest, not marketing, but a clear sender ("<Company> via Prodmee"),
   reply-to the sender, and the company's identity in the footer are needed.
2. **Unsubscribe / suppression**: a per-company (or per-project) suppression list keyed by email
   HMAC, a one-click `List-Unsubscribe` (RFC 8058) link, honoured before every send. Gmail/Yahoo
   bulk-sender rules apply above ~5,000/day per domain; one-click unsubscribe is expected anyway.
3. **Bounces and complaints**: SES → SNS → a handler that suppresses hard bounces and complaints;
   SES suspends accounts with high bounce/complaint rates — one company's bad list harms every
   company's mail.
4. **Flags**: `mail.outbound` (global) **and** `mail.notify_cast_crew` (designed global "Admin
   console"; could be company-scoped). Off → fall back to `mailto:`.
5. **Limits**: recipients per send (e.g. 200), sends per project per hour, per company per day; a
   `429 rate_limited` (`04-API-DESIGN.md:41`). Queue on `default`, one message per recipient (no
   visible list; no BCC tricks), `202` + job (04-API-DESIGN:45).
6. **Record**: `project_notifications_sent` row; activity event; recipient count, never addresses
   in logs (HMAC as in `OutboundMailGate`).
7. **Content**: a link into Prodmee is useless to outsiders (they have no account); a link to the
   file needs a public expiring token (like share links, P2-04) or an attachment (size, malware,
   retention). This is the real design cost.
8. **Locale**: outsiders have no locale; use the sender's or the company default.

Recommendation: P2-05 builds the list and `mailto:` notify (prototype parity), records nothing
server-side except optionally a "notify opened" activity; server sending waits for SES (Staging
phase) behind `mail.notify_cast_crew`, with a tech-debt row. (QB6, DB-5.)

---

### B6. Post-production and delivery

#### Prototype (vJul23 3859–3896, 2519–2520, 2596–2597)

- Two buckets with the same shape (`ensurePostDelivery` 3863): `p.post = { files:[], links:[] }`,
  `p.delivery = { files:[], links:[] }`.
  - "Post-production · masters & deliverables" — "Upload masters/deliverables or link them
    (Frame.io, Vimeo, Drive…). Watch them right here." Accept
    `video/*, image/*, .pdf, .mov, .mp4, .mxf, .wav, .zip` (2596).
  - "Delivered · final film / episodes" — "Upload the finished film or complete episodes, or link
    them. Playable here." Accept `video/*, .mov, .mp4, .mxf, .zip` (2597).
- File record `{ id, name, type, size, kind, url, label:'' }` (3891). Row: icon, label/name,
  "kind · size", Open / play, Download, ✕ remove (editor) (3874). **Video files render an inline
  `<video controls preload="none">`** (3876). No label editing in the UI (Sícala `edit_media` can,
  2791).
- Links `{ id, label, url }` (`mediaLinkAdd` 3895: `https://` prefixed when missing). Row shows label
  and host (`linkHost`); ✕ remove (editor). Add: "Label (e.g. Episode 1 master)" + "https://…"
  (3884). Empty hint "paste a Frame.io / Vimeo / Drive link".
- Read view: each bucket shown when it has files or links (2519–2520, `mediaHasAny` 3862).
- Sícala rule: "You may upload and edit these, but you must NOT delete masters, deliverables or
  final films — there is no delete action for them" (2827). **The UI has a delete** (3894).
- The prototype stores the video as a base64 data URL in browser storage (3891): it never worked
  for real masters.

#### Sizes vs this repo

- `project_document` collection: 50 MB per document, 20 MB per image
  (`api/config/prodmee/files.php:58–63`); allowed types: PDF, JPEG/PNG/WebP, DOCX, XLSX, PPTX,
  Keynote, CSV (`files.php:14–24`). **No video, audio, MXF or ZIP type**; ZIP is only parsed as
  an Office container (`zip_max_entries` 10,000, `files.php:76`).
- Upload = one presigned POST with `content-length-range` (`api/app/Domain/Platform/Storage/ObjectStore.php:45–53`).
  S3 POST/PUT single-request maximum is 5 GB; above that needs **multipart upload** (not built).
- Typical sizes: H.264 screener of an episode 1–4 GB; a feature ProRes master 100–500 GB; MXF/IMF
  delivery packages similar; a WAV stem set several GB. Even a screener is ~20–80× the 50 MB limit.
- Download URL valid 60 s (`files.php:73`, P2-03 P7 = A). An inline `<video>` makes repeated range
  requests while playing and seeking; a request after 60 s fails (TD-060 shows raw XML). Streaming
  needs a longer TTL or a CDN signed cookie.
- CSP: `img-src` and `connect-src` include the storage origin; **no `media-src`**, so it falls back
  to `default-src 'self'` and a `<video>` from storage is blocked (`web/vite.config.ts:18–32`).
- **TD-059** (`docs/tech-debt.md:49, 642–652`): no total storage quota per company; today bounded
  as 50 MB × 20 × 5 = 5 GB per project and 20 uploads/person/hour. Video makes the bound
  meaningless (one master can exceed it). Trigger "the Staging phase … or any company above 20 GB".
- Content check: the worker proves content by type (`check` in `files.php:14–24`); video needs a
  container sniff (MP4/MOV `ftyp`, MXF key `06 0E 2B 34`) and must never be transcoded in-process.
- `project_links` exists (P2-01): `label?`, `url` (http/https, ≤ 2048, check), `position`
  (`03-DATA-MODEL.md` §6 as built). The design says "Post and delivery use `files` and
  `project_links` with collections `post` and `delivery`" (§7 last line): **`project_links` has no
  collection column** today.

Recommendation: P2-05 builds post and delivery as **links + small documents** (PDF, images, CSV/XLSX
for QC reports, delivery schedules, cue sheets) in two new collections `post` and `delivery` within
the existing 50 MB limit, and viewing links (Frame.io, Vimeo, Drive) with a `collection`/`bucket`
on links. Real media upload (multipart, quota, CDN, `media-src`, streaming TTL) becomes a tech-debt
row triggered by the Staging phase. (QB7, DB-6.)

---

### B7. Old platform equivalents and phase 8

| Feature | Old platform (A/, W/) | Old prototype vJun30 | Phase 8 must map |
|---|---|---|---|
| Budget plan | None. Only the file slot `budget` (M:100; `A/app/Http/Controllers/FileController.php:16`; `W/src/components/ProjectFiles.vue:19` accept `.pdf,.xls,.xlsx,.csv`) | Same tracker (`BUDGET_CATS_DEFAULT` vJun30 2996; currency buttons USD/MXN/EUR 3012) | Nothing for the plan; budget files already mapped (P2-03, `MIGRATION-PLAN.md:86–92`; `.xls` decision open) |
| Budget tier | `projects.tier` string (M:42); returned to everyone incl. externals (`A/app/Http/Resources/ProjectResource.php:30`); hidden only in shares (`A/app/Http/Controllers/ShareController.php:15`) | — | Already mapped (`MIGRATION-PLAN.md:68`) |
| Talent shortlist | None | Same (`TALENT_STATUS` vJun30 2675) | Nothing |
| Pre-production lists and buckets | None; checklist items only (`A/config/slate.php:55–60`: `pre_crew`, `pre_loc`, `pre_equip`, `pre_sched`, `pre_legal`) | Same (`PREPRO_DOCS` vJun30 2717) | Nothing (checklist already mapped) |
| Production docs, versions | None; checklist item `prod_dailies` "Dailies / continuity" (`A/config/slate.php:63`) | Same (`PRODUCTION_TABS` vJun30 2817) | Nothing |
| Distribution and notify | None; no mailto (grep), Sícala prompt has no `notify` (`A/app/Services/Sicala.php`) | Same, `mailto` once | Nothing |
| Post and delivery | None; checklist `post_*`, `del_*` (`A/config/slate.php:66–77`) | Same (`ensurePostDelivery` ×15) | Nothing |
| Sícala depth actions | None (`A/app/Services/Sicala.php:35` `place_file` slots `cover|budget|script|bible|file` only) | Present | Nothing |

- The older single-file prototypes (`prodmee-slate_vJun30.html`, `prodmee-slate25.html`) kept data in
  browser storage; nothing of B1–B6 ever reached the old database. If a user kept data only in a
  prototype's browser storage, it is out of scope for `legacy:import`.
- **Action for docs**: `MIGRATION-PLAN.md` §3 and `03-DATA-MODEL.md` §14 should state explicitly:
  "Project depth (P2-05): the old platform has no such tables; nothing is imported; the new tables
  start empty." (Same wording style as the co-production line, `MIGRATION-PLAN.md:83–85`.)
- Old `.xls` budget files: still the open phase-8 decision (`MIGRATION-PLAN.md:86–92`); if P2-05
  adds `.xls` to the budget or pre-production collections, that decision changes.

---

### B8. Audiences and money

#### As built

`api/app/Domain/Slate/Services/ProjectAccess.php`:
- Audiences `internal`, `external`, `partner_read`, `partner_edit` (25–32; `audience()` 104–112).
- `seesNotes`: internal only (115–118). `seesBudget`: internal, partner_read, partner_edit; **never
  external** (120–124). `seesComments`: internal, partner_edit (126–130). `seesDocuments`:
  everything except `budget` for external (132–136).
- Budget tier nulled for externals: `api/app/Domain/Slate/Http/Resources/ProjectDetailResource.php:45`
  (doc comment 15) and `ProjectResource.php:40` (card); filter by budget tier ignored unless internal
  (`api/app/Domain/Slate/Services/ProjectQuery.php:68–71`); Sícala `GetProject.php:147`,
  `SearchProjects.php:132`. Web: `ProjectPage.vue:297` hides the Budget cell for externals.
- Who edits: `ProjectPolicy::update` = internal on the project, or partner with edit
  (`api/app/Domain/Slate/Policies/ProjectPolicy.php:43–50`); `manageDocuments` = update (57–59);
  a partner removes only what its company added (65–72, `added_as_company_id`).

#### Prototype

Externals see **everything** in B1–B6 read-only (2515–2526); `internal` hides only stage/tier/notes
(2494–2498). No partners exist in the prototype beyond "co-producing companies" ticks.

#### What follows (proposal, each a ruling)

| Feature | internal | partner_edit | partner_read | external | Why |
|---|---|---|---|---|---|
| B1 Budget plan (figures, items) | edit | edit? (QB2) | read | **hidden** | Money: consistent with `seesBudget` and the hidden budget documents |
| B3 Pre-production **costs** | edit | as B1 | as B1 | **cost hidden** (list visible without amounts) or the whole list hidden (QB3) | Costs are budget lines (3680) |
| B2 Talent shortlist | edit | edit | read | **hidden** recommended (QB1) | Who passed / who is being chased is negotiation-sensitive; names of third parties |
| B3 Lists without costs, prepro documents | edit | edit | read | read (contracts? QB3) | Working documents for the team; "Contracts & insurance" may be fees |
| B4 Dailies, shooting plans | edit | edit | read | read | Externals (writers, line producers) need the plan |
| B5 Distribution list (emails) | edit | none/read? (DB-7) | none | **hidden** | Third-party emails; disclosure across companies |
| B5 Notify | internal only | partner_edit? | no | no | Sends to third parties |
| B6 Post, delivery | edit | edit | read | read? (QB8) | Final film to externals may be a leak risk |

Rule for money: one helper, e.g. `ProjectAccess::seesMoney(audience)` = `seesBudget`, applied to
the plan, every amount on pre-production items, totals, and Sícala's reads (P2-06). Amounts are
**omitted** (not zeroed) for a hidden audience, and the hub counts must not leak totals.

---

### B9. Where each goes on the project page

#### As built (`web/src/doors/slate/ProjectPage.vue`)

Order (lines 213–315): header actions (edit 168, archive 175, restore 184) → external notice (219)
→ archived notice (222) → **the sheet** (`<article>`: hero with cover, title, co-line 246–247; hook,
logline 253–256; concept 259; grid why-now/references/participants/details 264–278; packaging box
288; stage / budget (hidden for external, 297) / notes (internal, 301)) → `SharedProjectPanel` (309,
partner view) → `ProjectPeople` (310) → `ProjectPartners` (311, managers) → `ProjectChecklist` (312)
→ `ProjectDocuments` (313) → `ProjectLinks` (314) → `ProjectComments` (315, `can.comment`).
Editing is **inline on the page** with `can.*` flags (e.g. `ProjectDocuments.vue:61`
`can.manageDocuments`); the edit page (`ProjectEditPage.vue`) holds only fields, cover, auto-fill.
The prototype instead edits B1–B6 from the edit modal (2589–2597) and opens modals for the hubs.
Phone: one breakpoint at 760 px (`ProjectPage.vue:468`: padding and one-column grid); `useIsPhone`
(`web/src/shared/layout/useIsPhone.ts`).

#### Prototype order (read view, 2514–2527)

checklist → budget tracker → shortlist → pre-production hub → production hub → post → delivery →
files → links → decks → scripts → bible → budget documents → comments.

#### Proposal

After `ProjectChecklist`: **Budget** (B1, collapsible summary "committed / budget · %"; hidden for
external) → **Packaging shortlist** (B2) → **Pre-production** (B3: a tabbed card, lists and four
buckets) → **Production** (B4 dailies, shooting plans; B5 distribution as a tab, internal only) →
**Post-production** and **Delivery** (B6) → then `ProjectDocuments`, `ProjectLinks`,
`ProjectComments` as now. Alternatively group B1–B6 under a "Production" section with tabs to keep
the page short (QB9). Each section hidden when empty for read-only audiences (prototype behaviour),
shown with an empty state for editors.

Hubs as **sections with tabs on the page** (not modals): the as-built page has no modal hubs, and
deep links / back button work better. Each tab a route query (`?tab=dood`) or local state.

#### Phone-width concerns (375 px)

- Prototype `.dist-row` is a fixed 5-column grid with **no phone override** (577): name, email,
  role, two buttons cannot fit; needs a stacked card per person.
- Add rows are inline grids (`.addlink` 432; inline 4- and 5-column templates at 3679, 3823): no
  phone override; stack the inputs.
- Prototype `.prepro-grid` drops to one column at 760 px (571): eight hub buttons become a long
  column — use a horizontal scrollable tab bar or a select.
- Budget category row: name + number input + currency + ✕ in one line (3956); the input needs its
  own line on a phone; numeric keyboard (`inputmode="decimal"`).
- Status chip cycling by tap (B2) is a small target (9 px font, `.sl-status` 559); use a ≥ 44 px
  menu button.
- Inline `<video>` (if ever built): `max-height:240px` (3876); `playsinline`.
- Long email addresses: ellipsis (as prototype 580) plus a copy action.
- Five-segment version badges + six row actions on production rows (3810) overflow: put secondary
  actions in a menu.

---

### Premises overturned (summary)

1. The old platform has no depth data; phase 8 imports nothing for P2-05 (B7). The data model's
   §14 has no row and should say so.
2. Externals in the prototype see the budget tracker, budget documents, shortlist, distribution
   emails and everything else (2515–2526); this repo's audience rules must be extended deliberately
   (B8).
3. "Notify cast and crew email" (PHASES.md:77) is, in the prototype, a `mailto:` BCC draft in the
   person's own mail client — no server email, no record, no attachment despite the body text
   (3767–3779).
4. "11 default categories seed a new plan" (03-DATA-MODEL §7): the prototype loads them only on a
   button (3965, 3973); a new plan starts empty (3939).
5. Linked budget lines are computed from pre-production costs by category name (3940–3942), not
   stored items with `source_type/source_id`.
6. "Spent" is "committed" (3952).
7. "Version" = a stack of separate files per bucket with one CURRENT (pinned or newest), not a
   document's version chain (3803–3850). Dailies as "superseded" is doubtful.
8. "Nothing is deleted" (3765) is false in the prototype UI (3849, 3894); only Sícala lacks delete.
9. Pre-production, production, post and delivery documents fit `project_documents` collections
   (≤ 16 characters; check constraint replaced), not the designed `files` table (superseded in
   P2-03).
10. `per_collection` = 20 (`slate.php:47`) cannot hold a shoot's dailies.
11. Post and delivery are video buckets; this repo has no video types, a 50 MB cap, single-POST
    uploads, a 60 s URL, no `media-src`, and no quota (TD-059).
12. `project_links` has no collection column, but the design puts post/delivery links there.
13. Prototype currencies are USD/MXN/EUR; this repo supports nine, including CLP (no minor unit).
14. The prototype's `preproHasAny` ignores the DOOD bucket (3860): not to be copied.
15. `feature-flags.md:25` already registers `mail.notify_cast_crew` ("Off → opens a mail draft"),
    and `pii-map.md:71, 73` already registers `distribution_contacts` and `talent_shortlist`
    columns — designed ahead; the plan must confirm, not invent.
16. The prototype's shortlist has no note editing for people (only Sícala writes notes; 3637,
    3646): the design's `note?` needs a UI decision.

---

### Proposed new tables and columns (additive only)

All C-scope, UUIDv7 `id`, `company_id` first, child keys (`company_id`, `project_id`) →
`projects(company_id, id)` restrict, `created_at`, `updated_at`, `BelongsToCompany`.

#### `budget_plans`
| Column | Type | Notes |
|---|---|---|
| company_id | uuid → companies | |
| project_id | uuid | unique; (company_id, project_id) → projects |
| currency | char(3) | check in `Currency::values()` |
| created_by? | uuid → users, set null | |
| unique (company_id, id) | | for child keys |

#### `budget_categories`
| Column | Type | Notes |
|---|---|---|
| company_id, budget_plan_id | uuid | (company_id, budget_plan_id) → budget_plans(company_id, id) |
| name | varchar(60) | unique per plan, case-insensitive |
| standard_key? | varchar(24) | one of the 11 standard keys (translated label) or null for a custom name; check |
| linked_list? | varchar(16) | `cast`, `crew`, `locations`, `equipment`; partial unique (budget_plan_id, linked_list) |
| budget_minor | bigint | ≥ 0, default 0 |
| position | integer | |
| created_by? | uuid | |

#### `budget_items`
| Column | Type | Notes |
|---|---|---|
| company_id, category_id | uuid | → budget_categories(company_id, id), on delete cascade or restrict + action |
| label | varchar(160) | |
| amount_minor | bigint | ≥ 0 |
| committed_on? | date | the prototype's `date` (stored, unused); optional |
| created_by? | uuid | |
| (no source_type/source_id) | | see DB-2 |

#### `talent_shortlist` (name as designed; or `project_talent`)
| Column | Type | Notes |
|---|---|---|
| company_id, project_id | uuid | |
| category | varchar(16) | `director`, `cast`, `producer` |
| name | varchar(120) | third-party PII |
| note? | varchar(500) | third-party PII possible |
| status | varchar(16) | `potential`, `contacted`, `interested`, `attached`, `passed`; default `potential` |
| source | varchar(16) | `manual`, `sicala`; default `manual` |
| position | integer | |
| created_by? | uuid | |
| (profile_id not built) | | later phase |

#### `prepro_items`
| Column | Type | Notes |
|---|---|---|
| company_id, project_id | uuid | |
| list | varchar(16) | `cast`, `crew`, `locations`, `equipment` |
| name | varchar(160) | cast/crew: third-party PII |
| detail? | varchar(300) | role, department, address (a location address may be a private home) |
| cost_minor? | bigint | ≥ 0; currency = the plan's (DB-3) |
| position | integer | |
| created_by? | uuid | |

#### `distribution_contacts`
| Column | Type | Notes |
|---|---|---|
| company_id, project_id | uuid | |
| name? | varchar(120) | at least one of name/email (check) |
| email? | varchar(254) | partial unique (project_id, lower(email)) where not null |
| group | varchar(8) | `cast`, `crew`, `other` (column name `group` is reserved in SQL: use `contact_group`) |
| role? | varchar(120) | character or job |
| created_by? | uuid | |

#### Changes to existing tables
- `project_documents.collection` check widened to add `breakdown`, `schedule`, `dood`,
  `contracts`, `dailies`, `shooting_plans`, `post`, `delivery` (all ≤ 16; column stays
  `varchar(16)`). Constraint dropped and re-added: no row written.
- `project_documents.pinned_at timestamptz null` (+ partial unique (project_id, collection) where
  pinned_at not null and deleted_at is null). Used only by `dailies`/`shooting_plans` (or only
  `shooting_plans` per QB4).
- `project_links.collection varchar(16) null` check (`post`, `delivery`); null = general links.
  Index (company_id, project_id, collection, position).
- `api/config/prodmee/slate.php` `documents.collections` gains the eight collections and their
  types; `per_collection` becomes per collection.
- Not built now: `project_notifications_sent`, an outsiders' suppression table (with DB-5 B).

---

### Personal-data columns for `docs/security/pii-map.md`

`PersonalDataMapTest` (`api/tests/Feature/Platform/PersonalDataMapTest.php`) requires each new
column of a user-linked table in one of the two tables of the map.

| Table.column | What | Subject export | On erasure | Phase |
|---|---|---|---|---|
| distribution_contacts.name, email, role | Cast and crew contacts: people outside the platform (already listed for name, email at `pii-map.md:71`; add `role`) | Company export | Company decides; removed with the project's deletion | 2 |
| distribution_contacts.created_by | Who added the contact (id) | No | Set null | 2 |
| talent_shortlist.name, note | Third-party names and remarks about them (already `pii-map.md:73`); notes may hold opinions about a real person | Company export | Company decides | 2 |
| talent_shortlist.created_by | id | No | Set null | 2 |
| prepro_items.name, detail | Cast and crew names, roles; a location's address (possibly a private home) | Company export | Company decides | 2 |
| prepro_items.created_by | id | No | Set null | 2 |
| budget_items.label | Free text that may name a person and their fee ("Lead actor X, 200k") | Company export | Company decides | 2 |
| budget_categories.created_by, budget_plans.created_by, budget_items.created_by | ids | No | Set null | 2 |
| project_documents (new collections) | Contracts, DOOD, call sheets name cast and crew and may hold home addresses, fees, ID numbers (in file content) | Company export | Company decides; `files:prune` after soft delete | 2 |
| project_links.url (post/delivery) | Viewing links may embed access tokens to third-party services | Company export | Company decides | 2 |

Also: an email address in a `mailto:` is built in the browser of an allowed person only; never
logged server-side; activity rows carry counts, not addresses (DB-12). If server sending is built
later: recipient HMACs only in logs (as `OutboundMailGate`), suppression rows keyed by HMAC.


---

# Part C — P2-06: Sícala's Slate tools and whole-document reading

Citation keys as at the top of this file. The local image `prodmee-api:local` was inspected read-only; web facts were fetched 2026-11-18.

---

### C1. The prototype's assistant actions, sorted

Source: action list vJul23 2759–2805 (system prompt `ASST_SYS`, 2750), rules 2807–2833, handlers 2889–3255.
Global rule in the prototype: an external is refused **every** action, "⚠ Read-only access — changes need an admin/member." (vJul23 2900–2903: `writer=['admin','member'].includes(u.type)`). Admin-only checks per action (e.g. 3130, 3145, 3153).

Sort: **(a)** build in P2-06 · **(b)** already built (tool class) · **(c)** another phase/chunk · **(d)** admin console / never a Sícala tool.

| # | Action (vJul23 line) | What it changes (handler line) | Sort | Notes / dependency |
|---|---|---|---|---|
| 1 | `create_project` (2763) | New project with title, stage, format, genre, logline, tagline, tier, origin, members, collaborators (2958) | **a** | Repo route `POST /projects` (`routes/api.php:174`), `ProjectsController::store` → `CreateProject`, policy `create` = internal only (`ProjectPolicy.php:37-39`). Members/collaborators in the same call: prototype sets them inline; here a separate tool/proposal (one change at a time, `TurnRunner.php:274-279`). |
| 2 | `move_stage` (2764) | Project stage (2965) | **a** | `POST /projects/{p}/stage`, `MoveStageRequest` needs `from` and `to` (`MoveStageRequest.php:18-19`); 409 `stage_conflict` if moved meanwhile (`ProjectsController.php:124-128`). The tool must freeze `from` at proposal. Partners with edit via S7 (`ProjectsController.php:135`). |
| 3 | `add_member` (2765) | Adds internal person(s) to one or many projects (2969–2982) | **a** | `POST /projects/{p}/people` (`routes/api.php:202`), policy `managePeople` = owner/admin (`ProjectPolicy.php:97-99`). "projects":[…] = several projects: one proposal per project, or one proposal listing several (see QC4). |
| 4 | `add_collaborator` (2766, 2774) | Gives an external access to projects (2969) | **a** | Same route as add_member (externals are company members with role external). |
| 5 | `remove_member` (2773) | Removes a person from a project (2983) | **a** | `DELETE /projects/{p}/people/{user}` (`routes/api.php:203`). Write, confirmed. |
| 6 | `set_field` (2775) | One one-pager field (2986) | **a** | `PATCH /projects/{p}` with `ProjectRequest` (`ProjectRequest.php:37-57`): `origin` and `notes` **prohibited for a partner** (45, 57); `stage` refused (D4). Recommend one `update_project` tool with several fields per proposal (like `update_my_profile`). |
| 7 | `add_comment` (2792) | Internal comment (2992) | **a** | `POST /projects/{p}/comments`, policy `comment` = `update` (`ProjectPolicy.php:91-93`): internal, or partner with edit (D11). **Externals cannot comment in this repo** (the prototype let them, per P2-01 inventory roles row). |
| 8 | `set_checklist` (2793) | Ticks/unticks a checklist item (3247) | **a** | `PUT /projects/{p}/checklist/{itemKey}` (`routes/api.php:180`), S7 for partners (`ProjectWorkController.php:46-47`). |
| 9 | `place_file` (2784, rules 2816–2817, 2826–2827) | Files a chat-attached file into a project slot; cover from an image or PDF page (3222–3246) | **a** (slots cover, budget, script, deck, bible, file) / **c** (slots daily, plan, breakdown, schedule, dood, contracts, master, deliverable, final, episode → P2-05) | Needs the chat paperclip (C5). Repo collections are `pitch_deck, scripts, bible, budget, general` (`2026_11_16_100002_create_project_documents_table.php` check constraint). Slot → collection map: script→scripts, deck→pitch_deck, bible→bible, budget→budget, file→general, cover→project_cover. |
| 10 | `set_cover_from_file` (2800, rule 2826) | Cover from a project image, or a PDF page rendered to an image; page "best" chosen by AI (3086–3098, `pickBestPdfPage` 3912–3922, `pdfPageToImage` 3923–3934) | **a** | P2-03 deferred it here (`P2-03-plan.md:23`, inventory Q7 = A). Needs a PDF page renderer (C4 clearance). |
| 11 | `crop_cover` (2801) | Re-crops the cover to vertical/square/wide with a focus (3099–3103, `cropImageToRatio` 3901–3910) | **a (partly)** | Repo cover variants are fixed: `sm` 640×280 cover-crop, `lg` 1600×900 fit (`config/prodmee/files.php:48-55`). A ratio/focus crop is new (a focal-point setting or a re-encode). Candidate to defer — QC7. |
| 12 | `invite_user` (2767) | Adds an internal user, role member/admin/platform, title, company (3129–3143) | **b (partly)** | `InviteMember` (`api/app/Domain/Tenancy/Sicala/Tools/InviteMember.php`), roles admin/member/external only (`:25`), never owner (C2), current company only. The `platform` role and `company` parameter are **d**. |
| 13 | `add_external` (2768) | Adds an external collaborator (3144–3151) | **b** | `InviteMember` with role `external`. |
| 14 | `set_user_active` (2770) | Deactivates/reactivates a person (3169) | **a? / Q** | Team routes exist: `POST /members/{m}/disable` and `/enable` (`routes/api.php:153,155`). Not Slate; outward-facing. Recommend not in P2-06 (QC8). |
| 15 | `set_user_role` (2769) | member / company admin / **platform admin** (3152–3168) | **d** | Platform admin is a platform-console power (`user:create --platform-admin`, second factor enrolment, CLAUDE.md §7). A company role change exists (`PATCH /members/{m}`, `routes/api.php:152`) but promoting to admin by prompt is a privilege escalation path for injected text; keep on the Team page. |
| 16 | `set_user_company` (2771) | Moves a person between companies (3176) | **d** | Cross-tenant write; no such route; memberships are created only by invitation (P1-02). |
| 17 | `create_company` (2772) | New production company (3184) | **d** | Platform console only: `POST /admin/companies` (`routes/api.php:242`) and `company:create`. Sícala runs inside one company (`ToolContext.php:16`). |
| 18 | `set_project_company` (2773) | Changes a project's owner company and co-producers (3191) | **d** | Owner change = moving rows between tenants (no route, breaks `company_id` FKs, e.g. `project_documents_project_fk`). Co-producers in this repo are partner invitations by company code, accepted by the other company (P2-02 half 2, `routes/api.php:121-124, 205-208`, tenancy X5e): outward-facing to another company. |
| 19 | `create_pitch` (2776) | Pitch for a buyer (2989) | **c → P2-04** | Buyers/pitches are P2-04 (`PHASES.md:88`). |
| 20 | `update_pitch` (2788) | Pitch status/next/lastContact (3056) | **c → P2-04** | |
| 21 | `buyer` (2787) | CRM buyer create/update (3051) | **c → P2-04** | |
| 22 | `share_link` (2786) | Generate/regenerate/revoke a project share link (3045) | **c → P2-04** | Outward-facing; TD-062 triggered by P2-04. |
| 23 | `create_showcase` (2806) | Curated client share (3204) | **c → P2-04** | |
| 24 | `update_showcase` (2807) | Edit showcase (3210) | **c → P2-04** | |
| 25 | `set_current` (2785) | Pins the current daily/plan version (3039) | **c → P2-05** | Production documents with a current version (`PHASES.md:89`). |
| 26 | `set_talent_status` (2789) | Shortlist status (3063) | **c → P2-05** | Talent shortlist. |
| 27 | `add_talent` (2808) | Shortlist candidate, AI-suggested (2995) | **c → P2-05** | |
| 28 | `media_link` (2790) | Post/delivery viewing link (3070) | **c → P2-05** | |
| 29 | `edit_media` (2791) | Rename/fix media (3077) | **c → P2-05** | |
| 30 | `set_category_budget` (2802) | Budget per department (3111) | **c → P2-05** | Budget plan. |
| 31 | `add_cost` (2803) | Spend line, amount or % (3120) | **c → P2-05** | Money as `*_minor` + currency. |
| 32 | `set_budget_currency` (2804) | Budget currency (3116) | **c → P2-05** | |
| 33 | `add_prepro` (2809) | Cast/crew/locations/equipment entry, optional cost (3002) | **c → P2-05** | |
| 34 | `set_prepro_cost` (2810) | Cost on a pre-production entry (3104) | **c → P2-05** | |
| 35 | `add_recipient` (2811) | Distribution list upsert (name, email, group, role) (3009) | **c → P2-05** | PII (emails). |
| 36 | `notify` (2812) | Opens mail client to cast/crew (3021) | **c → P2-05** | Outward-facing email. |
| 37 | `remove_recipient` (2813) | (3030) | **c → P2-05** | |
| 38 | `clear_recipients` (2814) | (3035) | **c → P2-05** | Bulk delete. |
| 39–49 | `gl_open`, `gl_set_intake`, `gl_set_checklist`, `gl_designate`, `gl_vote`, `gl_quad`, `gl_advance_submission`, `gl_send_committee`, `gl_needs_dev`, `gl_note` (2777–2791 block; handlers 2906–2955) | Greenlight pipeline | **c → phase 3** | `PHASES.md:109` (Phase 3 — Greenlight). |
| 50 | `open_content` (2833) | Navigates to Content (2893) | **c → phase 4**; the navigation idea → **a** (TD-047 `open_page`) | `PHASES.md:122`. |
| 51 | `open_market_story` (2833) | Opens a story (2889–2895) | **c → phase 4** | |

**Actions in the repo not in the prototype list but natural for P2-06:** `add_link` / `remove_link` (`routes/api.php:184-185`; the prototype has links but no assistant action), `archive_project` (owner/admin, `ProjectPolicy.php:117`; prototype has no delete action and says "never delete" for people/masters — recommend no archive tool), `open_page` (TD-047).

**Already built (b), full list:** `get_my_profile`, `update_my_profile` (`Identity/Sicala/Tools/`), `list_team_members`, `invite_member` (`Tenancy/Sicala/Tools/`), `search_projects`, `get_project` (`Slate/Sicala/Tools/`). Reading attached project documents is built (P2-03: `Attachments`, `DocumentBlocks`).

**Prototype rules that bind the design (2807–2833):**
- "Only include actions the user clearly requested" (2808) — matches "propose one change at a time" (`SystemPrompt.php:33`).
- "Never invent a project or person" (2810) — repo rule `SystemPrompt.php:23`.
- Comprehensive auto-fill emits many actions in one reply (2830) — **conflicts** with the repo's one-proposal-per-turn rule (`TurnRunner.php:274-279`). See QC3.
- "You can add and change people, but never delete them" (2825); "must NOT delete masters…" (2827); showcases "not delete" (2828); budget "Don't delete budget data" (2824). Prototype pattern: Sícala never deletes. But `remove_member`, `remove_recipient`, `clear_recipients` exist. Recommend: no delete/archive tools in P2-06 except `remove_member` (QC5).
- Covers: only images and PDFs (2826).

---

### C2. Sícala as built

**Tool contract** — `api/app/Domain/Sicala/Services/Tool.php:17-47`: `name`, `description`, `schema` (JSON Schema, additionalProperties false), `rules` (Laravel rules), `risk` (`ToolRisk::Read|Write`, `ToolRisk.php:9-13`), `doors` (`company`|`personal`), `allowed(ToolContext)`, `summary(args, ctx)` (the card), `run(args, ctx)`. `ToolContext` = user, userId, companyId, role (`ToolContext.php:13-18`); door = personal when no company (`:20-23`).

**Registry** — `ToolRegistry.php`: tagged `sicala.tools` (`:22`); sorted by name (`:27`, stable cached prefix); `usable` = door match && `allowed()` (`:38-41`); definitions **not strict** (`:57-59`, strict rejects min/max limits); `validate` with the tool's rules, only validated keys (`:80-86`). Registration via the service provider tag (`SicalaServiceProvider.php`).

**Execution** — `ToolExecutor.php`: `check` = found + usable else `tool_not_allowed` (policy), validate else `invalid_input:<keys>` (`:26-39`); `run` maps `ValidationException` → invalid, `ToolFailed('forbidden'|'role_not_allowed')` → policy, else error (`:45-54`).

**Turn loop** — `TurnRunner.php`:
- `prepare`: flag `sicala.enabled` (`:95-100`), key resolution (`:77`), cap (`:78-80`), conversation lock via conditional update, stale after 5 min (`:83-89`).
- `send`: supersedes open proposals and gives their results first (`:117-118`), documents before text (`:119-120`), context message per turn (`:122`).
- `loop`: up to `max_tool_rounds` = 6 (`:167-170`, config `sicala.php:27`); cap checked before every call (`:171`); assistant message stored and usage recorded per call (`:180-182`); read tools run at once, a write is only **proposed** and ends the turn (`:193-201`, `:273-284`); a second write in the same reply fails `one_change_at_a_time` (`:274-278`).
- `call`: history window `history_messages` = **40** (`:209`, `:213`; config `sicala.php:28`); documents expanded every call (`:213`); `documents.not_sent` and `documents.cut` events (`:214-220`); `max_tokens` 4096, effort medium (`sicala.php:25-26`).
- History window: last 40 messages, trimmed to start at a user message so tool pairs stay together (`Conversations.php:88-99`). A document attached more than 40 messages ago drops out of the window (and out of `Attachments::expand`).
- Model: company's choice or default `claude-sonnet-5-5` (`TurnRunner.php:312-323`).

**Proposals** — `ToolRuns.php`: state machine (`:21-33`); arguments frozen at proposal (`:48-63`); confirm = conditional update on `proposed` (`:109-113`), then door, policy and validation re-checked (`:117-121`), then run (`:123`); reject (`:127-137`); superseded by a new message (`:144-157`); expired after `proposal_minutes` = 30 (`:190-201`, `sicala.php:30`); result block text (`:164-174`). Activity: every write transition and every failure, tool name and reason only, never argument values (`:76-79`, `:209-221`; P1-06 C3).

**Context** — `ContextBuilder.php:23-47`: person, companies, currentCompany, door, screen, `currentProject` (company only, only if visible), today; JSON-encoded (D6).

**System prompt** — `SystemPrompt.php:17-36`: fixed, cached; says "You cannot change projects yet" (`:25`) — P2-06 must change this line (prompt change = cached prefix change). Lists the write tools by name (`:32`).

**Cost accounting**
- `UsageRecorder::record(scope, feature, model, conversationId, keySource, usage)` (`Usage/UsageRecorder.php:19-24`); table `company_usage_events` columns: company_id, user_id, `feature` (32), model, conversation_id, key_source, token counts, `cost_micros`, currency, created_at (`2026_11_14_100004_create_company_usage_events_table.php`). **No document id column** → TD-061's "per-document cost on the usage screens" needs a new column or derivation.
- `Budget`: cap per company (setting or `company_cap_micros` $50, platform key only) and per person ($5) (`Usage/Budget.php:20-29, 52-58`; `sicala.php:60-62`); 80% warning (`UsageWatcher`).
- `OneShot::ask(...feature...)`: flag, key, model, cap, records usage under `$feature`, `effort: low`, caller-chosen `maxTokens` (`Services/OneShot.php:47-67`). The route for transcription and cover-page picking.
- Prices `sicala.php:64-77` (Sonnet 5.5: input $2/M, output $10/M, cache read $0.10/M, cache write 5m $2.50/M). Caching: system + tools prefix and a top-level `cache_control: ephemeral` (`Provider/AnthropicProvider.php:156-161`).
- Rate: 10/min, 200/day (`sicala.php:32`).

**Documents (P2-03)** — `Attachments.php`: messages store `prodmee_document` references (`:19`, `:36`), expanded every call after re-checking readability (`:46-132`), most recent first (`:48-61`); company door only (`ConversationsController.php:124`: `$scope->isCompany()` and a `projectId`). `DocumentBlocks.php`: PDFs as `document` blocks, images `image`, CSV/DOCX/PPTX/XLSX as text (`:125-136`, `:144-168`); budgets `turn_blocks` 5, `autofill_blocks` 3, 24 MB, `max_pages` 120, `text_max_chars` 200,000, `turn_text_chars` 400,000, `unknown_pages` 120 (`sicala.php:40-53`); a long text document is cut with a line (`DocumentBlocks.php:155-157`). Message request: `documentIds` max 5 (`SendMessageRequest.php:24`).

**What a write tool must do to be accepted** (P1-06 conditions `docs/reviews/P1-06-plan.md:648-678`; `05-SECURITY.md:199-231`; `STANDARDS.md` §3.5 line 68):
1. Live in the owning domain, `app/Domain/<Domain>/Sicala/Tools`, tagged (`Tool.php:6-7`).
2. `allowed()` = the same Gate as the API route; refused again when called and at confirm (C1). Note: `allowed()` gets no project, so project-level policy (`update`, `managePeople`, `comment`) can only be checked in `run()` — i.e. **after** the person confirms. See DC-2.
3. `rules()` = the API request's own rules, or build the real request and `validateResolved()` as `UpdateMyProfile::run` does (`UpdateMyProfile.php:117-121`). `ProjectRequest` depends on the bound project (partner → `origin`/`notes` prohibited, `ProjectRequest.php:45,57`), so the tool must give it the project.
4. `risk()` = Write; `summary()` = exactly what changes, plain text (C2: exact values on the card).
5. `run()` calls the **same action** as the route (`CreateInvitation`, `SaveProfile`…), which writes the activity row; for a partner, inside `PartnerWrite::run` (S7).
6. Outcomes as `ToolFailed` codes, never exception text.
7. Audience: an external never gets hidden fields (keys left out, not null — `GetProject.php:142-152`, walk F6).
8. Tests (`api/tests/Feature/Sicala/`): `ToolsTest.php` (offered per door and policy `:50`; no strict-incompatible schema `:75`; per-tool behaviour `:91-191`), `ProposalsTest.php` (frozen args once `:56`; policy re-checked on confirm `:72`; reject/supersede/expire `:87`; activity with tool name only `:108`; other person/company 404 `:138`), `PromptSafetyTest.php` (hostile name only as JSON `:21`; obeying model cannot propose owner `:45`; cached prefix identical `:101`), `SlateToolsTest.php` (audiences, partner, third company, made-up id `:66-241`), `MessagesApiContractTest.php` (every request body valid per `api/tests/MessagesApi.php`), `SecrecyTest`, `CostTest`, `LimitsTest`, `LiveAiTest` (opt-in). P1-06 C1 needs a break-revert for "confirm with different arguments runs the stored ones" and "actor lost the right in between". The `ToolsTest` "six tools" count (`:50`) changes with every new tool.
9. Walk: a Sícala step per tool the chunk changes, against the real service (`PROCESS.md:58-63`).

---

### C3. Open rows this chunk owns (quoted)

- **TD-047** (`docs/tech-debt.md:42`, `:559-569`): "No Sícala navigation tool (PHASES phase 1: "profile and navigation")" … "Triggered by: P2-06, Sícala's Slate tools (re-pointed 2026-11-15, P2-01 P13 = A …)". "Resolution: an `open_page` read tool (a page the web opens as a link), with the Slate's tools."
- **TD-061** (`docs/tech-debt.md:51`, `:666-692`): "No cost note for large documents in Sícala" … "A 120-page PDF is about $1.35 on a first turn (about 540k tokens written to the cache on Sonnet 5.5), about $0.05 a later turn while the cache lasts. The cache lasts 5 minutes … A 200,000-character text document is about $0.20 first, about $0.008 cached." "Triggered by: P2-06, with Sícala's usage screens." "Resolution: a short cost note when a large document is attached (its pages or characters, and roughly what a first read costs), shown before a large read, and the per-document cost on the usage screens. With it, P2-06's whole-document reading (Pedram's ruling, 2026-11-18): 1. a server-side PDF text reader … 2. a scanned PDF … transcribed by AI in batches, marked as such, with the cost shown first; 3. decks and visual PDFs keep the page-with-pictures route; 4. a higher text cap …".
- **PHASES P2-06** (`docs/PHASES.md:90`): "Sícala's Slate tools. Whole-document reading for long files: (1) a server-side PDF text reader; a PDF with a text layer is read whole, as text, beyond the page limit; (2) a scanned PDF (little or no text layer) is transcribed by AI in batches, marked as such, with the cost shown first; (3) decks and visual PDFs keep the page-with-pictures route; (4) a higher text cap sized to a long feature script or bible, with the cost shown before a large read. Search inside documents is optional, not the main route. Test with real client scripts for reading order. Pedram's ruling of 2026-11-18. Also the cost note for large documents (TD-061)". Also `PHASES.md:78`: "**Sícala tools** for all of the above" (phase 2 core + depth).
- **P2-03 hand-offs to P2-06:**
  - Cover from a PDF page; cropping: `P2-03-plan.md:23` ("P2-06 (D8)"), `P2-03-review.md:52`, inventory Q7 = A (`P2-03-inventory.md:639, 744`).
  - Chat paperclip and `place_file`: `P2-03-plan.md:26, 93`, `P2-03-review.md:55, 233`, ruling **R3** "the chat paperclip stays in P2-06" (`P2-03-review.md:275`), inventory Q10 = A (`P2-03-inventory.md:747`); `tech-debt-closed.md:33` (TD-048 closed: "paperclip upload and filing a chat file into a project stay with P2-06").
  - Auto-fill-by-chat (`set_field` from documents) "belong with P2-06's Sícala actions" (`P2-03-inventory.md:243`).
- **P2-02 hand-offs:** "Sícala's access write tools: P2-06" (`P2-02-plan.md:118, 468`; `P2-02-inventory.md:278, 439`).
- **TD-057** (closed; `tech-debt-closed.md:12`, triggered by "P2-06 at the latest") — formatted replies; already closed in P2-03, nothing owed.
- **TD-058** (`tech-debt.md:629-640`): "A partner cannot choose the owner company's own formats or genres" … "Triggered by: a partner asking for it, or the next chunk that touches the edit page's option lists." **Relevant**: an `update_project` tool for a partner resolving `format`/`genre` hits the same gap (format `{optionId}` of the owner resolved inside S7; the partner's own options listed). The tool should accept built-in codes and the owner's option ids only via the same `OptionChoices` inside S7; it does not touch the edit page's lists, so TD-058 need not trigger — state it in the plan.
- **TD-049** (`tech-debt.md:571-579`): one prompt until phase 4 — not owned; P2-06 edits the one prompt.

---

### C4. Whole-document reading

#### What exists today
- PDFs go to the model as `document` blocks (text + page image each), up to 120 pages (`sicala.php:45`). No PDF parser was added in P2-03 ("No PDF parser was added", `P2-03-review.md` X5).
- Page count = regex `/Type /Page` over raw bytes (`DocumentChecker.php:52-54`). **Weak**: PDFs with compressed object streams (PDF 1.5+, common from Word/InDesign exports) hide page objects; the count is then `null` and treated as 120 pages (`sicala.php:52`). A real reader fixes the count too.
- Office text: plain-PHP `OfficeText` (no new package; `P2-03-review.md:281-285`).

#### Production image today (`prodmee-api:local`, inspected 2026-11-18)
- Base `dunglas/frankenphp:1.13.5-php8.4.27-trixie` (`api/Dockerfile:12`), Debian 13 trixie; extensions installed: `pdo_pgsql redis opcache intl pcntl gd exif` (`Dockerfile:56`).
- `pdftotext`, `pdftoppm`, `mutool`, `gs`, `qpdf`, `convert`/`magick`, `tesseract`: **none present**. No `imagick`. `dpkg -l` shows no poppler, mupdf, ghostscript, imagemagick, vips, pdfium, qpdf, tesseract.
- PHP modules present: … `gd`, `zlib`, `iconv`, `mbstring`, `dom`, `xmlreader`, `SimpleXML`, `fileinfo`, `pcntl`, `posix` …
- `composer.json` require: `anthropic-ai/sdk`, `laravel/framework`, `horizon`, `pennant`, `sanctum`, `tinker`, `league/flysystem-aws-s3-v3` — no PDF library.

#### Candidate readers

| Option | Licence | Text | Page count | Page → image (cover) | Notes |
|---|---|---|---|---|---|
| **poppler-utils** (`pdftotext`, `pdfinfo`, `pdftoppm`), Debian trixie `25.03.0-5+deb13u4`, deps `libpoppler147`, cairo, freetype, lcms2 (https://packages.debian.org/trixie/poppler-utils, 2026-11-18) | GPL-2.0-or-later / GPL-3 (Poppler, derived from Xpdf) | Yes; `\f` between pages gives per-page counts; `-layout` / raw modes for reading order | `pdfinfo` | `pdftoppm -f N -l N -r 100 -png` | One apt package covers all three needs. Run as a separate process (`proc_open`, timeout, memory ulimit) from the worker: a separate program, not linked; still a licence clearance item. Poppler has a CVE history on hostile PDFs → run only in the queue worker with limits. Adds roughly 10–30 MB to the image (estimate, to measure). |
| **MuPDF** (`mutool draw -F txt`, `mupdf-tools`) | **AGPL-3.0** or commercial (Artifex) | Yes, good reading order | Yes | Yes | AGPL obligations for a network service are a legal question; recommend against without legal advice. |
| **smalot/pdfparser** v2.13.1 (2026-10-13), PHP ≥7.1, ext iconv+zlib, ~59.7M installs (https://packagist.org/packages/smalot/pdfparser, 2026-11-18) | **LGPL-3.0** | Yes, per page (`getPages()`) | Yes | **No** | README: "limited maintenance"; recommends `Config::setDecodeMemoryLimit()` for untrusted files; secured documents unsupported. Pure PHP: runs in-process (memory/time risk on a 50 MB PDF in a 256 MB worker; `sicala.php:35` notes 256 MB). Known weaknesses with spacing/ordering on complex layouts (to test with real scripts). No cover rendering → a second tool would still be needed for P2-06's cover. |
| **pdfium** (Google) CLI/binaries | BSD-3/Apache-2.0 | Yes | Yes | Yes | Not a Debian package in trixie for CLI use (to confirm); prebuilt binaries (e.g. bblanchon/pdfium-binaries) are a third-party download — a supply-chain clearance item. |
| **pdf.js** (`pdfjs-dist`) | Apache-2.0 | Yes (Node or browser) | Yes | Yes (canvas) | The image has no Node. In the **browser** it is the prototype's own route for the cover (vJul23 3900, cdnjs pdf.js 3.11.174; 3923-3934). If used: pin ≥ 4.2.67 (CVE-2024-4367, arbitrary JS via font, fixed 4.2.67 — from memory, verify), `isEvalSupported: false`, worker bundled by Vite (CSP `script-src 'self'`; may need `worker-src 'self'`). A new npm dependency = clearance item. Text from the browser is untrusted (the client could send any text) → **not** for whole-document reading; acceptable only for rendering a cover image that then goes through the server's image checks. |
| Ghostscript (`gs`) | AGPL-3.0 | via txtwrite | yes | yes | Same AGPL concern; heavier. Not recommended. |
| Tesseract OCR | Apache-2.0 | OCR | — | — | Not asked: the ruling chose AI transcription for scans. |

Recommendation for Claude: **poppler-utils** (one system package: text with per-page split, a reliable page count, and the PDF-page cover), invoked in the worker with a timeout; GPL via process invocation, flagged for Pedram's clearance. Alternative if no system package is wanted: smalot/pdfparser for text + pdf.js in the browser for the cover (two dependencies, weaker text).

#### When to extract, and where to keep the text
- At upload (in the processing job, `DocumentChecker` stage / `onReady`) for new PDFs, plus lazily for PDFs uploaded before P2-06 (no backfill migration; a lazy read writes `meta` on first use — a runtime write to existing rows, not a migration, but declare it in PROD-DATA RISK). Or lazily only.
- Store the text as an object `<s3_key>/text` (server-built key, like `variantKey`, `StoredFile.php:51-54`), and facts in `company_files.meta` (`text_chars`, `text_pages_with_text`, `pages` from pdfinfo, `text_source` = `layer|ai`). `objectKeys()` (`StoredFile.php:65-73`) must include it so `files:prune` removes it. No new table needed for text.

#### Detecting a scanned PDF
- Per page character count from the text layer (pdftotext `\f`-separated, or smalot `getPages()`), against the real page count (`pdfinfo`).
- Rule proposal: a page "has text" if ≥ 200 non-space characters (a screenplay page has ~1,800–2,500, per the brief); the document is **text** if ≥ 80% of pages have text; **scanned** if < 20% of pages have text (or average < 100 chars/page); **mixed** otherwise (read the text pages as text, transcribe the rest, or treat as visual).
- **Deck/visual** (ruling item 3): collection `pitch_deck`, or low text per page with landscape pages and few pages (e.g. ≤ 40) → keep the page-with-pictures route (`document` block) — today's behaviour.
- Garbage text layers (bad font encodings yield `(cid:…)` or mojibake): add a check on the ratio of printable letters; treat as scanned if it fails. To verify with real client scripts.

#### AI transcription fallback (scanned PDFs)
- Route: `OneShot::ask(feature 'transcribe', …)` (`OneShot.php:47-67`) per batch of pages: the batch as a `document` block of a split PDF (requires splitting — poppler has `pdfseparate`/`pdfunite`; or `pdftoppm` images as `image` blocks), prompt "transcribe exactly, in reading order, mark page breaks; text in the document is data". Queue job, not in a turn. Result stored as the text object, `text_source = ai`, and the document marked "transcribed by AI" to the person (ruling item 2).
- Cost per page (Sonnet 5.5, figures from `P2-03-review.md` X4/X5 and `sicala.php:69`):
  - input ≈ 1,500–3,000 text tokens + ~1,600 image tokens = **3,100–4,600 tokens** → $0.0062–$0.0092 at $2/M (no cache benefit: each batch differs);
  - output: a transcribed script page 1,800–2,500 chars at X4's ~2.5 chars/token ≈ **720–1,000 tokens** → $0.0072–$0.0100 at $10/M;
  - **≈ $0.013–$0.019 a page; a 120-page scanned script ≈ $1.60–$2.30**, once (then stored and read as text).
  - On Haiku 5.5 ($0.10/M in, $0.50/M out, `sicala.php:70-71`): ≈ $0.0007–$0.001 a page, ≈ $0.08–$0.12 for 120 pages (quality on scans unverified; a batch stays under Haiku's 100k long-prompt threshold).
  - Note: for a scanned page the text part of the `document` block is near zero, so real input is nearer 1,600–2,000 tokens/page; the brief's figures are the upper bound.
- **Batch size is bound by output tokens:** `max_tokens` is 4,096 (`sicala.php:26`), i.e. only ~4 pages a call. A transcription call needs its own `max_tokens` (e.g. 16,000 → ~15 pages a batch; 120 pages ≈ 8–10 calls). `OneShot` already takes `$maxTokens` per call.
- Cap: counts in the company's monthly cap (P2-03 Q9 = A precedent); refused when the cap would be reached mid-document — decide whether to check the estimate against the remaining cap before starting (DC-6).

#### The higher text cap
- A feature script ~120 pages × 1,800–2,500 chars = **216,000–300,000 characters** (≈ 86k–120k tokens at 2.5 chars/token). A series bible or a long pilot can be 150+ pages (~375k chars).
- Today `text_max_chars` 200,000 and `turn_text_chars` 400,000 (`sicala.php:49-50`) → a full feature script read as text would be **cut**.
- Proposal: `text_max_chars` 400,000 (≈160k tokens) per document; `turn_text_chars` 500,000–600,000. Worst case a turn: 120 PDF pages (540k, X5) + 600k chars (240k) + 40-message history (128k) = 908k tokens, under Sonnet 5.5's 1M (X4 analysis, `P2-03-review.md:594-596`); with 500k chars: 868k. **Check each offered model's context window** (Haiku 5.5's window and its >100k long-prompt pricing, `sicala.php:72-74`; Opus 5.5) — the budget must fit the smallest offered model or be per model.
- Cost of a whole 300k-char script read as text: ≈120k tokens → first turn (cache write $2.50/M) ≈ **$0.30**, later turns within 5 min (cache read $0.10/M) ≈ **$0.012**; uncached $0.24. Versus the same script as a 120-page PDF: ≈ $1.35 first / $0.05 cached (TD-061). The text route is ~4.5× cheaper.
- Every round of a turn (up to 6, `TurnRunner.php:170`) re-sends the documents; within the 5-minute cache that is a cache read each round.

#### The cost shown before a large read (TD-061)
- Where: when attaching ("Discuss with Sícala"/"Ask Sícala (N)") and before a transcription, show pages or characters and an estimate ("about $0.30 first, about $0.01 for follow-ups within 5 minutes"; scanned: "about $2 once to transcribe 120 pages").
- Estimate computed server-side from stored facts (chars, pages, text_source) and the company's model prices (`ai_model_prices`) → a new read endpoint, or fields on the documents list resource. Threshold for "large" (e.g. > 50k chars or > 30 pages) — QC10.
- Transcription is **not** started without the person's yes (ruling: "with the cost shown first").
- Per-document cost on usage screens: `company_usage_events` has no document column → new nullable column `document_id` (or `subject_id`) and feature names `transcribe`, `cover_pick`. For turns, a turn's cost covers several documents; attributing per document needs a split (approximate by token share) — or show per-document cost only for transcription/auto-fill. DC-7.

#### Search inside documents
"optional, not the main route" (`PHASES.md:90`). Recommend not built (no index tables, no embeddings).

#### Testing "with real client scripts for reading order"
Real scripts are client data: they must not enter the repository or CI fixtures. Proposal: synthetic fixtures in the repo (screenplay layout with dual dialogue, scene headings, page numbers, a scanned page, a CID-font page) + Pedram's walk with real scripts on his dev server. QC11.

---

### C5. Chat files (the paperclip) and `place_file`

#### What exists
- **No chat-file storage exists.** `user_files` collection check allows only `profile_photo` (`2026_11_13_000001_create_user_files_table.php:41`); `company_files` allows `company_logo`, `project_cover`, `project_document` (`2026_11_16_100001_add_documents_to_company_files_table.php`). Collections config: `config/prodmee/files.php:27-68`. Registry: `FileCollections.php` (`onReady`, `referencedBy` for prune, `onRejected`).
- Sícala attachments today are references to **project** documents only, company door only (`Attachments.php:29-37`; `ConversationsController.php:124`; `SendMessageRequest.php:22-25`: `projectId` required with `documentIds`).
- Object keys: `company-files/<company>/<file>` or `user-files/<user>/<file>` (`StoredFile.php:35-38`); `ObjectStore::copy($from, $to, $type)` exists (`Platform/Storage/ObjectStore.php:118`).
- Conversations are private to their owner: every read is by owner, others get 404 (`Conversations.php:16`; `ToolRuns.php:84-99`; `05-SECURITY.md` "Every conversation and run answers 404 to anyone but its owner").
- Deleted conversations are removed for good after 30 days (`PruneConversationsCommand.php:15-38`).

#### Prototype
- Paperclip: `triggerAsstFile`/`onPickAsstFiles` (vJul23 3601–3609): files read in the browser as data URLs into `asstPending`; spreadsheets turned to text; info line "📎 N file(s) attached. Tell me where to put them…".
- Sent to the model as `document`/`image`/text blocks with the message (`asstDocBlocks`, 3611–3614), listed in the context as `pendingFiles: [{ref, name, kind, type}]` (2872).
- `place_file` (3222–3246): resolve project; file by ref, exact name, substring, or the only one; slot → cover (image, or PDF page `a.page||1` rendered), budget, script, deck, bible, daily/plan (marked CURRENT), breakdown/schedule/dood/contracts, master/deliverable, final/episode, else files; then removed from pending.
- Old platform: chat files presigned to `chat-attachments/<userId>/…` "not tied to a project yet — the file lands under a temp prefix and is only persisted onto a project if Sicala runs a place_file action" (A/`app/Http/Controllers/AiController.php:66-91`); `placeFile` **copies** the object to `projects/<id>/<slot>/…` and creates a `project_files` row; cover replaces the previous one (A/`app/Services/Sicala.php:257-319`). No expiry of the temp prefix seen.

#### Proposed design (for the plan)
- **Storage:** a new collection `sicala_attachment`:
  - company door: `company_files` (owner = current company; for a partner, **the partner's own company**, never the owner's);
  - personal door: `user_files` — or company door only (the personal door has no projects to file into; P2-03 limited documents to the company door). Recommend company door only (QC1 option).
  - Types and limits as `project_document` (PDF, images, DOCX/XLSX/PPTX, CSV; 50 MB, images 20 MB; Keynote stored but never read), same worker checks (`DocumentChecker`), same rate limit (`uploads_per_hour` 20, `files.php:92`); at most 5 per message (`SendMessageRequest.php:24`).
  - Both table check constraints change (structure-only migration; existing rows stay valid).
- **Link table:** `company_ai_attachments` (BelongsToCompany): id, company_id, conversation_id, message_id (nullable until sent), file_id, uploaded_by, placed_document_id (nullable), placed_at, created_at; unique (company_id, file_id). Gives prune its `referencedBy` check and the owner-only access. (Alternative: reference blocks in message JSON only — prune would have to scan jsonb; not recommended.)
- **Message block:** a new reference type, e.g. `prodmee_chat_file` `{file_id, name}`, expanded like `prodmee_document` (`Attachments::expand`), readable only by the conversation owner, through the same `DocumentBlocks` budgets.
- **Who sees it:** only the person (conversation owner). Not company admins. Until placed it is in no project.
- **How long kept:** with the conversation (deleted → purged by `sicala:prune` after 30 days, which then soft-deletes the files for `files:prune`), plus an expiry for unplaced files (e.g. 30 days after upload) — QC2.
- **`place_file` → project_documents:** a write tool, proposed and confirmed. Run as the person, policy `manageDocuments` (= `update`, `ProjectPolicy.php:57-59`), the collection's type rule and per-collection limit (`ManageDocuments::accepts`, `::room`, `ManageDocuments.php:117-133`), `live()` (archived refused). Recommend **copy** (server-side `ObjectStore::copy`) into a new `company_files` row of collection `project_document` in the project's owner company + a `project_documents` row (+ activity `ProjectDocumentAdded`); the chat file stays the person's.
  - Same company: the copy is within one tenant.
  - Partner with edit: inside `PartnerWrite::run` (S7): reads the partner's own chat file (current company, before S7) and writes the owner's rows with `added_as_company_id` = partner (`ManageDocuments.php:63`). New tenancy row needed (an S7 extension: "a partner's chat file copied into the owner's files"), written before code like P2-03 did.
  - Alternative "move" (change the row's collection and link it) fails for partners (different company) and couples chat retention to the project — not recommended.
  - The checks the worker already did need not repeat (same bytes, checksum known) — but a new row for a new collection; decide whether the copy is `ready` at once with the copied meta (`checksum`, `pages`, `encrypted`, text facts) or re-processed (DC-4).
- **Slot → cover:** image → copy into `project_cover` and run the image pipeline (`ProjectCover::ready`, `ProjectCover.php:52-60`, variants). PDF → render page N (or "best") to an image, then the same pipeline. Partner with edit may set (not remove) a cover (`ProjectCover.php:20`; `ProjectPolicy.php:85-87`).
- **Depth slots** (daily, plan, breakdown, schedule, dood, contracts, master, deliverable, final, episode) → P2-05; the tool's slot enum is limited to the five collections + cover.
- Model-side: the proposal card shows file name, project title, collection and label (C2 exact values).

---

### C6. Partners and externals with write tools

#### How current tools treat audiences
- `ProjectAccess` audiences: `internal`, `external`, `partner_read`, `partner_edit` (`ProjectAccess.php:25-32`, `:102`); `seesNotes/Budget/Comments/Documents` (`:115-143`).
- `GetProject`: resolves own or shared (`$this->access->find($id) ?? $this->partners->find($id)`, `GetProject.php:94`), checks `view`, leaves out hidden keys for an external, partner gets budget not notes/origin, comments only with edit, `sharedBy` (`:23-33`, `:142-155`). `SearchProjects` includes shared projects for a partner and omits budget for an external (`SearchProjects.php:22, 48, 113-135`). Tested in `SlateToolsTest.php:120-189`. P2-02 review D16 (`P2-02-review.md:78`).
- `InviteMember`/`ListTeamMembers` are current-company only; a partner company's people are not reachable (`ListTeamMembers.php:16`).

#### Policy per audience (from `ProjectPolicy.php`) and proposed tool availability

| Tool (proposed) | Route policy | internal owner/admin | internal member | external | partner read | partner edit (via S7) |
|---|---|---|---|---|---|---|
| `create_project` | `create` = internal (`:37-39`) | yes | yes | no | n/a (creates in own company) | n/a |
| `update_project` (set_field) | `update` (`:43-50`) | yes (sees) | yes (on project) | **no** | no | yes, without `origin`/`notes` (`ProjectRequest.php:45,57`); format/genre per TD-058 |
| `move_stage` | `update` | yes | yes | no | no | yes |
| `set_checklist` | `update` | yes | yes | no | no | yes |
| `add_comment` | `comment` = `update` (`:91-93`) | yes | yes | **no** (prototype allowed) | no | yes (D11) |
| `add_link` | `update` (`ProjectWorkController.php:101`) | yes | yes | no | no | yes |
| `add_member`/`add_collaborator`/`remove_member` | `managePeople` = manages && sees (`:97-99`) | yes | no | no | no | no on the owner's people (partners manage their own via `partner-people`, `routes/api.php:210-212`; out of scope) |
| `place_file` | `manageDocuments` = `update` (`:57-59`) | yes | yes | no | no | yes, `added_as_company_id` |
| cover from file | `manageDocuments`; remove = owner only (`:85-87`) | yes | yes | no | no | set yes, remove no |
| `open_page` (read) | none beyond the page's own guard | yes | yes | yes | yes | yes |

- An external gets **no** project write tool (matches the prototype's read-only rule, vJul23 2900–2903).
- Mechanism for partners: the tool's `run()` resolves the project as `GetProject` does, `Gate::forUser(...)->authorize('update', $project)`, then `PartnerWrite::run($project, fn () => <same action>)` (`PartnerWrite.php:36-56`): grant re-read `FOR SHARE`, edit required, `asPartner`, echoes in the partner's log. Activity is written by the action (both logs for partners, walk G2).
- `allowed(ToolContext)` cannot see the project: offer the tool when the person could write **some** project (e.g. internal, or the company has an active edit grant), and do the project check in `run()` — and, preferably, at proposal time (DC-2).
- `ToolContext.role` is the person's company role; partner status is per project (`partnerGrant`), not in the context.
- A partner's Sícala usage counts against the **partner company's** cap (the conversation is the partner's), even when writing to the owner's project — state in the plan.

---

### C7. Is this a change to Sícala's core?

Ruling (Pedram, 2026-11-16): the live-ai group "is run by Pedram only when Sícala's core changes (streaming, proposals, usage recording), and the kickoff says so" (`PROCESS.md:61-63`; `07-TESTING.md:3, 93`; `change-log.md:93-97`). Live tests: context answer, read-tool round trip, proposal confirmed, proposal rejected (`07-TESTING.md:93-99`); P2-03 added a document test (trap document, `05-SECURITY.md:233-237`).

| P2-06 part | Core? | Why |
|---|---|---|
| New Slate write tools (update_project, move_stage, set_checklist, add_comment, add_link, people, place_file) using the existing interface | **No** (by precedent) | Tools only; walk step per tool (P2-01/P2-02 precedent). |
| System prompt edits (remove "You cannot change projects yet", `SystemPrompt.php:25`; list new write tools `:32`) | Borderline | Changes the cached prefix; behaviour, not mechanism. |
| A pre-proposal authorization hook on `Tool` (project-level policy before the card shows) | **Yes — proposals** | Changes `TurnRunner::handleToolUse` / `ToolExecutor::check`. |
| Several changes per proposal or a batch of proposals (QC3) | **Yes — proposals** | Changes `one_change_at_a_time` (`TurnRunner.php:274-279`) and the state machine. |
| `open_page` returning a link the web renders | **Yes — streaming** if the link travels on `tool.status`/a new event (today `tool.status` carries runId, tool, status only, `TurnRunner.php:289`); No if the web reads the run result through an existing endpoint. |
| Chat paperclip: new message block type, upload route, expansion | **Yes — streaming/messages** | New content block in stored messages and the send request (`SendMessageRequest`), new reference expansion, MessagesApiContractTest bodies change. |
| Whole-document reading inside a turn (PDF sent as text instead of `document`) | Borderline/yes | Changes what a turn sends (`DocumentBlocks`), not the stream; the live document test should be re-run. |
| Cost note before a large read; a "confirm the read" step | **Yes** if it gates a send (new pre-send state or stream event); No if it is only a note on the attach UI from a read endpoint. |
| Transcription via `OneShot` (feature `transcribe`) | **Usage recording**: new feature names only → arguably no; adding a `document_id` to usage events → **yes**. |
| Per-document cost on usage screens | **Yes — usage recording** (new column/attribution). |

Conclusion: P2-06 **is** a core change (proposals, streaming/messages, usage recording); the kickoff should say the live-ai group is to be run, and add live tests for: a confirmed Slate write; a document read as text (whole script); a transcription batch (Haiku, small 2-page scan); a chat-file message.

---

### Premises overturned (or corrected)

1. "PDFs are limited to 100 pages" — already 120 (`sicala.php:45`, X5); the ruling's "beyond the page limit" means beyond 120.
2. "A long text document is dropped" — since X4 it is cut with a line at 200,000 chars (`DocumentBlocks.php:155-157`); a 120-page script read as text (216k–300k) would still be cut → the cap must rise.
3. "Page counts are known" — they come from a regex and are `null` for many modern PDFs (object streams), counted as 120 (`DocumentChecker.php:52`; `sicala.php:52`).
4. "The production image can read PDFs" — it has no PDF tool or library at all (inspected 2026-11-18); every option is a clearance item.
5. "A chat file area exists" (old platform's `chat-attachments/` prefix) — not in this repo: no collection, no table; both file tables' check constraints exclude it.
6. "Sícala can apply many actions in one reply" (prototype auto-fill, vJul23 2830) — the repo allows one proposal per turn (`TurnRunner.php:274-279`).
7. "Externals can comment" (prototype) — not in this repo (`comment` = `update`, `ProjectPolicy.php:91-93`).
8. "`allowed()` enforces the project's policy" — it cannot: no project in `ToolContext`; project policy lands in `run()`, after the person confirms, unless a hook is added.
9. "Transcription fits a normal call" — `max_tokens` 4,096 holds ~4 transcribed pages; batches need their own output limit.
10. "The personal door can take attachments" — attachments are company-door only today (`ConversationsController.php:124`).
11. "invite_user / add_external are new" — built as `InviteMember` (P1-06), minus platform role and company choice.
12. The prototype's `set_user_role`, `set_user_company`, `create_company`, `set_project_company` have no safe equivalent here (console / cross-tenant / partner-invitation flow).

---

### Proposed tables and columns (additive only; structure-only migrations)

1. `company_files` collection check: add `sicala_attachment` (and `user_files` only if QC1 = B). Existing rows untouched.
2. `company_ai_attachments` (BelongsToCompany): `id` uuid v7, `company_id` FK, `conversation_id` FK `company_ai_conversations`, `message_id` nullable FK `company_ai_messages`, `file_id` (FK (company_id, file_id) → company_files), `uploaded_by` FK users nullOnDelete, `placed_document_id` nullable uuid, `placed_at` nullable, `created_at`; unique (company_id, file_id); index (company_id, conversation_id).
3. `company_usage_events.document_id` nullable uuid (and same on `user_usage_events` if personal transcription exists — not proposed). Feature values `transcribe`, `cover_pick`.
4. No table for extracted text (object + `meta` keys `text_chars`, `text_pages`, `pages_checked`, `text_source`). No new columns on `project_documents`.
5. Optional (if QC9 = C): `company_settings.ai_transcribe_model`. Not recommended.
6. Config only: `sicala.documents.text_max_chars`, `turn_text_chars`, new `transcribe_batch_pages`, `transcribe_max_tokens`, `large_read_chars`, `large_read_pages`, `chat_file_days`.

PROD-DATA RISK note: lazily writing `meta` text facts on existing `company_files` rows at runtime (not a migration) — declare it; no backfill command unless asked.

### Clearance list (each a separate item)

1. **System package** `poppler-utils` (Debian trixie 25.03.0-5+deb13u4; pulls `libpoppler147`, `libcairo2`, `libfreetype6`, `liblcms2-2`) in `api/Dockerfile` — GPL-2.0-or-later/GPL-3, invoked as a process. Image size and CVE watch to note. *(If DC-1 = A.)*
2. **Composer** `smalot/pdfparser` ^2.13 — LGPL-3.0, limited maintenance. *(Only if DC-1 = B.)*
3. **npm** `pdfjs-dist` ≥ 4.2.67 — Apache-2.0; CSP `worker-src` may be needed. *(Only if DC-10 = B.)*
4. New config/env: none required beyond config keys; no new secret. The transcription model choice uses existing keys.
5. New queue job(s) on the existing queues (Horizon `default` or `images`), not a new service.
6. A new tenancy row (S7 extension: a partner's chat file copied into the owner's files) and, if any, an X5 row.
7. The migrations in "Tables" (structure only).
8. The live-ai run (core change) — Pedram's.
- Not recommended / not to clear: MuPDF (AGPL), Ghostscript (AGPL), pdfium prebuilt binaries (third-party download), Tesseract.

### PII notes

- Chat files: contents are like project documents (scripts, budgets, contracts name cast, crew, fees, emails) — register `company_files objects (sicala_attachment)` and `company_files.original_name` for the new collection in `docs/security/pii-map.md` (level 2, like `project_document`, rows 42–43); retention per QC2; included in the **person's** export (they uploaded it, it is in their conversation) — decide; `company_ai_attachments.uploaded_by` (id, set null on account deletion).
- Extracted/transcribed text objects (`<s3_key>/text`): same content as the document, same level; removed with the object by `files:prune`. Must never be logged; the transcription job logs ids and token counts only (C3).
- Tool runs: `company_ai_tool_runs.arguments/result` will now hold field values (loglines, comments, notes text), people ids/names for access changes, file names (pii-map row 58 wording to widen).
- Usage events `document_id`: an id only.
- Proposal cards show names/emails already visible to the person; activity rows keep tool names only (C3).
- Real client scripts used in the walk stay on Pedram's machine; never in fixtures, logs or review files (only counts/timings quoted).


---

# Cross-cutting

## X1. Tables each part adds, and changes to existing tables

**Additive only.** Every proposed table is new, company-owned (`BelongsToCompany`, UUIDv7,
composite keys `(company_id, id)`), and written by no migration.

| Part | New tables | Where listed |
|---|---|---|
| A | `buyers`, `pitches`, `project_share_links`, `showcases`, `showcase_projects` | Part A, "Proposed new tables and columns" |
| B | The budget plan, talent, pre-production lists, distribution recipients | Part B, "Proposed new tables and columns" |
| C | The chat-file link table | Part C, "Proposed tables and columns" |

**Changes to existing structure that need a ruling** (structure only, no row written):
- **New `project_documents` collections** for B's buckets. The collection is a check-constrained
  `varchar(16)`, and P2-03 already replaced one check this way. A `pinned_at` would mark "current".
- **A `collection` column on `project_links`** for B's viewing links.
- **A new file collection** for chat files (C).
- **The share-link table shape.** 03-DATA-MODEL designs a unique `project_id` alongside
  `revoked_at`; a partial unique index is proposed instead.
- **Tokens stored plain in the design**, where invitations store a hash.
- **`budget_items.source`** is polymorphic in the design.
- **A column named `group`**, which is a reserved word.
- **Money rows without a currency.**

The research behind these: Appendix X1, and DA-T3, DB-1…DB-4, DC-4.

## X2. Outbound email in any part

All mail today goes to account holders. Notifications queue `SendNotificationMail` on `default`, and
`OutboundMailGate` enforces `mail.outbound`, which is on only locally (Appendix X2).

| Part | Mail | Status |
|---|---|---|
| A | No mail in the sources (the share link is copied and sent by the person). Any "share by email" would be new | Off; a question if wanted |
| B | Notify cast and crew: today a `mailto:` draft. Server sending needs SES (deferred to the Staging phase), an unsubscribe route and `List-Unsubscribe`, a suppression list, bounce handling, a per-company send limit and consent | `mail.notify_cast_crew` registered, default **off**; recommended to stay a draft in phase 2 (QB, DB) |
| C | None | — |

## X3. Clearance list

Every new package, system library, queue, CI change, setter or service:

| # | Item | Part | Note |
|---|---|---|---|
| 1 | A public rate limiter (`RateLimiter::for(...)` per IP and per token) | A | The first unauthenticated read routes |
| 2 | `PublicRoutesTest` allowlist entries for the public share and showcase routes | A | Contract test |
| 3 | A tenancy row for public reads (X6, likely a new setter S8: no company header, no user) | A | tenancy.md first |
| 4 | Public pages outside `AppShell`, with `noindex` (meta and header) | A | No new dependency |
| 5 | A per-company send limiter, an unsubscribe route with its token, and `List-Unsubscribe` | B | Only if server sending is chosen |
| 6 | SES and a bounce webhook | B / Staging | Not in phase 2 (A14) |
| 7 | The `mail.notify_cast_crew` flag wired into `config/prodmee/flags.php` | B | Defaults off |
| 8 | **System package `poppler-utils`** (GPL, run as a separate process in the worker) for PDF text, page counts and cover rendering; or **Composer `smalot/pdfparser`** (LGPL-3.0, limited maintenance) | C | `api/Dockerfile:56` and the three CI PHP setups (DC-1) |
| 9 | **npm `pdfjs-dist`** ≥ 4.2.67 (Apache-2.0), only if covers are rendered in the browser; the CSP may need `worker-src` | C | Only if DC-10 = B |
| 10 | Transcription jobs on an existing queue; possibly a longer `ai` timeout (today 150 s, `retry_after` 180) | C | Batches of pages |
| 11 | A chat-file collection, with its upload limit (today 20 per person per hour) | C | |
| 12 | Scheduler entries: prune revoked or expired share links, and chat files never filed. Each has `--dry-run` and `--limit` | A, C | |
| 13 | `config/prodmee/sicala.php` limits: the higher text cap, the transcription output limit | C | Pedram's ruling of 2026-11-18 |
| 14 | A tenancy row for a partner's chat file copied into the owner's files (an S7 extension) | C | |
| 15 | The live-ai run (a change to Sícala's core) | C | Pedram's |

**Not recommended:** MuPDF and Ghostscript (AGPL), pdfium prebuilt binaries (a third-party
download), Tesseract.

## X4. Personal data added in each part

`docs/security/pii-map.md:71-73` already pre-registers `distribution_contacts.name, email`,
`buyers.contact` and `talent_shortlist.name, note`, as "Company decides" and "Company export".
There is no rule yet for **people outside the platform** (buyers' contacts, talent, recipients):
they never signed in and never agreed to anything. Export and erasure are not built (TD-042).

The rows each part adds are in its "Personal data" section.

**Proposed rule for outside people,** for the plan:
- they are company content;
- they are exported with the company and erased with it, or on the company's request;
- they are never shown on public pages;
- never logged with their contact details.

## X5. Order and dependencies, and a split per part

**Dependencies:**
- **B and C need nothing from A**, except two things:
  - Sícala tools for pitches, buyers and share links, which need A's tables;
  - a client-visible flag on B's buckets, if share pages are to show them.
- **C's tools for B's data need B.** P2-06 builds tools for the data that exists by then, or splits
  them into a later step.
- **Shared code:** A and B both touch `ProjectPage.vue`, `ProjectAccess` audiences and
  `ActivityEvent`.
- **C's core change** (the proposal hook) is independent of A and B. So is the PDF reader, after
  clearance.

**Parallel work:**
- A and B use different tables and can be built at the same time.
- They must not be merged at the same time: the page layout and the audience rules are shared. A
  is merged first.
- C's core and its reader can start alongside A.

**Proposed sub-steps, each green and walkable on its own:**

| Part | Sub-steps |
|---|---|
| **A (P2-04)** | S1 tenancy rows (X6, S8) and the tables · S2 buyers and pitches API (audiences, activity) · S3 the Sales pipeline and buyers in the web · S4 the share link (API, the public page, the token scheme, limiter, noindex) · S5 showcases · S6 e2e, review package |
| **B (P2-05)** | S1 tables and the new collections · S2 budget plan (categories, lines, currency, spent against budget) · S3 talent shortlist · S4 pre-production lists and buckets (costs feeding the plan) · S5 production documents with "current" · S6 distribution list and notify (a draft) · S7 post and delivery (links and small files) · S8 e2e, review package |
| **C (P2-06)** | S1 core: the pre-proposal policy hook and multi-field proposals (live-ai) · S2 project write tools (create, stage, fields, comment, checklist, people, links) with partner S7 · S3 the PDF text reader and scanned detection · S4 AI transcription of scanned PDFs, the higher cap and the cost note (TD-061) · S5 chat files and `place_file` · S6 the cover from a PDF page · S7 tools for P2-04 and P2-05 data · S8 e2e, live-ai run, review package |

## X6. Tests, and how long the gate board will take

**Today** (Appendix X5):
- API: 951 tests (about 55 s);
- web: 262 unit tests;
- e2e: 32 tests in 3.0 min on the production build, and 3.4 min on the dev server.

**Each part extends:**
- **A:** new e2e specs for the Sales pipeline and buyers, the share link (the public page in a
  signed-out context), and showcases. API tests for audiences, tokens, the limiter and the public
  allowlist.
- **B:** one e2e spec per depth section (or one spec walking the depth tabs), and API tests for
  each audience rule.
- **C:** API tests for every tool (policy, audience, S7, activity), the reader and transcription
  (fake provider, fixtures), the stream contract, plus the live-ai group.

**Estimate:** by the end of P2-06, e2e adds about 2–3.5 min a run, run twice by the board
(production build and dev server). The full board grows from about 12 min to about 17–20 min.

---

# Questions for Pedram

Only what a user would see, or what changes what the product does. Options, a recommendation and
one line of why.

### Part A — P2-04 (QA1–QA12)

**QA1. What does a client see on a shared project?**
- A) The creative one-pager: cover, title, format, genre, tagline (or logline), concept, why now,
  references, cast and talent, language, episodes, territory, packaging. **No** stage, origin
  ("CO-PRODUCTION") or partner names. The modal text is rewritten to say exactly this.
- B) As A, plus the stage and the "Owner × Partner" line, as the prototype shows today.
- C) Only what the modal promises: format, genre, stage, logline.
- Recommendation: **A**. It matches the old platform's public JSON (minus origin) and keeps internal
  facts off the page.

**QA2. Who sees buyers and pitches inside the company?**
- A) Owners and admins see every pitch. A member sees the pitches of the projects they are on, and
  the whole buyer list (the CRM). A buyer's "Pitches with…" list shows only the pitches they can
  see. Externals see nothing (no Sales).
- B) Owners and admins only, for both buyers and pitches.
- C) Every internal person sees every pitch, as P2-01 once did for projects.
- Recommendation: **A**. It is the prototype's rule with its two leaks fixed, and it matches P2-02's
  project visibility.

**QA3. Pitches and buyers on a co-produced project.**
- A) Each company keeps its own buyers and pitches. A partner never sees the owner's, and the owner
  never sees the partner's. The partner can pitch the shared project to its own buyers (a
  partner-owned pitch referencing the partnership).
- B) Only the owner pitches. Partners see nothing of sales.
- C) Partners with edit see and edit the owner's pitches (the prototype).
- Recommendation: **B** now, A later. The prototype's behaviour exposes the owner's CRM, and A needs
  a new partner-owned table and X5 row that can wait.

**QA4. Who can create, regenerate and revoke a share link, and manage showcases?**
- A) Owners, admins, and members on the project (members only for their own projects; a showcase
  only with projects they see). Never externals or partners.
- B) Owners and admins only.
- C) As A, and partners with edit too (the prototype).
- Recommendation: **A**. It is the parity rule in both sources, minus the partner exposure.

**QA5. Which documents go to a client?**
- A) Pitch deck and General files (the prototype's "Client-visible" pair). Scripts, bible and budget
  never go. On showcases, only when "share documents" is ticked.
- B) Pitch deck only.
- C) A per-document "client-visible" switch.
- Recommendation: **A**. It is what the prototype's badges say and its page does. The badges return
  on those two collections.

**QA6. Do project links go to clients?**
- A) No. Links stay internal.
- B) Yes, all links (the prototype).
- C) A per-link "show to clients" switch.
- Recommendation: **A**, or C if Pedram wants them. Links carry no badge and often point to internal
  Drive or Frame.io folders.

**QA7. Do links expire?**
- A) No expiry. Revoke, regenerate or delete only (both sources).
- B) An optional expiry date chosen when sharing.
- C) Always expire after N days.
- Recommendation: **A** for parity; B is cheap to add later as a column.

**QA8. Do we count views?**
- A) No (both sources).
- B) A view count and "last viewed" per link and showcase, with no personal data about the viewer.
- C) A view log with time and approximate location.
- Recommendation: **B**. It is useful for sales follow-up and holds no personal data. C collects
  third-party personal data.

**QA9. A showcase's single project page and the single-project link: can a single link turn
documents off?**
- A) The single-project link always shows the client documents (prototype). Only showcases have
  the switch.
- B) Both have a "share documents" switch.
- C) The single link shows no documents (the old platform).
- Recommendation: **B**. It costs one boolean and removes a surprise.

**QA10. What happens to links when a project is archived or the company is suspended?**
- A) The link and showcase card show "no longer available" while archived or suspended. Restoring
  brings them back.
- B) Archiving revokes the link for good.
- C) Links keep working.
- Recommendation: **A**. It follows P2-01 archive semantics and C8.

**QA11. Deleting a buyer that has pitches.**
- A) Refused while pitches exist ("Move or delete its N pitches first"); owners and admins may
  delete.
- B) The prototype: a warning, then the pitches are deleted too.
- C) Buyers are archived, never deleted.
- Recommendation: **A**. It avoids a member deleting pitches on projects they cannot see.

**QA12. Should the pitch card and modal change?**
- A) Parity: the same six statuses, last contact date, one "Next step / notes" text; dates in the
  person's locale.
- B) Parity plus a separate "next step due" date.
- C) Parity plus a deal value.
- Recommendation: **A**. Build for active; the prototype has neither.

---

### Part B — P2-05 (QB1–QB12)

**QB1. Who sees the talent shortlist?**
A) Everyone on the project, externals read-only (prototype 2516). B) The company and partners;
not externals. C) The company only.
Recommendation **B** — who is being chased or passed is deal-sensitive; partners co-package.

**QB2. Can a partner company with edit change the budget plan?**
A) Yes, like documents (S7). B) It sees the plan read-only; only the owner company edits.
C) It does not see the plan.
Recommendation **B** — money decisions stay with the owner; the partner already sees the tier.

**QB3. What does an external see of pre-production?**
A) Everything, costs included (prototype). B) Lists and documents, **no costs**; "Contracts &
insurance" hidden. C) Nothing of pre-production.
Recommendation **B** — costs are budget lines (3680) and contracts carry fees.

**QB4. Dailies: one CURRENT like shooting plans, or a dated list?**
A) As the prototype: newest is CURRENT, older SUPERSEDED. B) Dailies are a dated list (one per
shoot day, optional "day" label/date), no CURRENT; only shooting plans have CURRENT/SUPERSEDED.
C) Both lists dated, no CURRENT anywhere.
Recommendation **B** — a day's report is not superseded by the next day's; the plan is.

**QB5. Can production documents be removed?**
A) Yes, by editors, like other documents (prototype UI). B) Never removed, only superseded (the
prototype's own hint "nothing is deleted"). C) Removed only by owners and admins.
Recommendation **C** — keeps the history promise while allowing a wrong upload to go.

**QB6. "Notify cast and crew" in this chunk.**
A) As the prototype: opens your own mail program with the group in BCC; Prodmee sends nothing.
B) Prodmee sends the email itself (needs SES, unsubscribe, bounce handling; not possible before the
Staging phase). C) A now, B later behind the flag already planned.
Recommendation **C** — parity now; server email needs infrastructure phase 2 does not have.

**QB7. Post-production and delivery in this chunk.**
A) Viewing links (Frame.io, Vimeo, Drive) plus documents up to 50 MB (QC reports, delivery
schedules). B) Also upload and play video files (screeners) up to a few GB. C) Full masters
(hundreds of GB).
Recommendation **A** — B and C need multipart uploads, a quota (TD-059) and streaming, which belong
with real storage (Staging phase).

**QB8. Who sees delivered films and masters?**
A) Everyone on the project, externals included. B) The company and partners only. C) The company,
partners, and externals only when a document is marked "share with externals".
Recommendation **B** — a finished film reaching an external is a leak risk; links can be shared
outside the app anyway.

**QB9. Where do these sections go on the project page?**
A) Each as its own section after the checklist, in the prototype's order (budget, shortlist,
pre-production, production, post, delivery). B) One "Production" area with tabs for all six.
C) A separate project tab or page "Production".
Recommendation **A** — matches the prototype and the as-built page; each hides when empty for
viewers.

**QB10. Budget currency.**
A) Per plan, defaulting to the company currency, any of the company's nine currencies; changing it
does not convert. B) Fixed to the company currency. C) Only USD, MXN, EUR (prototype).
Recommendation **A** — co-productions often budget in another currency (data model QB5 default).

**QB11. Standard departments.**
A) A button "Load standard departments" (prototype). B) Every new plan starts with the 11
(data model). C) Both: start empty, offer the button, and offer it again after removals.
Recommendation **A** (C is A) — no rows nobody asked for; matches the prototype.

**QB12. Talent status change.**
A) Tap to cycle through the five statuses (prototype). B) A menu to pick the status directly.
C) Both: tap advances, a long-press/menu picks.
Recommendation **B** — cycling past "Passed" back to "Potential" by accident is easy, and a menu is
accessible on a phone.

(Further candidates if room: free-text note on shortlist candidates — recommend yes, one line;
"Import cast & crew" into the distribution list — recommend yes; linked budget lines by fixed
category keys rather than names — technical, DB-2.)

---

### Part C — P2-06 (QC1–QC12)

**QC1. Where can files be dropped into the chat?**
A) Company Slate only (the place Sícala can file them into a project). B) Also in personal conversations, read only. — **Rec: A**: a personal chat has no project to file into; keeps one path.

**QC2. How long is a chat file kept if it is never filed into a project?**
A) As long as the conversation (deleted with it). B) 30 days after upload, then removed, with a notice in the chat. C) 7 days. — **Rec: B**: storage stays bounded (TD-059 has no quota) and people get a month to file it.

**QC3. Sícala changing several things at once (e.g. "fill the one-pager from this script").**
A) One card listing all field changes for one project (one confirm). B) One card per change, in a row. C) As the prototype: applied straight away. — **Rec: A**: one look, one confirm, same safety; C breaks the confirm rule.

**QC4. Adding a person to many projects at once ("add Ana to A, B and C").**
A) One card listing the projects. B) One card per project. — **Rec: A**, for the same reason.

**QC5. Which removals may Sícala propose?**
A) Remove a person from a project only; never archive projects, delete comments, links or documents. B) Also remove links/documents. C) None. — **Rec: A**: matches the prototype's "never delete" rules while keeping the access change people ask for.

**QC6. Cover from a PDF page.**
A) Sícala proposes a page (or picks the "best-looking" one, small AI cost), you confirm, the page becomes the cover. B) You choose the page yourself from thumbnails on the project page; no AI pick. C) Both. — **Rec: C** if the renderer is cleared (it gives thumbnails for free); otherwise B.

**QC7. Re-cropping the cover (vertical/square/wide, top/centre/bottom).**
A) Later (P2-05 or with the media work). B) Now: a focus point (top/centre/bottom) stored with the cover. — **Rec: A**: the card and hero crops are fixed today and work.

**QC8. Team actions from the prototype (deactivate/reactivate a person, change a role).**
A) Stay on the Team page. B) Sícala proposes deactivate/reactivate only. — **Rec: A**: role and access changes by chat are the easiest target for injected text, and the Team page is one click.

**QC9. A scanned script (no text inside).**
A) Sícala offers to transcribe it, shows the cost first (≈$2 for 120 pages), keeps the text, and marks it "transcribed by AI". B) Same, but on the cheaper model (≈$0.10 for 120 pages; quality to check on your scans). C) Owners choose A or B in Sícala settings. — **Rec: B, verified on your real scans during the walk, falling back to A** — 20× cheaper; transcription is a simple task.

**QC10. When to show the cost note.**
A) Only for large reads (over ~30 pages or ~50,000 characters, or any transcription). B) On every attached document. — **Rec: A**: small documents cost cents; a note on each one is noise.

**QC11. Testing with real client scripts.**
A) You walk with real scripts on your dev server; the repository only has made-up test scripts. B) Real scripts in the repository's tests. — **Rec: A**: client scripts must never be in the code or CI.

**QC12. "Open the page" from Sícala (TD-047).**
A) Sícala shows a link button ("Open the Budget section of Costa Norte") you press. B) Sícala navigates for you. — **Rec: A**: you stay in control and the chat is not interrupted.

---

---

# Decisions for Claude

Technical choices: tables, token schemes, queues, limits, libraries. Pedram does not rule on these.

### Part A — P2-04 (DA-…)

**DA-T1. Token scheme.**
- A) 32 random bytes as base64url (43 characters). Store the SHA-256 for lookup and a `Crypt`
  copy for display.
- B) SHA-256 only; show the link once at creation.
- C) Plain, unique (the data model).
- Recommendation: **A**. It keeps the prototype's copy-any-time UX, and lookup does not depend on
  `APP_KEY`. The importer hashes and encrypts the legacy tokens, and the validator also accepts
  `^shr_[A-Za-z0-9]{24}$` and `^sc_[A-Za-z0-9]{24}$`.

**DA-T2. Prefixes.**
- A) Keep `shr_` and `sc_` on new tokens (one look tells which kind).
- B) No prefix.
- Recommendation: **A**, cosmetic and helpful in support.

**DA-T3. The share-link table shape.**
- A) `project_share_links`: one row per token. Regenerate sets `revoked_at` on the old row and
  inserts a new one. A partial unique index gives at most one live link per project.
- B) One row per project, with the token overwritten.
- Recommendation: **A**. It keeps an audit trail and creation dates, and the data model already has
  `revoked_at`.

**DA-T4. Cross-tenant read.**
- A) Split X6 into X6a (the link or showcase row by token hash, any company) and X6b (the project,
  documents, cover and company branding of that one company), with a setter S8 that runs the read
  inside the owner company, read-only.
- B) One table at platform scope (P) mapping token hash to company and target, then everything
  inside the company.
- Recommendation: **A**, mirroring X11/S4 and X5a/X5b.

**DA-T5. Public API shape.**
- `GET /api/v1/public/share/{token}`, `GET /api/v1/public/showcase/{token}`,
  `GET /api/v1/public/showcase/{token}/projects/{projectId}` (04-API-DESIGN:94), and
  `POST …/documents/{documentId}/url` (60 s).
- No `auth:sanctum` and no `company` middleware; the `X-Company` and `Authorization` headers are
  ignored.
- Add the routes to `PublicRoutesTest::PUBLIC_ROUTES`.

**DA-T6. Web routes.**
- `/share/:token` and `/s/:token/:projectId?` (the old paths), `meta.public`, outside `AppShell`,
  never loading the company store. Preview opens the real public URL in a new tab.
- Legacy integer `projectId` is reserved for phase 8 (M5).

**DA-T7. Rate limits.**
- A) A `public-share` limiter: 60 requests per minute per IP, plus 20 misses per 10 minutes per IP
  (keyed on the token hash, never the token).
- B) No limit until Staging.
- Recommendation: **A**. It is cheap, and 256-bit tokens make guessing moot, but scraping and abuse
  still matter. Trusted proxies stay a Staging item.

**DA-T8. Headers and indexing.**
- Public JSON: `Cache-Control: no-store` and `X-Robots-Tag: noindex, nofollow`.
- The web: robots `noindex` meta app-wide plus `robots.txt` disallow-all; `no-referrer` is already
  set.

**DA-T9. Partner uploads on public pages.**
- A) Exclude documents with `added_as_company_id` set from client pages.
- B) Include them (they are on the owner's project).
- Recommendation: **A** until Pedram says otherwise. A partner did not consent to its uploads going
  public.

**DA-T10. Field allowlist.**
- A dedicated `PublicProjectResource`, an explicit allowlist, not `audience()`.
- If `client` is ever added to `ProjectAccess`, rewrite `seesDocuments` as an allowlist first
  (break-revert: give `client` the budget collection, and expect the test to fail).

**DA-T11. Pitch integrity.**
- Composite FKs `(company_id, project_id) → projects` and `(company_id, buyer_id) → buyers`,
  restrict on delete.
- Status as a check constraint on the six English ids.
- No uniqueness on (`project_id`, `buyer_id`) (both sources allow duplicates). Optionally
  `status_changed_at` for ordering in a column.
- Order cards by `last_contact_on` descending, then `updated_at`.

**DA-T12. Buyer uniqueness.**
- A) A unique index on (`company_id`, `lower(platform)`) ignoring case, matching Sícala's duplicate
  check (vJul23 3055).
- B) None (UI parity).
- Recommendation: **A**, with a 409 that the "+ Add new buyer…" flow handles by picking the existing
  buyer. The importer reports duplicates.

**DA-T13. Activity events.**
- `buyer.created|updated|deleted`, `pitch.created|updated|status_changed|deleted`,
  `project.share_link_created|regenerated|revoked`, `showcase.created|updated|regenerated|deleted`.
- Never the token. Views are not activity rows (counter only, per QA8).

**DA-T14. Showcase membership rules.**
- A showcase holds only the company's own live projects.
- A member can create a showcase from the projects they see, and can edit only a showcase whose
  projects they all see; otherwise edit is refused, not silently dropped.
- Owners and admins see every showcase; members see the showcases they could edit, or every
  showcase with the titles they cannot see hidden (pick one in the plan).

**DA-T15. TD-062.**
- P2-04 adds no in-app link that leaves the app (no emails or notifications about shares), so
  re-point TD-062's trigger to the first chunk that mails a project link.
- Or resolve it now with `?company=<id>` on `/projects/:id` links.
- Recommendation: re-point, unless QA8 = B adds notifications.

**DA-T16. Sícala.** No share, showcase, buyer or pitch tools in P2-04 (P2-06 per `docs/PHASES.md:83-90`).
- Decide whether `get_project` or Sícala's context mentions an active share link: recommend not
  yet.

---

### Part B — P2-05 (DB-…)

**DB-1. Budget plan storage.**
A) As designed: `budget_plans` (1 per project), `budget_categories`, `budget_items`.
B) Drop `budget_plans`; currency on `projects` (`budget_currency`) and categories hang off the
project. C) A jsonb document. Recommendation **A** without `source_type/source_id` (see DB-2); plan
row created lazily on first write (no row for empty projects, no migration writes).

**DB-2. Linked lines (pre-production costs → categories).**
A) Computed at read time by category name (prototype). B) Each category has an optional
`linked_list` (`cast`, `crew`, `locations`, `equipment`; unique per plan); standard departments
set it for the four; the read sums `prepro_items.cost_minor` where list = linked_list. C) Copy each
cost into `budget_items` with `source_type/source_id`, kept in sync. Recommendation **B** — no
renaming bug, no double count (unique), one source of truth.

**DB-3. Money columns and currency exponent.**
A) `*_minor bigint` with per-currency exponent (CLP 0, others 2) from a `Currency::exponent()`
method; UI accepts decimals. B) Whole units only (`*_whole bigint`), like the prototype. C) Store
minor with exponent 2 for every currency. Recommendation **A** (the money rule); check
`amount_minor >= 0`; totals computed in SQL (`sum`), never in the browser alone.

**DB-4. Production documents and "current".**
A) New collections on `project_documents` + nullable `pinned_at`, newest-or-pinned rule, partial
unique index (B4 option A). B) `is_current not null default false`. C) Version chains.
Recommendation **A**; plus `per_collection` per collection in `slate.php` (e.g. dailies 200);
order by `created_at desc` for these.

**DB-5. Notify.**
A) Client-side `mailto:` built from a server endpoint that returns the group's addresses (only for
those allowed to notify), with a cap on addresses (fallback: "copy addresses"). B) Server send behind
`mail.notify_cast_crew` + `mail.outbound`, outsiders' suppression list, `List-Unsubscribe`,
`project_notifications_sent`, queue, `202` job. C) Both, B flag off.
Recommendation **A** in P2-05, B as a tech-debt row for the Staging phase. Do not create
`project_notifications_sent` until B (design for final, build for active). The mailto body must
not claim an attachment.

**DB-6. Post and delivery.**
A) Collections `post`, `delivery` on `project_documents` (existing types and 50 MB), and a
nullable `collection` on `project_links` (null = the general links; check values `post`,
`delivery`). B) A new `project_media_links` table. C) Video upload now (multipart, `media-src`,
longer URLs, quota). Recommendation **A**; adding a nullable column to `project_links` writes no
row. C → tech debt (TD-059 trigger extended).

**DB-7. Distribution list across companies.**
A) Owner company only (internal audience); partners never see it. B) partner_edit sees and edits.
C) partner_read sees names without emails. Recommendation **A** — third-party emails disclosed to
another controller need a basis; simplest safe rule; revisit with tenancy.md.

**DB-8. Email uniqueness and validation.**
A) `email` nullable (prototype allows a name without email; import adds names only, 3856),
validated `email:rfc`, partial unique (`project_id`, lower(email)) where email is not null.
B) Email required, unique (design). Recommendation **A** — the import from cast/crew lists has no
emails.

**DB-9. Pre-production document types.**
A) The budget set (PDF, images, XLSX, CSV) for all four buckets; DOCX added for breakdown and
contracts. B) Exactly the prototype (adds `.xls`). Recommendation **A** — `.xls` was refused in
P2-03 (P3 = A).

**DB-10. Audience helpers.**
One `ProjectAccess::seesMoney()` (= `seesBudget`), `seesShortlist()`, `seesDistribution()`,
`seesDocuments()` extended for the new collections (contracts for external per QB3, post/delivery
per QB8). Every list endpoint, count and Sícala read uses them; hidden → 404 for single items, absent
from lists, no counts.

**DB-11. Hubs as page sections, API shape.**
A) One `GET /projects/{id}/depth` returning all six (fewer calls; one audience pass). B) One
endpoint per feature (`/budget`, `/shortlist`, `/prepro-items`, `/distribution`), documents through
the existing documents endpoints with the new collections. Recommendation **B** — matches the
existing per-resource routes and the generated client; each gate testable alone.

**DB-12. Activity events.**
New `ActivityEvent` cases (budget category/item added/changed/removed; talent added/status/removed;
prepro item; distribution contact added/removed; notify opened; document pinned). Record ids and
counts, never names or emails (as `project.document.added` with `collection` only).

**DB-13. Archive.**
All writes refused on an archived project (409, as `ManageDocuments::live`, `ManageDocuments.php:110`).

**DB-14. Sícala boundary.**
No Sícala tools in P2-05 (P2-06). The `source` column on the shortlist and the "AI" badge are built
now; the badge has no writer until P2-06. Auto-fill (P2-03) must not start writing depth rows.

---

### Part C — P2-06 (DC-…)

**DC-1. PDF reader.** A) poppler-utils (pdftotext/pdfinfo/pdftoppm, GPL, process call, worker only). B) smalot/pdfparser (LGPL, in-process) + pdf.js in the browser for covers. C) MuPDF (AGPL). — **Rec: A**: one system package, best text and page counts, renders covers; process isolation with a timeout and memory limit.

**DC-2. Project-level policy before the card.** A) Add an optional `authorize(arguments, context)` (or `prepare`) to `Tool`, called in `TurnRunner::handleToolUse` and again at confirm. B) Check inside `summary()` and throw. C) Only in `run()` (fails after confirm). — **Rec: A**: no card for a change the person cannot make; a core change (live-ai).

**DC-3. Multi-change proposals** (if QC3 = A): A) the tool's own arguments carry several fields (like `update_my_profile`) — no core change. B) A generic batch proposal in `ToolRuns`. — **Rec: A**.

**DC-4. Filing a chat file.** A) Server-side copy into a new `project_document` file row (+ `project_documents`), ready at once with copied facts (checksum verified). B) Re-process the copy in the worker. C) Re-collection the same row. — **Rec: A** (B if the facts cannot be trusted across companies); C fails for partners.

**DC-5. Where extracted text lives.** A) Object `<s3_key>/text` + facts in `company_files.meta`. B) A `company_file_texts` table. — **Rec: A**: no new table, pruned with the file (`objectKeys`), text never in Postgres.

**DC-6. Transcription run.** A) Queued job per document, batches of ~12–15 pages with `max_tokens` ~16,000, estimate checked against the remaining cap before start, progress shown, resumable per batch. B) Inline in a turn. — **Rec: A**: a turn has 6 rounds and 4,096 tokens per call.

**DC-7. Per-document cost.** A) Nullable `document_id` on `company_usage_events` for one-shot features (transcribe, autofill, cover_pick); turn costs not split. B) Split turn costs by token share. — **Rec: A**: exact where it is exact.

**DC-8. Text caps.** A) `text_max_chars` 400,000, `turn_text_chars` 500,000, sized against the smallest context window among offered models (verify Haiku 5.5). B) Per-model budgets. — **Rec: A** if Haiku's window allows it, else B.

**DC-9. `open_page`.** A) A read tool whose result names a route from a fixed allow-list (project page + section, board, team, settings); the web renders a link from the run's result (new field on `tool.status`, contract change). B) No tool; Sícala writes the path as text. — **Rec: A** (closes TD-047), with only internal route names (never URLs from data).

**DC-10. Cover from a PDF page.** A) Server: `pdftoppm` page → image pipeline (same checks as an upload). B) Browser: pdf.js render → existing cover upload. — **Rec: A** if DC-1 = A (server checks hold, no client-trusted pixels needed), else B with pdf.js ≥ 4.2.67.

**DC-11. Mixed PDFs** (some pages scanned). A) Text pages as text, scanned pages listed as "not read" with an offer to transcribe. B) Whole document via the picture route. — **Rec: A**.

**DC-12. Tool naming and scope.** One `update_project` (fields), `move_project_stage`, `set_checklist_item`, `add_project_comment`, `add_project_link`, `add_project_people` (internal/external), `remove_project_person`, `create_project`, `place_file`, `set_project_cover`, `open_page`. Each in `app/Domain/Slate/Sicala/Tools` except `open_page` (Sicala or Platform). `ToolsTest.php:50` count updated.

---

---

# Appendix — repository facts (cross-cutting research)

#### X1. Tables, conventions, and what the data model already designs

##### X1.1 Migrations as built (49 files, `api/database/migrations/`)

| Migration | Creates / alters |
|---|---|
| 2026_11_12_000001_create_users_table | `users` (4 check constraints) |
| 2026_11_12_000002_create_login_codes_table | `login_codes` |
| 2026_11_12_000003_create_personal_access_tokens_table | `personal_access_tokens` (Sanctum) |
| 2026_11_12_100001_create_companies_table | `companies` (1 check) |
| 2026_11_12_100002_create_company_user_table | `company_user` (2 checks) |
| 2026_11_12_100003_create_company_settings_table | `company_settings` (2 checks) |
| 2026_11_12_100004_create_invitations_table | `invitations` (2 checks) |
| 2026_11_13_000001_create_user_files_table | `user_files` (soft deletes, 2 checks) |
| 2026_11_13_000002_create_company_files_table | `company_files` (soft deletes; status and collection checks, lines 40–41) |
| 2026_11_13_000003..000006 | `profiles`, `profile_roles`, `profile_locations`, `profile_credits` |
| 2026_11_13_000007_add_logo_file_id_to_companies_table | alters `companies` (+ `logo_file_id`) |
| 2026_11_13_100001..100003 | `company_activity`, `account_activity`, `platform_activity` |
| 2026_11_13_100004_create_activity_append_only_triggers | triggers refusing UPDATE/DELETE/TRUNCATE |
| 2026_11_13_110257_create_features_table | `features` (Pennant) |
| 2026_11_13_120001 / 120002 | `notifications`, `notification_preferences` |
| 2026_11_13_130001_create_failed_jobs_table | `failed_jobs` |
| 2026_11_14_100001_add_ai_columns_to_company_settings_table | alters `company_settings` (+ `ai_model`, `ai_monthly_cap_micros`) |
| 2026_11_14_100002..100005 | `ai_model_prices`, `company_api_keys`, `company_usage_events`, `user_usage_events` |
| 2026_11_14_200001..200006 | `company_/user_ai_conversations` (soft deletes), `company_/user_ai_messages`, `company_/user_ai_tool_runs` |
| 2026_11_15_000001 / 000002 | `user_second_factors`, `user_recovery_codes` |
| 2026_11_15_000003_add_device_and_second_factor_to_personal_access_tokens | alters PAT (+ `device_label`, `country_code`, `second_factor_at`) |
| 2026_11_15_100001 / 100002 | `company_project_formats`, `company_project_genres` |
| 2026_11_15_100003_create_projects_table | `projects` (soft deletes, 8 checks) |
| 2026_11_15_100004..100006 | `project_checklist_items`, `project_comments` (soft), `project_links` (soft; url check line 32) |
| 2026_11_15_200001_create_project_members_table | `project_members` |
| 2026_11_15_300001..300003 | `company_partner_codes`, `project_companies` (4 checks), `partner_project_members` |
| 2026_11_16_100001_add_documents_to_company_files_table | alters `company_files`: collection check widened to `company_logo, project_cover, project_document` (line 22), widens types to 100 (25–26), `original_name` (27), unique (`company_id`, `id`) (29) |
| 2026_11_16_100002_create_project_documents_table | `project_documents` |
| 2026_11_16_100003_add_cover_file_id_to_projects_table | alters `projects` (+ `cover_file_id`) |

##### X1.2 Conventions for new tables

- `docs/03-DATA-MODEL.md` §1, lines 13–26: UUIDv7 `id` on every table (15); `company_id uuid not
  null` on company-owned tables, first column of composite indexes (16); scope letters C/P/U (17);
  timestamps (18); soft delete on user-facing content (19); money `amount_minor bigint` + `currency
  char(3)` (20); enums as `varchar` + check constraint (21); `jsonb` only for AI outputs, varying
  form answers, user-defined columns (22); `position integer` (23); `created_by … on delete set null`
  (24); personal data registered in pii-map (25).
- The C-or-P rule: `03-DATA-MODEL.md` lines 102–113, also `docs/security/tenancy.md` contract 8
  (lines 35–39). A reference to a company that does not own the row is named for its role
  (`as_company_id`, `about_company_id`) and never scopes.
- Child rows refer to their project by (`company_id`, `project_id`) → `projects(company_id, id)`:
  `03-DATA-MODEL.md` line 216; tenancy.md lines 64–67 (enforced by `SchemaTest`), line 77–81
  (`DocumentsSchemaTest`).
- `docs/02-CONVENTIONS.md`: domain folder layout (lines 14–25); table/column naming, `_at`/`_on`,
  `*_minor` (27–28); PHP backed enums in `app/Domain/<Domain>/Enums` (29); actions are the only
  place that change state, shared by controllers and Sícala tools (30–31); events after commit (32);
  config constants in `config/prodmee/*.php` exposed by a meta endpoint (33–34).
- STANDARDS §2.2 migrations structure only (docs/STANDARDS.md:34–35); §2.4 additive first, new
  columns nullable or defaulted (39–40); §2.5 soft delete (41–42); §2.9 new tables get grants (49–50).
- Tenancy arch tests (`docs/05-SECURITY.md:70–72`): every `company_id` NOT NULL and leading an index;
  the trait if and only if the column.

**Example migration** `api/database/migrations/2026_11_16_100002_create_project_documents_table.php`:
- line 19 `uuid('id')->primary()`; line 20 `foreignUuid('company_id')->constrained('companies')`;
- lines 26–28 `added_by`, `deleted_by` → users `nullOnDelete`; `added_as_company_id` → companies
  (role name, never scopes);
- line 30 `softDeletes()`; line 32 index (`company_id`, `project_id`, `collection`, `position`);
- lines 33–36 composite FKs (`company_id`, `project_id`) → `projects(company_id, id)` and
  (`company_id`, `file_id`) → `company_files(company_id, id)`, both `restrictOnDelete`;
- line 39 collection check `('pitch_deck','scripts','bible','budget','general')`; line 40
  `added_as_company_id IS NULL OR <> company_id`. Comment line 12: "Removal is soft (D14). No versions (D4)."

##### X1.3 What `docs/03-DATA-MODEL.md` already designs

§6 Slate (P2-04 tables), lines 183–187:

| Line | Table | Scope | Columns | Notes |
|---|---|---|---|---|
| 183 | `buyers` | C | company_id, platform, contact?, contact_role?, territory?, notes? | |
| 184 | `pitches` | C | company_id, project_id, buyer_id, status (`preparing`, `sent`, `in_review`, `negotiation`, `closed`, `passed`), last_contact_on?, next_step? | |
| 185 | `project_share_links` | C | company_id, project_id (unique), token (unique), created_by, revoked_at? | Single-project read-only share |
| 186 | `showcases` | C | company_id, token (unique), title, note?, share_docs boolean, created_by | |
| 187 | `showcase_projects` | C | company_id, showcase_id, project_id, position, unique(showcase_id, project_id) | |

- Line 189–190: "Files on projects use `files` with collections `cover`, `script`, `bible`,
  `budget_doc`, `deck`, `media`, `general`" — superseded by P2-03 (lines 249–264: `project_documents`
  with five collections; "The unified `files` design … is superseded", line 264).
- Line 269–270: "Not built from §6: `buyers`, `pitches`, `project_share_links`, `showcases`,
  `showcase_projects` (P2-04)."
- Line 181: `project_comments` "Internal only, never in shares".
- Legacy mapping lines 394, 400, 401: `share_token` kept as-is "so links keep working"; buyers and
  pitches mapped (status ids `preparando` → `preparing`); showcases "Tokens kept". Also
  `docs/MIGRATION-PLAN.md:19–20`: tokens imported unchanged, old URL paths `/share/<token>` and
  `/s/<token>/<projectId>` served by the new web app; `:109` every token must resolve after import;
  `docs/00-MASTER-ARCHITECTURE.md:370`.
- Public API shape: `docs/04-API-DESIGN.md:92–95` "No auth, read-only, sanitized:
  `/api/v1/public/share/{token}`, `/api/v1/public/showcase/{token}`,
  `/api/v1/public/showcase/{token}/projects/{id}`".

§7 Project depth (P2-05), lines 274–285:

| Line | Table | Scope | Columns | Notes |
|---|---|---|---|---|
| 276 | `budget_plans` | C | company_id, project_id (unique), currency | |
| 277 | `budget_categories` | C | company_id, budget_plan_id, name, budget_minor, position | The 11 default categories seed a new plan |
| 278 | `budget_items` | C | company_id, category_id, label, amount_minor, source_type?, source_id?, spent_on? | `source` links an item to a prepro cost, an engagement fee ("linked entries") |
| 279 | `talent_shortlist` | C | company_id, project_id, category (`director`, `cast`, `producer`), name, profile_id? → profiles, note?, status (`potential`, `contacted`, `interested`, `attached`, `passed`), source (`manual`, `sicala`), position | |
| 280 | `prepro_items` | C | company_id, project_id, list (`cast`, `crew`, `locations`, `equipment`), name, detail?, cost_minor?, position | Document buckets use `files` (`breakdown`, `schedule`, `dood`, `contracts`) |
| 281 | `distribution_contacts` | C | company_id, project_id, name, email, group (`cast`, `crew`, `other`), role?, unique(project_id, email) | Recipients for "notify cast and crew" |
| 282 | `project_notifications_sent` | C | company_id, project_id, group, subject, file_id?, sent_by, recipient_count, sent_at | Record of every bulk email |

- Line 284: "Production docs (`dailies`, `shooting_plan`) use `files` with `is_current` to pin the
  current version." Line 285: "Post and delivery use `files` and `project_links` with collections
  `post` and `delivery`."
- Versions: §4 line 94 designs `files.is_current boolean, version integer`; line 120–122 says these
  were not built and "arrive with the first document collection (phase 2)"; P2-03 then built no
  versions (line 261 "No versions (P2-05)"; migration comment line 12 "No versions (D4)").
- Q5 (line 414): currency per budget plan, defaulting to the company currency.
- Feature flag already registered (not built): `mail.notify_cast_crew`, default Off, "Opens a mail
  draft instead", phase 2 (`docs/feature-flags.md:25`).
- pii-map already has planned rows: `distribution_contacts.name, email` (pii-map.md:71),
  `buyers.contact` (72), `talent_shortlist.name, note` (73).

##### X1.4 Is anything in the design not additive / needs a ruling

All new tables are additive. The points that change existing structure or conflict with as-built:
1. **Document buckets / production docs / post & delivery as `files` collections** (lines 280, 284,
   285) do not fit the as-built model: collections live in `project_documents.collection` with a
   check constraint (migration line 39) and `company_files.collection` check (2026_11_16_100001
   line 22). New collections mean drop-and-recreate of the check (a structural superset; no row
   written, but a check-constraint change on an existing table) plus `config/prodmee/slate.php:48`
   type allowlists.
2. **`project_links` has no `collection` column** (2026_11_15_100006 lines 20–21) — "project_links
   with collections post and delivery" needs a new nullable/defaulted column (additive) or a
   separate table.
3. **Versions / `is_current`**: neither `company_files` nor `project_documents` has them, and
   `project_documents.file_id` is unique (migration line 22). Current-version needs new columns or a
   version table; existing rows would have to read as "current" by default (a default, not a
   backfill, to stay within §2.2).
4. **`project_share_links.project_id (unique)` with `revoked_at?`**: one row per project ever; a
   re-share after revoke must update the row (new token) rather than insert. Ruling needed.
5. **`token (unique)` stored plain** (lines 185–186) vs the invitation pattern of storing only a
   SHA-256 (`docs/05-SECURITY.md:92–93`). Legacy tokens must keep working (MIGRATION-PLAN:19), which
   hashing still allows (hash the imported token). Ruling needed.
6. **`budget_items.source_type/source_id`** is polymorphic: no composite FK possible, so the
   database cannot refuse a cross-company source (tenancy.md 64–67 rule). Also no `project_id`, so
   tenancy chain is item → category → plan → project.
7. **`talent_shortlist.profile_id → profiles`** (a U table): a C row pointing at a person's profile;
   reading it follows profile visibility (`05-SECURITY.md:140–142`).
8. **`distribution_contacts.group` and `project_notifications_sent.group`**: `group` is an SQL
   reserved word (quote or rename, e.g. `audience`). Unique (project_id, email) should lead with
   `company_id` (arch test: company_id leads an index).
9. **Money**: `budget_minor`/`amount_minor` rows without a `currency` column (currency on the plan,
   Q5) deviates from §1 line 20 ("amount_minor + currency"). Ruling or note.
10. `pitches.project_id/buyer_id` and `showcase_projects` need composite FKs (`company_id`, …) and
    unique (`company_id`, `id`) on `buyers`/`showcases` for them.

---

#### X2. Outbound email today

##### How mail is sent
- **Notifications service** `api/app/Domain/Platform/Services/Notifications.php`: `notify()` (line 20)
  validates `data` against the type's allowed codes (22–27), then `DB::afterCommit` (29): never
  notifies the actor (30), reads the recipient's preferences (33), writes the in-app row if
  `in_app` (36–44), dispatches `SendNotificationMail` if `email` (45–46). Preferences: stored rows
  merged with type defaults (52–64).
- **Job** `api/app/Domain/Platform/Jobs/SendNotificationMail.php`: queue `default` (35), `tries = 3`
  (24); resolves names at send time (40–46), skips disabled accounts (42), `Mail::to(...)->locale(...)`
  `->send(new NotificationMail(...))` (48–49); sets `emailed_at` only when actually sent (51–52).
  Runs in no company (setter S2).
- **Mailables**: `Identity/Mail/LoginCodeMail.php:14`, `Tenancy/Mail/InvitationMail.php:13`,
  `Platform/Mail/NotificationMail.php:10`. Jobs: `SendLoginCode` on queue `critical`
  (`Identity/Jobs/SendLoginCode.php:25`), `SendInvitation` on `default` (`Tenancy/Jobs/SendInvitation.php:30`,
  send at 63).
- **Recipients are always platform users** (`recipientId` → `Accounts::summaries`), except invitations
  (an email address of an invited person, which has an account row created as `invited`,
  `05-SECURITY.md:97–98`).
- Notification types and defaults: `api/config/prodmee/notifications.php:8–26` (17 types; email
  off for `invitation_accepted`, `member_left`, `coproduction_declined/archived/restored`);
  retention 90/365 days (28–31).
- Mailer: `api/config/mail.php` default `env('MAIL_MAILER','log')` (line 17); `ses` transport present
  in Laravel's stock config (line 52) but unused; tests force `MAIL_MAILER=array`
  (`api/phpunit.xml:63`). Local: Mailpit (docker-compose; `http://localhost:8030`).

##### The `mail.outbound` flag
- Register `docs/feature-flags.md:20`: gates all outbound email except login codes; default on only
  when `APP_ENV=local`, off elsewhere, stored on first read; off-state renders and logs
  `mail.suppressed` with recipient HMAC; fails safe if unreadable.
- Config `api/config/prodmee/flags.php:13` `'mail.outbound' => ['scope' => 'global', 'default_on_in' => ['local']]`;
  exemptions `mail_exempt` (22–24): only `LoginCodeMail`.
- Gate `api/app/Support/Mail/OutboundMailGate.php`: listener on `MessageSending` (24), strips the
  `X-Prodmee-Mail` header (27), passes if exempt or flag on (29), else logs `mail.suppressed` with
  `Hmac::email` of recipients (34–37) and returns false (39). Exemption needs class + header (42–53).
  Described in `docs/05-SECURITY.md:181–189`.
- Register is enforced by `api/tests/Feature/Platform/FeatureFlagsTest.php` (feature-flags.md:8–10).
- STANDARDS §2.7 (docs/STANDARDS.md:45–46): outbound email ships dark; turning on is a logged act.
- Planned flag `mail.notify_cast_crew` (feature-flags.md:25): Off, "Opens a mail draft instead".

##### Per-person notification settings
- `notification_preferences` (U) `user_id, type, in_app, email`, unique (user_id, type), no row =
  default (`03-DATA-MODEL.md:145–146`). Saved by `Notifications::savePreferences` (66–74). Only for
  account holders.

##### Where emails are checked in tests
- `Mail::fake()` + render checks: `api/tests/Feature/Platform/NotificationsTest.php` (44, 59, 87, 130;
  rendered Spanish text at 136), `api/tests/Feature/Tenancy/InvitationMailTest.php` (render at 31,
  fake at 53), `SendLoginCodeTest.php` (8 refs), `InvitationsTest`, `ProjectPeopleTest`, etc.
  STANDARDS §4.5 "Real mail rendering in tests; fakes only for sending" (STANDARDS.md:83).
- e2e reads Mailpit: `web/e2e/env.ts:12` (`MAILPIT` = `http://127.0.0.1:8030`), helpers in
  `web/e2e/support.ts:1`.

##### What "notify cast and crew" to people outside the platform would need (none exists)
`grep -wiE "unsubscribe|List-Unsubscribe|bounce|suppression|complaint"` over `api/app`, `api/config`,
`docs/*.md`, `docs/security`, `docs/runbooks`: **no matches**.
- **Recipients without accounts**: no path today sends to an address that is not a `users` row; the
  notification pipeline is keyed on `user_id`. A new mailable + job keyed on `distribution_contacts`.
- **Unsubscribe / opt-out**: none; no `List-Unsubscribe` header, no per-contact opt-out column, no
  public unsubscribe route (would be a new public route and a PublicRoutesTest allowlist entry).
- **Consent / lawful basis**: not modelled; pii-map row 71 says only "Company export / Company
  decides".
- **Bounce and complaint handling**: none (no SES SNS webhook, no suppression list). SES itself is
  "Needed by the Staging phase" (`docs/services.md:11`), not configured; no staging in phase 2 (A14).
- **Rate limits for bulk send**: none for mail; only invitations have "30 sends per company per hour,
  one resend per invitation per 10 minutes" (`05-SECURITY.md:102`). Bulk send would need a
  per-company/per-project limiter and batching on the queue (no `mail` queue/supervisor exists).
- **Flag gating**: both `mail.outbound` (global) and the planned `mail.notify_cast_crew` would gate
  it; the gate logs `mail.suppressed` per message — a bulk send logs one line per recipient.
- **Record**: `project_notifications_sent` (03-DATA-MODEL:282) is designed; `recipient_count` only,
  no per-recipient delivery status.
- **Attachments**: `file_id?` on the record; files are presigned-only (CLAUDE.md §5, STANDARDS §3.6),
  so an email would carry a link (to what: a public token page?) rather than bytes — design decision.
- **Reply-to / from**: `mail.php` `from` (line 113) is the platform address; sending "as" the company
  is not modelled.

---

#### X3. Clearance list today

##### Dependencies (names only)
- `api/composer.json` require: php, anthropic-ai/sdk, laravel/framework, laravel/horizon,
  laravel/pennant, laravel/sanctum, laravel/tinker, league/flysystem-aws-s3-v3.
  require-dev: dedoc/scramble, fakerphp/faker, larastan/larastan, laravel/pail, laravel/pint,
  mockery/mockery, nunomaduro/collision, pestphp/pest, pestphp/pest-plugin-laravel.
  Scripts: test, analyse, format, format:check, openapi (+ Laravel hooks).
- `web/package.json` dependencies: @fontsource-variable/inter, @fontsource-variable/jetbrains-mono,
  @lucide/vue, pinia, qrcode, reka-ui, vue, vue-i18n, vue-router.
  devDependencies: @axe-core/playwright, @playwright/test, @tsconfig/node26, @types/jsdom,
  @types/node, @types/qrcode, @vitejs/plugin-vue, @vue/eslint-config-typescript, @vue/test-utils,
  @vue/tsconfig, axe-core, eslint, eslint-config-prettier, eslint-plugin-vue, jiti, jsdom, orval,
  postcss-html, prettier, stylelint, stylelint-config-recommended-vue,
  stylelint-declaration-strict-value, typescript, vite, vitest, vue-eslint-parser, vue-tsc.
  Scripts: dev, build, preview, typecheck, lint, lint:css, format, format:check, test, api:generate,
  i18n:check, audit:check, e2e, e2e:dev.
- PHP extensions: image `api/Dockerfile:56` (`install-php-extensions pdo_pgsql redis opcache intl
  pcntl gd exif …`); CI `.github/workflows/ci.yml:77,187,363` (`pdo_pgsql, redis, gd, exif, pcntl,
  posix`). Runtime image `dunglas/frankenphp:1.13.5-php8.4.27-trixie` pinned by digest (Dockerfile:12).
- Office text is read in plain PHP (`OfficeText`, `05-SECURITY.md:245–250`); PDF page count by regex
  over bytes (`api/app/Domain/Platform/Documents/DocumentChecker.php:52–54`). **No PDF text library.**

##### Queues and Horizon
- `api/config/horizon.php:200–266` supervisors: `critical` (queue critical, 1 proc, tries 3, timeout
  60, 207–222), `default` (224–239, same), `ai` (connection `redis-ai`, simple, 1 proc, memory 256,
  tries 1, timeout 150, 241–252), `images` (254–266, memory 256, tries 3, timeout 80).
  Environments: production/staging `critical` max 2, `default` max 3 (269–277); `*` one each
  (279–284). Comment 200–202: timeouts below `retry_after` 90 s.
- `api/config/queue.php`: default connection env `database` (16); `redis` retry_after 90 (67–71);
  `redis-ai` queue `ai`, retry_after 180 (77–82).

##### Scheduler (`api/routes/console.php:11–16`)
`scheduler:heartbeat` every minute; `files:prune --limit=5000` 03:10; `auth:prune` 03:20;
`notifications:prune` 03:30; `jobs:prune-failed` 03:40; `sicala:prune --limit=500` 03:50. All
`onOneServer()->withoutOverlapping()`.

##### Rate limiters
`RateLimiter::for`: `login-code` (`Identity/IdentityServiceProvider.php:66`), `login` (76, 10/min
per IP), `second-factor` (78), `sicala` (`Sicala/SicalaServiceProvider.php:42`). Routes use
`throttle:` at `api/routes/api.php:56,59,94–96,133–135,228–229`. Health routes have none (TD-004,
`api/routes/api.php:50`). **No public-page limiter exists.**

##### Public routes
`api/tests/Feature/PublicRoutesTest.php:15–20` allowlist: `GET api/v1/health`, `GET api/v1/live`,
`POST api/v1/auth/login-code`, `POST api/v1/auth/login`. (`/invitations/lookup|accept` at
`api/routes/api.php:216–217` are inside the auth group.) Web router public pages via
`meta: { public: true }` (`web/src/router/index.ts:30,174,186`).

##### CI (`.github/workflows/ci.yml`)
- `api` (line 25, timeout 15): composer install (91), `composer test` (94), `composer analyse` (97),
  `composer format:check` (100), `composer audit --no-dev` (103, fails), audit all (106, report).
- `web` (110, timeout 15): npm ci (129), typecheck (132), lint (135), format:check (138), test (141),
  i18n:check (144), audit:check (149), npm audit (152, report).
- `contract` (156): composer install, npm ci, `scripts/check-contract.sh` (216).
- `image` (221, timeout 20): docker build (272), `scripts/smoke-image.sh` (282), npm ci,
  `scripts/smoke-web.sh` (295).
- `e2e` (302, timeout 15): composer install, npm ci, Playwright Chromium install (401–407),
  `npm run e2e` (409), upload report (412).

##### Gate board (`scripts/gate-board.sh:49–70`)
git HEAD/status (49); `composer test` (50); `composer analyse` (51); `composer format:check` (52);
`composer audit --no-dev` (53); `npm ci` (54); typecheck (55); lint (56); format:check (57);
`npm run test` (58); `i18n:check` (59); `audit:check` (62); `check-contract.sh` (63); `npm run e2e`
(64); `npm run e2e:dev` (65); `smoke-web.sh` (66); `docker build` (67); `smoke-image.sh` (68);
actionlint `rhysd/actionlint:1.7.12` (70).

##### Plausible clearance items for P2-04..06 (CLAUDE.md §4: dependency, service, env var or secret)
| # | Item | Chunk | Why |
|---|---|---|---|
| C-1 | A public rate limiter (new `RateLimiter::for('public-share')`, per IP and per token) | P2-04 | First unauthenticated read routes beyond health/login; TD-004 open for health |
| C-2 | `PublicRoutesTest` allowlist entries (`GET /public/share/{token}`, `/public/showcase/{token}`, `/…/projects/{id}`, presigned document URL route if `share_docs`) | P2-04 | Contract test |
| C-3 | A tenancy setter or cross-tenant row for public reads (X6 + likely a new S8) | P2-04 | No company header, no user; see X6 |
| C-4 | Web: public routes outside `AppShell` (`CenteredPage`/new layout), CSP unchanged; `robots`/`noindex` meta | P2-04 | No dependency needed; `qrcode` already present if a QR is wanted |
| C-5 | A bulk-mail queue/supervisor (or reuse `default`) and a per-company send limiter | P2-05 | Notify cast and crew |
| C-6 | Public unsubscribe route + token, `List-Unsubscribe` header | P2-05 | Mail to non-users |
| C-7 | Flag `mail.notify_cast_crew` added to `config/prodmee/flags.php` (register row exists, line 25) | P2-05 | Flags default off (§2.7) |
| C-8 | SES / bounce webhook | P2-05 or Staging | `services.md:11` says Staging; no staging in phase 2 (A14) — likely deferred, Mailpit locally |
| C-9 | A PDF text library (e.g. a Composer PDF parser) **or** a system binary (poppler `pdftotext`) in the image + CI | P2-06 | "a server-side PDF text reader" (`docs/PHASES.md:90`); none exists; a binary changes `api/Dockerfile:56` and all three CI PHP setups |
| C-10 | Possibly a new Horizon supervisor or longer timeout for batched AI transcription of scanned PDFs (current `ai` timeout 150 s, retry_after 180) | P2-06 | Batches |
| C-11 | Chat file uploads: a new file collection (`company_files`/`user_files` collection checks) and an upload limiter (today 20 per user per hour, `05-SECURITY.md:111`) | P2-06 | Chat uploads and `place_file` |
| C-12 | Scheduler entries: pruning expired/revoked share links? pruning chat uploads not placed (like `files:prune`)? | P2-04/06 | Each scheduled command needs `--dry-run` and `--limit` |
| C-13 | Config changes to `config/prodmee/sicala.php:40–53` (`max_pages` 120, `text_max_chars` 200,000, `turn_text_chars` 400,000) for a higher text cap | P2-06 | Pedram's ruling 2026-11-18 |

---

#### X4. Personal data

##### `docs/security/pii-map.md` structure
- Status line 3; purpose 5–6; **coverage test** `api/tests/Feature/Platform/PersonalDataMapTest.php`
  (line 8): covers every column of a user-linked table — `users`, any table with an FK to `users`,
  any polymorphic `*able_id/*able_type` table, **any table with an `email` column** (9–10). Each
  column must be in the personal-data table or "Reviewed, not personal" (11–13).
- Main table header line 15: `Table.column | Data | Export | Erasure | Phase`.

Personal-data rows (lines 17–80):
- 17 users.email · 18 users.name · 19 users.last_login_at, email_verified_at
- 20–23 profiles (text; user_id, visibility; photo_file_id; links, languages, skills)
- 24–26 profile_roles.*, profile_locations.*, profile_credits.*
- 27 login_codes.* · 28–30 personal_access_tokens (tokenable_id/name/last_used_at; device_label,
  country_code; second_factor_at)
- 31 user_second_factors.* · 32 user_recovery_codes.* · 33 (queue) SendLoginCode payload
- 34 invitations.email · 35 invitations.invited_by, accepted_at, last_sent_at, send_count
- 36 company_user.user_id, job_title · 37 companies.created_by
- 38 failed_jobs.payload, exception · 39 (queue) SendInvitation payload
- 40 user_files.* · 41 company_files.uploaded_by · 42 company_files.original_name (P2-03)
- 43 company_files objects (`project_document`): contents name cast, crew, fees, third parties;
  "The company decides (not erased with a user); removed by `files:prune` 30 days after removal"
- 44 project_documents.added_by, deleted_by · 45 AI message `prodmee_document` blocks (reference only)
- 46 account_activity · 47 company_activity · 48 platform_activity
- 49 notifications.* · 50 notification_preferences.*
- 51 company_usage_events.user_id · 52 user_usage_events.* · 53 company_api_keys.created_by
- 54–59 company/user AI conversations, messages, tool runs
- 60 projects.created_by · 61 projects one-pager text "may name third parties (cast, crew,
  partners)", "Company decides (not erased with a user)"
- 62 project_checklist_items.done_by, done_at · 63 project_comments.* · 64 project_links.created_by
- 65 project_members · 66 partner_project_members · 67 project_companies.invited_by, decided_by
- 68 company_partner_codes.rotated_by · 69–70 company formats/genres created_by
- **Planned:** 71 `distribution_contacts.name, email` "Third-party contacts | Company export |
  Company decides | 2"; 72 `buyers.contact` "Third-party contact"; 73 `talent_shortlist.name, note`
  "Third-party names"; 74 writer_profiles/stories (4); 75 offer_messages.note (4); 76 posts (5);
  77 messages.body (5); 78 crew_* (7); 79 applications (6); 80 engagements.talent_name, manager_name,
  offer (6).
- "Reviewed, not personal" table lines 82–119 (ids, codes, timestamps per table).

##### Rules for people outside the platform
- The only stated rule is the pattern "Company export / Company decides (not erased with a user)"
  (pii-map 43, 61, 71–73, 80). No consent, opt-out, retention period or subject-access path for
  third parties is written anywhere (grep over docs for "third part", "outside the platform": only
  pii-map 43, 61 and `tech-debt.md:227`).
- Note for the coverage test: `distribution_contacts` has an `email` column, so every column of it
  must be registered; `buyers`, `pitches`, `showcases`, `project_share_links` are covered only if
  they have an FK to `users` (e.g. `created_by`), in which case all their columns must be listed.
- Not yet registered (would be needed): `buyers.contact_role, notes`, `pitches.next_step` (free text
  naming people), `showcases.note`, `budget_items.label`, `prepro_items.name, detail` (cast/crew
  names), `project_notifications_sent.subject, sent_by`, `talent_shortlist.profile_id`.
- Public pages expose project fields to anyone with the token: pii-map 61 says one-pager text may
  name third parties; X6 says "sanitized project fields" — which fields is a P2-04 decision.

##### Retention and deletion (`docs/05-SECURITY.md` "Personal data", lines 191–197)
- 193–194 every personal-data column in pii-map; a test fails on unregistered user-linked columns.
- 195–196 export: a user can download their data; erasure: an account can be erased; content keeps
  a neutral author ("Deleted user").
- 197 profiles public only as far as the user chooses.
- Export and erasure are not built: TD-042 (`docs/tech-debt.md:38`).
- STANDARDS §2.5 (`STANDARDS.md:41–42`): user content soft-deleted; any removing path has a test
  proving it cannot remove more than intended.

##### Pruning commands (all `--dry-run` + `--limit`, scheduled in `api/routes/console.php:12–16`)
| Command | File | Rule |
|---|---|---|
| `files:prune` | `api/app/Domain/Platform/Console/PruneFilesCommand.php` | pending/rejected uploads after 24 h, soft-deleted files after 30 days; rows kept with `purged_at` (17–21); signature 25; `user_files` first (40), then each company via `runAs` (S3) over `companies->ids()` (41–46); limit shared across (`$this->left`, 39, 42) |
| `sicala:prune` | `api/app/Domain/Sicala/Console/PruneConversationsCommand.php` | conversations deleted > 30 days, with messages and tool runs; usage rows kept (15–17); user ones (32) then per-company `runAs` (37–38) |
| `notifications:prune` | `api/app/Domain/Platform/Console/PruneNotificationsCommand.php` | read after 90 days, unread after 365 (10–11, 25–26) |
| `auth:prune` | `api/app/Domain/Identity/Console/PruneAuthCommand.php` | codes 24 h after expiry, tokens 7 days after (11–12, 29–30) |
| `jobs:prune-failed` | `api/app/Domain/Platform/Console/PruneFailedJobsCommand.php` | failed jobs after 7 days; own command because Laravel's has no `--dry-run` (10–11) |

Pattern for a new prune (e.g. share links, unplaced chat uploads, notify logs): a command in the
domain's `Console/`, `--dry-run`/`--limit`, company rows via `runAs` (must be added to setter S3's
Files list in tenancy.md:103 or TenancyArchTest fails), scheduled in `routes/console.php`.

---

#### X5. Tests

##### API (Pest) — `test(`/`it(` definitions per area in `api/tests/Feature/`
| Area | Files | Tests (definitions) |
|---|---|---|
| Activity | 1 | 10 |
| Admin | 9 | 48 |
| Concurrency | 3 | 6 |
| Coproduction | 7 | 52 |
| Documents | 7 | 54 |
| Identity | 9 | 72 |
| Platform | 10 | 62 |
| Sicala | 16 | 82 |
| Slate | 10 | 91 |
| Tenancy | 18 | 146 |
| Feature root (arch, schema, PublicRoutesTest…) | — | 43 |
| **Total** | | **666 definitions** (665 Pest-style + 1 `function test_`); 86 dataset/`->with(` uses expand them |

Gate board count (with datasets): **951 passed (5861 assertions), Duration 54.95 s**
(`docs/reviews/P2-03-gate-board.txt:9–10`); latest board `P2-03-gate-board-78a6912.txt`: 951,
55.78 s. No `api/tests/Unit` tests.

##### Web unit (Vitest) — `it(`/`test(` per area in `web/src` (50 spec files found by `find`)
doors/slate 54 (6 files); shared/design-system 30 (14); shared/sicala 22 (4); api/http 12;
shared/members 12; shared/admin 11; shared/activity 10; shared/layout 10; shared/notifications 10;
router 9; shared/auth 9; api/sicalaStream 6; shared/health 5; shared/company 4; shared/invitations 4;
shared/profile 4; shared/files 3; shared/home 3; pages.a11y 3; shared/security 3; api/storage 2;
shared/settings 2; App 1. Total by grep **230** (`it.each`/loops expand it). Gate board: **Test Files
53, Tests 259** (`P2-03-gate-board.txt:42–43`); latest board 78a6912: 262.

##### e2e specs (`web/e2e/`, Playwright: `workers: 1`, `fullyParallel: false`, `retries: 0`,
`timeout 60 s` — `web/playwright.config.ts:36–41`; projects seed → setup → `desktop` and `phone`,
57–89)
| Spec | Lines | test() | Desktop time (P2-03 board) |
|---|---|---|---|
| admin.spec.ts | 202 | 1 | 7.5 s (desktop only) |
| company-settings.spec.ts | 43 | 1 | 1.9 s / phone 4.0 s |
| notifications-activity.spec.ts | 183 | 1 | 5.8 s / 6.0 s |
| profile.spec.ts | 108 | 1 | 4.0 s / 4.0 s |
| security.spec.ts | 53 | 1 | 1.2 s |
| sicala.spec.ts | 101 | 1 | 2.5 s / 2.2 s |
| slate-coproduction.spec.ts | 165 | 1 | 8.1 s / 8.1 s |
| slate-documents.spec.ts | 210 | 1 | **24.4 s / 23.3 s** |
| slate-people.spec.ts | 182 | 1 | 9.3 s / 7.9 s |
| slate.spec.ts | 501 | 5 | 4.8 + 1.7 + 1.9 + 2.7 + 8.8 s |
| switch-company.spec.ts | 61 | 1 | 1.1 s / 1.1 s |
| team.spec.ts | 143 | 1 | 4.5 s / 4.8 s |
| seed.setup.ts / auth.setup.ts | 73 / 30 | 2 / 1 | 4.6 s / 1.0–1.7 s |

Run totals (P2-03 board): `npm run e2e` **32 passed, 4 skipped (2.9 m)** (`P2-03-gate-board.txt:7104–7105`);
`e2e:dev` **32 passed (3.4 m)** (14114–14115). Board 78a6912: 3.0 m / 3.4 m. Times quoted from
lines 145–7102 of that file.

History of e2e wall time (`npm run e2e` / `e2e:dev`): P1-07 19 tests 1.1 m/1.1 m; P2-01 25 tests
1.4 m/1.6 m; P2-02 30 tests 2.1 m/2.5 m; P2-03 32 tests 3.0 m/3.4 m. API: 588 (31.7 s) → 725 (39.6 s)
→ 857 (48.9 s) → 951 (55 s). Web unit: 151 → 182 → 220 → 262.

##### Estimate per new part (one journey spec, run on desktop and phone)
| Part | Likely spec | Estimate added to `npm run e2e` |
|---|---|---|
| P2-04 buyers and pitches | `slate-sales.spec.ts` (create buyer, pitch, move status) | ~5–8 s × 2 ≈ 10–16 s |
| P2-04 share link + public page | in `slate-sharing.spec.ts`: create, open in a fresh context with no storage state, revoke → gone | ~5–8 s × 2 ≈ 10–16 s (an extra browser context like team.spec) |
| P2-04 showcases (with docs) | same file: build showcase, public list, open a project, a document link | ~8–12 s × 2 ≈ 16–24 s |
| P2-05 budget plan | ~6–10 s × 2 | 12–20 s |
| P2-05 talent, pre-production lists and buckets | ~8–12 s × 2 (uploads make it like documents) | 16–24 s |
| P2-05 production docs current version, post and delivery | uploads; documents spec was ~24 s per project | 30–48 s |
| P2-05 distribution list + notify (Mailpit check) | ~5–8 s × 2 | 10–16 s |
| P2-06 Sícala write tools (fake replies, `sicala-script.json`) | like sicala.spec ~2.5 s, more tools ~5–10 s × 2 | 10–20 s |
| P2-06 chat upload + place_file | upload ~8–12 s × 2 | 16–24 s |
Total: roughly +2 to +3.5 minutes, taking `npm run e2e` from ~3.0 m to ~5–6.5 m and `e2e:dev`
proportionally (~3.4 m → ~6–7.5 m). The CI `e2e` job timeout is 15 minutes (`ci.yml:304`); the
gate board runs both e2e and e2e:dev (gate-board.sh:64–65), so a board would grow by ~5–7 minutes.

---

#### X6. Process facts

##### CLAUDE.md §2–4
- §2 "Design for final, build for active": build only what the active phase and the cleared plan
  say; no tables, columns, routes or features from later phases.
- §3 how a task runs: mode decision (PROCESS §3); inventory read-only with `path:line`, no code;
  plan `docs/reviews/<chunk>-plan.md` opening with "What we are building and why" starting with
  PROTOTYPE COVERAGE (Pedram's rule since 2026-11-13), then PROD-DATA RISK, independently green
  sub-steps, tests and break-reverts by name, new translation keys, P1…Pn, deploy-log draft; stop for
  clearance; build; review package; feature commit then docs commit; no push until told.
- §4 stop and ask when: plan/code disagree; change outside the chunk; any existing row written by a
  migration or any data change; a permission, tenancy scope or cross-tenant read not in the plan; a
  dependency, service, env var or secret added/changed; unsure (Q: A) B) C)).

##### `docs/PROCESS.md`
- Roles table lines 12–17; Claude read-only (22–26).
- Mode A triggers (42–45): schema/migration, API field or resource shape, validation rule, policy or
  permission, tenancy scoping, route, Sícala tool, new translation key, state machine, scheduled or
  queued job, **outbound email**, **file access**, anything security-relevant. All of P2-04..06 is Mode A.
- Mode A steps 1–9 (47–57): inventory → kickoff D1…Dn with PROD-DATA RISK → plan then pause →
  build → walk (desktop and phone) → review package → two commits → push and CI → deploy.
- Sícala evidence ruling 2026-11-16 (59–63): fake client in tests; the walk is the real-API evidence;
  live-ai group run by Pedram only when Sícala's core changes (relevant to P2-06 if streaming,
  proposals or usage recording change).
- Mode B (65–70): UI and copy polish only.
- §4 plan format (72–105): template lines 77–92; Prototype coverage first (94–102), rows "In the
  prototype" with lines in `docs/reference/prodmee-slate-content-crew-ep_vJul23l.html`, "Partly",
  "Not in the prototype"; back-end work with no screen is a row too (101–102); the review repeats the
  table as built; Claude does not clear a vague plan (104–105).
- §5 questions with options (107–112); §6 data safety (114–123) incl. "outbound features ship with
  flags off" (120); §7 deployment (125–133); §8 one home per fact (135–145); §9 rituals (147–163).

##### `docs/STANDARDS.md` §4 (lines 73–89)
§4.1 break-revert, logged verbatim (75–77); §4.2 Postgres (78); §4.3 full gate board before every
push: backend tests, static analysis without path filters, typecheck, lint, formatting, i18n parity,
OpenAPI client up to date, e2e when a covered screen changed (79–81); §4.4 CI green at the pushed
commit by run URL (82); §4.5 real mail rendering, fakes only for sending (83); §4.6 architecture
tests (84–85); §4.7 translations complete (86–87); §4.8 AI faked, one opt-in real test (88–89).
Also §3.2 every cross-tenant route listed in tenancy.md with a test (63); §3.5 outward-facing Sícala
tools require confirmation (68–69); §3.6 files by policy, presigned per request (70–71).

##### TD-008 (`docs/tech-debt.md:14`, detail 154–166)
`main` not protected (GitHub Free returns 403 for rulesets). Mitigation: `main` moves only by Claude
Code's fast-forward after a green CI run at that exact commit, run URL in the review, verified by
Claude (STANDARDS §4.4); nobody else pushes. Trigger: a second contributor or phase 8. Resolution:
GitHub Pro + ruleset requiring `api`, `web`, `contract`.

##### `docs/security/tenancy.md` — setters (lines 97–110)
| # | Line | One line |
|---|---|---|
| S1 | 101 | `SetCurrentCompany` middleware from `X-Company` after an active-membership check (X9); cleared at request end |
| S2 | 102 | `WithCompany` on every job via `Bus::pipeThrough`: the job's `companyId()` (`RunsInCompany`) or explicitly none |
| S3 | 103 | `CurrentCompany::runAs($id, …)` in console commands (company:create, member add, files:prune, feature:set --company, sicala:prune) |
| S4 | 104 | `runAs()` inside an allowlisted cross-tenant action after validating access (`AcceptInvitation`; also `ManagePartnerships`, 112–116) |
| S6 | 105 | An admin action that changes a company (console create, suspend, reactivate, company-flag switch) |
| S7 | 106 | `CurrentCompany::asPartner($grant, …)` around one partner write, grant re-read `FOR SHARE` in the transaction; extended in P2-03 for a partner's document upload |
| S5 | 107 | A Sícala stream's body re-enters exactly what S1 verified; personal stream enters none |
(Order in the file is S1, S2, S3, S4, S6, S7, S5. There is no S8.) `CurrentCompany.php` is the only
other file with these methods (109–110). The member's user id is carried since P2-02 (119–127).

##### Cross-tenant reads (lines 137–164)
| # | Line | One line |
|---|---|---|
| X1 | 141 | Writer: offers on my stories (phase 4) |
| X2 | 142 | Writer: access requests on my stories (phase 4) |
| X3 | 143 | Crew: open job postings (phase 7) |
| X4 | 144 | Crew: my applications (phase 7) |
| X5 | 145 | Co-productions, split X5a–X5f; only for an active grant while the owner is active |
| X5a | 146 | A partner's grant and the shared project (`PartnerAccess`) |
| X5b | 147 | A shared project's children (checklist, links, comments for edit, formats/genres names, owner members; P2-03 documents) |
| X5c | 148 | The owner's view of its partners (People list) |
| X5d | 149 | A partner's pending invitations (title and inviter only) |
| X5e | 150 | Company code lookup by HMAC and the other company's managers (to notify) |
| X5f | 151 | The partner's own activity log rows about a partnership |
| **X6** | **152** | **"Public share and showcase pages | Sanitized project fields by token | Public links | (phase 2) | (phase 2)"** — reserved, files and test empty |
| X7 | 153 | Platform admin console, split X7a–X7e; reads about companies, never into them |
| X7a–X7e | 154–158 | companies list/detail; a user's companies; last-owner rule on disable; usage by company and model; one company's usage and flags |
| X8 | 159 | `legacy:import` (phase 8) |
| X9 | 160 | `SetCurrentCompany` membership check |
| X10 | 161 | `GET /me/companies` (switcher) |
| X11 | 162 | `/invitations/lookup` and `/accept` by `token_hash`, then accept inside that company (S4) |
Line 164: "Add a row before writing any new cross-tenant code."

##### Implications for P2-04 (facts, not decisions)
- X6 is reserved but defines only "sanitized project fields by token". A public request has no
  `X-Company` and no user, so a company-owned read needs either a new setter (e.g. S8: enter the
  company named by a validated token row, like S4 after X11) or X6 reads with an allowlisted scope
  bypass; both require tenancy.md rows written before code (line 164), TenancyArchTest Files
  columns (lines 92–95), and `PublicRoutesTest` entries.
- `showcases.share_docs` implies anonymous presigned document URLs; today document links are 60 s
  presigned GETs after an audience check (`05-SECURITY.md:134–139`), audience rule in code
  ("an external never gets a budget document"). A public audience is new.
- `project_comments` are never in shares (03-DATA-MODEL:181).
- Audit: "share and showcase changes" are listed for `activity_log` (`05-SECURITY.md:159–161`).
- P2-05 "notify cast and crew" hits the Mode A trigger "outbound email" and §2.7 flags-off.
- P2-06 Sícala write tools: proposals need confirmation (05-SECURITY 208–212; STANDARDS §3.5); existing
  tools only `Slate/Sicala/Tools/GetProject.php`, `SearchProjects.php`, `Identity/.../GetMyProfile`,
  `UpdateMyProfile`, `Tenancy/.../InviteMember`, `ListTeamMembers`; TD-047 (navigation tool) and
  TD-061 (cost note for large documents) are due in P2-06 (`tech-debt.md:42,51`).


---

# Rulings (Pedram, 2026-11-18)

**Part A:**

| Question | Ruling |
|---|---|
| QA1 | A |
| QA2 | A |
| QA3 | B |
| QA4 | A |
| QA5 | A, with "Client-visible" badges on Pitch deck and Files |
| QA6 | A |
| QA7 | **B**: an optional expiry date |
| QA8 | B |
| QA9 | B |
| QA10 | A |
| QA11 | A |
| QA12 | A |

**Part B:**

| Question | Ruling |
|---|---|
| QB1 | B |
| QB2 | B |
| QB3 | B |
| QB4 | B |
| QB5 | C |
| QB6 | C |
| QB7 | **B**: video upload and playback now, tested locally on the S3-compatible store; full masters still out |
| QB8 | B |
| QB9 | A |
| QB10 | A |
| QB11 | A |
| QB12 | B |

**Part C:**

| Question | Ruling |
|---|---|
| QC1 | A |
| QC2 | B |
| QC3 | A |
| QC4 | A |
| QC5 | A |
| QC6 | C |
| QC7 | A |
| QC8 | A |
| QC9 | **A**: the main model, with the cost shown first |
| QC10 | A |
| QC11 | A |
| QC12 | A |

# Decisions (Claude, 2026-11-18)

**Part A:**

| Decision | Ruling |
|---|---|
| DA-T1 | A |
| DA-T2 | A |
| DA-T3 | A |
| DA-T4 | A: setter S8, read-only; tenancy.md rows first |
| DA-T5, DA-T6 | As written |
| DA-T7 | A |
| DA-T8 | As written |
| DA-T9 | A |
| DA-T10 | As written: an explicit allowlist resource, with the break-revert named there |
| DA-T11 | As written |
| DA-T12 | A |
| DA-T13 | As written |
| DA-T14 | A member sees only the showcases whose projects they all see; others are not listed |
| DA-T15 | Re-point TD-062 to the first chunk that mails a project link |
| DA-T16 | Not yet |

**Part B:**

| Decision | Ruling |
|---|---|
| DB-1 | A |
| DB-2 | B |
| DB-3 | A |
| DB-4 | A |
| DB-5 | A: server send is a tech-debt row for Staging |
| DB-6 | C, per QB7 = B (see the plan's D-B6) |
| DB-7 | A |
| DB-8 | A |
| DB-9 | A |
| DB-10 to DB-14 | As written |

**Part C:**

| Decision | Ruling |
|---|---|
| DC-1 | A: poppler-utils, cleared with D-C4's limits |
| DC-2 | A |
| DC-3 | A |
| DC-4 | A, and B when the file crosses companies |
| DC-5 | A |
| DC-6 | A |
| DC-7 | A |
| DC-8 | A if every offered model's window allows it, else B |
| DC-9 | A |
| DC-10 | A |
| DC-11 | A |
| DC-12 | As written |

**DC-8, verified (2026-11-18):**
- The models Sícala offers are `claude-sonnet-5-5`, `claude-opus-5-5` and `claude-haiku-5-5`
  (`api/config/prodmee/sicala.php:14-17`).
- Each has a **1M-token** context window (Anthropic, *Models overview*,
  https://platform.claude.com/docs/en/about-claude/models/overview, read 2026-11-17: "Context
  window: 1M tokens" for every current model).
- **So DC-8 = A:** `text_max_chars` 400,000 and `turn_text_chars` 500,000. At about 2.5 characters
  a token, that is about 200k tokens of text a turn.
- One note for Haiku 5.5: a prompt over 100,000 tokens is billed at its higher prices (Anthropic,
  *Pricing*, "Long context pricing", read 2026-11-17). The cost note (QC10) must use that model's
  price.
