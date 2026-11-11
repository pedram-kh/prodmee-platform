# P0-01 break-reverts

Status: Open · 2026-11-11 · Author: Claude Code · Tip at time of run: feature tree staged on
`chunk/p0-01-repo-skeleton`, committed afterwards as `20c7189` (unchanged since the run)

Method (STANDARDS §4.1): each mutation is made with a small Python helper that replaces one exact
string and asserts it occurs exactly once. The mutation runs with the target test, the file is
restored with `git checkout --` (or the added file is deleted), and the clean diff is shown. The log
below is the raw terminal capture. Every `$` line is the exact command that ran.

## Summary

| # | Claim protected | Mutation | Expected failure | Result |
|---|---|---|---|---|
| BR1 | A database failure is reported as failing | `DatabaseCheck` returns `true` from its `catch` | `health reports the database as failing…` | **Failed as expected** (2nd attempt). Clean diff after revert |
| BR2 | The response never leaks hosts or errors | Controller adds `debug: host:port` to the body | `health never leaks exception messages or hosts` | **Failed as expected** (2nd attempt). Clean diff after revert |
| BR3 | Tests run on Postgres (A11) | `DB_CONNECTION=sqlite` in `phpunit.xml` | `tests run on postgres` | **Failed as expected**. Clean diff after revert |
| BR4 | Migrations never write rows (§2.2) | New migration with `DB::table('x')->insert([])` | `migrations contain no row writes` | **Failed as expected**. File removed; `git status` back to staged-only |
| BR5 | Translation parity (§4.7) | Key `health.loading` removed from `es.json` | `npm run i18n:check` exits 1 | **Failed as expected** (2nd attempt). Clean diff after revert |
| BR6 (extra) | Every template string goes through i18n | Hard-coded `System status` in the template | ESLint `vue/no-bare-strings-in-template` | **Failed as expected**. Lint clean after revert |
| BR7 (extra) | Network calls only through `src/api/` | `fetch(...)` inside `HealthPage.vue` | ESLint `no-restricted-globals` | **Failed as expected**. Lint clean after revert |

## Honest notes on the first attempts

These are kept in the log as they happened.

- **BR1, first attempt: the mutation did not break the gate.** I replaced the success comparison
  with `return true;`. Against an unreachable database, `scalar()` throws before that line runs, so
  the check still returned failing through its `catch`. The test passed, correctly, because the
  mutation did not produce "always ok". The second attempt mutates the `catch` itself, and the test
  fails.
- **BR2, first attempt: the test failed for a weaker reason.** The mutation wrapped the result in a
  string carrying the exception message. That also changed the status from 503 to 200, so the test
  failed on the status assertion before reaching the leak assertions. The second attempt adds a
  direct leak (`debug: "127.0.0.1:1"`), and the exact-JSON assertion catches it.
- **BR5, first attempt: the test failed for the wrong reason.** Removing the *last* key left a
  trailing comma, so `i18n:check` failed on a JSON parse error, not on parity. The second attempt
  removes a middle key and the checker reports `es: missing key "health.loading"`.
- **`exit=` lines before "pipefail on":** in the first block, `exit=` is the exit code of the trailing
  `head`/`tail`/`grep` in the pipe, not of Pest. The pass or fail result is the Pest output printed
  above each line. From the BR2 second attempt on, `pipefail` is set and `exit=` is the command's own
  exit code.

## Raw log

```text
## BR1 — DatabaseCheck always returns ok
$ mut api/app/Support/Health/DatabaseCheck.php "return \$value === 1 || \$value === '1';" 'return true;'
mutated api/app/Support/Health/DatabaseCheck.php
exit=0

$ git diff --stat
 api/app/Support/Health/DatabaseCheck.php |  2 +-
 docs/reviews/P0-01-plan.md               | 48 +++++++++++++++++++++++++++++---
 2 files changed, 45 insertions(+), 5 deletions(-)
exit=0

$ cd api && vendor/bin/pest --colors=never --filter='database as failing' tests/Feature/HealthTest.php | tail -12

   PASS  Tests\Feature\HealthTest
  ✓ health reports the database as failing when the database is unreach… 0.18s  

  Tests:    1 passed (4 assertions)
  Duration: 0.24s

exit=0

$ git checkout -- api/app/Support/Health/DatabaseCheck.php
exit=0

$ git diff --stat
 docs/reviews/P0-01-plan.md | 48 ++++++++++++++++++++++++++++++++++++++++++----
 1 file changed, 44 insertions(+), 4 deletions(-)
exit=0

$ cd api && vendor/bin/pest --colors=never --filter='database as failing' tests/Feature/HealthTest.php | tail -4

  Tests:    1 passed (4 assertions)
  Duration: 0.12s

exit=0

## BR1 (second attempt) — DatabaseCheck reports ok when the database throws
$ mut api/app/Support/Health/DatabaseCheck.php "Log::warning('Health check failed', ['check' => \$this->name(), 'exception' => \$e::class, 'message' => \$e->getMessage()]);

            return false;" 'return true;'
mutated api/app/Support/Health/DatabaseCheck.php
exit=0

$ git diff --stat -- api web docker docker-compose.yml
 api/app/Support/Health/DatabaseCheck.php | 4 +---
 1 file changed, 1 insertion(+), 3 deletions(-)
exit=0

$ cd api && vendor/bin/pest --colors=never --filter='database as failing' tests/Feature/HealthTest.php | grep -v '^$' | head -12
   FAIL  Tests\Feature\HealthTest
  ⨯ health reports the database as failing when the database is unreach… 0.09s  
  ────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\HealthTest > health reports the database as failing…   
  Failed asserting that two strings are identical.
  -'failing'
  +'ok'
  
  at tests/Feature/HealthTest.php:52
     48▕ test('health reports the database as failing when the database is unreachable', function () {
     49▕     breakDatabase();
     50▕ 
exit=0

$ git checkout -- api/app/Support/Health/DatabaseCheck.php
exit=0

$ git diff --stat -- api web docker docker-compose.yml
exit=0

$ cd api && vendor/bin/pest --colors=never --filter='database as failing' tests/Feature/HealthTest.php | tail -3
  Tests:    1 passed (4 assertions)
  Duration: 0.11s

exit=0

## BR2 — the response leaks the exception message
$ mut api/app/Support/Health/HealthReport.php "\$results[\$check->name()] = \$check->passes() ? self::OK : self::FAILING;" "try { \$results[\$check->name()] = \$check->passes() ? self::OK : self::FAILING; \DB::connection()->getPdo(); } catch (\Throwable \$e) { \$results[\$check->name()] = self::FAILING.': '.\$e->getMessage(); }"
mutated api/app/Support/Health/HealthReport.php
exit=0

$ git diff --stat -- api web docker docker-compose.yml
 api/app/Support/Health/HealthReport.php | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never --filter='never leaks' tests/Feature/HealthTest.php | grep -v '^$' | head -14
   FAIL  Tests\Feature\HealthTest
  ⨯ health never leaks exception messages or hosts                       0.10s  
  ────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\HealthTest > health never leaks exception messages…    
  Expected response status code [503] but received 200.
Failed asserting that 200 is identical to 503.
The following exception occurred during the last request:
Aws\S3\Exception\S3Exception
----------------------------------------------------------------------------------
Aws\S3\Exception\S3Exception
  at tests/Feature/HealthTest.php:97
     93▕     breakStorage();
     94▕ 
     95▕     $response = getJson('/api/v1/health');
exit=0

$ git checkout -- api/app/Support/Health/HealthReport.php
exit=0

$ git diff --stat -- api web docker docker-compose.yml
exit=0

$ cd api && vendor/bin/pest --colors=never --filter='never leaks' tests/Feature/HealthTest.php | tail -3
  Tests:    1 passed (11 assertions)
  Duration: 0.11s

exit=0

## BR3 — tests switched to SQLite
$ mut api/phpunit.xml '<env name="DB_CONNECTION" value="pgsql" force="true"/>' '<env name="DB_CONNECTION" value="sqlite" force="true"/>'
mutated api/phpunit.xml
exit=0

$ git diff --stat -- api web docker docker-compose.yml
 api/phpunit.xml | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never tests/Feature/TestDatabaseTest.php | grep -v '^$' | head -14
   FAIL  Tests\Feature\TestDatabaseTest
  ⨯ tests run on postgres                                                0.05s  
  ────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\TestDatabaseTest > tests run on postgres               
  Failed asserting that two strings are identical.
  -'pgsql'
  +'sqlite'
  
  at tests/Feature/TestDatabaseTest.php:9
      5▕ // Guards architecture decision A11 / STANDARDS §4.2: tests run on Postgres, never SQLite.
      6▕ test('tests run on postgres', function () {
      7▕     $connection = DB::connection();
      8▕ 
  ➜   9▕     expect($connection->getDriverName())->toBe('pgsql')
exit=0

$ git checkout -- api/phpunit.xml
exit=0

$ git diff --stat -- api web docker docker-compose.yml
exit=0

$ cd api && vendor/bin/pest --colors=never tests/Feature/TestDatabaseTest.php | tail -3
  Tests:    1 passed (4 assertions)
  Duration: 0.08s

exit=0

## BR4 — a migration writes a row
$ printf '%s
' '<?php' '' 'use Illuminate\Database\Migrations\Migration;' 'use Illuminate\Support\Facades\DB;' '' 'return new class extends Migration' '{' '    public function up(): void' '    {' "        DB::table('x')->insert([]);" '    }' '};' > api/database/migrations/2026_11_11_000000_br4_writes_a_row.php && echo created
created
exit=0

$ git status --short -- api/database
A  api/database/.gitignore
A  api/database/migrations/.gitkeep
A  api/database/seeders/DatabaseSeeder.php
?? api/database/migrations/2026_11_11_000000_br4_writes_a_row.php
exit=0

$ cd api && vendor/bin/pest --colors=never tests/ArchTest.php | grep -v '^$' | head -14
   FAIL  Tests\ArchTest
  ✓ no debug calls in app                                                0.05s  
  ✓ app/Domain contains no PHP classes yet
  ⨯ migrations contain no row writes
  ────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\ArchTest > migrations contain no row writes                    
  Failed asserting that two arrays are identical.
  -Array &0 []
  +Array &0 [
  +    0 => '2026_11_11_000000_br4_writes_a_row.php matches /DB::table\s*\(.*?\)\s*->\s*(insert|insertOrIgnore|insertGetId|upsert|update|updateOrInsert|delete|truncate)\s*\(/s',
  +]
  
  at tests/ArchTest.php:50
     46▕             }
exit=0

$ rm api/database/migrations/2026_11_11_000000_br4_writes_a_row.php && echo removed
removed
exit=0

$ git status --short -- api/database; git diff --stat -- api web docker docker-compose.yml
A  api/database/.gitignore
A  api/database/migrations/.gitkeep
A  api/database/seeders/DatabaseSeeder.php
exit=0

$ cd api && vendor/bin/pest --colors=never tests/ArchTest.php | tail -3
  Tests:    3 passed (16 assertions)
  Duration: 0.04s

exit=0

## BR5 — a key is missing in es.json
$ mut web/src/i18n/es.json '    "retry": "Volver a comprobar"
' ''
mutated web/src/i18n/es.json
exit=0

$ git diff --stat -- api web docker docker-compose.yml
 web/src/i18n/es.json | 1 -
 1 file changed, 1 deletion(-)
exit=0

$ cd web && npm run --silent i18n:check
<anonymous_script>:27
  }
  ^

SyntaxError: Expected double-quoted property name in JSON at position 590 (line 27 column 3)
    at JSON.parse (<anonymous>)
    at checkLocaleDir (file:///Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/scripts/i18n-check.ts:54:49)
    at file:///Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/scripts/i18n-check.ts:63:20
    at ModuleJob.run (node:internal/modules/esm/module_job:569:25)
    at async node:internal/modules/esm/loader:650:26
    at async asyncRunEntryPointWithESMLoader (node:internal/modules/run_main:105:5)

Node.js v26.13.1
exit=1

$ git checkout -- web/src/i18n/es.json
exit=0

$ git diff --stat -- api web docker docker-compose.yml
exit=0

$ cd web && npm run --silent i18n:check
i18n:check passed: locales in /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/src/i18n have identical keys and no empty values.
exit=0

## BR2 (second attempt, pipefail on) — the response leaks the database host
$ mut api/app/Http/Controllers/V1/HealthController.php "['data' => \$result]," "['data' => \$result, 'debug' => config('database.connections.pgsql.host').':'.config('database.connections.pgsql.port')],"
mutated api/app/Http/Controllers/V1/HealthController.php
exit=0

$ git diff --stat -- api web docker docker-compose.yml
 api/app/Http/Controllers/V1/HealthController.php | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never --filter='never leaks' tests/Feature/HealthTest.php | grep -v '^$' | head -16
   FAIL  Tests\Feature\HealthTest
  ⨯ health never leaks exception messages or hosts                       0.09s  
  ────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\HealthTest > health never leaks exception messages…    
  Failed asserting that two strings are equal.
   '..."status": "failing"\n
  -    }\n
  +    },\n
  +    "debug": "127.0.0.1:1"\n
   }'
  
  at tests/Feature/HealthTest.php:97
     93▕     breakStorage();
     94▕ 
     95▕     $response = getJson('/api/v1/health');
     96▕ 
exit=1

$ git checkout -- api/app/Http/Controllers/V1/HealthController.php
exit=0

$ git diff --stat -- api web docker docker-compose.yml
exit=0

$ cd api && vendor/bin/pest --colors=never --filter='never leaks' tests/Feature/HealthTest.php | tail -3
  Tests:    1 passed (11 assertions)
  Duration: 0.11s

exit=0

## BR5 (second attempt, pipefail on) — key health.loading missing in es.json (valid JSON)
$ mut web/src/i18n/es.json '    "loading": "Comprobando…",
' ''
mutated web/src/i18n/es.json
exit=0

$ git diff --stat -- api web docker docker-compose.yml
 web/src/i18n/es.json | 1 -
 1 file changed, 1 deletion(-)
exit=0

$ cd web && npm run --silent i18n:check
i18n:check failed (1 problem(s)) in /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/src/i18n:
  - es: missing key "health.loading"
exit=1

$ git checkout -- web/src/i18n/es.json
exit=0

$ git diff --stat -- api web docker docker-compose.yml
exit=0

$ cd web && npm run --silent i18n:check
i18n:check passed: locales in /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/src/i18n have identical keys and no empty values.
exit=0

## BR6 (extra) — a hard-coded string in a template
$ mut web/src/shared/health/HealthPage.vue "{{ t('health.title') }}" 'System status'
mutated web/src/shared/health/HealthPage.vue
exit=0

$ git diff --stat -- api web docker docker-compose.yml
 web/src/shared/health/HealthPage.vue | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd web && npx eslint src/shared/health/HealthPage.vue

/Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/src/shared/health/HealthPage.vue
  61:9  error  Unexpected non-translated string used  vue/no-bare-strings-in-template

✖ 1 problem (1 error, 0 warnings)

exit=1

$ git checkout -- web/src/shared/health/HealthPage.vue
exit=0

$ git diff --stat -- api web docker docker-compose.yml
exit=0

$ cd web && npx eslint src/shared/health/HealthPage.vue && echo lint-clean
lint-clean
exit=0

## BR7 (extra) — fetch called outside src/api/
$ mut web/src/shared/health/HealthPage.vue 'async function load(): Promise<void> {' 'async function load(): Promise<void> {
  await fetch("/api/v1/health")'
mutated web/src/shared/health/HealthPage.vue
exit=0

$ git diff --stat -- api web docker docker-compose.yml
 web/src/shared/health/HealthPage.vue | 1 +
 1 file changed, 1 insertion(+)
exit=0

$ cd web && npx eslint src/shared/health/HealthPage.vue

/Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/src/shared/health/HealthPage.vue
  17:9  error  Unexpected use of 'fetch'. Call the API only through src/api/  no-restricted-globals

✖ 1 problem (1 error, 0 warnings)

exit=1

$ git checkout -- web/src/shared/health/HealthPage.vue
exit=0

$ git diff --stat -- api web docker docker-compose.yml
exit=0

$ cd web && npx eslint src/shared/health/HealthPage.vue && echo lint-clean
lint-clean
exit=0
```
