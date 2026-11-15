# P2-02 Project access and co-productions — review (half 1: members and externals)

Status: **Half 1 closed — approved** (2026-11-15; re-walk passed, push cleared by Claude at
`c1d0e18`, Pedram's go) · Drafted by Claude Code, reviewed by Claude · Branch `chunk/p2-02-access`,
pushed · Tip: see "Commits" · CI: green at `c1d0e18`, https://github.com/pedram-kh/prodmee-platform/actions/runs/43729056029 (api, web, contract, image, e2e)
Half 2 (co-productions, S7–S13) is cleared in outline only and not built: no half 2 code until its
addendum is cleared after half 1 is pushed.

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
