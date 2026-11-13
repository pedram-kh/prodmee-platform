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

### Previous close — 2026-11-12 (P1-02)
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
