# P4 — Content marketplace (phase 4): plan

Status: **Cleared** (Pedram, 2026-12-06: P1–P14 = A, P1 changed, conditions Q1–Q6; below) · Mode A (new tables, cross-tenant reads and writes, a
new setter, sign-up) · Branch `chunk/p4-content` · Rulings S2 (phase 4 next) and the kickoff prompt
(Pedram, 2026-12-06) · Inventories: `P4-inventory-prototype.md` (I1) and `P4-inventory-repo.md` (I2,
I3) · Cleared at `46c6e65`.

## Clearance (Pedram and Claude, 2026-12-06)

PROD-DATA RISK: **none**. New, additive tables and two additive columns (`projects.story_id`,
`user_files.original_name`); no existing row is written. (The plan's "LOW" below is superseded.)

P1–P14 = **A** (each as recommended), three runs, except:

**P1, changed by Pedram: sign-up is switched on on staging.**
- `signup.open` stays **off by default** in the code and in any production environment. On staging it
  is turned on with `feature:set signup.open on` as part of run 1's deploy, recorded in the deploy log
  and in `feature-flags.md`.
- Staging has no mail, so the staging fixed code (R4) is **accepted at the sign-up verification step**,
  exactly as at sign-in: a code must have been requested first (the sign-up request issues it), the
  same attempts, lockout and limits apply, and the use is recorded as `method: fixed_code`. Added to
  05-SECURITY's temporary exception and to TD-079, with the risk stated plainly: **anyone holding the
  fixed code can create an account with any email address on staging.**
- The sign-in page's "Staging" notice also appears on the sign-up page.
- `writer:create` still exists as an operator command; the walks use the real sign-up screens.

**Conditions (Claude):**
- **Q1, the accept (run 2).** The writer's accept writes into a company the writer is not a member of
  (setter S10). Inside S10 it creates exactly: that one project (from the story's fields, treated as
  data), its link to the story, its first person, and the activity rows. Nothing else is read or
  written there. The company is the validated offer's company only. The project's production type is
  `proprietary`. Two accepts at once: one wins, the other gets a clear refusal (a concurrency test).
  Break-revert: S10 entered for a company other than the offer's.
- **Q2, a frozen offer always has a way out (run 2).** Its company can withdraw it. When a platform
  admin republishes a story they unpublished, the offers that unpublishing froze return to the state
  they had (`offers.frozen_from` keeps it). When an exclusive deal ends (outside Prodmee, P9), the
  writer withdraws the story and publishes it again as new, or asks Prodmee to release it; the
  frozen offers stay withdrawable by their companies. The automatic lapse is a tech-debt row with
  what it would take.
- **Q3, sign-up wherever it is on (run 1).** No account before the code is verified; the same answer
  for a known and an unknown email; limits per address (IP) and per email; a signed-up person is
  never a platform admin and never a member of any company. A test for each, and a break-revert for
  "no account before the code".
- **Q4, gated materials.** A link is given only after the grant is checked, on every request, valid
  60 seconds; a revoke stops new links at once. Discover's search covers **public fields only:
  title, logline, tagline, genre, format, language** (the concept and the pen name are not searched;
  this replaces P5's list), never a gated document's name or text. A test proves a gated document is
  not findable.
- **Q5, Discover** is for owners, admins and members only: never an external, never a partner, never
  a suspended company. A paused writer's stories (`writer_profiles.status = paused`) and a blocked
  writer's (the account disabled) disappear from it.
- **Q6, Sícala (run 3).** The writer's assistant never receives company data; the producer's tools
  never return a gated material's content without a grant. `content.make_offer` is a proposal the
  person confirms, owners and admins only.

**How it runs:** tenancy.md and pii-map rows (X1, X2, X13, S10) before any code, in run 1's first
commit. Each run: its tests and break-reverts; the 19-gate board at its final commit; push; CI green
at that exact commit; `main` only through `scripts/fast-forward-main.sh`; `deploy-staging` (the
clearance is the go for the three deploys); every smoke check passes. Never the seed. One walk per
run, on staging. After a run is deployed it is reported with its walk list, and the next run is built
on its own branch; a run lands on `main` only after Pedram's walk of the run before it is done and its
fixes are in.

References: both prototypes. **N** = `docs/reference/prodmee-6doors_vJul23hh.html` (newer, followed
where they differ); **O** = `docs/reference/prodmee-slate-content-crew-ep_vJul23l.html`. In the
content module the two are identical line for line (O = N − 349), so each cite below is `N… / O…`.

## What we are building and why

### PROTOTYPE COVERAGE

| # | Feature or screen | Coverage | Detail |
|---|---|---|---|
| 1 | Writer sign-up and onboarding | **Not in the prototype** | The prototype's writer is a seeded record (`currentWriterId = 'wr1'`, N7398 / O6743); choosing the door is the whole onboarding (I1 §4.10). Needed: a real person must get an account and a writer persona (architecture §7; `signup.open`) |
| 2 | The door gate and switcher | **Partly** N5378–5441 / O5026–5060 | The Writer card's text is identical; the newer gate lists six doors (we build Slate and Content). Differs: a door shows only when the person has its persona (architecture §7), not to anyone |
| 3 | Writer door shell (sidebar) | **Partly** N5082–5104 / O4733–4755 | My content, Offers (badge), My profile, switch doors. Feed and Messages are phase 5: not shown |
| 4 | My content (the writer's stories) | **In the prototype** N5130–5154 / O4781–4805 | Grid, status pill, meter, interest, Submit. Added: Draft and Withdrawn (03 §9) |
| 5 | Submit content | **Partly** N5189–5224 / O4840–4875 | The fields and materials as there. Differs: a draft can be saved before publishing; format and genre from the Slate's fixed lists (P3); materials are real files (upload, view) |
| 6 | Story page, writer view | **Partly** N5169–5187 / O4820–4838 | Materials with Public/Gated, access requests with Grant, the offers banner. Added: Decline and Revoke a request (P4); Edit and Withdraw (03 `withdrawn`) |
| 7 | Production stage and meter | **In the prototype** N4691–4697, N4787–4793 | The seven stages and their %. Differs: no automatic video row (a writer uploads the video) |
| 8 | Content in the Slate (nav, badge) | **In the prototype** N1598–1599 / O1516–1517 | The "Content" item; the badge counts counters to answer. Hidden for externals (N1593) |
| 9 | Discover | **In the prototype** N4853–4899 / O4504–4550 | Search; filters format, genre, status. Added: production stage and language filters; full-text search on the server |
| 10 | Story page, producer view | **In the prototype** N4921–4943 / O4572–4594 | Fields, meter, materials (Public, Unlocked, Requested, Request access), the lock banner, Make an offer / View your offer / Open deal. Added: a document opens (a viewer or a download) |
| 11 | Access requests and grants | **Partly** N4914–4920, N5168 / O4565–4571, O4819 | Per company and story, as there. Added: Decline and Revoke (03 has `declined`) |
| 12 | Interest | **Partly** N4918, N4987 | The prototype counts up on a request and an offer. As planned: one row per company, written by those two acts; the count is companies |
| 13 | Make an offer | **In the prototype** N4946–4990 / O4597–4641 | Six deal types, exclusive, window 1–36 months, terms (label/value), message, the banner |
| 14 | My offers (producer) | **In the prototype** N4993–5010 / O4644–4661 | Rows, pills, sort |
| 15 | Deal room (producer) | **In the prototype** N5011–5059 / O4662–4710 | Thread, banners, Withdraw, Respond to counter (revise), Open project |
| 16 | Offers (writer) and the offer room | **In the prototype** N5226–5290 / O4877–4941 | Decline, Counter, Accept, the banners |
| 17 | Frozen competing offers | **Partly** N5257, N5272 | The prototype **declines** them on an exclusive accept; the copy promises they "pause" (I1 §6). As planned: `frozen`, kept and shown (03 §9; P6) |
| 18 | Deal → Slate project | **Partly** N4801–4820 / O4452–4471 | The copied fields, `origin = content`, idempotent. Differs: no fixed budget tier; the member rule when the offer's author left (P8) |
| 19 | Writer profile | **In the prototype** N6143–6345 / O5560–5720 | The shared profile (built in P1-07) with the writer's labels and stats; pen name added (03 `writer_profiles`) |
| 20 | Sícala, writer door | **Partly** N5292–5373 / O4943–5024 | The "writer's ally" prompt and its reads. Differs: `set_field` and `set_visibility` become proposals the writer confirms (architecture §9); runs on the server |
| 21 | Sícala, producer marketplace | **Partly** N3160, N3196, N3213–3225 / O2836, O2870, O2887–2899 | Reads and navigation as there; `content.make_offer` as a confirmed proposal (architecture §9; P12) |
| 22 | Notifications | **Not in the prototype** (toasts only, I1 U16) | The other side is told: the existing bell and email preferences (P11) |
| 23 | Moderation (admin console) | **Not in the prototype** | A platform admin can unpublish a story (P10) |
| 24 | Tables, policies, setter, search index | **Not in the prototype** | Back-end rows: below |

- **What it does:** a writer signs up (or a member of a company adds the writer persona), creates a
  story with its materials, publishes it, decides who sees the gated materials, and answers offers.
  A producer company's people discover stories, request access, and make offers of six kinds; the two
  sides negotiate in one thread; when the writer accepts, the deal is recorded and the story becomes a
  development project in the producer's Slate. Both doors have their own Sícala.
- **How it works:** one shared record. The writer's rows (`writer_profiles`, `stories`,
  `story_documents`) are the writer's own (scope U and P). Each company's rows about a story
  (`story_access_requests`, `story_interest`, `offers`, `offer_messages`) belong to that company
  (scope C) and the writer reaches them only through named routes (tenancy X1, X2 and a new setter
  S10). Story files are the writer's (`user_files`); a producer gets a 60-second link only after the
  server checks the material is public, granted or under an accepted deal.
- **Why this way:** it is the architecture already decided (§6, §7, 03 §9, tenancy X1, X2). The
  alternative, making the writer a pseudo-company, would put a writer's work under a company's
  tenancy and make every writer read go through company scope; rejected.
- **What it does not do yet:** money, signatures and contracts (outside Prodmee, as the prototype
  says, N4968); messages and the feed (phase 5); option lapse and reopening (P6); watermarks (P4);
  co-writers; per-company visibility of a story (03 Q3: all companies); format licensing as a kind of
  content; web search in Sícala (P12). Each is a tech-debt row (below).
- **Risk:** **PROD-DATA RISK: LOW.** New tables only; two nullable columns
  (`projects.story_id`, `user_files.original_name`); no existing row is written. The cross-tenant
  writes (the writer into a company's offer rows; the accept's project) are the security risk: one
  setter, re-reading the offer inside the transaction, tested from both sides with break-reverts.

## The two prototypes: differences

For phase 4 the code is identical (I1 "Main finding"). Around it:

| # | Where | Older (O) | Newer (N) | Effect |
|---|---|---|---|---|
| D1 | Door gate subtitle | "three doors" (O5033) | "six doors" (N5382) | Our gate copy shows only the doors built; the "three doors" tagline in `en.json` goes |
| D2 | Door gate cards | Slate, Writer, Crew | + Casting Director, Talent, Managers & Agents (N5400–5414) | Not phase 4 |
| D3 | Producer door | — | Tasks and Calendar (built, CH-010) | Content stays its own Slate item (N1598) |
| D4 | Another door's feed | — | The Casting Director feed labels writers' posts (N5551–5555) | Phase 5 |

## Data model as it will be built (03 §9, with the differences named)

| Table | Scope | As built | Differs from 03 §9 |
|---|---|---|---|
| `writer_profiles` | U | `user_id` (unique) → users, `pen_name` (80), `representation?` (200: agent or manager, free text), `status` (`active`, `paused`), timestamps | — |
| `stories` | P | `writer_id` → writer_profiles, `title` (200), `format` (Slate format code), `genre?` (Slate genre code), `language` (ISO 639-1), `logline` (500), `tagline?` (200), `concept?` (5,000), `why_now?` (2,000), `references_text?` (500), `production_stage` (7, check), `status` (`draft`, `available`, `negotiating`, `optioned`, `withdrawn`), `published_at?`, `withdrawn_at?`, `withdrawn_by?` (the writer or a platform admin), `withdraw_reason?`, `search` tsvector (generated from title, logline, tagline and concept; the pen name is matched through `writer_profiles`), timestamps; GIN on `search`; index (`status`, `published_at`) | `withdrawn_*` added (P10) |
| `story_documents` | P | `story_id` (cascade), `file_id` → `user_files` (restrict, unique), `kind` (`one_pager`, `deck`, `bible`, `script`, `treatment`, `sample`, `video`, `other`), `name` (120), `visibility` (`public`, `gated`), `position`, timestamps | `name` added (the prototype renames rows) |
| `story_access_requests` | C | `company_id`, `story_id`, `requested_by` → company_user, `status` (`pending`, `granted`, `declined`, `revoked`), `acknowledged_at` (P4), `decided_at?`, timestamps; partial unique (`company_id`, `story_id`) where status in (`pending`, `granted`); index (`story_id`, `status`) | **One table for requests and grants** (status `granted`, `revoked`), story-level (no `document_id`, no `expires_at`), P4. `story_access_grants` not built |
| `story_interest` | C | `company_id`, `story_id`, `user_id`, `created_at`; unique (`company_id`, `story_id`) | Unique per company (the count is companies), P5 |
| `offers` | C | `company_id`, `story_id`, `created_by` → company_user, `deal_type` (6), `exclusive`, `term_months` (1–36), `status` (`awaiting_writer`, `awaiting_producer`, `accepted`, `declined`, `withdrawn`, `frozen`), `accepted_at?`, `project_id?` → projects(company_id, id), `frozen_by_offer_id?`, timestamps; partial unique (`company_id`, `story_id`) where status in (`awaiting_writer`, `awaiting_producer`, `accepted`); index (`story_id`, `status`) | No `draft` (P6); `frozen_by_offer_id` added |
| `offer_messages` | C | `company_id`, `offer_id` (cascade), `side` (`producer`, `writer`), `author_id?` → users (set null), `kind` (`offer`, `counter`, `revised`, `accept`, `decline`, `withdraw`, `freeze`), `terms` jsonb? (list of {label ≤ 60, value ≤ 120}, at most 10), `note?` (2,000), `created_at` | No `message` kind (messages are phase 5, P11); `withdraw` and `freeze` recorded in the thread |
| `projects.story_id?` | — | → `stories` (restrict), nullable | As designed |
| `user_files.original_name?` | — | 200 | New (company files have it since P2-03) |
| `user_files` collection `story_document` | — | user-owned; the document types plus MP4/MOV (video in parts) | New collection (I3 C12) |

Every scope C table: composite keys with `company_id`, `BelongsToCompany`, indexes leading with
`company_id` except the writer's lookups by `story_id` (read only through X1, X2).

**Accept, in one transaction** (03 §9): lock the story row `FOR UPDATE`; re-read the offer (still
`awaiting_writer`, still on this story, the writer still `story.writer`); offer → `accepted`; story →
`optioned` if exclusive (P6); every other open offer on the story → `frozen` (exclusive only), each
with a `freeze` message; the project created in the producer's company (P8); `offers.project_id` set;
activity in both logs; notifications after commit.

## Who sees and does what

| Who | May |
|---|---|
| Anyone with the writer persona (active) | Their own stories, documents, requests on them, offers on them; nothing of another writer's drafts |
| A company's owners, admins, members (internal) | Discover published stories (`available`, `negotiating`, `optioned`); a story's public materials; gated ones when their company is granted or holds an accepted deal; request access; their company's offers and threads |
| A company's owners and admins (P7) | Make, revise and withdraw the company's offers |
| A company's externals | Nothing of Content (the item is hidden, the routes answer 403), as the prototype hides it (N1593) |
| A partner company (S7) | Nothing of Content through a partnership |
| A platform admin | The Stories list in the console; unpublish with a reason (P10). Never reads gated materials or threads |
| The writer of a story, as a member of a company | Never makes an offer or requests access on their own story (refused, P2) |

## Tenancy and pii (written before the code, in the first commit of run 1)

- **X1** (filled in): the writer reads `offers` and `offer_messages` of any company where the offer's
  story's writer is the reader. One file: `Content/Services/WriterOffers.php`. Test:
  `WriterOffersIsolationTest`.
- **X2** (filled in, widened): the writer reads `story_access_requests` and the count of
  `story_interest` on their stories. `Content/Services/WriterRequests.php`. Test:
  `WriterRequestsIsolationTest`.
- **X13** (new): an internal person reads a writer's `story_documents` and gets a link to its
  `user_files` row: public; or their company granted; or their company's offer on the story accepted.
  `Content/Services/StoryMaterials.php` (pinned to the story id). Test: `StoryMaterialsTest`.
- **S10** (new setter): `CurrentCompany::asWriter($offerOrRequest, …)` around one writer write into a
  company: counter, accept (with the project), decline on an offer; grant, decline, revoke on a
  request. Entered only after the row is re-read `FOR UPDATE` inside the transaction with
  `story.writer = me`; writes limited to `offers`, `offer_messages`, `story_access_requests`, and on
  accept `projects` and `project_members` through `CreateProject`; activity echoed to the writer's
  account log after the setter ends (the S7 pattern). Test: `WriterSetterTest` (refuses another
  writer, a stale row, a withdrawn offer; every write outside the list throws).
- **pii-map rows:** `writer_profiles.pen_name`, `.representation`; `stories.*` (works, the writer's
  own; erasure as 03: withdrawn and anonymised, deals kept); `story_documents.name`;
  `user_files.original_name`; `story_access_requests.requested_by`; `story_interest.user_id`;
  `offers.created_by`; `offer_messages.author_id`, `.note`, `.terms` (kept as the deal record).

## Screens (DESIGN-SYSTEM §11 gains a "Content" section; nothing existing moves)

**Writer door** (its own shell; the door switcher works for people with both personas):
- Sign-up (behind `signup.open`): email → code → name and pen name → My content (P1).
- Become a writer (a signed-in person): pen name, representation → the Content door.
- My content: the grid (status pill, format, title, logline, meter, interest), "Submit content".
- Story editor (new and edit): the fields; materials (upload, name, kind, Public/Gated, order, remove);
  Save draft, Publish; Withdraw (confirmed) for a published story.
- Story page (writer): the fields, meter, materials with their switch, access requests (Grant,
  Decline; Revoke once granted), "n companies interested", the offers banner.
- Offers: rows and pills, "needs your reply" first; the offer room (thread, banners, Decline,
  Counter, Accept, each confirmed).
- My profile: the shared profile with the writer's labels and stats; the pen name.

**Producer (Slate):** the "Content" item (internal people only) with its badge; Content page with
Discover and My offers tabs; the story page; Make an offer (six deal-type cards, exclusive, window,
terms, message); the deal room (Withdraw; Respond to counter = revise; Open project).

**Admin console:** Stories (search, status, writer's pen name); Unpublish with a reason.

New patterns: the completion meter, the deal-type cards, the deal thread, the materials row with its
access state. Phone: every screen at phone width, dialogs full screen, as the Slate's.

## API (outside the company group for the writer; inside it for the producer)

Writer (`auth`, `writer` middleware: an active writer profile; `X-Company` ignored):
- `POST /auth/signup`, `POST /auth/signup/verify` (flag `signup.open`; P1) · `POST /me/writer`,
  `GET|PATCH /me/writer`
- `GET|POST /me/stories`, `GET|PATCH /me/stories/{story}`, `POST /me/stories/{story}/publish`,
  `POST /me/stories/{story}/withdraw`
- `POST /me/stories/{story}/documents` (from a ready `story_document` upload), `PATCH|DELETE
  /me/stories/{story}/documents/{document}`, `GET …/{document}/link`
- `GET /me/stories/{story}/requests`, `POST /me/requests/{request}/grant|decline|revoke`
- `GET /me/offers`, `GET /me/offers/{offer}`, `POST /me/offers/{offer}/counter|accept|decline`
- `GET /me/content/counts` (the Offers badge)

Producer (`company` group; internal roles):
- `GET /content/stories` (q, format, genre, status, stage, language; cursor), `GET
  /content/stories/{story}`, `GET /content/stories/{story}/documents/{document}/link`
- `POST /content/stories/{story}/requests`
- `GET /content/offers`, `POST /content/stories/{story}/offers`, `GET /content/offers/{offer}`,
  `POST /content/offers/{offer}/revise|withdraw`, `GET /content/counts`

Admin: `GET /admin/stories`, `POST /admin/stories/{story}/unpublish`.

Limits (per person unless said): sign-up as the login codes; publish 20 a day; access requests 50 a
day per company; offers 20 a day per company; counters and revisions 30 an hour per offer side.
Answers: 404 for a story or offer the person may not see (never 403, as the Slate); 409 for a stale
state (`offer_not_open`, `story_not_available`, `offer_exists`).

## Sícala

- A third door value, `content` (I3 C7): `conversations.door`, `ToolContext::door()` from the route
  (writer routes = `content`), `Tool::doors()`. A writer's system prompt (the prototype's "writer's
  ally", N5293–5320, with our rules: perspective, not legal advice; never invent terms). The writer's
  Sícala sees only the writer's own stories, documents and offers (architecture §9).
- Writer tools: `content.my_stories` (read), `content.my_offers` (read, with threads),
  `content.propose_story_edit` (logline, tagline, concept, why now; a proposal the writer confirms),
  `content.propose_visibility` (a proposal), `content.open` (a story, the offers, an offer with the
  counter form filled; the writer sends it).
- Producer tools (company door, internal roles): `content.search_stories` (read: published stories,
  public fields, my company's offer on each), `content.open_story` (navigate),
  `content.request_access` (proposal), `content.make_offer` (proposal; owners and admins; P12).
- Cost: writers use the personal cap ($5 a month, platform key) as personal conversations do today.
- Tests use the fake client; the walk carries the real answers.

## Notifications (11 new types) and activity

`content_offer_received`, `content_offer_countered`, `content_offer_revised`,
`content_offer_accepted`, `content_offer_declined`, `content_offer_withdrawn`, `content_offer_frozen`,
`content_access_requested`, `content_access_granted`, `content_access_declined`,
`content_story_unpublished`. A writer's notification opens the Content door with no company (I3 C14).
Activity: the producer's acts in the company log; the writer's in the account log; an accept and the
writer's answers echoed into the producer's company log (the S7 echo); an admin unpublish in the
platform log.

## Translation keys

About 450 new keys, EN and ES: `content.*` (producer), `writer.*` (door, stories, offers),
`dealTypes.*`, `storyStages.*`, notification and activity texts, admin console. "Three doors" removed.

## Runs (one walk per run, at its end)

| Run | What | Parts (each landed and green on its own) | Walk |
|---|---|---|---|
| **1 — The writer's side and discovery** | Persona, sign-up and becoming a writer, the Content door shell and switcher, stories (draft, publish, edit, withdraw), materials (upload incl. video, public/gated), the producer's Discover and story page with public materials, admin unpublish | A: tables `writer_profiles`, `stories`, `story_documents`, the collection, tenancy rows, sign-up, door. B: the writer's screens. C: Discover, story page, admin | **about 40 minutes** (desktop English as a writer and as a producer, the phone in Spanish; the sign-up flow once locally with Mailpit, P1) |
| **2 — Access and deals** | Requests and grants, interest, offers (six types, exclusive, window, terms), the thread both ways, withdraw, decline, accept, frozen, deal → project, notifications, activity, the badges | A: the C tables, S10, X1, X2, X13, accept transaction and its concurrency tests. B: producer screens. C: writer screens | **about 50 minutes** (two browsers side by side: a writer and two producer companies competing for one story) |
| **3 — Sícala in both doors** | The writer's door, prompt and tools; the producer's marketplace tools; proposals | A: the door value, the prompt, read tools. B: proposals | **about 25 minutes** (real answers in English and Spanish) |

Each run ends: the 19-gate board, its review, break-reverts, then the walk, then push and deploy on
Pedram's go. A staging writer for the walks: `writer:create` (a command, P1), never the seed.

## Tests and break-reverts (by name)

- Run 1: `WriterPersonaTest`, `SignupTest` (flag off: 404; one answer whether the email exists or not;
  the account made only on a valid code; the fixed code never creates one), `StoryLifecycleTest`,
  `StoryDocumentsTest`, `DiscoverTest` (drafts and withdrawn never listed; full-text; filters; an
  external refused), `StoryMaterialsTest` (X13), `AdminStoriesTest`, `ContentArchTest` (only the
  named files read across tenants). Break-reverts: a draft listed; a gated material linked without a
  grant; the sign-up making an account before the code; an external seeing Discover.
- Run 2: `AccessRequestsTest`, `OffersTest` (owners and admins only; one open offer per company and
  story; terms limits), `OfferThreadTest` (who may answer at each state), `AcceptTest` (one
  transaction; frozen; the project; idempotent), `WriterOffersIsolationTest` (X1),
  `WriterRequestsIsolationTest` (X2), `WriterSetterTest` (S10), concurrency
  `ConcurrentAcceptTest` (two exclusive accepts on one story: one wins; accept against withdraw: one
  wins), `ContentNotificationsTest`. Break-reverts: a member making an offer; a frozen offer
  answerable; an exclusive accept leaving another offer open; the writer's setter writing a row of
  another story; the accept without the story lock (the concurrency test fails).
- Run 3: `SicalaContentToolsTest` (doors: writer tools never offered in a company, producer tools
  never in the writer door; proposals only; a writer's Sícala never reads company data).
  Break-revert: a writer tool offered in the company door.
- Web: specs per screen; e2e `content-writer.spec.ts`, `content-deal.spec.ts` (desktop EN, phone ES).

## What it does not do yet (tech-debt rows at the close)

Option lapse and reopening (P6); watermarks and NDAs (P4); co-writers (`story_co_writers`); a story
limited to chosen companies (03 Q3); format licensing as a kind (I1 U22); web search (TD-068, P12);
writer messages and feed posts (phase 5); a per-writer storage quota (a fixed cap per writer instead,
P4); export and erasure (TD-042, P13).

## Deploy-log entry (draft, per run)

`staging — <date> — PENDING (P4 run n)`: migrations (new tables; `add_story_id_to_projects`,
`add_original_name_to_user_files`, structure only); `feature:set signup.open on` on staging (run 1,
dry run, real run, read back; Clearance P1); the smoke checks.

## Plan questions (P1–P14), each with a recommendation

**P1 — Writer sign-up, and signing in on staging.**
A) Open sign-up behind `signup.open` (exists, off): email → code → account made only after the code,
one answer whether the email is known or not; a signed-in person adds the writer persona from their
profile. On staging (no mail, R4) the flag stays off and walk writers are made with a new command
`writer:create --email= --pen-name= [--dry-run]`; they sign in with the fixed code as everyone does.
The sign-up flow is proven locally (Mailpit) and in e2e. B) Invitation only (a writer is invited by a
platform admin). C) Let the fixed code complete a sign-up on staging. **Recommend A** (03 Q1's
default; C would let the fixed code create accounts, which FixedCode refuses by design).

**P2 — One person as both writer and company member.**
One account, two personas (architecture §7); the door switcher shows Slate and Content; the writer's
routes ignore `X-Company`, so the doors never mix. A person may never request access to, or make an
offer on, a story they wrote, whatever company they act for; their colleagues may. **Recommend this.**

**P3 — What a story is.**
A) The prototype's "content": one record per work with format and genre from the Slate's fixed
lists (`series`, `film`, `vertical`, `reality`, `docuseries`, `docufollow`, `documentary`, `other`;
one genre code), so a deal maps cleanly to a project; the prototype's "Reality · Competition" style
sub-kinds become genre `other`. Statuses: draft, available, negotiating, optioned, withdrawn; the
writer may edit while not optioned. No co-writers, no format licensing (TD rows). B) Free-text
format and genre as the prototype. **Recommend A.**

**P4 — Public and gated materials, watermark, NDA.**
A) Public: any internal person of any company opens it. Gated: when the writer grants the company's
request (whole story, as the prototype), or the company holds an accepted deal. The writer can
decline a request and revoke a grant. Opening is a 60-second link (inline for PDF and images; video
in the browser's player). A request carries a fixed confidentiality acknowledgement the requester
ticks (recorded with the time). No watermark and no NDA document in phase 4 (TD). Per-writer storage:
a fixed cap (2 GB, video counted) until a quota design. B) Add a per-viewer watermark on PDFs
(server-side rendering; heavy). C) No acknowledgement. **Recommend A.**

**P5 — Discovery.**
Published stories (`available`, `negotiating`, `optioned`) are visible to every company's internal
people (03 Q3); drafts and withdrawn never. Full-text search (Postgres, the `simple` configuration
with `unaccent`, so English and Spanish both work) over title, logline, tagline, concept and the
pen name; filters format, genre, status, production stage, language; newest first; cursor pages.
Interest: one row per company, written when it first requests access or makes an offer; the writer
sees "n companies interested" (no names until they request). No explicit "interested" button (not in
the prototype). **Recommend this.**

**P6 — Offers, the six deal types, frozen competing offers.**
Types as 03 (`option`, `buyout`, `shopping`, `development`, `writing_fee`, `profit_share`; labels as
the prototype). Exclusive yes/no, window 1–36 months, terms as label/value text (at most 10; no
amounts parsed: payment is outside Prodmee). One open offer per company and story. No drafts.
On an **exclusive** accept the story is `optioned` and every other open offer becomes **`frozen`**:
kept, read-only, shown to both sides as "Paused: the story is under option elsewhere", its company
told. On a **non-exclusive** accept the story stays open (`negotiating` while other offers are open)
and others may still offer (the prototype's U11 contradiction resolved). The window is shown with its
end date; **no automatic lapse in phase 4**: frozen offers stay frozen (a TD row for the lapse and
the reopening). **Recommend this.**

**P7 — Who in a company makes, counters and accepts.**
A) Owners and admins make, revise and withdraw offers; every internal person browses, requests
access and reads the company's offers and threads. Only the writer accepts or declines (as the
prototype); the producer answers a counter by revising (a "Use these terms" button fills the
revision with the counter's terms). B) Any member makes offers (the prototype, U12). C) A, plus a
"deal makers" setting per company. **Recommend A** (an offer commits the company).

**P8 — Deal → project.**
On accept, in the producer's company: title, logline, tagline, concept, why now, references,
language, format and genre copied; stage `development` (the prototype); `origin = content`;
`story_id`; no budget tier (the prototype's fixed "$1–3M" is not carried); notes "From Prodmee
Content · deal with <pen name> (<deal type>)". On the project: the offer's author if still an active
internal person, otherwise the company's owners. Materials are not copied: the company keeps opening
them through the accepted deal. Idempotent through `offers.project_id`. **Recommend this.**

**P9 — Prodmee's role.**
None in the deal: no fees, no escrow, no signatures, no contract templates. Both sides see "Signature
and payment happen outside Prodmee" (the prototype's copy). The thread is kept as the timestamped
record of what was offered and accepted. **Recommend this.**

**P10 — Moderation.**
No review before publishing (the prototype). A platform admin can unpublish a story from the console
with a reason: it becomes `withdrawn` (`withdrawn_by` the admin), the writer is told with the reason;
its open offers become `frozen` (a `freeze` message, "Unpublished by Prodmee") and their companies
are told; an accepted deal and its project are untouched. A "report" button for producers waits
(TD). **Recommend this.**

**P11 — Notifications now, social later.**
The existing bell and email preferences carry the 11 types now (phase 1 infrastructure); writer
notifications open the Content door. Direct messages, a plain message in the thread and feed posts
("new story published") are phase 5. **Recommend this.**

**P12 — Sícala's tools and web search.**
As listed above: reads and proposals in both doors, the writer's Sícala sees only the writer's own
records, `content.make_offer` as a proposal only for owners and admins (the architecture's named
tool; the prototype only navigated). Web search: **not in phase 4**: it would send unpublished story
text to a search and spend a writer's $5 cap; TD-068's trigger moves to "Pedram asks for it".
**Recommend this.**

**P13 — Export and erasure.**
The pii-map rows are written; the rules stand (a deleted writer's stories withdrawn and anonymised,
deals kept with "Deleted user"). The account export and erasure command is not built in phase 4:
TD-042 stays open with its trigger (PHASES §8: "account export and erasure working"). A writer can
withdraw a story and delete its materials themselves. **Recommend this.**

**P14 — Languages.**
The interface in English and Spanish, as every screen. A story's language is one ISO 639-1 code
from the profile's language list (default the person's interface language). Search works across
both (P5). Sícala answers in the person's language. No translation of stories. **Recommend this.**
