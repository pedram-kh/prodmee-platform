# Resumption template

Paste this whole file as the first message of a new Claude thread or Claude Code session.

## Part 1 — Stable preamble

- **Product:** Prodmee — one platform, three doors (Slate for producers, Content for writers, Crew for
  crew), multi-company SaaS. Target: the vJul23 prototype.
- **Old platform:** `content.prodmee` (`prodmee-slate-api`, `prodmee-slate-web`), live, not touched until
  the import in phase 8.
- **Roles:** Pedram decides; Claude (Project) is CTO and reviewer; Claude Code builds; the operator deploys.
- **Read first:** `CLAUDE.md`, `docs/PROCESS.md`, `docs/STANDARDS.md`, `docs/ACTIVE-PHASE.md`.
- **Rules that matter most:** read before you write; plans explain themselves; files beat chat; schema-only
  migrations; tenancy fails closed; pushed is not deployed.

## Part 2 — Current state

_Updated at every close by the docs commit. Keep this close and the previous one only; move older ones
to `resumption-history.md`._

### Close — 2026-11-14 (P1-06)
- Active phase: 1 — Foundation (chunks P1-01 to P1-07 in `PHASES.md`)
- HEAD: `P1-06: CI run recorded` on `chunk/p1-06-sicala`; `main` fast-forwards to it after a
  green run at that exact commit (TD-008). The walk passed, and Claude cleared every commit.
  First chunk-branch CI: green at `5a6a4c9`, https://github.com/pedram-kh/prodmee-platform/actions/runs/43623155266.
- Done:
  - P1-06 S1–S7: Sícala core. Our provider layer over `anthropic-ai/sdk` with a scripted fake;
    conversations with history, rename, delete and titles (C7); four tools (C6); proposals bound
    to stored arguments and re-checked at confirm (C1); no owner invitations (C2); SSE streaming
    (tenancy setter S5); prices, cost, usage, $50/$5 caps, the 80% warning, rate limits, the
    `sicala.enabled` flag, the company key; no content in logs or activity (C3).
  - Gate board in `P1-06-gate-board.txt`; break-reverts in `P1-06-break-reverts.md`; e2e 16/16
    (×3, dev, screenshots); screenshots 24–28.
  - Review fixes:
    - F1: `TestDatabases`. The testing environment boots only against `prodmee_test`,
      `prodmee_smoke` and `prodmee_e2e`. The four destructive commands refuse every other
      database, everywhere (STANDARDS §2.10, CLAUDE.md §8).
    - F1(d): the dev database matches the branch (`P1-06-dev-database.txt`).
    - F2: the shared stream contract `contracts/sicala-stream-events.json`, checked by the API
      and the web (TD-043).
- Open threads:
  - Walk passed (`P1-06-walk.md`). It found two defects no gate could see: strict tool schemas,
    and `[]` for an empty tool input. Both are fixed (`462901e`) and now checked offline
    (`MessagesApiContractTest`) and live (`--group=live-ai`, run by Pedram with his key before a
    Sícala chunk is cleared).
  - Additions from the walk: usage by model; Recent activity paged (awaits clearance).
  - TD-044: the panel is modal on desktop; Pedram's decision, by P1-07 at the latest.
  - Deviations in the review: no refusal fallback (TD-041), tools not `strict`, the panel is
    modal on desktop, SSE shapes not in OpenAPI, export and erasure not built (TD-042).
  - The S1 `migrate --env=testing` that reached the dev database (four empty tables, two nullable
    columns): its schema equals the branch's, so the walk's `migrate` runs only the six
    conversation tables. `migrate:fresh` on the dev database is now refused.
  - Tech debt TD-036 to TD-044; TD-030 widened (P13).
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: after P1-06 lands, P1-07 (not started).
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - **`--env=testing` is not the test environment (F1, the second incident).** Without
    `PRODMEE_ENVIRONMENT_FILE` an artisan command loads `api/.env` and its database. A habit
    failed twice, so the application now refuses: `APP_ENV=testing` boots only against a test
    database, and `migrate:fresh`, `migrate:refresh`, `migrate:reset` and `db:wipe` refuse any
    other database everywhere (`TestDatabases`). Laravel fires `CommandStarting` only outside
    unit tests, so a console guard alone misses `Artisan::call`; test each layer through its
    wiring. Test such guards against a database that does not exist, so a missing guard cannot
    drop anything.
  - **A scripted model proves nothing about the real API.** Two walk defects passed every gate
    because the fake accepts any request. Check the exact bytes against the API's written rules
    offline, and run a real round trip of every request shape (tools with and without arguments,
    confirm, reject, a second message) before clearance.
  - **Check a deviation against the code before writing it.** The review said tools were not
    `strict`; the code said they were.
  - **Log the API's own reason for a rejection.** "bad_request" alone sent the diagnosis to the
    database; Anthropic's error message names the field.
  - **A contract outside the OpenAPI spec needs both sides pinned to one file.** The SSE events
    had types on the web and tests on the API, but nothing tied them together; a shared fixture
    does (F2).
  - **A streamed body runs after the middleware has finished.** Anything the middleware set
    (the current company) is gone; re-enter it inside the stream, through a listed setter.
  - **`report($e)` writes a query exception's bindings.** Log the class and code, never the
    exception, wherever content may be in the query.
  - **A fake that runs in a new process per request** must not number its ids from zero.
  - **A mutation that survives may hit a second guard.** Mutate the claim itself (what runs at
    confirm), not the first layer that happens to protect it.

### Previous close — 2026-11-13 (P1-05)
- Active phase: 1 — Foundation (chunks P1-01 to P1-07 in `PHASES.md`)
- HEAD: `P1-05: walk and clearance` on `chunk/p1-05-notifications-activity`, cleared for push;
  `main` fast-forwards to the chunk tip after a green CI run at that exact commit (TD-008).
- Done:
  - P1-05 S1–S7: append-only activity (three tables, triggers, one recorder in the action's
    transaction); every D3 event; Pennant and `mail.outbound` with the forge-proof, fail-safe gate
    (C1, C2); notifications with preferences, mail and the bell; activity and sign-in pages;
    Horizon with three supervisors; the `scheduler` image role and nightly prunes (C5); e2e;
    TD-011, TD-020 and TD-026 closed.
  - Gate board in `P1-05-gate-board.txt`; break-reverts BR1–BR21, C1, C2a, C2b, C5a, C5b.
- Open threads:
  - Code review passed; review additions A1 (e2e evidence kept, TD-035) and A2 (prototype
    coverage first, `PROCESS.md` §4) committed.
  - Walk passed 2026-11-13 (`P1-05-walk.md`). W6 failed at `3a377ba`, was fixed in `e5d85ea`
    (`code_not_valid`), and the re-walk passed. The CI workflow change and the push were cleared
    by Claude.
  - First CI run with Horizon as the e2e worker, the scheduler smoke checks and `pcntl`/`posix`:
    green at `ff80d1e`, https://github.com/pedram-kh/prodmee-platform/actions/runs/43475678665.
  - Tech debt TD-032 to TD-034 (sign-in "where", activity retention, Horizon dashboard); TD-019
    now also covers the trigger bypass (C4).
  - TD-035: one unexplained e2e failure, not reproduced. Its next occurrence is a STOP; the
    evidence is now in `web/test-results/runs/<time>/`.
  - **New standing rule (Pedram, 2026-11-13):** every kickoff and plan opens with the prototype
    coverage table (`PROCESS.md` §4).
  - Earlier open questions: data model Q1–Q6, migration M1–M6, error tracking, domain.
- Next: P1-06 (not started).
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - **A planned break-revert can be blind.** "Record after commit" passes "a failed change
    records nothing", because a rollback also drops after-commit callbacks. Test the other side:
    the change commits, and the record fails.
  - **A survivor is a missing test.** Three mutations survived the first run. Each needed a case
    the flows never produce: an account with no code, the actor as the recipient, an answer after
    the page was hidden.
  - **Two locks can hide each other.** `withoutOverlapping` shares its lock across servers, so the
    containers did not notice `onOneServer` missing. Pin each guard with its own test.
  - **A page that checks the role at mount** decides before the companies arrive on a direct
    load. Watch the role (`immediate`), and let e2e load pages directly.
  - **Invited accounts start in the company's language.** Spanish screenshots need the invitee to
    switch.
  - **`check-contract.sh` compares against the index.** Stage the regenerated spec and client
    before running it on uncommitted work.
  - **What the user calls a failure is not what the code calls one.** A refused sign-in had
    seven internal reasons, and only three were recorded. The walk's "wrong code" was a used one
    (`no_code`), which no test entered. Test the paths a person takes: a code used twice, a sign-in
    that fails after consuming its code. Check a suspected cause against the server log before
    fixing it; the walk's suspected rollback did not exist.
  - **Don't tell the user a retry will work without reading the code.** "A failed sign-in rolls
    back" was a guess, it was wrong, and it led straight to the W6 failure.
  - **Keep the full e2e output.** Filtering a run to its summary loses the evidence of a failure.
    Write the whole log to a file and filter that file.

