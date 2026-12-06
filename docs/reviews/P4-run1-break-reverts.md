# P4 run 1 — break-reverts

Each break was applied to the uncommitted file, the named tests run, then the file restored from its copy
(`cmp` identical: "restored"). Output verbatim (filtered to the result lines; colours off). The plan's
four (BR1–BR4) and five more for the Clearance conditions (BR5–BR9). All caught.

| # | Break | Caught by |
|---|---|---|
| BR1 | Discover lists drafts and withdrawn stories (status filter removed) | `DiscoverTest` "only published stories" |
| BR2 | A gated material linked without a grant (`mayOpen` always true) | `StoryMaterialsTest` (3 tests) |
| BR3 | Sign-up makes the account before the code is checked | `SignupTest` "without a requested code…", "no account exists before…" |
| BR4 | An external sees Discover | `DiscoverTest` "Q5: owners, admins and members…", "Q5: an external is refused…" |
| BR5 | A paused writer's stories listed (writer status filter removed) | `DiscoverTest` "Q5: a paused writer's…" |
| BR6 | The concept made searchable (added to the generated `search` column) | `DiscoverTest` "Q4: the concept, a gated document's name…" |
| BR7 | Sign-up's request step ignores `signup.open` | `SignupTest` "off by default" |
| BR8 | No per-email limit at the request step | `SignupTest` "Q3: limits … at the request step" |
| BR9 | The fixed code accepted at sign-up without a requested code | `SignupTest` "P1 change: …" (2 tests) |

```
### BR1-draft-listed
--- break (diff):
@@ -25,7 +25,6 @@
     public function published(): Builder
     {
         return Story::query()
-            ->whereIn('stories.status', StoryStatus::published())
             ->whereHas('writer', fn (Builder $w) => $w->where('status', WriterStatus::Active->value)
                 ->whereIn('user_id', $this->accounts->enabledIds()));
     }
--- run: pest tests/Feature/Content/DiscoverTest.php --filter="only published stories"
  ⨯
   FAILED  Tests\Feature\Content\DiscoverTest > only published stories: a dr…   
  Failed asserting that two arrays are identical.
  Tests:    1 failed (2 assertions)
restored
```

```
### BR2-gated-linked
--- break (diff):
@@ -90,6 +90,6 @@
      */
     private function mayOpen(Story $story, StoryDocument $document, string $companyId): bool
     {
-        return $document->visibility === MaterialVisibility::Public;
+        return true;
     }
 }
--- run: pest tests/Feature/Content/StoryMaterialsTest.php 
   FAILED  Tests\Feature\Content\StoryMaterialsTest > X13: the story page li…   
  Failed asserting that an array has a key 'unlocked' with the value true.
Failed asserting that true matches expected false.
   FAILED  Tests\Feature\Content\StoryMaterialsTest > X13, Q4: a public mate…   
  Expected response status code [403] but received 200.
Failed asserting that 200 is identical to 403.
   FAILED  Tests\Feature\Content\StoryMaterialsTest > Q4: the check runs on…    
  Expected response status code [403] but received 200.
Failed asserting that 200 is identical to 403.
  Tests:    3 failed, 1 passed (27 assertions)
restored
```

```
### BR3-account-before-code
--- break (diff):
@@ -32,6 +32,9 @@
     /** @return array{0: User, 1: NewAccessToken} */
     public function __invoke(string $email, #[\SensitiveParameter] string $code, string $name, string $penName, string $locale, ?string $deviceLabel, ?string $countryCode): array
     {
+        if (! User::query()->where('email', $email)->exists()) {
+            User::query()->create(['email' => $email, 'name' => $name, 'locale' => 'en', 'status' => UserStatus::Active, 'platform_role' => PlatformRole::None]);
+        }
         $fixed = ($this->consume)($email, $code, 'signup');
 
         if (User::query()->where('email', $email)->exists()) {
--- run: pest tests/Feature/Content/SignupTest.php --filter="no account"
  .⨯⨯
   FAILED  Tests\Feature\Content\SignupTest > Q3: no account exists before t…   
  Expected response status code [201] but received 422.
Failed asserting that 422 is identical to 201.
   FAILED  Tests\Feature\Content\SignupTest > Q3: without a requested code,…    
  Failed asserting that 2 is identical to 0.
  Tests:    2 failed, 1 passed (21 assertions)
restored
```

```
### BR4-external-discover
--- break (diff):
@@ -62,7 +62,7 @@
 
     private function internal(): void
     {
-        if ($this->current->partnerGrant() !== null || ! in_array($this->current->role(), ['owner', 'admin', 'member'], true)) {
+        if ($this->current->partnerGrant() !== null || ! in_array($this->current->role(), ['owner', 'admin', 'member', 'external'], true)) {
             throw new AuthorizationException;
         }
     }
--- run: pest tests/Feature/Content/DiscoverTest.php --filter="external"
  ...⨯⨯
   FAILED  Tests\Feature\Content\DiscoverTest > Q5: owners, admins and membe…   
  Expected response status code [403] but received 200.
Failed asserting that 200 is identical to 403.
   FAILED  Tests\Feature\Content\DiscoverTest > Q5: an external is refused a…   
  Expected response status code [403] but received 200.
Failed asserting that 200 is identical to 403.
  Tests:    2 failed, 3 passed (5 assertions)
restored
```

```
### BR5-paused-writer-listed
--- break (diff):
@@ -26,8 +26,7 @@
     {
         return Story::query()
             ->whereIn('stories.status', StoryStatus::published())
-            ->whereHas('writer', fn (Builder $w) => $w->where('status', WriterStatus::Active->value)
-                ->whereIn('user_id', $this->accounts->enabledIds()));
+            ->whereHas('writer', fn (Builder $w) => $w->whereIn('user_id', $this->accounts->enabledIds()));
     }
 
     /**
--- run: pest tests/Feature/Content/DiscoverTest.php --filter="paused"
  ⨯
   FAILED  Tests\Feature\Content\DiscoverTest > Q5: a paused writer's storie…   
  Failed asserting that two arrays are identical.
  Tests:    1 failed (2 assertions)
restored
```

```
### BR6-concept-searchable
--- break (diff):
@@ -58,7 +58,7 @@
         DB::statement(<<<'SQL'
             ALTER TABLE stories ADD COLUMN search tsvector GENERATED ALWAYS AS (
                 to_tsvector('simple'::regconfig, content_fold(
-                    coalesce(title, '') || ' ' || coalesce(logline, '') || ' ' || coalesce(tagline, '') || ' '
+                    coalesce(title, '') || ' ' || coalesce(concept, '') || ' ' || coalesce(logline, '') || ' ' || coalesce(tagline, '') || ' '
                     || replace(format, '_', ' ') || ' ' || replace(coalesce(genre, ''), '_', ' ') || ' ' || language
                 ))
             ) STORED
--- run: pest tests/Feature/Content/DiscoverTest.php --filter="never searchable"
  ⨯
   FAILED  Tests\Feature\Content\DiscoverTest > Q4: the concept, a gated doc…   
  Failed asserting that two arrays are identical.
  Tests:    1 failed (4 assertions)
restored
```

```
### BR7-flag-ignored
--- break (diff):
@@ -29,7 +29,6 @@
      */
     public function request(SignupRequest $request): JsonResponse
     {
-        abort_unless($this->flags->signupOpen(), 404);
         SendSignupCode::dispatch($request->email(), $request->locale());
 
         return response()->json(['data' => ['status' => 'accepted']], 202);
--- run: pest tests/Feature/Content/SignupTest.php --filter="off by default"
  ⨯
   FAILED  Tests\Feature\Content\SignupTest > off by default: both steps ans…   
  Expected response status code [404] but received 202.
Failed asserting that 202 is identical to 404.
  Tests:    1 failed (1 assertions)
restored
```

```
### BR8-no-email-limit
--- break (diff):
@@ -85,7 +85,6 @@
 
             return [
                 Limit::perMinute(6)->by('signup-code:ip:'.$request->ip()),
-                Limit::perMinutes(10, 3)->by('signup-code:email:'.Hmac::email($email)),
             ];
         });
         RateLimiter::for('signup', function (Request $request): array {
--- run: pest tests/Feature/Content/SignupTest.php --filter="at the request step"
  ⨯
   FAILED  Tests\Feature\Content\SignupTest > Q3: limits per IP address and…    
  Expected response status code [429] but received 202.
Failed asserting that 202 is identical to 429.
  Tests:    1 failed (4 assertions)
restored
```

```
### BR9-fixed-code-without-request
--- break (diff):
@@ -32,7 +32,7 @@
     /** @return array{0: User, 1: NewAccessToken} */
     public function __invoke(string $email, #[\SensitiveParameter] string $code, string $name, string $penName, string $locale, ?string $deviceLabel, ?string $countryCode): array
     {
-        $fixed = ($this->consume)($email, $code, 'signup');
+        $fixed = app(\App\Domain\Identity\Services\FixedCode::class)->matchesForSignup($code) ? true : ($this->consume)($email, $code, 'signup');
 
         if (User::query()->where('email', $email)->exists()) {
             $this->consume->fail('account_exists', $email, 'signup');
--- run: pest tests/Feature/Content/SignupTest.php --filter="P1 change"
  ⨯⨯.
   FAILED  Tests\Feature\Content\SignupTest > P1 change: on staging the fixe…   
  Expected response status code [422] but received 201.
Failed asserting that 201 is identical to 422.
   FAILED  Tests\Feature\Content\SignupTest > P1 change: the fixed code at s…   
  Expected response status code [422] but received 201.
Failed asserting that 201 is identical to 422.
  Tests:    2 failed, 1 passed (13 assertions)
restored
```

