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

### Close — 2026-11-15 (P2-01: re-walk passed, review approved with conditions, awaiting push clearance)
- Active phase: **2 — Slate** (`ACTIVE-PHASE.md`). Six chunks (Pedram, 2026-11-15): P2-01
  projects, board, checklist, comments, links · P2-02 access and co-productions · P2-03 documents,
  cover, auto-fill, Sícala attachments · P2-04 buyers, pitches, shares, showcases · P2-05 depth ·
  P2-06 Sícala's Slate tools. **No staging in phase 2** (decision A14): staging is its own phase,
  started when Pedram says, before phase 5 at the latest.
- HEAD: `P2-01: review and close` on `chunk/p2-01-projects` (16 ahead of `origin/main`), **not
  pushed**; `main` = `origin/main` = `22415ba`. Re-walk passed, review approved with conditions,
  awaiting push clearance (Claude) and Pedram's go; then CI green at the pushed commit and `main`
  fast-forwarded (TD-008).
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
  - Push clearance for P2-01 (Claude) and Pedram's go; then the CI run URL in the review.
  - Tech debt TD-053 (people and co-production filters, P2-02), TD-054 (board cap 500), TD-055 (board
    not live), TD-056 (native drag in one e2e context); TD-047 → P2-06; twelve rows → the Staging
    phase.
  - Earlier open questions: data model Q1–Q3, Q5; migration M1–M6, error tracking, domain.
- Next: after P2-01 is cleared and pushed (CI green at the pushed commit), P2-02.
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

### Previous close — 2026-11-15 (P1-07; phase 1 closed)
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

