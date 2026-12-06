# P4 run 1 — The writer's side and discovery (review)

Status: **Closed**: deployed to staging and walked (Pedram, 2026-12-06: steps 1–16 done, fine; three findings, W1–W3, fixed in run 2) · Branch `chunk/p4-content` · Plan `P4-plan.md` (Mode A; Clearance 2026-12-06: P1–P14 = A,
P1 changed by Pedram, conditions Q1–Q6) · "This prompt is the go" for the three deploys.

PROD-DATA RISK: none, as cleared. New tables (`writer_profiles`, `stories`, `story_documents`) and the
`user_files` documents columns; no existing row is written (the migrations' notes say why for each
statement).

## What we built and why

A writer gets an account and a writer persona (by signing up on the sign-up page while `signup.open` is
on, by "Become a writer" when already signed in, or by `writer:create`), writes stories with their
materials, and publishes them. A producer company's owners, admins and members find published stories in
Discover and open the public materials. A platform admin can unpublish a story with a reason. Offers,
access requests and grants are run 2; Sícala in both doors is run 3.

### PROTOTYPE COVERAGE (as built)

| # | What | Prototype (vJul23, N lines) | As built |
|---|---|---|---|
| 1 | Writer sign-up | **Not in the prototype** | `/signup` behind `signup.open`: email → code + name + pen name → My content. The "Staging" notice as on Sign in (P1 change) |
| 2 | Door switcher | **Partly** N5378–5441 | The Content door shows for a person with the writer persona; the switch shows only with two doors |
| 3 | Writer door shell | **Partly** N5082–5104 | My content, My profile; Offers is run 2; Feed and Messages are phase 5 |
| 4 | My content | **In the prototype** N5130–5154 | The grid, status pill, meter, Submit content; Draft and Withdrawn added |
| 5 | Submit content | **Partly** N5189–5224 | The fields; a draft saved before publishing; real files (documents and video), Public/Gated, order |
| 6 | Writer story page | **Partly** N5169–5187 | Fields, meter, materials with their state; Edit, Publish, Withdraw (confirmed); access requests and offers are run 2 |
| 7 | Stage meter | **In the prototype** N4691–4697, N4787–4793 | Seven stages and their % (12, 26, 44, 58, 72, 85, 100) |
| 8 | Content in the Slate | **In the prototype** N1598–1599 | The "Content" item, internal people only; its badge is run 2 |
| 9 | Discover | **In the prototype** N4853–4899 | Search on the server (public fields only, Q4), filters format, genre, status, stage, language |
| 10 | Producer story page | **In the prototype** N4921–4943 | Fields, meter, materials: public ones open (60 s link), gated ones locked; Request access and offers are run 2 |
| 19 | Writer profile | **In the prototype** N6143–6345 | Pen name, representation, pause |
| 22 | Notification | **Not in the prototype** | `content_story_unpublished` (bell and email) |
| 23 | Moderation | **Not in the prototype** | The console's Stories: search, status, unpublish with a reason, republish |

## What shipped

| Commit | What |
|---|---|
| `46c6e65` | Plan |
| `36ee6de` | Clearance; tenancy.md v3.3 (X1, X2, X13, S10) and pii-map rows, before any code |
| `04cbe08` | Part A: the API (tables, sign-up, persona, stories, materials, Discover, X13, console) |
| | Parts B and C: the screens |

### The API (part A)

- **Sign-up** (`Identity`): `POST /auth/signup` answers 202 with the same body for any email; the
  queued job sends a code to an unknown email (its HMAC in `login_codes`, 10 minutes), a no-code mail to
  an email that has an account, nothing to a disabled one. `POST /auth/signup/verify` checks the code
  with the sign-in's own `ConsumeCode` (extracted from `AttemptLogin`: the same attempts, lockout at 5,
  single use), **then** creates the account (active, email verified, `PlatformRole::None`, no
  membership), its writer persona and a 30-day token in one transaction; every failure is the same 422
  `invalid_code`. Limits: request 6/min per IP and 3 per 10 min per email; verify 10/min per IP and 10
  per 10 min per email. Both answer 404 while `signup.open` is off (`Flags::signupOpen`, fails
  closed). On staging the fixed code is accepted at verify only when a sign-up code was requested
  first, under the same attempts, and recorded `method: fixed_code` (05-SECURITY, TD-079).
- **Persona and stories** (`Content`): `POST /me/writer`, `GET|PATCH /me/writer`; `/me/stories` CRUD,
  publish (title and logline needed; 20 a day), withdraw; a story withdrawn by Prodmee, or optioned, is
  locked for its writer. Another writer's story is 404.
- **Materials:** user files of the collection `story_document` (the document checks of P2-03, video in
  parts as P2-05); 20 a story; 2 GB per writer (`UserStorageQuota`); Public/Gated, rename, order,
  remove; the writer's own 60-second link.
- **Discover:** `GET /content/stories` (24 a page, cursor), `GET /content/stories/{id}`: owners, admins
  and members only (an external 403; a partner is not a member of the owner company; a suspended
  company refused by `SetCurrentCompany`). Only `available`, `negotiating`, `optioned` stories of an
  `active` writer whose account is enabled (Q5). Search: a generated tsvector over title, logline,
  tagline, format, genre and language (Q4), accent- and case-blind, by prefix; the words reduced to
  letters and digits (8 at most) so no input reaches the query syntax.
- **X13** (`StoryMaterials`): a gated material is listed with its lock and no file facts; a link only
  for a public one, read on every request (a switch to Gated stops new links at once), 60 seconds.
- **Console:** `GET /admin/stories`; `POST …/unpublish` (reason 3–500, fresh second factor; the writer
  told; account and platform logs), `POST …/republish` (only a story Prodmee withdrew).

### Deviations and findings

- **`user_files` needed more than `original_name`.** Its collection check allowed only
  `profile_photo`, its type columns were 32 characters (an Office type is 71), and the document worker
  writes a `checksum`. The migration (`add_documents_to_user_files`) does what P2-01 did for company
  files: the check gains `story_document`, the two columns widen to 100, `original_name` and `checksum`
  are added (nullable). Still structure only; no row written. Found by `StoryDocumentsTest`.
- **Search fields:** the plan's table said title, logline, tagline and concept; Clearance Q4 replaced
  it with the public fields (title, logline, tagline, genre, format, language). Built as Q4; the concept
  is not searchable (`DiscoverTest`, BR6). The pen name is not searched either (not in Q4's list).
- `writer_profiles.pen_name` and `stories.language` are required (03 §9 had them optional): a writer is
  shown by pen name only; Discover filters by language.
- **Contract changes (explained):** `PublicRoutesTest` (the two sign-up routes join the public list),
  `FixedCodeTest` (g) (`/auth/options` gains `signup: false`), `MeTest` (`/me` gains `writer: null`),
  `FeatureFlagsTest` (the register's "Built" column may name a run: `P4 run 1`).
- **Spec typing, fixed at the source** (found while building the screens): `/me`'s `writer` was typed
  as a string (the summary came through `app()`; now a static `Writers::summary`), the producer
  materials' `unlocked`, `sizeBytes`, `pages` as strings (now explicit), and the Content link resource
  took the name `LinkResource` from the Slate's (renamed `StoryLinkResource`; the Slate's keeps its
  name, MediaLinks.vue unchanged).
- **Web choices within the plan:** Sícala is not shown in the Content door (the writer has no company;
  run 3); a video material opens its short-lived link in a new tab (no in-page player); a new material
  starts Gated; the status reads "Optioned" (the prototype's "Under option" is run 2's word when it
  happens); the door switch counts the page's own door, so Become a writer offers the way back to the
  Slate; the writer's profile is its own page (`/write/profile`: pen name, representation, pause),
  not the shared profile; the console's Stories tab is last.
- **Existing web specs changed:** the user fixture gains `writer: null` (App, authStore, HomePage,
  MembersPage, AppShell; the field is required in the client); AppShell's expected nav list gains
  "Content" after Sales (owners, admins and members get it).

## Tests and break-reverts

- API: `SignupTest` (13), `WriterPersonaTest` (4), `StoryLifecycleTest` (10 with data sets),
  `StoryDocumentsTest` (8), `DiscoverTest` (19 with data sets), `StoryMaterialsTest` (4, X13),
  `AdminStoriesTest` (4), `ContentArchTest` (4). The full API suite: 1597 passed before the last four
  tests were added (66 in `tests/Feature/Content` now).
- Web:
- e2e: `content-writer.spec.ts`
- Break-reverts BR1–BR9, all caught: `P4-run1-break-reverts.md`.

## Gate board

`P4-run1-gate-board.txt`: **19 of 19** at `99dbb6e` (every gate `exit=0`; the API suite 1598 passed;
the web suite 540; end to end 73 passed in each language order, 17.6 and 18.1 minutes; the image
smoke test ran the four migrations: 14.87, 28.70, 12.24, 9.12 ms). Full logs in
`.gate-board/2026-12-06T09-24-18Z` (local).

## Screenshots

`P4-run1-screenshots/` (from the board's run; desktop English, phone Spanish): `p4-signup` (with the
Staging notice), `p4-my-content`, `p4-editor`, `p4-writer-story`, `p4-discover`,
`p4-producer-story`; desktop only `p4-admin-stories` (the console is driven on desktop).

## CI, main, deploy, `signup.open` on staging

- CI green at `493cefb`: https://github.com/pedram-kh/prodmee-platform/actions/runs/47636571253 (api,
  web, contract, image, e2e, terraform).
- `main` through the guard: `scripts/fast-forward-main.sh 493cefb02b1d0769647384161a6cd4b12e918cce` →
  "CI run 47636571253 at 493cefb…: success. Fast-forwarding main." (`481dfa0..493cefb`); the main
  checkout `git fetch origin main:main`: `0 0`.
- Deployed: https://github.com/pedram-kh/prodmee-platform/actions/runs/47639522943, revision 13, the four
  migrations (74.37, 68.19, 25.16, 17.77 ms), 12 of 12 smoke checks.
- `signup.open` on staging: dry run "would be set on. Nothing changed."; real run, read back "now on";
  `/api/v1/auth/options` → `signup: true` (deploy log).

## The walk: done (Pedram, 2026-12-06)

Steps 1–14 on staging, desktop: all fine. Steps 15–16 (phone, Spanish): done, fine. Three findings,
built in run 2 (`P4-run2-review.md`, part B), on the same board and deploy:
- **W1** A back button on the story page where the project page has "Back to board": the writer's
  "Back to My content"; the producer's "Back to Content", returning to Discover with the search and
  filters kept in the address. Desktop and phone.
- **W2** Discover: a "Clear" button resetting the search and every filter, and an "N shown" count
  beside it, as on the Slate board (its pieces reused).
- **W3** The platform admin console: its six sections become items in the left menu under an "Admin"
  heading, for platform admins only; the tab row goes. Each keeps its address; old addresses keep
  working; nothing a section shows changes (Rule 0; DESIGN-SYSTEM §12 Approved moves). The second
  factor still guards every section however it is reached.

## The walk list (about 40 minutes; staging https://dzcir7kfa8py8.cloudfront.net)

Accounts: the seed producers (`docs/runbooks/staging.md`: Olivia, owner of Lumen Pictures; Eva, its
external; Nora, Northlight, Spanish); writers sign up themselves with any address (staging sends no
mail: request the code, then type the fixed code). The console steps are yours as platform admin.
Left out because a test proves them: the limits and lockout, sign-up refused while the flag is off, no
account before the code, a gated link refused, drafts and paused writers not listed, an external refused
by the API, the console's second factor.

**Writer, desktop English (a fresh browser)**
1. Sign in shows "New writer? Create an account"; open it: the Staging notice is there too.
2. Sign up: your email, request the code, type the fixed code with your name and a pen name. You land
   on My content in the Content door: Prodmee's logo, My content and My profile, no company switcher.
3. Submit content: title, format, genre, language, logline, tagline, concept, why now, references, a
   stage (watch the meter's %). Save draft.
4. Materials: upload a PDF, a Word file and a short video (MP4 or MOV); watch progress, then ready.
   Rename one, switch one to Public, move one up, remove one (confirmed).
5. Publish. My content shows it Available with its meter.
6. My profile: change the pen name and add a representation.

**Producer, a second browser (Olivia)**
7. "Content" sits after Sales. Discover: search a word of your logline; try each filter.
8. Open the story: the Public material opens in a new tab; the video plays from its link; a Gated one
   shows its lock and no button. The pen name and representation show; your email and name do not.
9. Eva (external): no Content item.

**Platform admin (you)**
10. Console → Stories: find the story by title or pen name; Unpublish with a reason.
11. Writer: the bell (and the email setting) tells you; the story shows Prodmee's reason, no Edit or
    Publish. Olivia: Discover no longer lists it.
12. Republish: it is back in Discover.

**Writer again**
13. Withdraw (confirmed): Discover drops it. Publish again: it returns.
14. Become a writer: as Leo (a member), the user menu's "Become a writer" → pen name → the Content door;
    switch doors both ways.

**Phone, Spanish**
15. Sign up a second writer on the phone; write a story; upload a document from the phone; publish.
16. Nora: Discover and the story page on the phone, in Spanish.
