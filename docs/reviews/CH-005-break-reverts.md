# CH-005 — the staging fixed sign-in code — break-reverts

Each change was applied to the working tree, the named test run, and the file restored by the script (`git diff` against the staged CH-005 change was empty afterwards). Output verbatim, filtered to the result lines. Run 2026-11-27 on `chunk/ch-005-fixed-code`, against the final test file.

## BR1 (a) the production refusal removed

Change in `app/Domain/Identity/Services/FixedCode.php`:

```
- if ($environment === 'production') {
+ if (false && $environment === 'production') {
```

Run: `pest tests/Feature/Identity/FixedCodeTest.php --filter "production"` exit 1

```
   FAIL  Tests\Feature\Identity\FixedCodeTest
  ⨯ (a) the application refuses to start when the fixed code is set whi… 1.09s  
  ⨯ (a) the boot check refuses production for any value, valid or not w… 0.01s  
  ⨯ (a) the boot check refuses production for any value, valid or not w… 0.01s  
  ⨯ (a) the boot check refuses production for any value, valid or not w… 0.01s  
   FAILED  Tests\Feature\Identity\FixedCodeTest > (a) the application refuse…   
  Expecting 0 not to be 0.
   FAILED  Tests\Feature\Identity\FixedCodeTest > (a) the boot check refuses…   
   FAILED  Tests\Feature\Identity\FixedCodeTest > (a) the boot check refuses…   
  Expected: Refusing to boot: AUTH_FIXED_CODE is too simple (one digit repeated, or a run such as 123456). Choose another.
   FAILED  Tests\Feature\Identity\FixedCodeTest > (a) the boot check refuses…   
  Expected: Refusing to boot: AUTH_FIXED_CODE must be six digits, like an emailed code.
  Tests:    4 failed (4 assertions)
```

Restored.

## BR2 (c) the weak-value check removed

Change in `app/Domain/Identity/Services/FixedCode.php`:

```
- return count($distinct) === 1 && in_array($distinct[0], [0, 1, 9], true);
+ return false;
```

Run: `pest tests/Feature/Identity/FixedCodeTest.php --filter "weak"` exit 1

```
   FAIL  Tests\Feature\Identity\FixedCodeTest
  ⨯ (c) the application refuses to start with a weak value               1.10s  
  ⨯ (c) weak values are refused: one digit repeated, or a run up or dow… 0.01s  
  ⨯ (c) weak values are refused: one digit repeated, or a run up or dow… 0.01s  
  ⨯ (c) weak values are refused: one digit repeated, or a run up or dow… 0.01s  
  ⨯ (c) weak values are refused: one digit repeated, or a run up or dow… 0.01s  
  ⨯ (c) weak values are refused: one digit repeated, or a run up or dow… 0.01s  
  ⨯ (c) weak values are refused: one digit repeated, or a run up or dow… 0.01s  
  ⨯ (c) weak values are refused: one digit repeated, or a run up or dow… 0.01s  
  ⨯ (c) weak values are refused: one digit repeated, or a run up or dow… 0.01s  
  ⨯ (c) weak values are refused: one digit repeated, or a run up or dow… 0.01s  
  ⨯ (c) weak values are refused: one digit repeated, or a run up or dow… 0.01s  
   FAILED  Tests\Feature\Identity\FixedCodeTest > (c) the application refuse…   
  Expecting 0 not to be 0.
   FAILED  Tests\Feature\Identity\FixedCodeTest > (c) weak values are refuse…   
  Failed asserting that false is true.
   FAILED  Tests\Feature\Identity\FixedCodeTest > (c) weak values are refuse…   
  Failed asserting that false is true.
   FAILED  Tests\Feature\Identity\FixedCodeTest > (c) weak values are refuse…   
  Failed asserting that false is true.
   FAILED  Tests\Feature\Identity\FixedCodeTest > (c) weak values are refuse…   
  Failed asserting that false is true.
   FAILED  Tests\Feature\Identity\FixedCodeTest > (c) weak values are refuse…   
  Failed asserting that false is true.
   FAILED  Tests\Feature\Identity\FixedCodeTest > (c) weak values are refuse…   
  Failed asserting that false is true.
   FAILED  Tests\Feature\Identity\FixedCodeTest > (c) weak values are refuse…   
  Failed asserting that false is true.
   FAILED  Tests\Feature\Identity\FixedCodeTest > (c) weak values are refuse…   
  Failed asserting that false is true.
   FAILED  Tests\Feature\Identity\FixedCodeTest > (c) weak values are refuse…   
  Failed asserting that false is true.
   FAILED  Tests\Feature\Identity\FixedCodeTest > (c) weak values are refuse…   
  Failed asserting that false is true.
  Tests:    11 failed (11 assertions)
```

Restored.

## BR3 (d) platform admins allowed the fixed code

Change in `app/Domain/Identity/Services/FixedCode.php`:

```
- || $user->platform_role !== PlatformRole::None)
+ )
```

Run: `pest tests/Feature/Identity/FixedCodeTest.php --filter "platform admin"` exit 1

```
   FAIL  Tests\Feature\Identity\FixedCodeTest
  ⨯ (d) a platform admin is refused the fixed code at sign-in, and thei… 0.95s  
   FAILED  Tests\Feature\Identity\FixedCodeTest > (d) a platform admin is re…   
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
  Tests:    1 failed (2 assertions)
```

Restored.

## BR4 (e) the fixed code skips the lockout

Change in `app/Domain/Identity/Actions/AttemptLogin.php`:

```
-         if ($attempts === null) {
+         if ($attempts === null && ! $this->fixedCode->matches($code, User::query()->where('email', $email)->first())) {
```

Run: `pest tests/Feature/Identity/FixedCodeTest.php --filter "locked out"` exit 1

```
   FAIL  Tests\Feature\Identity\FixedCodeTest
  ⨯ (e) the fixed code counts an attempt, and after five wrong codes it… 0.98s  
   FAILED  Tests\Feature\Identity\FixedCodeTest > (e) the fixed code counts…    
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
  Tests:    1 failed (7 assertions)
```

Restored.

## BR5 (e) the sign-in rate limit removed

Change in `routes/api.php`:

```
- Route::post('/auth/login', LoginController::class)
    ->middleware('throttle:login')
+ Route::post('/auth/login', LoginController::class)
```

Run: `pest tests/Feature/Identity/FixedCodeTest.php --filter "rate limit"` exit 1

```
   FAIL  Tests\Feature\Identity\FixedCodeTest
  ⨯ (e) the sign-in rate limit applies to the fixed code: the eleventh…  1.05s  
   FAILED  Tests\Feature\Identity\FixedCodeTest > (e) the sign-in rate limit…   
  Expected response status code [429] but received 200.
Failed asserting that 200 is identical to 429.
  Tests:    1 failed (15 assertions)
```

Restored.

## BR6 (e) the fixed-code sign-in not recorded

Change in `app/Domain/Identity/Actions/AttemptLogin.php`:

```
-             $properties['method'] = 'fixed_code';
+             // removed
```

Run: `pest tests/Feature/Identity/FixedCodeTest.php --filter "recorded as a fixed-code"` exit 1

```
   FAIL  Tests\Feature\Identity\FixedCodeTest
  ⨯ (e) with the setting on, the fixed code signs in after a code is re… 1.00s  
   FAILED  Tests\Feature\Identity\FixedCodeTest > (e) with the setting on, t…   
  Failed asserting that an array has the key 'method'.
  Tests:    1 failed (4 assertions)
```

Restored.
