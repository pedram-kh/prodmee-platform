> Detail behind `P3-plan.md` I1–I9. Written read-only by a research subagent of Claude Code, 2026-11-27; key lines spot-checked against the file (L6317, L6074, L6309, L6575, L6260, L6347, L6442, L6381, L2478, L6047–L6069, L6433).

# Prototype inventory: GREENLIGHT (vJul23l)

Source: `docs/reference/prodmee-slate-content-crew-ep_vJul23l.html`. All citations are `L<line>` in that file.
Read-only inventory; nothing was changed.

Core code blocks:
- CSS: L1128–L1245 (`/* Greenlight committee */` … `/* approver picker + dossier */`)
- Team-page committee badge: L1716–L1724
- Project page (one-pager) Greenlight button: L2478–L2480
- Sícala action spec: L2771–L2781; Sícala data context: L2853–L2865; Sícala executor: L2904–L2957
- Data, intake, checklist, voting, pipeline, panel: L6042–L6734

Note on ordering: the pipeline code (L6381–L6388) and the step modals' own headers disagree. The check-list
modal is titled "GREENLIGHT · STEP 1" (L6226) and its button leads "Next → Intake Form" (L6245); the intake
modal is "GREENLIGHT · STEP 2" (L6124). In the pipeline the intake is stage 1 (Submission & Intake) and
the check-list is stage 5 (Ready for Greenlight). This is an inconsistency in the prototype.

---

## I1. Where the feature lives (screens, panels, dialogs, buttons)

### 1. Entry points
| Where | What | Lines |
|---|---|---|
| Project one-pager (project modal), tools row | Button `op-edit op-gl-<status>`, `onclick="openGreenlight(id)"`, title "Greenlight committee". Label: `● Greenlit` / `● Passed` / `◔ In committee` / `○ Greenlight` by `p.greenlight.status`. Shown only when `opts.edit && !opts.share` | L2478–L2480; colours L1143–L1145 |
| Team view (internal team cards) | Member with committee seats: badge `● GREENLIGHT` (tooltip lists companies). Admin only: click toggles membership; non-members get `+ GL` (admin only) | L1716–L1724; CSS L1220–L1222 |
| Sícala chat | `gl_open` action opens the panel | L2772, L2908 |

`opts.edit` is true for `admin` and `member` (`openProject`, L1747). It is false for externals and on the
shared client page (`share:true`, L2264, L4075). So there is no Greenlight button for externals or on client links.

### 2. Greenlight Pipeline panel (`openGreenlight(pid, editing)`, L6514–L6734)
A modal (`#glWrap`, `mpf-scrim`, card 540px wide, L6710–L6712). Clicking the scrim closes it (L6732). Close `×` (L6713).
Contents, top to bottom:
- Eyebrow `GREENLIGHT PIPELINE · <owner company name or 'Prodmee'>` (L6714), the project title (L6715)
- Status badge `stBadge` (L6688–L6690): `● GREENLIT — PROD` / `● PASSED · <stage label>` / `◔ <CURRENT STAGE LABEL>`
- A vertical stepper of the 6 stages (L6674–L6687). Each stage header is clickable (`glToggleStage`, L6509–L6513) to expand or collapse it. The header shows label, `who` and a caret. When expanded it shows the `gate` question (`glp-gatelbl`) and the stage body (`stageBody`, L6589–L6673). The icon is `✕` for the dropped stage, `✓` for stages before the current one (or all when greenlit), `●` for the current stage and `○` for the rest (L6675–L6678). The current (or dropped) stage auto-expands (L6525–L6528). Expansion state resets when you open a different project (L6526).
- If greenlit or passed: `FINAL GREENLIGHT DECISION` box with the tally and how long ago it was decided, then the log (L6718–L6723). Otherwise `DECISIONS SO FAR` with the log (L6724). The log shows the **last 6** entries, newest first: `by · stage · verdict — "note" · time ago` (L6691–L6694).
- `NOTES` list plus an "Add a note…" input and a `Post` button (Enter also posts) (L6725–L6730). Notes have edit `✎` and delete `×` tools (L6695–L6708).

Buttons inside stage bodies:
- Submission: summary bar → opens the Intake modal (`glIntakeOpen`, L6600–L6604); approver chips per stage (`glApproverToggle`, L6606–L6610); `✓ Intake complete — to Initial Review` (L6614)
- Initial: `✓ Like it` / `✕ Drop` / `− Abstain` (L6621, vote buttons L6567–L6571)
- Gut-check: `✓ Sign off` / `✕ Pass` / `− Abstain` (L6623)
- Quadrant: per quadrant a note input, `＋ Attach` file input, file chips (click → notice; `×` deletes), and a `Strong | OK | Weak` segmented control (L6625–L6639); then the vote `✓ Exec sign-off` / `✕ Pass` / `− Abstain` (L6641)
- Ready: summary bar → opens the Check-list modal (L6646–L6651); `▶ Send to Greenlight Committee`, or a disabled-look `▶ Send — check-list n/22` that opens the check-list (L6654–L6656); `↻ Needs development` (L6657)
- Committee: Process Dossier (L6669, `glDossierHTML` L6487–L6508) and the vote `✓ Approve for production` / `✕ Pass` / `− Abstain` (L6669). When greenlit, `Reopen vote` (admin) (L6667)
- Any vote block: `Close vote now (y–n)` (admin, at least one vote) (L6575); `Edit committee` / `Done` (admin, active committee-pool stage) (L6584), with `×` remove and `+ Add` in edit mode (L6549, L6552–L6559)
- The dropped stage: `✕ Passed here — <verdict>` and `Reconsider` (admin) (L6592–L6593)

### 3. Document check-list modal (`glChecklistOpen`, L6195–L6252)
`#glClWrap`, 660px wide. Header: back `←` (back to the pipeline), eyebrow `GREENLIGHT · STEP 1 · <title>`, title "Document check-list", a flag-count pill and an `answered/22` pill (L6223–L6233). A row with Project Manager, Date and Status (L6234–L6239). 22 rows (L6202–L6218), scrollable (L6240). Footer: progress bar, `n pass · n flagged`, and `Next → Intake Form`, shown only while `gl.status==='none'` and enabled only when complete (L6241–L6247). Clicking the scrim closes it (L6249).

### 4. Project Intake Form modal (`glIntakeOpen`, L6106–L6169)
`#glIntWrap`, 720px wide. Header: back `←`, eyebrow `GREENLIGHT · STEP 2 · <title>`, title "Project Intake Form", pill `n/6 required` (L6121–L6130). A row with Project Manager, Intake Date and Status (L6131–L6136). Sections BUSINESS AFFAIRS, FINANCE · FINAL CONFIRMED FINANCING, CAP PROJECT EVALUATION · INITIAL REQUIREMENTS (L6137–L6160). Footer `* required to complete the intake` and `Done` (back to the pipeline) (L6161–L6164).

### 5. Not present
- No slate-board column, filter, list or dashboard of greenlight projects. `glChipHTML` (L6275–L6278) returns `''` and is never called.
- No separate committee-management screen beyond the Team badges and the in-panel "Edit committee".

---

## I2. The six stages

`GL_STAGES` (L6381–L6388):

| # | id | label | who (shown) | gate (shown) |
|---|---|---|---|---|
| 1 | `submission` | Submission & Intake | Project card created in Prodmee | Intake Form complete? |
| 2 | `initial` | Initial Review | First Contact Team | Like it? |
| 3 | `gutcheck` | Gut-check & Sign-off | Executive sign-off | Signed off? |
| 4 | `quadrant` | Four-Quadrant Analysis | Heads of Department + Exec Committee | Exec committee sign-off? |
| 5 | `ready` | Ready for Greenlight | Document check-list (22 items) | Ready for greenlight? |
| 6 | `committee` | Greenlight Committee | Final approval | Approved for production? |

Header comment: "Approve continues; reject drops the project; "needs development" loops with a note" (L6376–L6380).
The current stage is `gl.stage` (default `submission`, L6390). A separate `gl.status` holds one of
`none | committee | greenlit | passed`.

**1 Submission & Intake** (L6597–L6619)
- Shows: an intake progress bar `done/6` (COMPLETE chip or "Open Intake Form"), and two approver pickers, `APPROVER(S) · INITIAL REVIEW` and `APPROVER(S) · GUT-CHECK`. The chips list members of the owner company (`m.companyId===cid||!cid`, L6607).
- Forward: `glAdvance(pid,'submission','intake-complete','')` (L6614). The button appears only if `isActive && canAct && inSt.complete && both` (both stages have at least one approver) (L6611–L6614). Otherwise it shows "Complete the intake" or "Designate approver(s) for Initial Review and Gut-check", then "to move on. Materials for every step can be prepared at any time." (L6615). `glAdvance` moves to the next stage and logs (L6421–L6432).
- Back or out: none defined at this stage.

**2 Initial Review** (L6620–L6621): a vote block over the designated `initial` approvers. Yes = "Like it", No = "Drop".
- Forward: decision passes → next index, `gutcheck` (L6324–L6325). Out: decision fails → `status='passed'`, `droppedAt='initial'` (L6330).

**3 Gut-check & Sign-off** (L6622–L6623): a vote block over the `gutcheck` approvers. Yes = "Sign off", No = "Pass". Forward → `quadrant`; out → passed at `gutcheck`.

**4 Four-Quadrant Analysis** (L6624–L6642): four quadrant cards (note, files, score), then a vote block over the **company greenlight committee** (`glVoterPool` returns the committee for any stage other than initial/gutcheck, L6294–L6300). Yes = "Exec sign-off", No = "Pass". The vote is locked until all four quadrants have a score: "Score all four quadrants to open the exec vote. Scores can be set at any time." (L6641; `glQuadDone` L6458). Forward → `ready`; out → passed at `quadrant`.
- The prototype labels this "Heads of Department + Exec Committee" (L6385) but votes with the greenlight committee pool. It does not define a separate exec committee.

**5 Ready for Greenlight** (L6643–L6661): check-list progress bar `answered/22`, flag count, COMPLETE chip or "Open check-list", and a `↻ n development loop(s)` line if `devLoops` (L6652). No vote.
- Forward: `▶ Send to Greenlight Committee` → `glAdvance(pid,'ready','docs-complete','')` → `glSubmit` (L6427–L6428), which sets `stage='committee'`, `status='committee'`, `submittedTs`, and posts to the feed (L6340–L6346). Shown only when `isActive && canAct && clSt.complete` (L6653–L6655).
- Loop: `↻ Needs development` → `glNeedsDev` (L6657, L6433–L6441). The stage stays `ready` (see I3).
- Out: none (no drop at this stage in the UI).
- Not active: "The check-list can be filled at any time." (L6659). Active without `canAct`: "The team readies the dossier here." (L6658).

**6 Greenlight Committee** (L6662–L6670; the `case 'committee':` label appears twice on L6662, harmless): the Process Dossier and a vote block over the committee. Yes = "Approve for production", No = "Pass".
- Forward: pass → `status='greenlit'`, `decidedTs` (L6320–L6322). Out: fail → `status='passed'`, `droppedAt='committee'` (L6330).
- When greenlit: `● GREENLIT · y–n · moving into production`, the locked vote list and admin `Reopen vote` (L6663–L6667).

**Moving backward:** the prototype defines no action that moves `gl.stage` to an earlier stage. "Needs development" does not change the stage. "Reconsider" re-opens the stage where the project was dropped (L6442–L6449). "Reopen" re-opens the committee (L6347–L6351).

**Dropped/passed rendering:** the dropped stage shows `✕ Passed here — <last log verdict for that stage>` plus admin `Reconsider`, and the locked vote list (L6590–L6594). Later stages still render their bodies. Voting is refused because `isActive` requires `!dropped` (L6541).

**Unused path:** `glDrop(pid,stage,label)` (L6412–L6420) sets passed, logs `drop` with the `#glGateNote` note and posts to the feed. It is **never called** (only its definition at L6412). No `#glGateNote` element exists in the rendered UI, so the note fallbacks in `glAdvance`/`glNeedsDev` (L6423, L6435) read nothing in the UI.

---

## I3. Rules exactly as coded

### Outcome function
```js
function glStageDecide(p,stage){                                   // L6312
  const t=glTally(gl,stage);
  const approverStage=(stage==='initial'||stage==='gutcheck');
  const pass=approverStage?t.yes>0:t.yes>t.no; /* approver gates: one yes moves it on — the record travels to the committee */  // L6317
  glLogPush(p,stage,(pass?'approved ':'rejected ')+t.yes+'–'+t.no,'');
  if(pass){ if(stage==='committee'){ gl.status='greenlit'; gl.decidedTs=Date.now(); glFeed(...GREENLIT...) }
            else { gl.stage=GL_STAGES[Math.min(i+1,len-1)].id; if(gl.stage==='committee')gl.status='committee'; glFeed(...clears...) } }
  else { gl.status='passed'; gl.droppedAt=stage; gl.decidedTs=Date.now(); glFeed(...Passed at...) }
}
```
Tally (L6280–L6283): `{yes, no, abs, n}`, where `n` is the number of recorded votes (including abstain).

### Approver gates (initial, gutcheck)
- **One yes is enough:** `t.yes>0` (L6317), regardless of the number of no votes. Example: 1 yes and 2 no passes.
- Fails only if there are zero yes votes (all no and/or abstain).
- Voters: only the designated approvers of that stage (`glVoterPool`, L6296–L6297). Others get the toast "Only the designated approver(s) decide this step" (L6307).
- If no approver is designated: "No approver designated — set them in Submission & Intake." (L6562–L6563). In the UI you cannot advance from submission without approvers for both stages (L6611–L6614).
- "One yes" does not end the vote at once. The decision fires automatically only when **every pool member has voted** (L6309) or an admin closes the vote (L6575).

### Majority (quadrant, committee)
- `t.yes>t.no` (L6317): a simple majority of the votes cast that are not abstentions.
- **Abstain:** counted in `n` (it counts toward "everyone has voted", L6309, and the header `n/pool`, L6583) but **not** in the pass comparison. Abstentions are therefore outside the denominator. An abstain-only result is 0>0, false: PASSED.
- **Tie:** `yes>no` is false, so a tie is **PASSED** (dropped).
- **Quorum / minimum votes:** none. Automatic close needs every pool member to vote (`Object.keys(votes).length>=pool.length`, L6309). An early close needs at least one vote of any kind (`t.n>0`, L6575). So an admin can decide on a single vote (for example 1–0 greenlit). The prototype defines no quorum.
- The help text for non-voters: "Committee members vote — closes at <committee size>." (L6573).

### Voting mechanics
- `glStageVote(pid,stage,val)` (L6301–L6311): refused unless `gl.stage===stage` and status is not passed or greenlit ("Voting is open on the active stage only", L6304). Refused unless the current user is in the pool (L6307). Stores `stageVotes[stage][me.id]=val`, so **re-voting overwrites** your earlier vote until the stage is decided.
- Values: `'yes' | 'no' | 'abstain'` (L6568–L6570).
- Quadrant lock: in the UI the vote buttons and Close are hidden until all four quadrants have a score (`opts.lock`, L6564, L6575, L6641). `glStageVote` itself does **not** check `glQuadDone`, so a Sícala `gl_vote` at `quadrant` bypasses the lock (L2926–L2930).
- Tally edge case: `glTally` counts every stored vote. A committee member removed after voting keeps their vote in the tally, and the auto-close compares the stored vote count to the current pool size (L6281, L6309). The prototype does not handle this.

### Closing early
- `Close vote now (y–n)`: **admin only** (`isAdmin` = `me.type==='admin'`, L6520), only on the active stage, only when `t.n>0`, and not when locked (L6575). It calls `glStageClose` → `glStageDecide` (L6334–L6337). This works at the approver stages too, where it applies the one-yes rule.

### Needs development
`glNeedsDev` (L6433–L6441):
```js
gl.devLoops=(gl.devLoops||0)+1;
glLogPush(p,'ready','needs-dev',note);
glFeed(p,'↻ «'+p.title+'» needs development before greenlight'+(note?' — "'+note+'"':'')+'. Departments keep working.');
```
- Changes neither stage nor status. Clears no votes. The counter `devLoops` has **no limit**.
- UI: only at the active `ready` stage, for admins and members (L6653, L6657). The UI passes no note (no `#glGateNote` input exists). Sícala can pass one (L2780, L2950).
- `glNeedsDev` does not check the stage. Sícala's `gl_needs_dev` (L2949–L2951) works at any stage and always logs it against `ready`.
- Shown as `↻ n development loop(s)` (L6652) and the dossier row `Dev loops ↻ n` (L6506).

### Reopen (after greenlit)
`glReopen` (L6347–L6351): `gl.status='committee'; gl.decidedTs=null;`. Admin only (button L6667). It does **not** clear the committee votes, writes no log entry and posts nothing to the feed. Because the stored votes already equal the pool size, the next vote (any re-vote) decides again at once (L6309). The prototype does not define re-vote semantics beyond this.

### Reconsider (after passed)
`glReconsider` (L6442–L6449):
```js
if(gl.droppedAt&&gl.stageVotes)gl.stageVotes[gl.droppedAt]={};
gl.status='none';delete gl.droppedAt;gl.decidedTs=null;
glLogPush(p,gl.stage,'reconsidered','');
```
Admin only (button L6593). It clears that stage's votes and voting reopens at the same stage (`gl.stage` was never changed on a drop). No feed post. If the drop was at `committee`, status becomes `none`, not `committee`, while the stage stays `committee`. The project button then reads `○ Greenlight` instead of `◔ In committee` (L2479). This is an inconsistency.

### Passed / dropped / greenlit: final?
- `passed` = dropped at a stage (`droppedAt`). It is the outcome of any failed vote, at any of the four voting stages. It is final unless an admin presses Reconsider.
- `greenlit` is final unless an admin presses Reopen vote.
- "Dropped" is used only as UI wording (`Drop` button at Initial Review, L6621) and as the field `droppedAt`. There is no separate `dropped` status.
- The slate stage list has an "Archived / dropped" stage (L1351), but greenlight never sets it (see I7).

### Who may act (the `canAct` rule)
`canAct = isAdmin || me.type==='member'` (L6521). It gates the approver chips (L6609), the submission advance (L6613) and the ready-stage buttons (L6653). Quadrant scoring, notes and file attachments have **no role check** (L6450–L6473, L6352–L6357), beyond the fact that only admins and members can reach the panel.

---

## I4. The intake form

Storage: `gl.intake = {f:{}, caps:{}, cast:'', tentative:'', logline:'', flags:'', terms:'', ts}` (L6077).

**Header row**
- Project Manager: text input. Stored as **`gl.checklist.manager`** (shared with the check-list, L6133, `glClManager` L6191–L6194). Placeholder is the current user's name.
- Intake Date: display only, `new Date(it.ts).toLocaleDateString()` (L6134).
- Status: `COMPLETE` / `IN PROGRESS` chip (L6135).

**BUSINESS AFFAIRS**: `GL_INTAKE_BA` (L6071). All are single-line text inputs (`fld`, L6111–L6115). Values live in `intake.f[key]` and are saved on change (`glIntSet`, L6088–L6096).

| key | label | required |
|---|---|---|
| producers | Producer(s) | * |
| coprod | Co-Production Partners | |
| director | Director | * |
| writers | Writer(s) | * |
| dp | Director of Photography | |
| editor | Editor | |
| pdesign | Production Designer | |
| composer | Composer | |
| castingdir | Casting Director | |
| prodco | Production Company | * |
| rights | Rights Holder(s) | |
| underlying | Underlying Material | |
| guarantor | Completion Guarantor | |
| salesdom | Sales Agent (Domestic) | |
| salesfor | Sales Agent (Foreign) | |
| presales | Pre-Sales | |
| genre | Genre | * |
| location | Shooting Location | |
| prep | Prep Date | (text input, not a date picker) |
| principal | Principal Date | (text) |
| ppdays | PP Days | (text) |

Then textareas stored on `intake` directly (`glIntTxt`, L6097–L6100): **Logline** (`logline`, 2 rows, L6142–L6143), **Confirmed Cast** (`cast`, 3 rows), **Tentative Cast** (`tentative`, 3 rows) (L6145–L6148), **Other Information / Flags** (`flags`, L6150–L6151).

**FINANCE · FINAL CONFIRMED FINANCING**: `GL_INTAKE_FIN` (L6072). All text inputs; `budget` has placeholder `$` (L6154).

| key | label | required |
|---|---|---|
| loan | Loan Granted | |
| budget | Total Budget | * |
| pctbudget | % of Budget | |
| loantype | Type of Loan | |
| deferments | Deferments | |
| backend | Final Back-end | |
| salesest | Sales Estimates | |

Then the textarea **Other Information / Terms** (`terms`, L6156–L6157).

**Required and how enforced:** `GL_INTAKE_REQUIRED=['producers','director','writers','prodco','genre','budget']` (L6074).
These fields get a red `*` (L6113). `glIntState` counts the non-blank ones after trim and sets
`complete = done===6` (L6085–L6086). Enforcement is only that the submission advance button needs
`inSt.complete` (L6613); the Sícala action does the same (L2937–L2938). Nothing validates format or type.
Free text such as "TBD" counts as filled. Prefill (L6082–L6084): `genre` ← `p.genre`, `logline` ← `p.logline || p.tagline`,
`prodco` ← owner company name. The prefill happens in memory inside `glIntState` and is saved on the next save.

**CAP PROJECT EVALUATION · INITIAL REQUIREMENTS** (the "documents provided" list): `GL_INTAKE_REQ` (L6073). Each item is a toggle chip,
stored as `intake.caps[index] = true|false` (`glIntCap`, L6101–L6105, render L6116). They are **not** required for completion. The 17 items, in order:
1. Script
2. Synopsis
3. Finance Structure
4. Sales Agency/Agreements
5. Chain of Title (COT)
6. COT Payments (if applicable)
7. Sales Estimate
8. Incorporation Documents of Rights Holder(s)
9. Producer & Director Information
10. Attachments (in front & behind camera)
11. Confirmation of Key Cast & Crew
12. Budget
13. Cash Flow
14. Production Schedule
15. Deferrals
16. Pre-sales Agreements/Information
17. Bond Information

---

## I5. The 22-document check-list

`GL_CL` (L6047–L6070), as `[document, acceptance note]`, verbatim:
1. Intake Form — Completed and approved by Film Committee
2. Synopsis — Synopsis and logline provided
3. Script — Most recent draft with script coverage
4. Finance Structure — Conforms to budget — loan amount conforms to Fund structure
5. Financing Agreements / Terms (3rd parties) — Financing agreements/terms provided & reviewed
6. Sales Agency Agreement — Foreign sales agent agreement/terms reviewed (domestic if applicable)
7. Incorporation Documents of Right Holders — All documentation provided
8. Chain of Title — Full clean chain of title reviewed — any issues outlined in intake form
9. Chain of Title Payments — Proof of payments provided as applicable
10. Sales Estimates — Sales agent estimates — final and used for Collateral Analysis
11. Collateral Analysis — Minimum Fund coverage reached
12. Producer and Director Information — Producer & Director CV, bios provided
13. Confirmation of Key Cast & Crew — Agreements/terms provided — reviewed against budget & schedule
14. Recoupment Schedule — Draft provided — Fund position confirmed
15. Budget — Budget reviewed and conforms to finance structure — bond approved
16. Cash Flow — Production cash flow conforms to both budget and production schedule — bond approved
17. Production Schedule — Production schedule conforms to the budget and appears feasible — bond approved
18. Deferrals — Documentation & approval of deferrals and placement (if any)
19. Pre-Sale Agreements / Information — Pre-sale agreements provided (if any)
20. Bond Company — Bond company and attachment confirmed
21. Other documents (if applicable) — Due diligence of any other applicable documentation
22. Letter of Interest / Intent — Letter of Interest/Intent prepared, if applicable

The count is derived from the array (`total:GL_CL.length`, L6182). The literal 22 appears only in labels and in Sícala (L6386, L6656, L2774 `1-22`, L2916 `ix>21`, L2945 `/22`).

**Per-item fields** (`gl.checklist.items[index]`, set by `glClSet`, L6184–L6190; render L6202–L6218):
- `received`: `'yes' | 'no' | 'na'` (buttons Yes / No / N/A)
- `result`: `'pass' | 'flag' | 'na'` (buttons Pass / ⚑ / N/A; `RES` map at L6201 is defined but unused)
- There is **no per-item note, no per-item manager, no file and no timestamp**.
- Check-list level: `manager` (text, shared with the intake header), `startedTs` (shown as the Date), and a Status chip (L6172, L6234–L6239).

**Completion rule** (`glClState`, L6175–L6183): an item is "answered" when `received` and `result` are both set, to any values. `complete = answered===22`.
`received='no'` together with `result='pass'` counts as answered. Flags are counted (`flag`) and shown, but **do not block** sending.
Enforcement: the Send button needs `clSt.complete` (L6654–L6655); Sícala checks the same (L2944–L2945). `glAdvance` itself does not check it.
Editable at any stage (L6659). The `Next → Intake Form` footer button appears only while `status==='none'` (L6244).

---

## I6. Who does what

**Role model:** people have `type` = `'admin' | 'member' | 'external'`, `companyId`, and an optional `platformAdmin` flag (seed L1414–L1428; `isAdmin` L1471, `isPlatformAdmin` L1473). Committee seats are `member.glc = [companyId, …]` (L6258).
Note: the company admin and the platform admin are not told apart in greenlight. Every check is `me.type==='admin'` (L6520).

| Capability | Who | Lines |
|---|---|---|
| See the Greenlight button / open the pipeline | `admin` or `member` for whom the project is visible: an admin sees every project of the active company scope, a member only projects they are a member of. Not externals, not share links | L1479–L1486, L1747, L2478 |
| "Submit" (start; fill intake / check-list; advance submission) | Any admin or member (`canAct`). The prototype defines no separate "submitter" role | L6521, L6613 |
| Name approvers (initial, gutcheck) | Any admin or member (`canAct`), from the owner company's members. A toggle, any number | L6606–L6610, L6285–L6293 |
| Vote at initial / gutcheck | Only the designated approvers of that stage | L6296–L6297, L6307 |
| Vote at quadrant and committee | Members of the owner company's greenlight committee (`glCommitteeFor(p.companyId)`) | L6299, L6531 |
| Who is on the committee | People with `glc` containing the company id. If empty, `glSeedCommittee` silently puts the **first 3 members of that company** (array order) on it. This runs on every `glMigrate`, so removing everyone re-seeds it | L6257–L6266, L6401 |
| Manage the committee | Admin: the Team page badge toggle (for the member's own company, L1721–L1722), and the panel's "Edit committee" at an active quadrant or committee stage (L6584). The panel's add-list shows **all** members not on the committee, from any company (L6553) | L6267–L6274 |
| Close a vote early / Reconsider / Reopen | Admin only | L6575, L6593, L6667 |
| Score quadrants, attach files, notes, needs-dev | Any admin or member who can open the panel (no further check). Needs-dev in the UI needs `canAct` | L6450–L6473, L6352, L6657 |
| Edit or delete a note | Its author (matched by **name**) or an admin | L6361, L6370, L6696 |

**Visibility of votes and notes:** votes are **not anonymous**. Every pool member is listed by name with ✓ / ✕ / − / ⏳ (L6543–L6548), and the dossier lists approvers' votes by first name (L6493). Notes are **not private**: anyone who can open the panel sees all notes with author and time (L6705–L6707). Sícala's data context includes votes by voter name and every note (L2861, L2864). Only the tally reaches the feed, not individual votes (L6322, L6327, L6331).

**Externals:** `visibleProjects` returns only projects they collaborate on (L1481), `openProject` sets `edit=false` (L1747), so they get no Greenlight button. They have no nav and no Feed in the Slate door (L1511). Sícala executes no actions for them: "Read-only access — changes need an admin/member." (L2901–L2903). Sícala's `gl_designate` resolves people from members **and** collaborators (L2883, L2922), but `glVoterPool` keeps only `state.members` ids (L6297), so an external designated through Sícala could never vote.

**Co-production partners** (`p.coCompanies`): the project is visible to a co-producer company's admins (all) and members (if they are project members) (`inCompany`/`projectCompanies`, L1476–L1477, L1483). The pipeline, committee and approver pool are always the **owner** company's (`p.companyId`, L6518, L6299, L6607). A co-producer's admin is `isAdmin` in the panel and so could close votes, reconsider, reopen and edit the owner's committee. A co-producer's member counts as `canAct`. The prototype defines no co-producer restriction and no co-producer voting. The intake field "Co-Production Partners" (`coprod`) is plain text and not linked to `coCompanies`.

---

## I7. What happens to the Slate project

- The **slate stage `p.stage` is never changed** by greenlight (`glStageDecide`, `glSubmit`, `glReopen` and `glReconsider` touch only `p.greenlight`). Greenlit does not move the project to Pre-production/Production, and passed does not move it to "Archived / dropped" (STAGES L1342–L1352). The text "Moving into production." (L6322) is only text.
- **Slate card:** no greenlight indicator (card L1700–L1713; `glChipHTML` returns `''` and is unused, L6275–L6278).
- **Project page:** only the Greenlight tool button changes label and colour: `● Greenlit` (green), `● Passed` (red), `◔ In committee` (amber), `○ Greenlight` (none) (L2478–L2479, CSS L1143–L1145). The stage badge on the page is the slate stage (L2473–L2474). Status `none` while mid-pipeline (initial–ready) shows `○ Greenlight`.
- **Production check-list:** it has an item `fin_green` labelled "Greenlight" under Financing (L3487). It is **not linked** to the greenlight status (no other reference to `fin_green`).
- **Sent back (needs development):** no change on the project except `devLoops`, the log and a feed post.
- `refreshSlateSafe()` re-renders the slate after most actions (L6485), but nothing on the card changes.

---

## I8. Feed announcements

`glFeed(p,text)` (L6408–L6411) does `state.feed.unshift({id:'f'+Date.now(), author: companyName(p.companyId)||currentUser().name, role:'Greenlight', branch:'slate', ts, text, likes:0, comments:[]})`.
The author is the **owner company's name**. The branch is `slate`, shown with the tag "Executive Producer" (BRANCH L5146).

Exact texts (« » and the dashes are literal characters):
| Event | Text | Line |
|---|---|---|
| Stage cleared (initial, gutcheck, quadrant) | `✓ «<title>» clears <stage label> (<yes>–<no>).` | L6327 |
| Greenlit | `🟢 GREENLIT — «<title>» (<yes>–<no>[ · <abs> abst.]). Moving into production.` | L6322 |
| Passed by vote | `🔴 Passed at <stage label> — «<title>» (<yes>–<no>).` | L6331 |
| Submitted to committee (from ready) | `▶ Submitted to the greenlight committee — «<title>» (<company or 'Prodmee'>).` | L6344 |
| Needs development | `↻ «<title>» needs development before greenlight[ — "<note>"]. Departments keep working.` | L6439 |
| Drop (unused `glDrop`) | `🔴 Passed at <label> — «<title>».[ "<note>"]` | L6418 |

Not posted: advancing from submission (`glAdvance` logs only, L6426–L6431), Reopen, Reconsider, notes, quadrant scores, check-list or intake edits.
Note: when the quadrant vote passes, the "clears Four-Quadrant Analysis" post is followed by no "submitted" post. The project then sits at `ready`; the "submitted" post comes later from `glSubmit`.

**Where it appears:** the shared Prodmee Feed (`feedViewHTML`, L5344). This is the Slate door's "Feed" nav (L1514–L1515, L1645–L1647) and also the **writer door's** Feed (L4768–L4770). The header comment says "Same state.feed for the producer (Slate) and the writer (Content). Every Prodmee user has this feed." (L5139–L5141). `feedViewHTML` shows all posts sorted by time with **no company or visibility filter** (L5348). So greenlight results, including a project title and a vote tally, are visible to every user of every company and to writers. Externals in the Slate door have no Feed nav (L1511).

---

## I9. Sícala and greenlight

Spec in the system prompt (L2771–L2781): "GREENLIGHT PROCESS ACTIONS (the pipeline: submission → initial → gutcheck → quadrant → ready → committee). Same permissions as the UI apply automatically — votes only count for designated approvers / committee members". Execution is in `executeActionsCore` (L2904–L2957). This applies to every `gl_*` action:
- Writers only: user type must be admin or member (L2901–L2903).
- The project resolves only among `visibleProjects()` (by id, exact title, or title substring, L2882, L2905–L2906).
- `glMigrate` runs first (L2907).
- There is no confirmation step: actions run directly. Unknown → "⚠ Unknown greenlight action" (L2956).

| Action | Payload | What it does | Lines |
|---|---|---|---|
| `gl_open` | project | Opens the pipeline panel | L2772, L2908 |
| `gl_set_intake` | project, field (21 BA + 7 finance keys, or `logline/cast/tentative/flags/terms`), value | Sets an intake field. **No caps (requirements) support** | L2773, L2909–L2913 |
| `gl_set_checklist` | project, item (1–22 or a name substring), received yes/no/na, result pass/flag/na | Sets a check-list item (it briefly opens and removes the modal) | L2774, L2914–L2920 |
| `gl_designate` | project, stage initial/gutcheck, person | **Adds** the person as an approver if not yet one; it cannot remove. No stage, company or canAct check, and it resolves members and collaborators | L2775, L2921–L2925 |
| `gl_vote` | project, stage, vote yes/no/abstain | Casts **as the current user**. Checks the active stage and pool. Any value other than no/abstain becomes yes. Bypasses the quadrant scoring lock | L2776, L2926–L2931 |
| `gl_quad` | project, quadrant creative/finance/production/biz, score strong/ok/weak, note | Sets the score and/or note. No validation of the values. **No file attach** | L2777, L2932–L2935 |
| `gl_advance_submission` | project | Needs intake complete, approvers for both stages, and stage `submission` | L2778, L2936–L2942 |
| `gl_send_committee` | project | Needs the check-list complete and stage `ready` | L2779, L2943–L2948 |
| `gl_needs_dev` | project, note | `glNeedsDev` with the note. **No stage check** | L2780, L2949–L2951 |
| `gl_note` | project, text | Pushes a note as the current user | L2781, L2952–L2955 |

Not available to Sícala: close vote, reconsider, reopen, committee membership, removing approvers, attaching quadrant files, intake caps.
Sícala read context `greenlight[]` per visible project (L2853–L2865): `{project, stage, status, droppedAt, devLoops, intake:'d/6', checklist:'a/22 (n flagged)', approvers:{initial:[names], gutcheck:[names]}, votes:{stage:{name:vote}}, quadrant:{key:{score,note,files:[names]}}, committee:[names], notes:['who: text']}`. Its `my_permission` field is L2868.
There is no proactive Sícala suggestion, summary or analysis feature for greenlight (no other greenlight reference in the prompt, L2750–L2838). "Ask Sícala" on the project page (L2486) is generic document attach.

---

## Data shapes

**`p.greenlight`** (created by `glEnsure` L6254, completed by `glMigrate` L6391–L6403, `glIntEnsure` L6077, `glClEnsure` L6172):
```
{
  status: 'none'|'committee'|'greenlit'|'passed',
  stage: 'submission'|'initial'|'gutcheck'|'quadrant'|'ready'|'committee',
  votes: {},                       // legacy; copied into stageVotes.committee by glMigrate (L6400)
  stageVotes: { <stage>: { <memberId>: 'yes'|'no'|'abstain' } },
  approvers: { initial: [memberId], gutcheck: [memberId] },
  quadrant: { creative|finance|production|biz: { score:'strong'|'ok'|'weak', note:string, files:[{name,by,ts}] } },
  log: [ { stage, verdict, by:<user name>, note, ts } ],
  notes: [ { who:<user name>, text, ts, edited?:ts } ],
  intake: { f:{<key>:string}, caps:{<index>:bool}, cast, tentative, logline, flags, terms, ts },
  checklist: { items:{<index 0..21>:{received?:'yes'|'no'|'na', result?:'pass'|'flag'|'na'}}, manager:string, startedTs },
  devLoops?: number,
  droppedAt?: <stage id>,
  submittedTs?: ms, decidedTs?: ms|null
}
```
Committee membership is stored on the person, not the record: `member.glc: [companyId]` (L6258, L6264, L6271).

**Vote record:** a bare string per voter id, inside `stageVotes[stage]` (L6308). It has no timestamp and no comment.

**Log `verdict` values:** `'intake-complete'` (L6614), `'docs-complete'` (L6655), `'approve'` (default, L6426), `'approved y–n'` / `'rejected y–n'` (L6318), `'needs-dev'` (L6438), `'reconsidered'` (L6447), `'drop'` (unused, L6417). "Decided:" in a vote block looks for the latest log entry of that stage that contains `–` (L6542, L6577).

**Four quadrants** (`GL_QUADS`, L6389): `creative` "Creative" ("Do we like the project?"), `finance` "Finance / ROI" ("Commercial viability"), `production` "Production" ("Budget vs. script — can it be made?"), `biz` "Business Affairs / Legal" ("Chain of title, ownership, copyright"). Each has a **score** on a 3-step scale, Strong / OK / Weak (L6635–L6637), plus a free note and file attachments. Files store only `{name, by, ts}`; opening one shows "Download links go live with the backend — file logged for the committee." (L6482). The scores are not aggregated into the outcome; they only gate the vote (all four must be set, L6458). The dossier shows `Creative: Strong · Finance: OK · …` (L6497–L6498).

**Other scales:** check-list received (yes/no/na) and result (pass/flag/na); votes (yes/no/abstain). No numeric ratings.

**Process Dossier** (shown at the committee stage, L6487–L6508): rows Intake Form (Complete or d/6), Initial Review (approvers with ✓/✕/—), Gut-check (same), Four-Quadrant (scores and file count), Check-list (a/22 and flags), Dev loops (if any).

**Timestamps:** `intake.ts` (Intake Date), `checklist.startedTs` (Date), `submittedTs`, `decidedTs` (shown as time ago in the final box, L6722), `log[].ts`, `notes[].ts` and `.edited`, `files[].ts`. **No deadlines, due dates, vote windows or reminders** exist.

**Notifications:** none beyond toasts and feed posts. Toasts: "Voting is open on the active stage only" (L6304); "Only the designated approver(s) decide this step" / "Only greenlight committee members vote" (L6307); "You can only delete your own notes" (L6361); "You can only edit your own notes" (L6370); the file-download notice (L6482). Nothing notifies approvers or committee members that a vote is waiting (the prototype's `notifyChooser`, L3773–L3796, is used for production documents only).

**Persistence:** every change goes through `Store.save(state)`, mostly without `await` (for example L6090, L6310). `Store` writes the whole state blob (L1402–L1405).

---

## Undefined or inconsistent in the prototype (summary)
1. Step order: the check-list is "STEP 1" with "Next → Intake Form", the intake is "STEP 2", but in the pipeline intake is stage 1 and the check-list is stage 5 (L6124, L6226, L6245 vs L6381–L6388). Check-list item 1 is "Intake Form … approved by Film Committee", and "Film Committee" is not defined anywhere.
2. Quadrant stage "Heads of Department + Exec Committee" votes with the greenlight committee pool; no separate exec committee is defined (L6385, L6299).
3. No quorum. An admin can close on one vote. A tie or an all-abstain result is passed.
4. At an approver stage one yes passes even against several no votes, yet the decision waits for every approver unless an admin closes the vote.
5. Reopen keeps old votes and writes no log or feed entry. Reconsider at committee leaves `status:'none'` with `stage:'committee'`.
6. `glDrop` and `#glGateNote` are dead code. No UI note is attached to advance or needs-dev.
7. Needs-dev has no limit, no stage change and no stage check (via Sícala).
8. Removing a committee member does not remove their vote.
9. The co-producer company's admins have full admin powers over the owner's pipeline. Company admin and platform admin are not told apart.
10. The feed is global and unfiltered, so greenlight outcomes reach all companies and writers.
11. The greenlight result does not touch the slate stage, the card or the production check-list item "Greenlight" (`fin_green`).
12. Note ownership is by display name, not id (L6361).
13. Intake dates (Prep, Principal) and money fields are free text.
