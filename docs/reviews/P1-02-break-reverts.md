# P1-02 break-reverts

Status: Complete (local BR1–BR27; BR25–BR27 for review fix F1) · 2026-11-12 · Author: Claude Code · Branch
`chunk/p1-02-companies` (feature tree staged, committed afterwards as `60d22c4`)

Method (STANDARDS §4.1):
- A Python runner (scratchpad, not committed) replaces one exact string per mutation and asserts it
  occurs exactly once. Shell escaping played no part this time (the P1-01 lesson).
- The named tests run, then `git checkout --` restores the file from the index (scratch files are
  deleted) and the clean diff is shown.
- `exit=` is the runner's own exit code; output is filtered to the result lines.
- The final gate board in the review reruns everything on the clean tree.

## Summary

| # | Claim protected | Mutation | Failing test(s) | Result |
|---|---|---|---|---|
| BR1 | **Rows of other companies are invisible** | The global scope removed from `BelongsToCompany` | `a query inside a company returns only that company's rows`; 9 of 10 `IsolationTest` tests (200 instead of 404, lists show A's rows) | **Failed as expected** |
| BR2 | Fail closed without a company | The scope returns every row when no company is set | `no current company throws` (3 datasets), `a job without a company id fails closed…`, `the mail job without its company id fails closed` | **Failed as expected** |
| BR3 | **Only a member gets in** | The membership check drops `user_id` (any membership of the named company admits) | First run: `not a member` **passed** (company A had no members, see note 1); `IsolationTest` `cannot reach company A` failed. Rerun after strengthening the test: both fail (200 instead of 403) | **Failed as expected** after the test fix |
| BR4 | A disabled membership is blocked at once (D8) | The status check removed | `a disabled membership answers 403 on the very next request` | **Failed as expected** |
| BR5 | A malformed `X-Company` never reaches the database | The UUID guard removed | `a malformed X-Company answers 403 and runs no query` (500) | **Failed as expected** |
| BR6 | The membership check runs before route-model binding | `prependToPriorityList` removed | `route model binding … runs after the membership check` (500 NoCurrentCompany) | **Failed as expected** |
| BR7 | No row is created in another company | The mismatch check removed | `creating a row with another company's id throws CompanyMismatch` | **Failed as expected** |
| BR8 | **A company keeps an active owner** | The last-owner guard removed | 4 tests: the guard dataset (2), `demoting…`, `disabling the last active owner…` | **Failed as expected** |
| BR9 | The guard counts from the database under its lock | Count moved before the locked re-read | `the guard counts owners from the database under its lock…` | **Failed as expected** |
| BR10 | Owner changes in one company are serialised | `lockForUpdate()` on the company row removed | `OwnerLockTest` (no lock wait) | **Failed as expected** |
| BR11 | Admins cannot touch owners | `self::Admin => true` in `mayHandle` | 3 `MembersTest` + 2 `InvitationsTest` "an admin cannot…" tests (200/201 instead of 403) | **Failed as expected** |
| BR12 | **An invitation is bound to its email** | The email comparison removed | `a signed-in user with a different email cannot accept…` (200 instead of 403) | **Failed as expected** |
| BR13 | Single use by the database update | The conditional `UPDATE` reduced to `whereKey` | `single use is enforced by the database update…` (200). `accepted once` still passes: the PHP check catches a sequential second accept (note 2) | **Failed as expected** |
| BR14 | Expiry | Both layers removed (the PHP check and the SQL condition, note 3) | `an expired invitation cannot be accepted` | **Failed as expected** |
| BR15 | Resend kills the old link | Resend neither clears the hash nor sends a new mail (note 4) | `resend issues a new token…` | **Failed as expected** |
| BR16 | An invite reveals nothing about an existing account | The resource adds the account's name | `inviting an email that has an account answers the same…` | **Failed as expected** |
| BR17 | 30 sends per company per hour | The limit check removed | `the 31st send in an hour…` (201 instead of 429) | **Failed as expected** |
| BR18 | A job never inherits the request's company | `WithCompany` passes through jobs without `RunsInCompany` | `…fails closed on a scoped query, even when dispatched sync inside a company request` | **Failed as expected** |
| BR19 | No unlisted scope bypass | `withoutGlobalScopes()` added in `CompanyController` | `withoutGlobalScope(s) appears only in files listed in tenancy.md` | **Failed as expected** |
| BR20 | No unlisted raw SQL on company tables | `DB::table('company_user')` added in `MembersController` | `no raw SQL names a company table…` | **Failed as expected** |
| BR21 | `company_id` is never nullable | Scratch migration makes `invitations.company_id` nullable | `every company_id column is not null and leads an index` | **Failed as expected**; file removed |
| BR22 | The web app sends `X-Company` | `headers.set('X-Company', …)` commented out | `sends X-Company when a company is chosen…` | **Failed as expected** |
| BR23 (C1) | The inviter's authority is re-checked at accept | The `InviterAuthority` check removed from accept | 4 C1 tests (200 instead of 404); the list-flag test passes, as it should (computed separately) | **Failed as expected** |
| BR24 (C2) | The page sends no referrer | The `no-referrer` meta tag removed | `scripts/smoke-web.sh`: "dist/index.html has no <meta name=\"referrer\" …>" | **Failed as expected** |
| BR25 (F1 a) | Bulk writes cannot carry another company's id | `CompanyBuilder`'s row check removed | 8 `a bulk write with another company's id is refused…` datasets | **Failed as expected** |
| BR25b (F1 a) | Company-owned models use `CompanyBuilder` | `newEloquentBuilder` renamed (Laravel's default builder) | the 8 bulk-write datasets (the no-company ones still pass: `toBase()` applies the throwing scope) | **Failed as expected** |
| BR26 (F1 b) | A builder update cannot set `company_id` | The update check removed | both `a builder update that sets company_id…` datasets and `a quiet save cannot move a row…` | **Failed as expected** after the test fix (note 6) |
| BR27 (F1 c) | No quiet write outside listed files | `saveQuietly()` added in `RevokeInvitation` | `quiet writes and builder escapes appear only in files listed…` | **Failed as expected** |

## Notes

1. **BR3 found a weak test.** `a company the user is not a member of answers 403` used a company A
   with no members, so a check that ignored the user still found nothing. A now has two members;
   the rerun below fails as it should. `IsolationTest` caught BR3 on the first run.
2. **BR13:** a second, *sequential* accept is refused by the PHP read (`accepted_at` already set).
   Only the concurrent case needs the conditional `UPDATE`, which is what the
   `single use is enforced by the database update` test proves (the database changes under the
   code after the read).
3. **BR14:** expiry is checked twice, in PHP before anything else and in the `UPDATE … WHERE
   expires_at > now()`. Removing one layer alone leaves the test green (the other answers 404), so
   the mutation removes both.
4. **BR15:** the old link dies because the mail job always generates a new token. "Resend keeps the
   old token" therefore means "resend sends nothing new", and the mutation does exactly that.
5. **Before this run** the runner found that `IsolationTest` used `membershipOf()` from
   `MembersTest.php`, so it passed only when that file loaded first. The helpers moved to
   `tests/Helpers.php`, and every test file was then run on its own (all green) before this log.

6. **BR26's first run found a weak test.** The update dataset looked up company B's id before the
   test created B, so it sent `company_id = null`, and the mutation hit the NOT NULL constraint
   instead of moving rows. The test now uses B's real id; the rerun fails on the refusal itself.

## Log (verbatim)

```text
## BR1 — the global scope removed from BelongsToCompany
mutated api/app/Support/Tenancy/BelongsToCompany.php
$ git diff --stat -- api web scripts
 api/app/Support/Tenancy/BelongsToCompany.php | 1 -
 1 file changed, 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=returns only that company' 'tests/Feature/Tenancy/TenancyCoreTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\TenancyCoreTest
  ⨯ a query inside a company returns only that company's rows            0.20s  
   FAILED  Tests\Feature\Tenancy\TenancyCoreTest > a query inside a company…    
  Failed asserting that two arrays are identical.
  Tests:    1 failed (1 assertions)
exit=1

$ cd api && vendor/bin/pest --colors=never 'tests/Feature/Tenancy/IsolationTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\IsolationTest
  ⨯ members: company B cannot list company A's members                   0.21s  
  ⨯ members: company B cannot read, update, disable or enable a member…  0.04s  
  ⨯ members: company B cannot read, update, disable or enable a member…  0.03s  
  ⨯ members: company B cannot read, update, disable or enable a member…  0.04s  
  ⨯ settings: company B sees and edits only its own company              0.04s  
  ✓ settings: company B cannot reach company A by naming it in X-Compan… 0.03s  
  ⨯ the same user, member of both companies, sees only the company name… 0.03s  
  ⨯ invitations: company B cannot list company A's invitations           0.02s  
  ⨯ invitations: company B cannot resend or revoke an invitation of com… 0.02s  
  ⨯ invitations: company B cannot resend or revoke an invitation of com… 0.02s  
   FAILED  Tests\Feature\Tenancy\IsolationTest > members: company B cannot l…   
  Failed asserting that two arrays are identical.
   FAILED  Tests\Feature\Tenancy\IsolationTest > members: company B cannot r…   
Failed asserting that 200 is identical to 404.
   FAILED  Tests\Feature\Tenancy\IsolationTest > members: company B cannot r…   
exit=2

$ git checkout -- api/app/Support/Tenancy/BelongsToCompany.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR2 — the scope returns every row instead of throwing when no company is set
mutated api/app/Support/Tenancy/CompanyScope.php
$ git diff --stat -- api web scripts
 api/app/Support/Tenancy/CompanyScope.php | 6 +++++-
 1 file changed, 5 insertions(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=no current company throws' 'tests/Feature/Tenancy/TenancyCoreTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\TenancyCoreTest
  ⨯ a query on a company-owned model with no current company throws NoC… 0.18s  
  ⨯ a query on a company-owned model with no current company throws NoC… 0.01s  
  ⨯ a query on a company-owned model with no current company throws NoC… 0.01s  
  ✓ creating a row with no current company throws NoCurrentCompany       0.02s  
   FAILED  Tests\Feature\Tenancy\TenancyCoreTest > a query on a company-owne…   
  Failed asserting that exception of type "App\Support\Tenancy\NoCurrentCompany" is thrown.
   FAILED  Tests\Feature\Tenancy\TenancyCoreTest > a query on a company-owne…   
  Failed asserting that exception of type "App\Support\Tenancy\NoCurrentCompany" is thrown.
   FAILED  Tests\Feature\Tenancy\TenancyCoreTest > a query on a company-owne…   
  Failed asserting that exception of type "App\Support\Tenancy\NoCurrentCompany" is thrown.
  Tests:    3 failed, 1 passed (7 assertions)
exit=1

$ cd api && vendor/bin/pest --colors=never '--filter=fails closed' 'tests/Feature/Tenancy/CompanyJobsTest.php' 'tests/Feature/Tenancy/InvitationMailTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\CompanyJobsTest
  ⨯ a job without a company id fails closed on a scoped query, even whe… 0.20s  
   FAIL  Tests\Feature\Tenancy\InvitationMailTest
  ⨯ the mail job without its company id fails closed                     0.01s  
   FAILED  Tests\Feature\Tenancy\CompanyJobsTest > a job without a company i…   
  Failed asserting that exception of type "App\Support\Tenancy\NoCurrentCompany" is thrown.
   FAILED  Tests\Feature\Tenancy\InvitationMailTest > the mail job without i…   
  Failed asserting that exception of type "App\Support\Tenancy\NoCurrentCompany" is thrown.
  Tests:    2 failed (2 assertions)
exit=1

$ git checkout -- api/app/Support/Tenancy/CompanyScope.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR3 — the membership check removed from SetCurrentCompany (any membership of the named company admits)
mutated api/app/Domain/Tenancy/Http/Middleware/SetCurrentCompany.php
$ git diff --stat -- api web scripts
 api/app/Domain/Tenancy/Http/Middleware/SetCurrentCompany.php | 1 -
 1 file changed, 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=not a member' 'tests/Feature/Tenancy/SetCurrentCompanyTest.php' 2>&1
   PASS  Tests\Feature\Tenancy\SetCurrentCompanyTest
  ✓ a company the user is not a member of answers 403 with the same bod… 0.21s  
  Tests:    1 passed (2 assertions)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=cannot reach company A' 'tests/Feature/Tenancy/IsolationTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\IsolationTest
  ⨯ settings: company B cannot reach company A by naming it in X-Compan… 0.21s  
   FAILED  Tests\Feature\Tenancy\IsolationTest > settings: company B cannot…    
Failed asserting that 200 is identical to 403.
  Tests:    1 failed (1 assertions)
exit=1

$ git checkout -- api/app/Domain/Tenancy/Http/Middleware/SetCurrentCompany.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR4 — the disabled-membership check removed from the middleware
mutated api/app/Domain/Tenancy/Http/Middleware/SetCurrentCompany.php
$ git diff --stat -- api web scripts
 api/app/Domain/Tenancy/Http/Middleware/SetCurrentCompany.php | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=disabled membership answers 403' 'tests/Feature/Tenancy/SetCurrentCompanyTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\SetCurrentCompanyTest
  ⨯ a disabled membership answers 403 on the very next request           0.21s  
   FAILED  Tests\Feature\Tenancy\SetCurrentCompanyTest > a disabled membersh…   
Failed asserting that 200 is identical to 403.
  Tests:    1 failed (2 assertions)
exit=1

$ git checkout -- api/app/Domain/Tenancy/Http/Middleware/SetCurrentCompany.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR5 — the UUID format guard removed
mutated api/app/Domain/Tenancy/Http/Middleware/SetCurrentCompany.php
$ git diff --stat -- api web scripts
 api/app/Domain/Tenancy/Http/Middleware/SetCurrentCompany.php | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=malformed X-Company' 'tests/Feature/Tenancy/SetCurrentCompanyTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\SetCurrentCompanyTest
  ⨯ a malformed X-Company answers 403 and runs no query on company_user  0.20s  
   FAILED  Tests\Feature\Tenancy\SetCurrentCompanyTest > a malformed X-Compa…   
Failed asserting that 500 is identical to 403.
PDOException: SQLSTATE[22P02]: Invalid text representation: 7 ERROR:  invalid input syntax for type uuid: "not-a-uuid'; drop table companies;--"
#55 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/pestphp/pest/src/Support/ExceptionTrace.php(26): P\Tests\Feature\Tenancy\SetCurrentCompanyTest->{closure:Pest\Concerns\Testable::__callClosure():514}()
#56 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/pestphp/pest/src/Concerns/Testable.php(514): Pest\Support\ExceptionTrace::ensure(Object(Closure))
Next Illuminate\Database\QueryException: SQLSTATE[22P02]: Invalid text representation: 7 ERROR:  invalid input syntax for type uuid: "not-a-uuid'; drop table companies;--"
#53 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/pestphp/pest/src/Support/ExceptionTrace.php(26): P\Tests\Feature\Tenancy\SetCurrentCompanyTest->{closure:Pest\Concerns\Testable::__callClosure():514}()
#54 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/pestphp/pest/src/Concerns/Testable.php(514): Pest\Support\ExceptionTrace::ensure(Object(Closure))
SQLSTATE[22P02]: Invalid text representation: 7 ERROR:  invalid input syntax for type uuid: "not-a-uuid'; drop table companies;--"
  Tests:    1 failed (1 assertions)
exit=1

$ git checkout -- api/app/Domain/Tenancy/Http/Middleware/SetCurrentCompany.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR6 — SetCurrentCompany taken out of the middleware priority list
mutated api/bootstrap/app.php
$ git diff --stat -- api web scripts
 api/bootstrap/app.php | 1 -
 1 file changed, 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=route model binding' 'tests/Feature/Tenancy/SetCurrentCompanyTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\SetCurrentCompanyTest
  ⨯ route model binding of a company-owned model runs after the members… 0.21s  
   FAILED  Tests\Feature\Tenancy\SetCurrentCompanyTest > route model binding…   
Failed asserting that 500 is identical to 200.
#57 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/pestphp/pest/src/Support/ExceptionTrace.php(26): P\Tests\Feature\Tenancy\SetCurrentCompanyTest->{closure:Pest\Concerns\Testable::__callClosure():514}()
#58 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/pestphp/pest/src/Concerns/Testable.php(514): Pest\Support\ExceptionTrace::ensure(Object(Closure))
  Tests:    1 failed (1 assertions)
exit=1

$ git checkout -- api/bootstrap/app.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR7 — the creating hook no longer refuses a mismatched company_id
mutated api/app/Support/Tenancy/BelongsToCompany.php
$ git diff --stat -- api web scripts
 api/app/Support/Tenancy/BelongsToCompany.php | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=another company.s id throws' 'tests/Feature/Tenancy/TenancyCoreTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\TenancyCoreTest
  ⨯ creating a row with another company's id throws CompanyMismatch      0.19s  
   FAILED  Tests\Feature\Tenancy\TenancyCoreTest > creating a row with anoth…   
  Failed asserting that exception of type "App\Support\Tenancy\CompanyMismatch" is thrown.
  Tests:    1 failed (1 assertions)
exit=1

$ git checkout -- api/app/Support/Tenancy/BelongsToCompany.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR8 — the last-owner guard removed
mutated api/app/Domain/Tenancy/Actions/OwnerGuard.php
$ git diff --stat -- api web scripts
 api/app/Domain/Tenancy/Actions/OwnerGuard.php | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=last active owner' 'tests/Feature/Tenancy/MembersTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\MembersTest
  ⨯ the guard refuses to demote or disable the last active owner with (… 0.21s  
  ⨯ the guard refuses to demote or disable the last active owner with (… 0.02s  
  ⨯ demoting the last active owner answers 409 last_owner                0.04s  
  ⨯ disabling the last active owner answers 409 last_owner               0.03s  
   FAILED  Tests\Feature\Tenancy\MembersTest > the guard refuses to demote o…   
  Failed asserting that exception of type "App\Domain\Tenancy\Exceptions\LastOwner" is thrown.
   FAILED  Tests\Feature\Tenancy\MembersTest > the guard refuses to demote o…   
  Failed asserting that exception of type "App\Domain\Tenancy\Exceptions\LastOwner" is thrown.
   FAILED  Tests\Feature\Tenancy\MembersTest > demoting the last active owne…   
Failed asserting that 200 is identical to 409.
   FAILED  Tests\Feature\Tenancy\MembersTest > disabling the last active own…   
Failed asserting that 200 is identical to 409.
  Tests:    4 failed (4 assertions)
exit=1

$ git checkout -- api/app/Domain/Tenancy/Actions/OwnerGuard.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR9 — the guard counts owners before re-reading under its lock (a value read earlier)
mutated api/app/Domain/Tenancy/Actions/OwnerGuard.php
$ git diff --stat -- api web scripts
 api/app/Domain/Tenancy/Actions/OwnerGuard.php | 7 +++----
 1 file changed, 3 insertions(+), 4 deletions(-)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=counts owners from the database' 'tests/Feature/Tenancy/MembersTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\MembersTest
  ⨯ the guard counts owners from the database under its lock, not from…  0.22s  
   FAILED  Tests\Feature\Tenancy\MembersTest > the guard counts owners from…    
Failed asserting that 200 is identical to 409.
  Tests:    1 failed (1 assertions)
exit=1

$ git checkout -- api/app/Domain/Tenancy/Actions/OwnerGuard.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR10 — the FOR UPDATE lock on the company row removed
mutated api/app/Domain/Tenancy/Actions/OwnerGuard.php
$ git diff --stat -- api web scripts
 api/app/Domain/Tenancy/Actions/OwnerGuard.php | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never 'tests/Feature/Concurrency/OwnerLockTest.php' 2>&1
   FAIL  Tests\Feature\Concurrency\OwnerLockTest
  ⨯ two connections changing owners at once are serialised by the compa… 0.17s  
   FAILED  Tests\Feature\Concurrency\OwnerLockTest > two connections changin…   
  Failed asserting that null is an instance of class Illuminate\Database\QueryException.
  ➜  69▕     expect($error)->toBeInstanceOf(QueryException::class)
  Tests:    1 failed (1 assertions)
exit=1

$ git checkout -- api/app/Domain/Tenancy/Actions/OwnerGuard.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR11 — the rule "an admin cannot touch owners" removed
mutated api/app/Domain/Tenancy/Enums/CompanyRole.php
$ git diff --stat -- api web scripts
 api/app/Domain/Tenancy/Enums/CompanyRole.php | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=an admin cannot' 'tests/Feature/Tenancy/MembersTest.php' 'tests/Feature/Tenancy/InvitationsTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\MembersTest
  ⨯ an admin cannot make anyone an owner                                 0.23s  
  ⨯ an admin cannot change an owner's role                               0.03s  
  ⨯ an admin cannot disable an owner                                     0.03s  
   FAIL  Tests\Feature\Tenancy\InvitationsTest
  ⨯ an admin cannot invite an owner; an owner can                        0.04s  
  ⨯ an admin cannot resend or revoke an owner invitation                 0.04s  
   FAILED  Tests\Feature\Tenancy\MembersTest > an admin cannot make anyone a…   
Failed asserting that 200 is identical to 403.
   FAILED  Tests\Feature\Tenancy\MembersTest > an admin cannot change an own…   
Failed asserting that 200 is identical to 403.
   FAILED  Tests\Feature\Tenancy\MembersTest > an admin cannot disable an ow…   
Failed asserting that 200 is identical to 403.
   FAILED  Tests\Feature\Tenancy\InvitationsTest > an admin cannot invite an…   
Failed asserting that 201 is identical to 403.
   FAILED  Tests\Feature\Tenancy\InvitationsTest > an admin cannot resend or…   
exit=1

$ git checkout -- api/app/Domain/Tenancy/Enums/CompanyRole.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR12 — an invitation accepted by a different email (email check removed)
mutated api/app/Domain/Tenancy/Actions/AcceptInvitation.php
$ git diff --stat -- api web scripts
 api/app/Domain/Tenancy/Actions/AcceptInvitation.php | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=different email cannot accept' 'tests/Feature/Tenancy/AcceptInvitationTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\AcceptInvitationTest
  ⨯ a signed-in user with a different email cannot accept, and nothing…  0.24s  
   FAILED  Tests\Feature\Tenancy\AcceptInvitationTest > a signed-in user wit…   
Failed asserting that 200 is identical to 403.
  Tests:    1 failed (2 assertions)
exit=1

$ git checkout -- api/app/Domain/Tenancy/Actions/AcceptInvitation.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR13 — single use by read-then-write instead of the conditional update
mutated api/app/Domain/Tenancy/Actions/AcceptInvitation.php
$ git diff --stat -- api web scripts
 api/app/Domain/Tenancy/Actions/AcceptInvitation.php | 3 ---
 1 file changed, 3 deletions(-)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=accepted once|single use is enforced' 'tests/Feature/Tenancy/AcceptInvitationTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\AcceptInvitationTest
  ✓ an invitation can be accepted once: the second accept answers 404    0.24s  
  ⨯ single use is enforced by the database update, not by the value rea… 0.05s  
   FAILED  Tests\Feature\Tenancy\AcceptInvitationTest > single use is enforc…   
Failed asserting that 200 is identical to 404.
  Tests:    1 failed, 1 passed (6 assertions)
exit=1

$ git checkout -- api/app/Domain/Tenancy/Actions/AcceptInvitation.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR14 — expiry not checked on accept (both layers: the PHP check and the SQL condition)
mutated api/app/Domain/Tenancy/Actions/AcceptInvitation.php
mutated api/app/Domain/Tenancy/Actions/AcceptInvitation.php
$ git diff --stat -- api web scripts
 api/app/Domain/Tenancy/Actions/AcceptInvitation.php | 3 +--
 1 file changed, 1 insertion(+), 2 deletions(-)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=expired invitation cannot be accepted' 'tests/Feature/Tenancy/AcceptInvitationTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\AcceptInvitationTest
  ⨯ an expired invitation cannot be accepted                             0.24s  
   FAILED  Tests\Feature\Tenancy\AcceptInvitationTest > an expired invitatio…   
Failed asserting that 200 is identical to 404.
  Tests:    1 failed (2 assertions)
exit=1

$ git checkout -- api/app/Domain/Tenancy/Actions/AcceptInvitation.php
exit=0

$ git diff --stat -- api web scripts
exit=0

## BR15 — resend keeps the old link (no new token: the hash is not cleared and no new mail is sent)
mutated api/app/Domain/Tenancy/Actions/ResendInvitation.php
mutated api/app/Domain/Tenancy/Actions/ResendInvitation.php
$ git diff --stat -- api web scripts
 api/app/Domain/Tenancy/Actions/ResendInvitation.php | 2 --
 1 file changed, 2 deletions(-)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=resend issues a new token' 'tests/Feature/Tenancy/InvitationsTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\InvitationsTest
  ⨯ resend issues a new token, extends expiry by 14 days, makes the res… 0.24s  
   FAILED  Tests\Feature\Tenancy\InvitationsTest > resend issues a new token…   
  Tests:    1 failed (4 assertions)
exit=1

$ git checkout -- api/app/Domain/Tenancy/Actions/ResendInvitation.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR16 — the invite response includes the existing account's name
mutated api/app/Domain/Tenancy/Http/Resources/InvitationResource.php
$ git diff --stat -- api web scripts
 api/app/Domain/Tenancy/Http/Resources/InvitationResource.php | 1 +
 1 file changed, 1 insertion(+)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=has an account answers the same' 'tests/Feature/Tenancy/InvitationsTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\InvitationsTest
  ⨯ inviting an email that has an account answers the same and creates…  0.25s  
   FAILED  Tests\Feature\Tenancy\InvitationsTest > inviting an email that ha…   
  Failed asserting that two strings are identical.
  Tests:    1 failed (5 assertions)
exit=1

$ git checkout -- api/app/Domain/Tenancy/Http/Resources/InvitationResource.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR17 — the per-company invitation limit removed
mutated api/app/Domain/Tenancy/Actions/InvitationLimits.php
$ git diff --stat -- api web scripts
 api/app/Domain/Tenancy/Actions/InvitationLimits.php | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=31st send' 'tests/Feature/Tenancy/InvitationsTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\InvitationsTest
  ⨯ the 31st send in an hour for one company answers 429; another compa… 0.65s  
   FAILED  Tests\Feature\Tenancy\InvitationsTest > the 31st send in an hour…    
Failed asserting that 201 is identical to 429.
  Tests:    1 failed (31 assertions)
exit=1

$ git checkout -- api/app/Domain/Tenancy/Actions/InvitationLimits.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR18 — WithCompany lets a job without a company id inherit the current one
mutated api/app/Support/Tenancy/WithCompany.php
$ git diff --stat -- api web scripts
 api/app/Support/Tenancy/WithCompany.php | 5 ++++-
 1 file changed, 4 insertions(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=even when dispatched sync' 'tests/Feature/Tenancy/CompanyJobsTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\CompanyJobsTest
  ⨯ a job without a company id fails closed on a scoped query, even whe… 0.21s  
   FAILED  Tests\Feature\Tenancy\CompanyJobsTest > a job without a company i…   
  Failed asserting that exception of type "App\Support\Tenancy\NoCurrentCompany" is thrown.
  Tests:    1 failed (1 assertions)
exit=1

$ git checkout -- api/app/Support/Tenancy/WithCompany.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR19 — a withoutGlobalScopes() call in a file not listed in tenancy.md
mutated api/app/Domain/Tenancy/Http/Controllers/CompanyController.php
$ git diff --stat -- api web scripts
 api/app/Domain/Tenancy/Http/Controllers/CompanyController.php | 5 +++++
 1 file changed, 5 insertions(+)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=withoutGlobalScope' 'tests/Feature/Tenancy/TenancyArchTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\TenancyArchTest
  ⨯ withoutGlobalScope(s) appears only in files listed in tenancy.md     0.18s  
   FAILED  Tests\Feature\Tenancy\TenancyArchTest > withoutGlobalScope(s) app…   
  Failed asserting that two arrays are identical.
  Tests:    1 failed (1 assertions)
exit=1

$ git checkout -- api/app/Domain/Tenancy/Http/Controllers/CompanyController.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR20 — a raw DB::table('company_user') in a file not listed in tenancy.md
mutated api/app/Domain/Tenancy/Http/Controllers/MembersController.php
$ git diff --stat -- api web scripts
 api/app/Domain/Tenancy/Http/Controllers/MembersController.php | 5 +++++
 1 file changed, 5 insertions(+)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=no raw SQL' 'tests/Feature/Tenancy/TenancyArchTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\TenancyArchTest
  ⨯ no raw SQL names a company table outside files listed in tenancy.md  0.19s  
   FAILED  Tests\Feature\Tenancy\TenancyArchTest > no raw SQL names a compan…   
  Failed asserting that two arrays are identical.
  Tests:    1 failed (1 assertions)
exit=1

$ git checkout -- api/app/Domain/Tenancy/Http/Controllers/MembersController.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR21 — a company_id made nullable (scratch migration)
created api/database/migrations/2026_11_12_999999_br21_scratch.php
$ git diff --stat -- api web scripts
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=not null and leads an index' 'tests/Feature/Tenancy/TenancyArchTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\TenancyArchTest
  ⨯ every company_id column is not null and leads an index               0.19s  
   FAILED  Tests\Feature\Tenancy\TenancyArchTest > every company_id column i…   
  Failed asserting that two arrays are identical.
  Tests:    1 failed (4 assertions)
exit=1

removed api/database/migrations/2026_11_12_999999_br21_scratch.php
$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR22 — web: http.ts stops sending X-Company
mutated web/src/api/http.ts
$ git diff --stat -- api web scripts
 web/src/api/http.ts | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd web && npx vitest run src/api/http.spec.ts 2>&1
     × sends X-Company when a company is chosen, and not otherwise 2ms
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/api/http.spec.ts > apiFetch > sends X-Company when a company is chosen, and not otherwise
AssertionError: expected null to be '0192f0c8-0000-7000-8000-00000000000a' // Object.is equality
      Tests  1 failed | 6 passed (7)
exit=1

$ git checkout -- web/src/api/http.ts
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR23 — ruling C1: the inviter-authority check removed from accept
mutated api/app/Domain/Tenancy/Actions/AcceptInvitation.php
$ git diff --stat -- api web scripts
 api/app/Domain/Tenancy/Actions/AcceptInvitation.php | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=C1:' 'tests/Feature/Tenancy/AcceptInvitationTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\AcceptInvitationTest
  ⨯ C1: an invitation from an inviter whose membership is now disabled…  0.24s  
  ⨯ C1: a pending owner invitation dies when its inviter is demoted fro… 0.05s  
  ⨯ C1: an invitation dies when its inviter is demoted from admin to me… 0.04s  
  ⨯ C1: an invitation whose inviter is gone (invited_by null) cannot be… 0.04s  
  ✓ C1: the list flags an invitation whose inviter is no longer allowed… 0.06s  
   FAILED  Tests\Feature\Tenancy\AcceptInvitationTest > C1: an invitation fr…   
Failed asserting that 200 is identical to 404.
   FAILED  Tests\Feature\Tenancy\AcceptInvitationTest > C1: a pending owner…    
Failed asserting that 200 is identical to 404.
   FAILED  Tests\Feature\Tenancy\AcceptInvitationTest > C1: an invitation di…   
Failed asserting that 200 is identical to 404.
   FAILED  Tests\Feature\Tenancy\AcceptInvitationTest > C1: an invitation wh…   
Failed asserting that 200 is identical to 404.
  Tests:    4 failed, 1 passed (16 assertions)
exit=1

$ git checkout -- api/app/Domain/Tenancy/Actions/AcceptInvitation.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR24 — ruling C2: the no-referrer meta tag removed from the page
mutated web/index.html
$ git diff --stat -- api web scripts
 web/index.html | 1 -
 1 file changed, 1 deletion(-)
exit=0

$ scripts/smoke-web.sh 2>&1
PASS  build: 17 files in dist/
PASS  CSP meta tag present and strict: "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; base-uri 'self'; form-action 'self'; object-src 'none'"
FAIL  dist/index.html has no <meta name="referrer" content="no-referrer">
exit=1

$ git checkout -- web/index.html
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

```

## BR3 rerun after strengthening the test (verbatim)

```text
## BR3 — the membership check removed from SetCurrentCompany (any membership of the named company admits)
mutated api/app/Domain/Tenancy/Http/Middleware/SetCurrentCompany.php
$ git diff --stat -- api web scripts
 api/app/Domain/Tenancy/Http/Middleware/SetCurrentCompany.php | 1 -
 1 file changed, 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=not a member' 'tests/Feature/Tenancy/SetCurrentCompanyTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\SetCurrentCompanyTest
  ⨯ a company the user is not a member of answers 403 with the same bod… 0.21s  
   FAILED  Tests\Feature\Tenancy\SetCurrentCompanyTest > a company the user…    
Failed asserting that 200 is identical to 403.
  Tests:    1 failed (1 assertions)
exit=1

$ cd api && vendor/bin/pest --colors=never '--filter=cannot reach company A' 'tests/Feature/Tenancy/IsolationTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\IsolationTest
  ⨯ settings: company B cannot reach company A by naming it in X-Compan… 0.21s  
   FAILED  Tests\Feature\Tenancy\IsolationTest > settings: company B cannot…    
Failed asserting that 200 is identical to 403.
  Tests:    1 failed (1 assertions)
exit=1

$ git checkout -- api/app/Domain/Tenancy/Http/Middleware/SetCurrentCompany.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

```

## Review fix F1: BR25–BR27 (verbatim)

```text
## BR25 — review F1 (a): bulk writes accept another company id (the row check removed)
mutated api/app/Support/Tenancy/CompanyBuilder.php
$ git diff --stat -- api web scripts
 api/app/Support/Tenancy/CompanyBuilder.php | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=bulk write with another company' 'tests/Feature/Tenancy/WritePathsTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\WritePathsTest
  ⨯ a bulk write with another company's id is refused and writes nothin… 0.21s  
  ⨯ a bulk write with another company's id is refused and writes nothin… 0.02s  
  ⨯ a bulk write with another company's id is refused and writes nothin… 0.02s  
  ⨯ a bulk write with another company's id is refused and writes nothin… 0.02s  
  ⨯ a bulk write with another company's id is refused and writes nothin… 0.02s  
  ⨯ a bulk write with another company's id is refused and writes nothin… 0.02s  
  ⨯ a bulk write with another company's id is refused and writes nothin… 0.02s  
  ⨯ a bulk write with another company's id is refused and writes nothin… 0.02s  
   FAILED  Tests\Feature\Tenancy\WritePathsTest > a bulk wri…  LogicException   
  ➜  67▕         throw new LogicException('expected CompanyMismatch');
   FAILED  Tests\Feature\Tenancy\WritePathsTest > a bulk wri…  LogicException   
  ➜  67▕         throw new LogicException('expected CompanyMismatch');
   FAILED  Tests\Feature\Tenancy\WritePathsTest > a bulk wri…  LogicException   
  ➜  67▕         throw new LogicException('expected CompanyMismatch');
   FAILED  Tests\Feature\Tenancy\WritePathsTest > a bulk write wi…  TypeError   
exit=2

$ git checkout -- api/app/Support/Tenancy/CompanyBuilder.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR25b — review F1 (a): company-owned models no longer use CompanyBuilder
mutated api/app/Support/Tenancy/BelongsToCompany.php
$ git diff --stat -- api web scripts
 api/app/Support/Tenancy/BelongsToCompany.php | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=bulk write|CompanyBuilder' 'tests/Feature/Tenancy/WritePathsTest.php' 'tests/Feature/Tenancy/TenancyArchTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\WritePathsTest
  ⨯ a bulk write with another company's id is refused and writes nothin… 0.19s  
  ⨯ a bulk write with another company's id is refused and writes nothin… 0.02s  
  ⨯ a bulk write with another company's id is refused and writes nothin… 0.02s  
  ⨯ a bulk write with another company's id is refused and writes nothin… 0.02s  
  ⨯ a bulk write with another company's id is refused and writes nothin… 0.01s  
  ⨯ a bulk write with another company's id is refused and writes nothin… 0.01s  
  ⨯ a bulk write with another company's id is refused and writes nothin… 0.01s  
  ⨯ a bulk write with another company's id is refused and writes nothin… 0.01s  
  ✓ a bulk write with no current company throws and writes nothing with… 0.02s  
  ✓ a bulk write with no current company throws and writes nothing with… 0.01s  
  ✓ a bulk write with no current company throws and writes nothing with… 0.01s  
  ✓ a bulk write with no current company throws and writes nothing with… 0.01s  
  ✓ a bulk write with no current company throws and writes nothing with… 0.01s  
  ✓ a bulk write with no current company throws and writes nothing with… 0.01s  
  ✓ a bulk write with no current company throws and writes nothing with… 0.01s  
exit=2

$ git checkout -- api/app/Support/Tenancy/BelongsToCompany.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR26 — review F1 (b): a builder update may set company_id
mutated api/app/Support/Tenancy/CompanyBuilder.php
$ git diff --stat -- api web scripts
 api/app/Support/Tenancy/CompanyBuilder.php | 2 --
 1 file changed, 2 deletions(-)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=builder update that sets company_id|quiet save' 'tests/Feature/Tenancy/WritePathsTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\WritePathsTest
  ⨯ a builder update that sets company_id is refused and changes nothin… 0.19s  
  ⨯ a builder update that sets company_id is refused and changes nothin… 0.02s  
  ⨯ a quiet save cannot move a row to another company, though it fires…  0.02s  
   FAILED  Tests\Feature\Tenancy\WritePathsTest > a builder…   QueryException   
  SQLSTATE[23502]: Not null violation: 7 ERROR:  null value in column "company_id" of relation "company_user" violates not-null constraint
   FAILED  Tests\Feature\Tenancy\WritePathsTest > a builder…   QueryException   
  SQLSTATE[23502]: Not null violation: 7 ERROR:  null value in column "company_id" of relation "company_user" violates not-null constraint
   FAILED  Tests\Feature\Tenancy\WritePathsTest > a quiet sa…  LogicException   
  ➜ 161▕         throw new LogicException('expected CompanyMismatch');
  Tests:    3 failed (0 assertions)
exit=2

$ git checkout -- api/app/Support/Tenancy/CompanyBuilder.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR27 — review F1 (c): a quiet write in a file not listed in tenancy.md
mutated api/app/Domain/Tenancy/Actions/RevokeInvitation.php
$ git diff --stat -- api web scripts
 api/app/Domain/Tenancy/Actions/RevokeInvitation.php | 2 ++
 1 file changed, 2 insertions(+)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=quiet writes and builder escapes' 'tests/Feature/Tenancy/TenancyArchTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\TenancyArchTest
  ⨯ quiet writes and builder escapes appear only in files listed under…  0.18s  
   FAILED  Tests\Feature\Tenancy\TenancyArchTest > quiet writes and builder…    
  Failed asserting that two arrays are identical.
  Tests:    1 failed (1 assertions)
exit=1

$ git checkout -- api/app/Domain/Tenancy/Actions/RevokeInvitation.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0
```

## BR26 rerun after the test fix (verbatim)

```text
## BR26 — review F1 (b): a builder update may set company_id
mutated api/app/Support/Tenancy/CompanyBuilder.php
$ git diff --stat -- api web scripts
 api/app/Support/Tenancy/CompanyBuilder.php | 2 --
 1 file changed, 2 deletions(-)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=builder update that sets company_id|quiet save' 'tests/Feature/Tenancy/WritePathsTest.php' 2>&1
   FAIL  Tests\Feature\Tenancy\WritePathsTest
  ⨯ a builder update that sets company_id is refused and changes nothin… 0.19s  
  ⨯ a builder update that sets company_id is refused and changes nothin… 0.02s  
  ⨯ a quiet save cannot move a row to another company, though it fires…  0.02s  
   FAILED  Tests\Feature\Tenancy\WritePathsTest > a builder…   LogicException   
  ➜ 115▕         throw new LogicException('expected CompanyMismatch');
   FAILED  Tests\Feature\Tenancy\WritePathsTest > a builder…   LogicException   
  ➜ 115▕         throw new LogicException('expected CompanyMismatch');
   FAILED  Tests\Feature\Tenancy\WritePathsTest > a quiet sa…  LogicException   
  ➜ 157▕         throw new LogicException('expected CompanyMismatch');
  Tests:    3 failed (0 assertions)
exit=2

$ git checkout -- api/app/Support/Tenancy/CompanyBuilder.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0
```
