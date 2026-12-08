# P4 walk fixes (Z1–Z6), then phase 4 closes: plan

Status: **Cleared as briefed** (Pedram, 2026-12-08: "P4 run 3 — Pedram's walk (2026-12-08): fixes, then
phase 4 closes"; that message is also the deploy "go"). Branch `chunk/p4-walk-fixes`, from `main`
`b164d57`. Mode A. One board, one deploy.

## What we are building and why

### PROTOTYPE COVERAGE

| # | Feature | Prototype (`docs/reference/prodmee-6doors_vJul23hh.html`) | As built here |
|---|---|---|---|
| Z1 | Admin as one nav item that opens its seven sections | **Not in the prototype** (it has no platform console) | Run 2's W3 heading becomes a normal item (Home's size and style, the shield, a chevron) that expands and collapses the seven sections as indented sub-items. A reusable nav piece (`NavGroup.vue`), in the sidebar and the phone drawer |
| Z2 | Materials on a new story | **Partly**: the submit form's materials, N5197–5214 | The prototype shows the materials box on the submit form from the start; ours showed "save the draft first". Now the upload is there from the start; choosing a file saves the draft first (a title is enough), then uploads |
| Z3 | One access request for all gated materials | **Partly**: `ctRequestAccess`, N4914–4920 | Same request (P4 = A, the whole story). The per-row "Request access" buttons become one "Request access to gated materials" for the section; each gated row shows its lock. The dialog says the request covers every gated material |
| Z4 | No offer on an optioned story; no second offer from a company with an accepted deal | **Partly**: the prototype hides "make an offer" on an optioned story | Both rules are already in the action (`ManageOffers::make`: 409 `story_not_available`, 409 `offer_exists`). Sícala's tool now refuses before a card, with a clear reason; the missing API test for (b) is added |
| Z5 | The writer's Sícala suggestions | **Partly**: N5292–5373 (the writer's ally) | The empty state in the Content door suggests the writer's own questions; its subtitle fits the door |
| Z6 | Proof screenshots | — | A paused offer's note (V3 wording); the writer's Sícala proposing a logline (old and new) |

### Z4: the finding on staging (read-only, before any code)

Read from the API's CloudWatch log (`/prodmee-staging/api`, the last three days) on 2026-12-08:

- One Sícala offer attempt: run `01a25313-f990-72a7-aef0-62176ef16e29`, conversation `01a2530e…`,
  company `01a22232-506b…`. `tool_proposed` 00:35:47 UTC, `tool_confirmed` 00:35:51, **`tool_failed`
  00:35:51**. No `content_make_offer` run was executed on staging. **Sícala made no offer**; the action
  refused it at confirmation.
- The log has no reason and no offer rows. The reason (`story_not_available` = optioned, or
  `offer_exists` = the same company already has an open or accepted offer) is in the tool run's row,
  and the story's offers are in the database. Neither can be read from here without a database read.
- The code: both rules hold in the action, in every path (`ManageOffers::make`, used by the form's
  route and by Sícala's tool, `MakeOfferTool::run`). An optioned story → 409 `story_not_available`
  (tested: `AcceptTest` "exclusive…", `OffersTest` "never on … an optioned one (409)"). An open or
  accepted offer from the same company → 409 `offer_exists` (the open case tested; **the accepted case
  was not**). What was wrong: Sícala's `authorize()` did not check either rule, so a card was shown
  and refused only at Confirm.
- **Z4-R, a read-only staging report** (to finish the finding after the deploy): `staging:offer-report
  --run=<id>` prints the tool run's status and error code, the story's status, and each offer on that
  story: status, exclusive, deal type, made by the run's company (yes/no), when. Ids, codes and dates only; no names, terms or notes. Staging only (refused
  elsewhere; built so, see the review). Run once as a one-off task after the deploy (like `staging:smoke-auth`); it writes
  nothing. It reads across companies (one story's offers): listed in `docs/security/tenancy.md` before
  the code.

### What changes

- **Z1.** `NavGroup.vue` (new, `shared/layout`): a button styled as `.nav__item` (icon, label, chevron),
  `aria-expanded`, `aria-controls` on its list of sub-items (indented); opens by itself when the route
  is inside it; its open state stored in `localStorage` under a key (read and written in try/catch).
  NavMenu uses it for Admin. The drawer uses the same NavMenu.
- **Z2.** The editor always shows `StoryMaterials`. Without a story it shows the empty list and the
  upload; choosing a file calls the editor's `ensureStory()`: no title → the title field is marked
  ("Add a title to save the draft before uploading") and nothing uploads; otherwise the draft is saved
  (the same `store()`; the route becomes the edit route) and the file uploads to it. A server refusal
  of the draft shows as today and nothing uploads.
- **Z3.** Producer story page: rows of locked gated materials show a lock badge; one section button
  "Request access to gated materials" (or the "Requested" badge) under the list. The dialog's text
  names every gated material of the story. EN and ES.
- **Z4.** `MakeOfferTool::authorize()` refuses an optioned (or otherwise unavailable) story
  (`story_not_available`), the person's own story (`own_story`), and a story where the current company
  already has an open or accepted offer (`offer_exists`), before a card and again at confirm. The
  description tells Sícala to say why plainly. `content_request_access` is unchanged. The action stays
  the only place that enforces it for the form and the API.
- **Z5.** `SicalaPanel`: in the Content door the suggestions are "What offers do I have?", "Which of my
  stories are published?", "Tighten my logline"; the subtitle "AI · Stories · Offers · Ask". EN, ES.

PROD-DATA RISK: **none**. No migration; no row written; screens, one refusal before a card, wording, and a
read-only report.

## Sub-steps (each green on its own)

1. Docs first: tenancy.md (Z4-R's read). Then Z4 (API): the tool's checks, tests, the report command.
2. Z1: `NavGroup.vue`, NavMenu, specs; DESIGN-SYSTEM §11.
3. Z2, Z3, Z5 (web), specs, e2e changes.
4. Break-reverts; Z6 and Z1–Z5 screenshots; the board.

## Tests and break-reverts

- API `OffersTest`: "a company with an accepted deal makes no new offer on that story (409), another
  company may (not exclusive)". `SicalaContentToolsTest`: "the offer tool refuses an optioned story and
  a second offer from the same company before a card". `StagingOfferReportTest`: prints codes only,
  refused outside staging and testing.
- Web: `NavGroup.spec.ts` (opens on an admin route, remembers, aria-expanded, keyboard, storage
  failure); `storyEditor.spec.ts` (Z2 both paths); `ProducerStoryPage` (Z3: one button, no per-row
  buttons); `SicalaPanel.spec.ts` (Z5: no company suggestion in the Content door).
- e2e: `admin.spec.ts` (the group), `content-deal.spec.ts` and `content-run3.spec.ts` (the one access
  button, by ruling), a new-story upload in `content-run3.spec.ts`, the Z6 shots.
- Break-reverts: BR1 the tool's optioned check removed; BR2 its same-company check removed; BR3 the
  action's accepted check removed (`[...open()]` only); BR4 NavGroup's auto-open removed; BR5 Z2's title
  check removed; BR6 the Content door's suggestions back to the company's.

## New translation keys

`shell.nav.adminToggle`, `content.editor.titleFirst`, `content.access.requestAll`,
`content.access.requestedAll`, `content.access.dialogText` (changed), `sicala.empty.examples.offers`,
`.published`, `.logline`, `sicala.subtitleContent`.

## Plan questions

None open: the brief decides each point.

## Deploy-log entry (draft)

staging — 2026-12-08 — PENDING (P4 walk fixes Z1–Z5). Range `b164d57` → the board's commit. Migrations:
none. Commands: `staging:offer-report --run=01a25313-f990-72a7-aef0-62176ef16e29` (read-only) after the
smoke checks. Flags: none.
