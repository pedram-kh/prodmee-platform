# S-03 — break-reverts

Each change applied to the working tree, the named test run, the file restored. Output verbatim, filtered to the result lines. 2026-11-28, `chunk/staging-03`. (Pest exits 2 when a test errors rather than fails: still caught.)

## BR1 (TD-045) no status check before a provider call

Change in `api/app/Domain/Sicala/Conversations/TurnRunner.php`:

```
- if ($scope->companyId !== null && ! app(Companies::class)->isActive($scope->companyId)) {
+ if (false) {
```

Run: `pest tests/Feature/Sicala/SuspendedStreamTest.php` exit 1

```
  ⨯ TD-045: suspended mid-turn, the stream stops before the next provid… 0.99s  
  ✓ TD-045: an active company's turn runs its rounds                     0.11s  
  Tests:    1 failed, 1 passed (6 assertions)
```

Restored.

## BR2 (TD-046) a suspended company's job runs

Change in `api/app/Support/Tenancy/WithCompany.php`:

```
- if ($companyId !== null && ! app(Companies::class)->isActive($companyId)) {
+ if (false) {
```

Run: `pest tests/Feature/Tenancy/SuspendedCompanyJobsTest.php` exit 1

```
  ⨯ TD-046: a job of a suspended company is skipped and logged; after r… 0.86s  
  ✓ TD-046: an active company's job runs                                 0.02s  
  Tests:    1 failed, 1 passed (2 assertions)
```

Restored.

## BR3 (R8b) the service's production refusal removed

Change in `api/app/Domain/Identity/Services/SecondFactors.php`:

```
- if ($noExpiry && app()->environment('production')) {
+ if (false) {
```

Run: `pest tests/Feature/Admin/NoExpiryEnrolmentTest.php` exit 1

```
  ✓ user:create --platform-admin --no-expiry opens enrolment with no ex… 0.85s  
  ✓ user:second-factor --open --no-expiry opens it with no expiry        0.03s  
  ⨯ production refuses --no-expiry in both commands and in the service,… 0.03s  
  ✓ without --no-expiry the window is 24 hours, as before, and recorded… 0.03s  
  ✓ --no-expiry needs --platform-admin, or --open                        0.02s  
  ✓ a no-expiry enrolment closes for good once the authenticator is set… 0.05s  
  Tests:    1 failed, 5 passed (26 assertions)
```

Restored.

## BR4 (R8b) user:create's production refusal removed

Change in `api/app/Domain/Identity/Console/CreateUserCommand.php`:

```
- if ($noExpiry && $this->laravel->environment('production')) {
+ if (false) {
```

Run: `pest tests/Feature/Admin/NoExpiryEnrolmentTest.php` exit 2

```
  ✓ user:create --platform-admin --no-expiry opens enrolment with no ex… 0.87s  
  ✓ user:second-factor --open --no-expiry opens it with no expiry        0.03s  
  ⨯ production refuses --no-expiry in both commands and in the service,… 0.02s  
  ✓ without --no-expiry the window is 24 hours, as before, and recorded… 0.02s  
  ✓ --no-expiry needs --platform-admin, or --open                        0.02s  
  ✓ a no-expiry enrolment closes for good once the authenticator is set… 0.05s  
  Tests:    1 failed, 5 passed (20 assertions)
```

Restored.

## BR5 (R8b) --no-expiry ignored (always 24 hours)

Change in `api/app/Domain/Identity/Services/SecondFactors.php`:

```
- $until = $noExpiry ? Carbon::parse(self::NO_EXPIRY, 'UTC') : now()->addHours(self::ENROLMENT_HOURS);
+ $until = now()->addHours(self::ENROLMENT_HOURS);
```

Run: `pest tests/Feature/Admin/NoExpiryEnrolmentTest.php` exit 1

```
  ⨯ user:create --platform-admin --no-expiry opens enrolment with no ex… 0.84s  
  ⨯ user:second-factor --open --no-expiry opens it with no expiry        0.03s  
  ✓ production refuses --no-expiry in both commands and in the service,… 0.02s  
  ✓ without --no-expiry the window is 24 hours, as before, and recorded… 0.02s  
  ✓ --no-expiry needs --platform-admin, or --open                        0.02s  
  ✓ a no-expiry enrolment closes for good once the authenticator is set… 0.06s  
  Tests:    2 failed, 4 passed (25 assertions)
```

Restored.

## BR6 staging:measure keeps its token

Change in `api/app/Console/Commands/StagingMeasureCommand.php`: `$token->accessToken->delete();` removed.

Run: `pest tests/Feature/Platform/StagingMeasureTest.php` exit 1

```
  ✓ it refuses unless APP_ENV is staging                                 0.84s  
  ⨯ tokens: N authenticated calls and the update counter, the token del… 0.05s  
  ⨯ streams: K at once and one long, ended cleanly or not, the token de… 0.02s  
  ⨯ streams: K at once and one long, ended cleanly or not, the token de… 0.02s  
  ⨯ streams: K at once and one long, ended cleanly or not, the token de… 0.02s  
  ⨯ what must be tokens or streams                                       0.02s  
  Tests:    5 failed, 1 passed (23 assertions)
```

Restored: 6 passed.
