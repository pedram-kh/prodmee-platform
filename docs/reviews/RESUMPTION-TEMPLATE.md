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

### Close — 2026-11-14 (P1-07)
- Active phase: 1 — Foundation (chunks P1-01 to P1-07 in `PHASES.md`). **P1-07 closes phase 1**
  once it lands: then `ACTIVE-PHASE.md` moves to phase 2 at the phase boundary (re-read and re-date
  CLAUDE.md).
- HEAD: `P1-07: walk fixes` on `chunk/p1-07-admin` (after `P1-07: docs`, `382c335`), not pushed;
  awaiting Claude's review, Pedram's re-walk of F1–F7 and the remaining steps, and his live-ai run
  (C4). `main` is at `52d851e` (P1-06).
- Done:
  - P1-07 S1–S7: the platform admin's second factor (own RFC 6238; pass on the token, 12 h,
    step-up 15 min; enrolment by an operator; lockout and replay in SQL; recovery codes); the
    console (companies, users, usage, flags, activity; X7a–X7e, S6; about, not into); devices and
    sign-in "where"; leaving a company; "Powered by Prodmee"; the Sícala panel beside the page.
  - Phase 1 exit table and closing audit in the review (C3). TD-015, 021, 022, 032, 038, 044
    closed; TD-045–050 opened; TD-006 reviewed.
  - Break-reverts: 21, all failing as expected. e2e: 19 passed, 1 skipped (×3, dev).
  - Walk fixes F1–F8 (`P1-07-walk.md`): F2's cause was a race in the web Sícala store (a late
    personal status answer showed the orb in a company where Sícala was off); `PmSwitch`;
    `PmTable` `empty`; `lastOwner` per membership (X7b, tenancy.md v1.7); TD-051 opened.
    Break-reverts WF1–WF7s, all failing as expected.
- Open threads:
  - Pedram's re-walk of F1–F7 (`P1-07-walk.md`), then the remaining steps of W1–W13
    (`P1-07-review.md`): `user:create --platform-admin` opens enrolment.
  - Pedram runs `--group=live-ai` once before clearance (C4).
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: after P1-07 lands, the phase 1 close and phase 2 (Slate).
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - **An answer for a scope no longer chosen.** A store that loads per scope (personal or company)
    must drop an answer whose scope changed while it was in flight; whichever arrives last wins
    otherwise (walk F2).
  - **`$middleware->alias()` replaces the list.** Two calls lose the first; name every alias in
    one.
  - **One clock.** SQL that compares with Postgres's `now()` and PHP code that uses `now()` drift
    apart under a test's time travel. Bind the application's clock into the statement.
  - **A limit can be full before you add to it.** The e2e suite already used the code limit; read
    the 429 in the kept output before retrying anything.
  - **A rule a caller can never reach is still worth keeping, but test it where it can be reached**
    (the last platform admin: at the service, not through the console).
  - **Opacity on small text fails contrast.** Use a colour token, not opacity.

### Previous close — 2026-11-14 (P1-06)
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

