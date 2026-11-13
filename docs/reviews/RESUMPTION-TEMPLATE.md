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

### Previous close — 2026-11-13 (P1-03)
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
