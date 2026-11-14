# P1-07 break-reverts

Status: Complete (BR1–BR4, C1a–C1c, BR7–BR20; walk fixes WF1–WF7s; local) · 2026-11-15 · Author: Claude Code · Branch
`chunk/p1-07-admin`

Each case mutates the one line its claim depends on, runs the tests that guard the claim, and
restores the file from a backup copy (a short script, not committed; `git status` afterwards shows
nothing changed). Every mutation of a database guard points at a code path, never at data. The
output below is the failing lines of each run, verbatim.

**Plan numbering:**
- C1's three break-reverts (replay, the lockout, the tolerance) are C1a–C1c.
- The plan's BR5 and BR6 (lockout and replay) are C1a and C1b here.
- BR16 ("no IP stored") is proven through the device label: the raw User-Agent and any IP column are
  absent (`DevicesTest`); the mutation stores the raw User-Agent.
- BR18–BR20 cover the web: step-up retry, the non-modal panel (C4) and the Admin menu item.

| # | Claim | File | Failing check | Result |
|---|---|---|---|---|
| BR1 | The admin area needs the second factor (D5) | `RequireSecondFactor.php` | Admin/AdminAccessTest.php Admin/SecondFactorTest.php | **Failed as expected** |
| BR2 | A pass is bound to the one token that entered the code (P1) | `SecondFactors.php` | Admin/SecondFactorTest.php | **Failed as expected** |
| BR3 | A pass lasts 12 hours (P2) | `RequireSecondFactor.php` | Admin/SecondFactorTest.php | **Failed as expected** |
| BR4 | Sensitive actions need a code from the last 15 minutes (P3) | `RequireSecondFactor.php` | Admin/AdminAccessTest.php | **Failed as expected** |
| C1a | The lockout is one SQL condition: a locked factor reserves no attempt (C1) | `SecondFactors.php` | Admin/SecondFactorTest.php | **Failed as expected** |
| C1b | An accepted code cannot be accepted again (replay, C1) | `SecondFactors.php` | Admin/SecondFactorTest.php | **Failed as expected** |
| C1c | At most one time step of tolerance each side (C1) | `Totp.php` | Admin/TotpTest.php Admin/SecondFactorTest.php | **Failed as expected** |
| BR7 | Enrolment only while an operator has opened it (P6) | `SecondFactors.php` | Admin/SecondFactorTest.php | **Failed as expected** |
| BR8 | The secret is never returned after enrolment (C1) | `SecondFactors.php` | Admin/SecondFactorTest.php | **Failed as expected** |
| BR9 | The admin area is invisible: 404, not 403 (D2) | `RequirePlatformAdmin.php` | Admin/AdminAccessTest.php | **Failed as expected** |
| BR10 | Cross-tenant reads only in the files tenancy.md lists (X7) | `CompaniesController.php` | Tenancy/TenancyArchTest.php | **Failed as expected** |
| BR11 | The console reads about companies, never into them (D3) | `AdminCompanies.php` | Admin/AdminArchTest.php | **Failed as expected** |
| BR12 | The last owner of a company cannot be disabled (TD-021) | `DisableUser.php` | Admin/AdminUsersTest.php | **Failed as expected** |
| BR13 | A suspended company is refused at its members' next request | `SetCurrentCompany.php` | Admin/AdminCompaniesTest.php | **Failed as expected** |
| BR14 | Another person's device cannot be signed out | `Devices.php` | Identity/DevicesTest.php | **Failed as expected** |
| BR15 | The last owner cannot leave (TD-022) | `LeaveCompany.php` | Tenancy/LeaveCompanyTest.php | **Failed as expected** |
| BR16 | The raw User-Agent is never stored (P8) | `Devices.php` | Identity/DevicesTest.php | **Failed as expected** |
| BR17 | EN/ES parity of the new text | `es.json` | npm run i18n:check | **Failed as expected** |
| BR18 | A stale code makes the action ask and retry (step-up in the web) | `adminStore.ts` | npx vitest run src/shared/admin | **Failed as expected** |
| BR19 | The Sícala panel is not modal on desktop (P13 = B, C4) | `SicalaPanel.vue` | npx vitest run src/shared/sicala/SicalaPanel.spec.ts | **Failed as expected** |
| BR20 | Admin appears in the menu for platform admins only (D2) | `NavMenu.vue` | npx vitest run src/shared/layout/AppShell.spec.ts | **Failed as expected** |

## BR1 — The admin area needs the second factor (D5)

Mutation in `api/app/Domain/Admin/Http/Middleware/RequireSecondFactor.php`:

```diff
@@ -20,9 +20,6 @@
     /** @param  Closure(Request): Response  $next */
     public function handle(Request $request, Closure $next, string $freshness = 'session'): Response
     {
-        if (! SecondFactors::requestPassedWithin($request, SecondFactors::LIFETIME_HOURS * 60)) {
-            throw new SecondFactorRequired;
-        }
         if ($freshness === 'fresh' && ! SecondFactors::requestPassedWithin($request, SecondFactors::STEP_UP_MINUTES)) {
             throw new SecondFactorStale;
         }
```

```
$ cd api && php -d memory_limit=1G vendor/bin/pest tests/Feature/Admin/AdminAccessTest.php tests/Feature/Admin/SecondFactorTest.php
  ⨯ a platform admin whose device has not passed the second factor reac… 0.05s  
  ⨯ a pass is bound to the token that entered the code: another device…  0.04s  
  ⨯ a pass lasts 12 hours (P2)                                           0.03s  
   FAILED  Tests\Feature\Admin\AdminAccessTest > a platform admin whose devi…   
Failed asserting that 200 is identical to 403.
   FAILED  Tests\Feature\Admin\SecondFactorTest > a pass is bound to the tok…   
  Expected response status code [403] but received 200.
Failed asserting that 200 is identical to 403.
   FAILED  Tests\Feature\Admin\SecondFactorTest > a pass lasts 12 hours (P2)    
  Expected response status code [403] but received 200.
Failed asserting that 200 is identical to 403.
  Tests:    3 failed, 20 passed (246 assertions)
exit=1
```

Restored from the backup copy.

## BR2 — A pass is bound to the one token that entered the code (P1)

Mutation in `api/app/Domain/Identity/Services/SecondFactors.php`:

```diff
@@ -315,7 +315,7 @@
     private function pass(PersonalAccessToken $token): void
     {
         $now = now();
-        PersonalAccessToken::query()->whereKey($token->getKey())->update(['second_factor_at' => $now]);
+        PersonalAccessToken::query()->where('tokenable_id', $token->getAttribute('tokenable_id'))->update(['second_factor_at' => $now]);
         $token->setAttribute('second_factor_at', $now);
     }
 
```

```
$ cd api && php -d memory_limit=1G vendor/bin/pest tests/Feature/Admin/SecondFactorTest.php
  ⨯ a pass is bound to the token that entered the code: another device…  0.03s  
   FAILED  Tests\Feature\Admin\SecondFactorTest > a pass is bound to the tok…   
  Failed asserting that '2026-11-14 19:10:00' is null.
  Tests:    1 failed, 13 passed (97 assertions)
exit=1
```

Restored from the backup copy.

## BR3 — A pass lasts 12 hours (P2)

Mutation in `api/app/Domain/Admin/Http/Middleware/RequireSecondFactor.php`:

```diff
@@ -20,7 +20,7 @@
     /** @param  Closure(Request): Response  $next */
     public function handle(Request $request, Closure $next, string $freshness = 'session'): Response
     {
-        if (! SecondFactors::requestPassedWithin($request, SecondFactors::LIFETIME_HOURS * 60)) {
+        if (! SecondFactors::requestPassedWithin($request, PHP_INT_MAX)) {
             throw new SecondFactorRequired;
         }
         if ($freshness === 'fresh' && ! SecondFactors::requestPassedWithin($request, SecondFactors::STEP_UP_MINUTES)) {
```

```
$ cd api && php -d memory_limit=1G vendor/bin/pest tests/Feature/Admin/SecondFactorTest.php
  ⨯ a pass is bound to the token that entered the code: another device…  0.03s  
  ⨯ a pass lasts 12 hours (P2)                                           0.02s  
   FAILED  Tests\Feature\Admin\SecondFactorTest > a pass is bound to the tok…   
  Expected response status code [200] but received 403.
Failed asserting that 403 is identical to 200.
   FAILED  Tests\Feature\Admin\SecondFactorTest > a pass lasts 12 hours (P2)    
  Expected response status code [200] but received 403.
Failed asserting that 403 is identical to 200.
  Tests:    2 failed, 12 passed (96 assertions)
exit=1
```

Restored from the backup copy.

## BR4 — Sensitive actions need a code from the last 15 minutes (P3)

Mutation in `api/app/Domain/Admin/Http/Middleware/RequireSecondFactor.php`:

```diff
@@ -23,7 +23,7 @@
         if (! SecondFactors::requestPassedWithin($request, SecondFactors::LIFETIME_HOURS * 60)) {
             throw new SecondFactorRequired;
         }
-        if ($freshness === 'fresh' && ! SecondFactors::requestPassedWithin($request, SecondFactors::STEP_UP_MINUTES)) {
+        if (false && $freshness === 'fresh' && ! SecondFactors::requestPassedWithin($request, SecondFactors::STEP_UP_MINUTES)) {
             throw new SecondFactorStale;
         }
 
```

```
$ cd api && php -d memory_limit=1G vendor/bin/pest tests/Feature/Admin/AdminAccessTest.php
  ⨯ a sensitive action needs a pass from the last 15 minutes (step-up)   0.03s  
   FAILED  Tests\Feature\Admin\AdminAccessTest > a sensitive action needs a…    
Failed asserting that two strings are identical.
  Tests:    1 failed, 8 passed (168 assertions)
exit=1
```

Restored from the backup copy.

## C1a — The lockout is one SQL condition: a locked factor reserves no attempt (C1)

Mutation in `api/app/Domain/Identity/Services/SecondFactors.php`:

```diff
@@ -290,7 +290,7 @@
                 locked_until = case when (case when locked_until is not null and locked_until <= ?::timestamp then 1 else failed_attempts + 1 end) >= ?
                     then ?::timestamp + make_interval(mins => ?) else null end,
                 updated_at = ?::timestamp
-            where user_id = ? and (locked_until is null or locked_until <= ?::timestamp)
+            where user_id = ? and (true or locked_until <= ?::timestamp)
             returning failed_attempts, locked_until',
             [$now, $now, self::MAX_ATTEMPTS, $now, self::LOCK_MINUTES, $now, $user->id, $now],
         );
```

```
$ cd api && php -d memory_limit=1G vendor/bin/pest tests/Feature/Admin/SecondFactorTest.php
  ⨯ five wrong codes lock the second factor for 15 minutes; a right cod… 0.05s  
  ⨯ the lockout is one SQL condition: a row locked in the database refu… 0.02s  
   FAILED  Tests\Feature\Admin\SecondFactorTest > five wrong codes lock the…    
  Expected response status code [429] but received 200.
Failed asserting that 200 is identical to 429.
   FAILED  Tests\Feature\Admin\SecondFactorTest > the lockout is one SQL con…   
  Expected response status code [429] but received 200.
Failed asserting that 200 is identical to 429.
  Tests:    2 failed, 12 passed (95 assertions)
exit=1
```

Restored from the backup copy.

## C1b — An accepted code cannot be accepted again (replay, C1)

Mutation in `api/app/Domain/Identity/Services/SecondFactors.php`:

```diff
@@ -266,7 +266,7 @@
         }
         // No replay (C1): a step is accepted once, and only after the last accepted one.
         $accepted = DB::selectOne(
-            'update user_second_factors set last_step = ?, failed_attempts = 0, locked_until = null, updated_at = ?::timestamp where user_id = ? and (last_step is null or last_step < ?) returning id',
+            'update user_second_factors set last_step = ?, failed_attempts = 0, locked_until = null, updated_at = ?::timestamp where user_id = ? and (last_step is null or last_step <= ? or true) returning id',
             [$step, now()->format('Y-m-d H:i:s.u'), $user->id, $step],
         );
         if ($accepted === null) {
```

```
$ cd api && php -d memory_limit=1G vendor/bin/pest tests/Feature/Admin/SecondFactorTest.php
  ⨯ a code is accepted once: replay is refused, even within its 30 seco… 0.03s  
  ⨯ replay is one SQL condition: a row whose last step is the current o… 0.02s  
   FAILED  Tests\Feature\Admin\SecondFactorTest > a code is accepted once: r…   
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
   FAILED  Tests\Feature\Admin\SecondFactorTest > replay is one SQL conditio…   
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
  Tests:    2 failed, 12 passed (98 assertions)
exit=1
```

Restored from the backup copy.

## C1c — At most one time step of tolerance each side (C1)

Mutation in `api/app/Domain/Identity/Services/Totp.php`:

```diff
@@ -20,7 +20,7 @@
 
     public const DIGITS = 6;
 
-    public const TOLERANCE = 1;
+    public const TOLERANCE = 2;
 
     private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
 
```

```
$ cd api && php -d memory_limit=1G vendor/bin/pest tests/Feature/Admin/TotpTest.php tests/Feature/Admin/SecondFactorTest.php
  ⨯ one time step of tolerance each side, and no more (C1)               0.01s  
  ⨯ one step of tolerance each side, and no more                         0.02s  
   FAILED  Tests\Feature\Admin\TotpTest > one time step of tolerance each si…   
  Failed asserting that 59999998 is null.
   FAILED  Tests\Feature\Admin\SecondFactorTest > one step of tolerance each…   
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
  Tests:    2 failed, 28 passed (121 assertions)
exit=1
```

Restored from the backup copy.

## BR7 — Enrolment only while an operator has opened it (P6)

Mutation in `api/app/Domain/Identity/Services/SecondFactors.php`:

```diff
@@ -326,7 +326,7 @@
         if ($factor?->confirmed_at !== null) {
             throw new AlreadyEnrolled;
         }
-        if ($factor === null || $factor->enrolment_open_until === null || ! $factor->enrolment_open_until->isFuture()) {
+        if ($factor === null) {
             throw new EnrolmentClosed;
         }
 
```

```
$ cd api && php -d memory_limit=1G vendor/bin/pest tests/Feature/Admin/SecondFactorTest.php
  ⨯ an expired enrolment window is closed                                0.03s  
   FAILED  Tests\Feature\Admin\SecondFactorTest > an expired enrolment windo…   
  Expected response status code [409] but received 200.
Failed asserting that 200 is identical to 409.
  Tests:    1 failed, 13 passed (99 assertions)
exit=1
```

Restored from the backup copy.

## BR8 — The secret is never returned after enrolment (C1)

Mutation in `api/app/Domain/Identity/Services/SecondFactors.php`:

```diff
@@ -114,6 +114,7 @@
             'enrolmentOpen' => $factor !== null && $factor->confirmed_at === null && $factor->enrolment_open_until?->isFuture() === true,
             'verifiedUntil' => $passed === null || $passed->copy()->addHours(self::LIFETIME_HOURS)->isPast() ? null : $passed->copy()->addHours(self::LIFETIME_HOURS)->toIso8601String(),
             'lockedUntil' => $locked !== null && $locked->isFuture() ? $locked->toIso8601String() : null,
+            'secret' => $factor?->secret_encrypted,
         ];
     }
 
```

```
$ cd api && php -d memory_limit=1G vendor/bin/pest tests/Feature/Admin/SecondFactorTest.php
  ⨯ enrolment works only while an operator has opened it, and the secre… 0.43s  
   FAILED  Tests\Feature\Admin\SecondFactorTest > enrolment works only while…   
  Tests:    1 failed, 13 passed (99 assertions)
exit=1
```

Restored from the backup copy.

## BR9 — The admin area is invisible: 404, not 403 (D2)

Mutation in `api/app/Domain/Admin/Http/Middleware/RequirePlatformAdmin.php`:

```diff
@@ -19,7 +19,7 @@
     public function handle(Request $request, Closure $next): Response
     {
         if (! PlatformAdmins::is($request)) {
-            throw new NotFoundHttpException;
+            throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
         }
 
         return $next($request);
```

```
$ cd api && php -d memory_limit=1G vendor/bin/pest tests/Feature/Admin/AdminAccessTest.php
  ⨯ the admin area does not exist for anyone but a platform admin (404)… 0.04s  
  ⨯ the admin area does not exist for anyone but a platform admin (404)… 0.02s  
  ⨯ the admin area does not exist for anyone but a platform admin (404)… 0.02s  
  ⨯ the admin area does not exist for anyone but a platform admin (404)… 0.02s  
  ⨯ the admin area does not exist for anyone but a platform admin (404)… 0.02s  
  ⨯ a disabled platform admin is refused (401); a demoted one is refuse… 0.02s  
   FAILED  Tests\Feature\Admin\AdminAccessTest > the admin area does not exi…   
Failed asserting that 403 is identical to 404.
   FAILED  Tests\Feature\Admin\AdminAccessTest > the admin area does not exi…   
Failed asserting that 403 is identical to 404.
   FAILED  Tests\Feature\Admin\AdminAccessTest > the admin area does not exi…   
Failed asserting that 403 is identical to 404.
   FAILED  Tests\Feature\Admin\AdminAccessTest > the admin area does not exi…   
Failed asserting that 403 is identical to 404.
   FAILED  Tests\Feature\Admin\AdminAccessTest > the admin area does not exi…   
Failed asserting that 403 is identical to 404.
   FAILED  Tests\Feature\Admin\AdminAccessTest > a disabled platform admin i…   
  Expected response status code [404] but received 403.
Failed asserting that 403 is identical to 404.
  Tests:    6 failed, 3 passed (92 assertions)
exit=1
```

Restored from the backup copy.

## BR10 — Cross-tenant reads only in the files tenancy.md lists (X7)

Mutation in `api/app/Domain/Admin/Http/Controllers/CompaniesController.php`:

```diff
@@ -29,6 +29,7 @@
      */
     public function index(AdminListRequest $request): JsonResponse
     {
+        \Illuminate\Support\Facades\DB::table('company_user')->count();
         $page = $this->companies->page($request->filter('query'), $request->filter('cursor'), $request->limit());
 
         return response()->json(['data' => $page['items'], 'meta' => ['nextCursor' => $page['nextCursor']]]);
```

```
$ cd api && php -d memory_limit=1G vendor/bin/pest tests/Feature/Tenancy/TenancyArchTest.php
  ⨯ no raw SQL names a company table outside files listed in tenancy.md  0.02s  
   FAILED  Tests\Feature\Tenancy\TenancyArchTest > no raw SQL names a compan…   
  Failed asserting that two arrays are identical.
  +    0 => 'app/Domain/Admin/Http/Controllers/CompaniesController.php',
  Tests:    1 failed, 8 passed (36 assertions)
exit=1
```

Restored from the backup copy.

## BR11 — The console reads about companies, never into them (D3)

Mutation in `api/app/Domain/Tenancy/Services/AdminCompanies.php`:

```diff
@@ -8,6 +8,7 @@
 use App\Domain\Tenancy\Actions\SetCompanyStatus;
 use App\Domain\Tenancy\Enums\CompanyStatus;
 use App\Domain\Tenancy\Models\Company;
+use App\Domain\Tenancy\Models\Invitation;
 use Illuminate\Database\Eloquent\Builder;
 use Illuminate\Support\Facades\DB;
 
```

```
$ cd api && php -d memory_limit=1G vendor/bin/pest tests/Feature/Admin/AdminArchTest.php
  ⨯ the console reads about companies, never into them (D3)              0.02s  
   FAILED  Tests\Feature\Admin\AdminArchTest > the console reads about compa…   
  Failed asserting that two arrays are identical.
  +    0 => 'app/Domain/Tenancy/Services/AdminCompanies.php names Tenancy\Models\Invitation',
  Tests:    1 failed, 2 passed (19 assertions)
exit=1
```

Restored from the backup copy.

## BR12 — The last owner of a company cannot be disabled (TD-021)

Mutation in `api/app/Domain/Identity/Actions/DisableUser.php`:

```diff
@@ -28,7 +28,7 @@
     public function __invoke(User $user, ?string $actorId = null): int
     {
         $revoked = DB::transaction(function () use ($user, $actorId): int {
-            if ($this->companies->lastOwnerOf($user->id) !== []) {
+            if (false && $this->companies->lastOwnerOf($user->id) !== []) {
                 throw new LastOwnerOfCompanies;
             }
             $user->forceFill(['status' => UserStatus::Disabled])->save();
```

```
$ cd api && php -d memory_limit=1G vendor/bin/pest tests/Feature/Admin/AdminUsersTest.php
  ⨯ the last active owner of a company cannot be disabled; the console…  0.03s  
   FAILED  Tests\Feature\Admin\AdminUsersTest > the last active owner of a c…   
  Expected response status code [409] but received 200.
Failed asserting that 200 is identical to 409.
  Tests:    1 failed, 5 passed (21 assertions)
exit=1
```

Restored from the backup copy.

## BR13 — A suspended company is refused at its members' next request

Mutation in `api/app/Domain/Tenancy/Http/Middleware/SetCurrentCompany.php`:

```diff
@@ -59,7 +59,7 @@
         if ($membership->status !== MembershipStatus::Active) {
             $this->deny('membership_'.$membership->status->value);
         }
-        if ($membership->company?->status !== CompanyStatus::Active) {
+        if (false && $membership->company?->status !== CompanyStatus::Active) {
             $this->deny('company_suspended');
         }
 
```

```
$ cd api && php -d memory_limit=1G vendor/bin/pest tests/Feature/Admin/AdminCompaniesTest.php
  ⨯ suspending cuts the members off at their next request, tells each o… 0.06s  
   FAILED  Tests\Feature\Admin\AdminCompaniesTest > suspending cuts the memb…   
  Expected response status code [403] but received 200.
Failed asserting that 200 is identical to 403.
  Tests:    1 failed, 5 passed (35 assertions)
exit=1
```

Restored from the backup copy.

## BR14 — Another person's device cannot be signed out

Mutation in `api/app/Domain/Identity/Services/Devices.php`:

```diff
@@ -93,7 +93,6 @@
     {
         [$user] = self::from($request);
         $deleted = PersonalAccessToken::query()->whereKey($tokenId)
-            ->where('tokenable_type', $user->getMorphClass())->where('tokenable_id', $user->id)
             ->delete();
         if ($deleted !== 1) {
             throw new NotFoundHttpException;
```

```
$ cd api && php -d memory_limit=1G vendor/bin/pest tests/Feature/Identity/DevicesTest.php
  ⨯ a person signs one device out; it is refused at once; another perso… 0.05s  
   FAILED  Tests\Feature\Identity\DevicesTest > a person signs one device ou…   
  Expected response status code [404] but received 204.
Failed asserting that 204 is identical to 404.
  Tests:    1 failed, 11 passed (49 assertions)
exit=1
```

Restored from the backup copy.

## BR15 — The last owner cannot leave (TD-022)

Mutation in `api/app/Domain/Tenancy/Actions/LeaveCompany.php`:

```diff
@@ -38,7 +38,7 @@
 
             $owners = Membership::query()->where('role', CompanyRole::Owner)->where('status', MembershipStatus::Active)->whereKeyNot($membership->id)->pluck('user_id');
             $isActiveOwner = $membership->role === CompanyRole::Owner && $membership->status === MembershipStatus::Active;
-            if ($isActiveOwner && $owners->isEmpty()) {
+            if (false && $isActiveOwner && $owners->isEmpty()) {
                 throw new LastOwner;
             }
 
```

```
$ cd api && php -d memory_limit=1G vendor/bin/pest tests/Feature/Tenancy/LeaveCompanyTest.php
  ⨯ an owner can leave while another active owner remains; the last act… 0.04s  
   FAILED  Tests\Feature\Tenancy\LeaveCompanyTest > an owner can leave while…   
  Expected response status code [409] but received 204.
Failed asserting that 204 is identical to 409.
  Tests:    1 failed, 4 passed (28 assertions)
exit=1
```

Restored from the backup copy.

## BR16 — The raw User-Agent is never stored (P8)

Mutation in `api/app/Domain/Identity/Services/Devices.php`:

```diff
@@ -38,8 +38,8 @@
     /** "Browser on System", "Browser", or null when nothing is recognised. */
     public static function label(?string $userAgent): ?string
     {
-        if ($userAgent === null || $userAgent === '') {
-            return null;
+        if ($userAgent !== null) {
+            return substr($userAgent, 0, 64);
         }
         $browser = match (true) {
             str_contains($userAgent, 'Edg/') => 'Edge',
```

```
$ cd api && php -d memory_limit=1G vendor/bin/pest tests/Feature/Identity/DevicesTest.php
  ⨯ the device label is the browser and system family, and nothing else… 0.38s  
  ⨯ the device label is the browser and system family, and nothing else… 0.01s  
  ⨯ the device label is the browser and system family, and nothing else… 0.01s  
  ⨯ the device label is the browser and system family, and nothing else… 0.01s  
  ⨯ the device label is the browser and system family, and nothing else… 0.01s  
  ⨯ signing in records the device label on the token, never the raw Use… 0.05s  
  ⨯ a person lists their own devices, newest first, with the current on… 0.05s  
  ⨯ sign-in history shows where while the device is signed in, and noth… 0.04s  
   FAILED  Tests\Feature\Identity\DevicesTest > the device label is the brow…   
  Failed asserting that two strings are identical.
   FAILED  Tests\Feature\Identity\DevicesTest > the device label is the brow…   
  Failed asserting that two strings are identical.
   FAILED  Tests\Feature\Identity\DevicesTest > the device label is the brow…   
  Failed asserting that two strings are identical.
   FAILED  Tests\Feature\Identity\DevicesTest > the device label is the brow…   
  Failed asserting that two strings are identical.
   FAILED  Tests\Feature\Identity\DevicesTest > the device label is the brow…   
  Failed asserting that 'curl/8.4.0' is identical to null.
   FAILED  Tests\Feature\Identity\DevicesTest > signing in records the devic…   
  Failed asserting that two strings are identical.
   FAILED  Tests\Feature\Identity\DevicesTest > a person lists their own dev…   
  Failed asserting that two arrays are identical.
  -        0 => 'Safari on iOS',
  +        0 => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebK',
  -        0 => 'Firefox on macOS',
exit=1
```

Restored from the backup copy.

## BR17 — EN/ES parity of the new text

Mutation in `web/src/i18n/es.json`:

```diff
@@ -618,7 +618,6 @@
     }
   },
   "admin": {
-    "notFound": "No encontrado",
     "search": "Buscar",
     "searchButton": "Buscar",
     "status": "Estado",
```

```
$ cd web && npm run i18n:check
  - es: missing key "admin.notFound"
exit=1
```

Restored from the backup copy.

## BR18 — A stale code makes the action ask and retry (step-up in the web)

Mutation in `web/src/shared/admin/adminStore.ts`:

```diff
@@ -99,8 +99,7 @@
       (code !== 'second_factor_stale' && code !== 'second_factor_required')
     )
       return first
-    if (!(await askForCode())) return first
-    return run()
+    return first
   }
 
   function reset(): void {
```

```
$ cd web && npx vitest run src/shared/admin
     × suspending asks for a fresh code when the API says so, then suspends 20ms
      Tests  1 failed | 6 passed (7)
AssertionError: expected null not to be null
exit=1
```

Restored from the backup copy.

## BR19 — The Sícala panel is not modal on desktop (P13 = B, C4)

Mutation in `web/src/shared/sicala/SicalaPanel.vue`:

```diff
@@ -130,7 +130,7 @@
 </script>
 
 <template>
-  <DialogRoot v-model:open="sicala.open" :modal="isPhone">
+  <DialogRoot v-model:open="sicala.open" :modal="true">
     <DialogPortal>
       <DialogContent
         class="sicala-panel"
```

```
$ cd web && npx vitest run src/shared/sicala/SicalaPanel.spec.ts
     × on desktop sits beside the page: not modal, the page stays usable, clicking it keeps the panel open; Escape closes and focus returns to the orb (P1-07, P13 = B, C4) 66ms
      Tests  1 failed | 4 passed (5)
AssertionError: expected <button …(3)></button> to be null
- Expected:
exit=1
```

Restored from the backup copy.

## BR20 — Admin appears in the menu for platform admins only (D2)

Mutation in `web/src/shared/layout/NavMenu.vue`:

```diff
@@ -16,7 +16,7 @@
 const showTeam = computed(() => company.active !== null && company.active.role !== 'external')
 // The platform admin console (P1-07, D2): only for platform admins; the API is 404 for others.
 const auth = useAuthStore()
-const showAdmin = computed(() => auth.user?.platformRole === 'admin')
+const showAdmin = computed(() => auth.user !== null)
 // Company settings: owners and admins of the active company (P1-04, P15 = A).
 const showSettings = computed(
   () => company.active?.role === 'owner' || company.active?.role === 'admin',
```

```
$ cd web && npx vitest run src/shared/layout/AppShell.spec.ts
     × shows the logo, the company switcher, the user and only the nav that exists, with no door switch 31ms
     × shows Admin only to a platform admin (P1-07, D2) 9ms
     × hides Team from an external, and shows no company switcher without a company 10ms
     × choosing a company in the sidebar stores it and updates the user row 8ms
      Tests  4 failed | 6 passed (10)
AssertionError: expected [ 'Home', 'Team', 'Activity', …(4) ] to deeply equal [ 'Home', 'Team', 'Activity', …(3) ]
- Expected
AssertionError: expected true to be false // Object.is equality
- Expected
AssertionError: expected [ 'Home', 'My profile', 'Admin' ] to deeply equal [ 'Home', 'My profile' ]
- Expected
AssertionError: expected [ 'Home', 'My profile', 'Admin' ] to deeply equal [ 'Home', 'My profile' ]
- Expected
exit=1
```

Restored from the backup copy.

# Walk fixes (Pedram's walk at 382c335, F1–F7)

Run 2026-11-15 the same way: one mutation, the guarding tests, restored from a backup copy. WF2e runs
the admin e2e spec against the mutated store, to show that the e2e step added for F2 now catches the
defect it missed at 382c335.

| # | Claim | File | Failing check | Result |
|---|---|---|---|---|
| WF2 | A status answer for a scope no longer chosen is ignored (walk F2, the cause) | `sicalaStore.ts` | npx vitest run src/shared/sicala/sicalaStore.spec.ts | **Failed as expected** |
| WF2e | The same, end to end: a late personal answer does not show the orb in a company where Sícala is off | `sicalaStore.ts` | node scripts/e2e-run.mjs e2e/admin.spec.ts --project=desktop | **Failed as expected** |
| WF3 | A table with rows never shows its empty message (walk F3) | `PmTable.vue` | npx vitest run src/shared/design-system/PmTable.spec.ts | **Failed as expected** |
| WF4 | Exactly the companies that block disabling the account are marked (walk F4) | `AdminCompanies.php` | Admin/AdminUsersTest.php | **Failed as expected** |
| WF5 | The column is "Membership", the membership's own status (walk F5) | `AdminUserPage.vue` | npx vitest run src/shared/admin/admin.spec.ts | **Failed as expected** |
| WF6 | A detail page highlights its section's tab, whatever led there (walk F6) | `AdminGate.vue` | npx vitest run src/shared/admin/admin.spec.ts | **Failed as expected** |
| WF7 | The Flags tab shows each company's own value, the one its page shows (walk F7) | `FlagsController.php` | Admin/AdminFlagsTest.php | **Failed as expected** |
| WF7s | The switch says its state to assistive technology (role="switch", aria-checked; walk F7) | `PmSwitch.vue` | npx vitest run src/shared/design-system/PmSwitch.spec.ts | **Failed as expected** |
| WF1 | "Powered by Prodmee" sits directly above "System status" (walk F1) | `SidebarContent.vue` | npx vitest run src/shared/layout/AppShell.spec.ts | **Failed as expected** |

## WF2 — A status answer for a scope no longer chosen is ignored (walk F2, the cause)

Mutation in `web/src/shared/sicala/sicalaStore.ts`:

```diff
--- a/web/src/shared/sicala/sicalaStore.ts
+++ b/web/src/shared/sicala/sicalaStore.ts
@@ -74,5 +74,4 @@
     const asked = companyId.value
     const response = asked ? await v1CompanySicalaStatus() : await v1MeSicalaStatus()
-    if (companyId.value !== asked) return
     status.value = response.status === 200 ? (response.data.data as SicalaStatus) : null
   }
```

```
$ cd web && npx vitest run src/shared/sicala/sicalaStore.spec.ts
 ❯ src/shared/sicala/sicalaStore.spec.ts (3 tests | 1 failed) 7ms
     × a status answer for a scope that is no longer chosen is ignored (P1-07 walk F2) 2ms
 Test Files  1 failed (1)
      Tests  1 failed | 2 passed (3)
 FAIL  src/shared/sicala/sicalaStore.spec.ts > sicalaStore > a status answer for a scope that is no longer chosen is ignored (P1-07 walk F2)
AssertionError: expected true to be false // Object.is equality
- Expected
+ Received
exit=1
```

Restored from the backup copy.

## WF2e — The same, end to end: a late personal answer does not show the orb in a company where Sícala is off

Mutation in `web/src/shared/sicala/sicalaStore.ts`:

```diff
--- a/web/src/shared/sicala/sicalaStore.ts
+++ b/web/src/shared/sicala/sicalaStore.ts
@@ -74,5 +74,4 @@
     const asked = companyId.value
     const response = asked ? await v1CompanySicalaStatus() : await v1MeSicalaStatus()
-    if (companyId.value !== asked) return
     status.value = response.status === 200 ? (response.data.data as SicalaStatus) : null
   }
```

```
$ cd web && node scripts/e2e-run.mjs e2e/admin.spec.ts --project=desktop
  ✘  5 [desktop] › e2e/admin.spec.ts:18:1 › admin: enrol, create, flag, suspend and reactivate; sign out another device (14.4s)
    Error: expect(locator).toHaveCount(expected) failed
    Expected: 0
    Received: 1
        24 × locator resolved to 1 element
           - unexpected value "1"
    > 107 |   await expect(fresh.getByTestId('sicala-launcher')).toHaveCount(0)
  1 failed
  4 passed (25.8s)
exit=1
```

Restored from the backup copy.

## WF3 — A table with rows never shows its empty message (walk F3)

Mutation in `web/src/shared/design-system/PmTable.vue`:

```diff
--- a/web/src/shared/design-system/PmTable.vue
+++ b/web/src/shared/design-system/PmTable.vue
@@ -74,5 +74,5 @@
       </tbody>
     </table>
-    <p v-if="rows.length === 0 && empty" class="pm-table__empty" data-test="table-empty">
+    <p v-if="empty" class="pm-table__empty" data-test="table-empty">
       {{ empty }}
     </p>
```

```
$ cd web && npx vitest run src/shared/design-system/PmTable.spec.ts
 ❯ src/shared/design-system/PmTable.spec.ts (3 tests | 1 failed) 66ms
     × shows its empty message only when it has no rows (P1-07 walk F3) 4ms
 Test Files  1 failed (1)
      Tests  1 failed | 2 passed (3)
 FAIL  src/shared/design-system/PmTable.spec.ts > PmTable > shows its empty message only when it has no rows (P1-07 walk F3)
AssertionError: expected true to be false // Object.is equality
- Expected
+ Received
exit=1
```

Restored from the backup copy.

## WF4 — Exactly the companies that block disabling the account are marked (walk F4)

Mutation in `api/app/Domain/Tenancy/Services/AdminCompanies.php`:

```diff
--- a/api/app/Domain/Tenancy/Services/AdminCompanies.php
+++ b/api/app/Domain/Tenancy/Services/AdminCompanies.php
@@ -89,6 +89,5 @@
             'role' => self::str($r, 'role'),
             'status' => self::str($r, 'status'),
-            'lastOwner' => self::str($r, 'role') === 'owner' && self::str($r, 'status') === 'active'
-                && (int) (is_numeric($r->other_owners ?? null) ? $r->other_owners : 0) === 0,
+            'lastOwner' => self::str($r, 'role') === 'owner',
         ], $rows->all()));
     }
```

```
$ cd api && php -d memory_limit=1G vendor/bin/pest tests/Feature/Admin/AdminUsersTest.php
   FAIL  Tests\Feature\Admin\AdminUsersTest
  ⨯ a user's companies say which ones block disabling the account: thos… 0.04s
   FAILED  Tests\Feature\Admin\AdminUsersTest > a user's companies say which…
  Failed asserting that two arrays are identical.
  Tests:    1 failed, 6 passed (31 assertions)
exit=1
```

Restored from the backup copy.

## WF5 — The column is "Membership", the membership's own status (walk F5)

Mutation in `web/src/shared/admin/AdminUserPage.vue`:

```diff
--- a/web/src/shared/admin/AdminUserPage.vue
+++ b/web/src/shared/admin/AdminUserPage.vue
@@ -112,5 +112,5 @@
           { key: 'name', label: t('admin.companies.name') },
           { key: 'role', label: t('admin.user.role') },
-          { key: 'status', label: t('admin.user.membership') },
+          { key: 'status', label: t('admin.status') },
         ]"
         :rows="
```

```
$ cd web && npx vitest run src/shared/admin/admin.spec.ts
 ❯ src/shared/admin/admin.spec.ts (9 tests | 1 failed) 169ms
     × a disabled account: the column is "Membership", with a note that memberships are kept (walk F5) 7ms
 Test Files  1 failed (1)
      Tests  1 failed | 8 passed (9)
 FAIL  src/shared/admin/admin.spec.ts > sensitive actions (P3: a code from the last 15 minutes) > a disabled account: the column is "Membership", with a note that memberships are kept (walk F5)
AssertionError: expected [ 'Company', 'Role', 'Status' ] to deeply equal [ 'Company', 'Role', 'Membership' ]
- Expected
+ Received
exit=1
```

Restored from the backup copy.

## WF6 — A detail page highlights its section's tab, whatever led there (walk F6)

Mutation in `web/src/shared/admin/AdminGate.vue`:

```diff
--- a/web/src/shared/admin/AdminGate.vue
+++ b/web/src/shared/admin/AdminGate.vue
@@ -41,5 +41,5 @@
  */
 function isCurrent(to: string): boolean {
-  return route.path === to || route.path.startsWith(`${to}/`)
+  return route.path === to
 }
 const state = computed(() => {
```

```
$ cd web && npx vitest run src/shared/admin/admin.spec.ts
 ❯ src/shared/admin/admin.spec.ts (9 tests | 1 failed) 168ms
     × highlights the section's tab on a detail page, whatever link led there (walk F6) 7ms
 Test Files  1 failed (1)
      Tests  1 failed | 8 passed (9)
 FAIL  src/shared/admin/admin.spec.ts > sensitive actions (P3: a code from the last 15 minutes) > highlights the section's tab on a detail page, whatever link led there (walk F6)
AssertionError: expected [] to deeply equal [ 'admin-tab-companies' ]
- Expected
+ Received
exit=1
```

Restored from the backup copy.

## WF7 — The Flags tab shows each company's own value, the one its page shows (walk F7)

Mutation in `api/app/Domain/Admin/Http/Controllers/FlagsController.php`:

```diff
--- a/api/app/Domain/Admin/Http/Controllers/FlagsController.php
+++ b/api/app/Domain/Admin/Http/Controllers/FlagsController.php
@@ -33,5 +33,5 @@
 
         return response()->json(['data' => array_map(function (array $flag) use ($flags, $all, $names): array {
-            $values = $flag['scope'] === 'company' ? $flags->values($flag['flag'], $all) : [];
+            $values = $flag['scope'] === 'company' ? array_fill_keys($all, true) : [];
 
             return [
```

```
$ cd api && php -d memory_limit=1G vendor/bin/pest tests/Feature/Admin/AdminFlagsTest.php
   FAIL  Tests\Feature\Admin\AdminFlagsTest
  ⨯ a company flag lists every company with its value, the same value i… 0.03s
   FAILED  Tests\Feature\Admin\AdminFlagsTest > a company flag lists every c…
  Failed asserting that true is false.
  Tests:    1 failed, 4 passed (27 assertions)
exit=1
```

Restored from the backup copy.

## WF7s — The switch says its state to assistive technology (role="switch", aria-checked; walk F7)

Mutation in `web/src/shared/design-system/PmSwitch.vue`:

```diff
--- a/web/src/shared/design-system/PmSwitch.vue
+++ b/web/src/shared/design-system/PmSwitch.vue
@@ -33,5 +33,5 @@
       class="pm-switch__control"
       :class="{ 'pm-switch__control--on': model }"
-      :aria-checked="model ? 'true' : 'false'"
+      :aria-checked="'false'"
       :aria-busy="busy ? 'true' : undefined"
       :disabled="disabled"
```

```
$ cd web && npx vitest run src/shared/design-system/PmSwitch.spec.ts
 ❯ src/shared/design-system/PmSwitch.spec.ts (4 tests | 2 failed) 64ms
     × is a button with role="switch", named by its label, and says its state 56ms
     × shows what the parent holds: a refused change leaves it as it was 2ms
 Test Files  1 failed (1)
      Tests  2 failed | 2 passed (4)
 FAIL  src/shared/design-system/PmSwitch.spec.ts > PmSwitch > is a button with role="switch", named by its label, and says its state
AssertionError: expected 'false' to be 'true' // Object.is equality
Expected: "true"
Received: "false"
 FAIL  src/shared/design-system/PmSwitch.spec.ts > PmSwitch > shows what the parent holds: a refused change leaves it as it was
AssertionError: expected 'false' to be 'true' // Object.is equality
Expected: "true"
Received: "false"
exit=1
```

Restored from the backup copy.

## WF1 — "Powered by Prodmee" sits directly above "System status" (walk F1)

Mutation in `web/src/shared/layout/SidebarContent.vue`:

```diff
--- a/web/src/shared/layout/SidebarContent.vue
+++ b/web/src/shared/layout/SidebarContent.vue
@@ -39,8 +39,8 @@
     <DoorSwitcher :doors="doors" current="slate" />
     <footer class="sb__bottom">
+      <RouterLink to="/status" class="sb__status mono">{{ t('shell.footer.status') }}</RouterLink>
       <span v-if="company.active" class="sb__powered mono" data-test="powered-by"
         >{{ t('shell.poweredBy') }} <img :src="logo" :alt="t('shell.logo')" class="sb__pwr-mark"
       /></span>
-      <RouterLink to="/status" class="sb__status mono">{{ t('shell.footer.status') }}</RouterLink>
     </footer>
   </div>
```

```
$ cd web && npx vitest run src/shared/layout/AppShell.spec.ts
 ❯ src/shared/layout/AppShell.spec.ts (10 tests | 1 failed) 222ms
     × shows the logo, the company switcher, the user and only the nav that exists, with no door switch 29ms
 Test Files  1 failed (1)
      Tests  1 failed | 9 passed (10)
 FAIL  src/shared/layout/AppShell.spec.ts > AppShell > shows the logo, the company switcher, the user and only the nav that exists, with no door switch
AssertionError: expected null to be 'powered-by' // Object.is equality
- Expected:
+ Received:
exit=1
```

Restored from the backup copy.
