# Standards

Status: v1.1 · 2026-12-05 (§4.9 main moves only through the guard; §5.7 a security update moves the smallest set) · v1 · 2026-11-11 · Owner: Claude (CTO)

Numbered, binding rules. A rule is binding when it is listed here, cited in a merged review, and
enforced by a test, a CI gate or a code pattern. New rules are added with their origin. Rules seeded
from Catalyst say so.

---

## §1 Process

- **§1.1 Read before you write.** Every Mode A change starts with a read-only inventory citing
  `path:line`, then a plan that is cleared before any code. (Catalyst)
- **§1.2 Files beat chat.** Counts, lists and pass/fail claims come from review files and logs, never
  from a chat summary. (Catalyst)
- **§1.3 Nobody grades their own work.** Claude Code builds; Claude reviews from files; Pedram decides.
  (Catalyst)
- **§1.4 Plans explain themselves.** Every plan opens with "What we are building and why"
  (`PROCESS.md` §4). (Prodmee, 2026-11-11)
- **§1.5 Decisions state their intent.** Each kickoff decision says what it is for, so the mechanism can
  adapt without a new round if the code differs. (Catalyst §5.32)
- **§1.6 Docs move with the build.** Any change that alters behaviour updates the spec, the change log
  and, if relevant, the tech-debt and flag registries in the same push. (Catalyst)
- **§1.7 Closed reviews are history.** Later findings go in a dated "Post-close addendum". (Catalyst)
- **§1.8 Honest limits are written down** ("not tested on Safari", "engineering review is not legal
  review"). (Catalyst)

## §2 Data safety

- **§2.1 The alarm rule.** Every kickoff, plan and review states PROD-DATA RISK: NONE affirmatively,
  or names every operation that modifies, deletes, migrates or backfills existing rows, in plain words.
  An undeclared risk found mid-build stops the build. (Catalyst §5.40)
- **§2.2 Migrations change structure only.** A migration may create, alter or drop structure; it never
  writes a row. No backfills, no exceptions. (Catalyst §5.40)
- **§2.3 Data changes are commands.** Every data change (backfill, import, repair) is an artisan command:
  idempotent, `--dry-run`, `--limit`, a count summary. Dry-run counts are read and reported before the
  real run; both go in the deploy log. (Catalyst)
- **§2.4 Additive first.** New columns are nullable or defaulted. Renames go expand, migrate, contract.
  `down()` is honest or says what it cannot restore. (Catalyst)
- **§2.5 No casual deletion.** User content is soft-deleted. Any path that removes rows has a test
  proving it cannot remove more than intended. (Catalyst §5.34)
- **§2.6 Snapshot first.** A verified, same-day snapshot before any deploy with migrations or commands;
  its ID in the deploy log before migrating. (Catalyst)
- **§2.7 Flags default off.** Outbound email, AI image generation, vendor integrations and open sign-up
  ship dark. Turning one on is a separate, logged act with a read-back. (Catalyst)
- **§2.8 Secrets are never edited by tooling.** Install and build steps never touch `.env` or Secrets
  Manager; fingerprint `APP_KEY` before and after every deploy. (Catalyst AH-067)
- **§2.9 New tables get grants.** Every deploy with new tables checks the application's database role
  can use them. (Catalyst)
- **§2.10 Only test databases are wiped, and tests use only test databases.** The test databases
  are `prodmee_test`, `prodmee_smoke` and `prodmee_e2e`, and `prodmee_rehearsal` (LEGACY-01: the import's
  local rehearsal, resettable; no test uses it). With `APP_ENV=testing` the application
  refuses to boot against any other database. `migrate:fresh`, `migrate:refresh`, `migrate:reset`
  and `db:wipe` refuse any other database in every environment, including the developer's. The list
  is a constant in `app/Support/Database/TestDatabases.php`, not configuration. Enforced by
  `TestDatabaseGuardTest`. (P1-06 review F1, after an artisan command run with `--env=testing`
  reached the developer's database a second time)

## §3 Tenancy and access

- **§3.1 Fail closed.** Company-owned models use the `BelongsToCompany` scope. A query without a current
  company throws. Never use `withoutGlobalScopes()` outside a named cross-tenant route. (Prodmee)
- **§3.2 Every cross-tenant route is listed** in `docs/security/tenancy.md` and has a test. (Prodmee)
- **§3.3 Policies everywhere.** Every controller action and every Sícala tool authorizes through a
  policy. No role checks inline in controllers. (Prodmee)
- **§3.4 Negative cases.** For each gate, a set of "eligible in every way but one" tests, including
  "same user, other company". (Catalyst §5.34)
- **§3.5 Sícala acts as the user.** A tool runs with the current user's permissions and company, never
  more. Destructive or outward-facing tools require confirmation in the UI. (Prodmee)
- **§3.6 Files by policy.** Download URLs are presigned per request after a policy check; S3 keys are
  never sent to the browser as permanent links. (Prodmee)

## §4 Testing and gates

- **§4.1 Break-revert.** For every security gate and load-bearing claim: change the code to break it,
  watch the right test fail, revert, confirm a clean diff. The log is kept verbatim. Use a reliable tool
  for the mutation. (Catalyst §5.35)
- **§4.2 Tests run on Postgres,** locally and in CI, from phase 0. (Catalyst lesson AH-119)
- **§4.3 Full gate board before every push:** backend tests, static analysis without path filters,
  frontend typecheck, lint, formatting, translation key parity, OpenAPI client up to date, and the
  end-to-end suite when a covered screen changed. (Catalyst)
- **§4.4 CI green at the pushed commit,** cited by run URL. A red commit reopens the chunk. (Catalyst §5.41)
- **§4.5 Real mail rendering in tests;** fakes only for sending. (Catalyst §5.3)
- **§4.6 Architecture tests** for rules the type system cannot enforce (for example "only the Sicala
  domain calls the Anthropic client", "migrations contain no inserts or updates"). (Catalyst §5.1)
- **§4.7 Translations complete at merge:** every new key in every active locale with a real
  translation. (Catalyst)
- **§4.8 AI calls are faked in tests** behind an interface; one opt-in smoke test hits the real API.
  (Prodmee)
- **§4.9 `main` moves only through `scripts/fast-forward-main.sh <full SHA>`.** It asks GitHub for the
  newest CI run at that exact commit and refuses anything but a completed run that concluded
  `success` (failure, cancelled, running or no run: refused), and anything that is not a fast-forward
  of `origin/main`. Never `git push origin <sha>:refs/heads/main` by hand. (Prodmee, 2026-12-05: on
  2026-12-04 `main` was moved onto `a2aff0e` whose CI run had failed.)

## §5 Code and repository

- **§5.1 Domain boundaries.** A domain reads another domain's data only through that domain's service
  classes, never its tables or models directly. (Prodmee)
- **§5.2 Thin controllers.** Validation in form requests, logic in domain services or actions, output in
  API resources. (Prodmee)
- **§5.3 Generated API client.** The frontend calls the API only through the client generated from the
  OpenAPI spec. (Prodmee)
- **§5.4 Kebab-case file names, no spaces;** one number per chunk, no suffixes. (Catalyst lessons)
- **§5.5 Personal data registered.** A new column holding personal data is added to
  `docs/security/pii-map.md`; a test fails on unregistered user-linked columns. (Catalyst)
- **§5.6 File-size caps for docs:** no doc over 100 KB; split or archive older content. (Catalyst lesson)
- **§5.7 A security update moves the smallest set of packages that fixes the advisory.** Try the named
  package alone first (`composer update vendor/package`, `npm update package`); widen
  (`--with-dependencies`, a parent package) only when the resolver requires it, and say why in the
  review, with the from → to table of every package that moved. (Pedram, 2026-12-05; CH-004's ruling
  was the smallest change.)
