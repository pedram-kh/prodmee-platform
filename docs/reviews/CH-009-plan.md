# CH-009 — The greenlight pill names itself (F10); production type (F11)

Status: Plan (short, as ruled: no stop unless a finding contradicts a ruling) · Branch
`chunk/ch-008-groups`, after CH-008, separate commits, one board, one deploy · Rulings F10, F11a–h
(Pedram, 2026-11-30) · Mode A (a new column on `projects`, a data command, a filter replaced, a
partner rule).

PROD-DATA RISK: LOW. One additive column on `projects`, NOT NULL with a default (`proprietary`):
Postgres 16 adds it without rewriting a row, and the migration writes none. A separate command,
`projects:production-type` (`--dry-run`, `--limit`), sets `coproduction` on the projects that have an
active partner company today; run in tests locally, and on staging in this deploy after its dry-run
counts are shown. No production exists.

## What we are building and why

**F10.** Outside the pipeline page, a greenlight status was a bare word ("In progress"): on a card it
was not clear what was in progress. Now it reads "Greenlight · In progress" with the gavel, on the
project page's button and on board and list cards. One status table, as today.

**F11.** A project gets a **production type**: Proprietary, Co-production or Service. Today the only
related fact is whether a partner company shares the project ("Coprod" on cards, a Co-production
filter). The type is a decision the company makes; sharing is a mechanism. The type replaces the
filter and the card tag, is set in the forms, shown in Details, and inviting a partner offers to set
it. Never shown to the public.

### PROTOTYPE COVERAGE

| | Feature | Prototype (vJul23) | Notes |
|---|---|---|---|
| F10 | The greenlight status on the project page's button | **Partly** L2478–L2479 (the button reads "● Greenlit", "● Passed", "◔ In committee") | As built in CH-007 F6, now prefixed "Greenlight ·" with the gavel (ruling) |
| F10 | The status on board and list cards | **Not in the prototype** (cards show a committee badge, L1721–L1722, not a status) | Ours since P3 walk F7; now "Greenlight · <status>" |
| F11 | Production type, a field | **Not in the prototype** (a project has `coCompanies`, L1433, and an origin) | Needed: the ruling |
| F11c | The filter | **Partly** L2393–L2396 ("Co-prod: all / Co-production / In-house only") | Replaced by "Prod type": Proprietary (was "Owned"/"In-house"), Co-production, Service |
| F11d | The card tag | **In** L1708 (`b-coprod` "Coprod" when the project has co-companies) | Its meaning changes to the chosen type (DESIGN-SYSTEM §12 Approved moves) |
| F11e | Inviting a partner | **Partly** L2566 (co-producing companies on the project) | The offer "Also set production type to Co-production" is new |

## Inventory (read-only)

- The card tag and the filter today: `ProjectResource.coprod` (a partner company shares it),
  `ListProjectsRequest` `filter.coprod` (`yes`/`no`), `PartnerAccess::whereCoproduced`, the web's
  `ProjectFilterBar` "Co-production" select (`coprod` in the address), `ProjectCard` "Coprod" chip.
- What a partner with edit may not change: `origin` and notes (D11), enforced in the update request
  for the partner audience; production type joins them.
- The public pages: `PublicProjectResource` lists its fields explicitly (X6b); the type is not
  added there.
- Sícala: `GetProject`, `SearchProjects`, `CreateProject`, `UpdateProject` tools.

## Design

- **Column:** `projects.production_type` varchar(20) not null default `proprietary`, check in the
  three values. No index (the board's queries are per company and small; the filter adds an
  equality on rows already narrowed by `company_id`).
- **API:** `productionType` on the card and the detail for the internal audience and partners
  (`partner_read`, `partner_edit`); not for an external (the ruling names internal people and
  partners), never public. Create and update accept it (owners, admins, members who may edit);
  a partner with edit gets 422 `prohibited` (like origin). `filter[prodType]` with the three values
  replaces `filter[coprod]`; an old `filter[coprod]=yes|no` is read as `coproduction|proprietary`.
  `POST /projects/{p}/partners` takes `setCoproduction` (boolean): when true and the project is
  Proprietary, the type becomes Co-production in the invite's transaction, recorded as a project
  update. Removing a partner never changes it.
- **Web:** Details card row "Production type" under Budget; the create and edit forms; More filters
  "Prod type" (address `prodType`; an old `coprod=yes|no` maps to it); the card tag "Coprod" or
  "Service", nothing for Proprietary; the invite form's checkbox, ticked by default, shown only on a
  Proprietary project.
- **F10:** one `GreenlightPill` (the status table's tone and word, the gavel, "Greenlight · <word>";
  when the word equals the prefix, as Spanish "Luz verde · Luz verde" would, the word once). Used by
  the project page's button and the card and list pill. The full text is the accessible name.
- **Command:** `projects:production-type [--dry-run] [--limit=500]`: for each company (setter S3),
  its live and archived projects with `proprietary` and an active partnership → `coproduction`;
  prints counts; a second run changes nothing.

## Tests and break-reverts

- F11c `ProductionTypeFilterTest`: each value; the old `coprod` mapped; BR: the filter ignored.
- F11e `PartnerInviteProductionTypeTest`: ticked sets it; unticked leaves it; already Co-production or
  Service untouched; removing a partner never changes it; BR: the flag ignored (set unconditionally).
- F11f `ProductionTypePublicTest`: never in a share or showcase page; BR: added to the public resource.
- F11b `ProductionTypePartnerTest`: a partner with edit gets 422; an owner sets it; BR: the rule removed.
- The command: dry run writes nothing; the real run sets only shared Proprietary projects; again: 0.
- Web: the pill (EN, ES, the repeat rule), the Details row, the filter mapping, the card tag, the
  invite checkbox. e2e: the screenshots the prompt lists.

## New translation keys

`greenlight.pill.label`, `slate.productionType.{label,proprietary,coproduction,service}`,
`slate.filters.{prodType,anyProdType}`, `slate.partners.setCoproduction`, the card tag
`slate.card.service`.
