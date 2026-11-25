# CH-001 part 5 — the project page with tabs: plan

Status: **Plan, for clearance** · 2026-11-25 · Written by Claude Code · Branch
`chunk/ch-001-design-system` (on top of the part 4 rulings). No code until Claude clears this plan
and Pedram says go.

## What we are building and why

The project page today is one long column: the one-pager, then fourteen sections one under the
other (people, partners, checklist, budget, shortlist, pre-production, production, post, delivery,
distribution, documents, links, comments). On a full project it takes many screens of scrolling to
reach the budget or the documents. Pedram approved a page with tabs (DESIGN-SYSTEM.md §11, the
reference `docs/design/project-page.png`): a header card with the cover, the title and the stage; an
Overview tab with the project's story, its details, the checklist, the links and the comments; and
one tab per area of work.

This is a restyle under Rule 0: everything the page shows today stays shown to the same people, with
the same actions; the only moves are the ones in DESIGN-SYSTEM.md §12 (the sections go behind tabs;
checklist, links and comments on Overview; the shared-project panel on People and partners). No
field, route, API shape, permission or translation meaning changes, except the questions below.

**PROTOTYPE COVERAGE**

| Screen or feature | Coverage |
|---|---|
| The project page's content (the one-pager, depth sections) | **Partly.** In the prototype as one page (vJul23, the project sheet); its content is today's, unchanged. The tabs are not in the prototype. |
| Tabs, header card, eight-stage bar, right panel | **Not in the prototype.** From the design system Pedram adopted (DESIGN-SYSTEM.md §11, 2026-11-24): the page is long, and the tabs bring each area within one click. |

PROD-DATA RISK: NONE. Templates, CSS, the web router's query handling and tests of the existing page.
No migration, no route, no API field (unless P3 rules otherwise; then this becomes Mode A and the
plan is reopened).

## 1. What the page shows today, per audience, and where it goes

Audiences (`ProjectAccess`, `ProjectPages::show`): **owner or admin** (internal, `manages()`),
**member** (internal), **external** (a company's external person on the project), **read partner**
and **edit partner** (a co-producing company's people, P2-02 half 2). ✓ shown; — not shown; "read"
shown without its edit controls.

### Page header and states

| Item (today's data-test) | Owner/admin | Member | External | Read partner | Edit partner | Goes to |
|---|---|---|---|---|---|---|
| Title in the page header | ✓ | ✓ | ✓ | ✓ | ✓ | Top bar (page header), as today |
| Back to board / Back to projects (`project-back`, from `returnTo`) | ✓ | ✓ | ✓ | ✓ | ✓ | Action row |
| Edit (`project-edit`, `can.update`) | ✓ | ✓ | — | — | ✓ | Action row |
| Share with client (`project-share`, `can.share`, opens `ShareDialog`) | ✓ | ✓ | — | — | — | Action row, the one primary button |
| Archive (`project-archive`, `can.archive`) | ✓ | — | — | — ¹ | — ¹ | Action row |
| Restore (`project-restore`, `can.restore`, archived only) | ✓ | — | — | — ¹ | — ¹ | Action row |
| Loading skeleton; "not here" (`project-missing`, with Board and Projects buttons); load error (`project-error`, Retry) | ✓ | ✓ | ✓ | ✓ | ✓ | Instead of the header card and tabs, as today |
| External notice (`project-external`) | — | — | ✓ | — | — | Above the header card (P1) |
| Archived notice (`project-archived`; restore wording for owners and admins) | ✓ | ✓ | ✓ | ✓ | ✓ | Above the header card (P1) |

¹ `archive`/`restore` are `manages()` on a project the person sees; a partner company's owner or admin
sees them on a shared project today too. Unchanged.

### The one-pager (`one-pager`)

| Item | Owner/admin | Member | External | Read partner | Edit partner | Goes to |
|---|---|---|---|---|---|---|
| Cover (hero image, `project-hero`) | ✓ | ✓ | ✓ | ✓ | ✓ | Header card |
| Stage pill (`project-stage`), Archived pill | ✓ | ✓ | ✓ | ✓ | ✓ | Header card, on the cover |
| Co-production line (`project-coline`) or Coprod mark (`project-coprod`) | ✓ | ✓ | ✓ | ✓ | ✓ | Header card |
| Title (the sheet's own) | ✓ | ✓ | ✓ | ✓ | ✓ | Header card |
| Hook: tagline (else logline) and the logline under it | ✓ | ✓ | ✓ | ✓ | ✓ | Overview, main column |
| Concept, Why now, References, Cast and participants, Packaging | ✓ | ✓ | ✓ | ✓ | ✓ | Overview, main column |
| Details: format, genre, language, episodes, territory (`project-details`) | ✓ | ✓ | ✓ | ✓ | ✓ | Overview, right panel "Details" |
| Internal strip (`project-internal`): Stage | ✓ | ✓ | ✓ | ✓ | ✓ | Overview, right panel "Details" |
| Internal strip: Budget tier | ✓ | ✓ | — | ✓ | ✓ | Overview, right panel "Details" |
| Internal strip: Internal notes | ✓ | ✓ | — | — | — | Overview, main column, marked Internal |

### The sections

| Section (data-test) | Owner/admin | Member | External | Read partner | Edit partner | Goes to |
|---|---|---|---|---|---|---|
| Shared-project panel (`shared-project`: "Shared by…", your people on it, Leave co-production) | — | — | — | ✓ (leave: owners/admins) | ✓ (leave: owners/admins) | People and partners (§12) |
| People (`project-people`; add and managers for `manage`) | ✓ (manage) | ✓ (read) | ✓ (read) | ✓ (read) | ✓ (read) | People and partners |
| Partners (`project-partners`, `can.managePartners`: status, access, remove, invite by code) | ✓ | — | — | — | — | People and partners |
| Production checklist (`checklist`; ticking with `can.update`) | ✓ | ✓ | read | read | ✓ | Overview, right panel (§12) |
| Budget (`budget`, `can.seeBudget`; editing with `can.editBudget`) | ✓ | ✓ | — | read | read | Budget |
| Talent shortlist (`shortlist`, `can.seeShortlist`; editing with `can.editShortlist`) | ✓ | ✓ | — | read | ✓ | Talent |
| Pre-production (`prepro`: four lists, costs `seesCosts`, four document folders; contracts hidden from externals) | ✓ | ✓ | read, no costs, no contracts | read | ✓ (no costs set, C4) | Pre-production |
| Production documents (`production`: dailies, shooting plans) | ✓ | ✓ | read | read | ✓ | Production |
| Post (`media-post`, `can.seeMedia`: viewing links, documents, screeners) | ✓ | ✓ | — | read | ✓ | Post-production |
| Delivery (`media-delivery`, `can.seeMedia`) | ✓ | ✓ | — | read | ✓ | Delivery |
| Distribution list and notify (`distribution`, `can.manageDistribution`) | ✓ | ✓ | — | — | — | Distribution |
| Documents (`project-documents`: pitch deck, scripts, bible, budget, files; Ask Sícala, upload, transcribe, discuss) | ✓ | ✓ | ✓ (no Budget collection) | read | ✓ | Documents |
| Links (`links`; add and remove with `can.update`) | ✓ | ✓ | read | read | ✓ | Overview, right panel (§12) |
| Comments (`comments`, `can.comment`) | ✓ | ✓ | — | — | ✓ | Overview, main column (§12) |
| Share dialog (`ShareDialog`, a dialog) | ✓ | ✓ | — | — | — | Unchanged (opened from the action row) |

Everything above has a place: DESIGN-SYSTEM.md §11 places the header card, the tabs, Overview's main
column and right panel; §12 places the checklist, links, comments and the shared-project panel. Not
placed by §11 and asked below: the two notices (P1), the eight-stage bar (P2), the tab counts (P3),
the "Origin" row in the reference's Details (P4), and the checklist's form in the narrow panel (P5).

## 2. Which tabs each audience sees

A tab is hidden only when its whole content is hidden from that audience today.

| Tab | Owner/admin | Member | External | Read partner | Edit partner |
|---|---|---|---|---|---|
| Overview | ✓ | ✓ | ✓ | ✓ | ✓ |
| People and partners | ✓ | ✓ | ✓ | ✓ | ✓ |
| Documents | ✓ | ✓ | ✓ | ✓ | ✓ |
| Budget | ✓ | ✓ | — | ✓ | ✓ |
| Talent | ✓ | ✓ | — | ✓ | ✓ |
| Pre-production | ✓ | ✓ | ✓ | ✓ | ✓ |
| Production | ✓ | ✓ | ✓ | ✓ | ✓ |
| Post-production | ✓ | ✓ | — | ✓ | ✓ |
| Delivery | ✓ | ✓ | — | ✓ | ✓ |
| Distribution | ✓ | ✓ | — | — | — |

The conditions are today's flags, unchanged: `can.seeBudget`, `can.seeShortlist`, `can.seeMedia`,
`can.manageDistribution`; the other tabs always have something the audience sees today.

## 3. Addressing, loading, empty, first tab

- **The address:** the open tab is a query parameter on the existing route,
  `/projects/:projectId?tab=budget` (no new route). The names: `overview`, `people`, `documents`,
  `budget`, `talent`, `prepro`, `production`, `post`, `delivery`, `distribution`. Choosing a tab
  replaces the query (no new history entry for each click; P6), so Back returns to where the person
  came from.
- **Sícala's `open_page`:** its sections (`budget`, `shortlist`, `prepro`, `production`, `post`,
  `delivery`, `distribution`, `documents`) map to the tabs (`shortlist` → `talent`); the panel opens
  the project with `?tab=…` instead of scrolling. The API's list is unchanged.
- **Notifications** open `/projects/<id>` (no tab), so they open Overview, as the page's top today.
- **Back to board / Back to projects:** unchanged (`returnTo`); the tab is not part of it.
- **A tab the person cannot see** (a stale link, `?tab=budget` for an external) opens Overview, with
  no error.
- **First tab:** the one in the address, else Overview.
- **Loading:** each section loads its own data when its tab is first opened (they already load on
  mount) and shows its own skeleton; the project itself loads once, before the header card, as today.
  Once loaded, a tab keeps its content when the person switches away and back (no second load).
- **Empty:** each section keeps today's empty state ("No budget yet…"); Overview's main column shows
  the one-pager's own empty fields as today (they are simply absent).
- **Phone (375):** the tabs scroll sideways in one row, the open tab kept in view; Overview's right
  panel stacks under the main column; the action row keeps today's phone form (icon-only Back and
  Share).

## 4. Sub-steps (each green on its own)

1. **Tabs and address:** the tab row on the existing page with the query parameter; each tab holds
   today's section components unchanged; Overview holds the one-pager, internal strip, checklist,
   links and comments in today's order. Tests updated where they reached a section by scrolling.
2. **Header card and Overview layout:** the cover, the stage pill, the co-production line and the
   title in the header card; Overview's main column and the 360 right panel (Details, checklist,
   links).
3. **Sícala's open_page** with `?tab=` instead of scrolling to a section.
4. **Gate board, screenshots (EN desktop and ES phone, every audience), docs.**

## 5. Tests

- **Kept:** every existing project-page behaviour test (`slate.spec.ts`, `slate-depth.spec.ts`,
  `slate-coproduction.spec.ts`, `slate-documents.spec.ts`, `slate-people.spec.ts`,
  `slate-sicala-tools.spec.ts`, `sales-share.spec.ts` where it opens a project, and the unit tests
  `project.spec.ts`, `depth.spec.ts`, `documents.spec.ts`, `partners.spec.ts`, `people.spec.ts`).
  Where a test reaches a section that is now behind a tab, it opens the tab first; no assertion about
  the section's content or behaviour is removed. Each such change listed in the review.
- **New, one per audience** (owner, member, external, read partner, edit partner; e2e, desktop):
  every item of §1 that the audience sees today is reachable: each tab the audience has is shown and
  opens; each section's data-test is found in its tab; each hidden tab is absent; a stale `?tab=` of
  a hidden tab opens Overview.
- **New:** the address: `?tab=budget` opens Budget; a click on a tab updates the address; Back after
  three tab clicks leaves the page (P6); Sícala's Open button for `budget` opens the Budget tab.
- **New, phone (375, ES):** the tab row scrolls sideways and keeps the open tab in view; no page
  sideways scroll; the right panel stacks under the main column.
- axe on each tab; tokens.spec unchanged.

## 6. Plan questions

- **P1. The two notices** (external, archived) are not placed by §11. A) Above the header card, full
  width, as today (recommended: they are about the whole page). B) Inside the header card. C) On
  Overview only.
- **P2. The eight-stage bar under the header card** (§11) is new on this page: it repeats today's
  stage. A) Add it, display only, the current stage marked; moving stays on the board (recommended:
  §11 asks for it and it adds no action). B) Leave it out for now.
- **P3. Tab counts** ("counts where a list has items", §11): the page has only the comment count, the
  link count and the checklist today; the people, documents, shortlist and distribution counts would
  need each section's data on load (more requests) or a count in the project's API (Mode A).
  A) Counts only where the page already has the number (Overview none; no counts on other tabs for
  now) (recommended). B) Load each section's list on page load to count it. C) Add counts to the
  project's API (Mode A, its own plan).
- **P4. "Origin" in the reference's Details:** the page does not show the origin today (it is on the
  Edit page; partners never see it). A) Leave it out (recommended: Rule 0 adds nothing new by
  accident). B) Show it to internal people only.
- **P5. The checklist in the 360 right panel:** today it lists every item by phase with its tick
  box. The reference shows a per-phase summary and "Open all 27 items". A) The full list, as today,
  in the panel (recommended: nothing hidden). B) The per-phase summary with "Open all", expanding in
  place (a shortening; needs Pedram's word). C) The checklist in the main column instead.
- **P6. Tab clicks and history:** A) replace the address (Back leaves the page) (recommended).
  B) push one entry per tab (Back walks the tabs).
- **P7. The comments' position on Overview** (§11: after Internal notes, in the main column): agree,
  or under the right panel on phones only? A) Main column, after Internal notes, on every width
  (recommended).

## 7. Deploy log

None: no environment yet.
