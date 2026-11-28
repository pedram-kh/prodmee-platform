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

1. **The two in-place changes are not applied yet** (the deploy role's tag-on-create, TD-027's rule):
   one saved plan, its own "go"; the first deploy waits for it.
2. A seed run on staging needs the worker running (covers are processed by it); the deploy starts it
   first.
3. `staging:smoke-auth` signs a token for a seed account (Olivia) for five minutes, inside a task; it
   is recorded like any sign-in token while it exists.

_Provenance: drafted by Claude Code_
