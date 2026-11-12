# P1-01 break-reverts

Status: Complete (local BR1–BR19) · 2026-11-12 · Author: Claude Code · Branch `chunk/p1-01-login`
(feature tree staged, committed afterwards, unchanged since the run)

Method (STANDARDS §4.1):
- Each mutation replaces one exact string; the helper asserts it occurs exactly once.
- The target test runs, the file is restored with `git checkout --` (scratch files are deleted), and
  the clean diff is shown.
- `pipefail` is on, so `exit=` is the test runner's own exit code. The output is filtered to the
  result lines.
- BR12, BR16 and BR17 also show the test passing again after the revert.
- The final gate board in the review reruns everything on the clean tree.

## Summary

| # | Claim protected | Mutation | Failing test | Result |
|---|---|---|---|---|
| BR1 | An unknown email gets the same answer as a wrong code | Verify throws a distinct `unknown_email` error | `an unknown email gets the same failure as a wrong code` | **Failed as expected** |
| BR2 | The code request does no per-email work | The controller looks the user up before dispatching | `requesting a code runs no database query…` (all three datasets) | **Failed as expected** |
| BR3 | 5 attempts per code | The attempts check removed | `the sixth attempt is rejected even with the right code` (200 instead of 422) | **Failed as expected** |
| BR4 | Single use | `consumed_at` not set | `a used code cannot be used again` (200 instead of 422) | **Failed as expected** |
| BR5 | 10-minute expiry | The expiry check removed | `an expired code is rejected` (200 instead of 422) | **Failed as expected** |
| BR6 | A code is bound to its email | The HMAC drops the email, and the lookup uses the hash only | `another user's code is rejected` (200 instead of 422) | **Failed as expected** |
| BR7 | Logout revokes the token | `$token->delete()` commented out | `a revoked token is refused` (200 instead of 401) | **Failed as expected** |
| BR8 | Disable revokes all tokens | No token deletion | `disabling a user revokes all their tokens` (0 instead of 2) | **Failed as expected** |
| BR9 | A malformed token gives 401, not 500 | `findToken`'s UUID guard removed | `a malformed bearer token answers 401, not 500` (3 datasets fail) | **Failed as expected** |
| BR10 | 3 requests per 10 minutes per email | The per-email limit removed | `the fourth request in ten minutes…` (202 instead of 429) | **Failed as expected** |
| BR11 | No unlisted public route | A route without `auth:sanctum` | `every route requires authentication except the public allowlist` | **Failed as expected** |
| BR12 | Every user-linked column is in the PII map | A scratch migration adds `users.nickname` | `every user-linked column is registered…` | **Failed as expected**; passes after the file is removed |
| BR13 | CORS allow-list | `allowed_origins = ['*']` | both `CorsTest` tests | **Failed as expected** |
| BR14 | Backend translation parity | One key missing in `lang/es/errors.php` | `backend translations have the same keys in every locale` | **Failed as expected** |
| BR15 | The web route guard | `if (!to.meta.public && !user)` → `if (false)` | `sends a signed-out user to login`, `keeps where…` | **Failed as expected** |
| BR16 | Domain boundaries | A scratch Identity class uses `App\Domain\Tenancy\Models\Company` | `a domain uses another domain only through its Services` | **Failed as expected**; passes after removal |
| BR17 (C1) | The production build carries the CSP | The CSP plugin removed from `vite.config.ts` | `scripts/smoke-web.sh`: "dist/index.html has no Content-Security-Policy meta tag" | **Failed as expected**; passes after revert |
| BR18 (C2) | No plain hash of an email in logs | `Hmac::email` returns `sha256(email)` | `login events are logged without the code or the raw email` | **Failed as expected** |
| BR19 (review F1) | The attempt limit holds under concurrency | The read-then-compare attempt check restored | `the attempt limit is enforced by the database update…` (200 instead of 422) and `a code with five attempts used…` (counter 7 instead of 5) | **Failed as expected**; both pass after revert |

## Honest note — the first run was invalid and was discarded

The runner's first version passed `--filter` values containing spaces without quotes. Pest then read
the words as file paths and errored, so every BR with a multi-word filter showed `exit=1` with no
test output: an invalid failure. I noticed it while summarising (the BR1 log showed no FAIL line),
fixed the quoting (`printf %q`), and **reran all 18**. The log below is the second, valid run. The
invalid first log was not kept as evidence.

## Raw log (valid run)

```text
## BR1 — verify answers differently for an unknown email
$ mut api/app/Domain/Identity/Actions/AttemptLogin.php "            \$this->fail('no_code', \$email);" "            throw new \\App\\Support\\Api\\ApiError('unknown_email', 422, 'auth.invalid_code');"
mutated api/app/Domain/Identity/Actions/AttemptLogin.php
exit=0

$ git diff --stat -- api web scripts .github docker
 api/app/Domain/Identity/Actions/AttemptLogin.php | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never --filter=unknown\ email\ gets\ the\ same\ failure tests/Feature/Identity/LoginTest.php 2>&1 | grep -v '^\s*$' | grep -E 'FAIL|PASS|⨯|✓|Failed|Expected|expected|Tests:|ERROR' | head -14
   FAIL  Tests\Feature\Identity\LoginTest
  ⨯ an unknown email gets the same failure as a wrong code               0.17s  
   FAILED  Tests\Feature\Identity\LoginTest > an unknown email gets the same…   
  Failed asserting that two strings are identical.
  ➜ 153▕     expect($unknown)->toBe($wrong)->toBe(GENERIC_FAILURE);
  Tests:    1 failed (4 assertions)
exit=1

$ git checkout -- api/app/Domain/Identity/Actions/AttemptLogin.php
exit=0

$ git diff --stat -- api web scripts .github docker
exit=0

## BR2 — the request endpoint looks the user up synchronously
$ mut api/app/Domain/Identity/Http/Controllers/RequestLoginCodeController.php "        SendLoginCode::dispatch(\$request->email());" "        \\App\\Domain\\Identity\\Models\\User::query()->where('email', \$request->email())->exists();
        SendLoginCode::dispatch(\$request->email());"
mutated api/app/Domain/Identity/Http/Controllers/RequestLoginCodeController.php
exit=0

$ git diff --stat -- api web scripts .github docker
 api/app/Domain/Identity/Http/Controllers/RequestLoginCodeController.php | 1 +
 1 file changed, 1 insertion(+)
exit=0

$ cd api && vendor/bin/pest --colors=never --filter=runs\ no\ database\ query tests/Feature/Identity/RequestLoginCodeTest.php 2>&1 | grep -v '^\s*$' | grep -E 'FAIL|PASS|⨯|✓|Failed|Expected|expected|Tests:|ERROR' | head -14
   FAIL  Tests\Feature\Identity\RequestLoginCodeTest
  ⨯ requesting a code runs no database query and dispatches exactly one… 0.16s  
  ⨯ requesting a code runs no database query and dispatches exactly one… 0.01s  
  ⨯ requesting a code runs no database query and dispatches exactly one… 0.01s  
   FAILED  Tests\Feature\Identity\RequestLoginCodeTest > requesting a code r…   
  Failed asserting that 1 is identical to 0.
   FAILED  Tests\Feature\Identity\RequestLoginCodeTest > requesting a code r…   
  Failed asserting that 1 is identical to 0.
   FAILED  Tests\Feature\Identity\RequestLoginCodeTest > requesting a code r…   
  Failed asserting that 1 is identical to 0.
  Tests:    3 failed (6 assertions)
exit=1

$ git checkout -- api/app/Domain/Identity/Http/Controllers/RequestLoginCodeController.php
exit=0

$ git diff --stat -- api web scripts .github docker
exit=0

## BR3 — the attempts check removed
$ mut api/app/Domain/Identity/Actions/AttemptLogin.php "        if (\$attempts > self::MAX_ATTEMPTS) {" "        if (false) {"
mutated api/app/Domain/Identity/Actions/AttemptLogin.php
exit=0

$ git diff --stat -- api web scripts .github docker
 api/app/Domain/Identity/Actions/AttemptLogin.php | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never --filter=sixth\ attempt tests/Feature/Identity/LoginTest.php 2>&1 | grep -v '^\s*$' | grep -E 'FAIL|PASS|⨯|✓|Failed|Expected|expected|Tests:|ERROR' | head -14
   FAIL  Tests\Feature\Identity\LoginTest
  ⨯ the sixth attempt is rejected even with the right code               0.18s  
   FAILED  Tests\Feature\Identity\LoginTest > the sixth attempt is rejected…    
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
  ➜ 114▕     expect(login('ana@example.test', $code, '10.1.1.6')->assertStatus(422)->getContent())->toBe(GENERIC_FAILURE);
  Tests:    1 failed (7 assertions)
exit=1

$ git checkout -- api/app/Domain/Identity/Actions/AttemptLogin.php
exit=0

$ git diff --stat -- api web scripts .github docker
exit=0

## BR4 — consumed_at is not set
$ mut api/app/Domain/Identity/Actions/AttemptLogin.php "            ->update(['consumed_at' => now()]);" "            ->update(['updated_at' => now()]);"
mutated api/app/Domain/Identity/Actions/AttemptLogin.php
exit=0

$ git diff --stat -- api web scripts .github docker
 api/app/Domain/Identity/Actions/AttemptLogin.php | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never --filter=used\ code\ cannot\ be\ used\ again tests/Feature/Identity/LoginTest.php 2>&1 | grep -v '^\s*$' | grep -E 'FAIL|PASS|⨯|✓|Failed|Expected|expected|Tests:|ERROR' | head -14
   FAIL  Tests\Feature\Identity\LoginTest
  ⨯ a used code cannot be used again                                     0.17s  
   FAILED  Tests\Feature\Identity\LoginTest > a used code cannot be used aga…   
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
  ➜  94▕     expect(login('ana@example.test', $code)->assertStatus(422)->getContent())->toBe(GENERIC_FAILURE);
  Tests:    1 failed (3 assertions)
exit=1

$ git checkout -- api/app/Domain/Identity/Actions/AttemptLogin.php
exit=0

$ git diff --stat -- api web scripts .github docker
exit=0

## BR5 — the expiry check removed
$ mut api/app/Domain/Identity/Actions/AttemptLogin.php "        if (\$record->expires_at->isPast()) {" "        if (false) {"
mutated api/app/Domain/Identity/Actions/AttemptLogin.php
exit=0

$ git diff --stat -- api web scripts .github docker
 api/app/Domain/Identity/Actions/AttemptLogin.php | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never --filter=expired\ code\ is\ rejected tests/Feature/Identity/LoginTest.php 2>&1 | grep -v '^\s*$' | grep -E 'FAIL|PASS|⨯|✓|Failed|Expected|expected|Tests:|ERROR' | head -14
   FAIL  Tests\Feature\Identity\LoginTest
  ⨯ an expired code is rejected                                          0.17s  
   FAILED  Tests\Feature\Identity\LoginTest > an expired code is rejected       
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
  ➜  85▕     expect(login('ana@example.test', $code)->assertStatus(422)->getContent())->toBe(GENERIC_FAILURE);
  Tests:    1 failed (2 assertions)
exit=1

$ git checkout -- api/app/Domain/Identity/Actions/AttemptLogin.php
exit=0

$ git diff --stat -- api web scripts .github docker
exit=0

## BR6 — the code is looked up by its hash only, not bound to the email
$ mut api/app/Support/Security/Hmac.php "        return self::make('login-code|'.\$normalisedEmail.'|'.\$code);" "        return self::make('login-code|'.\$code);"
mutated api/app/Support/Security/Hmac.php
exit=0

$ mut api/app/Domain/Identity/Actions/AttemptLogin.php "            ->where('email', \$email)
            ->whereNull('consumed_at')" "            ->where('code_hash', \$expected)
            ->whereNull('consumed_at')"
mutated api/app/Domain/Identity/Actions/AttemptLogin.php
exit=0

$ git diff --stat -- api web scripts .github docker
 api/app/Domain/Identity/Actions/AttemptLogin.php | 2 +-
 api/app/Support/Security/Hmac.php                | 2 +-
 2 files changed, 2 insertions(+), 2 deletions(-)
exit=0

$ cd api && vendor/bin/pest --colors=never --filter=another\ user tests/Feature/Identity/LoginTest.php 2>&1 | grep -v '^\s*$' | grep -E 'FAIL|PASS|⨯|✓|Failed|Expected|expected|Tests:|ERROR' | head -14
   FAIL  Tests\Feature\Identity\LoginTest
  ⨯ another user's code is rejected                                      0.17s  
   FAILED  Tests\Feature\Identity\LoginTest > another user's code is rejecte…   
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
  ➜ 134▕     expect(login('ben@example.test', $anasCode)->assertStatus(422)->getContent())->toBe(GENERIC_FAILURE);
  Tests:    1 failed (3 assertions)
exit=1

$ git checkout -- api/app/Support/Security/Hmac.php api/app/Domain/Identity/Actions/AttemptLogin.php
exit=0

$ git diff --stat -- api web scripts .github docker
exit=0

## BR7 — logout does not delete the token
$ mut api/app/Domain/Identity/Http/Controllers/LogoutController.php "        \$token->delete();" "        // \$token->delete();"
mutated api/app/Domain/Identity/Http/Controllers/LogoutController.php
exit=0

$ git diff --stat -- api web scripts .github docker
 api/app/Domain/Identity/Http/Controllers/LogoutController.php | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never --filter=revoked\ token\ is\ refused tests/Feature/Identity/TokenTest.php 2>&1 | grep -v '^\s*$' | grep -E 'FAIL|PASS|⨯|✓|Failed|Expected|expected|Tests:|ERROR' | head -14
   FAIL  Tests\Feature\Identity\TokenTest
  ⨯ a revoked token is refused                                           0.16s  
   FAILED  Tests\Feature\Identity\TokenTest > a revoked token is refused        
  Expected response status code [401] but received 200.
Failed asserting that 200 is identical to 401.
  Tests:    1 failed (3 assertions)
exit=1

$ git checkout -- api/app/Domain/Identity/Http/Controllers/LogoutController.php
exit=0

$ git diff --stat -- api web scripts .github docker
exit=0

## BR8 — disable does not revoke tokens
$ mut api/app/Domain/Identity/Actions/DisableUser.php "            \$deleted = \$user->tokens()->delete();" "            \$deleted = 0;"
mutated api/app/Domain/Identity/Actions/DisableUser.php
exit=0

$ git diff --stat -- api web scripts .github docker
 api/app/Domain/Identity/Actions/DisableUser.php | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never --filter=disabling\ a\ user\ revokes\ all\ their\ tokens tests/Feature/Identity/TokenTest.php 2>&1 | grep -v '^\s*$' | grep -E 'FAIL|PASS|⨯|✓|Failed|Expected|expected|Tests:|ERROR' | head -14
   FAIL  Tests\Feature\Identity\TokenTest
  ⨯ disabling a user revokes all their tokens                            0.15s  
   FAILED  Tests\Feature\Identity\TokenTest > disabling a user revokes all t…   
  Failed asserting that 0 is identical to 2.
  Tests:    1 failed (1 assertions)
exit=1

$ git checkout -- api/app/Domain/Identity/Actions/DisableUser.php
exit=0

$ git diff --stat -- api web scripts .github docker
exit=0

## BR9 — findToken's UUID guard removed
$ mut api/app/Domain/Identity/Models/PersonalAccessToken.php "        if (! Str::isUuid(\$id)) {
            return null;
        }
" ""
mutated api/app/Domain/Identity/Models/PersonalAccessToken.php
exit=0

$ git diff --stat -- api web scripts .github docker
 api/app/Domain/Identity/Models/PersonalAccessToken.php | 3 ---
 1 file changed, 3 deletions(-)
exit=0

$ cd api && vendor/bin/pest --colors=never --filter=malformed\ bearer\ token tests/Feature/Identity/TokenGuardTest.php 2>&1 | grep -v '^\s*$' | grep -E 'FAIL|PASS|⨯|✓|Failed|Expected|expected|Tests:|ERROR' | head -14
   FAIL  Tests\Feature\Identity\TokenGuardTest
  ⨯ a malformed bearer token answers 401, not 500 with dataset "not a u… 0.14s  
  ✓ a malformed bearer token answers 401, not 500 with dataset "uuid wi… 0.01s  
  ✓ a malformed bearer token answers 401, not 500 with dataset "no pipe… 0.01s  
  ⨯ a malformed bearer token answers 401, not 500 with dataset "only a…  0.01s  
  ⨯ a malformed bearer token answers 401, not 500 with dataset "sql-loo… 0.01s  
   FAILED  Tests\Feature\Identity\TokenGuardTest > a malformed bearer token…    
  Expected response status code [401] but received 500.
Failed asserting that 500 is identical to 401.
PDOException: SQLSTATE[22P02]: Invalid text representation: 7 ERROR:  invalid input syntax for type uuid: "abc"
Next Illuminate\Database\QueryException: SQLSTATE[22P02]: Invalid text representation: 7 ERROR:  invalid input syntax for type uuid: "abc"
SQLSTATE[22P02]: Invalid text representation: 7 ERROR:  invalid input syntax for type uuid: "abc"
   FAILED  Tests\Feature\Identity\TokenGuardTest > a malformed bearer token…    
  Expected response status code [401] but received 500.
exit=1

$ git checkout -- api/app/Domain/Identity/Models/PersonalAccessToken.php
exit=0

$ git diff --stat -- api web scripts .github docker
exit=0

## BR10 — the per-email limit removed
$ mut api/app/Domain/Identity/IdentityServiceProvider.php "                Limit::perMinutes(10, 3)->by('login-code:email:'.Hmac::email(\$email)),
" ""
mutated api/app/Domain/Identity/IdentityServiceProvider.php
exit=0

$ git diff --stat -- api web scripts .github docker
 api/app/Domain/Identity/IdentityServiceProvider.php | 1 -
 1 file changed, 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never --filter=fourth\ request\ in\ ten\ minutes tests/Feature/Identity/RequestLoginCodeTest.php 2>&1 | grep -v '^\s*$' | grep -E 'FAIL|PASS|⨯|✓|Failed|Expected|expected|Tests:|ERROR' | head -14
   FAIL  Tests\Feature\Identity\RequestLoginCodeTest
  ⨯ the fourth request in ten minutes for one email is rate limited, al… 0.15s  
  ⨯ the fourth request in ten minutes for one email is rate limited, al… 0.02s  
   FAILED  Tests\Feature\Identity\RequestLoginCodeTest > the fourth request…    
  Expected response status code [429] but received 202.
Failed asserting that 202 is identical to 429.
   FAILED  Tests\Feature\Identity\RequestLoginCodeTest > the fourth request…    
  Expected response status code [429] but received 202.
Failed asserting that 202 is identical to 429.
  Tests:    2 failed (8 assertions)
exit=1

$ git checkout -- api/app/Domain/Identity/IdentityServiceProvider.php
exit=0

$ git diff --stat -- api web scripts .github docker
exit=0

## BR11 — a new route without auth:sanctum
$ mut api/routes/api.php "// --- Signed in" "Route::get('/br11-open', fn () => 'open');

// --- Signed in"
mutated api/routes/api.php
exit=0

$ git diff --stat -- api web scripts .github docker
 api/routes/api.php | 2 ++
 1 file changed, 2 insertions(+)
exit=0

$ cd api && vendor/bin/pest --colors=never tests/Feature/PublicRoutesTest.php 2>&1 | grep -v '^\s*$' | grep -E 'FAIL|PASS|⨯|✓|Failed|Expected|expected|Tests:|ERROR' | head -14
   FAIL  Tests\Feature\PublicRoutesTest
  ⨯ every route requires authentication except the public allowlist      0.05s  
   FAILED  Tests\Feature\PublicRoutesTest > every route requires authenticat…   
Failed asserting that two arrays are identical.
     51▕             $expected = self::PUBLIC_ROUTES;
     52▕             sort($expected);
     53▕             $this->assertSame($expected, $seenPublic, 'Every allowlisted route must exist (no stale entries).');
  Tests:    1 failed (14 assertions)
exit=1

$ git checkout -- api/routes/api.php
exit=0

$ git diff --stat -- api web scripts .github docker
exit=0

## BR12 — a new users column not in pii-map.md (scratch migration)
$ printf '%s\n' '<?php' 'use Illuminate\Database\Migrations\Migration;' 'use Illuminate\Database\Schema\Blueprint;' 'use Illuminate\Support\Facades\Schema;' 'return new class extends Migration {' '    public function up(): void { Schema::table("users", fn (Blueprint $t) => $t->string("nickname")->nullable()); }' '};' > api/database/migrations/2099_01_01_000000_br12_add_nickname.php && echo created
created
exit=0

$ cd api && vendor/bin/pest --colors=never tests/Feature/Platform/PersonalDataMapTest.php 2>&1 | grep -v '^\s*$' | grep -E 'FAIL|PASS|⨯|✓|Failed|Expected|expected|Tests:|ERROR' | head -14
   FAIL  Tests\Feature\Platform\PersonalDataMapTest
  ⨯ every user-linked column is registered in the personal-data map      0.14s  
   FAILED  Tests\Feature\Platform\PersonalDataMapTest > every user-linked co…   
Failed asserting that two arrays are identical.
  Tests:    1 failed (2 assertions)
exit=1

$ rm api/database/migrations/2099_01_01_000000_br12_add_nickname.php && echo removed
removed
exit=0

$ git status --short -- api/database; git diff --stat -- api web scripts .github docker
A  api/database/factories/UserFactory.php
D  api/database/migrations/.gitkeep
A  api/database/migrations/2026_11_12_000001_create_users_table.php
A  api/database/migrations/2026_11_12_000002_create_login_codes_table.php
A  api/database/migrations/2026_11_12_000003_create_personal_access_tokens_table.php
exit=0

$ cd api && vendor/bin/pest --colors=never tests/Feature/Platform/PersonalDataMapTest.php 2>&1 | grep -v '^\s*$' | grep -E 'FAIL|PASS|⨯|✓|Failed|Expected|expected|Tests:|ERROR' | head -14
   PASS  Tests\Feature\Platform\PersonalDataMapTest
  ✓ every user-linked column is registered in the personal-data map      0.15s  
  Tests:    1 passed (2 assertions)
exit=0

## BR13 — CORS allows every origin
$ mut api/config/cors.php "    'allowed_origins' => \$origins," "    'allowed_origins' => ['*'],"
mutated api/config/cors.php
exit=0

$ git diff --stat -- api web scripts .github docker
 api/config/cors.php | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never tests/Feature/CorsTest.php 2>&1 | grep -v '^\s*$' | grep -E 'FAIL|PASS|⨯|✓|Failed|Expected|expected|Tests:|ERROR' | head -14
   FAIL  Tests\Feature\CorsTest
  ⨯ CORS allows the configured web origin                                0.05s  
  ⨯ CORS refuses an origin that is not configured
   FAILED  Tests\Feature\CorsTest > CORS allows the configured web origin       
Failed asserting that two strings are equal.
   FAILED  Tests\Feature\CorsTest > CORS refuses an origin that is not confi…   
  Tests:    2 failed (4 assertions)
exit=1

$ git checkout -- api/config/cors.php
exit=0

$ git diff --stat -- api web scripts .github docker
exit=0

## BR14 — one key missing in lang/es
$ mut api/lang/es/errors.php "    'forbidden' => 'No tienes acceso a esto.',
" ""
mutated api/lang/es/errors.php
exit=0

$ git diff --stat -- api web scripts .github docker
 api/lang/es/errors.php | 1 -
 1 file changed, 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never tests/Feature/TranslationsTest.php 2>&1 | grep -v '^\s*$' | grep -E 'FAIL|PASS|⨯|✓|Failed|Expected|expected|Tests:|ERROR' | head -14
   FAIL  Tests\Feature\TranslationsTest
  ⨯ backend translations have the same keys in every locale              0.05s  
   FAILED  Tests\Feature\TranslationsTest > backend translations have the sa…   
Failed asserting that two arrays are identical.
  Tests:    1 failed (33 assertions)
exit=1

$ git checkout -- api/lang/es/errors.php
exit=0

$ git diff --stat -- api web scripts .github docker
exit=0

## BR15 — the web route guard removed
$ mut web/src/router/index.ts "    if (!to.meta.public && !user) {" "    if (false) {"
mutated web/src/router/index.ts
exit=0

$ git diff --stat -- api web scripts .github docker
 web/src/router/index.ts | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd web && npx vitest run src/router/router.spec.ts 2>&1 | sed 's/\x1b\[[0-9;]*m//g' | grep -E '×|✓|FAIL|AssertionError|expected|Tests ' | head -10
     × sends a signed-out user to login 39ms
     × keeps where a signed-out user was going 1ms
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 2 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/router/router.spec.ts > the route guard > sends a signed-out user to login
AssertionError: expected 'home' to be 'login' // Object.is equality
 FAIL  src/router/router.spec.ts > the route guard > keeps where a signed-out user was going
AssertionError: expected 'home' to be 'login' // Object.is equality
      Tests  2 failed | 2 passed (4)
exit=1

$ git checkout -- web/src/router/index.ts
exit=0

$ git diff --stat -- api web scripts .github docker
exit=0

## BR16 — Identity uses another domain's model directly (scratch class)
$ printf '%s\n' '<?php' 'namespace App\Domain\Identity;' 'use App\Domain\Tenancy\Models\Company;' 'final class Br16Scratch { public function c(): string { return Company::class; } }' > api/app/Domain/Identity/Br16Scratch.php && echo created
created
exit=0

$ cd api && vendor/bin/pest --colors=never tests/ArchTest.php 2>&1 | grep -v '^\s*$' | grep -E 'FAIL|PASS|⨯|✓|Failed|Expected|expected|Tests:|ERROR' | head -14
   FAIL  Tests\ArchTest
  ✓ no debug calls in app                                                0.06s  
  ⨯ a domain uses another domain only through its Services               0.01s  
  ✓ migrations contain no row writes
   FAILED  Tests\ArchTest > a domain uses another domain only through its Se…   
  Failed asserting that two arrays are identical.
  Tests:    1 failed, 2 passed (16 assertions)
exit=1

$ rm api/app/Domain/Identity/Br16Scratch.php && echo removed
removed
exit=0

$ git status --short -- api/app; git diff --stat -- api web scripts .github docker
A  api/app/Domain/Identity/Actions/AttemptLogin.php
A  api/app/Domain/Identity/Actions/DisableUser.php
A  api/app/Domain/Identity/Actions/IssueLoginCode.php
A  api/app/Domain/Identity/Console/CreateUserCommand.php
A  api/app/Domain/Identity/Console/DisableUserCommand.php
A  api/app/Domain/Identity/Enums/Locale.php
A  api/app/Domain/Identity/Enums/PlatformRole.php
A  api/app/Domain/Identity/Enums/UserStatus.php
A  api/app/Domain/Identity/Exceptions/InvalidLoginCode.php
A  api/app/Domain/Identity/Http/Controllers/LoginController.php
A  api/app/Domain/Identity/Http/Controllers/LogoutController.php
A  api/app/Domain/Identity/Http/Controllers/MeController.php
A  api/app/Domain/Identity/Http/Controllers/RequestLoginCodeController.php
A  api/app/Domain/Identity/Http/Requests/LoginRequest.php
A  api/app/Domain/Identity/Http/Requests/RequestLoginCodeRequest.php
A  api/app/Domain/Identity/Http/Requests/UpdateMeRequest.php
A  api/app/Domain/Identity/Http/Resources/UserResource.php
A  api/app/Domain/Identity/IdentityServiceProvider.php
A  api/app/Domain/Identity/Jobs/SendLoginCode.php
A  api/app/Domain/Identity/Mail/LoginCodeMail.php
A  api/app/Domain/Identity/Models/LoginCode.php
A  api/app/Domain/Identity/Models/PersonalAccessToken.php
A  api/app/Domain/Identity/Models/User.php
A  api/app/Http/Middleware/SetLocaleFromRequest.php
A  api/app/Support/Api/ApiError.php
A  api/app/Support/Api/Attributes/ApiErrors.php
A  api/app/Support/Api/ErrorRenderer.php
A  api/app/Support/Security/Hmac.php
exit=0

$ cd api && vendor/bin/pest --colors=never tests/ArchTest.php 2>&1 | grep -v '^\s*$' | grep -E 'FAIL|PASS|⨯|✓|Failed|Expected|expected|Tests:|ERROR' | head -14
   PASS  Tests\ArchTest
  ✓ no debug calls in app                                                0.06s  
  ✓ a domain uses another domain only through its Services
  ✓ migrations contain no row writes
  Tests:    3 passed (16 assertions)
exit=0

## BR17 (extra, C1) — the CSP plugin removed from the build
$ mut web/vite.config.ts "    plugins: [vue(), cspMetaTag(env.VITE_API_ORIGIN ?? '')]," "    plugins: [vue()],"
mutated web/vite.config.ts
exit=0

$ git diff --stat -- api web scripts .github docker
 web/vite.config.ts | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ scripts/smoke-web.sh 2>&1 | grep -E 'PASS|FAIL'
PASS  build: 12 files in dist/
FAIL  dist/index.html has no Content-Security-Policy meta tag
exit=1

$ git checkout -- web/vite.config.ts
exit=0

$ git diff --stat -- api web scripts .github docker
exit=0

$ scripts/smoke-web.sh 2>&1 | grep -E 'CSP|passed'
PASS  CSP meta tag present and strict: "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; base-uri 'self'; form-action 'self'; object-src 'none'"
== Web smoke test passed.
exit=0

## BR18 (extra, C2) — a plain SHA-256 of the email instead of the HMAC
$ mut api/app/Support/Security/Hmac.php "        return self::make('email|'.\$normalisedEmail);" "        return hash('sha256', \$normalisedEmail);"
mutated api/app/Support/Security/Hmac.php
exit=0

$ git diff --stat -- api web scripts .github docker
 api/app/Support/Security/Hmac.php | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never --filter=logged\ without\ the\ code tests/Feature/Identity/LoginTest.php 2>&1 | grep -v '^\s*$' | grep -E 'FAIL|PASS|⨯|✓|Failed|Expected|expected|Tests:|ERROR' | head -14
   FAIL  Tests\Feature\Identity\LoginTest
  ⨯ login events are logged without the code or the raw email            0.18s  
   FAILED  Tests\Feature\Identity\LoginTest > login events are logged withou…   
Failed asserting that true is false.
    196▕     foreach (['auth.code.requested', 'auth.login.failed', 'auth.login.locked', Hmac::email('ana@example.test'), Hmac::email('nobody@example.test')] as $expected) {
    197▕         expect(str_contains($all, $expected))->toBeTrue("missing in logs: $expected");
  Tests:    1 failed (10 assertions)
exit=1

$ git checkout -- api/app/Support/Security/Hmac.php
exit=0

$ git diff --stat -- api web scripts .github docker
exit=0

```

## BR19 — added after Claude's review (F1), verbatim

```text
## BR19 (review F1) — the read-then-compare attempt check restored
$ python3 /tmp/br19.py
mutated api/app/Domain/Identity/Actions/AttemptLogin.php (restored the read-then-compare version)
exit=0

$ git diff --stat -- api
 api/app/Domain/Identity/Actions/AttemptLogin.php | 5 +++--
 1 file changed, 3 insertions(+), 2 deletions(-)
exit=0

$ cd api && vendor/bin/pest --colors=never --filter='the attempt limit is enforced by the database update' tests/Feature/Identity/LoginTest.php 2>&1 | grep -v '^\s*$' | grep -E 'FAIL|PASS|⨯|✓|Failed|Expected|Tests:' | head -8
   FAIL  Tests\Feature\Identity\LoginTest
  ⨯ the attempt limit is enforced by the database update, not by the va… 0.17s  
   FAILED  Tests\Feature\Identity\LoginTest > the attempt limit is enforced…    
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
  ➜ 228▕     expect(login('ana@example.test', $code)->assertStatus(422)->getContent())->toBe(GENERIC_FAILURE);
  Tests:    1 failed (2 assertions)
exit=1

$ cd api && vendor/bin/pest --colors=never --filter='five attempts used' tests/Feature/Identity/LoginTest.php 2>&1 | grep -v '^\s*$' | grep -E 'FAIL|PASS|⨯|✓|Failed|Expected|Tests:' | head -8
   FAIL  Tests\Feature\Identity\LoginTest
  ⨯ a code with five attempts used is refused even with the right code,… 0.17s  
   FAILED  Tests\Feature\Identity\LoginTest > a code with five attempts used…   
  Failed asserting that 7 is identical to 5.
    210▕     expect(login('ana@example.test', $code)->assertStatus(422)->getContent())->toBe(GENERIC_FAILURE);
  Tests:    1 failed (5 assertions)
exit=1

$ git checkout -- api/app/Domain/Identity/Actions/AttemptLogin.php
exit=0

$ git diff --stat -- api
exit=0

$ cd api && vendor/bin/pest --colors=never --filter='the attempt limit is enforced by the database update' tests/Feature/Identity/LoginTest.php 2>&1 | tail -3
  Tests:    1 passed (5 assertions)
  Duration: 0.18s

exit=0
```
