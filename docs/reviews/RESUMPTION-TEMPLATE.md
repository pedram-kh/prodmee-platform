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

### Close — 2026-11-30, late (CH-007 deployed with ruling B; CH-008 groups and CH-009 built)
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

