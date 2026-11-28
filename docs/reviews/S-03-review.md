# S-03 — Staging, reduced (R7): TD-045, TD-046, the no-expiry enrolment, measurements, the admin

Status: Built · Branch `chunk/staging-03` from `main` = `01630b4` · Pedram's prompt "STAGING — S-03
(reduced …)" with rulings R7 and R8 is the cleared plan · Not pushed.

PROD-DATA RISK: NONE. Two small fixes with tests, an operator-command option, two measurements on
staging (seed data only), one platform admin on staging.

## What we are building and why

The rest of the Staging phase, cut down by R7 to what testing on staging needs: a suspended company
stops for real (TD-045, TD-046); Pedram's platform admin on staging without a deadline to set it up
(R8); two numbers measured on staging (TD-016, TD-037); and the one walk.

### Prototype coverage

| Feature | Coverage | As built |
|---|---|---|
| A suspended company's Sícala and jobs stop | Not in the prototype | TD-045, TD-046 |
| Enrolment without expiry | Not in the prototype | An operator option, staging only (R8) |

## R7 (Pedram): left out, waiting for "before production"

Narrowing `prodmee-staging-deployer` (TD-084), the database restore rehearsal (TD-085; **the Staging
phase's exit "a restore done once and logged" is deferred**, PHASES.md), proving the alarms and
confirming their email (TD-086). The hard rules stay as they are.

## What shipped

- **TD-045:** `TurnRunner::loop` checks the company is active before each provider call; a company
  suspended mid-turn gets `company_suspended` (a new panel message, EN and ES) and no further call.
- **TD-046:** `WithCompany` (setter S2) skips a job whose company is suspended, logs `job.skipped`; the
  job counts as handled.
- **R8b:** `user:create --platform-admin --no-expiry` and `user:second-factor --open --no-expiry`:
  enrolment open with no expiry (stored as `9999-12-31 23:59:59`, `SecondFactors::NO_EXPIRY`),
  refused in production by both commands and by `SecondFactors::openEnrolment`; without the option the
  24-hour window is unchanged; setup closes it for good (as before). Every opening is now recorded:
  `second_factor.enrolment_opened` with `expiry: none|hours` in account and platform activity (the
  console shows it). 05-SECURITY v2.3 and TD-079 carry the risk line.

- **`staging:measure`** (for TD-016 and TD-037; staging only): run as one-off tasks after the deploy; a
  token minted and used inside the task, never printed, deleted after; numbers only.

## Tests and break-reverts

`SuspendedStreamTest` (2), `SuspendedCompanyJobsTest` (2), `NoExpiryEnrolmentTest` (6),
`StagingMeasureTest` (6). Break-reverts: six, all caught (`S-03-break-reverts.md`).

## Deviations and honest limits

1. "No expiry" is a far-future instant (9999), not a NULL: the column's NULL already means "closed".
2. Opening enrolment is now recorded every time (it was not before): R8b asked that the open-ended one
   be recorded "like any other"; the 24-hour ones are recorded too, so the log is complete.
3. A skipped job is not retried when the company is restored (as TD-046's resolution said); what it
   would have done (a mail, a file's processing) is lost for that suspension.

## On staging (after the deploy)

- Deploy https://github.com/pedram-kh/prodmee-platform/actions/runs/46172714756 at `aa05071`: the key
  check passed, the 11 smoke checks passed.
- **TD-016** closed, measured: 100 authenticated calls in 8.4 s → 10 token writes (0.10 a call; at most
  about one a second per token). No throttle.
- **TD-037** measured: the api task serves 4 streams at once (the 5th and 6th waited, then finished);
  **a reply longer than 30 s is cut** by PHP's `max_execution_time` (the API's log); the fix is
  proposed in the report. Cost 0.0264 USD.
- **R8c:** one platform admin created (dry run, then the real run with `--no-expiry`); enrolment open
  with no expiry; not signed in, no second factor enrolled. Its email is in the report only.

## Final gate board and close

Full board **19 of 19** at `089226d` with a clean tree (`S-03-final-gate-board.txt`): API 1357 passed,
web 419, e2e on the build 61 (11 skipped) and on the dev server 61; swapped order on the build 61
passed (`S-03-final-gate-board-swapped-e2e.txt`). Pushed; CI and "CI green and close" follow; then the
deploy, the measurements and the admin.

CI green at `1f7c7db`, all six jobs: https://github.com/pedram-kh/prodmee-platform/actions/runs/46168074648 (e2e 22m59s, image 6m35s, api 5m01s, web 4m32s, contract
1m25s, terraform 37s). `main` is fast-forwarded to "S-03: CI green and close" after CI is green at it.

_Provenance: drafted by Claude Code_
