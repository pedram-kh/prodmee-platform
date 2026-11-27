# P3 — Greenlight (phase 3): inventory and plan

Status: **cleared 2026-11-27** with rulings and conditions C1–C6 (end of this file) (Claude's prompt "PHASE 3 — GREENLIGHT: KICKOFF",
2026-11-27) · Branch `chunk/p3-greenlight` from `main` = `origin/main` = `41afcdb` · Mode A (schema,
routes, policies, a state machine, notifications, Sícala tools, new translation keys).

PROD-DATA RISK: **NONE — confirmed.** No environment exists. Every table is new and empty; the
migrations are structure only and write no row. No existing table, column or row changes. Nothing is
created, changed or deleted in Pedram's dev database: before the walk only `php artisan migrate` runs
there (structure).

Detail: `P3-inventory-prototype.md` (I1–I9) and `P3-inventory-repo.md` (I10–I11). The prototype lines below are in `docs/reference/prodmee-slate-content-crew-ep_vJul23l.html`
(written `L<n>`). Repository citations are `path:line`.

---

## What we are building and why

### Prototype coverage

| Feature or screen | Coverage | Detail |
|---|---|---|
| The pipeline of one project: six stages, a vertical stepper, the current stage open, decided stages ticked | **Partly** | In the prototype: a modal opened from the project page (`openGreenlight`, L6514–L6734; stepper L6674–L6687; stages `GL_STAGES` L6381–L6388). Built as a **Greenlight tab on the project page** (P8), same content and order; the tab follows DESIGN-SYSTEM §11 "Project page" |
| The Greenlight button and its status on the project page | **Partly** | L2478–L2480: label and colour by status (`○ Greenlight`, `◔ In committee`, `● Greenlit`, `● Passed`). Built as the tab's label with a status pill from the one status table (P8) |
| Stage 1, Submission and intake: intake progress, approvers for Initial review and Gut-check, "Intake complete — to Initial Review" | **In the prototype** | L6597–L6619; the move needs the intake complete and at least one approver for each of the two stages (L6611–L6614) |
| The intake form (Business affairs, Finance, the 17 "documents provided" chips, the five text areas, Project Manager, date, status) | **In the prototype** | `glIntakeOpen` L6106–L6169; fields `GL_INTAKE_BA` L6071, `GL_INTAKE_FIN` L6072, `GL_INTAKE_REQ` L6073, required `GL_INTAKE_REQUIRED` L6074; prefill of genre, logline and production company L6082–L6084 |
| Stages 2 and 3, Initial review and Gut-check: the named approvers vote; one yes passes | **In the prototype** | L6620–L6623; rule `pass = approverStage ? t.yes>0 : t.yes>t.no` L6317 |
| Stage 4, Four-quadrant analysis: Creative, Finance / ROI, Production, Business affairs / Legal; each a note, files and Strong / OK / Weak; the committee votes once all four are scored | **In the prototype** | L6624–L6642, `GL_QUADS` L6389, lock `glQuadDone` L6458. Files: **Partly** (P6): the prototype stores only a file name (L6482, "Download links go live with the backend") |
| Stage 5, Ready for greenlight: the 22-document check-list, "Send to Greenlight Committee", "Needs development" | **In the prototype** | L6643–L6661; check-list `glChecklistOpen` L6195–L6252, items `GL_CL` L6048–L6069; needs development `glNeedsDev` L6433–L6441 |
| Stage 6, the committee vote; the process dossier; Greenlit; Reopen vote | **In the prototype** | L6662–L6670, dossier `glDossierHTML` L6487–L6508, reopen `glReopen` L6347–L6351 |
| Voting: yes / no / abstain, each voter by name, "n of pool", change your vote until decided, decided when everyone has voted | **In the prototype** | `glStageVote` L6301–L6311, tally `glTally` L6280–L6283, vote block L6531–L6588 |
| Close vote now (early) | **In the prototype** | L6575: admin only, at least one vote |
| Passed at a stage; Reconsider | **In the prototype** | L6330, L6590–L6594; `glReconsider` L6442–L6449. Built with a new round (P3) |
| Decision log ("Decisions so far", "Final greenlight decision") | **In the prototype** | L6691–L6694, L6718–L6724 (last six entries) |
| Notes: add, edit and delete your own | **In the prototype** | L6695–L6730, L6352–L6375 |
| The greenlight committee: badge on Team cards; owners and admins add or remove; "Edit committee" in the vote block | **In the prototype** | L1716–L1724, L6257–L6274, L6549–L6559, L6584. The prototype's silent "first 3 members" seed (L6260) is not built (difference 11) |
| A Greenlight page in the navigation: the company's pipelines, and the votes waiting for you | **Not in the prototype** | The prototype has no list of pipelines (`glChipHTML` returns `''`, L6275–L6278, unused). Needed because approvers and committee members are told a vote waits for them and need one place to find it (P9) |
| Notifications: a vote waits for you; a decision; named an approver; added to the committee | **Not in the prototype** | The prototype has toasts only (inventory "Notifications"). Built on the P1-05 notifications (architecture §12 names "vote needed") |
| Feed announcements | **Not built in this phase** | L6408–L6411 and the five texts L6322, L6327, L6331, L6344, L6439. The feed is phase 5 and has no table; P1 |
| Sícala's greenlight abilities | **Partly** | The prototype's ten `gl_*` actions (L2771–L2781, run at L2904–L2957) run without confirmation. Built as 2 read tools and 14 write tools, each a proposal the person confirms (architecture §9) |
| The decision log as a table; company activity rows; tenancy, personal-data map, policies | **Not in the prototype** | Back-end work with no screen |

- **What it does:** a company sends a project through its greenlight committee. A producer fills
  the intake form and names the approvers; the approvers vote at Initial review and Gut-check; the
  departments score the four quadrants and the committee signs off; the team fills the 22-document
  check-list; the committee votes. The project is greenlit or passed at a stage, with every vote,
  decision and note kept. Owners and admins run the committee, close a vote early, reopen a greenlit
  vote or reconsider a passed one. Sícala reads the pipeline and proposes each step, which the person
  confirms.
- **How it works:** one pipeline row per project with its stage, status and round. Each move is one
  conditional update in the database (as the Slate's stage move, P2-01), so two people acting at
  once cannot both win. Votes are rows keyed by stage and round, so reopening keeps the old votes.
  The 22 items, the intake fields and the rules are config. Everything is company-owned and stays
  inside the owner company: no partner, external or client sees it.
- **Why this way:** the data model (03 §8) already designed these tables; the prototype gives the
  rules. The main alternative, one jsonb blob per project as the prototype stores it (L6394–L6410),
  was rejected: votes need a uniqueness guarantee and a lock, and the log must survive edits.
- **What it does not do yet:** feed posts (phase 5, P1); customising the check-list per company (03
  §15 Q2: not in v1); deadlines or reminders (the prototype has none); moving the project's stage
  automatically (P2).
- **Risk:** PROD-DATA RISK none (above). The rules are the risk: every one has a test and a
  break-revert.

---

## Step 1 — Inventory

### I1. Where greenlight lives in the prototype

| Where | What | Lines |
|---|---|---|
| Project one-pager, tools row | Greenlight button, label and colour by status; only `opts.edit && !opts.share` (admins and members; never externals or client links) | L2478–L2480; colours L1143–L1145; `opts.edit` L1747 |
| Team page | `● GREENLIGHT` badge on committee members; owners/admins toggle it; `+ GL` for others | L1716–L1724; CSS L1220–L1222 |
| Pipeline panel (modal, 540 wide) | Eyebrow with the company, title, status badge, the six-stage stepper, the final decision or "Decisions so far" with the last six log entries, notes | L6514–L6734; badge L6688–L6690; log L6691–L6694, L6718–L6724; notes L6725–L6730 |
| Stage bodies | Submission L6597–L6619; Initial L6620–L6621; Gut-check L6622–L6623; Quadrant L6624–L6642; Ready L6643–L6661; Committee L6662–L6670; the passed stage L6590–L6594 | |
| Vote block | Pool by name with ✓ ✕ − ⏳, `n/pool`, yes/no/abstain buttons, "Close vote now", "Edit committee" | L6531–L6588 |
| Check-list dialog (660 wide) | 22 rows, Project manager, date, status, flag and answered counts, progress, "Next → Intake Form" | L6195–L6252 |
| Intake dialog (720 wide) | Business affairs, Finance, CAP evaluation (17 chips), `n/6 required` | L6106–L6169 |
| Process dossier | Intake, Initial, Gut-check, Quadrants, Check-list, Dev loops | L6487–L6508 |
| Sícala | `gl_open` and nine other actions; a greenlight read context | L2771–L2781, L2853–L2865, L2904–L2957 |
| CSS | `/* Greenlight committee */` … | L1128–L1245 |

Not present: a slate card indicator, a board column, a list of pipelines (L6275–L6278 unused).

### I2. The six stages

| # | Key | Label (prototype) | Who (shown) | What it shows | Forward | Back or out |
|---|---|---|---|---|---|---|
| 1 | `submission` | Submission & Intake | Project card created in Prodmee | Intake progress `done/6`; approver pickers for Initial and Gut-check (owner company members) | "Intake complete — to Initial Review", only with the intake complete and ≥1 approver at each of the two stages (L6611–L6614) | none |
| 2 | `initial` | Initial Review | First Contact Team | Vote over the Initial approvers: Like it / Drop / Abstain | The vote passes → Gut-check (L6324–L6325) | The vote fails → passed at Initial (L6330) |
| 3 | `gutcheck` | Gut-check & Sign-off | Executive sign-off | Vote over the Gut-check approvers: Sign off / Pass / Abstain | → Four-quadrant | → passed at Gut-check |
| 4 | `quadrant` | Four-Quadrant Analysis | Heads of Department + Exec Committee | Four cards (note, files, Strong/OK/Weak); then the committee votes: Exec sign-off / Pass / Abstain, locked until all four are scored (L6641, L6458) | → Ready | → passed at Quadrant |
| 5 | `ready` | Ready for Greenlight | Document check-list (22 items) | Check-list progress `answered/22`, flags, dev loops | "Send to Greenlight Committee", only with the check-list complete (L6653–L6655) → Committee (`glSubmit` L6340–L6346) | "Needs development" counts a loop and stays (L6433–L6441); no drop here |
| 6 | `committee` | Greenlight Committee | Final approval | Dossier; committee vote: Approve for production / Pass / Abstain | The vote passes → **Greenlit** (L6320–L6322) | The vote fails → passed at Committee |

The stage never moves back (L6376–L6380 header: approve continues, reject drops, needs development
loops). Reconsider reopens the stage where it was passed; Reopen reopens the committee. `glDrop`
(L6412–L6420) is dead code.

### I3. The rules, as the prototype codes them

| Rule | Prototype | Lines |
|---|---|---|
| Approver gates (Initial, Gut-check) | **One yes passes**, against any number of no: `t.yes>0`. Only zero yes fails | L6317 |
| Quadrant and committee | **Majority of yes over no**: `t.yes>t.no` | L6317 |
| Abstain | Counts as "has voted" (`n`, L6309, `n/pool` L6583), never in the comparison: outside the denominator | L6280–L6283, L6317 |
| Tie | `yes>no` false → **passed** | L6317 |
| All abstain | 0>0 false → **passed** (at an approver stage too: zero yes) | L6317 |
| Minimum votes / quorum | **None.** Auto-decision when every pool member has voted; an admin may close early with **one** vote of any kind | L6309, L6575 |
| Change a vote | Allowed until the stage is decided (overwrites) | L6308 |
| Close early | Admin only, active stage, ≥1 vote, not while the quadrant lock holds | L6575, `glStageClose` L6334–L6337 |
| Quadrant lock | UI only; `glStageVote` does not check it, so Sícala's `gl_vote` bypasses it | L6564, L6641, L2926–L2930 |
| Needs development | `devLoops+1`, a log entry, a feed post; stage, status and votes unchanged; **no limit**; UI only at Ready (`canAct`), Sícala at any stage | L6433–L6441, L6657, L2949–L2951 |
| Reopen (after greenlit) | Admin only; status back to committee; **old votes kept**, so the next vote decides at once; no log, no feed | L6347–L6351, L6667 |
| Reconsider (after passed) | Admin only; clears that stage's votes, status `none`; a log entry; no feed. At Committee it leaves status `none` with stage `committee` (inconsistent) | L6442–L6449, L6593 |
| "Passed" / "Dropped" | One outcome: `status='passed'`, `droppedAt=<stage>`; "Drop" is the Initial button's word. Final unless reconsidered | L6330, L6621 |
| "Greenlit" | `status='greenlit'`, `decidedTs`; final unless reopened | L6320–L6322 |
| A member removed from the committee after voting | Their vote still counts (stored count compared to the pool size) | L6281, L6309 |
| Who may act | `canAct = admin or member` (L6521): approvers, the submission move, Ready's buttons. Quadrant scores, notes and files: no role check | L6521, L6450–L6473 |

### I4. The intake form

Stored as `{f, caps, cast, tentative, logline, flags, terms, ts}` (L6077). Every field is free text;
nothing checks a format ("TBD" counts as filled). Header: Project Manager (text, shared with the
check-list, L6133, L6191–L6194), Intake Date (shown), Status COMPLETE / IN PROGRESS.

- **Business affairs** (L6071): `producers`* Producer(s), `coprod` Co-Production Partners,
  `director`* Director, `writers`* Writer(s), `dp` Director of Photography, `editor` Editor,
  `pdesign` Production Designer, `composer` Composer, `castingdir` Casting Director, `prodco`*
  Production Company, `rights` Rights Holder(s), `underlying` Underlying Material, `guarantor`
  Completion Guarantor, `salesdom` Sales Agent (Domestic), `salesfor` Sales Agent (Foreign),
  `presales` Pre-Sales, `genre`* Genre, `location` Shooting Location, `prep` Prep Date, `principal`
  Principal Date, `ppdays` PP Days. Then text areas Logline, Confirmed Cast, Tentative Cast, Other
  Information / Flags.
- **Finance · final confirmed financing** (L6072): `loan` Loan Granted, `budget`* Total Budget,
  `pctbudget` % of Budget, `loantype` Type of Loan, `deferments` Deferments, `backend` Final
  Back-end, `salesest` Sales Estimates. Then the text area Other Information / Terms.
- **Required** (`*`, L6074): producers, director, writers, prodco, genre, budget. Complete = all six
  non-blank after trimming (L6085–L6086); enforced only by the submission move (L6613, Sícala
  L2937–L2938).
- **Documents provided** ("CAP project evaluation · initial requirements", L6073), 17 chips, not
  required: Script; Synopsis; Finance Structure; Sales Agency/Agreements; Chain of Title (COT); COT
  Payments (if applicable); Sales Estimate; Incorporation Documents of Rights Holder(s); Producer &
  Director Information; Attachments (in front & behind camera); Confirmation of Key Cast & Crew;
  Budget; Cash Flow; Production Schedule; Deferrals; Pre-sales Agreements/Information; Bond
  Information.

### I5. The 22-document check-list (L6048–L6069)

1 Intake Form — Completed and approved by Film Committee · 2 Synopsis — Synopsis and logline
provided · 3 Script — Most recent draft with script coverage · 4 Finance Structure — Conforms to
budget — loan amount conforms to Fund structure · 5 Financing Agreements / Terms (3rd parties) —
Financing agreements/terms provided & reviewed · 6 Sales Agency Agreement — Foreign sales agent
agreement/terms reviewed (domestic if applicable) · 7 Incorporation Documents of Right Holders — All
documentation provided · 8 Chain of Title — Full clean chain of title reviewed — any issues outlined
in intake form · 9 Chain of Title Payments — Proof of payments provided as applicable · 10 Sales
Estimates — Sales agent estimates — final and used for Collateral Analysis · 11 Collateral Analysis
— Minimum Fund coverage reached · 12 Producer and Director Information — Producer & Director CV,
bios provided · 13 Confirmation of Key Cast & Crew — Agreements/terms provided — reviewed against
budget & schedule · 14 Recoupment Schedule — Draft provided — Fund position confirmed · 15 Budget —
Budget reviewed and conforms to finance structure — bond approved · 16 Cash Flow — Production cash
flow conforms to both budget and production schedule — bond approved · 17 Production Schedule —
Production schedule conforms to the budget and appears feasible — bond approved · 18 Deferrals —
Documentation & approval of deferrals and placement (if any) · 19 Pre-Sale Agreements / Information
— Pre-sale agreements provided (if any) · 20 Bond Company — Bond company and attachment confirmed ·
21 Other documents (if applicable) — Due diligence of any other applicable documentation · 22 Letter
of Interest / Intent — Letter of Interest/Intent prepared, if applicable.

Per item (L6184–L6190, L6202–L6218): **received** yes / no / N/A and **result** pass / ⚑ flag / N/A.
**No per-item note, manager, file or date.** Check-list level: Project manager (text, shared with
the intake), started date, status. An item is answered when both are set to any value (`no` +
`pass` counts); complete = 22 answered; **flags do not block** sending (L6175–L6183). Editable at
any stage (L6659).

### I6. Who does what

| Capability | Prototype | Lines |
|---|---|---|
| See the pipeline | Admins and members who see the project (an admin every project, a member their projects); not externals, not client links | L1479–L1486, L1747, L2478 |
| Start, fill the intake and check-list, name approvers, move from Submission, send to committee, needs development | Any admin or member (`canAct`); no "submitter" role | L6521, L6606–L6614, L6653–L6657 |
| Vote at Initial / Gut-check | Only that stage's named approvers | L6296–L6297, L6307 |
| Vote at Quadrant / Committee | The owner company's greenlight committee | L6299, L6531 |
| Committee membership | On the person (`member.glc`); an empty committee is **silently filled with the company's first 3 members** | L6257–L6266, L6401 |
| Manage the committee | Admin: Team badge toggle; "Edit committee" in the vote block (its add list shows members of **every** company, L6553) | L1721–L1722, L6267–L6274, L6584 |
| Close early, reconsider, reopen | Admin only (company admin and platform admin not told apart) | L6520, L6575, L6593, L6667 |
| Score quadrants, attach, notes | Anyone who can open the panel | L6450–L6473, L6352 |
| Edit or delete a note | Its author (matched by **name**) or an admin | L6361, L6370, L6696 |
| Votes and notes | **Not anonymous**: every voter by name; every note to everyone who opens the panel; Sícala sees both | L6543–L6548, L6493, L6705–L6707, L2861, L2864 |
| Externals | Nothing (no button, no feed, Sícala read-only) | L1481, L1747, L1511, L2901–L2903 |
| Co-production partners | A partner company's **admins get full admin powers** over the owner's pipeline (close, reconsider, reopen, edit the owner's committee); its members count as `canAct`; partners never vote | L1476–L1477, L1483, L6518, L6299, L6607 |

### I7. What happens to the Slate project

Nothing but the button. The slate stage `p.stage` is **never changed**: greenlit does not move the
project to Pre-production ("Moving into production." L6322 is only text) and passed does not move it
to "Archived / dropped" (L1351). The card shows nothing (L1700–L1713). The production check-list's
item `fin_green` "Greenlight" (L3487; `api/config/prodmee/slate.php:33`) is not linked. Needs
development changes only the loop count, the log and the feed.

### I8. Feed announcements

`glFeed` (L6408–L6411) posts to the one shared feed as the **owner company**, role "Greenlight":

| Event | Text | Line |
|---|---|---|
| A stage cleared | `✓ «<title>» clears <stage> (<yes>–<no>).` | L6327 |
| Greenlit | `🟢 GREENLIT — «<title>» (<yes>–<no>[ · <abs> abst.]). Moving into production.` | L6322 |
| Passed | `🔴 Passed at <stage> — «<title>» (<yes>–<no>).` | L6331 |
| Sent to the committee | `▶ Submitted to the greenlight committee — «<title>» (<company>).` | L6344 |
| Needs development | `↻ «<title>» needs development before greenlight[ — "<note>"]. Departments keep working.` | L6439 |

The feed has no company filter (L5348) and is also the writer door's feed (L4768–L4770, L5139–L5141):
in the prototype a company's greenlight outcomes, with titles and tallies, reach every company and
every writer. No feed table exists (`api/app` has none; 03 §10 is phase 5).

### I9. Sícala and greenlight

| Action | What it does | Lines |
|---|---|---|
| `gl_open` | Opens the panel | L2772, L2908 |
| `gl_set_intake` | Sets one intake field (not the 17 chips) | L2773, L2909–L2913 |
| `gl_set_checklist` | Sets an item's received and result (by number or name) | L2774, L2914–L2920 |
| `gl_designate` | **Adds** an approver (cannot remove); resolves members and collaborators; no stage or role check | L2775, L2921–L2925 |
| `gl_vote` | Votes **as the current user**; checks the active stage and the pool; **bypasses the quadrant lock** | L2776, L2926–L2931 |
| `gl_quad` | Sets a quadrant score and note (no files) | L2777, L2932–L2935 |
| `gl_advance_submission` | Intake complete, approvers set, at Submission | L2778, L2936–L2942 |
| `gl_send_committee` | Check-list complete, at Ready | L2779, L2943–L2948 |
| `gl_needs_dev` | Counts a loop with a note; **no stage check** | L2780, L2949–L2951 |
| `gl_note` | Adds a note | L2781, L2952–L2955 |

All run at once, without confirmation (L2904–L2957). Sícala cannot close, reopen, reconsider,
manage the committee, remove an approver or attach a file. Read context per visible project:
L2853–L2865.

### I10. The prototype against 03-DATA-MODEL §8 (`docs/03-DATA-MODEL.md:336-348`)

| # | 03 §8 says | The prototype or the repository says | Plan |
|---|---|---|---|
| 1 | `greenlights.status`: `open, committee, greenlit, passed` | Prototype `none, committee, greenlit, passed`; "committee" only repeats `stage = committee`, and the prototype's reconsider leaves them disagreeing (L6447) | `open, greenlit, passed`; "in committee" is read from the stage (difference named; part of P3) |
| 2 | `round` on votes only | Rounds need a current value to vote into | `greenlights.round` (the current stage's round; 1 on entering a stage) |
| 3 | `greenlight_intake.fields jsonb`, `documents_provided text[]` | Fixed keys (L6071–L6074) | `fields jsonb` (keys from config, each a string ≤ 500, text areas ≤ 5000), `documents_provided jsonb` (an array of the 17 codes); jsonb as every other list we store |
| 4 | `greenlight_checklist.note?, manager_id?` per item | The prototype has **neither**; one Project manager for the intake and check-list (L6133, L6191) | P5 |
| 5 | Quadrant `business` | Prototype `biz` (L6389) | `business` (03's name) |
| 6 | Quadrant files "attach via `files`" | No generic `files` table: `company_files` plus link tables (`project_documents`) | P6 |
| 7 | `greenlight_events` is the decision log | Architecture §12: "Greenlight and deal histories read from it [activity]"; but `company_activity` is read only by owners and admins (`CompanyPolicy.php:29-32`) and has no per-project read | P10 |
| 8 | Events `approved, rejected, needs_dev, reopened, reconsidered, greenlit` | The prototype also logs the submission move (`intake-complete`, L6614) and sending to the committee (`docs-complete`, L6655) | Add `submitted` and `sent_to_committee`; `rejected` is "passed at a stage"; an early close is `closed_early: true` in the tally |
| 9 | `greenlight_committee_members (company_id, user_id)` | Prototype stores seats on the person (L6258) and seeds three (L6260) | As 03, plus `added_by`, `created_at`; a composite key to `company_user (company_id, user_id)` (`2026_11_12_100002_create_company_user_table.php:26`) so the database refuses a non-member; **no seed** (difference 11) |
| 10 | Votes: `user_id` | 05-SECURITY: votes keep "Deleted user" on erasure (`docs/05-SECURITY.md:247`) | `user_id` nullable, `on delete set null`; `created_at`, `updated_at` |
| 11 | — | The prototype fills an empty committee with the first 3 members (L6260) | Not built: an empty committee shows "No committee yet" and owners/admins add members (a silent seat is a permission nobody chose) |
| 12 | Approvers: `user_id` | Prototype pickers list the owner company's members (L6607); Sícala could name a collaborator who then could never vote (L2883, L6297) | An approver is an active owner, admin or member of the owner company (code check; composite key to `company_user`) |
| 13 | `greenlight_notes`: no delete column | Notes are deleted in the prototype (L6361); project comments soft-delete (`2026_11_15_100005_create_project_comments_table.php:24`) | `deleted_at` (soft delete, as comments) |
| 14 | `greenlights`: no author columns | The log names who acted | `created_by`, `manager_id?` (P5); the actor of every step is in `greenlight_events.actor_id` |

**Premises the inventory overturns**

1. **The pipeline is not one jsonb record** (the prototype's shape, inventory "Data shapes"): votes
   need a unique key and a lock, so they are rows (03 is right).
2. **There is no permission list** (`api/app`, `api/config`: none): committee seats and approvers
   are rows checked in new policy methods (architecture §7: "separate flags, not roles",
   `docs/00-MASTER-ARCHITECTURE.md:172-173`).
3. **A member sees only the projects they are on** (`ProjectAccess.php:72-75`). A committee member
   or approver who is a plain member is often not on the project, so the prototype's "the committee
   votes" cannot work under our access rule without a decision: P4.
4. **The 22-document check-list is not the production check-list** (27 items, `slate.php:31-38`),
   which already has an item named "Greenlight" (`fin_green`): P2.
5. **No feed exists** to post announcements into: P1.
6. **Notification text names only actor, company and role** (`NotificationMail.php:33-39`,
   `notificationText.ts:6-13`): "a vote waits for you on <title>" needs a decision: P11.
7. **The company log is owners and admins only** (`CompanyPolicy.php:29-32`): the decision log for
   committee members and approvers is its own table: P10.
8. **There is no generic files table**: P6.
9. **A partner's admin gets admin powers in the prototype** (L6518, L1476–L1477): against our
   co-production rule that a partner never reaches the owner's internal rows except through X5:
   P4 (recommended: a partner sees nothing).
10. **The prototype's quadrant lock is UI only** and its Sícala bypasses it (L2926–L2930): the
    server enforces it here, for the route and the tool alike.
11. **Reopen keeps the old votes and decides on the next click** (L6347–L6351, L6309): 03's `round`
    exists to avoid exactly that: P3.
12. **A new Sícala tool must be listed in `ActivityEvent::TOOLS`** (`ActivityEvent.php:125`) or
    recording its proposal throws; **a new notification type needs a config row** or
    `preferencesFor()` breaks for everyone (`Notifications.php:60`; no test checks it today: a test is
    added, below).

### I11. What exists that this builds on

| Building block | Where | How greenlight uses it |
|---|---|---|
| Notifications | `Notifications::notify()` (`api/app/Domain/Platform/Services/Notifications.php:20`): after commit (`:29`), never to the actor (`:30-32`), per-type preferences; `NotificationType` 17 types (`NotificationType.php:8-31`), defaults `api/config/prodmee/notifications.php:9-25`; mail `NotificationMail.php`, `SendNotificationMail.php`; web `notificationText.ts`, `notificationTarget.ts` | Five new types (below), each with config, EN/ES mail and web strings, a target that opens the project's Greenlight tab |
| Activity | `Activity::company()` (`Activity.php:55`) inside the action's transaction; `ActivityEvent` 90 cases with property rules (`ActivityEvent.php:14-118`, `:149-190`); web `activityText.ts` must equal the API list (`activityText.spec.ts:14-22`) | `greenlight.*` company events (below), subject `project` so the log's labels work (`CompanyActivityController.php:60-72`) |
| Project access | `ProjectAccess` (`visible :55-78`, `sees :81-97`, `audience :110-118`, `internal :203`, `manages :209`); `{project}` binding answers 404 (`SlateServiceProvider.php:92-96`); `ProjectPolicy` (`ProjectPolicy.php:17`); partners `PartnerAccess`, `PartnerWrite` (S7); roles `CompanyRole` owner/admin/member/external | A `GreenlightPolicy` on top; the partner audience is refused (404); S7 is never entered |
| The one-statement move | `MoveProjectStage.php:37-44` (`UPDATE … WHERE stage = :from`, activity in the same transaction); `ConcurrentStageMoveTest.php:70,90` with two real connections (`tests/Fixtures/stage-move-worker.php`) | Every greenlight transition is the same shape; three new two-connection tests |
| Files | `project_document` collection, link rows `project_documents` with 13 collections (`ProjectDocument.php:36`); upload request + confirm (`ManageDocuments.php:36-74`); download URL 60 s (`Files.php:214`); `ProjectAccess::DOCUMENT_COLLECTIONS` fail-closed (`ProjectAccess.php:174-180`) | Quadrant files (P6) |
| Tenancy | `BelongsToCompany`; composite FKs to `projects(company_id, id)`; `TenancyArchTest.php:62,85,122`, `PersonalDataMapTest.php:66`, `ArchTest.php:40` (no row writes in migrations), `SchemaTest.php:148-151` (fail-closed dataset) | Ten tables scope C; no new setter; no cross-tenant read |
| Sícala | `Tool` interface (`Tool.php:22-60`, `authorize()` `:47`); `ToolRisk` Read/Write; proposals `ToolRuns::confirm()` (`ToolRuns.php:108-126`) claim + re-check; `SlateWriteTool`, `SlateTools::refusal()/guard()` (`SlateTools.php:44-72,157-171`); `OpenPageTool` `PAGES`/`SECTIONS` (`OpenPageTool.php:25,27`); `FakeProvider`, `web/e2e/sicala-script.json`; tool list pinned `ToolsTest.php:50-77`; 24 tools | 15 new tools, same pattern; `open_page` gains the Greenlight page and the project's Greenlight section |
| Web | Nav `NavMenu.vue:28-45, 51-160`; project tabs `ProjectPage.vue:100-147, 343-413`; status table `status.ts:17-96` + `PmBadge`, checked by `status.spec.ts:32-60`; i18n `web/src/i18n/{en,es}.json`, `api/lang/{en,es}`; generated client `web/src/api/generated/` | A Greenlight tab, a Greenlight page, the Team badge, `greenlight.*` status kinds |
| Flags | `mail.outbound`, `sicala.enabled` (`flags.php:10-17`) | No new flag (P12 asks) |

---

## Step 2 — Plan

### Data model as it will be built (ten tables, scope C)

Every table: `id uuid` (v7), `company_id uuid not null` first in its indexes, `created_at`,
`updated_at` unless noted, `BelongsToCompany`, child rows by (`company_id`, `greenlight_id`) →
`greenlights(company_id, id)`, people by (`company_id`, `user_id`) → `company_user(company_id,
user_id)` where the person must be a member, else `→ users on delete set null`. Enums are `varchar`
with check constraints, values from `api/config/prodmee/greenlight.php` (kept equal by a schema test,
as `SchemaTest.php:38` does for stages).

| Table | Columns | Differences from 03 §8 |
|---|---|---|
| `greenlight_committee_members` | company_id, user_id, added_by? → users, created_at; unique(company_id, user_id); (company_id, user_id) → company_user | `added_by`, `created_at`; the composite key (9) |
| `greenlights` | company_id, project_id (unique; (company_id, project_id) → projects), stage (`submission, initial, gutcheck, quadrant, ready, committee`), status (`open, greenlit, passed`), round int ≥ 1, dev_loops int ≥ 0, manager_id? (P5), created_by? → users, submitted_at?, sent_at?, decided_at?, dropped_at_stage? (check: set iff status = passed) | status without `committee` (1); `round` (2); `manager_id`, `created_by`, `sent_at` (14) |
| `greenlight_intake` | company_id, greenlight_id (unique), fields jsonb, documents_provided jsonb, completed_at?, updated_by? → users | jsonb list (3); `updated_by` |
| `greenlight_approvers` | company_id, greenlight_id, stage (`initial, gutcheck`), user_id ((company_id, user_id) → company_user), added_by? → users; unique(greenlight_id, stage, user_id) | `added_by`; the composite key (12) |
| `greenlight_votes` | company_id, greenlight_id, stage (`initial, gutcheck, quadrant, committee`), round, user_id? → users on delete set null, value (`yes, no, abstain`); unique(greenlight_id, stage, round, user_id) | nullable user (10); timestamps |
| `greenlight_quadrants` | company_id, greenlight_id, quadrant (`creative, finance, production, business`), score (`strong, ok, weak`)?, note? (≤ 5000), scored_by? → users; unique(greenlight_id, quadrant) | `business` (5) |
| `greenlight_quadrant_documents` | company_id, greenlight_id, quadrant, project_document_id ((company_id, project_document_id) → project_documents(company_id, id)), added_by?; unique(greenlight_id, quadrant, project_document_id) | **new**, if P6 = A |
| `greenlight_checklist` | company_id, greenlight_id, item_no (1–22), received (`yes, no, na`)?, result (`pass, flag, na`)?, note? (P5), updated_by? → users; unique(greenlight_id, item_no) | per-item `manager_id` dropped if P5 = A (4) |
| `greenlight_notes` | company_id, greenlight_id, author_id? → users, body (≤ 2000), edited_at?, deleted_at? | `deleted_at` (13) |
| `greenlight_events` | company_id, greenlight_id, stage, round, event (`submitted, approved, rejected, sent_to_committee, needs_dev, greenlit, reopened, reconsidered`), tally jsonb? (`{yes, no, abstain, pool, closed_early}`), note? (≤ 2000), actor_id? → users, created_at only; **append-only** (triggers, as `company_activity`) | event list (8); `round`; append-only |

The 22 items, the intake's 33 keys, which six are required, the 17 "documents provided" codes, the
quadrants, the scores and the rules are config (`api/config/prodmee/greenlight.php`), labels in
`api/lang/{en,es}/greenlight.php` and the web locale files (03 §15 Q2: not customisable in v1).

**Tenancy.** All ten tables are scope C under `BelongsToCompany`. The composite keys make the
database refuse a row that points into another company (a new `GreenlightSchemaTest`, as
`DocumentsSchemaTest`). **No new setter, no cross-tenant read, no S7:** a partner, an external and a
client never read or write a greenlight row (P4). `docs/security/tenancy.md` gets an "As built in
P3" paragraph saying so; `SchemaTest`'s fail-closed dataset gets the ten models.

**Personal-data map** (`docs/security/pii-map.md`), new rows:

| Table.column | Data | Export | Erasure |
|---|---|---|---|
| `greenlight_committee_members.user_id, added_by, created_at` | A person's seat on a company's committee, who gave it | Yes (own seat) | Row deleted with the membership's erasure |
| `greenlights.manager_id, created_by` | Who manages and who started a pipeline | No (company record) | Set null |
| `greenlight_intake.fields` | Names of film people typed by the company (producers, director, writers, cast, crew), not users of ours | No (company business record) | Kept (third-party business data; reviewed, not user-linked) |
| `greenlight_intake.updated_by`, `greenlight_checklist.updated_by`, `greenlight_quadrants.scored_by`, `greenlight_quadrant_documents.added_by`, `greenlight_approvers.added_by` | Who last changed a company record | No | Set null |
| `greenlight_approvers.user_id` | A person named an approver | Yes | Row deleted |
| `greenlight_votes.user_id, value, created_at, updated_at` | A person's vote | Yes (own votes) | `user_id` set null: the vote stays, shown as "Deleted user" (05-SECURITY) |
| `greenlight_notes.author_id, body, edited_at` | A person's note | Yes (own notes) | Author set null ("Deleted user"); body kept (company record) |
| `greenlight_events.actor_id, note` | Who decided or moved a step | No | Actor set null |
| `greenlight_quadrants.note`, `greenlight_checklist.note` | Company notes | No | Kept |

### Who may do what (the policy, `GreenlightPolicy`)

Words used below: **internal** = owner, admin or member of the owner company (`ProjectAccess::internal`
`:203`); **manager** = owner or admin (`manages` `:209`); **pool** = the stage's approvers (Initial,
Gut-check) or the committee (Quadrant, Committee), counted only while each is still an active
internal member.

| Ability | Who (recommended; P4) |
|---|---|
| `view` the pipeline | Internal people who see the project; and, for this pipeline only, its approvers and the company's committee members (P4 = A) |
| `start`, `editIntake`, `setManager`, `nameApprovers`, `submit`, `scoreQuadrant`, `editChecklist`, `send`, `needsDevelopment`, `note` | Internal people who see the project (the prototype's `canAct`, L6521) |
| `vote` | A member of the stage's pool |
| `close` (early), `reopen`, `reconsider` | Managers (the prototype's admin, L6520) |
| `manageCommittee` | Managers |
| Edit or delete a note | Its author (by id, not name); a manager may delete |
| Partners, externals, clients | Nothing: 404 (as any project data they cannot see) |

An archived project's pipeline is read-only: every write answers 409 `project_archived`.

### The state machine

State = (`stage`, `status`, `round`). Every row below is **one conditional `UPDATE greenlights … WHERE
id = :id AND stage = :stage AND status = 'open' AND round = :round`** (or `status = :outcome` for
Reopen and Reconsider) inside one transaction with its `greenlight_events` row, its `company_activity`
row and its notifications (sent after commit). Zero rows changed → 409 and nothing is written. Each
"negative" test is eligible in every way but one (STANDARDS).

| # | Transition | Who | Rule | Event (decision log) | Activity | Notification | Test | Negative test (all true but one) |
|---|---|---|---|---|---|---|---|---|
| T0 | (none) → `submission`, open, round 1 | `start` | One pipeline per project (unique key) | — | `greenlight.started` | — | `StartGreenlightTest`: creates it | A second start answers 409 `greenlight_exists`; an external, a partner, a member not on the project: 404 |
| T1 | `submission` → `initial` | `submit` | Intake: the six required keys non-blank; ≥ 1 approver at Initial **and** at Gut-check | `submitted` | `greenlight.submitted` | `greenlight_vote_needed` (stage initial) to the Initial approvers | `SubmitGreenlightTest` | One required key blank → 409 `greenlight_intake_incomplete`; no Gut-check approver → 409 `greenlight_approvers_missing`; sent twice → second 409 `conflict` |
| T2 | Cast or change a vote at `S ∈ {initial, gutcheck, quadrant, committee}` | `vote` (in S's pool) | Status open; the request names (stage, round) and they are current; at Quadrant all four scored; value yes / no / abstain; a change overwrites until decided | — | `greenlight.voted {stage, round, value}` | — | `CastVoteTest` | Not in the pool → 403; stage or round not current → 409 `greenlight_vote_closed`; Quadrant with three scores → 409 `greenlight_quadrants_unscored` (the prototype's bypass, L2926, closed); removed from the committee after voting → their vote no longer counts |
| T3a | Decide S, **pass**, S ∈ {initial, gutcheck, quadrant} → next stage, round 1 | Automatic when every pool member has voted (T2), or `close` (T4) | Approver stage: yes ≥ 1. Quadrant: yes > no (abstain left out) | `approved` with the tally | `greenlight.decided {stage, round, outcome, yes, no, abstain, closed_early}` | `greenlight_vote_needed` to the next stage's pool (Gut-check approvers; the committee at Quadrant); at Quadrant → Ready: none (no vote at Ready) | `DecideStageTest`: one yes and two no passes Initial; 2–1 passes Quadrant | 0 yes and 1 abstain at Initial → passed; a 1–1 tie at Quadrant → passed |
| T3b | Decide `committee`, pass → status `greenlit` | as T3a | yes > no | `greenlit` | `greenlight.decided` | `greenlight_decided {outcome: greenlit}` to the project's internal people, the approvers and the committee | `DecideStageTest` | 2–2 → passed; all abstain → passed |
| T3c | Decide S, fail → status `passed`, `dropped_at_stage = S` | as T3a | not pass | `rejected` | `greenlight.decided` | `greenlight_decided {outcome: passed, stage}` to the same people | `DecideStageTest` | — |
| T4 | Close S early (decide now) | `close` (managers) | Status open, (stage, round) current, ≥ 1 vote (L6575), at Quadrant all four scored | as T3 with `closed_early: true` | as T3 | as T3 | `CloseVoteTest` | A member (not manager) → 403; no vote yet → 409 `greenlight_no_votes`; already decided → 409 `greenlight_vote_closed` |
| T5 | `ready` → `committee`, round 1 | `send` | All 22 items answered (received and result set); flags allowed | `sent_to_committee` | `greenlight.sent` | `greenlight_vote_needed` (committee) to the committee | `SendToCommitteeTest` | 21 answered → 409 `greenlight_checklist_incomplete`; stage not Ready → 409 `conflict`; empty committee → 409 `greenlight_no_committee` |
| T6 | Needs development at `ready`: `dev_loops + 1` | `needsDevelopment` | Stage Ready, status open; a note (optional, ≤ 2000) | `needs_dev` with the note | `greenlight.needs_development` | `greenlight_needs_development` to the project's internal people | `NeedsDevelopmentTest` | At Committee → 409 `conflict` (the prototype's Sícala had no stage check, L2949) |
| T7 | Reopen: `greenlit` → open at `committee`, round + 1 | `reopen` (managers) | Status greenlit, the request names the current round | `reopened` | `greenlight.reopened` | `greenlight_vote_needed` (committee) | `ReopenTest`: the old round's votes are kept and not counted | A member → 403; status passed → 409 `conflict` |
| T8 | Reconsider: `passed` at S → open at S, round + 1, `dropped_at_stage` null | `reconsider` (managers) | Status passed, the request names S and the current round | `reconsidered` | `greenlight.reconsidered` | `greenlight_vote_needed` to S's pool | `ReconsiderTest`: at Committee the status is open and the stage Committee (the prototype's L6447 mismatch fixed) | A member → 403; status greenlit → 409 `conflict` |

Not transitions (no stage change; each `company_activity` only, no decision-log row): intake edits
(`greenlight.intake_changed {keys}`), manager (`greenlight.manager_set`), approvers
(`greenlight.approver_added|removed {stage}`, notification `greenlight_approver_named` to the
person), quadrant score and note (`greenlight.quadrant_changed {quadrant}`), quadrant files
(`greenlight.quadrant_document_added|removed`), check-list (`greenlight.checklist_changed {item}`),
notes (`greenlight.note_added|edited|deleted`), committee (`greenlight.committee_added|removed`,
notification `greenlight_committee_added` to the person). The intake, the check-list and the
quadrants stay editable at any stage (L6659, L6641 "Scores can be set at any time"); approvers only
while their stage has not been decided; the committee at any time.

**A pool that changes during a vote.** Adding or removing an approver or a committee member never
decides by itself. The next vote or a close decides, counting only the current pool's votes of the
current round; a removed person's vote stays stored and is shown struck through, "no longer on the
committee".

### Concurrency (each decided by the database, each with a two-connection test)

1. **Two votes at once** (`ConcurrentVoteTest`). A vote first runs `UPDATE greenlights SET
   updated_at = now() WHERE id = :id AND stage = :s AND round = :r AND status = 'open'` (one
   statement: it checks the state and takes the row lock), then upserts its vote on the unique key,
   then counts the pool's votes and, if everyone has voted, decides (T3, the conditional update).
   The second vote waits on the row lock and then sees the first vote, so the stage is decided
   exactly once, by whichever vote completes it. Test: the last two voters at once; one decision
   event, both votes stored.
2. **A vote arriving as the stage closes** (`ConcurrentVoteCloseTest`). The close takes the same
   lock first and decides with `WHERE … round = :r AND status = 'open'`. If the close wins, the
   vote's guard update matches no row: 409 `greenlight_vote_closed`, no vote stored. If the vote
   wins, the close waits, then counts it. Test: both orders, forced with the lock wait as in
   `ConcurrentStageMoveTest.php:46-57`.
3. **Two people closing** (`ConcurrentCloseTest`). Both run the conditional decide; the second
   changes no row: 409 `greenlight_vote_closed`, one decision event, one set of notifications.

Break-revert BR4 and BR5 remove each guard; the tests catch them.

### API (all under the company middleware; `{project}` binding answers 404 as today)

| Method and path | Action | Ability |
|---|---|---|
| `GET /projects/{project}/greenlight` | The pipeline: stage, status, round, dev loops, manager, intake state (`done/6`, `complete`), approvers, the current round's votes by name (and the decided rounds'), quadrants with files, check-list (`answered/22`, flags), committee, notes, the decision log, `can` flags; `data: null` with `can.start` when not started | `view` |
| `POST /projects/{project}/greenlight` | T0 | `start` |
| `PATCH /projects/{project}/greenlight/intake` | Set fields and documents provided (partial) | `editIntake` |
| `PUT /projects/{project}/greenlight/manager` | `{userId \| null}` | `setManager` |
| `POST` / `DELETE /projects/{project}/greenlight/approvers/{stage}/{user}` | Name or remove an approver | `nameApprovers` |
| `POST /projects/{project}/greenlight/submit` | T1 `{from: "submission"}` | `submit` |
| `PUT /projects/{project}/greenlight/votes/{stage}` | T2 `{round, value}` | `vote` |
| `POST /projects/{project}/greenlight/close` | T4 `{stage, round}` | `close` |
| `PUT /projects/{project}/greenlight/quadrants/{quadrant}` | `{score?, note?}` | `scoreQuadrant` |
| `POST` / `DELETE /projects/{project}/greenlight/quadrants/{quadrant}/documents/{document}` | Link or unlink a project document (P6) | `scoreQuadrant` |
| `PUT /projects/{project}/greenlight/checklist/{itemNo}` | `{received?, result?, note?}` (explicit values, never a flip) | `editChecklist` |
| `POST /projects/{project}/greenlight/send` | T5 `{from: "ready"}` | `send` |
| `POST /projects/{project}/greenlight/needs-development` | T6 `{note?}` | `needsDevelopment` |
| `POST /projects/{project}/greenlight/reopen` | T7 `{round}` | `reopen` |
| `POST /projects/{project}/greenlight/reconsider` | T8 `{stage, round}` | `reconsider` |
| `POST` / `PATCH` / `DELETE /projects/{project}/greenlight/notes[/{note}]` | Notes | `note`, author |
| `GET /greenlight` | The Greenlight page: the pipelines the person may view, each with project, stage, status, round, "waiting for your vote", updated; filters stage and status; cursor paged | `view` per row |
| `GET` / `POST` / `DELETE /company/greenlight-committee[/{user}]` | The committee | read: internal; write: `manageCommittee` |

Errors: 404 `not_found` (not visible), 403 `forbidden` (visible but not allowed), 409 with the codes
in the table above (04-API-DESIGN: `conflict` "vote on a closed stage", `docs/04-API-DESIGN.md:39`),
422 validation. OpenAPI and the generated client updated (`composer openapi`, `npm run api:generate`).

### Part A — sub-steps (each green on its own)

| # | Sub-step | Gates green after it |
|---|---|---|
| A1 | Config `greenlight.php`, the ten migrations (structure only), models, `GreenlightSchemaTest`, tenancy and pii-map rows, fail-closed dataset; no route | API gates |
| A2 | Committee: routes, policy, Team page badge and owner/admin add/remove, `greenlight_committee_added`; the new notification-config test (every type has a row) | API + web gates |
| A3 | Start, intake, manager, approvers, submit (T0, T1); `GET` the pipeline | API gates |
| A4 | Votes and decisions (T2–T4), the three concurrency tests, `greenlight_vote_needed`, `greenlight_decided` | API gates |
| A5 | Quadrants and their files, check-list, send, needs development (T5, T6) | API gates |
| A6 | Reopen, reconsider (T7, T8), notes, the decision log read, `GET /greenlight` | API gates |
| A7 | Web: the Greenlight tab (stepper, stage bodies, vote blocks, dossier, log, notes), the intake and check-list dialogs, status kinds, EN/ES | web gates |
| A8 | Web: the Greenlight page and nav item; notification targets; e2e `greenlight.spec.ts` | full board |

### Part B — Sícala's greenlight tools

Read (run at once): `get_greenlight` (one project's pipeline as `GET` returns it, in the person's
language, votes by name, notes, the last 20 log entries), `list_greenlights` (the Greenlight page's
rows, "waiting for my vote" first). `open_page` gains the `greenlight` page and the project's
`greenlight` section (`OpenPageTool.php:25,27`).

Write (each a proposal; `authorize()` before the card and again at confirm, `ToolRuns.php:108-126`;
each calls the same action as its route): `start_greenlight`, `set_greenlight_intake` (fields and the
17 chips: the prototype's tool lacked the chips), `set_greenlight_manager`, `name_greenlight_approver`
(add **or remove**: the prototype's could only add), `submit_greenlight`, `cast_greenlight_vote`,
`close_greenlight_vote`, `score_greenlight_quadrant` (no files: placing files stays `place_file`'s and
the tab's), `set_greenlight_checklist_item`, `send_greenlight_to_committee`,
`mark_greenlight_needs_development`, `reopen_greenlight`, `reconsider_greenlight`, `add_greenlight_note`.
That is 2 read and 14 write tools (24 → 40); `ActivityEvent::TOOLS` and `ToolsTest.php:50-77` gain them.
A vote, a close, a reopen and a reconsider are always a card the person confirms; the card names the
project, stage, round and value ("Vote **yes** at Committee, round 1, on *Tidewater*"). Not offered to
externals or partners (`allowed()`); `cast_greenlight_vote` only to someone in a pool; close, reopen
and reconsider only to managers. Sícala never manages the committee (the prototype could not either).

| # | Sub-step |
|---|---|
| B1 | The two read tools, `open_page` additions, tests with recorded replies |
| B2 | The 14 write tools and their cards, tests (card refused when `authorize()` refuses; access lost between card and confirm refuses the confirm; a vote proposed at round 1 and confirmed after a reopen refuses: 409), the e2e Sícala step with `sicala-script.json` |
| B3 | Break-reverts, gate board, review, screenshots, walk preparation |

**Evidence.** Sícala's core (streaming, proposals, usage recording) is **not changed**: only tools are
added. So, per PROCESS §3 "Sícala evidence", the automated evidence is recorded replies (the fake
client) in every test, and the real-service evidence is Pedram's walk, with a Sícala step for the new
tools. The live-ai group is not required for this run.

### Screens (DESIGN-SYSTEM.md)

- **Project page, a new last tab "Greenlight"** (P8 = A), shown to those with `view`. Its label
  carries the status pill (`In progress`, `Greenlit`, `Passed`). Inside: a header line (stage,
  round, dev loops, manager), the six-stage stepper (decided ✓, current open, passed ✕), the current
  stage's body, the decision log, notes. **One primary per view:** the current stage's action (Intake
  complete — to Initial review / your vote / Send to committee); Close, Reopen, Reconsider and Needs
  development are secondary. Intake and check-list are 880-wide dialogs; on phones full-screen.
  **Nothing existing is removed or moved:** the ten current tabs, the action row and the header card
  are untouched. A new tab is an addition, not a move; if Claude reads it as a move, it needs an
  "Approved moves" row (§12) and Pedram's yes.
- **Greenlight page** (nav, after Board/Projects; P9): the data-table pattern (§5): project (cover
  thumbnail, title), stage, status pill, "Waiting for your vote" chip, updated; filters stage and
  status; empty state "No project is in greenlight yet"; the four states.
- **Team page:** the `Greenlight committee` chip on members' cards; owners and admins toggle it from
  the member's menu (prototype L1716–L1724). Nothing on the card is moved.
- **Status table** (`status.ts`), new kinds: `greenlight.open` info "In progress", `greenlight.greenlit`
  success, `greenlight.passed` danger; `greenlightVote.yes` success, `.no` danger, `.abstain`
  neutral, `.waiting` warning; `greenlightScore.strong` success, `.ok` warning, `.weak` danger;
  `greenlightResult.pass` success, `.flag` warning, `.na` neutral. `status.spec.ts` covers them.
- **Four states** on the tab, the page, the dialogs and the committee list: skeleton, empty, error,
  loaded.

### Notification types (5 new), activity events (21 new)

| Type | Data | Defaults in-app / email | Sent to |
|---|---|---|---|
| `greenlight_vote_needed` | project, stage (code) | on / on | The pool of a stage that opens for voting (T1, T3a, T5, T7, T8) |
| `greenlight_decided` | project, outcome (`greenlit`, `passed`), stage | on / on | The project's internal people, the approvers, the committee |
| `greenlight_needs_development` | project | on / off | The project's internal people |
| `greenlight_approver_named` | project, stage | on / on | The person named |
| `greenlight_committee_added` | — | on / on | The person added |

All open the project's Greenlight tab (the committee one opens the Greenlight page). Wording per P11.
Activity: `greenlight.started, intake_changed, manager_set, approver_added, approver_removed, submitted,
voted, decided, quadrant_changed, quadrant_document_added, quadrant_document_removed,
checklist_changed, sent, needs_development, reopened, reconsidered, note_added, note_edited,
note_deleted, committee_added, committee_removed`, plus the 16 tool names in `TOOLS`.

### New translation keys (EN and ES; about 330)

The 22 check-list items (name and acceptance note: 44), the 33 intake labels and three section
titles, the 17 "documents provided" chips, the six stages (label, who, gate question: 18), the four
quadrants (name, question: 8), scores, vote values and buttons per stage (the prototype's own words:
Like it / Drop, Sign off / Pass, Exec sign-off / Pass, Approve for production / Pass), the tab, page,
dialogs, empty and error states, the 18 error codes, 5 notification types (mail subject and line,
bell text, preference label), 21 activity events (text and name), 16 Sícala tool names and card
fields, status labels. The Spanish legal and finance terms (chain of title "cadena de titularidad",
completion guarantor "garante de finalización", bond "garantía de finalización / bond") are drafted by
me and listed in the review for Pedram to check on the walk.

### Tests and break-reverts

API (Pest): `GreenlightSchemaTest`, `GreenlightIsolationTest` (another company 404, a partner 404 on
a shared project, an external 404, a client page shows nothing), `GreenlightPolicyTest` (every ability
× owner/admin/member on the project/member not on it/approver/committee/external/partner),
`StartGreenlightTest`, `IntakeTest`, `ApproversTest`, `SubmitGreenlightTest`, `CastVoteTest`,
`DecideStageTest` (every rule row of I3, each as a dataset), `CloseVoteTest`, `QuadrantsTest`,
`ChecklistTest`, `SendToCommitteeTest`, `NeedsDevelopmentTest`, `ReopenTest`, `ReconsiderTest`,
`NotesTest`, `DecisionLogTest` (append-only), `CommitteeTest`, `GreenlightNotificationsTest`,
`NotificationConfigTest` (every type has a config row: closes the gap I10 premise 12),
`ConcurrentVoteTest`, `ConcurrentVoteCloseTest`, `ConcurrentCloseTest`, `GreenlightToolsTest`,
`GreenlightProposalsTest`. Web (Vitest): the tab per stage, the vote block, the dialogs, the page, the
status kinds, `activityText.spec.ts`, `notificationTarget`. **e2e** `greenlight.spec.ts`: desktop EN
and phone ES, then the swapped order (PROCESS v1.5): a project from start to greenlit with three
people (two approvers, a three-person committee), a pass at Gut-check and a reconsider, needs
development, Show-only for a member not on the project, nothing for an external; no CSP violation;
axe on the tab, the dialogs and the page; the Sícala step (a vote proposed and confirmed).

| # | Break-revert | Caught by |
|---|---|---|
| BR1 | Approver gates use the majority | `DecideStageTest` "one yes and two no passes Initial review" |
| BR2 | Abstain counted as no | `DecideStageTest` "2 yes, 1 no, 2 abstain passes the committee" |
| BR3 | A tie passes | `DecideStageTest` "a 1–1 tie at the committee is passed" |
| BR4 | The decide update without `AND round = :r AND status = 'open'` | `ConcurrentCloseTest` |
| BR5 | The vote's guard update removed (read in PHP, then write) | `ConcurrentVoteCloseTest` |
| BR6 | The server's quadrant lock removed | `CastVoteTest` "three scores: the vote is refused", `GreenlightToolsTest` |
| BR7 | The pool check removed | `CastVoteTest` "a committee member votes at Initial review: 403" |
| BR8 | A removed member's vote still counted | `CastVoteTest` "removed after voting: not counted" |
| BR9 | Reopen without a new round | `ReopenTest` "old votes are not counted" |
| BR10 | `close` allowed to members | `CloseVoteTest` "a member closes: 403" |
| BR11 | A partner gets `view` | `GreenlightIsolationTest` "partner with edit: 404" |
| BR12 | Intake required keys not checked | `SubmitGreenlightTest` "budget blank: 409" |
| BR13 | Check-list count not checked | `SendToCommitteeTest` "21 answered: 409" |
| BR14 | A tool's `authorize()` skipped at confirm | `GreenlightProposalsTest` "access lost between card and confirm" |
| BR15 | The decision log's append-only trigger dropped | `DecisionLogTest` |

### What it does not do yet (and tech-debt rows)

- Feed announcements (P1): **TD-076** "Greenlight announcements reach the feed", trigger phase 5, and
  posts are company-internal, never the prototype's global feed (I8).
- Deadlines, reminders, quorum (none in the prototype; P3 asks about quorum).
- A company's own check-list (03 §15 Q2).
- A greenlight result moving the project's stage or ticking `fin_green` (P2).
- If P11 = B: **TD-077** "Notification text names the project".

### Walk list (draft; one walk, at the end)

| # | Step | Why a person |
|---|---|---|
| W1 | On desktop in English, the main flow once with Pedram's own people: start, intake, approvers, two Initial votes, Gut-check, four scores and the committee's sign-off, the check-list, send, three committee votes → Greenlit | Layout, wording, the flow as a whole |
| W2 | The same tab and both dialogs at phone width in Spanish; the Spanish legal terms | Layout, translation |
| W3 | Sícala on the real service: "Where is *X* in greenlight?" (`get_greenlight`); "Vote yes on *X*" → the card → confirm; "Close the vote" as an admin; "Mark it needs development" | Real answers and cards |
| W4 | A "vote needed" and a "decided" email in Mailpit | Wording |
| W5 | The Greenlight page with three or more pipelines; the Team committee chip | Layout |

Left out, each covered by a test: every voting rule (`DecideStageTest`), early close, reopen and
reconsider (`CloseVoteTest`, `ReopenTest`, `ReconsiderTest`), the guards (`CastVoteTest`,
`SubmitGreenlightTest`, `SendToCommitteeTest`), who sees what (`GreenlightPolicyTest`,
`GreenlightIsolationTest`), races (the three concurrency tests), notifications' recipients
(`GreenlightNotificationsTest`), the e2e flow in both language orders.

### Deploy-log entry (draft)

```
P3 — Greenlight — PENDING
- Migrations: ten new tables (structure only; no row written): greenlight_committee_members,
  greenlights, greenlight_intake, greenlight_approvers, greenlight_votes, greenlight_quadrants,
  greenlight_quadrant_documents, greenlight_checklist, greenlight_notes, greenlight_events
  (with its append-only triggers).
- Settings, secrets, flags: none. Commands: none.
- No environment exists yet: nothing to deploy until the Staging phase.
```

---

## Plan questions (P1…P12)

**P1 — Feed announcements before the feed exists (I8).** The prototype posts five announcements to
a feed every company and every writer sees. There is no feed until phase 5.
- A) No posts now. The same moments go to the decision log and as notifications to the project's
  people and the committee; TD-076 posts them, company-internal, in phase 5. **(Recommended:** builds
  nothing from phase 5, and fixes the prototype's leak of titles and tallies to other companies.)
- B) Build a minimal internal "announcements" list on the Greenlight page now.
- C) Build the phase 5 `posts` table now.

**P2 — What greenlit does to the project (I7).** In the prototype, nothing: the stage stays where it
is and the production check-list's "Greenlight" item stays unticked.
- A) Nothing, as the prototype; the project page shows the result on its Greenlight tab.
  **(Recommended:** the stage stays the producer's choice; no automatic write into another feature.)
- B) Greenlit ticks the production check-list item `fin_green`.
- C) Greenlit also moves the project to Pre-production (through `MoveProjectStage`).

**P3 — The voting rules the prototype leaves open (I3).**
- (a) Quorum. A) None, as the prototype: decided when everyone has voted, or closed early by a
  manager with at least one vote. **(Recommended**, the prototype's rule.) B) A close needs more than
  half the pool to have voted.
- (b) Ties and all-abstain. A) Passed, as the prototype. **(Recommended.)** B) The vote stays open.
- (c) Reopen. A) A new round: everyone votes again, the old round's votes are kept and shown.
  **(Recommended:** 03's `round`; the prototype's version decides again on the first click.) B) Keep
  the old votes counting, as the prototype.
- (d) Reconsider. A) A new round at the stage where it was passed, the old votes kept. **(Recommended:**
  the prototype clears them instead, and loses the record.) B) Clear them, as the prototype.

**P4 — Who sees and runs the pipeline (I6).**
- (a) Committee members and approvers who are plain members not on the project. A) They see this
  project's pipeline (the Greenlight tab and the Greenlight page row), not the rest of the project; the
  project page opens with the Greenlight tab only. **(Recommended:** the committee must read the
  dossier to vote; the project's other sections stay as private as today.) B) Only owners, admins and
  the project's people can be approvers or on the committee. C) Naming an approver adds them to the
  project's people.
- (b) Who runs the steps. A) As the prototype: any internal person who sees the project starts,
  fills, names approvers and moves Submission and Ready; owners and admins close, reopen, reconsider
  and manage the committee. **(Recommended.)** B) Only owners and admins name approvers and move steps.
- (c) Co-production partners and externals. A) They see nothing of the owner's greenlight (404).
  **(Recommended:** the prototype's partner-admin powers break our co-production rule.) B) A partner
  sees the status only.

**P5 — The check-list's manager and notes (I5, I10 row 4).** The prototype has one "Project manager"
for the intake and check-list, as free text, and nothing per item; 03 has a note and a manager per item.
- A) One manager per pipeline, chosen from the company's people (`greenlights.manager_id`), and a
  note per item; no per-item manager. **(Recommended:** the prototype's header, as a real person; the
  note costs nothing and the 22 items invite one.)
- B) As 03: a manager and a note per item.
- C) As the prototype: free-text manager, nothing per item.

**P6 — Quadrant files (I10 row 6).** The prototype stores a file name only.
- A) A quadrant links project documents: upload into a new internal document collection
  `greenlight` (seen only by those who see the pipeline) or pick an existing document the person can
  see; `greenlight_quadrant_documents` links them. **(Recommended:** reuses the upload, the worker and
  the download rules.)
- B) No files on quadrants this phase; the note only (TD row).
- C) Link existing documents only, no new collection.

**P7 — Step order (prototype inconsistency).** The check-list dialog calls itself "Step 1" and leads
to the intake ("Step 2", L6124, L6226, L6245), while the pipeline puts the intake at stage 1 and the
check-list at stage 5.
- A) Follow the pipeline: no "Step n" in the dialogs' titles; both can be filled at any time.
  **(Recommended.)** B) Keep the prototype's labels.

**P8 — Where the pipeline sits.**
- A) A new last tab, "Greenlight", on the project page, with its status pill. **(Recommended:**
  DESIGN-SYSTEM's project page pattern; a 540-wide modal cannot hold the dossier and the dialogs on a
  phone.)
- B) A dialog opened from a button in the project page's action row, as the prototype.

**P9 — A Greenlight page in the navigation (not in the prototype).**
- A) Yes: the company's pipelines the person may view, "waiting for your vote" first. **(Recommended:**
  a notification needs somewhere to land, and committee members are often not on the project.)
- B) No; only the project's tab.

**P10 — The decision log (I10 row 7).** 03 has `greenlight_events`; the architecture says greenlight
history reads from the activity log, which only owners and admins can read.
- A) Both: `greenlight_events` (append-only) is the log everyone with `view` reads; every action also
  writes `company_activity` for the owners' audit. **(Recommended.)** Architecture §12 gets a line.
- B) Activity only, with a new per-project read for those with `view`.

**P11 — Notification wording (I10 premise 6).**
- A) As the P2-02 precedent, without the title: "Your vote is needed on a project in greenlight", and
  a click opens it. **(Recommended for this phase:** no change to the mail and bell code; TD-077.)
- B) Name the project and stage: the mail job and the bell resolve the title at send and read time
  (a read of the project inside its company, by the recipient's right to see it).

**P12 — A feature flag.** A) None: there is no environment, and the feature is reached only by those
who see a project. **(Recommended.)** B) `greenlight.enabled` per company.

### Open items I am tracking but not asking about

- Votes and notes are visible by name to everyone with `view` (the prototype, L6543–L6548); kept.
- A vote can be changed until the stage is decided (L6308); kept.
- The intake, the check-list and the quadrants stay editable after a decision (L6659); kept, each
  change in the company log.
- Prefill: the intake form shows the project's genre, logline (or tagline) and the company's name in
  the empty fields (L6082–L6084); saved only when the person saves.
- The quadrant stage's "Heads of Department + Exec Committee" votes with the greenlight committee
  (L6385, L6299); kept, with the prototype's label.
- "Film Committee" in check-list item 1 is the prototype's wording; kept verbatim.
- A disabled or removed member leaves every pool at once (counted only while active).
- Stage-4 scores do not feed the outcome (L6458); they only open the vote.

---

## For clearance

Questions first: P1–P12. Then the data model and its differences (I10 rows 1–14), the state machine,
the concurrency design, Part A and Part B sub-steps. No code, migration or test is written until this
plan is cleared and Pedram rules on P1–P12.

---

## Rulings and clearance (Claude's prompt "P3 GREENLIGHT — RULINGS AND PLAN CLEARANCE", 2026-11-27)

PROD-DATA RISK: none (new empty tables, structure-only migrations). Never write data to Pedram's dev
database.

**Rulings (Pedram, 2026-11-27):** P1 = A. P2 = A. P4 = A, A, A. P5 = A. P6 = A. P7 = A. P8 = A.
P9 = A. P10 = A. P11 = A. P12 = A.

**P3:** quorum = A at Initial and Gut-check (a manager may close after one vote); **at Quadrant and
Committee an early close needs votes from more than half the current pool** (409
`greenlight_quorum_missing` otherwise; test and negative test). Tie or all abstain = A. Reopen = A.
Reconsider = A.

**Wording:** the outcome status `passed` is shown as **"Not approved"** (ES **"No aprobado"**)
everywhere a person reads it; the stored value stays `passed`.

**Conditions (Claude):**
- **C1.** A pipeline-only viewer (an approver or committee member not on the project) gets the
  pipeline through its own resource with an explicit allowlist of project fields (title, format,
  genre, and what the intake shows). They can open documents of the new greenlight collection linked
  to a quadrant, and nothing else of the project: no other tab, document, budget, note or comment.
  Tests for each, in `GreenlightIsolationTest`.
- **C2.** A pool is never emptied under a live vote: removing the last approver of an undecided
  approver stage, or the last committee member while a Quadrant or Committee vote is open, answers
  409, with tests.
- **C3.** The config-row check for new notification types (the gap the inventory found) is a test in
  this run.
- **C4.** The Greenlight status on the project page and card uses the one status table (`status.ts`)
  and DESIGN-SYSTEM.md; nothing existing is removed or moved. The new tab is added to
  DESIGN-SYSTEM.md section 11.
- **C5.** Gate board per PROCESS v1.5, and from this run the swapped language order runs the
  end-to-end suite on the production build only (not also on the dev server). Written into
  PROCESS.md (v1.6).
- **C6.** If anything in the build contradicts the plan, or a data risk appears, stop and report.

The plan is cleared with these rulings and conditions. Build Part A (A1–A8) and Part B (B1–B3), each
sub-step green; one walk at the end; do not push.

---

## Walk result and addendum (Claude's prompt "P3 GREENLIGHT — WALK RESULT AND FIXES", 2026-11-27)

Pedram's walk W1–W5 done. Part 1, fixes F1–F7 (web, plus one field on the project card resource:
F7 answers the review's Q1 = B). Part 2, Pedram's ruling: **each person's own quadrant score**
(D1–D7), which changes the plan as below. PROD-DATA RISK: none (no environment); one structure-only
migration.

### Data model (D1, D6, D7)

- **New table `greenlight_quadrant_scores`** (scope C): company_id, greenlight_id ((company_id,
  greenlight_id) → greenlights), quadrant (`creative`, `finance`, `production`, `business`), user_id?
  → users on delete set null (an erased person stays as "Deleted user", as votes), score (`strong`,
  `ok`, `weak`)?, note? (≤ 5000), created_at, updated_at; **unique(greenlight_id, quadrant, user_id)**.
- **`greenlight_quadrants` is dropped.** It held only the shared score, note and `scored_by`; nothing
  else refers to it (quadrant documents refer to the pipeline and the quadrant code, D6). The migration
  writes no row; dropping the table discards the shared scores already entered in a dev database (the
  test scores must be entered again; Pedram knows). `down()` recreates it empty.
- pii-map: `greenlight_quadrant_scores.user_id, score, note, created_at, updated_at` (a person's score
  and note: export yes (own); erasure: `user_id` set null, "Deleted user"); the `greenlight_quadrants`
  rows removed.

### Who scores (D2), what is shown (D3)

- `scoreQuadrant`: the project's insiders **and the company's committee members** (a pipeline-only
  committee member scores too); an approver who is neither does not. A person writes only their own
  row. Everyone who views the pipeline sees every score and note by name.
- The pipeline answer's quadrant: `scores` (each person: name, score, note, counts), `tally`
  (strong, ok, weak among people who still count), `mine` (the person's own score and note), and the
  documents.

### The changed rule (D4)

- **The Quadrant vote opens when each of the four quadrants has at least one score by a person who
  still counts** (an active owner, admin or member). Enforced on the server for the route and Sícala,
  replacing "all four scored". Test: a quadrant whose only score is by someone disabled keeps the vote
  closed (409 `greenlight_quadrants_unscored`); every way but one: one active score in each opens it.
- **BR20:** the "still counts" filter removed from the D4 check → caught by that test.

### Sícala (D5)

- `score_greenlight_quadrant` sets the person's own score and note (offered to committee members as
  well as insiders); `get_greenlight` returns each quadrant's scores by name and the tally.

### Tests

`QuadrantScoresTest`: own row only (two people, two rows, no overwrite); a committee member not on
the project scores; an approver who is not on the committee and not on the project may not (403); an
external and a partner 404; the D4 rule and its negative; the tally counts only people who count.
`GreenlightToolsTest`, `CastVoteTest`, `GreenlightIsolationTest` and `GreenlightSchemaTest` follow.
