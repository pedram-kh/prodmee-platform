# P4 run 2 — Access and deals, with the run 1 walk fixes (review)

Status: **Closed**: deployed to staging and walked (Pedram, 2026-12-07: steps 1–17 done, fine; findings V1–V4, fixed in run 3) · Branch `chunk/p4-run2` · Plan `P4-plan.md` (Mode A; Clearance 2026-12-06:
P1–P14 = A, conditions Q1–Q6) · Pedram's "P4 RUN 2 — BUILD NOW" (2026-12-06) is the go for the deploy.

PROD-DATA RISK: none, as cleared. Four new company-owned tables (`story_access_requests`,
`story_interest`, `offers`, `offer_messages`) and the nullable `projects.story_id`; no existing row is
written. The walk fixes are screen changes only.

## What we built and why

A producer company's people ask a writer for a story's gated materials (with the confidentiality note
ticked); the writer grants, declines or later revokes, per company and for the whole story. Owners and
admins make offers of six kinds (exclusive or not, a window of 1–36 months, terms as label and value,
a message); the two sides negotiate in one thread (offer, counter, revised, accept, decline,
withdraw). When the writer accepts, the story becomes a development project in the producer's Slate,
and on an exclusive accept every other open offer on the story is paused (kept, shown, withdrawable).
Each step tells the other side (bell and email) and is logged. Plus the three findings of Pedram's
run 1 walk: back buttons on the story pages (W1), Clear and "N shown" in Discover (W2), and the admin
console's sections in the left menu (W3).

### PROTOTYPE COVERAGE (as built)

| # | What | Prototype (vJul23, N lines) | As built |
|---|---|---|---|
| 6 | Writer story page | **Partly** N5169–5187 | Run 1's page gains the access requests (Grant; Decline and Revoke added), "n companies interested", and this story's offers |
| 8 | Content in the Slate | **In the prototype** N1598–1599 | The badge counts offers waiting for the company |
| 10 | Producer story page | **In the prototype** N4921–4943 | Materials Public / Unlocked / Requested / Request access; the under-option banner; Make an offer / View your offer / Open deal |
| 11 | Access requests and grants | **Partly** N4914–4920, N5168 | Per company and story, the confidentiality note required; Decline and Revoke added |
| 12 | Interest | **Partly** N4918, N4987 | One row per company, written by a request or an offer; the writer sees a count, never which |
| 13 | Make an offer | **In the prototype** N4946–4990 | Six deal types, exclusive, window 1–36, terms, message, the banner |
| 14 | My offers (producer) | **In the prototype** N4993–5010 | Rows and pills, the company's turn first |
| 15 | Deal room (producer) | **In the prototype** N5011–5059 | Thread, banners, Withdraw, Respond to counter, Open project |
| 16 | Writer's offers and offer room | **In the prototype** N5226–5290 | Decline, Counter, Accept (each confirmed), the banners |
| 17 | Frozen competing offers | **Partly** N5257, N5272 | The prototype declines them; as planned they pause (`frozen`), keep their earlier state, and stay withdrawable |
| 18 | Deal → Slate project | **Partly** N4801–4820 | Copied fields, `origin = content`, `proprietary`, linked to the story; the first person is the offer's author, else the first active owner |
| 22 | Notifications | **Not in the prototype** | The 10 deal and access types (11 with run 1's unpublished) |
| W1 | Back on the story pages | **Not in the prototype** (walk finding) | "Back to My content" (writer), "Back to Content" (producer, to Discover with the search and filters kept in the address), as the project page's "Back to board" |
| W2 | Discover: Clear, "N shown" | **Not in the prototype** (walk finding) | As the Slate board has them, the same pieces |
| W3 | Admin sections in the left menu | **Not in the prototype** (walk finding) | Six items under "Admin" for platform admins; the tab row removed; the addresses kept; Approved move in DESIGN-SYSTEM §12 |

## What shipped

| Commit | What |
|---|---|
| `9ae707e` | Run 1's walk and CH-011's look list recorded and closed |
| `2097d10` | tenancy.md v3.4 before the code (S10's uses and files, S6, X1, X2, new X14) |
| `62331dd` | Part A: the API |
| `1aacd5f` | Two tests sharpened by the break-reverts (BR2, BR5) |
| `856dcd0` | Parts B and C, W1–W3: the screens; the spec's thread typing fixed at the source |
| | Docs |

### The API (part A)

- **Tables** (structure only): `story_access_requests` (status check; one live request per company and
  story, a partial unique over pending and granted; `acknowledged_at` required), `story_interest`
  (unique per company and story), `offers` (six deal types, `term_months` 1–36, `terms` jsonb, six
  statuses, `frozen_from`, `frozen_reason`, `frozen_by_offer_id`, `accepted_at`, `project_id` with a
  composite key to the company's project; one live offer per company and story), `offer_messages`
  (`side` producer, writer or prodmee; `kind` offer, counter, revised, accept, decline, withdraw,
  freeze, resume; cascade with its offer), `projects.story_id` (nullable, restrict).
- **Producer** (company group): request access (the note must be ticked; 50 a day per company; never
  on a story you wrote; one live request), make an offer (owners and admins; 20 a day; never on an
  optioned story, never a second live one), revise on its turn, withdraw (open or paused), the
  company's offers and their threads, `GET /content/counts`. The story page answers with the company's
  access, offer and what the person may do. Externals and partner companies: 403 on every route.
- **Writer** (no company): a story's requests (grant, decline, revoke), the offers on their stories
  (counter, accept, decline), `GET /me/content/counts`. 30 answers an hour per offer and side.
- **Setter S10** (`CurrentCompany::asWriter`): role `writer`, no membership; only the deal tables
  (`offers`, `offer_messages`, `story_access_requests`, `projects`, `project_members`,
  `company_activity`), only rows of the setter's one story, at most one new project and people only on
  it; nothing nests in it, no other setter inside it. It is checked on every model write and every
  bulk write.
- **The accept** (Q1): one transaction; the story row is locked first (every deal write takes the same
  order: the story, then the offer), the offer re-read through X1 and checked (still the writer's
  turn, still on this story, the story still open), then S10 in the offer's company only: the offer
  accepted, one project (the story's fields as data; `development`, origin `content`, `proprietary`,
  its `story_id`), its one person, the activity rows. Exclusive: the story becomes optioned and every
  other open offer is paused, each in its own company's S10. Two accepts at once: the second waits on
  the story lock, then finds the story optioned and is refused (`ConcurrentAcceptTest`, two real
  processes).
- **Paused offers (Q2):** an exclusive accept pauses with reason `optioned`; Prodmee's unpublish pauses
  with `unpublished` and its republish returns those offers to their earlier state; the writer's
  withdraw pauses with `withdrawn` and publishing again returns them. Offers paused by an exclusive deal
  stay paused through a withdraw and a new publish. A paused offer never takes the writer's answer; its
  company may always withdraw it.
- **Gated links (Q4):** run 1's X13 check now also opens a gated material when the company holds a
  granted request or an accepted deal; it is read on every link request (60 seconds), so a revoke stops
  new links at once (`AccessRequestsTest`).
- **Who (Q5):** requests by a company's owners, admins and members; offers by owners and admins only;
  never an external, a partner company or a suspended company (`OffersTest`, `AccessRequestsTest`).
- **Notifications:** 10 new types (11 with `content_story_unpublished`), bell and email, English and
  Spanish; a revoke sends none (the company sees "Request access" again). **Activity:** the
  producer's acts in the company log; the writer's in the account log, echoed into the company's.

### The screens (parts B and C) and W1–W3

As DESIGN-SYSTEM §11 "Content: access and deals" describes. Built by a builder subagent from a brief
(`run2-web-brief.md`, outside the repository), checked and committed by me.

- **The spec, fixed at the source** (found while building the screens; the web had a temporary cast,
  now removed): a thread message's `terms` were typed a string and its `author`, `note` and `reason`
  never null (a typed `OfferThreadItemView` now); the thread was typed never null (null outside the
  room); an accept's or a decline's `terms` was required (now optional; the web sends only the note);
  four routes did not say they answer 404 (`v1.content.offers.show`, `v1.me.offers.show`,
  `v1.me.stories.requests`, `v1.me.requests.answer`; `@throws` on each).
- **Existing web specs changed (W3, new fields):** `admin.spec.ts` (the tab-row tests become "no tab
  row" and "a direct `/admin/flags` still asks for the second factor"), `adminStories.spec.ts` (the
  tab test id becomes `admin-open`), `AppShell.spec.ts` (the Admin heading and items, the Content
  badge, the writer's Offers item), `writer.spec.ts` and `discover.spec.ts` (the new client exports in
  their mocks), `activityText.spec.ts`, `notificationTarget.spec.ts`. e2e: `admin.spec.ts` clicks the
  menu items instead of the tabs; `content-writer.spec.ts` expects the filters in the story's address
  (W1) and a gated material's Request access button for a producer (it showed a locked text in run 1).
- **One e2e failure during the build, explained:** `content-writer` failed in both projects once
  (run `2026-12-06T23-26-59-819Z`): its Discover search for `Story <project> <run>` also found the
  new spec's story, titled `Deal story <project> <run>`. The new spec's title is now `Accord …`; then
  9 passed, 1 skipped (admin on the phone, desktop only by design). No product fault.
- **Copy to look at on the walk:** the producer's under-option note keeps the prototype's words, "It
  reopens if the option lapses." Nothing lapses by itself yet (TD-111): it reopens when the writer
  withdraws and publishes again.
- The activity texts name the event, not its subject's title (as run 1's story events).
- **Found by the board (`e2e:dev`), not fixed in run 2:** a development-only Vue warning from the
  design system's `PmInput` with `type="number"` (the offer's window): TD-112.

### When an exclusive deal ends (Q2)

Signature, payment and the deal's end happen outside Prodmee. When it ends, the writer withdraws the
story (offers still open are paused with reason `withdrawn`) and publishes it again; the offers paused
by the deal (`optioned`) stay paused and their companies can withdraw them; the companies then make new
offers. Or the writer asks Prodmee to release it. The automatic lapse is TD-111.

### Deviations and findings

- **Tenancy amended before the code (tenancy.md v3.4, `2097d10`):** Prodmee's unpublish and
  republish, and the writer's withdraw and publish, pause and resume offers in other companies. The
  console reads the offers through new row **X14** and writes them through S6 (`runAs`); the writer's
  through S10, one company at a time.
- **Columns added to 03 §9:** `offers.frozen_reason` (why an offer is paused: the resume needs it),
  `offer_messages.kind = resume` and `side = prodmee` (Prodmee's pause and resume are in the thread).
- **The project's first person** (P8): the offer's author while an active owner, admin or member, else
  the company's first active owner; one person.
- **The producer's story page does not show the interest count** (the writer's privacy; the writer
  sees it).
- **The deal project's note** ("From Prodmee Content · deal with … (…)") is in the writer's request
  language.
- **A paused writer** (`writer_profiles.status = paused`) can still answer offers on their stories.
- **pii-map:** the plan's wording "company membership id" for `requested_by` and `created_by` was
  wrong: the columns hold account ids (set null on deletion). Corrected; the new columns are all
  registered.
- **Contract changes (explained in each test):** `ContentArchTest` (the deal tables are company-owned;
  the current-company readers are ModerateStories, WriterWrite, DiscoverController,
  ProducerDealsController and StoryMaterials; the producer has 10 routes), `ActivityArchTest` and
  `OnProjectArchTest` (CurrentCompany names `company_activity`, `projects` and `project_members` in
  S10's list of tables a deal may write; it reads neither).
- An artisan `route:list` was run once in the worktree without `PRODMEE_ENVIRONMENT_FILE`. It is
  read-only and the worktree has no `api/.env`, so nothing was read; recorded here as CLAUDE.md §8
  asks.

## Tests and break-reverts

- API: `AccessRequestsTest` (5), `OffersTest`, `OfferThreadTest` (4), `AcceptTest` (5),
  `WriterOffersIsolationTest` (X1, 3), `WriterRequestsIsolationTest` (X2, 2), `WriterSetterTest` (S10,
  6), `ModerationOffersTest` (X14, 4), `ContentNotificationsTest` (3), `ConcurrentAcceptTest` (2, two
  processes; 5 of 5 repeats).
- The full API suite: 1666 passed (before the two sharpened tests).
- Web: `deals.spec.ts` (18, the producer's side), `writerDeals.spec.ts` (12, the writer's), Discover's
  W1 and W2 (4), the admin menu and the direct-address second-factor test (W3), notification targets
  and activity texts for the new types; the web suite 585 passed.
- e2e: `content-deal.spec.ts` (desktop English, phone Spanish): a writer publishes with a gated
  material; producer A asks, the writer grants, A opens it; A makes an exclusive offer, B another; the
  writer counters A, A revises, the writer accepts; B's offer shows Paused; A's deal room shows Deal
  active and Open project lands on the Slate project.
- Break-reverts BR1–BR8, all caught (two after a second attempt, explained): `P4-run2-break-reverts.md`.

## Gate board

`P4-run2-gate-board.txt`: **19 of 19** at `856dcd0` (every gate `exit=0`; the API suite 1666 passed;
the web suite 585; end to end 75 passed in each language order, 18.2 and 18.7 minutes; the image
smoke test ran the five migrations). Full logs in `.gate-board/2026-12-06T23-35-48Z` (local). The
`e2e:dev` gate logged TD-112's development warning twice.

## Screenshots

`P4-run2-screenshots/` (from the board's run; desktop English, phone Spanish): `p4r2-back` (W1),
`p4r2-discover-clear` (W2), `p4r2-producer-story`, `p4r2-make-offer`, `p4r2-deal-room`,
`p4r2-writer-requests`, `p4r2-writer-offers`, `p4r2-offer-room`; desktop only `p4r2-admin-menu`
(W3; the console is driven on desktop).

## CI, main, deploy

- CI green at `09c25fa`: https://github.com/pedram-kh/prodmee-platform/actions/runs/47721605693 (api,
  web, contract, image, e2e, terraform).
- `main` through the guard: `scripts/fast-forward-main.sh 09c25faa8381196709f241d51d605d898097d74d` →
  "CI run 47721605693 at 09c25faa8381196709f241d51d605d898097d74d: success. Fast-forwarding main."
  (`0b845d8..09c25fa`); the main checkout `git fetch origin main:main`: `0 0`.
- Deployed: https://github.com/pedram-kh/prodmee-platform/actions/runs/47725317135, revision 14, the
  five migrations (57.50, 21.14, 48.43, 27.39, 9.57 ms), 12 of 12 smoke checks. Never the seed.

## The walk: done (Pedram, 2026-12-07)

Steps 1–17 on staging, all fine. Run 3 is cleared to land once these findings are in (built on
`chunk/p4-run3` with run 3, one board, one deploy):

- **V1** Acceptance is green: "Grant" (an access request) and the writer's "Accept" (an offer) use the
  Success button; Decline, Revoke and Withdraw keep their variants. DESIGN-SYSTEM §6: Success becomes
  "acceptance actions" (yes votes, Intake complete, Send to committee, Grant access, Accept offer);
  still at most one filled primary per page.
- **V2** The offer form: "Exclusive" and "Window (months)" on one line on desktop, labels and controls
  aligned, the hint below not pushing either; stacked on a phone. The Counter and Revise forms checked
  for the same fault.
- **V3** A paused offer's note must not promise what does not exist: "It reopens if the option lapses"
  is replaced with wording true today (EN and ES). TD-111 keeps the automatic lapse.
- **V4** Content lists managed by the platform admin: a new Admin section "Content lists" for the
  formats and genres writers choose from (add, rename EN/ES, reorder, hide; nothing deleted); Discover's
  filters show the visible ones plus any in use; a company's own lists (C7) unchanged; a deal project
  takes a Slate built-in code, else leaves the field empty and writes the story's value into the
  project's notes; S10's tables do not grow.

## The walk list (about 50 minutes; staging https://dzcir7kfa8py8.cloudfront.net)

Two or three browsers side by side. Accounts (`docs/runbooks/staging.md`, all `@example.test`, the
fixed code): **Olivia** (owner, Lumen Pictures), **Leo** (member, Lumen), **Eva** (external, Lumen),
**Nora** (owner, Northlight Studio, Spanish); the writer is the one you signed up in run 1's walk (or
sign up a new one). The console step is yours as platform admin.

Left out because a test proves them: two accepts at once (one wins, `ConcurrentAcceptTest`); the
writer's setter touching another story or another company (`WriterSetterTest`, BR4, BR6); another
writer's offers and requests (X1, X2 isolation tests); a gated link without a grant or after a revoke
(`AccessRequestsTest`, BR7); a partner or suspended company, a member making an offer by the API
(`OffersTest`, BR1); the rate limits; a paused offer answered by the writer (BR2); the admin second
factor on a section's direct address (BR8).

**Writer (desktop, English)**
1. Publish a story with one Public and one Gated material (or use run 1's). My content shows the card.

**Producer A: Olivia (desktop, English)**
2. **W2:** Content → Discover: search and set two filters; "N shown" counts; **Clear** resets the
   search and every filter.
3. Search again with a filter, open the story; **W1:** "Back to Content" returns to Discover with the
   search and filters still set. Open the story again.
4. The Gated row: **Request access** → the confidentiality note must be ticked → Requested.

**Writer**
5. The story page: Access requests shows Lumen, Olivia, when, the note ticked; "1 company interested".
   **Grant** (confirmed). **W1:** "Back to My content".

**Olivia**
6. The Gated material now opens (Unlocked). **Make an offer**: pick Option, Exclusive yes, 12 months,
   two terms, a message; the banner says signature and payment happen outside Prodmee. You land in
   the deal room: Awaiting writer.

**Producer B: Nora (phone or a third browser, Spanish)**
7. Same story: Request access shows (Lumen's grant is not hers). Make an offer (Buyout, not
   exclusive). Leo (member, Lumen) sees no Make an offer and the hint; Eva (external) has no Content.

**Writer**
8. The bell tells you of both offers; the Offers item's badge says 2. Open Lumen's: thread, the
   exclusive banner. **Counter** with changed terms and a note.

**Olivia**
9. The Content badge; My offers: "Counter received" first. **Respond to counter**: "Use these terms",
   change one, send.

**Writer**
10. **Accept** (confirmed). The offer shows accepted; the story is Optioned; "2 companies interested".

**Olivia**
11. The deal room: Deal active; **Open project** lands on a Development project in the Slate with the
    story's fields and the note "From Prodmee Content · deal with …".

**Nora**
12. The bell: her offer is paused; My offers shows Paused with the reason; the story page shows the
    under-option note (look at its words: "It reopens if the option lapses", TD-111). **Withdraw** the
    paused offer: it is withdrawn.

**Writer**
13. On another story with an open offer, **Revoke** a grant (no notice is sent: the company sees
    Request access again) and **Decline** an offer (confirmed, a note).

**Platform admin (you)**
14. **W3:** the left menu has "Admin" with Companies, Users, Usage, Flags, Activity, Stories; no tab
    row on the pages; each opens at its old address (`/admin/flags` typed in works too); on the
    phone's menu drawer the same items.

**Phone, Spanish**
15. Nora's deal room and the writer's offer room on the phone: the thread, the banners and the buttons
    fit; **W1** back buttons on both story pages.
