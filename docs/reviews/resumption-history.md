# Resumption history

Older closes moved out of `RESUMPTION-TEMPLATE.md` Part 2 (PROCESS.md §9). Newest first. Not uploaded
to the Project.

### Close — 2026-12-08, later (CH-012: the content flag on staging; off)
- CH-012 on `chunk/ch-012-content-flag` (rulings H1–H5; P1 = C, the company override only switches off):
  plan `8526d40`, the gate, web and e2e `b814db2`, docs `e55fb55`, the spec fix `8194ca8`, board and shots
  `5081397`. Break-reverts BR1a, BR1b, BR2–BR6, all caught. Board 19 of 19 at `8194ca8` (the first, at
  `e55fb55`, red at the web gate: one unhandled error). CI green at `5081397` (run 48099573643); `main` =
  `5081397` through the guard; **deployed** (run 48106207733, revision 17, 12 of 12). H5 on staging:
  `content.enabled` off (read back), `signup.open` on → off (read back).
- Then docs only: the deploy recorded, this close (`main` = that commit; not deployed).
- Open threads: Pedram's look (the review's list: Olivia, a writer-only account, the admin switch); Q1
  in the review (the unavailable page promises a notice nothing sends); TD-114; Claude's review of runs
  2, 3, the walk fixes and CH-012; TD-113, TD-111, TD-105…TD-110, TD-112; R7's TD-084, 085, 086, 100, 101,
  102 before production.
- Owed deploy steps: none.
- Traps learned:
  - **The unhandled-error trap again**: a spy on `router.replace` still calls through; the shared test
    router has no named routes, so a navigation by name throws after the test passed. Give the spec a
    router with the route, and read Vitest's error count before the board.
  - **A Pennant default is stored on first read**: a company's own value of a `global_company` flag is
    read from `features` directly, never through `Feature::for($company)`, or the read itself writes a
    frozen default.
  - **An e2e "is not there" check needs its control**: the owner has two companies; with none chosen
    the Content item is absent anyway. Check it is there while on, then gone while off.

### Close — 2026-12-08 (P4 walk fixes on staging; phase 4 closed)
- Run 3 walked (Pedram, 2026-12-08: steps 1–6, 8–14, 16–18; 7 and 15 proved by the Z6 shots).
- Walk fixes Z1–Z6 on `chunk/p4-walk-fixes`: plan and tenancy X15 `452f3a0`, Z4 API `4b83c90`, web
  `3c239cc`, break-reverts `c3be924` (BR1–BR6; BR3 at the second attempt: the `offers_live` index),
  the Z1 shot's wait and docs `03b8169`, board and shots `dc991c5`. Board 19 of 19 at `03b8169`; CI green
  at `dc991c5` (run 47972749920); `main` = `dc991c5` through the guard; **deployed** (run 47977656173,
  revision 16, 12 of 12). Z4 on staging: Sícala's offer refused at confirm (`story_not_available`):
  the story optioned by the same company's accepted exclusive deal; no offer made.
- **Phase 4 closed 2026-12-08**: Pedram's short look (Z1, Z2, Z4) done, fine. Phase 5 not started.
- Then docs only: the close confirmed, CLAUDE.md re-read and re-dated, TD-113 (`main` = that commit; not deployed).
- Open threads: Claude's review of runs 2, 3 and the walk fixes; TD-113 (the paused company
  still offered "Request access" on an optioned story); TD-111, TD-105…TD-110,
  TD-112; R7's TD-084, 085, 086, 100, 101, 102 before production.
- Owed deploy steps: none.
- Traps learned:
  - **A database index can be the second guard**: `offers_live` enforces one live offer per company and
    story on its own; a break-revert of the action's check alone breaks nothing.
  - **Screenshots catch transitions**: `shot()` does not pause CSS transitions; wait for the computed
    style (a turn, a fade) before a shot that is meant as proof.
  - **Staging facts without the database**: CloudWatch has the Sícala run events (`tool_failed`, no
    reason); a read-only staging command run as a one-off task reads the rest (codes and ids only).

### Close — 2026-12-07, later (P4 run 3 on staging; walked 2026-12-08)
- Run 2's walk recorded (`048567a`): run 2 **closed**; its findings V1–V4 go into run 3.
- Run 3 on `chunk/p4-run3`: plan and tenancy/pii rows `f35e38f`, V4 API `5af6d1a`, Sícala content
  door and producer tools `982ee28`, web `f10cec3`, e2e `3a00c08`, break-reverts `969da43` (BR1–BR8;
  BR1 and BR7 at the second attempt), board fixes `6e92a93`. Board 19 of 19 at `6e92a93` (the first, at
  `969da43`, red: two shell specs without a mock, one unordered activity read). Review
  `P4-run3-review.md`. CI green at `8b6409e` (run 47774019084); `main` = `8b6409e` through the guard;
  **deployed** (run 47778205920, revision 15, 12 of 12).
- Open threads: Pedram's walk of run 3 (its list in the review, with V1–V4 steps); Claude's review of
  runs 2 and 3; TD-111, TD-105…TD-110, TD-112; R7's TD-084, 085, 086, 100, 101, 102 before production.
- Owed deploy steps: none.
- Traps learned:
  - **Two routes with the same method and URI**: the later one replaces the earlier; a break-revert
    that adds a route breaks nothing (BR7's first attempt). Change the route's middleware instead.
  - **Scramble and the database**: `Rule::in()` over table data makes the spec depend on the data;
    check list membership in `after()`. An inline `//` comment inside `rules()` becomes a description.
  - **An activity read needs an ORDER BY** (`created_at`, `id`); Postgres may return rows in any order.
  - **A web spec passing with unhandled errors is red on the board**: read Vitest's error count, not only
    the pass count; a new store call in the shell needs a mock in every shell spec.

### Close — 2026-12-07 (P4 run 2 on staging; its walk owed; run 3 building)
- Run 2 (access and deals, with the run 1 walk fixes W1–W3) on `chunk/p4-run2`: part A `62331dd`,
  tests `1aacd5f`, screens `856dcd0`. tenancy.md v3.4 (`2097d10`: S10's uses, S6, X1, X2, new X14).
  Break-reverts BR1–BR8 (BR2 and BR3 caught at the second attempt, explained). Review
  `P4-run2-review.md`. Board 19 of 19 at `856dcd0`; CI green at `09c25fa` (run 47721605693); `main` = `09c25fa`
  through the guard; **deployed** (run 47725317135, revision 14, 12 of 12).
- Open threads: Pedram's walk of run 2 (its list in the review); run 3 (Sícala in both doors) builds
  on its own branch and does not land until that walk is done; Claude's review of run 2; TD-111 (the
  exclusive deal's lapse), TD-105…TD-110; R7's TD-084, 085, 086, 100, 101, 102 before production.
- Owed deploy steps: none.
- Traps learned:
  - **`null ?? x` runs `x`**: a break-revert that wraps a call this way breaks nothing; replace the
    call (BR3's first attempt).
  - **A guard behind a guard hides a break**: a paused offer's own check was masked by the story's
    status check; find the state where only one guard stands (a paused offer on a republished story).
  - **Arch tests that grep table names** (activity, project members) flag a guard that only lists
    them; add it to the allow-list with its reason rather than hiding the names.
  - **Scramble and nulls**: `$x === null ? null : $built` typed the thread non-null; `$x !== null ?
    $built : null` typed it nullable. Thread fields read from a model's columns need a typed view.

### Close — 2026-12-06 (P4 run 1 on staging; its walk owed; run 2 building)
- Phase 4 cleared (P1–P14 = A; P1 changed: sign-up on on staging; Q1–Q6). Run 1 (the writer's side
  and discovery): board 19 of 19 at `99dbb6e`; CI green at `493cefb` (run 47636571253); `main` =
  `493cefb` through the guard; **deployed** (run 47639522943, revision 13, 12 of 12); `signup.open`
  **on on staging** (read back). Break-reverts BR1–BR9. Review `P4-run1-review.md`.
- **Recorded 2026-12-06 (Pedram):** run 1's walk is done (steps 1–16, fine; findings W1–W3 go into
  run 2), so run 1 is **closed**; CH-011's look list (X2, X3, X7, X8) is done, fine, so CH-011 is
  **closed**. `main` = `0b845d8` (the deploy record) through the guard.
- Open threads: run 2 (access and deals, with W1–W3) builds on `chunk/p4-run2`, cleared to land;
  Claude's review of run 1;
  TD-105…TD-110; TD-079 now covers sign-up too; R7's TD-084, 085, 086, 100, 101, 102 before
  production.
- Owed deploy steps: none.
- Traps learned:
  - **`user_files` took only profile photos**: a new user-file collection needs the collection check
    widened and the type columns at 100 (as P2-01 did for company files); the document worker writes
    `checksum`.
  - **Scramble types a resource field from the code, not the docblock**: a value from `app(X)->m()` is
    untyped (use a static method or a typed local), and two resources with the same short name in
    different domains get one renamed in the spec (name them apart).

### Close — 2026-12-06 (CH-011 walk fixes; the Staging phase closed; phase 4 next)
- The Staging phase is **closed** (S1): Pedram walked staging, steps 1–47; the walks of Staging,
  CH-007, CH-008, CH-009 and CH-010 are recorded done. Phase 4 (content marketplace) is next (S2);
  ACTIVE-PHASE changes to it when its kickoff starts.
- CH-011 (X1–X10): board 19 of 19 at `a50e683`; CI green at `364d3cc` (run 47608407672); `main` =
  `364d3cc` through the guard; **deployed** (run 47610545108, revision 12, 12 of 12 smoke checks);
  `tasks:copy-assignees` on staging 2, 2, 0. Break-reverts BR1–BR11.
- Open threads: Claude's review of CH-011; the phase 4 kickoff (inventory and plan, no code);
  TD-103 (drop `tasks.assignee_id`), TD-104 (the members' projects subquery); R7's deferred TD-084,
  TD-085, TD-086 and TD-100, TD-101, TD-102 before production; TD-086 awaits Pedram's confirmation
  click, then a test alarm.
- Owed deploy steps: none.
- Traps learned:
  - **A break-revert that passes is a finding about the test**: two reds of different values passed a
    "distinct tones" check (BR8); compare what the eye sees (hue), not the token's value.
  - **The phone's header tools are 32px, not the 40px control height**: "as tall as Edit" means
    measuring Edit on each device (the e2e does).

### Previous close — 2026-11-30, late (CH-007 deployed with ruling B; CH-008 groups and CH-009 built)
- `main` = `origin/main` = `4b97d59` (CH-007 with ruling B), **deployed to staging** (run 46477718884,
  revision 6, all 12 smoke checks, the signed-in one included). The first CH-007 deploy (run
  46370338644) had failed its signed-in check after Pedram renamed Lumen Pictures to "Itaca Films";
  ruling B made the check and the seed find their company by its owner. TD-089 closed.
- **CH-008** (groups) and **CH-009** (the greenlight pill, production type) on `chunk/ch-008-groups`:
  `8007baa` plan, `b6e36b1` CH-008, `f7c9b7c` CH-009, `bc379c8`, `0938ecf` docs; board 19 of 19 at
  `0938ecf`; break-reverts CH-008 BR1–BR6, CH-009 BR1–BR4. Then the docs commit, the close, CI,
  `main`, and one deploy with `projects:production-type` on staging (deploy log).
- Open threads:
  - Pedram's look on staging: ONE walk list for everything open, in `CH-009-review.md` (W1–W10,
    CH-007, CH-008, CH-009; desktop English as Olivia, phone Spanish as María; "Itaca Films").
  - TD-087 (the console cannot set a company's cap), TD-088 (a past month's usage percent).
    Deferred by R7: TD-084, TD-085, TD-086. Waiting (Q7): TD-019, 023, 028, 060, 063, 064. TD-035 open.
- `main` = `e1c4451` (CH-008, CH-009), deployed (run 46501887365, revision 7, 12 of 12 smoke checks);
  `projects:production-type` on staging set 1 project, then 0.
- Owed deploy steps: none.
- Traps learned:
  - **Docs are code when a test reads them** (`pii-map.md`, `tenancy.md`, `feature-flags.md`):
    never stash them for a board.
  - **An e2e that adds live projects can change another spec's screen** (a dialog's list grew over
    its Save button): a spec leaves the run as it found it (its projects archived, its groups removed,
    its own people instead of the run's shared ones).
  - **Postgres scans a small table sequentially whatever its indexes**: a plan check needs volume.

### Previous close — 2026-11-30 (CH-007 Pedram's feedback round; TD-010, TD-013 closed; CH-008 planned)
- `main` = `origin/main` = `2a1d1df` before CH-007. **CH-007** on `chunk/ch-007-feedback`: `a0ab4a4`
  (F1–F9, TD-013's parity check), `6de5199` (e2e fixes), `1860a82` (spec and client), `211cf5d` (F6 on
  phones: the Greenlight button in the header card), then the docs commit and the close. Board 19 of 19
  at `211cf5d`; break-reverts BR1–BR7. LOOK (ruled): Pedram looks on staging, no local walk; push, CI,
  `main` and the deploy without waiting for a look. Deploy entry in `deploy-log.md`.
- New: the flag `sicala.show_costs` (company, off; set only by a platform admin); `PersonName`, the
  one shown name; `POST /projects/{p}/restore` takes a stage; `GET /projects?withTotal=true`;
  `scripts/check-csp-parity.sh` in `deploy-staging`.
- Open threads:
  - Pedram's look on staging: the CH-007 walk list in `CH-007-review.md`, then the staging walk
    (`STAGING-walk.md`).
  - **CH-008 groups**: `CH-008-plan.md` on `chunk/ch-008-groups`, plan only; waits for clearance.
  - TD-087 (the console cannot set a company's Sícala cap; proposal only, not built unasked), TD-088
    (a past month's usage percent is this month's).
  - TD-010 and TD-013 closed (`tech-debt-closed.md`). Deferred by R7 until before production: TD-084,
    TD-085, TD-086. Waiting (Q7): TD-019, 023, 028, 060, 063, 064. TD-035 open.
- The first CH-007 deploy (run 46370338644) failed its signed-in smoke check after a rename on
  staging; ruling B (`038e65d`) fixed the check and the seed; deployed again (`deploy-log.md`).
- Owed deploy steps: none once the CH-007 deploy is recorded DEPLOYED.
- Traps learned:
  - **The local Docker services can stop under a running board** (all four exited 0 mid-e2e, not by
    this session). Every failure was a refused connection to 5440. Read `docker compose ps -a` before
    reading the failures as code.
  - **No gate measures what a squeezed element still shows.** A fifth phone tool cut the page title to
    one letter with every gate green. Look at the phone screenshots of every header that changed.
  - **A changed request parameter needs `composer openapi` and `npm run api:generate`**, or four gates
    fail together (API `OpenApiTest`, contract, e2e, web smoke).
  - **A check or a seed must not find its data by a name a user can change** (ruling B): "Lumen
    Pictures" renamed in the app failed the deploy's signed-in smoke check. Find by owner, id or email.
  - **Docker Desktop can quit under a running board** (twice on 2026-11-30): `docker info` first.

### Previous close — 2026-11-29 (Staging S-01 to S-03 and CH-006 on `main` and deployed; the walk open)
- `main` = `origin/main` = `494c107` before the docs catch-up. Staging (eu-west-1,
  https://dzcir7kfa8py8.cloudfront.net) runs `d55cd7a`; every deploy is in `docs/runbooks/deploy-log.md`.
  - **S-01** Foundations: `6ae09c3`, `583d7dc`, `2d075a2` (the "go" changes, Q12 = A), the close
    `100ca5a`/`07db66b`; applied `4be021f` (bootstrap 6, staging 85; plan "No changes").
  - **S-02** the first deploy: `9383baf` (seed, smoke-auth, `incoming/`), `cd4c1e6` (applied before
    `main` moved, a recorded deviation), `ad35c84` (W1), `312ba96` (the OIDC subject), `9bb6e0a`
    (`app:check-key`), close `01630b4`. First successful deploy: run 46144944698.
  - **S-03** (reduced, R7): `bd2a897` (TD-045, TD-046, `--no-expiry`), `d59e909` (`staging:measure`),
    close `aa05071`, record `597305d`. TD-016 closed (0.10 token writes a call); one platform admin
    (R8c), enrolment open with no expiry, not signed in.
  - **CH-006** (TD-037): `0ced764`, close `d55cd7a`, record `494c107`. A long reply on staging ran 49.9 s
    and ended cleanly (it was cut at 30.1 s before); TD-037 closed.
- Open threads:
  - Pedram's staging walk (`STAGING-walk.md`, W1–W10; W8 now includes a long question). Then the phase closes.
  - Deferred by R7 until before production: TD-084 (the deployer's permissions), TD-085 (the restore
    rehearsal, the phase's exit), TD-086 (the alarms).
  - Closed 2026-11-29 with their proofs: TD-004, 007, 009, 027 (`tech-debt-closed.md`). Still open with
    the missing step named: TD-010 (the staging proof of the caller's address; the app logs none) and
    TD-013 (remove the CSP meta tag; a code change). TD-007's real browser upload is the walk's W7.
  - Waiting (Q7): TD-019, 023, 028, 060, 063, 064.
  - Tech debt otherwise as before; TD-079 (the fixed code), TD-080, TD-081, TD-082 (now also the base
    image bumps, from TD-009), TD-083 open; TD-035 open.
- Owed deploy steps: none. Staging is at `d55cd7a`, and the commits after it are docs only.
- Traps learned:
  - **GitHub's OIDC subject is the immutable form** (`repo:<owner>@<id>/<repo>@<id>:…`), not
    `repo:owner/repo:…`. Confirm the trust against a failed run's token `sub` before changing it.
  - **APP_KEY must be in the form Laravel accepts** (`base64:` plus 32 bytes). A wrong one passes
    every boot and health check and fails only at the first encrypt (`Unsupported cipher`).
    `app:check-key` runs in the deploy before the services move.
  - **PHP's `max_execution_time` (30 s) applies to web requests, not to the CLI.** Tests and
    `artisan serve` never hit it. A stream needs its own `set_time_limit`, and the image smoke test
    (5e) streams for longer than 30 s.
  - **An un-awaited Playwright `expect.poll` passes silently.** Lint now catches un-awaited promises
    in tests (CH-005).
  - **zsh reads `$SHA:r` as a modifier** (it strips the text after the last dot): write
    `"${SHA}:refs/heads/main"` when pushing a commit to main.

### Previous close — 2026-11-27 (CH-005 landed; CI green; `main` next; the Staging phase started)
- Phase 3 closed (R1). `main` = `origin/main` = `f3396b5` before CH-005. **CH-005** (the staging fixed
  sign-in code, R4, TD-079) on `chunk/ch-005-fixed-code`: `7932ef0` feature, `367efcb` docs, `08ae0cb` R5
  (no local look; L1–L5 move into the staging walk), then this close. Final board 19 of 19 at `08ae0cb`;
  swapped e2e (build) 61 passed. Pushed on Pedram's clearance.
- **Staging** on `chunk/staging-01` (`52ede92`: inventory, plan, R1–R3 in CLAUDE.md and PROCESS v1.7),
  rebased onto `main` after CH-005 lands; S-01 Foundations next (rulings Q1–Q11, R5). Nothing created
  in AWS.
- Open threads:
  - CI red at `52fabe5` (an un-awaited e2e check from CH-001, stale since P3); fixed (`0a38bae`, `6545547`,
    TD-080, TD-081); CI green at `12398d2` (https://github.com/pedram-kh/prodmee-platform/actions/runs/46059027004); "CH-005: CI green and close" pushed; `main`
    fast-forwarded to it once CI is green at it; then staging-01 rebased onto `main`.
  - Tech debt TD-006, TD-054–TD-056, TD-058, TD-060, TD-062–TD-068, TD-071, TD-072, TD-075–TD-079;
    TD-035 open.
- Owed deploy steps: staging's first deploy (S-02).
- Traps learned:
  - **A boot check that takes a secret as an argument prints it**: Laravel's console shows a failed
    call's arguments in the trace. Pass the config, not the value, and mark `#[\SensitiveParameter]`.
  - **The image defaults to APP_ENV=production**: staging must set `APP_ENV=staging`.

### Previous close — 2026-11-27 (P3 Greenlight landed; CI green; `main` next)
- `main` = `origin/main` = `41afcdb` (CH-002, CH-003, CH-004 landed). **Phase 3, Greenlight**, on
  `chunk/p3-greenlight`: plan `P3-plan.md` cleared 2026-11-27 (P1–P12, C1–C6); `a4ed2d1` A1, `0a241ad`
  A2, `5c19c14` A3–A6, `fa5b0b9` B1–B2, `85295be` A7–A8 and B3, the docs commit, `4651ac2` (walk fixes),
  `2e13ddf` and `bda43e0` (docs), then this close. Pushed on Pedram's "go".
- Review `P3-review.md`; break-reverts `P3-break-reverts.md` (20, all caught); board 19 of 19 at
  `85295be`, swapped e2e on the build 61 passed (PROCESS v1.6); walk `P3-walk.md`.
- Open threads:
  - Walk done; fixes F1–F7 and per-person quadrant scores (D1–D7) in `4651ac2` (review "Pedram's
    walk"). Pedram's look done, all ok (2026-11-27). Final board 19 of 19 at `2e13ddf`; swapped e2e (build) 61
    passed. Pedram's "go" (2026-11-27): CI green at `53df3f4` (https://github.com/pedram-kh/prodmee-platform/actions/runs/45974219571); "P3: CI green and close"
    pushed; `main` fast-forwarded to it once CI is green at it.
  - Tech debt TD-006, TD-054–TD-056, TD-058, TD-060, TD-062–TD-068, TD-071, TD-072, TD-075–TD-078;
    TD-035 open.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **Scramble names path parameters by the controller's scalar arguments**: a route parameter bound
    to a non-model object comes out under the wrong names; resolve it in the controller.
  - **A new document collection is an upload target too**: check the audience on upload, not only
    on read.
  - **jsonb reorders object keys**: compare maps with `toEqual`; show fields in config order.

### Previous close — 2026-11-27 (CH-002, CH-003 and CH-004 landed; CI green; `main` next)
- Phase 2 closed; `main` = `origin/main` = `1fabe17` (CH-001 landed). The next phase (Staging or
  phase 3) waits for Pedram.
- **CH-002 + CH-003** on `chunk/ch-002-003-signout-showcase` from `1fabe17` (Claude's prompt is the
  cleared plan, `CH-002-003-plan.md`): `6eb4d65` CH-002 (sign out on a 401 only; TD-074 closed),
  `3ebd610` CH-003 (the client showcase as a carousel; Show all as before), `ae0b96d` (plan record;
  change-log history; PROCESS §3 the board's language orders), the docs commit, `cc2d752` (Q1 ruling,
  F1–F3), `c1a126e` (L1–L2), `cf85978` (test fix) and their docs commits, then the close `31a36a4`. Pushed on Pedram's "go".
  CI at `31a36a4` failed in the `api` audit only (five Symfony advisories); **CH-004** `3712dc8`
  (six Symfony packages to 8.1.12, `api/composer.lock` only; `CH-004-review.md`) and its docs
  commit follow.
- Review: `CH-002-003-review.md`; break-reverts `CH-002-003-break-reverts.md`. **Final board 19 of
  19 at `cf85978`** (normal order); the swapped order, end to end only, 59 passed on the build and on
  dev (`CH-002-003-final-gate-board*.txt`). The first final run at `01f277f` failed one swapped test
  (a missing `spanish()` after a page load in the test); the fix is `cf85978`.
- Open threads:
  - Q1 ruled A; F1–F3 in `cc2d752`; Pedram's look L1–L2 in `c1a126e`; Pedram's look done, all ok
    (2026-11-26).
  - Pedram's "go" (2026-11-26): CI green at `657f2a4` (https://github.com/pedram-kh/prodmee-platform/actions/runs/45906987772); "CH-002 + CH-003: CI green and
    close" pushed; `main` fast-forwarded to it once CI is green at it.
  - Tech debt TD-006, TD-054–TD-056, TD-058, TD-060, TD-062–TD-068, TD-071, TD-072, TD-075; TD-035
    open.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **axe measures contrast through opacity and inside aria-hidden:** a faded card's text fails
    AA however it is hidden from assistive technology.
  - **The advisory database moves under a green board:** `composer audit` can fail in CI hours
    after it passed locally; read the advisory list, not the lock file's age.
  - **Every page load in a swapped-order spec picks the language again:** the public pages forget it
    on load (known limit 10).
  - **Measure after a transition ends:** a check run mid-turn reads a half-faded card; wait for
    `document.getAnimations()` to finish.
  - **A pipeline in a subshell reports its last command's status:** read a tool's own result line,
    not a wrapper's `exit=`.

### Close — 2026-12-01, late (CH-010 tasks, calendar and the subscribe link: all three parts on staging)
- 2026-12-05: `main` = `10a57ff` (security updates, through the guard), **deployed** (run
  47574763292, revision 11, 12 of 12). Before that, CH-010: `main` = `97d8f4e`, **deployed** (run 46633354197, revision 10, 12 of 12 smoke
  checks). Parts: A tasks (`7e324da`, run 46586260347, rev 8), B calendar (`d1b2e0b`, run
  46608160466, rev 9), C subscribe link (`97d8f4e`, rev 10). Boards 19 of 19 at `79259cb`, `0ec4690`,
  `762e6a4` (each first board failed once, kept and explained in the review). Break-reverts BR1–BR21.
  The e2e job's CI limit is 40 minutes (the suite runs 25–31).
- Open threads: **the one walk** (the review's merged list: CH-010 T, K, S, TM plus W1–W10, CH-007
  C/M, groups G, production type P); Claude's review of CH-010; TD-090…TD-099 (T9, not now).
  TD-087, TD-088; deferred TD-084–086; waiting TD-019, 023, 028, 060, 063, 064; TD-035 open.
- Owed deploy steps: none.
- Traps learned:
  - **A visually hidden element inside a sideways scroller needs a positioned ancestor**, or it
    widens the phone's page (taps then miss).
  - **A cached image layer can hide a security fix**: CI's `apt-get upgrade` layer is refreshed daily
    (`APT_REFRESH`); a security update moves the smallest set of packages (STANDARDS §5.7).
  - **Never move `main` by hand: `scripts/fast-forward-main.sh <full SHA>` only.** It checks the newest
    CI run at that exact commit (2026-12-04: `main` went onto red `a2aff0e`; `97d8f4e`'s main-branch
    run had failed too, unseen). Never chain a push onto reading a result without checking it.
  - **A secret that rotates needs a consumer that re-reads it; test the rotation before trusting it.**
    (2026-12-04: RDS rotated staging's database password after 7 days; ECS had read it once at task
    start; the app was locked out until the services restarted. Rotation now yearly; TD-100–102.)
  - **`created_at` is whole seconds**: tests that order activity must break ties by `id`, as the log does.
  - **A new public route goes on `PublicRoutesTest`'s allowlist** and in tenancy.md first.
  - Work files: `/Users/pedram/Desktop/PROJECT/Gullio/.ch010-work/` (the scratchpad is cleared).

### Previous close — 2026-12-01 (CH-010 Part A, tasks, built; B and C to come)
- CH-010 cleared (P1–P15 = A, K1–K6). Branch `chunk/ch-010-tasks-calendar` (worktree
  `prodmee-ch008`). **Part A landed:** `main` = `7e324da`, deployed (run 46586260347, revision 8,
  12 of 12 smoke checks). Board 19 of 19 at `79259cb` (the first at `c68b118` failed slate-tabs,
  which still described the tabs before Tasks); the e2e job's CI limit 30 → 40 minutes. **Part B landed:**
  `main` = `d1b2e0b`, deployed (run 46608160466, revision 9, 12 of 12). **Part C** (subscribe link)
  built: BR16–BR21 caught (BR21 after an added check); then its board, CI, `main`, deploy, one walk.
- Open threads: the walk list (W1–W10, CH-007, groups, production type) merged with CH-010's after C.
- Traps learned:
  - **A visually hidden element inside a sideways scroller needs a positioned ancestor**, or it
    escapes the scroll and widens the phone's page (taps then miss; seen as "footer intercepts").
  - Work files live in `/Users/pedram/Desktop/PROJECT/Gullio/.ch010-work/` (the scratchpad is cleared).
  - Docker Desktop quits: `docker info` before tests or the board.

### Close — 2026-11-25 (CH-001 parts 0–5 and Pedram's look built; not pushed)
- Phase 2 closed; `main` = `origin/main` = `39f085e`. The next phase (Staging or phase 3) waits for
  Pedram.
- **CH-001** (the design system, Mode B) on `chunk/ch-001-design-system` from `39f085e`: parts 0–5
  (to `bfe3974`), then Pedram's look (Claude's prompt "CH-001 — Pedram's look: findings and
  fixes"): `37101ea` W1 (pages fill the width; forms keep 1,120), `517823e` W2 (the tab row: no
  scrollbar, a fade where cut), `614a8db` W3 (the checklist accordion), `863892f` F2 (section
  titles H4), `0e87181` F1 (Share the one primary), `3604dc2` F3 (TD-073: Edit and Archive
  icon-only on phones), `9c87759` and `cc3bed5` (tests), then the docs commit. **Not pushed.**
- Review: `CH-001-review.md` §9 (the look); break-reverts `CH-001-look-break-reverts.md`. Board 19 of
  19 at `cc3bed5`, both language orders.
- Open threads:
  - Claude reviews the look; rulings asked in the report: Overview's two primaries (Share and the
    comment's Post), pages with no primary, the old-style titles outside the project page (§9.3,
    §9.4).
  - After CH-001 is pushed: CH-002 (TD-074), its own change with a short plan.
  - Tech debt TD-006, TD-054–TD-056, TD-058, TD-060, TD-062–TD-068, TD-071, TD-072, TD-074,
    TD-075; TD-035 open.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **A drawn scrollbar is invisible to a headless test:** Chromium headless overlays scrollbars
    (no height taken); assert the CSS rule (`scrollbar-width`) as well as the geometry.
  - **An attribute set from a scroll event lags the scroll:** a test that reads it right after a
    click must poll, or read the scroll position itself.
  - **A break-revert that did not apply still runs green or red:** check each revert's diff names
    the file it breaks before trusting its run (two of the look's first reverts changed nothing).

### Close — 2026-11-25 (CH-001 parts 0–5 built; not pushed)
- Phase 2 closed; `main` = `origin/main` = `39f085e`. The next phase (Staging or phase 3) waits for
  Pedram.
- **CH-001** (the design system, Mode B) on `chunk/ch-001-design-system` from `39f085e`: parts 0–4
  (`a465807` … `44a37eb`) and part 5, the project page with tabs: `fbcd43b` (tabs and address),
  `32f85fa` (header card, stage bar, Overview), `59679d4` (Sícala's Open on the tab), `83e2373`,
  `e4cf5fa`, `3fba58d` (tests), then the docs commit. **Not pushed.**
- Review: `CH-001-review.md` (all parts: what shipped, the Rule 0 audit, every assertion changed,
  deviations). Board 19 of 19 at `3fba58d`, both language orders.
- Open threads:
  - Pedram looks at part 5 (screenshots in `docs/reviews/CH-001-screenshots/part5/`; the walk
    environment is up) and rules on TD-073 (phone top bar) and TD-074 (sign-out on an unfinished
    sign-in check).
  - Tech debt TD-006, TD-054–TD-056, TD-058, TD-060, TD-062–TD-068, TD-071–TD-074; TD-035 open.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **A spec's name is its place in the run:** a new spec that adds the seeded member to a project
    or makes projects breaks the specs after it that count them; name it to run after them.
  - **Leaving a page while its sign-in check is in flight signs out** (TD-074): in a test, wait for
    the page before going on.
  - **A grid or flex item is as wide as its content's least width:** a sideways-scrolling row inside
    one needs `min-width: 0` on every ancestor item, or the page scrolls instead.

### Close — 2026-11-24 (CH-001 part 1 built; not pushed)
- Phase 2 closed; `main` = `origin/main` = `39f085e`. The next phase (Staging or phase 3) waits for
  Pedram.
- **CH-001** (the design system, Mode B) on `chunk/ch-001-design-system` from `39f085e`: part 0
  `a465807` (housekeeping, TD-070 closed), part 1 `7f6155e` (the document), part 2 (the tokens).
  **Not pushed.**
- Open threads:
  - Pedram looks at the screenshots (`docs/reviews/CH-001-screenshots/`); then the next parts
    (components, the shell, the board card, the project page's tabs), each after his look.
  - Part 2's rulings done: buttons and one-line controls 40 px from the control tokens; TD-006's
    picomatch exception removed; DESIGN-SYSTEM.md v1.1 corrected to the app.
  - Tech debt TD-006 (moderate dev advisories), TD-054–TD-056, TD-058, TD-060, TD-062–TD-068,
    TD-071, TD-072; the Staging phase's rows.
- Owed deploy steps: none (no environment yet).

### Close — 2026-11-24 (P2-06 closed; CI green; `main` next)
- Active phase: **2 — Slate, closed** (all six chunks landed). `main` = `origin/main` = `39f085e`
  ("P2-06: CI green and close", green: https://github.com/pedram-kh/prodmee-platform/actions/runs/45365912655),
  fast-forwarded on 2026-11-24 (TD-008); `74fd541` before.
- **P2-06** on `chunk/p2-06-sicala`: C-S1–C-S8; walk 1 and its fixes (`773778b`); live-ai run 1
  (12/2) diagnosed (`7a88ba1`); the depth e2e race (`1f616bd`); run 2's L1–L4 (`f7998c5`); the whole
  live-ai group at `2b08634`: **14 passed (117 assertions), 38.5 s, 35 calls, US$0.00724** (Pedram,
  2026-11-24). Board 19 of
  19 at `f7998c5`; break-reverts 18. "P2-06: close" `fd2664a`, pushed: **CI green**, all five jobs
  (https://github.com/pedram-kh/prodmee-platform/actions/runs/45363735354; e2e 12 min 34 s). Then
  "P2-06: CI green and close" (this, docs only).
- Review (`P2-06-review.md`): "Closed — approved", CI green at `fd2664a`; change log "Landed".
- Open threads:
  - TD-070: both language orders, at the first commit of the next run.
  - TD-006: the picomatch exception, by 2026-12-01 or when a fix is published.
  - Tech debt TD-054–TD-056, TD-058, TD-060, TD-062–TD-068, TD-070; the Staging phase's rows.
- Next: after `main` moves, Pedram chooses the next phase (Staging or phase 3). Nothing started.
- Owed deploy steps: none (no environment yet). The image carries poppler-utils.
- Traps learned:
  - **A fixture's text must fit its page**: text past the page edge is not text (pdftotext reads
    what is on the page); and a line ending in " -" is read as a hyphenation.
  - **A context key is read by its name**: "chatFiles" read as "the files I can read"; name a
    list for what it is for (filesToFile) and say what it is not.
  - **A live test that fails must say why**: keep the model's calls (LiveRecorder) and print them;
    a bare assertion on a real model's answer tells nothing.
  - **jsonb keeps no key order**: anything shown in a stored order needs an order at render.
  - **A tool that takes an id needs the model to be given that id**: recorded replies that already
    carry the right id prove nothing about a real model; a live-ai test does.
  - **A test that picks a label in one language** fails only in the swapped-language run; use the
    project's locale (P2-04's `sales-share.spec.ts` still does this, deviation 21).
  - **e2e specs share seeded people**: a message that may meet the minute limit waits it out on a
    429 (accepted once, R4).

### Close — 2026-11-24 (P2-06 live-ai run 2 fixed; the whole group to run; not pushed)
- Active phase: **2 — Slate**. `main` = `origin/main` = `74fd541` (P2-05 closed).
- **P2-06** on `chunk/p2-06-sicala`: C-S1–C-S8, board fixes, docs `5a40d3b`; walk 1 (2026-11-24)
  passed except F1; walk 1 fixes `773778b` (F1–F5), docs `53b61a1`; F1 re-check passed;
  live-ai run 1: 12 passed, 2 failed; diagnosis `7a88ba1`; e2e depth race `1f616bd`; docs `6d6874f`;
  live-ai run 2 (the two): L1–L4, fixed in `f7998c5`; docs after. Board 19 of 19 at `f7998c5`;
  break-reverts 18. **Not pushed** (D-R2).
- Review (`P2-06-review.md`): walk 1 done; live-ai run 2's L1–L4 fixed; change log "Proposed".
- Open threads:
  - Pedram: the whole live-ai group once (14 tests); TD-069 closes when it passes.
  - TD-070: both language orders, at the first commit of the next run.
  - Q (review): two P2-04 e2e tests that fail only with the languages swapped (deviation 21).
  - R3: the system-packages step with a warm apt cache, from the next CI run.
  - TD-006: the picomatch exception, by 2026-12-01 or when a fix is published.
  - Tech debt TD-054–TD-056, TD-058, TD-060, TD-062–TD-070; the Staging phase's rows.
- Rulings recorded (walk 1): short walks and one walk per run (PROCESS.md §3); phase 3 one run in
  two parts (PHASES.md); TD-068 web search; TD-066's trigger; the e2e's single 429 wait.
- Next: the whole live-ai run; Claude's review; then push, CI, close, `main`.
- Owed deploy steps: none (no environment yet). The image carries poppler-utils.
- Traps learned:
  - **A fixture's text must fit its page**: text past the page edge is not text (pdftotext reads
    what is on the page); and a line ending in " -" is read as a hyphenation.
  - **A context key is read by its name**: "chatFiles" read as "the files I can read"; name a
    list for what it is for (filesToFile) and say what it is not.
  - **A live test that fails must say why**: keep the model's calls (LiveRecorder) and print them;
    a bare assertion on a real model's answer tells nothing.
  - **jsonb keeps no key order**: anything shown in a stored order needs an order at render.
  - **A tool that takes an id needs the model to be given that id**: recorded replies that already
    carry the right id prove nothing about a real model; a live-ai test does.
  - **A test that picks a label in one language** fails only in the swapped-language run; use the
    project's locale (P2-04's `sales-share.spec.ts` still does this, deviation 21).
  - **e2e specs share seeded people**: a message that may meet the minute limit waits it out on a
    429 (accepted once, R4).

### Close — 2026-11-20 (P2-06 built; walk pending; not pushed)
- Active phase: **2 — Slate**. P2-05 closed; `main` = `origin/main` = `74fd541`, fast-forwarded
  after CI was green at it (https://github.com/pedram-kh/prodmee-platform/actions/runs/44662904023).
- **P2-06** built on `chunk/p2-06-sicala` from `74fd541`: C-S1–C-S8 (`e517883`…`6dd3297`), board
  fixes `6f6682f`, the e2e in Spanish `adfd050`, the e2e's 429 wait `af8a79d`, docs commit after.
  Board 19 of 19 at `af8a79d`;
  break-reverts 12. **Not pushed** (D-R2).
- Review (`P2-06-review.md`): "Draft for review, ready to walk"; change log "Proposed".
- Open threads:
  - P2-06's walk (`P2-06-walk.md`) on the real service, ending with the live-ai run (D-R4).
  - P2-06's walk fixes: a shorter search hint when the box is at its minimum width (ES, 1280 px).
  - R3: the system-packages step with a warm apt cache, from the next CI run.
  - TD-006: the picomatch exception, by 2026-12-01 or when a fix is published.
  - Tech debt TD-054–TD-056, TD-058, TD-060, TD-062–TD-067 (TD-066 re-pointed, for clearance);
    TD-047 and TD-061 closed; the Staging phase's rows.
- Next: Pedram walks P2-06; Claude reviews; walk fixes if any; then push, CI, close, `main`.
- Owed deploy steps: none (no environment yet). The image now carries poppler-utils.
- Traps learned:
  - **A test that picks a label in one language** fails only in the swapped-language run; use the
    project's locale (again in P2-06: check every new desktop-only test in both orders).
  - **A reused i18n key changes every place it shows**: a new meaning gets a new key.
  - **e2e specs share seeded people**: a spec that sends many Sícala messages or notifies the seeded
    member runs after the specs that count them; a message that may meet the minute limit waits it
    out on a 429 rather than hoping the order is enough.
  - **Docker's seccomp refuses `unshare`**: no network namespace for poppler in the container.

### Close — 2026-11-20 (P2-05 closed; pushed; main pending)
- Active phase: **2 — Slate**. **P2-05 closed** (budget, shortlist, pre-production, production,
  video, notify). Next chunk: **P2-06** (Sícala's Slate tools and whole-document reading), plan
  cleared with conditions C6, C7 and C8; built on `chunk/p2-06-sicala` from the new `main`.
- HEAD: `P2-05: CI green and close` on `chunk/p2-05-depth`, pushed. `main` fast-forwarded to it
  after a green CI run at that exact commit (TD-008). Green at `f11bd47` (https://github.com/pedram-kh/prodmee-platform/actions/runs/44660801255).
- Review (`P2-05-review.md`): "Closed — approved"; change log "Landed".
- Done: walk passed; walk fixes F1, F2, R1–R5; break-reverts 15 + 3; R3 measured (e2e job 17 min 8 s).
- Open threads:
  - P2-06 (Part C): the live-ai run is Pedram's (D-R4).
  - P2-06's walk fixes: a shorter search hint when the box is at its minimum width (ES, 1280 px).
  - R3: the system-packages step with a warm apt cache, from the next CI run.
  - TD-006: the picomatch exception, by 2026-12-01 or when a fix is published.
  - Tech debt TD-054–TD-056, TD-058, TD-060–TD-066; TD-047 → P2-06; the Staging phase's rows.
- Next: build P2-06 sub-step by sub-step; stop at its walk.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **A native select is as wide as its longest option**, not its choice; `field-sizing: content`
    fixes it where supported.
  - **One `@media` breakpoint only** (`tokens.spec.ts`): write desktop first, override for phones.
  - **A test that picks a label in one language** fails only in the swapped-language run; use the
    project's locale.
  - **An access helper that compares against a deny-list fails open**; list what each audience sees.

### Close — 2026-11-20 (P2-05 approved; push cleared)
- Active phase: **2 — Slate**. `main` = `origin/main` = `baf1a18` (P2-04 closed).
- **P2-05** on `chunk/p2-05-depth`: B-S1–B-S8, the walk at `03f464a` **passed** (Pedram,
  2026-11-20), walk fixes `44d4df4` (F1 More filters, F2 compact shortlist, R1 allowlist, R3 CI),
  docs `a31627d`, then "P2-05: review and close" (this). Board 19 of 19 at `44d4df4`; break-reverts
  15 + 3. Approved by Claude at `a31627d`; push cleared, Pedram's go; CI then decides.
- Review (`P2-05-review.md`): "Approved — walk passed; push cleared by Claude, Pedram's go";
  change log "Proposed" until CI is green and `main` moves.
- Open threads:
  - P2-05's push and CI; then the close commit, CI at it, and `main` fast-forwarded (TD-008).
  - P2-06's walk fixes: a shorter search hint when the box is at its minimum width (ES, 1280 px).
  - R3's "after" time for the system packages, from the first two CI runs after the push.
  - P2-06 (Part C), unstarted, from this branch after P2-05 (D-R2).
  - TD-006: the picomatch exception, by 2026-12-01 or when a fix is published.
  - Tech debt TD-054–TD-056, TD-058, TD-060–TD-066; TD-047 → P2-06; the Staging phase's rows.
- Next: push, CI, close, `main`; then P2-06 on `chunk/p2-06-sicala` from the new `main`.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **A native select is as wide as its longest option**, not its choice; `field-sizing: content`
    fixes it where supported.
  - **One `@media` breakpoint only** (`tokens.spec.ts`): write desktop first, override for phones.
  - **A test that picks a label in one language** fails only in the swapped-language run; use the
    project's locale.
  - **An access helper that compares against a deny-list fails open**; list what each audience sees.

### Close — 2026-11-19 (P2-05 built; walk pending; not pushed)
- Active phase: **2 — Slate**. P2-04 closed and pushed; `main` = `origin/main` = `baf1a18`,
  fast-forwarded after CI attempt 2 was green (https://github.com/pedram-kh/prodmee-platform/actions/runs/44431018142; attempt 1 was cancelled on the e2e job's time
  limit).
- **P2-05** built on `chunk/p2-05-depth` from `baf1a18`: B-S1–B-S8 (`39893b5`…`7937c61`), docs
  commit after. Board 19 of 19 at `7937c61`; break-reverts 15. **Not pushed** (D-R2).
- Review (`P2-05-review.md`): "Draft for review, ready to walk"; change log "Proposed".
- Open threads:
  - Pedram's walk of P2-05 (`P2-05-walk.md`); he runs `php artisan storage:cors` once first.
  - P2-06 (Part C), from this branch, after P2-05's walk (D-R2).
  - TD-006: the picomatch exception, by 2026-12-01 or when a fix is published.
  - Tech debt TD-054–TD-056, TD-058, TD-060–TD-064; TD-047 → P2-06; the Staging phase's rows.
- Next: the walk; Claude's review; then P2-05's push.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **A new test folder needs `RefreshDatabase` in `Pest.php`**, or its rows outlive the test.
  - **Headers built for one person act as the next person** once another request has run (the
    auth guard caches the user); build them per request.
  - **Two layers can each hide a mutation:** a break-revert that survives may be meeting a second
    check; find it, then test the layers together.
  - **A container loop:** a service needing `Companies` from inside the upload path loops back to
    `Files`; resolve it where it is used.

### Close — 2026-11-19 (P2-04 closed; pushed; main pending)
- Active phase: **2 — Slate**. **P2-04 closed** (sales, share links, showcases). Next chunk:
  **P2-05** (depth: budget, shortlist, pre-production, production, video, notify), plan cleared
  with conditions C4 and C5; built on `chunk/p2-05-depth` from the new `main`.
- HEAD: `P2-04: CI green and close` on `chunk/p2-04-sales-share`, pushed. `main` fast-forwarded to
  it after a green CI run at that exact commit (TD-008). Green at `f2feacb` (https://github.com/pedram-kh/prodmee-platform/actions/runs/44429599709).
- Review (`P2-04-review.md`): "Closed — approved"; change log "Landed".
- Done:
  - Walk, walk fixes F1–F8, re-walk, re-walk fixes G1, the STOP, R1–R3; break-reverts 36.
  - Rulings at clearance: the STOP's busy-until-ready fix; R1 (also a showcase's project page); G1.
- Open threads:
  - P2-05 (Part B), then P2-06 (Part C, the live-ai run is Pedram's).
  - TD-006: the picomatch exception, by 2026-12-01 or when a fix is published.
  - Tech debt TD-054–TD-056, TD-058–TD-062; TD-047 → P2-06; twelve rows → the Staging phase.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: build P2-05 sub-step by sub-step; stop at its walk.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **Prove a flaky cause before fixing it:** the "sliding sheet" guess was wrong; the trace's
    request times showed a list not loaded yet.
  - **A required `<select>` with no options blocks a submit silently.**
  - **Laravel hashes a named limiter's key:** clearing the raw key does nothing; let time pass.

### Close — 2026-11-19 (P2-04 approved; push cleared)
- Active phase: **2 — Slate**. P2-03 on `main` (`a945f35`). **P2-04** (sales, share links,
  showcases) walked, re-walked and approved by Claude at `17c4f67`; Pedram's go to push.
- HEAD: `P2-04: review and close` on `chunk/p2-04-sales-share`, to be pushed; CI then decides.
  Code: `85341db` (re-walk fixes), board 19 of 19.
- Review (`P2-04-review.md`): "Approved — walk and re-walk passed; push cleared by Claude,
  Pedram's go"; change log "Proposed" until CI is green and `main` moves.
- Done:
  - Walk fixes F1–F8 (`d35a5be`); re-walk fixes G1, the STOP, R1–R3 (`85341db`).
  - The STOP proved: Create pressed before `/slate/meta` arrived; the dialog now waits.
  - Break-reverts 36 (BR1–BR18, BW1–BW10, BX1–BX8).
- Open threads:
  - CI at the pushed commit, then the close commit and `main` by fast-forward (TD-008).
  - Part B, P2-05, on `chunk/p2-05-depth` from the new `main` (cleared plan, C4, C5).
  - TD-006: the picomatch exception, by 2026-12-01 or when a fix is published.
  - Tech debt TD-054–TD-056, TD-058–TD-062; TD-047 → P2-06; twelve rows → the Staging phase.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: push, CI, close; then P2-05.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **Prove a flaky cause before fixing it:** the "sliding sheet" guess was wrong (there is no
    animation); the trace's request times showed a list not loaded yet.
  - **A required `<select>` with no options blocks a submit silently:** the browser refuses the
    form and moves focus; no request is sent.
  - **Laravel hashes a named limiter's key:** clearing the raw key does nothing; let time pass.

### Close — 2026-11-18 (P2-03 closed; pushed, CI green)
- Active phase: **2 — Slate**. **P2-03 closed** (documents, cover, auto-fill, Sícala attachments).
  Next chunk: **P2-04** (buyers, pitches, share links, showcases), waiting for its inventory.
- HEAD: `P2-03: CI green and close` on `chunk/p2-03-documents`, pushed. `main` was fast-forwarded to
  it after a green CI run at that exact commit (TD-008). The code was green at `24a0275`
  (https://github.com/pedram-kh/prodmee-platform/actions/runs/44210208825).
- Review (`P2-03-review.md`): "Closed — approved"; change log "Landed".
- Done:
  - The walk, the re-walk and the second re-walk passed.
  - CI was red at `4df9f1b`: a product race on the company. Fixed in `ebed584` and `78a6912`.
  - The audit exception for GHSA-fc5q-39xc-vjpf (TD-006, reviewed by 2026-12-01).
  - TD-061 and TD-062; PHASES v1.3 (P2-06 gains reading long documents).
- Open threads:
  - The P2-04 inventory.
  - TD-006: the picomatch exception, by 2026-12-01 or when a fix is published.
  - Tech debt TD-054–TD-056, TD-058–TD-062; TD-047 → P2-06; twelve rows → the Staging phase.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: Claude writes the P2-04 inventory questions; Claude Code answers them read-only.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **A child component mounts before its parent:** anything a page needs from the shell (the
    company) must be settled before navigation, in the router's guard, not in the shell's
    `onMounted`.
  - **Every way a session ends must forget every per-person store**, not only localStorage.
  - **A spec that passes locally a dozen times can still race on CI:** test the real person's path
    (a link, then sign-in), not the shortcut.

### Close — 2026-11-17 (P2-03 reviewed and closed in docs; push held)
- Active phase: **2 — Slate**. P2-02 on `main` (`2df8149`). **P2-03** walked and re-walked by
  Pedram. Re-walk fixes and the audit exception are built.
- HEAD: `P2-03: review and close` on `chunk/p2-03-documents`, **not pushed**. Code: `87c97ef`
  (re-walk fixes) and `320d656` (audit exception).
- Review (`P2-03-review.md`): "Approved with conditions — walk and re-walk passed; push held for
  Claude's clearance and Pedram's go"; change log "Proposed".
- Done:
  - X1–X5 (`87c97ef`); break-reverts 12 of 12.
  - The board at `87c97ef` was red, 18 of 19: npm audit, GHSA-fc5q-39xc-vjpf.
  - Ruling A with conditions: `web/audit-exceptions.json` plus `npm run audit:check` in the board
    and CI (`320d656`).
  - The board at `320d656` is 19 of 19.
- Open threads:
  - Pedram's re-walk of X1–X5 (`P2-03-walk.md`, end).
  - The push: Claude's clearance, Pedram's go, then CI at that commit and `main` by fast-forward.
  - TD-006: the picomatch exception is reviewed by 2026-12-01, or earlier once a fix is published.
  - Tech debt TD-054–TD-056, TD-058–TD-060; TD-047 → P2-06; twelve rows → the Staging phase.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: the X re-walk; then clearance to push.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **A gate can turn red with no change of ours:** advisories are published daily. Read every
    step's exit code, even on a docs-only re-run.
  - **The scratchpad can be cleared between sessions:** evidence that matters goes into the
    repository's docs in the same turn.
  - **An auto-fill "reason" must name the cause:** a count limit and a size budget need their own
    reasons.

### Close — 2026-11-17 (P2-03 walked; walk fixes built; re-walk pending; not pushed)
- Active phase: **2 — Slate**. P2-02 on `main` (`2df8149`). **P2-03** built, walked by Pedram at
  `3ff68af`, and walk fixes built.
- HEAD: `P2-03: walk fixes, docs` on `chunk/p2-03-documents`, **not pushed**. The walk-fix code is
  `344a40e`.
- Review (`P2-03-review.md`): "Draft for Claude's review — walked, walk fixes, re-walk W1–W4
  pending"; change log "Proposed".
- Done:
  - Rulings R1 (Office files read as text), R2 (live-ai not run for P2-03), R3 (paperclip in P2-06).
  - W1–W4 in one commit; gate board 19 of 19 at `344a40e`; break-reverts 15 of 15.
  - TD-057 closed; TD-060 opened.
- Open threads:
  - Pedram's re-walk of W1–W4 (`P2-03-walk.md`, end).
  - Q-W5: an in-app viewer for expired links, the CDN, or the row as it is.
  - Tech debt TD-054–TD-056, TD-058–TD-060; TD-047 → P2-06; twelve rows → the Staging phase.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: the re-walk, then Claude's clearance and Pedram's go to push.
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - **A modal panel treats a tap on a toast as a tap outside:** anything floating above a modal
    must be excluded from its outside-interaction handler.
  - **A break-revert planned before the board finds tests that cannot tell two rules apart** (the
    per-part and total caps): plan the mutations first, then commit.
  - **A computed `mask-image` drops the default `to bottom`:** match `linear-gradient(` only.

### Close — 2026-11-16 (P2-03 built; review draft, walk list; not pushed)
- Active phase: **2 — Slate** (`ACTIVE-PHASE.md`). P2-02 closed and on `main` (`2df8149`).
  **P2-03 (documents, cover, auto-fill, Sícala attachments) built** (S1–S8) and its review package
  drafted (S9): waiting for Claude's review, Pedram's walk and the live-ai group.
- HEAD: `P2-03: review draft, break-reverts, gate board, walk list` on `chunk/p2-03-documents`,
  **not pushed**; `main` and `origin/main` at `2df8149`.
- Review (`P2-03-review.md`): "Draft for Claude's review"; change log "Proposed".
- Done:
  - S1–S8 (`c40cf12`…`2f765e9`); `e71a4de` the read-partner test checks the policy (after BR7).
  - Gate board 19 of 19 at `e71a4de` (and at `2f765e9`); break-reverts 21 (BR7 survived at first:
    S7 refused as a second layer; fixed in the test, re-run failed as expected).
  - Docs: tenancy v2.3, pii-map v1.9, 03-DATA-MODEL v1.8, MIGRATION-PLAN v1.4, 05-SECURITY v1.5,
    tech debt v1.4 (TD-028 → Staging, TD-048 and TD-050 closed, TD-059, TD-007's wording).
- Open threads:
  - Q-O1 (the toast stack over the phone's Sícala composer, `PmToaster`'s hover pause) and Q-O2
    (TD-057's trigger fired: S7 touched the Sícala panel).
  - Pedram's walk (`P2-03-walk.md`) and the live-ai group (nine tests).
  - Tech debt TD-054–TD-059; TD-047 → P2-06; twelve rows → the Staging phase.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: Claude reviews the draft; Pedram walks; then clearance to push.
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - **A hover pause can stick in e2e:** a full-page screenshot can fire `mouseenter` with no
    `mouseleave`; a toast that pauses on hover then never closes. Pass the pointer over and off.
  - **A second layer can hide a broken first one:** BR7's policy mutation survived because setter
    S7 refused too. A test of a rule checks the rule's own answer, not only the final status.
  - **`popup.url()` is empty right after a `noopener` `window.open`:** read the link from the API
    response instead.

### Close — 2026-11-16 (P2-02 closed; pushed, CI green)
- Active phase: **2 — Slate** (`ACTIVE-PHASE.md`). **P2-02 closed** (both halves: members and
  externals; co-productions). Next chunk: **P2-03**, waiting for its inventory (Claude's questions).
- HEAD: `P2-02: CI run recorded and close` on `chunk/p2-02-access`, pushed; `main` fast-forwarded
  to it after a green CI run at that exact commit (TD-008). CI green at `ae074db`: https://github.com/pedram-kh/prodmee-platform/actions/runs/43785948088.
- Review (`P2-02-review.md`): "Closed — approved" (both halves); change log "Landed".
- Done: as the previous close, plus the CI fix: CI was red at `4104000` (the G3 card check at 1440
  px with the runner's fonts, https://github.com/pedram-kh/prodmee-platform/actions/runs/43783482686); `10b7eb7` makes the card's people-and-budget row wrap and
  checks the card with a font 10% wider (BR55).
- Open threads:
  - P2-03 inventory.
  - Tech debt TD-054–TD-058; TD-047 → P2-06; twelve rows → the Staging phase.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: Claude writes the P2-03 inventory questions; Claude Code answers read-only.
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - **A layout that fits by a few pixels fits only on the fonts it was measured with:** CI's Linux
    fonts are wider than the Mac's. Let it wrap, and test it with a wider font (`expectCardFits`).
  - **The production build's CSP refuses an injected `<style>`** (`page.addStyleTag`); change a
    test's styles through the element's own style (CSSOM).
  - **Run lint before committing, and stop the chain on its exit code.** A `;` after `npm run lint`
    let a stylelint error into a commit (amended before any push).

### Close — 2026-11-16 (P2-02 half 2 reviewed; not pushed)
- Active phase: **2 — Slate** (`ACTIVE-PHASE.md`). P2-02 half 1 closed and on `main`; **half 2
  (co-productions) built, walked, re-walked and reviewed**, approved with conditions, the
  conditions met (R5–R7).
- HEAD: `P2-02: half 2 review and close` on `chunk/p2-02-access`, **not pushed**; `main` and
  `origin/main` at `50ed732`. Push held for Claude's clearance and Pedram's go; then CI at that
  commit and `main` by fast-forward (TD-008).
- Review (`P2-02-review.md`, half 2): "Approved with conditions — re-walk passed; push held".
- Done:
  - S7–S13: partner codes, invitations, accept/decline/leave, access and removal; the partner's
    board and project through `PartnerAccess` (X5a–X5f); writes through setter S7 with the grant
    re-read (C2); partner people (members only); Sícala for partners; the co-production filter.
  - Walk fixes (`606cfc9`): G1 People by company, G2 both logs (P13 = B, X5f), G3 the card, G4
    notifications in the recipient's company; `apiFetch` never rejects.
  - Review fixes (`f385183`): R5, R6, R7. Gate board 19 of 19 at `f385183`; break-reverts 38 of 38
    failed as expected and reverted clean.
  - D19 docs: `03-DATA-MODEL.md` v1.7, `MIGRATION-PLAN.md` v1.3, `tenancy.md` v2.2, `pii-map.md`
    v1.8 confirmed, tech debt v1.3 (TD-053 closed, TD-058), change log (Proposed).
- Decisions recorded (Pedram, 2026-11-16): P13 = B; the **live-ai ruling** (`PROCESS.md` §3): the
  walk's Sícala steps against the real service are the evidence; the live-ai group only when
  Sícala's core changes, as the kickoff says.
- Open threads:
  - Push and CI for half 2; then the P2-02 close and `main` by fast-forward.
  - Tech debt TD-054–TD-058; TD-047 → P2-06; twelve rows → the Staging phase.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: Claude's clearance and Pedram's go to push half 2.
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - **Vue scoped CSS compiles only one `:deep()` per selector:** `:deep(.a) + :deep(.b)` leaves
    the second literal and the browser drops the rule; write `:deep(.a + .b)` (G3).
  - **Postgres `jsonb` reorders keys:** compare stored JSON with `toEqual`, not `toBe`.
  - **A geometry check finds what a screenshot hides:** `expectCardFits` caught a 4 px overflow
    that looked fine.
  - **Break-reverts revert with `git checkout`:** commit first, then run them on a clean tree.

### Close — 2026-11-15 (P2-02 half 1 closed; pushed, CI green)
- Active phase: **2 — Slate** (`ACTIVE-PHASE.md`). P2-02 is split: **half 1 (members and externals)
  closed**; half 2 (co-productions, S7–S13) not built: its addendum is written next on the chunk
  branch, and no half 2 code comes before Claude clears it.
- HEAD: `P2-02: half 1 CI run recorded` on `chunk/p2-02-access`, pushed; `main` fast-forwarded to
  it after a green CI run at that exact commit (TD-008). CI green at `c1d0e18`:
  https://github.com/pedram-kh/prodmee-platform/actions/runs/43729056029.
- Review (`P2-02-review.md`): "Half 1 closed — approved"; change log "Landed (half 1)".
- Done: as the previous close (S1–S6, walk fixes, D19 docs for half 1), now pushed and on `main`.
- Open threads:
  - Half 2 addendum (C1 the `partner` role inside S7, bound to the granted project; C2 the grant
    re-read in the write's transaction; C5 archived projects and partnerships; D7 amendments; P16 =
    B; half 1's lessons), then its clearance.
  - Tech debt TD-053 (co-production filter, half 2), TD-054–TD-056, TD-057 (P2-06 at the latest);
    TD-047 → P2-06; twelve rows → the Staging phase.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: Claude reviews the half 2 addendum.
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - **A gate board's last `exit` is not its result:** read every step's `exit=`; the e2e step can
    fail while the board ends on `exit 0` (P2-02's first board).
  - **The e2e suite is near P1-01's per-IP code limit (6 a minute):** `signInByCode` waits out one
    `429`; a new spec should switch company rather than sign in another person.

### Close — 2026-11-15 (P2-02 half 1 reviewed; not pushed)
- Active phase: **2 — Slate** (`ACTIVE-PHASE.md`). P2-02 is split: half 1 (members and externals)
  built, walked and reviewed; half 2 (co-productions, S7–S13) cleared in outline only, not built.
- HEAD: `P2-02: half 1 review and close` on `chunk/p2-02-access`, **not pushed**; `main` and
  `origin/main` at `11c3ae7`. Push held for Claude's clearance and Pedram's go.
- Review (`P2-02-review.md`): approved with conditions by Claude; re-walk by Pedram passed at
  `827c0d6`. Live-ai by Pedram at `827c0d6`: 5 passed, 19 calls, US$0.00188.
- Done:
  - P2-02 half 1 S1–S6: `project_members` (no relation column; `user_id` → `users`); members and
    externals see the projects they are on; externals read-only without notes, budget, origin or
    comments; people added and removed by owners and admins, the person told; four avatars and
    "+N"; the people filter (AND) for everyone; Sícala on the same rule.
  - Walk fixes (`3d3870f`, `ddc9374`): F1 externals marked in the people filter; F3 activity names
    the person; F6 Sícala leaves an external's hidden fields out; R1 `audience()` fails closed; R2
    the notification opens the project; `person.id` typed as a string.
  - Gate board green at `ddc9374`, run at the commit with a clean tree (`P2-02-gate-board-walk.txt`,
    19 of 19); break-reverts 16 (build) + 8 (walk fixes), all failing as expected.
  - D19 docs for half 1: `03-DATA-MODEL.md` v1.6, `tenancy.md` v1.9, `MIGRATION-PLAN.md` v1.2,
    tech debt (TD-053 half closed, TD-057), change log (Proposed).
- Decision recorded (Pedram, 2026-11-15): externals keep the Projects list and get no Board.
- Open threads:
  - Push and CI for half 1, then `main` by fast-forward after a green run at that commit (TD-008).
  - Half 2 (co-productions): its addendum is cleared after half 1 is pushed; no half 2 code before.
  - Tech debt TD-053 (co-production filter, half 2), TD-054–TD-056, TD-057 (Markdown in the Sícala
    panel, P2-06 at the latest); TD-047 → P2-06; twelve rows → the Staging phase.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: Claude's clearance and Pedram's go to push half 1; then half 2's addendum.
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - **Run every gate board at a commit, with a clean tree.** A board on an uncommitted tree shows
    the previous SHA and modified files in its header and is refused. Write it outside the
    repository while it runs, then commit it.
  - **The contract check compares the working tree with the index:** regenerated spec and client
    must be staged (or committed) before it can pass.
  - **Scramble does not narrow a ternary:** `is_string($x) ? ['id' => $x] : null` types the id as
    nullable; build the shape in a method with a typed `@return`.
  - **Break-reverts on uncommitted work restore from a byte copy,** never `git checkout`.
  - **Pest `toHaveKey('k', null)` checks a present null;** `??` treats a null as missing.

### Close — 2026-11-15 (P2-01 closed)
- Active phase: **2 — Slate** (`ACTIVE-PHASE.md`). Six chunks (Pedram, 2026-11-15): P2-01
  projects, board, checklist, comments, links · P2-02 access and co-productions · P2-03 documents,
  cover, auto-fill, Sícala attachments · P2-04 buyers, pitches, shares, showcases · P2-05 depth ·
  P2-06 Sícala's Slate tools. **No staging in phase 2** (decision A14): staging is its own phase,
  started when Pedram says, before phase 5 at the latest.
- HEAD: `P2-01: CI run recorded` on `chunk/p2-01-projects`, pushed; `main` fast-forwarded to it
  after a green CI run at that exact commit (TD-008). CI green at `b2fe66e`: https://github.com/pedram-kh/prodmee-platform/actions/runs/43675890685.
- Walk at `4ee1005` (`P2-01-walk.md`): W1–W22 working, F1–F8 fixed (F6 a defect; F8 phase 1
  behaviour: "Account disabled" on the Team page). Live-ai by Pedram: 5 passed, US$0.00195.
- Done:
  - P2-01 S1–S9: `App\Domain\Slate`; six tables (projects, checklist items, comments, links, the
    company's own formats and genres); the stage move enforced in SQL with a two-process concurrency
    test; the board (drag, keyboard with announcements, the ⋯ Move menu, phone strip), list, project
    page, edit page, create dialog, archive and restore; Settings → formats and genres (C7); Sícala
    `search_projects` and `get_project` with the project on screen; TD-052 closed (both forms).
  - Gate board green at `3fa90ff` (`P2-01-gate-board.txt`); break-reverts BR1–BR22 all failing as
    expected; screenshots in `P2-01-screenshots/`.
  - Found while building: Company settings loaded nothing on a direct load (F1, P1-04 code); the link
    field's `type=url` blocked addresses without a scheme (F2).
- Open threads:
  - P2-01 is closed (review "Closed — approved"). Nothing owed for it.
  - Tech debt TD-053 (people and co-production filters, P2-02), TD-054 (board cap 500), TD-055 (board
    not live), TD-056 (native drag in one e2e context); TD-047 → P2-06; twelve rows → the Staging
    phase.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: P2-02 (project access and co-productions), not started; its kickoff waits for Claude and
  Pedram.
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - **A filtered test run hides its exit code.** `npm run test | grep` showed 182 passed while Vitest
    exited 1 on unhandled errors; read the exit code, or let the gate board run the gate.
  - **A page that checks the company role at mount sees nothing on a direct load:** the company list
    arrives after mount. Load again when the role becomes known (the TD-052 pattern outside the
    console).
  - **Scramble types a nested list only through a resource collection**; `array_map` of arrays
    becomes `unknown[]` in the client.
  - **Postgres `jsonb` reorders keys:** compare activity properties as maps, not ordered arrays.
  - **Laravel's auth guard keeps the first user across requests in one test:** forget the guards
    before a request as another person.
  - **Native drag and drop runs only in the focused headless page;** a second browser context needs
    another way to move (TD-056).
  - **`input type="url"` validates in the browser before the server can normalise.**

### Close — 2026-11-15 (P1-07; phase 1 closed)
- Active phase: **2 — Slate** (`ACTIVE-PHASE.md`, changed 2026-11-15). Phase 1 — Foundation is
  closed (P1-01 to P1-07). Re-read and re-date CLAUDE.md at the start of phase 2.
- HEAD: `P1-07: close phase 1` on `chunk/p1-07-admin`, `main` fast-forwarded to it. CI was green at
  `858ff2b` (https://github.com/pedram-kh/prodmee-platform/actions/runs/43654302667) and is
  re-checked at the close commit and on `main`.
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
  - TD-052 (the console's first page is empty right after the code is accepted): Pedram deferred
    it to P2-01.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: phase 2 (Slate), not started; its first chunk (P2-01) waits for Claude and Pedram. TD-052
  is triggered by P2-01.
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

### Close — 2026-11-13 (P1-04)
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

### Close — 2026-11-13 (P1-03)
- Active phase: 1 — Foundation (chunks P1-01 to P1-07 in `PHASES.md`)
- HEAD: `P1-03: walk and clearance` on `chunk/p1-03-shell`, cleared for push; `main`
  fast-forwards to the chunk tip after a green CI run at that exact commit (TD-008).
- Done:
  - P1-03 S1–S7: tokens, fonts and lint rules; 21 `Pm*` components and the dev-only gallery; the
    app shell and phone drawer; pages restyled; EN/ES validation messages (TD-018 closed);
    Playwright suite and CI job `e2e`.
  - Claude's workflow review F1–F4 fixed (`5e34a0c`); the CI baseline found the e2e API borrowing
    `api/.env`, fixed structurally (`e25b9f9`).
  - Walk fixes F5–F7 (`ee7062c`): the user menu's surface and layer, the `expectOverlay` e2e check,
    `npm run e2e:dev`.
  - Break-reverts BR1–BR22; CI proof (P12): baseline all five jobs green, BR3 makes `e2e` red;
    scratch branches deleted.
- Open threads:
  - Walk passed 2026-11-13 (`P1-03-walk.md`): the first walk failed W3 (F5, fixed in `ee7062c`);
    the re-walk passed W3 and W7. Claude cleared the push. Chunk-branch CI green at `f94761c`:
    https://github.com/pedram-kh/prodmee-platform/actions/runs/43335654023.
  - Tech debt TD-023 (e2e Chromium only), TD-024 (EP and Crew styles), TD-025 (the switcher's
    "—": a "Choose a company" prompt, trigger P1-04); TD-011, TD-012 to
    TD-017, TD-019 to TD-022 unchanged.
  - Earlier open questions: data model Q1–Q6, migration M1–M6, error tracking, domain.
- Next: P1-04 (not started).
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - **A green local run proves nothing about an environment it silently borrowed.** The first e2e
    runs passed locally only because Laravel filled unset settings from `api/.env`; CI had no such
    file and failed. Test runners point `PRODMEE_ENVIRONMENT_FILE` at `tests/environment.empty`, and
    the e2e seed asserts it.
  - **A screenshot only shows what was opened.** No test or screenshot ever opened the user menu,
    and jsdom applies no component CSS, so a menu with no surface passed every gate (F5). Every
    overlay is now opened in e2e and checked with `expectOverlay`; walk the dev server too.
  - Scoped styles do not reach a Reka popper's content: Vue puts the scope attribute on Reka's
    positioning wrapper. Teleported layers also need a z-index above every other layer they can
    open from (the phone drawer).
  - A break-revert that passes means the test is weaker than its claim (BR4: Reka loops Tab even
    when not modal; BR5: jsdom closes a dialog on Escape regardless). Prove keyboard behaviour in a
    real browser.
  - Prettier reformats files, so scripted string replacements miss; read the file and use exact
    edits.
  - Playwright `browser.newContext()` inherits the project's `storageState`; pass an empty one for
    a second person. `testIdAttribute` must match `data-test`.
  - Vite inlines small fonts as `data:` URIs, which the CSP blocks; `assetsInlineLimit` refuses
    fonts and `smoke-web.sh` checks.
  - A static page title is ready before the data: wait for the page's own API response, not the
    heading.
  - Vue's slot fallback leaves an empty text node, so `:empty` never matches; compute emptiness.
  - Run Larastan as `composer analyse`; the contract check compares with the git index (stage
    regenerated files); in zsh an unquoted `$var` is not word-split.

### Close — 2026-11-12 (P1-02)
- Active phase: 1 — Foundation (chunks P1-01 to P1-07 in `PHASES.md`)
- HEAD: `P1-02: walk and clearance` on `chunk/p1-02-companies`, cleared for push; `main`
  fast-forwards to the chunk tip after a green CI run at that exact commit (TD-008).
- Done:
  - P1-02 S1–S8: companies, memberships and roles, invitations (C1 inviter re-check, C2
    no-referrer), switcher, members and accept pages, `company:create`, `WEB_URL`.
  - Fail-closed tenancy (`App\Support\Tenancy`) with tenancy.md setters S1–S4 and rows X9–X11
    enforced by arch tests.
  - Break-reverts BR1–BR27. End-to-end runs EN/ES on desktop and phone (three browser profiles).
  - Claude's review F1 fixed: `CompanyBuilder` guards every write path of a company-owned model.
- Open threads:
  - Claude's review (F1 fixed in `9234ca3`); Pedram's walk passed W1–W6 (`P1-02-walk.md`); push
    cleared 2026-11-12. Chunk-branch CI green at `f3b92e3`: https://github.com/pedram-kh/prodmee-platform/actions/runs/43281801411.
  - **C4:** the two-connection lock test (`tests/Feature/Concurrency/OwnerLockTest.php`) passed on
    GitHub (1.39 s). If it ever turns flaky, stop and report; never loosen it.
  - Tech debt TD-011 (widened) and TD-019 to TD-022 (RLS, `mail.outbound`, `user:disable` and the
    last owner, leaving a company); TD-012 to TD-018 from P1-01.
  - Earlier open questions: data model Q1–Q6, migration M1–M6, error tracking, domain.
- Next: P1-03 — app shell and design system.
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - Run Larastan as `composer analyse`; without `--memory-limit` it can die silently.
  - `php artisan serve` passes only allowlisted environment variables, so the server reads
    `api/.env`.
  - Scramble's export crashes without a reachable database; its warnings break `--stdout` JSON
    (annotate resources whose resource is not a model with `@property-read`).
  - Limits and single-use rules are enforced inside SQL and tested by changing the database under the
    code (P1-01 F1); a guard across rows needs a lock, proven with a second connection.
  - Within one test the auth guard keeps the first request's user: `signedInHeaders()` forgets it.
  - Pest helper functions belong in `tests/Helpers.php`; a helper defined in another test file makes
    a test pass only by load order. Run each test file alone before trusting it.
  - The contract check compares with the git index: stage regenerated files (all of `api/openapi`).
  - In zsh an unquoted `$var` is not word-split.
  - A model hook is not a wall — check every write path, not only save() (review F1: bulk inserts,
    builder updates and quiet saves skipped `BelongsToCompany`'s hooks).

### Close — 2026-11-12 (P1-01)
- Active phase: 1 — Foundation (chunks P1-01 to P1-07 in `PHASES.md`)
- HEAD: `P1-01: walk and clearance` on `chunk/p1-01-login`, cleared for push; `main` fast-forwards
  to the chunk tip after a green CI run at that exact commit (TD-008).
- Done:
  - P1-01: accounts, email-code sign-in, tokens, `me`, `user:create` and `user:disable`; the error
    envelope; CORS; the public-route allowlist; domain boundaries; the PII coverage test.
  - Web login, guard and home, with the CSP in the build.
  - Break-reverts BR1–BR19 (BR19: review fix F1). End-to-end runs EN/ES on desktop and phone against
    the production build.
  - Claude's review (F1 fixed in `9fec72a`); Pedram's walk passed W1–W5 (`P1-01-walk.md`); push
    cleared 2026-11-12. Chunk-branch CI green at `743d3d3`: https://github.com/pedram-kh/prodmee-platform/actions/runs/43195178948.
- Open threads:
  - Tech debt TD-011 to TD-018 (login events, token storage, CSP header, code-burning, device list,
    `last_used_at`, verify timing, field messages).
  - Earlier open questions: data model Q1–Q6, migration M1–M6, error tracking, domain (M4 also
    drives TD-012).
- Next: P1-02 — companies, roles, invitations, switcher, tenancy.
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - Run Larastan as `composer analyse`; without `--memory-limit` it can die silently.
  - `php artisan serve` passes only allowlisted environment variables, so the server reads
    `api/.env`.
  - Scramble's export crashes without a reachable database.
  - OpenAPI has one response per status; merge domain errors with `#[ApiErrors]`.
  - Node 26's global `localStorage` shadows jsdom's (see `src/test/setup.ts`).
  - Quote Pest `--filter` values in scripts, or the runner errors instead of failing.
  - Limits and single-use rules must be enforced inside the SQL statement, and tested by changing the
    database under the code (review F1: the attempt limit read a stale count).

### Close — 2026-11-12 (P0-03)
- Active phase: **1 — Foundation** (phase 0 closed 2026-11-12, `ACTIVE-PHASE.md`)
- HEAD: `main` = `origin/main` at the `P0-03: CI run recorded` commit (fast-forwarded from
  `chunk/p0-03-image` after a green run at that commit).
- Done:
  - P0-03 S1–S7: the API boots without dev packages (the P0-02 defect is fixed); database and Redis
    timeouts; `/api/v1/live` (TD-003 closed); the production image and entrypoint; both smoke
    scripts; CI job `image`.
  - CI proven on a deleted scratch branch: RR0 all green, RR1 `image` red (run URLs in
    `P0-03-review.md`).
  - Decision A13: no AWS until the Staging chunk at the end of phase 2.
- Open threads:
  - P0-03 closed: cleared (no walk ruled), chunk branch green, `main` fast-forwarded after green.
  - Before the Staging chunk: open the AWS account a few weeks ahead; SES approval takes days
    (`services.md`).
  - Earlier open questions: `03-DATA-MODEL.md` Q1–Q6, `MIGRATION-PLAN.md` M1–M6, error tracking
    vendor, domain.
- Next: phase 1 — Foundation (the first chunk is planned by Claude).
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - A config file must never reference a dev-only class: Laravel loads all config at boot. The `image`
    job catches it.
  - The FrankenPHP base declares a `HEALTHCHECK` on Caddy's admin port; ours is `NONE`.
  - Smoke checks that expect a refusal must not block on a container that starts instead.
  - Laravel's Postgres DSN has no `connect_timeout`; use `PDO::ATTR_TIMEOUT`.
  - macOS ships bash 3.2 (no `mapfile`).

### Close — 2026-11-12 (P0-02)
- Active phase: 0 — Setup
- HEAD: `main` = `origin/main` at the `P0-02: CI run recorded` commit (fast-forwarded from
  `chunk/p0-02-ci` after a green run at that commit).
- Done:
  - P0-02 S1–S7: SeaweedFS (TD-002 closed), `engine-strict` with `npm ci`, the Scramble spec,
    the Orval client (TD-001 closed), and `ci.yml` with jobs `api`, `web` and `contract`.
  - CI proven on a deleted scratch branch: RR0 green, RR1 api red, RR2 contract red (run URLs in
    `P0-02-review.md`).
- Open threads:
  - P0-02 closed: walk passed (`P0-02-walk.md`), chunk branch green (https://github.com/pedram-kh/prodmee-platform/actions/runs/43126034480), `main` fast-forwarded
    after green.
  - Pedram: enable SHA-pinned actions (P4). Optionally remove the `prodmee_minio-data` volume.
  - Earlier open questions: `03-DATA-MODEL.md` Q1–Q6, `MIGRATION-PLAN.md` M1–M6, error tracking
    vendor, domain.
- Next: P0-03 — Terraform for staging (TD-003 liveness route, TD-004 health hardening, TD-007 bucket
  CORS).
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - Scramble documents what it can infer. Runtime status codes and loop-built arrays come out wrong;
    `OpenApiTest` checks the shape.
  - Scramble passes servers through `url()`; we set a relative `/api/v1` with a document transformer.
  - Scramble adds a dev-tools route when `APP_DEBUG` is on; it is disabled and `RoutesTest` boots with
    debug on.
  - `openapi-typescript` does not install with TypeScript 6.
  - SeaweedFS reflects any CORS origin unless a bucket rule exists.
  - Concurrency cancels superseded branch runs, so wait for each run before the next push to the same
    branch.

### Close — 2026-11-11 (P0-01)
- Active phase: 0 — Setup
- HEAD: `P0-01: walk and clearance` on `main`, pushed; `main` = `origin/main`
  (feature `20c7189`, docs `62b6de4`, review fixes `0ca173d`).
- Done:
  - P0-00 foundation docs (`b4c7705`).
  - P0-01 inventory and plan (`4eb2b00`), then the build: local stack, empty API with
    `/api/v1/health`, empty web app with an EN/ES health page, all local gates green. Break-reverts
    BR1–BR7 logged.
- Open threads:
  - P0-01 closed: accepted with fixes, walk W1–W4 passed (`P0-01-walk.md`), pushed after Claude's
    clearance. No CI run exists yet (P0-02).
  - P0-02 first sub-step: switch the S3 stand-in to SeaweedFS after testing it (TD-002).
  - Earlier open questions: `03-DATA-MODEL.md` §15 (now Q1–Q6) and `MIGRATION-PLAN.md` §8 (now
    M1–M6), error tracking vendor, domain.
- Next: P0-02 — CI on GitHub Actions (backend tests on Postgres, Larastan, Pint, web gates, i18n
  parity, and the generated API client with its up-to-date gate).
- Owed deploy steps: none (no environment yet)
- Traps learned:
  - Laravel 13's skeleton ships `CLAUDE.md`/`AGENTS.md` with agent instructions (Boost). Removed;
    do not follow.
  - `laravel/pao` (a Laravel 13 skeleton default) turns tool output into JSON for agents. Removed in
    the P0-01 review fixes. Pint's own PHAR still prints one JSON line; that is expected.
  - `docker compose up -d --wait` exits 1 because of the one-shot `minio-init`. Use `up -d`, or plan
    around it in CI.
  - The official MinIO images are gone (TD-002).
  - Break-reverts: mutate the code path the test actually takes. BR1's first mutation sat after the
    line that throws.

### Close — 2026-11-11 (P0-00)
- Active phase: 0 — Setup
- HEAD: no repository yet
- Done: foundation documents written and uploaded to the Project
- Open threads: Pedram reviews the docs; open questions in `03-DATA-MODEL.md` §15 and
  `MIGRATION-PLAN.md` §8 (defaults apply if not ruled); error tracking vendor; domain
- Next: P0-01 — create the repository and local stack (first Claude Code session)
- Owed deploy steps: none
- Traps learned: none yet

### Previous close — 2026-11-25 (CH-001 landed; CI green; `main` next)
- Phase 2 closed; `main` = `origin/main` = `39f085e`. The next phase (Staging or phase 3) waits for
  Pedram.
- **CH-001** (the design system, Mode B) on `chunk/ch-001-design-system` from `39f085e`: parts 0–5,
  Pedram's look (to `0ffe6d5`), then Claude's prompt "CH-001 — Icon hover, final polish and push
  clearance": `df8a474` (icon hover and press), `4d421fd` (Post Soft; one filled primary per page),
  `263b82a` (old red-capitals titles take the H4 title), `85f1681` (the phone's stage bar fades;
  `edgeFade.ts`), `5f5a024` (§11 stage → phase), the docs commit `961e9cc`, then this close. Pushed on Pedram's "go".
- Review: `CH-001-review.md` §10; break-reverts `CH-001-polish-break-reverts.md`. Board 19 of 19 at
  `5f5a024`, both language orders.
- Open threads:
  - Pedram's "go" (2026-11-25): close `788f301` pushed, CI green (https://github.com/pedram-kh/prodmee-platform/actions/runs/45708323457);
    "CH-001: CI green and close" pushed; `main` fast-forwarded to it once CI is green at it.
  - After CH-001 is pushed: CH-002 (TD-074), its own change with a short plan. Not started.
  - Tech debt TD-006, TD-054–TD-056, TD-058, TD-060, TD-062–TD-068, TD-071, TD-072, TD-074,
    TD-075; TD-035 open.
- Owed deploy steps: none (no environment yet).
- Traps learned:
  - **No e2e spec opens `/_gallery`:** it exists only on the dev server; gallery changes are seen
    there, not in the suite's screenshots.
