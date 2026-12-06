# CH-009 — The greenlight pill names itself (F10); production type (F11) (review)

**Walk: done (Pedram, 2026-12-06; ruling S1).** CH-009's steps and the merged list it opened. Pedram walked staging, steps 1–47 of the merged list in `CH-010-review.md`; the fixes he asked for are CH-011 (`CH-011-review.md`). The Staging phase is closed.

Status: Built · Branch `chunk/ch-008-groups` (after CH-008; separate commits, one board, one deploy)
· Plan `CH-009-plan.md` (short, as ruled) · Rulings F10, F11a–h (Pedram, 2026-11-30) · Pedram looks
on staging.

PROD-DATA RISK: LOW, as declared. One additive column on `projects` with a default (no row written
by the migration); `projects:production-type` sets Co-production on projects shared with an active
partner, run on staging in this deploy after its dry run (counts below).

## What we built and why

See the plan. **F10:** "Greenlight · In progress" with the gavel wherever a status shows outside the
pipeline page. **F11:** a project's production type (Proprietary, Co-production, Service): Details,
the forms, the "Prod type" filter that replaced the co-production one, the card tag, the invite's
offer, Sícala; never public.

### PROTOTYPE COVERAGE (as built)

| | Feature | Prototype (vJul23) | As built |
|---|---|---|---|
| F10 | The status on the project page's button | **Partly** L2478–L2479 | "Greenlight · <status>", the gavel, the status table's tone |
| F10 | The status on cards | **Not in the prototype** (L1721–L1722 is a committee badge) | The same pill on board and list cards |
| F11 | Production type | **Not in the prototype** (L1433: co-companies, origin) | Column, Details row under Budget, forms |
| F11c | The filter | **Partly** L2393–L2396 | "Prod type" (Proprietary, Co-production, Service) replaced it; old `coprod` links mapped |
| F11d | The card tag | **In** L1708 ("Coprod" when co-companies) | Follows the chosen type: "Coprod", "Service", nothing for Proprietary (§12) |
| F11e | Inviting a partner | **Partly** L2566 | The offer "Also set production type to Co-production", ticked by default |

## What shipped (`f7c9b7c`)

- **F10** `GreenlightPill.vue` (the status table's tone and word, the gavel, the full text as title
  and, when compact, the accessible name); used by `GreenlightCardPill` (board and list) and
  `ProjectGreenlightButton`. Spanish greenlit is "Luz verde": the word is said once, not "Luz verde ·
  Luz verde" (one status table, unchanged).
- **F11a** migration `add_production_type_to_projects` (varchar 20, NOT NULL default `proprietary`,
  a check on the three values); `projects:production-type [--dry-run] [--limit=500]` under setter S3.
- **F11b** `ProjectRequest`: `productionType` in the three values; a partner: `prohibited` (422);
  `UpdateProject` records it as `production_type`; Details row; New project and Edit (not shown to a
  partner, as origin).
- **F11c** `filter[prodType]`; `filter[coprod]=yes|no` read as `coproduction|proprietary`; the web
  maps an old `coprod` address the same way; an external has no Prod type filter.
- **F11d** the card's and the list row's tag from the type.
- **F11e** `setCoproduction` on the invite: a Proprietary project becomes Co-production in the
  invite's transaction, recorded as a project update; never otherwise; removing a partner never
  changes it.
- **F11f** `productionType` for the internal audience and partners (`seesProductionType`), null for
  an external; not in `PublicProjectResource`.
- **F11g** `get_project` and `search_projects` return it (a label) and search filters by it;
  `create_project` and `update_project` accept it under the form's rules (a partner: `forbidden_field`).
- **F11h** 03-DATA-MODEL, pii-map (reviewed, not personal), DESIGN-SYSTEM (§11, §12), change log.

## Deviations and findings

- An **external** does not see the type (the ruling names internal people and partners; it follows
  the budget's audience).
- The project page **header's** "Coprod" chip (beside the partners' names, about sharing) is
  unchanged; the ruling covers the card tag.
- **Tests changed by the rulings** (not to make code pass): the pill's words (web and e2e), the card
  tag following the type (card specs give the type), the invite sending `setCoproduction`, the filter
  renamed (`slate-filters`, `people.spec`), an external no longer offered the filter, the old
  co-production filter's test giving its shared project the type (`PartnerReadsTest`).

## Tests and break-reverts

New: `ProductionTypeTest` (8), `ProductionTypeToolsTest` (3); web `GreenlightPill.spec.ts` (8),
`productionType.spec.ts` (7); e2e `groups-types.spec.ts` (the pill and type test, desktop EN and phone
ES). Break-reverts CH-009 BR1–BR4 (c, e, f, b), all caught: `CH-008-009-break-reverts.md`.

## Gate board

`CH-008-009-gate-board.txt` at `0938ecf`: **19 of 19**. API 1428 passed (10122 assertions); Larastan,
Pint, composer audit; web 456 passed, typecheck, lint, format, i18n parity, npm audit; contract
unchanged; e2e 65 passed, 11 skipped (16.8 m); e2e:dev 65 passed, 11 skipped (16.5 m); web and image
smoke tests; actionlint.

Before it, `CH-008-009-gate-board-f7c9b7c-failed.txt` at `f7c9b7c` (16 of 19): the API suite failed
`PersonalDataMapTest` and `TenancyArchTest` because the run had the docs stashed (both read
`pii-map.md` and `tenancy.md`; now committed with the code, `bc379c8`); e2e and e2e:dev each failed
`sales-share` on desktop: the showcase dialog's open project list covered its Save button once the
new spec had added two live projects (the spec now archives them, `bc379c8`).

## Screenshots

`docs/reviews/CH-008-009-screenshots/` (246 files, taken by the final board at `0938ecf`; desktop
English, phone Spanish). The ones the prompt named:

| Screen | Desktop (`desktop-en-…`) | Phone (`phone-es-…`) |
|---|---|---|
| A board with the new pill and tag | `ch9-board`, `ch9-card-pill-tag` | same |
| The project page with the new pill | `ch9-project-page` | same |
| The Details card | `ch9-details` | same |
| More filters (Prod type, Group) | `ch9-more-filters` | same |
| The Team page with groups | `ch8-team-groups` | same |
| People with a group added | `ch8-people-group` | same |
| The board filtered by a group | `ch8-board-group-filter` | same |

## CI, main, deploy, F11a on staging

- CI green at `c57c974` (the docs commit; api, web, contract, e2e, image, terraform):
  https://github.com/pedram-kh/prodmee-platform/actions/runs/46491771100
- CI green at `e1c4451` ("CI green and close"): https://github.com/pedram-kh/prodmee-platform/actions/runs/46496479781
- `main` fast-forwarded to `e1c4451` (`main...origin/main` 0 0).
- `deploy-staging` for `e1c4451`: https://github.com/pedram-kh/prodmee-platform/actions/runs/46501887365.
  The four migrations ran (DONE); services on revision 7; all 12 smoke checks passed, the signed-in
  one included.
- `projects:production-type` on staging: dry run "would set Co-production on 1 project(s) in 1
  company(ies)"; the run "set Co-production on 1 project(s)"; again "0 project(s) in 0
  company(ies)". (The one project is the seed's co-production with Northlight.)

## The staging walk: everything open, in one list

https://dzcir7kfa8py8.cloudfront.net · seed accounts in `docs/runbooks/staging.md` (the fixed sign-in
code is yours). On staging the seed company **Lumen Pictures is now "Itaca Films"** (your rename); the
steps say Itaca. Only what a test cannot judge is here: how it looks, reads and feels, and the
outside world (real storage, the real Anthropic key, a real phone). Steps a test already proves are
left out (who may do what, what the API never sends, old links mapping).

**Desktop, English, as Olivia Reyes (owner, Itaca Films), unless named:**

| # | Step | Look at |
|---|---|---|
| W1 | Open the address signed out; switch to Spanish and back | The "Staging" notice above the sign-in form, both languages |
| W2 | Sign in with the fixed code | The board with its projects and covers |
| W3 | Sign out; ask for a code; type a wrong one | "That code didn't work" |
| W4–W5 | As the platform admin: set up the authenticator; next time, the fixed code is refused where it asks for the authenticator's | The console opens only on the app's code |
| W6 | In the console, suspend Northlight Studio; on the phone (Spanish) as Nora try the board and Sícala; restore it | Nora cannot work while suspended; can after. In the console, the companies' owners read "Account (shown as Display)" (CH-007 F5) |
| W7 | Create a project; upload a cover and a PDF; open the PDF; upload a short video and play it | Uploads straight to storage; the cover on the card; the video plays |
| W8 | Ask Sícala about your projects, then something long (a 2,000-word synopsis) | A real answer; the long one passes 30 s and ends cleanly. Sícala floats over the board, which keeps its width (CH-007 F9) |
| W9 | Copper Sky's greenlight: score the quadrants as a committee member (leo@), move it to the vote, vote (adam@, olivia@) | The stages, votes and the log. On the board card and the project page, the pill reads "Greenlight · In progress", then "Greenlight · Greenlit", with the gavel (CH-009 F10) |
| W10 | Open your showcase (it was "Lumen slate 2026"), copy its client link, open it privately | It opens without signing in; no sideways scroll on the phone; no production type anywhere on it |
| C1 | Any page | The blue-tinted dark surfaces read as the prototype's; borders quiet but visible (CH-007 F1) |
| C2 | The sidebar's one "Slate"; Board, List and Greenlight as tabs | Slate lit under all three and on a project (F4) |
| C3 | The board's ninth column "Archived" (count only); Show; drag a card in (say no, then yes); drag it back to Development, on a board scrolled sideways | The drag feels right (F2) |
| C4 | A project with no pipeline: "Start greenlight" after Back; press it | The pipeline page opens (F6) |
| C5 | Team, project people, Activity | Everyone's name is their profile's display name where set (F5) |
| C6 | Team: your own row's "Add me to the committee" / "Remove me…" | Try both; leave it as it was (F8) |
| C7 | Sícala's page; ask "what did that cost?" | Percentages only, no budget field; Sícala answers in percent or says it cannot (F7) |
| G1 | Team: New group "Mexico"; put Maria and Leo in it; rename it; look at their rows | The Groups section reads clearly; the chips on their rows (CH-008) |
| G2 | A project neither is on: People tab, "Add a group", Mexico | Both listed once, "via Mexico"; no remove × on them; the Groups block below |
| G3 | Board: More filters, Group: Mexico | Only the projects Mexico is on |
| G4 | As Maria (phone, Spanish) | She sees that project; after you take Mexico off it (People tab), she no longer does |
| P1 | Edit a project: "Production type", Service; open it | Details shows "Production type: Service" under Budget; the card's tag reads "Service" (CH-009 F11) |
| P2 | Invite Northlight to a Proprietary project with its code | The box "Also set production type to Co-production" is ticked; after inviting, the card says "Coprod" |
| P3 | Board: More filters, "Prod type" | The three types; "Coprod" cards match Co-production |

**Phone, Spanish, as María Soto (member, Itaca Films):**

| # | Step | Look at |
|---|---|---|
| M1 | The menu's one "Slate"; Tablero, Lista, Luz verde | The tabs fit, fading at a cut edge (F4) |
| M2 | The board's stage bar ends "Archivados · n"; a member's Archived is read-only | (F2) |
| M3 | Copper Sky: the top bar shows the title, the icons and the bell; the pill "Luz verde · En curso" beside the stage in the header card; press it | The pipeline page opens (CH-007 F6, CH-009 F10) |
| M4 | Sícala | Unchanged: a full-screen sheet (F9) |
| M5 | Team: your row shows "Mexico" (after G1); More filters has "Grupo" with Mexico only | (CH-008 P5, P6) |

**On staging, done by Claude in this deploy:** `projects:production-type` (dry run, then the real
run, then again): its counts are in the deploy log.

