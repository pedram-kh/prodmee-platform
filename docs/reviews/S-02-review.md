# S-02 First deploy — review

Status: Code built; the first deploy follows after `main` moves · Branch `chunk/staging-02` from
`4be021f` · Mode A · Pedram's prompt "S-01 CLOSE-OUT, THEN S-02 FIRST DEPLOY" is the cleared plan ·
Not pushed.

PROD-DATA RISK: NONE. Staging only: an empty database receives the schema and fictional seed data.
Old production (content.prodmee) is not touched; nothing prepares production.

## What we are building and why

Staging exists but runs nothing. S-02 puts the current `main` on it (the deploy workflow written in
S-01), fills it with fictional data Pedram can sign in to (the fixed code, R4), and proves the
staging-only rows (TD-007, TD-013, TD-027) on the real environment.

### Prototype coverage

| Feature | Coverage | As built |
|---|---|---|
| `staging:seed` | Not in the prototype | A command; fictional data through the domains' own commands and actions |
| `staging:smoke-auth` | Not in the prototype | The deploy's authenticated check (C1) |
| Incoming uploads under `incoming/` | Not in the prototype | Storage layout for TD-027's lifecycle rule |

## What shipped

- **`staging:seed`** (`api/app/Console/Commands/StagingSeedCommand.php`): two companies (Lumen Pictures,
  Northlight Studio); eight people (owner, admin, three members, an external; Northlight's owner and a
  member); the Lumen committee (three); ten projects over all eight stages, each with a cover through
  the real upload path (a presigned POST, confirm, the worker); one co-production (Night Ferry, with
  Northlight, edit, accepted); one pipeline midway (Copper Sky at Quadrant analysis: intake, two
  approvers, both stages passed); one showcase (three projects). Every write goes through the domains'
  commands (`user:create`, `company:create`, `company:add-member`) and actions; reads use the models
  inside the company (`runAs`), never `withoutGlobalScopes()`. Refuses unless `APP_ENV=staging`;
  `--dry-run` writes nothing; a second run creates nothing. No platform admin, no enrolment (R6d). Only
  `@example.test`.
- **`staging:smoke-auth`** (C1): inside a one-off task, a five-minute token for a seed account; `GET
  /api/v1/me` (Authorization) and `GET /api/v1/projects` (Authorization and X-Company) through the
  CloudFront address, twice each; 200 and never a cache hit; the token deleted; nothing but status codes
  and `X-Cache` printed. SKIP before the seed exists.
- **The deploy** (`deploy-staging.yml`): `sicala:prices` after `migrate` (idempotent; CLAUDE.md §7);
  `staging:smoke-auth` among the smoke checks.
- **TD-027:** incoming uploads now live under one prefix, `incoming/<key>` (was `<key>/incoming`;
  `StoredFile::incomingKey()`, and `files:check-worker`'s probe), so a bucket lifecycle rule can expire
  the abandoned ones; the rule (`abandoned-incoming-uploads`, 1 day) is written in Terraform and its
  plan saved: **it needs Pedram's "go"** (R3).

Placement: both commands sit in `app/Console/Commands`, outside `app/Domain`, because a seed spans every
domain (as Laravel's own seeders do); they call each domain's actions rather than writing rows.

## Tests and break-reverts

- `tests/Feature/Platform/StagingSeedTest.php` (6): refuses in testing, local and production; the dry
  run writes nothing and shows 8 accounts, 2 companies, 10 projects; the real run's table and data
  exactly (8, 2, 8, 3, 10, 9, 10, 10, 1, 1, 1; all eight stages; every cover ready; the co-production
  active; the pipeline at Quadrant; one showcase); a second run and a dry run after it create nothing;
  only `@example.test`, no platform admin, no enrolment.
- `tests/Feature/Platform/StagingSmokeAuthTest.php` (7): staging only; SKIP before the seed; a 200 that is
  not a hit passes, the token in Authorization, X-Company sent, the token never printed and deleted; a
  hit, a 401 or a 403 fails; `--origin` must be https.
- `FilesTest`: the upload key is now `incoming/<s3_key>` (a rule change, not to pass).
- Break-reverts: six, all caught (`S-02-break-reverts.md`).

## Found while building

0. **The deploy role could not tag on create** (found reviewing the workflow before the first run):
   ECS checks `ecs:TagResource` when `RegisterTaskDefinition` carries tags and `RunTask` propagates them;
   the S-01 role lacked it, so the first deploy would have failed at "Register the task definitions".
   Added in `iam.tf` (`TagOnCreate`: only our task definitions and tasks, only on those two creates).
   With TD-027's rule, one saved plan: `~/.prodmee-staging/s02.tfplan`, 0 to add, 2 to change in place
   (the deploy role's policy; the files bucket's lifecycle rules), 0 to destroy, tag check PASS. **It
   needs Pedram's "go" before the first deploy.**

1. The seed's first draft used `withoutGlobalScopes()` for a membership check (forbidden outside the
   routes in `tenancy.md`): it now asks inside the company.
2. A sub-command run through `Artisan::call` replaced the seed's own output, and the counts were not
   reset between runs in one process: sub-commands now run through `callSilently`, the counts reset at
   the start.
3. The test first sat in `tests/Feature`, which `RefreshDatabase` does not cover: its first run left
   rows in `prodmee_test` (the test database, never the dev one) until the next `migrate:fresh`; it
   now sits in `tests/Feature/Platform`.

## Deviations and honest limits

1. **Applied before `main` moved (deviation, Pedram's ruling "S-02 — GO NOW ON THE SAVED PLAN",
   2026-11-28):** the saved plan at `cd4c1e6` (0 to add, 2 to change in place: the deploy role's
   `TagOnCreate`; the files bucket's `abandoned-incoming-uploads` rule), applied without waiting for the
   gate board or CI. Before it: the caller identity `049681810267`; a fresh plan identical to the saved
   one. Result: "Apply complete! Resources: 0 added, 2 changed, 0 destroyed."; then `terraform plan`
   "No changes"; the bucket lists `abandoned-incoming-uploads Enabled incoming/ 1` and
   `old-versions-and-unfinished-uploads Enabled`. If the S-02 commits change before `main`, re-plan
   after `main` moves.
2. A seed run on staging needs the worker running (covers are processed by it); the deploy starts it
   first.
3. `staging:smoke-auth` signs a token for a seed account (Olivia) for five minutes, inside a task; it
   is recorded like any sign-in token while it exists.

## The first deploy (2026-11-28)

1. Run 46101771406 failed its first check: `git fetch origin main` needs credentials the checkout does
   not keep (private repository). Fixed under W1 in `ad35c84` (GitHub's compare API: "ahead" or
   "identical", anything else fails); one commit, actionlint, CI once, `main` fast-forwarded (a
   recorded deviation from the two-commit close, Pedram's rule W1).
2. Run 46141610413 passed that check and failed to assume the deploy role: the repository uses
   **GitHub's immutable OIDC subject** (`gh api repos/<repo>/actions/oidc/customization/sub`:
   `use_immutable_subject: true`, prefix `repo:pedram-kh@104519025/prodmee-platform@1454542509`);
   CloudTrail's twelve refused `AssumeRoleWithWebIdentity` events show the token's subject exactly as
   `repo:pedram-kh@104519025/prodmee-platform@1454542509:environment:staging`, while the S-01 roles
   trusted `repo:pedram-kh/prodmee-platform:…`. Fixed on Pedram's "go" (IAM: W3): both roles'
   `…:sub` condition, still `StringEquals`, one value each, the `aud` condition unchanged; one commit
   (the same one-commit path, a recorded deviation). **Any future role for this repository must use
   the immutable form** (runbook).

## APP_KEY (the first seed)

The first real seed run stopped at the co-production (`Unsupported cipher or incorrect key length`): the
secret's `APP_KEY` was not in a form Laravel's encrypter accepts, and no read-only smoke check had
touched encryption. Pedram re-entered it; the services were restarted (same image) and health was ok.
From the code: nothing the partial run stored depends on `APP_KEY` (the encrypted columns are second-factor
secrets, partner codes, share and showcase tokens and company AI keys; the HMACs are email and code
HMACs, partner-code HMACs and invitations: none was written; the partner code failed before its row was
built), so the seed was finished, not reset: the second run created the co-production, the pipeline and
the showcase; the third created nothing. **`app:check-key`** now runs in the deploy after `migrate`
(encrypt, decrypt, HMAC; never printed), so a bad key stops the deploy before the services move
(`CheckKeyTest`, BR7).

## Final gate board and close

Full board **19 of 19** at `cd4c1e6` with a clean tree (`S-02-final-gate-board.txt`): API 1336 passed,
web 419, e2e on the build 61 passed (11 skipped) and on the dev server 61 passed, and the rest. The
swapped language order, e2e on the production build only: 61 passed, 11 skipped
(`S-02-final-gate-board-swapped-e2e.txt`). Pushed; CI and "S-02: CI green and close" follow; then the
first deploy.

CI green at `46dee55`, all six jobs: https://github.com/pedram-kh/prodmee-platform/actions/runs/46097881470 (e2e 24m53s, image 5m59s, api 5m44s, web 3m25s,
contract 1m27s, terraform 36s). `main` is fast-forwarded to "S-02: CI green and close" after CI is
green at it; then the first deploy.

## The key check's board and close

Full board **19 of 19** at `cd97563` (`S-02-key-check-gate-board.txt`): API 1341 passed, web 419, e2e on
the build 61 and on the dev server 61; swapped order on the build 61 passed, 11 skipped
(`S-02-key-check-gate-board-swapped-e2e.txt`). Pushed; CI and "CI green and close" follow.

CI green at `2faccc4`, all six jobs: https://github.com/pedram-kh/prodmee-platform/actions/runs/46154926495 (e2e 26m21s, image 4m56s, web 4m38s, api 4m19s,
contract 1m50s, terraform 37s). `main` is fast-forwarded to "S-02: CI green and close (key check)" after
CI is green at it. The next deploy runs `app:check-key` (`main`'s workflow).

_Provenance: drafted by Claude Code_
