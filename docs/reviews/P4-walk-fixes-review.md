# P4 walk fixes (Z1–Z6) — review

Status: **on staging; phase 4 closed** (Pedram's short look at Z1, Z2, Z4: done, fine, 2026-12-08). Branch `chunk/p4-walk-fixes` from `main` `b164d57`.
Cleared: Pedram's "P4 run 3 — Pedram's walk (2026-12-08): fixes, then phase 4 closes" (2026-12-08; also
the deploy "go"). Plan: `P4-walk-fixes-plan.md`. Mode A. PROD-DATA RISK: **none** (no migration, no row
written; screens, one refusal before a card, wording, a read-only report).

## Z4 first: the offer on a story with an accepted deal

**What happened on staging (read-only).** From the API's CloudWatch log (`/prodmee-staging/api`, read
2026-12-08): Pedram's one Sícala offer attempt, run `01a25313-f990-72a7-aef0-62176ef16e29` (company
`01a22232-506b…`), was proposed at 00:35:47 UTC, confirmed at 00:35:51 and **failed** at 00:35:51.
There is no `content_make_offer` run that executed on staging. **Sícala made no offer; the action
refused it.** The log does not carry the reason; `staging:offer-report` (read-only, tenancy X15) read
it after the deploy (one-off task, exit 0; codes and ids only):

```
run: tool=content_make_offer status=failed error=story_not_available at=2026-12-08 00:35:47
story: id=01a24d18-99c9-73a4-ab7d-eaefb4894398 status=optioned
offers: 2
offer: id=01a24ebd-a956-70f0-96dc-5e1a47a3a427 status=accepted exclusive=yes deal=option this_company=yes at=2026-12-07 04:23:02
offer: id=01a24ec3-9b92-73e5-9a27-a1eac0daf0d3 status=withdrawn exclusive=yes deal=buyout this_company=no at=2026-12-07 04:29:31
```

**The case:** the accepted offer **was exclusive** (the story is optioned), and the new offer **was from
the same company** that holds the deal. Both rules applied; the action refused it under (a),
`story_not_available`, before (b) was reached. No new offer exists on the story.

**Was rule (a) broken?** No. Both rules were already in the one action every path uses
(`ManageOffers::make`, behind the form's route and Sícala's tool):
- (a) an optioned story: 409 `story_not_available` (tests since run 2: `AcceptTest` "exclusive…",
  `OffersTest` "never on … an optioned one (409)");
- (b) the same company's open or accepted offer: 409 `offer_exists`, held twice, by the action's check
  and by the database's partial unique index `offers_live` (found by BR3, below).

**What was wrong:** Sícala's offer tool checked neither rule before its card, so Pedram saw a card that
the action then refused at Confirm. Now `MakeOfferTool::authorize()` checks the story is open (not
optioned), not the person's own, and that the current company has no open or accepted offer on it,
before a card and again at confirm; the model gets the reason (`story_not_available`, `own_story`,
`offer_exists`) and the tool's description tells it to say so plainly in one sentence. The missing API
test for (b) with an accepted deal is added. Pedram's staging data is untouched: no offer was made, so
there is none to change or delete.

## Walk result (run 3)

Pedram, 2026-12-08, on staging: steps 1–6, 8–14, 16–18 done. Step 7 not set up by Pedram; step 15 not
reported. Both are proved by screenshots (Z6): a paused offer's note with the V3 wording
(`z6-paused-note`), and the writer's Sícala proposing a logline change, old and new
(`z6-sicala-logline`). Recorded in `P4-run3-review.md` too.

## What we built and why

### PROTOTYPE COVERAGE (as built)

| # | Feature | Prototype | As built |
|---|---|---|---|
| Z1 | Admin as one expandable nav item | **Not in the prototype** (no platform console) | As planned: `NavGroup.vue`, a reusable item with a chevron and indented sub-items; opens on an admin page; remembered; sidebar and drawer |
| Z2 | Materials on a new story | **Partly**: N5197–5214 | As the prototype: the materials box from the start. Added: the draft is saved first (a title is enough) |
| Z3 | One access request | **Partly**: N4914–4920 | As the prototype's single request; one button under the list; rows show Gated |
| Z4 | No offer on an optioned story; one per company | **Partly** | Rules unchanged (already enforced); Sícala now refuses before a card |
| Z5 | The writer's Sícala suggestions | **Partly**: N5292–5373 | The writer's questions and subtitle in the Content door |
| Z6 | Proof screenshots | — | Both shots, desktop English and phone Spanish |

### What shipped

- **Z1.** `shared/layout/NavGroup.vue` (new): a button (`aria-expanded`, `aria-controls`) styled as a nav
  item, a chevron that turns down when open, the sub-items indented; opens by itself when the page is
  one of its sections (or below); the person's choice in `localStorage` (`prodmee.nav.<id>.open`, read
  and written in try/catch). The nav items' styles moved to `shared/layout/nav.css` (shared by NavMenu
  and NavGroup; `iconMotion.spec.ts` now reads them there, same rules). NavMenu uses it for Admin;
  the drawer renders the same NavMenu.
- **Z2.** `StoryMaterials` takes a story id or none and an `ensureStory` callback; the editor's
  `ensureStory()` marks and focuses the title when it is empty (nothing saved, nothing uploaded),
  otherwise saves the draft (the usual `store()`), moves to the edit address and returns the id; the
  upload then goes to that story. The "Save the draft first" note is gone.
- **Z3.** `ProducerStoryPage`: one "Request access to gated materials" (or Requested) under the list; a
  locked row shows Gated. The dialog's text: the request covers every gated material.
- **Z4.** `MakeOfferTool::authorize()` (above); `staging:offer-report` (read-only, staging only, ids
  and codes only; tenancy X15 written before it).
- **Z5.** `SicalaPanel`: in the Content door, the writer's three suggestions and "AI · Stories · Offers ·
  Ask"; elsewhere unchanged.

### Deviations and findings

- **Z1, found in the shots:** the chevron pointed right while the group was open. First the turn was
  moved onto its own span (the spec checks its class); the board's shot still showed it right. The
  cause was the shot, not the screen: `shot()` does not pause CSS transitions, so it caught the 150 ms
  turn half way. The run 3 e2e now waits until the chevron's computed transform is "no rotation" in the
  browser before the shot (a proof, not only a picture); the next board's shot shows it down. The first
  board (at `c3be924`, 19 of 19 green) is kept: `.ch010-work/p4` and `.gate-board/2026-12-08T01-11-39Z`.
- **BR3 not caught at first:** rule (b) has a second guard, the `offers_live` partial unique index; see
  the break-reverts. Not a fault: a finding worth knowing.
- **Seen in the Z6 shot, not changed (outside the walk's scope):** on an optioned story, a company
  whose offer is paused still sees "Request access to gated materials" (the API's `canRequest`, run 2
  behaviour; the button replaced the per-row one, nothing new). Noted for Claude's review; TD-113.
- The plan's Z4-R said "staging and testing"; built as staging only (the seed's rule), tested by
  pretending the environment as `StagingSeedTest` does.

## Tests and break-reverts

- API: `AcceptTest` "a company with an accepted deal makes no new offer on that story (409); another
  company may when it is not exclusive"; `SicalaContentToolsTest` "the offer tool refuses an optioned
  story, a second offer from the same company and an own story, before a card";
  `StagingOfferReportTest` (refused outside staging; codes only; writes nothing). The API suite: **1686 passed**.
- Web: `NavGroup.spec.ts` (4), `AppShell.spec.ts` (the group, the drawer), `writer.spec.ts` (Z2 both
  paths), `deals.spec.ts` (Z3), `SicalaPanel.spec.ts` (Z5 EN and ES, the company door unchanged). The web suite: **606 passed**.
- e2e: `admin.spec.ts` and `content-run3.spec.ts` (Z1), `content-writer.spec.ts` (Z2, the title path),
  `content-run3.spec.ts` (Z2 without a title, Z3, Z5), `content-deal.spec.ts` (Z3, Z6 paused note),
  `content-run3.spec.ts` (Z6 logline card). The suite: **77 passed** in each language order.
- Break-reverts BR1–BR6, all caught (BR3 at the second attempt): `P4-walk-fixes-break-reverts.md`.

## Gate board

`P4-walk-fixes-gate-board.txt`: **19 of 19** at `03b8169` (every gate `exit=0`; the API suite 1686
passed; the web suite 606; end to end 77 passed in each language order, 18.6 and 19.5 minutes; the
image smoke test passed). Full logs in `.gate-board/2026-12-08T01-57-14Z` (local). The `e2e:dev` gate
logged TD-112's development warning twice. An earlier board at `c3be924` was also 19 of 19; it was run
again only because the Z1 shot's wait (a test change) came after it.

## Screenshots

`P4-walk-fixes-screenshots/` (from the board's run; desktop English, phone Spanish): `z1-admin-menu`,
`z2-new-story-materials`, `z3-request-access`, `z5-sicala-writer`, `z6-paused-note`,
`z6-sicala-logline`.

## CI, main, deploy

- CI green at `dc991c5` (all six jobs): https://github.com/pedram-kh/prodmee-platform/actions/runs/47972749920
- The guard: `CI run 47972749920 at dc991c5cadd3720deee1959205342b9fb8332f86: success. Fast-forwarding
  main.` (`b164d57..dc991c5`); the main checkout fetched, `0 0`.
- Deployed: https://github.com/pedram-kh/prodmee-platform/actions/runs/47977656173 (revision 16; nothing
  to migrate; 12 of 12 smoke checks). Then `staging:offer-report` (above).

## Look list (Pedram; Z1, Z2 and Z4 only)

1. **Z1.** As platform admin, on Home: Admin is one item with a chevron; open it (seven sections,
   indented); go to Companies; come back Home: it stays open; close it and reload: it stays closed. On a
   phone, the same in the drawer.
2. **Z2.** As a writer, Submit content: the materials box is there. Choose a file with no title: the
   title is marked and nothing uploads. Type a title, choose the file again: the draft is saved (the
   address becomes its edit page) and the file uploads.
3. **Z4.** As Lumen's owner, on a story under option (or one where Lumen's deal was accepted), ask Sícala
   to make an offer on it: it answers in one sentence why it cannot, with no card.
