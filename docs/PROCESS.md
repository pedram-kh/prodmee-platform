# Process — how we work

Status: v1.7 · 2026-11-27 (§1 Claude Code is the operator for staging only, R2; AWS changes only on a saved plan Pedram approved, R3) · v1.6 · 2026-11-27 (§3 the swapped language order runs the end-to-end suite on the production build only, P3 C5) · v1.5 · 2026-11-26 (§3 the gate board: all gates once, the swapped language order end-to-end only) · v1.4 · 2026-11-24 (§3 short walks, one walk per run: Pedram's rule) · v1.3 · 2026-11-18 (§3 before a walk: Claude Code brings up the local environment, Pedram's rule) · v1.2 2026-11-16 (§3 Sícala evidence: the walk, Pedram's ruling) · v1.1 2026-11-13 (§4 prototype coverage, Pedram's rule) · Owner: Claude (CTO) · Decision-maker: Pedram

This is the one manual for how work moves on the Prodmee platform. The numbered rules live in
`STANDARDS.md`. Adapted from the Catalyst operating system, with its "do better" lessons applied.

---

## 1. Roles

| Party | Role | Owns | Never does |
|---|---|---|---|
| **Pedram** | Founder, sole decision-maker, relay | Product decisions, rulings on Q-lists and P-lists, browser walks, the "go" to push and to deploy | Lets a change ship without Claude's clearance |
| **Claude** (this Project) | CTO, architect, independent reviewer | Foundation docs, inventory questions, kickoffs with locked decisions, plan audits, spot-checks against the code, push clearance, one consolidated prompt per hop | Writes anything in the repository (code or docs); writes to the Project unless Pedram asks; accepts a chat summary as evidence |
| **Claude Code** | Builder, full repository access; **operator for staging only** (R2) | Inventories with `path:line`, plans, code, tests, draft review files, log entries, runbook drafts; on staging: Terraform plans and applies, deploys, migrations, read-backs, the deploy log | Writes code before the plan is cleared; approves its own work; changes AWS without Pedram's "go" on a saved plan; touches production or old production |
| **Operator** | Runs deployments | Snapshots, deploys, migrations, read-backs, the deploy log | Deploys anything not cleared and logged |

**Staging (R2, R3; Pedram, 2026-11-27):** the operator is Claude Code, in the AWS account
`049681810267` with the `prodmee-staging` profile only, by `docs/runbooks/staging.md`. Nothing is
created, changed or destroyed in AWS without Pedram's "go" on a saved plan, shown to him in plain
language with the monthly cost; a destroy or a replace needs its own "go". Pedram enters every secret
value himself. **Production** is decided later: nothing in the Staging phase creates, prepares or
touches it.

**Independence.** Claude and Claude Code are the same model in separate sessions. They share no
reasoning, only files. Claude is **read-only**: it reads the docs and code straight from the
repository, read-only (GitHub, or Pedram's local clone), at review time, checks claims against them,
and never from Claude Code's summary. Every
change Claude asks for is made and committed by Claude Code.

**Claude's standing obligations.** Raise disagreements as explicit decisions, never concede scope
silently. Reframe requests that hide security, data or scope implications. Verify load-bearing claims
against code and tests. Answer "your call" with a decision and its reasoning, which Pedram can overrule.

## 2. Units of work

- Build chunks: `P<phase>-<nn>` (for example `P1-04`), listed in the phase spec.
- Changes after a phase closes: `CH-<nnn>`, one number per change, never suffixes. Related changes are
  grouped under a named arc in the log, not by numbering.

## 3. Two modes

### Mode A — full loop

Required when a change touches any of: schema or migration, an API field or resource shape, a
validation rule, a policy or permission, tenancy scoping, a route, a Sícala tool, a new translation
key, a state machine, a scheduled or queued job, outbound email, file access, or anything
security-relevant.

| # | Step | Who | File | Gate to the next step |
|---|---|---|---|---|
| 1 | Read-only inventory | Claude writes the questions; Claude Code answers with `path:line` | `docs/reviews/<chunk>-inventory.md` | Pedram rules on Q1…Qn; rulings appended to the file |
| 2 | Kickoff with locked decisions D1…Dn | Claude | The prompt; decisions are copied into the plan | Each decision states its intent; opens with the PROD-DATA RISK line |
| 3 | Plan, then pause | Claude Code | `docs/reviews/<chunk>-plan.md` | No code until Claude clears it and Pedram rules on P1…Pn |
| 4 | Build, sub-step by sub-step | Claude Code | Commits, each sub-step green | Any undeclared data risk found mid-build stops the build |
| 5 | Walk | Pedram | `docs/reviews/<chunk>-walk.md` (W1…Wn) | Pedram's walk passes, desktop and phone width |
| 6 | Review package | Claude Code writes; Claude reads and spot-checks; Claude Code applies any fixes | `<chunk>-review.md`, `<chunk>-break-reverts.md` | Claude reads them in full, not the chat summary |
| 7 | Two commits: feature, then docs | Claude Code | Log entry Landed, tech-debt rows, resumption Part 2, deploy-log PENDING | Push held until Claude clears and Pedram says go |
| 8 | Push and CI | Pedram | CI run URL in the review | CI green at the pushed commit; red reopens the chunk |
| 9 | Deploy | Operator | `deploy-log.md` DEPLOYED, runbook filled | Read-backs recorded, or written "not read" |

**Sícala evidence (Pedram's ruling, 2026-11-16).** Automated Sícala tests keep the recorded replies
(the fake client). The real-API evidence for a chunk is Pedram's walk: every walk list has a Sícala
step for each tool the chunk changes, run on his dev server against the real service. The live-ai
group (`--group=live-ai`) is run by Pedram only when Sícala's core changes (streaming, proposals,
usage recording), and the kickoff says so; a review never calls it "passed" before he reports it.

**Before a walk (Pedram's standing rule, 2026-11-18).** Before each walk Claude Code brings up
Pedram's local environment: it starts the services (`docker compose up -d --wait`), runs
`php artisan migrate` on the dev database (structure only; it reports the migrations run and that
no row was written), and starts the API (8010), Horizon and the web (5180) on the walk's code,
checks that each answers, and reports the URLs and the command to restart each one. It never
creates, changes or deletes data in the dev database or its storage bucket: Pedram sets up the
people and projects himself. Until the walk ends the checkout stays as it is: no branch switch, no
file change, no test run on 8010 or 5180 or against the dev database.

**Short walks; one walk per run (Pedram's rule, 2026-11-24).** A walk list holds only the steps
that need a person's eyes: layout, wording, real Sícala answers, and the main flow once. A step an
automated test proves is left out, and the walk doc names that test instead. There is one walk per
run, at the end of the run, also when the run has parts.

**The gate board's two language orders (2026-11-26, CH-002/003 prompt).** The gate board
(`scripts/gate-board.sh`, every command of `STANDARDS.md` §4.3) runs once, in the normal language
order (desktop English, phone Spanish), at one commit with a clean tree. The swapped order
(`PRODMEE_E2E_SWAP_LOCALES=1`) runs the end-to-end suite only, at the same commit: the other gates
do not depend on the language order. Since P3 (2026-11-27, C5) it runs on the production build only
(`npm run e2e`), not also on the dev server: the normal order already runs both. Both outputs are
saved with the review.

### Mode B — direct iteration

For UI and copy polish only. Pedram iterates with Claude Code directly and commits per theme. Before
each item Claude Code checks the Mode A triggers; if one is hit, it stops and says so, and Pedram
chooses the full loop or an explicit exception. Close-out: commit list, one log entry per theme,
translation and API-shape diffs, the stop-gate log, gates green at HEAD.

## 4. Every plan explains itself

Every `<chunk>-plan.md` opens with a section written for Pedram in plain language, before any
technical detail:

```
## What we are building and why

### Prototype coverage
| Feature or screen | Coverage | Detail |
|---|---|---|
| <one row per feature or screen of the chunk> | In the prototype | <the lines in the vJul23 file> |
| … | Partly | <what matches, what differs, what is added; with lines> |
| … | Not in the prototype | <what it is, and why it is needed> |

- What it does: <what the user will be able to do after this chunk>
- How it works: <the technical approach, in plain words>
- Why this way: <the reasons, including the main alternative considered and why it was rejected>
- What it does not do yet: <deliberate limits, and which later chunk covers them>
- Risk: <PROD-DATA RISK line, and anything else that could go wrong>
```

**Prototype coverage comes first** (Pedram's standing rule, 2026-11-13). Every kickoff and every
plan opens "What we are building and why" with the table above. It lists each feature or screen of
the chunk as one of:
- **In the prototype:** with its lines in `docs/reference/prodmee-slate-content-crew-ep_vJul23l.html`;
- **Partly:** what matches, what differs and what is added, with the lines;
- **Not in the prototype:** what it is and why it is needed.

Back-end work with no screen (a queue, a table, a flag) is a row too, normally "Not in the
prototype". The review repeats the table as built.

Claude does not clear a plan whose explanation is missing, vague, or does not match the technical
sections below it.

## 5. Questions before code

Ambiguity is answered as structured questions with options:
`Q3: A) … B) … C) … D) use your judgment`. Claude answers each with a recommendation and reasoning;
Pedram forwards or overrules. Plans also list "open items I am tracking but not asking about", so
nothing is decided silently.

## 6. Data safety

Live data is the platform's most important asset; this overrides speed, scope and convenience.
The mechanisms are in `STANDARDS.md` §2. In short: the PROD-DATA RISK line on every kickoff, plan and
review; migrations change structure only; data changes are separate commands with a dry run; new
columns are additive; no casual deletion; a verified same-day snapshot before any deploy with
migrations; outbound features ship with flags off; tooling never edits secrets.

Until phase 8 there is no live user data: staging holds seed data only. The rules still apply from
phase 0, so they are habits by the time real data arrives.

## 7. Deployment

- A push never deploys. Staging and production deploys are deliberate, run by the operator, and
  recorded in `docs/runbooks/deploy-log.md` (one entry per deploy, newest first, PENDING then DEPLOYED).
- A change that creates a deploy obligation opens a PENDING entry in its docs commit.
- Batches with migrations, new infrastructure or one-off commands get a runbook
  `docs/runbooks/deploy-<from>-<to>.md` with steps, exact commands, expected results and blank
  `Result:` lines.
- Any field nobody checked is written `not read`, never "passed".

## 8. One home per fact

| Question | The one file that answers it | Never answer it from |
|---|---|---|
| What changed and why? | `docs/reviews/change-log.md` | Commit messages, chat |
| What is pushed? | `origin/main` (`git rev-list --left-right --count origin/main...HEAD` → `0 0`) | The resumption template |
| What is deployed where? | `docs/runbooks/deploy-log.md` | Push history |
| What is unfinished on purpose? | `docs/tech-debt.md` | Memory, review prose |
| What is switched on? | `docs/feature-flags.md` plus a read-back | The admin page alone |
| Test counts, pass/fail | The review file | A chat summary |
| Where are we right now? | `docs/reviews/RESUMPTION-TEMPLATE.md` Part 2 | Old threads |

## 9. Session rituals

1. **Open.** Paste `RESUMPTION-TEMPLATE.md` as the first message of a new thread (Claude) or session
   (Claude Code). Claude Code reads `CLAUDE.md`, this file, `STANDARDS.md`, `ACTIVE-PHASE.md` and the
   active phase section, then states the HEAD commit before starting.
2. **Close.** In the closing docs commit, Claude Code refreshes Part 2 of the resumption template:
   new log entries, HEAD, open threads, owed deploy steps, traps learned. Part 2 keeps the current close
   and the previous one; older closes move to `resumption-history.md`, which is not uploaded.
3. **Switch threads** at a phase end, after a heavy review, when replies slow, or when the work changes kind.
4. **Project snapshot.** The repository is the only working copy of the docs. Claude reads it directly
   from the repository, read-only (GitHub, or Pedram's local clone), during reviews, so nothing is
   synced after each chunk. The Project keeps a snapshot for
   chats without repository access. At each phase boundary Claude tells Pedram the snapshot is due and,
when Pedram says go, refreshes it (`KB-INDEX.md`). This is Claude's only write, and only to the Project. If the
   Project and the repository disagree, the repository wins.
5. **Re-read the foundation** (`CLAUDE.md`, architecture, conventions) at every phase boundary and
   update their dates.

## 10. Templates

**Risk line** (top of every kickoff, plan and review):
```
PROD-DATA RISK: NONE — read-only / UI / additive, no existing row written.
⚠️ PROD-DATA RISK: LOW|MEDIUM|HIGH — <plain words: "rewrites column Z on rows where Y, about N rows">
```

**Change-log entry** (`docs/reviews/change-log.md`):
```
### <chunk or CH-nnn> — <title> — Proposed | Landed
- Why: <the problem>
- What: <behaviour after the change>
- Touched: <modules> · Migration: none | <name> · Flag: none | <name, default>
- PROD-DATA RISK: <line>
- Deploy obligation: <steps owed, or none>
- Commits: <feature SHA>, <docs SHA> · CI: <run URL>
- Review: docs/reviews/<chunk>-review.md
```

**Review file:**
```
# <chunk> <title> — review
Status: Open | Approved with conditions | Closed — approved · Tip: <SHA> · CI: <run URL>
## What shipped
## Decisions (D1…) and how each was met
## Gate board
## Break-reverts (or link)
## Production posture
## Deviations and honest limits
## Deferred (with triggers)
## Spot-checks performed
_Provenance: drafted by Claude Code, merged by Claude_
```

**Tech-debt entry:** Where · What we accepted (date, chunk, decision) · Risk · Mitigation today ·
Triggered by · Resolution · Owner · Status.

**Deploy-log entry:** see the template at the top of `docs/runbooks/deploy-log.md`.
