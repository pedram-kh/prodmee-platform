# P2-01 Projects, the stage board, checklist, comments and links — review

Status: Closed — approved (2026-11-15; re-walk passed, push cleared by Claude, Pedram's go) ·
Author: Claude Code · Branch `chunk/p2-01-projects`, pushed · Tip: see "Commits" · CI: green at
`b2fe66e`, https://github.com/pedram-kh/prodmee-platform/actions/runs/43675890685 (api, web, contract, image, e2e)

PROD-DATA RISK: NONE — no environment exists; six new empty tables; no migration writes a row; no
existing table is altered.

## What we built and why

Producers now keep their development slate in Prodmee:
- an eight-column **board** (Idea to Delivered) where a card moves by dragging it, with the
  keyboard (announced to screen readers), or with a "Move to…" menu on every card, which is how it
  moves on a phone;
- a **projects list** with the same search and filters plus stage and "Archived";
- a **project page** (the one-pager) with its own address, an **edit** page, and a **create** dialog;
- the 27-item **production checklist** with who ticked each item and when, **internal comments**
  and **links**;
- **archive and restore** for owners and admins; nothing is ever deleted;
- in Company settings, the company's **own formats and genres** next to the built-in lists (C7);
- **Sícala** can find a project and read one, and knows which project is on screen.

Two people moving the same card at once: the database applies the first move; the second person is
told where the card really is (D4, C2). Every stage move is in the company's activity log. The
console's pages now show their data as soon as the second-factor code is accepted, and ask for the
code again when a pass ends on an open page (TD-052, both forms, C4).

### Prototype coverage (as built)

Lines are in `docs/reference/prodmee-slate-content-crew-ep_vJul23l.html` (vJul23).

| Feature or screen | Coverage | As built |
|---|---|---|
| The board: eight stage columns with counts | Partly | `viewBoard` 1683–1692, stages 1342–1350: dot, label, count, "— Empty —". **Differs (P5, confirmed by Pedram):** no ninth "Archived / dropped" column (1351); archive is its own action with restore |
| Card order within a column | Partly | The prototype keeps array order. Built: the most recently moved or created card first (P3 = A) |
| The card | Partly | `cardHTML` 1694–1715: format · genre, title, tagline (else logline), budget, checklist bar and % once an item is done, the ⋯ Move menu. Later: cover (P2-03), people and Coprod (P2-02), shared icon (P2-04) |
| Drag a card to another stage | In the prototype | 2143–2173: native drag and drop on desktop |
| Keyboard move, announcements, Move menu | Not in the prototype | Space picks a card up, Left and Right choose a column, Space drops, Escape cancels; each step is announced in a live region; the ⋯ menu lists the other stages (D5) |
| Two people moving one card | Not in the prototype | The second move is refused (`409 stage_conflict`); the card goes to its real stage with a message and an announcement (D4, C2) |
| Board at phone width | Partly | 703–726: sideways columns. Added: snapping and a stage strip that jumps to a column |
| "Move to…" on a phone | Not in the prototype | The prototype cannot move a card on a phone; the ⋯ menu is the touch path (P11 = A) |
| Search and filters | Partly | `filterBar` 2376–2401: search, format, genre, origin, budget, Clear, "N shown"; kept in the address. Later: people and co-production (TD-053) |
| Projects list | Not in the prototype | A table with the filters plus stage and "Archived"; the only place archived projects are listed |
| Create a project | Partly | `openNew` 1797–1827 in a dialog; then the project's own page (P6) |
| Format and genre choices | Partly | The 7 formats and 23 genres (1363–1383) plus "Other", translated; then the company's own (C7). Never free text |
| Settings → project formats and genres | Not in the prototype | Add, rename, hide, show; delete only when no project uses it (C7) |
| Edit a project | Partly | `openEdit` 2532–2631 as a page; the stage is not in the form (D4). Later: cover, auto-fill, owner and co-producing companies, access, files |
| The project page (one-pager) | Partly | 2476–2529: hero, hook, concept, why now, references, cast and talent, format details, packaging, internal strip. **Differs (P6, confirmed by Pedram):** a page, not a modal. States for "not here", archived and a load error (C3) |
| Checklist | Partly | 3481–3527: the same 27 items in six phases, collapsible, "x/27 · y%". Added: who ticked and when |
| Comments | Partly | 2679–2727: internal, newest first; delete for the author, owners and admins, enforced by the server; kept when deleted |
| Links | In the prototype | 2299–2342: label or address, host, new tab; add and remove; `https://` added when missing |
| Archive and restore | Partly | **Differs (P5):** the prototype deletes for good (1761); here owners and admins archive and restore |
| Sícala's project tools and the project on screen | Partly | The prototype pastes every project into every prompt (2840–2875); here two read tools and `currentProject` in the context |
| Stage moves in the activity log | Not in the prototype | `project.stage_changed {from, to}` and the other project events, ids and codes only |
| Board and Projects in the sidebar | In the prototype | 1509–1531; externals see Projects with "no projects yet" (P7) |
| TD-052 (console pages) | Not in the prototype | A P1-07 defect, fixed on all seven pages |

## Commits

On `chunk/p2-01-projects`, not pushed (`main` and `origin/main` at `22415ba`):

| SHA | Commit |
|---|---|
| `0200b9f` | P2-01: inventory and plan |
| `704265a` | P2-01: plan addendum (formats and genres) |
| `e37be63` | S1 schema for projects, checklist, comments, links, company formats and genres |
| `c5007f0` | S2 projects API, company formats and genres, access rule, meta |
| `7bc40f0` | S3 the stage move, enforced in SQL, with its concurrency test |
| `eb39213` | S4 checklist, comments and links, with the Slate tenancy suite |
| `8231f4a` | S5 Sícala's search_projects and get_project, and the project on screen |
| `79525c2` | S6–S7 the Slate on the web (board, list, page, edit, settings) |
| `52c0e1d` | S8 TD-052 (and the S6–S7 spec formatting) |
| `2f9d2ff` | S9 end to end; two defects it found (F1, F2) |
| `3fa90ff` | the company settings spec mocks the Slate lists (gate board, first run) |
| `dbb90cf` | the Slate e2e follows the project's language (swapped screenshot run) |
| `4ee1005` | P2-01: docs (this file, break-reverts, gate board, screenshots, the docs below) |
| `664f687` | P2-01: walk fixes (F1–F8) |
| `3241c69` | P2-01: walk gate board and screenshots |
| `b2fe66e` | P2-01: review and close (docs only); **CI green**: https://github.com/pedram-kh/prodmee-platform/actions/runs/43675890685 |
| this commit | P2-01: CI run recorded (docs only); `main` fast-forwarded to it after CI is green at it |

## Decisions (D1–D13, rulings P1–P14, conditions C1–C7) and how each was met

| # | How it was met |
|---|---|
| D1 | Branch `chunk/p2-01-projects`; nothing pushed |
| D2 | `App\Domain\Slate`; tables `projects`, `project_checklist_items`, `project_comments`, `project_links`, `company_project_formats`, `company_project_genres`; no template tables (P1 = A) |
| D3 | `BelongsToCompany` on every model; `ProjectAccess` is the one visibility rule (externals see none); `{project}` binds through it, so another company's project is `404` |
| D4 | `MoveProjectStage` is the only writer of `stage` after creation (`SlateArchTest`); `UPDATE … WHERE stage = :from` in one transaction with the activity row; `ConcurrentStageMoveTest` with two processes |
| D5 | Native drag, a keyboard mode with a live region, the ⋯ Move menu; phone: sideways columns, snapping, a stage strip, no touch drag; no controls for later chunks |
| D6 | Create (dialog), edit (page), the one-pager page, the list with search and filters; archive and restore by owners and admins; "by person" waits for P2-02 (TD-053) |
| D7 | Checklist, comments (internal), links; each change is an action; ticks record `done_by` and `done_at`, comments `author_id` and the time |
| D8 | `search_projects` and `get_project` (read); `currentProject` in the context only when visible; `MessagesApiContractTest` covers both; `LiveAiTest` gains "a project look-up" (Pedram runs it) |
| D9 | TD-052 fixed on all seven console pages, and the second form (an ended pass) too; one more page with the same pattern was found outside the console (Company settings, F1 below) |
| D10 | Board and Projects in the sidebar for people with the Slate door; externals see Projects only; the door switcher is unchanged |
| D11 | The tenancy suite (`SlateIsolationTest`, `SchemaTest`, options tests), "eligible in every way but one" tests per rule, the concurrency test, e2e desktop EN and phone ES, `expectOverlay` on the create dialog, the Move menu and both confirms |
| D12 | `pii-map.md` v1.6: every new column registered |
| D13 | Nothing from P2-02 to P2-06, Greenlight or the other doors |
| P1–P14 | All A, as ruled (P2 as changed by C7) |
| C1 | The coverage table above (and in the plan) marks P5, P6, the list, phone "Move to…" and card order |
| C2 | Message, real stage, announcement; e2e `a stage conflict between two browser contexts…` |
| C3 | "Not here" state with links back; archived state; load error with Retry; company switch → board; e2e test C3 |
| C4 | `useAdminReady` + `adminStore.read`; 14 unit tests; e2e step in `admin.spec.ts` |
| C5 | `LiveAiTest` "a project look-up (P2-01, D8, C5)" — **not run by me** (no key); Pedram runs it |
| C6 | Rulings appended to the plan; the docs commit records A14, the six chunks, the twelve rows and the phase 3 and 4 exits |
| C7 | Built-in lists plus company options as cleared (addendum A1–A4) |

## Gate board

**Walk board** — `docs/reviews/P2-01-gate-board-walk.txt`, verbatim, at `664f687`: **19 of 19
commands exit 0.** API tests 731 passed (4,339 assertions); web unit 45 files, 183 tests; e2e 26
passed and 4 skipped by design on the production build and on the dev server; Larastan, Pint,
audits, i18n, contract, web build smoke, image build, image smoke and actionlint as below.

**First board** — `docs/reviews/P2-01-gate-board.txt`, verbatim, at `3fa90ff`: **19 of 19 commands
exit 0.** (Both files record 19 commands; an earlier "20 of 20" counted the board's own final
`exit 0` line, which is not a gate.)

| Gate | Result |
|---|---|
| API tests (Pest, Postgres) | 725 passed (4,323 assertions); was 588 at `22415ba` |
| Larastan (max, no filters) | No errors |
| Pint | passed |
| composer audit | no advisories |
| Web typecheck, lint, format | clean |
| Web unit (Vitest, axe in each spec) | 45 files, 182 tests passed; was 151 |
| i18n parity | passed |
| npm audit (production) | 0 vulnerabilities |
| Contract (spec and client) | passed |
| e2e, production build | 25 passed, 3 skipped by design (phone: admin, C2, C7) |
| e2e, dev server | 25 passed, 3 skipped |
| Web build smoke, image build, image smoke, actionlint | passed |

**The first gate board run was red** (web unit gate, exit 1): every test passed but the company
settings spec let the new formats-and-genres section reach a real `fetch` (3 unhandled errors). My
own earlier run had filtered the output and missed the exit code. Fixed in `3fa90ff`; the board was
then run again from the start, and the file holds that second run.

**e2e runs:** the production-build suite passed three times at the S9 code (the last local run and
the two board runs) and the dev-server suite twice; then twice more for the screenshots (EN and ES at
both widths). Four earlier runs during S9 failed while the spec was being written; their causes are
in "Found while building" (F1, F2), TD-056 and two locator fixes in the spec itself; none was left
unexplained (TD-035).

**The first swapped-language screenshot run failed 3 tests** (desktop in Spanish): the Slate spec
had English hard-coded for the desktop project (the switcher label, the keyboard announcements, the
conflict message). Explained, not a product defect; the spec now follows the project's language, and
both screenshot runs (normal and swapped) then passed, 25 passed and 3 skipped each, at the spec fix
commit.

## Break-reverts

`docs/reviews/P2-01-break-reverts.md`: **22 of 22 mutations made the named tests fail; 22 of 22
reverted clean.** BR1 and BR2 (the condition removed; the P1-01 check-then-update shape) are caught
only by the two-process concurrency test, as intended.

## Deviations and honest limits

- **The stage conflict's answer has no `currentStage`.** The plan put the current stage in the 409
  body; the shared error envelope (`ErrorRenderer`) carries no extra fields, and widening it for one
  error would change every error's OpenAPI shape. The web reads the project after a 409 instead (one
  more request, only on a conflict).
- **`option_hidden` and `option_matches_builtin` are field messages**, not error codes: they come back
  as `422 validation_failed` with the message under `format.optionId` or `name`, so the forms show
  them where they belong. `option_in_use` is an error code (`409`) as planned.
- **The checklist's `items` lists only ticked items**, with who and when; unticked items are implied
  by the 27 keys in the meta.
- **S6 and S7 were built and committed together** (`79525c2`), and that commit's web formatting gate
  was red (one spec file); fixed in the S8 commit (`52c0e1d`). Every other sub-step commit was green
  on its own.
- **One artisan command was run without the test environment file** during S2:
  `php artisan route:list --path=api/v1/projects` (read-only; it lists routes and touches no
  database). Every other artisan command in this chunk ran with `PRODMEE_ENVIRONMENT_FILE` and the
  test database (CLAUDE.md §8).
- **Native drag in a second browser context** does not run in headless Chromium, so the C2 e2e test
  drags on the first device and uses the Move menu on the second (TD-056).
- **The live-ai test was not run by me** (no key in this session); Pedram ran it at `4ee1005`: 5
  passed (45 assertions), 19 calls, US$0.00195. The command:
  `cd api && ANTHROPIC_API_KEY_LIVE=sk-ant-… php vendor/bin/pest --group=live-ai` (5 tests, the new
  one is "a project look-up (P2-01, D8, C5)").
- **Not tested on Safari or Firefox** (TD-023); the phone project is Chromium at 375 px.
- **Timestamps are `timestamp without time zone`**, following the repository's migrations, not the
  plan's `timestamptz`.
- **`accountDisabled` when the account is missing (walk F8).** `MemberResource` returns
  `accountDisabled = false` when the member's account is not found (`$view->account->disabled ??
  false`), while `list_team_members` skips a row with no account. Accepted by Claude.
- **No break-revert was run for the walk fixes.** F8 adds one field under the existing member-list
  rule (`MembershipPolicy::viewAny`), covered by `MembersTest` and `ToolsTest`; F1–F7 are layout and
  labels, covered by e2e and the re-walk. Accepted by Claude.

## Walk fixes (Pedram's walk at `4ee1005`; `P2-01-walk.md`)

- F1–F2: the board fills the viewport (route meta `fill`): full width, columns share it with a 190 px
  minimum (all eight at 1920 px), full height with each column scrolling inside itself; the page
  does not scroll.
- F3: one control height in the filter row; short origin labels in the filter.
- F4: "Projects" highlighted on a project page and its edit page.
- F5: "Back to board" / "Back to projects" by origin (with its filters); icon-only on phones.
- F6 (defect): the project page's details are labelled rows; format and genre each under its name.
- F7: the keyboard hint on a focused card (EN/ES), with the same instructions for screen readers.
- F8 (phase 1 behaviour found in the walk): "Account disabled" on the Team page and in
  `list_team_members` (`accountDisabled`); tenancy.md and pii-map.md updated.
- Live-ai (Pedram): 5 passed, 45 assertions, 19 calls, US$0.00195.

## For the walk (first pass)

- Desktop filter bar: the search box is taller than the small selects, and the origin select stretches
  wider than the others (`desktop-en-43-slate-board.png`). Cosmetic; left for Pedram's eye.

## Found while building

- **F1 — Company settings loaded nothing on a direct load or refresh** (P1-04 code). The page checks
  the role when it mounts, and on a direct load the company list arrives later; it then never loaded.
  Every earlier test reached the page from the sidebar, after the list. Fixed by loading again when
  the role becomes known (the TD-052 pattern); found by the C7 e2e test.
- **F2 — The link field used `type="url"`**, so the browser refused `vimeo.com/123` before the server
  could add `https://`. Now a text field with `inputmode="url"`; found by the e2e test.

## Deferred (with triggers)

TD-053 people and co-production filters (P2-02) · TD-054 the board's 500 cap · TD-055 the board is
not live · TD-056 native drag in one e2e context · TD-047 re-pointed to P2-06 · the twelve
staging-triggered rows re-pointed to the Staging phase (A14).

## Screenshots

`docs/reviews/P2-01-screenshots/`: the prototype (`prototype-*.png`, from the plan) and the build,
`<desktop|phone>-<en|es>-<nn>-<name>.png`: 40 new project, 41 project page, 42 Move menu (phone), 43
board, 44 archived, 45 list of archived, 46 conflict (desktop), 47 Settings formats (desktop), 48 the
board at 1280 px with thirty projects in Delivered (desktop, walk F1–F2). 40–47 were refreshed after
the walk fixes.

## Production posture

No environment exists. No flag, no new package, variable, image or CI change. Deploy-log entry: none.

## Spot-checks performed

By Claude, read-only, at `3241c69`:
- git: tree clean, 15 ahead / 0 behind `origin/main` `22415ba`; `3241c69` is docs and screenshots
  only.
- Walk gate board: at `664f687`, every command `exit=0`, counts as reported.
- `MoveProjectStage`: one conditional `UPDATE` with the activity row in the same transaction; BR1 and
  BR2 caught by `ConcurrentStageMoveTest`.
- `ProjectAccess::visible`: the single visibility rule; the role from `CurrentCompany`.
- F8: `MemberResource`, `openapi.json`, the generated client, `ListTeamMembers` (`allowed()` uses
  `MembershipPolicy::viewAny`), `MembersTest`, `ToolsTest`, `tenancy.md`, `pii-map.md`.
- Break-reverts read in full: 22 of 22.
- Not checked line by line: the web diffs for F1–F7 (covered by the re-walk and e2e).

_Provenance: drafted by Claude Code, reviewed by Claude._
