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

### Close — 2026-11-13 (P1-05)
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

### Previous close — 2026-11-13 (P1-04)
- Active phase: 1 — Foundation (chunks P1-01 to P1-07 in `PHASES.md`)
- HEAD: `P1-04: walk and clearance` on `chunk/p1-04-profiles-files`, cleared for push; `main`
  fast-forwards to the chunk tip after a green CI run at that exact commit (TD-008).
- Done:
  - P1-04 S1–S7: the Platform files core (two tables, POST-policy uploads, confirm by magic bytes,
    WebP processing in the worker, window-stable signed URLs, `storage:cors`, `files:prune`,
    `files:check-worker`); profiles; company logo and settings; member cards and colleague
    profiles (C1); field errors under fields; TD-025 closed.
  - Gate board 19/19; e2e 3× green; break-reverts BR1–BR19.
- Open threads:
  - Walk passed 2026-11-13, W1–W8 at `986e5cb` (`P1-04-walk.md`); the CI workflow change and the
    push were cleared by Claude. First CI run with `gd`/`exif`, the image worker check and the
    upload e2e against the SeaweedFS service: green at `36b6e81`, https://github.com/pedram-kh/prodmee-platform/actions/runs/43352544865.
  - Tech debt TD-026 to TD-031 (prune scheduling, `incoming` lifecycle, virus scanning, crop tool,
    the old platform's key defect as a recorded decision, a dev-only Team-page warning). TD-015 and
    TD-022 now trigger at P1-07.
  - Earlier open questions: data model Q1–Q6, migration M1–M6, error tracking, domain.
- Next: after P1-04 lands, P1-05 (not started).
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - **A presigned PUT signs only the host.** It enforces neither the declared size nor the type, and
    `temporaryUploadUrl` is that call. Use a POST policy, and confirm by magic bytes: the stored
    `Content-Type` is only the uploader's claim.
  - **A command object can be reused within one process** (tests, a scheduler): reset its state at
    the start of `handle()` (found by `PruneFilesTest`).
  - **Quiet writes stay forbidden outside the listed files** (tenancy contract 7): `saveQuietly` in a
    new command is caught by the arch test, so use `save()`.
  - **The domain-boundary arch test reads namespaces.** Anything another domain needs (resources,
    exceptions, DTOs) lives under `Services/`.
  - **jsdom has no file URL for `import.meta.url`:** resolve from `process.cwd()` in specs.
  - **Test parsers can silently skip rows:** the pii-map pattern ignored any column with a digit.
    When a check passes too easily, read its parser.
  - **The P1-03 F5 lesson applied before the defect:** `PmPopover` is unscoped from the start, and
    BR15 proves `expectOverlay` would catch it.
  - **Never run `migrate:fresh` (or any destructive command) without the test environment file:**
    without `PRODMEE_ENVIRONMENT_FILE` it reaches the developer's database.
