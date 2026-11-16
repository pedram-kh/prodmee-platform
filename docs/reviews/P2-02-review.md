# P2-02 Project access and co-productions — review (half 1: members and externals)

Status: **Closed — approved** (both halves; 2026-11-16) · Half 1 closed 2026-11-15, CI green at
`c1d0e18`, https://github.com/pedram-kh/prodmee-platform/actions/runs/43729056029 · Half 2: push
cleared by Claude at `4104000`, Pedram's go; CI red at `4104000`, https://github.com/pedram-kh/prodmee-platform/actions/runs/43783482686; fixed in `10b7eb7`; CI
green at `ae074db`, https://github.com/pedram-kh/prodmee-platform/actions/runs/43785948088 (api, web, contract, image, e2e) · Drafted by Claude Code, reviewed by
Claude · Branch `chunk/p2-02-access`, pushed; `main` fast-forwarded after the green run (TD-008)

PROD-DATA RISK: NONE. No environment exists. One new, empty table (`project_members`); no migration
writes a row; no existing table is altered.

## What we built and why

Until now every member of a company saw every project, and externals saw none. Now:
- **Owners and admins** see every project of the company, as before.
- **Members** see the projects they are on. Whoever creates a project is on it.
- **Externals** see the projects they are on, **read-only**, without the internal notes, budget,
  origin or comments. The server leaves those fields out, so the browser never receives them.
- **Owners and admins** put people on a project from the company's active members and externals,
  and take them off. The person added is told in the app, and by email if they want it (and while
  outbound mail is on).
- **Cards and the list** show up to four people and "+N". **Everyone** can filter the board and
  the list by people. A project must have every person ticked (AND).
- **Sícala** answers from the same rule: a member's search finds their projects; an external's
  answer has no budget, notes or comments.

### Prototype coverage (as built, half 1)

Lines are in `docs/reference/prodmee-slate-content-crew-ep_vJul23l.html` (vJul23).

| Feature or screen | Coverage | As built |
|---|---|---|
| Members see only the projects they are on; owners and admins see all | In the prototype | `visibleProjects` 1479–1486. One rule, `ProjectAccess::visible`, for the routes, the `{project}` binding, Sícala's tools and the context |
| The creator is on the project | In the prototype | `createProject` 1823–1826. Same transaction as the create (D3) |
| People on a project: add and remove | Partly | **Matches** "Project access" (2598–2607), shown here as a People section on the project page. **Differs (D4):** owners and admins only (the prototype: any member, 1747, 1764–1794); the picker offers this company's active members and externals only (the prototype: every company's people, 1773–1788) |
| People on the card and the page | In the prototype | `cardHTML` 1694–1713: four avatars and "+N", externals in the grey tone. Names are read out to screen readers |
| Externals: their projects only, read-only | Partly | **Matches** "Your projects" (1588–1597) and no edit or drag (1698, 2170). **Differs (D5):** no budget, notes, origin or comments, and no origin or budget filter (the prototype showed externals the budget and let them comment, 1694–1713, 2514–2527, 2722) |
| People filter for everyone, AND | Partly | **Matches** `peopleFilterHTML` 2404–2443 (AND). **Differs (D12):** for everyone who sees the board (the prototype: admins only, 2397); the choices are the people on the projects you can see (P9) |
| "Coprod" on externals | Partly | **Differs (P18 = A):** externals no longer mark a project "Coprod"; they show as avatars. "Coprod" returns in half 2 with one meaning, a partner company |
| Notification and email when added | Not in the prototype | D13: neither source tells anyone |
| Activity rows for people added and removed | Not in the prototype | `project.person_added` and `project.person_removed`, with the person's id |
| `company:add-member` (seeds and tests only) | Not in the prototype | P15 = A; refused in production (C7) |

## Commits

On `chunk/p2-02-access`, pushed (`main` fast-forwarded after a green run at the close commit, TD-008):

| SHA | Commit |
|---|---|
| `6804843` | P2-02: inventory |
| `4ba5581` | P2-02: rulings and plan |
| `ef57f6a` | P2-02: plan rulings and conditions |
| `7aa6bef` | S1 `project_members`, the creator on create, `company:add-member` (refused in production) |
| `6a317f1` | S2 per-project access, audience, policy per project, field filtering |
| `c1bee3b` | S3 project people endpoints, activity, `added_to_project` notification |
| `28c2fd7` | S4 people filter, the filter's choices, people on cards |
| `70f778b` | S5 web: project people, avatars, the external view, the people filter |
| `84a58e3` | S6 e2e for a member and an external, `get_project` people, the policy test |
| `fe836a7` | e2e sign-in waits out the per-IP code limit once (429 `Retry-After`); see "Deviations" 2 |
| `8c2e0a7` | P2-02: half 1 review draft, break-reverts, gate boards, walk list (docs only) |
| `3d3870f` | P2-02: walk fixes (half 1): F1, F3, F6, R1, R2 and the DX1 test |
| `ddc9374` | P2-02: `person.id` typed as a string; F4 and F5 recorded |
| `827c0d6` | P2-02: gate board at the walk-fix commit (docs only) |
| `c1d0e18` | P2-02: half 1 review and close (docs only: this review, the walk, the D19 docs); **CI green**: https://github.com/pedram-kh/prodmee-platform/actions/runs/43729056029 |
| (next) | P2-02: half 1 CI run recorded (docs only: this review, the change log, Resumption Part 2) |

## Decisions, rulings and conditions (half 1) and how each was met

| Item | How it was met | Where |
|---|---|---|
| D2 one rule; the policy consults the project | `ProjectAccess::visible` adds `exists (project_members …)` for members and externals; `sees($project)` is the same rule for one project; every `ProjectPolicy` ability on a project starts from it. A direct policy test covers what the `{project}` binding would otherwise hide | `api/app/Domain/Slate/Services/ProjectAccess.php`, `api/app/Domain/Slate/Policies/ProjectPolicy.php` |
| D3 the creator is on it, same transaction | `CreateProject` writes the row after the project | `api/app/Domain/Slate/Actions/CreateProject.php` |
| D4 owners and admins only; an active membership of this company | `managePeople` = manages and sees; `ManageProjectPeople::add` reads the membership through Tenancy's `Companies::activeMember` (current company, status active) and answers 422 otherwise; a duplicate is 422 (unique key) | `api/app/Domain/Slate/Actions/ManageProjectPeople.php`, `api/app/Domain/Tenancy/Services/Companies.php` |
| D5 externals read-only; no notes, budget, origin, comments, emails | Resources gain `audience`; for `external`: `notes`, `budgetTier`, `origin` null, `commentCount` 0, `can` all false; comments list 404, every write 403; the same in `get_project` and `search_projects`; **and** an external's origin and budget filters are ignored, so filtering cannot reveal them (found in S4, see "Deviations") | `ProjectResource`, `ProjectDetailResource`, `ProjectPages`, `ProjectWorkController`, `ProjectQuery`, the two tools |
| D6 rows kept; they give nothing while the membership is not active | The company door refuses a disabled or departed person before any project query; rows stay; tests for leave, disable and rejoin | `ProjectPeopleAccessTest` |
| D12 the people filter for everyone, AND | `filter[people][]` (at most 10), one `exists` per person; `GET /projects/people` | `ProjectQuery`, `ProjectsController::people`, `ProjectPeople` |
| D13 notify the person added | `added_to_project` (in-app and email on by default), after commit, never the actor, mail EN/ES through the existing queue and `mail.outbound` gate | `NotificationType`, `config/prodmee/notifications.php`, `lang/*/notifications.php` |
| D16 Sícala follows D2 and D5 | `search_projects` through `ProjectQuery`; `get_project` through `ProjectAccess` and the policy, with the external filter and `people`; `currentProject` unchanged | `api/app/Domain/Slate/Sicala/Tools/` |
| D18 tests "eligible in every way but one"; e2e with a non-owner | Below; e2e `slate-people.spec.ts` with a seeded member and external, desktop EN and phone ES | `web/e2e/` |
| P1 = A no `relation` column | Not stored; read from the membership's role | migration, `ProjectPeople` |
| P2 = A removing deletes the row | `DELETE` deletes; the activity log keeps who and when | `ManageProjectPeople::remove` |
| P3 = A comments 404 to an external | `comments()` answers 404 when `comment` is denied | `ProjectWorkController` |
| P4 = A owners and admins may be on the list | Allowed; they see every project anyway | — |
| P8 = A first four people and a count | `people` and `peopleCount` per card, in a fixed number of queries (tested) | `ProjectsController::index` |
| P9 = A the filter's choices | People on the live projects the viewer can see; never emails | `ProjectPeople::onVisibleProjects` |
| P15 = A, C7 `company:add-member` | Seeds and tests only; refuses in production before reading anything (test) | `AddMemberCommand` |
| P18 = A | Externals show as avatars; no "Coprod" | web |
| Ruling (Pedram, 2026-11-15): externals keep the Projects list and get no Board | As built in P2-01 (P7) and kept: an external has Projects with "Your projects", no Board, no New project. The prototype gives externals no navigation (1511) and a "Your projects" list (1588–1597). The walk's W9 wrongly said Board and was corrected (F2) | `P2-02-walk.md` W9 |
| R1 (review) `audience()` fails closed | Only owner, admin and member are internal; any other or missing role gets the external audience (seven-role test; WR1) | `ProjectAccess::audience` |
| R2 (review) the notification opens the project | `notificationTarget` asks the project in the notification's own company; seen → the project (and that company active), otherwise the notifications page (unit tests; WR2, WR2b; e2e) | `web/src/shared/notifications/` |
| R3 (review) the e2e wait for the code limit | Accepted as built (`fe836a7`, "Deviations" 2) | `web/e2e/` |
| R4 (review) C3 and C4 | For the record: C3 and C4 are D7 amendments (a) and (b) | plan |
| C6 a deleted `company_user` row | Memberships are hard-deleted on leave, so no key to `company_user` (it would block leaving, or delete the rows); `user_id` → `users`; the add action is the rule. Rows stay and give nothing; rejoining restores access (tested). See "Deviations" for the plan line this changes | plan, half 1 design |

## Tests

**New (API, Pest):**
- `Slate/ProjectPeopleAccessTest`: a member sees only the projects they are on, an owner and an
  admin see all · an external sees only theirs, read-only (403 on every write route: fields, stage,
  checklist, comment, delete comment, link, archive, create) · an external never receives notes,
  budget tier, origin, comments or emails (list, page, comments route; a member on the same project
  gets them all) · leave keeps the rows, which give nothing; rejoining restores access (C6) · a
  disabled membership's rows give nothing; re-enabled, they give access again · same person, other
  company · the policy asks about the project, not only the role (behind the binding).
- `Slate/ProjectPeopleTest`: owners and admins add an active member, recorded and told · members
  and externals on the project cannot add themselves or others, or remove · only an active
  membership of this company not already on it (dataset: disabled, other company, unknown, already
  on, not a uuid) · removing deletes and records; not on it 404; archived 409 · everyone who sees
  the project sees its people, never an email; people who left are not listed · the mail is in the
  person's language and leaves only while `mail.outbound` is on.
- `Slate/ProjectPeopleFilterTest`: AND · the choices are the people on projects the viewer can see ·
  four people and the count per card, in a fixed number of queries · an external's origin and
  budget filters are ignored · at most 10 ids, a list of uuids.
- `Tenancy/AddMemberCommandTest` (S1): adds by slug or id and records `member.added` · `--dry-run` ·
  refusals · refused in production (C7).
- `Sicala/SlateToolsTest`: search and get for a member, an external and an owner · currentProject
  for a member and an external on and off the project, and an owner not on it.
- `Slate/SchemaTest`: a person is on a project once, and only on a project of that company.
  `Slate/ProjectsTest`: the creator is on the project, in the same transaction.

**Changed (inventory I15):** 26 existing test functions in `MoveProjectStageTest` (6),
`ProjectWorkTest` (10), `ProjectsTest` (7) and `SlateToolsTest` (3) now put the acting member on
the project (`makeProject(…, ['people' => [$member]])`), so each keeps testing what it tested; two
more in `ProjectWorkTest` put the comment's author (and the "other member") on it; three in
`ProjectAccessTest` (the role dataset, archive and restore, the external's empty list) were renamed
or given a project row. The `can` shape gained `comment` and `managePeople` in the assertions.

**New (web, Vitest with axe):** `doors/slate/people.spec.ts`: the People section without and with
`managePeople` (the picker offers active members not on the project, add, remove after confirming),
the server's message under the picker, the avatars and "+N", the people filter's request
parameters, ticking and unticking, and no origin or budget filter for an external.

**New (e2e):** `slate-people.spec.ts`, desktop EN and phone ES: the owner adds a member and an
external, the card's avatars, the people filter (AND, `expectOverlay`), the member is told and sees
only that project, the external's read-only board and page, removal (confirmation through
`expectOverlay`) ends the external's access.

## Gate board

**Final: `P2-02-gate-board-walk.txt`, at `ddc9374`, run at the commit with a clean tree** (the
header shows the SHA and no modified file): **19 of 19 commands exit 0.** API 778 tests (4611
assertions), Larastan max with no errors, Pint, composer audit; web typecheck, lint, format, 195
unit tests (47 files), i18n parity, npm audit; contract; e2e on the production build **28 passed, 4
skipped by design**, and on the dev server 28 passed, 4 skipped; web and image smoke tests;
actionlint. `827c0d6` adds only that board file.

Earlier boards, each kept verbatim:
- `P2-02-gate-board-run1.txt`, at `84a58e3`: **red.** Its e2e step exited 1 (the per-IP code limit,
  "Deviations" 2; the board's own last line still said `exit 0`; I read every step's exit code).
- `P2-02-gate-board.txt`, at `fe836a7`: 19 of 19 commands exit 0 (769 API tests, 190 web); the board
  of the review draft.
- `P2-02-gate-board-walk-run1.txt`, on the walk fixes before commit: **red.** Larastan (the new F3
  test read the JSON untyped) and the contract (the regenerated spec and client were not staged; it
  also showed `person.id` untyped).
- `P2-02-gate-board-walk-run2.txt`: green, but **run on an uncommitted tree** (its header shows
  `8c2e0a7` and modified files). **Refused by Claude**; from then on every gate board is run at a
  commit.

Before the gate boards, two e2e runs of the new spec failed on the spec itself, both kept whole
in `web/test-results/runs/`: the "added" toast locator matched two toasts (`2026-11-15T05-26-18-542Z`),
then the removal check read the picker, which correctly offers the removed person again
(`2026-11-15T05-28-31-057Z`). Both assertions were narrowed; the product behaved as specified.

## Break-reverts

`P2-02-break-reverts.md`: **16 from the build** (at `fe836a7`; 16 of 16 made the named tests fail
and reverted clean) **and 8 for the walk fixes** (8 of 8 failed as expected and were restored
byte-identical): BR13 re-run because F6 changed its rule, and WF1, WF3, WF3w, WF6, WR1, WR2, WR2b
new. The walk-fix mutations ran before the commit, so each file was restored from a byte copy, not
`git checkout`; WF3 was re-run after the person id moved into the view. The plan's line "the
composite key to `company_user` dropped" is replaced, because C6 removed that key (BR8 and BR9 cover
what took its place).

## Walk and walk fixes

`P2-02-walk.md`. First walk by Pedram at `8c2e0a7`; re-walk at `827c0d6` **passed** (F1, F3, F6, R2,
W16, phone width, Spanish).

| # | Finding | Outcome |
|---|---|---|
| F1 | The people filter did not mark externals; its heading sat against the top edge | Fixed: "{name} · External" as the picker; the notification panel's padding |
| F2 | W9 said externals see the Board | Walk list corrected: externals have Projects, not the Board (ruling above) |
| F3 | Activity said "added a person to {project}" | Fixed: `person` `{id, name}` on the activity resource, named at read time (still named after they leave), EN and ES |
| F4 = DX1 | W16: "This invitation was sent to a different email" after leave and re-invite | No defect: the re-invitation went to a misspelled address. Leave → re-invite → accept test added; it passed with no code change |
| F5 = DX2 | Admin: "Second factor not set up" for Pedram's account | No defect: that account never had a second factor; the console had been used as Ops Admin |
| F6 | Sícala reported an external's hidden fields as empty | Fixed: `get_project` and `search_projects` leave the keys out for an external; the HTTP API is unchanged |
| F7 | `**bold**` raw in the Sícala panel | P1-06 behaviour (plain text); TD-057, not built |

## Live AI

Pedram ran `--group=live-ai` at `827c0d6` with his own key: **5 passed (45 assertions), 19 calls,
US$0.00188.**

## Deviations and honest limits

1. **S1 was committed red, then amended.** The commit was chained after `composer test` with `;`, so
   7 failing tests (my helper `addMember(array)` clashed with an existing helper) went into the first
   S1 commit; it was fixed and amended to `7aa6bef` before anything was built on it. Since then every
   commit was made only after reading each gate's exit code.
2. **The e2e sign-in now waits out the per-IP code limit once.** `slate-people.spec.ts` signs in two
   more people per project; the suite is fast enough that the phone notifications journey asked for
   the seventh code from 127.0.0.1 inside one minute and got 429 (P1-01 allows 6). The limit is not
   changed. `signInByCode` now, on a 429, waits for the server's `Retry-After`, asks once more and
   requires 202. **For Claude:** this is a wait, not a retry of a failed test (retries stay 0); the
   alternative is fewer sign-ins in the suite (for example one person who is first a member, then
   made external).
3. **C6 changed one planned test line.** The plan's "raw insert 23503 for another company's person"
   assumed a key to `company_user`. With `user_id → users`, the database cannot know a person's
   companies; the rule is the add action (API 422, tested with a disabled membership, another
   company's membership, an unknown id, a duplicate and a non-uuid; BR8). The database still refuses
   a row pointing at another company's project (23503, tested; BR9).
4. **An external's origin and budget filters are ignored (not in the plan).** Found while building
   S4: with the fields hidden, `filter[budgetTier]=…` would have told an external a project's budget
   by whether it came back. The filters are now ignored for externals (tested; BR10) and the web
   does not offer them.
5. **Activity rows do not name the person.** `project.person_added` and `project.person_removed` keep
   the person's id (`person`, uuid) with the project as the subject, so the activity page reads
   "Ana added a person to The Border". Naming the person would need the activity page to resolve
   a property id, which it does not do today. **For Claude:** keep, or resolve `person` to a name in
   the activity page (a small change in `CompanyActivityController`).
   **Resolved by the walk (F3):** the activity resource gains `person` (`{id, name}`), named at read
   time, so the row reads "Ana added Mia to The Border" (`P2-02-walk.md`).
6. **The notification does not name the project.** `added_to_project` stores the project's id only
   (notification data are codes and ids; the mail job runs in no company, so it does not read
   titles). The bell and the mail say "Ana added you to a project in Acme Films"; the mail links to
   the notifications page. Notification data gained a `uuid` rule for this.
   **After the walk (R2):** opening the notification in the app opens the project when the person
   can still see it, otherwise the notifications page.
7. **People who left or are disabled are kept but not listed.** Their rows stay (D6, C6) and the
   People list, the card avatars and the filter's choices show only people with an active membership.
8. **Externals cannot read the company's own formats and genres list** (`ProjectOptionPolicy::viewAny`
   is for owners, admins and members, as in P2-01). An external's board and filters use the names
   inside each project; the web's options store already treats 403 as an empty list.
9. **`CurrentCompany` carries the member's user id**, set with the membership by the `company`
   middleware (setter S1) and the stream's re-entry (S5), cleared by `runAs` and `clear`. No setter
   is added; `tenancy.md` gets the note in the docs commit.
10. **Not done here, by design:** half 2 (S7–S13). The D19 docs for half 1 (`03-DATA-MODEL.md`,
    `MIGRATION-PLAN.md`, `tenancy.md`, tech-debt TD-053 and TD-057, change log, resumption) are in
    the close commit; `pii-map.md` (v1.7) was already updated in S1.
11. **Live-ai not run by me.** The offline Messages API contract test passes with `get_project`'s new
    `people` field. Pedram ran it at `827c0d6`: 5 passed (see "Live AI").

## Translation keys

EN and ES, parity checked: `slate.people.*` (14), `slate.filters.people`, `peopleCount`,
`peopleHint`, `noPeople`, `slate.project.externalNotice`, `slate.list.columns.people`,
`notifications.types.added_to_project`, `preferences.types.added_to_project`,
`activity.events.project.person_added` / `person_removed` and their event names; API:
`notifications.mail.added_to_project`, `slate.validation.person_not_member` /
`person_already_on`, validation attributes `membershipId`, `filter.people`, `filter.people.*`, and
the `list` rule.

## Walk

`P2-02-walk.md`: W1–W18, desktop and phone, EN and ES; as owner, member and external (and an
admin, optional). Walk and re-walk passed (see "Walk and walk fixes").

## Spot-checks performed

By Claude, read-only:
- git state at `8c2e0a7`, `3d3870f` and `827c0d6`: clean, not pushed.
- `ProjectAccess` (`visible`, `sees`, `audience` failing closed) and `ProjectPolicy`, read in full.
- `ProjectQuery`: search covers title, logline and tagline only; an external's origin and budget
  filters are ignored.
- Gate board at `ddc9374`: header clean, every command `exit=0`, counts as reported.
- Break-reverts: every heading, exit code and restore line read; outputs read for BR1–BR3 and WR1.
- Prototype 1511 and 1588–1597 read for the externals ruling.
- Not checked: Pedram's dev database (DX1 and DX2 are Claude Code's account); the web diffs line by
  line (covered by the walk and e2e).

## For clearance

- Deviation 2: accepted (R3). Deviation 5: resolved by the walk (F3). C3 and C4: D7 amendments (a)
  and (b) (R4).
- Push held for Claude's clearance and Pedram's go. Half 2 (S7–S13) waits for its addendum.

Provenance: drafted by Claude Code, reviewed by Claude.

---

# Half 2: co-productions — review

Status: **Closed — approved** · 2026-11-16 · Drafted by Claude Code, reviewed by Claude · Branch
`chunk/p2-02-access`, pushed · CI: red at `4104000` (https://github.com/pedram-kh/prodmee-platform/actions/runs/43783482686), green at `ae074db` after the CI fix
(https://github.com/pedram-kh/prodmee-platform/actions/runs/43785948088) · Tip: see "Half 2 commits".

PROD-DATA RISK: NONE. No environment exists. Three new, empty tables (`company_partner_codes`,
`project_companies`, `partner_project_members`); no migration writes a row; no existing table is
altered.

## What we built and why (half 2)

A company can now co-produce a project with another company:
- **A partner code** in Company settings (owners and admins). Nobody can search for companies; a
  partner is invited with the code its owners give out.
- **Invite** (the owner company's owners and admins), with **read** or **edit** access. An unknown
  code says so and creates nothing; 10 attempts an hour per company. A pending or declined
  invitation never names the company.
- **Accept, decline, leave** (the partner's owners and admins, not its members). Before accepting
  they see only who invites, the project's title, who sent it, the access and the date (C9).
- **On the partner's board**, a shared project shows "Coprod" and the owner's name. The partner's
  owners and admins see it; its members only when the partner puts them on it (members only, never
  externals).
- **Read** partners see the creative fields, links, checklist, budget and people; **edit** partners
  also change fields, the checklist, links and the stage, and take part in the comments. Neither
  ever sees internal notes, origin or emails, and neither can archive, restore, manage people or
  partners.
- **The owner keeps control:** changing the access or removing a partner ends access at once, even
  for a write in flight (C2). Archiving keeps the partnership and tells the partner (C5). A
  suspended owner's shared projects disappear from the partner (C8).
- **Every partner write** is in the owner's activity log with the person and the partner company;
  partnership events are in both companies' logs; the partner's own people only in the partner's.

### Prototype coverage (as built, half 2)

Lines are in `docs/reference/prodmee-slate-content-crew-ep_vJul23l.html` (vJul23).

| Feature or screen | Coverage | As built |
|---|---|---|
| Co-producing companies on a project | Partly | **Matches** "Ticked companies see this project in their own slate too. The owner above keeps control of it." (2569). **Differs (D7, D8):** invited by company code, accepted by the partner's owners or admins first, read or edit; the prototype ticks any company with no consent (1483–1485, 1761) |
| A partner's own people | Partly | **Matches** members see a shared project only if listed (1485). **Differs (D9, P16 = B):** the partner's owners and admins choose, members only, in the partner's own table |
| Shared project on the partner's board | In the prototype | `inCompany` 1476–1477; the owner's name (`card-co`, 1708) on every shared card |
| Owner × Partner on the one-pager | In the prototype | `_coLine` 2472, on the partner's view; the owner sees "Coprod" under the title |
| "Coprod" badge and filter | Partly | **Differs (D12):** one meaning, a partner company (the prototype's filter meant externals, 2352–2354) |
| Company code in Settings | Not in the prototype | D7 |
| Invitations: accept, decline, remove, leave | Not in the prototype | D7, C9 |
| Notifications for partnerships | Not in the prototype | P17 = A, P20 = A |
| Activity for partner writes | Not in the prototype | P13 = A: `as_company_id` |
| The cross-company door (X5) | Not in the prototype | D15: `PartnerAccess` (X5a–X5d), setter S7 |

## Half 2 commits

| SHA | Commit |
|---|---|
| `8f78765` | P2-02: half 2 addendum |
| `49be30d` | P2-02: half 2 rulings and conditions (P19–P21 A; C8–C11) |
| `7708e13` | S7 tenancy rows S7 and X5a–X5e, the co-production tables, PartnerAccess, setter S7 |
| `3d93d47` | S8 partner codes, invitations, accept, decline, access, remove, leave |
| `fdaac9f` | S9 partner reads: the binding, board and list, children, audiences, filters |
| `1a451a1` | S10 partner writes through setter S7, with the grant re-read (C2) |
| `4fee2aa` | S11 partner people (members only) and Sícala for partners |
| `a515548` | S12 web: partner code, partners, invitations, the shared project, shared cards |
| `4c460b4` | S13 e2e co-production by a partner with no owner membership; two fixes it found |
| `821f117` | the company settings spec mocks the partner code (first half 2 board) |
| `d9941d4` | P2-02: half 2 review draft, break-reverts, gate boards, walk list (docs only) |
| `606cfc9` | P2-02: walk fixes (half 2): G1–G4, the unhandled-error fix |
| `2327a18` | P2-02: walk fixes (half 2): gate board, break-reverts, review, screenshots (docs only) |
| `f385183` | P2-02: review fixes (half 2): R5, R6, R7 |
| `4104000` | P2-02: half 2 review and close (docs only; with the live-ai ruling); **CI red** |
| `10b7eb7` | P2-02: CI fix (half 2): the card's row wraps; the geometry check with a wider font |
| `ae074db` | P2-02: CI fix (half 2) recorded (docs only); **CI green**: https://github.com/pedram-kh/prodmee-platform/actions/runs/43785948088 |
| (next) | P2-02: CI run recorded and close (docs only: this review, the change log, Resumption Part 2) |

## Conditions and rulings, and how each was met

| Item | How it was met | Where |
|---|---|---|
| C1 the `partner` role, bound to the granted project | Inside `asPartner`, `role()` is `'partner'`; `partnerRole()` keeps the person's role at the partner; `partnerGrant()` the grant; `ProjectAccess::visible`/`sees` see only the granted project; nested `asPartner` and `runAs` refused; restored on exit. Tests: a partner owner with edit inside S7 cannot archive, restore, manage people, options, members, invitations, delete another's comment, or find another project; by route, the same (PartnerWritesTest C1) | `CurrentCompany.php`, `ProjectAccess.php`; `PartnerSetterTest`, `PartnerWritesTest` |
| C1 finding | `MembershipPolicy`, `InvitationPolicy`, `CompanyPolicy` used `CompanyRole::from` on the current role (a 500 for `'partner'`); now `tryFrom` (refused) | the three policies; `PartnerSetterTest` |
| C2 the grant re-read in the write's transaction | `PartnerWrite::run`: transaction, `lockActiveGrant` (`FOR SHARE`; active; owner active; the person still on it), 404 if gone, 403 if read, then `asPartner` around the unchanged action. Two-process tests: removal and edit → read while the write waits | `PartnerWrite.php`; `ConcurrentPartnerWriteTest` |
| C5 archived projects and partnerships | Partnerships kept on archive; the partner told (in-app); read-only and "Archived only" for the partner; writes 409; invite 409; accepting waits for a restore, declining allowed; removing and leaving allowed; adding partner people 409, removing allowed | `ManagePartnerships`, `ManagePartnerPeople`, `ArchiveProject` |
| C8 company status | A suspended partner: refused at its own door (`SetCurrentCompany.php:62-63`), tested. A suspended owner: `PartnerAccess` requires `owner.status = active` in every grant read and in C2's re-read; its invitations are hidden and cannot be accepted | `PartnerAccess.php`; `PartnerReadsTest`, `PartnershipsTest`, `PartnerSetterTest` |
| C9 pending invitation fields | Exactly `id, ownerCompany, projectTitle, invitedBy, access, invitedAt`; asserted key by key; logline and notes absent | `PartnerInvitationResource`; `PartnershipsTest` C9 |
| C10 refused fields | `ProjectRequest` prohibits `notes` and `origin` for a partner: 422, nothing written (also a mixed body) | `ProjectRequest.php`; `PartnerWritesTest` C10 |
| C11 e2e by a non-member | Gamma Pictures' owner, never in Acme: makes the code, accepts, edits, is narrowed to read, leaves | `slate-coproduction.spec.ts` |
| D7 (a) unknown code | `422 code_not_recognised`, nothing created, `project.partner_code_failed` in the owner's log (no code), logged without it; 10 attempts an hour per owner company (P21 = A) | `ManagePartnerships::invite` |
| D7 (b) the partner's owners and admins | `coproduce` = owner or admin of the current company; members 403 (accept, decline, leave, invitations, partner people) | `ProjectPolicy::coproduce` |
| P6 = A | The owner's list names the partner only once accepted; a decline notification names nobody | `ProjectPartnersController` |
| P11 = A | Edit moves the stage, through S7 | `ProjectsController::move` |
| P12 = A | People lists show both companies' people, names and photos only | `PartnerAccess::people` |
| P13 = A | Partner writes carry `as_company_id` in the owner's log | `Activity::company` |
| P14 = A | One query over own and shared projects, the same sort and cap | `PartnerAccess::boardQuery` |
| P16 = B | A partner adds its members only; an external is 422 | `ManagePartnerPeople` |
| P17 = A, P20 = A | Invited, accepted, declined, removed, left; archived and restored in-app only | `NotificationType`, `config/prodmee/notifications.php` |
| P19 = A | Partner people in the partner's log only | `ManagePartnerPeople` |
| D11 origin | A partner sees the budget, never origin or notes; an origin filter ignores shared rows | resources, `ProjectQuery` |

## Tests (half 2)

New API test files (`tests/Feature/Coproduction/`): `PartnerSetterTest` (setter S7, grants, C1, C2,
C8), `CoproductionSchemaTest`, `PartnerCodesTest`, `PartnershipsTest` (D7 a/b, P6, C5, C8, C9,
P17, P20), `PartnerReadsTest` (D9–D12, P12, P14, C5, C8, the third company), `PartnerWritesTest`
(D8, P11, P13, C1, C5, C10), `PartnerPeopleTest` (D9, P16, P19, C5, C6); `Concurrency/
ConcurrentPartnerWriteTest` (C2, two processes); `Sicala/SlateToolsTest` (D16, the third company).
Changed: `OpenApiTest` (37 company operations), `TenancyArchTest` (asPartner, the new models),
the `can` shape in three half 1 assertions.

Web: `doors/slate/partners.spec.ts` (partner code, Partners section, invitations, shared project
panel, shared cards, no Move on a read-only card, the empty board as a focusable region), with
axe. e2e: `slate-coproduction.spec.ts` (C11), desktop EN and phone ES.

## Gate board (half 2)

Every half 2 board, each run at its commit with a clean tree:

| Board | Commit | Result |
|---|---|---|
| `P2-02-gate-board-half2-run1.txt` | `4c460b4` | **Red**: the web unit step exited 1 (3 unhandled errors; fixed in `821f117`) |
| `P2-02-gate-board-half2.txt` | `821f117` | 19 of 19 exit 0 |
| `P2-02-gate-board-walkfix2.txt` | `606cfc9` | 19 of 19 exit 0; "Unhandled error" 32 → 0 |
| `P2-02-gate-board-review2.txt` | `f385183` | 19 of 19 exit 0: API 857 tests (5137 assertions), web 220 unit tests (49 files), e2e 30 passed and 4 skipped by design on both builds, 0 "Unhandled error" |
| `P2-02-gate-board-cifix.txt` | `10b7eb7` | 19 of 19 exit 0: API 857, web 220 unit tests, e2e 30 passed and 4 skipped on both builds, 0 "Unhandled error" |

The first green board, in detail:

`P2-02-gate-board-half2.txt`, at `821f117` with a clean tree: **19 of 19 commands exit 0.** API 849
tests (5081 assertions), Larastan max, Pint, composer audit; web typecheck, lint, format, 204 unit
tests (48 files) with no errors, i18n parity, npm audit; contract; e2e **30 passed, 4 skipped by
design** on the production build and on the dev server; web and image smoke tests.

**The first half 2 board, at `4c460b4`, was red** and is kept as `P2-02-gate-board-half2-run1.txt`:
its web unit step exited 1. All 204 tests passed, but the run ended with 3 unhandled errors:
`CompanySettingsPage` now mounts the partner code, whose request its spec did not mock (fixed in
`821f117`). My own earlier `npm run test | grep` had shown "204 passed" and hidden it, which is
the trap recorded in Resumption; the board caught it.

Before the boards, the first e2e run of the new spec failed on both projects (kept whole in
`web/test-results/runs/2026-11-15T16-30-44-093Z`): axe `scrollable-region-focusable` on Gamma's empty
board, a real defect fixed in `4c460b4` (see "Deviations" 1b).

## Break-reverts (half 2)

In all, **39 mutations, 39 failed their named tests, 39 reverted clean**: 22 from the build
(BR17–BR38, at `4c460b4`; BR28 run again at `821f117`, see below), 11 for the walk fixes (BR39–BR49,
at `606cfc9`) 5 for the review fixes (BR50–BR54, at `f385183`: R5 one, R6 two, R7 one unit and
one e2e), and 1 for the CI fix (BR55, at `10b7eb7`).

The build's 22:

`P2-02-break-reverts.md`, "Half 2 break-reverts", at `4c460b4`: **22 of 22 mutations failed their
named tests, 22 of 22 reverted clean**, with one honest note: **BR28 (a read-only partner's write
allowed by the policy) survived its first run**, because `PartnerWrite` also refuses a read grant on
every write route; with the page test that asserts the policy's `can.update` named as well, it
fails (run again at `821f117`).

## Deviations and honest limits (half 2)

1. **Two defects found by the e2e, fixed in `4c460b4`.** (a) The edit page sent `origin` and
   `notes` for a partner, which C10 refuses, so a partner could never save it; the page now hides
   and omits both for any audience other than internal. (b) axe `scrollable-region-focusable` on
   an **empty** board (a P2-01 latent issue: every e2e board so far had cards): it is now a labelled
   region that takes focus when it has no cards (spec added).
2. **The same-person journey (Acme ↔ Beta) was not written.** C11 allowed it as a second journey; the
   Gamma journey covers acceptance, edit, read and leave by a non-member. The read-only partner's
   board (no Move) is covered by the web spec and the walk (H16).
3. **Notifications for partnerships open nothing yet.** Closed by walk fix G4 (`606cfc9`): they
   store the recipient's company and open the project or the board there.
4. **The edit page's format and genre lists are the partner's own options.** A shared project with
   one of the owner's own formats keeps it when saved (sent as its id and resolved inside S7), but
   the partner cannot choose another of the owner's own formats; built-in ones work. Recorded as
   **TD-058**.
5. **Partner reads go through `PartnerAccess` only (X5a–X5d), not through S7.** The addendum named
   S7 for writes; reads of a shared project's children are `PartnerAccess::rows()` and
   `loadOptions()`, each scoped to the owner and the granted project id. `Companies` (Tenancy) is
   listed under X5b, X5c and X5e for the roles and managers it reads in the other company.
6. **`Activity` accepts `as_company_id` (uuid) on any company event.** It is added only inside S7;
   a caller could add it elsewhere, but every value is checked as a uuid.
7. **Live AI:** see "Live AI (half 2)" below.
8. **Docs (D19) for half 2: done in the close commit:** `03-DATA-MODEL.md` v1.7 (the three tables as
   built), `MIGRATION-PLAN.md` v1.3 (nothing to import), `tenancy.md` v2.2 (X5a–X5f and S7 checked
   against the code; the listed test names corrected: `PartnerAccessTest` and
   `PartnerIsolationTest` never existed, the tests are `PartnerReadsTest` and `PartnerSetterTest`),
   `pii-map.md` v1.8 confirmed against the migrations, tech debt v1.3 (TD-053 closed, TD-058), the
   change log (Proposed).

## Walk (half 2)

`P2-02-walk.md`, "Half 2 walk": H1–H25, two companies, owner, admin and member on each side, read
and edit partners, desktop and phone, EN and ES.

## Walk fixes (half 2), `606cfc9`

Pedram's walk at `d9941d4`: H1–H24 pass, desktop and phone; H25 not walked; H2 as built (members
have no Company settings). Findings G1–G5, the fixes and the re-walk list are in `P2-02-walk.md`,
"Half 2 walk by Pedram". PROD-DATA RISK: NONE (no new table, no migration; notification `data`
gains `company` on new rows only).

| # | What changed | Rule changed? | Tests |
|---|---|---|---|
| G1 | People grouped by company, owner first, "Owners and admins of {company} also see this project."; `companyId` per person and `meta.companies`; a partner never sees another partner; the owner removes only its own people | No (presentation; X5c as listed) | `PartnerReadsTest` (walk G1 ×2), `ProjectPeopleTest`, `people.spec.ts` (grouped ×3); BR43, BR46 |
| G2 | **P13 = B**: a partner write is in both logs; the partner's row written in the partner company after S7, about the partnership; titles through **X5f** (tenancy.md v2.1); "a project no longer shared" after the end | Yes: ruling P13, new listed read X5f | `PartnerWritesTest` (G2 ×5), `activityText.spec.ts`; BR39–BR41, BR47 |
| G3 | The card after the inspiration; container queries at 220 and 180 px; the `PeopleStack` overlap rule that was never applied (second `:deep()`), fixed; bar 4 px red | No | `partners.spec.ts` (card ×2), e2e `expectCardFits` at 1920/1440/1280 px with four avatars and "+10", the phone (people journey) and the partner's board; BR48 |
| G4 | Co-production notifications store `data.company` (the recipient's company) and open the project there, else that company's board | Yes (notification data) | `PartnershipsTest` (each type's data), `NotificationList.spec.ts` (co-production ×4); BR42, BR45 |
| — | Unhandled errors: `apiFetch` never rejects (status 0; a non-JSON body is empty); `guard()` fails on "[Vue warn]: Unhandled error"; an e2e abort step | Yes (client) | `http.spec.ts` ×2, the e2e step; BR44, BR49 |

**Gate board** `P2-02-gate-board-walkfix2.txt`, at `606cfc9` with a clean tree: **19 of 19 exit 0.**
API 856 tests (5131 assertions); Larastan max; Pint; web 216 unit tests (48 files) with no errors;
i18n parity; contract; e2e **30 passed, 4 skipped by design** on the production build and on the dev
server; **0 "Unhandled error" warnings** (32 at `821f117`); web and image smoke tests.

**Break-reverts** (`P2-02-break-reverts.md`, "Walk fixes (half 2)"): **BR39–BR49, 11 of 11 failed
their named tests, 11 of 11 reverted clean.** BR49 failed on the missing "could not be loaded"
notice (the section stays empty), before `guard()` was reached.

**Screenshots** refreshed in `P2-02-screenshots/` (board desktop EN and phone ES, the 1280 px board,
the external's and the partner's boards), from an e2e run at `606cfc9`. The external's board
shots were replaced by `47-external-projects` at `f385183` (R7).

**Deviations, for Claude:**
1. **The unhandled-error fix is central, not the per-component `attempt()` I proposed.** `apiFetch`
   resolves with status 0 instead of rejecting. Status 0 is not in the generated types; every caller
   reaches success only through a 2xx check (audited), so it behaves as a failed answer.
2. **X5f also names a pending invitation's project** (status invited), which C9 already shows the
   partner; "no longer shared" covers ended, declined and removed rows and a suspended owner.
3. **Notifications created before `606cfc9`** have no `data.company` and lead to the notifications
   page (local data only).
4. **The grouped People list has no e2e screenshot** (the e2e partner journey has no people list
   step with two companies); it is covered by the API and unit tests and by re-walk G1.
5. Earlier half 2 deviation 3 (notifications open nothing) is closed by G4.

## Review fixes (half 2), `f385183`

Claude's review at `2327a18`: approved with conditions. Re-walk by Pedram passed (G1–G4, the
stopped-API check, Spanish, phone width). PROD-DATA RISK: NONE (no table, no migration).

| # | Condition | As built | Tests | Break-revert |
|---|---|---|---|---|
| R5 | A 2xx whose body cannot be read or parsed is a failure, not success with `{}`; 204, 205, 304 unchanged | `apiFetch`: a 2xx body that cannot be read, is empty or is not JSON returns status 0; 204, 205 and 304 keep their status with `{}`; any other status keeps its code with `{}` | `http.spec.ts` (HTML 200, empty 201, cut-off JSON 200, a body that fails to read; 204/205/304) | BR50 |
| R6 | `as_company_id` only while `partnerGrant()` is set, equal to the grant's partner company | `Activity::company` refuses `as_company_id` outside S7 or with another value (`InvalidArgumentException`); the property's rule exists only for a write inside S7, so `account` and `platform` rows refuse it too | `PartnerSetterTest` "review R6" (outside S7, a wrong value, the right value, an account row) | BR51, BR52 |
| R7 | Can an external open `/board` by address? | **Yes, it could.** The board's route is `/slate`; the navigation hides it for externals, but the address opened the board, and the e2e external journey used it (hence the screenshot's name). Now `BoardPage` sends an external to `/projects` as the navigation does, without loading the board, also after a switch to a company where they are external | `board-external.spec.ts` (external by address, member stays, switch to external); e2e `slate-people.spec.ts`: `/slate` → `/projects`, the external's list; screenshot renamed `47-external-projects` | BR53 (unit), BR54 (e2e) |

R7: the server never gave an external more than the Projects list does (the board reads the same
`GET /projects`, with the same audience rules); the defect was the page, not the data.

## Claude's accepted deviations (half 2)

1. **The central `apiFetch` change** for the unhandled errors (status 0 instead of a rejection),
   with R5 for a 2xx whose body cannot be read.
2. **X5f names a pending invitation's project** in the partner's log, as C9 already shows it.
3. **Older notifications** (before `606cfc9`) have no `data.company` and lead to the notifications
   page (local data only).
4. **No screenshot of the grouped People list**; covered by the API and unit tests and the re-walk.
5. **Partner reads go through `PartnerAccess` only** (X5a–X5f); setter S7 is for writes only.

## Live AI (half 2)

**Ruling (Pedram, 2026-11-16; `PROCESS.md` §3, `07-TESTING.md`):** automated Sícala tests keep the
recorded replies; a chunk's real-API evidence is Pedram's walk, with a Sícala step for each tool the
chunk changes, on his dev server against the real service; the live-ai group is run by Pedram only
when Sícala's core changes (streaming, proposals, usage recording), and the kickoff says so.

- **Half 2:** the evidence is **H24** (the partner owner, against the real service): passed. The
  live-ai group was **not run** for half 2, by this ruling.
- **Half 1:** W18, and the live-ai run at `827c0d6` (5 passed, 19 calls, US$0.00188).

## H25

Walked by Pedram (2026-11-16): **passed** (suspending Acme hides the shared project from the partner;
reactivating brings it back; C8).

## Spot-checks performed (half 2)

By Claude, read-only:
- git state at `d9941d4` and `2327a18`: clean, not pushed.
- `CurrentCompany::asPartner` read in full: starts only in the grant's partner company, role
  `partner`, nesting and `runAs` refused, restored on exit.
- `PartnerWrite::run` and `PartnerAccess::activeGrants` read: active partnership, active owner
  company, the caller's company is the partner, a partner member must be on it; the grant re-read
  under a shared lock inside the transaction.
- The `http.ts` change read; R5 raised from it.
- Gate boards at `821f117` and `606cfc9`: header clean, every command `exit=0`, counts as reported;
  "Unhandled error" 32 → 0 confirmed by count.
- Break-reverts: every heading and exit line for BR17–BR49 read; BR28's second run noted.
- Not checked: the web diffs line by line; the two-process tests were not re-run by Claude.

Provenance: drafted by Claude Code, reviewed by Claude.

## CI red at `4104000`, and the fix

- **Run:** https://github.com/pedram-kh/prodmee-platform/actions/runs/43783482686: **failure**.
  `api`, `web`, `contract` and `image` passed; `e2e` failed one test (desktop, 28 passed, 3 skipped
  by design): `slate.spec.ts:343` "the board fills the viewport", at the walk G3 card check:
  `1440: the card fits` → `card__budget mono: 390.0–439.0 outside 296.0–438.0`.
- **Cause:** the narrow card fitted four avatars, "+10" and `$10–20M` on one line only with this
  Mac's fonts; on the CI runner the mono budget is about 3 px wider and ended 1 px inside the
  card's padding. The layout depended on the font's width.
- **Fix (`10b7eb7`, Claude's constraint: no pixel breakpoint tuned):** the people-and-budget row
  wraps; when they do not fit, at any font width, the budget moves to its own line, right-aligned.
  Nothing shown changed. `expectCardFits` now also measures with the budget and "+N" at least 10%
  wider (letter spacing through CSSOM: the CSP refuses a style tag) and checks that the budget never
  overlaps the people and is right-aligned on its own line; the fullest card is checked at 1920,
  1440, 1280 and 375 px. Gate board `P2-02-gate-board-cifix.txt` 19 of 19; BR55 (the wrap rule
  removed) fails at `1920: the card fits with a wider font`.
- **On the way:** the fix commit was first made with a stylelint error (`row-gap` overridden by
  `gap`); it was amended before any board or push, so `10b7eb7` is the only fix commit.
