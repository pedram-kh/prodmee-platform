# S-02 First deploy — break-reverts

Each change applied to the working tree, the named test run, the file restored. Output verbatim, filtered to the result lines. 2026-11-28, `chunk/staging-02`. (Pest exits 2 when a test errors rather than fails: still caught.)

## BR1 the staging-only refusal removed

Change in `api/app/Console/Commands/StagingSeedCommand.php`:

```
- if (! $this->laravel->environment('staging')) {
+ if (false) {
```

Run: `pest tests/Feature/Platform/StagingSeedTest.php --filter "refuses"` exit 2

```
  ⨯ it refuses unless APP_ENV is staging, and writes nothing with ('tes… 2.08s  
  ⨯ it refuses unless APP_ENV is staging, and writes nothing with ('loc… 1.21s  
  ⨯ it refuses unless APP_ENV is staging, and writes nothing with ('pro… 0.05s  
  Failed asserting that 0 is identical to 1.
  Failed asserting that 0 is identical to 1.
  Tests:    3 failed (2 assertions)
```

Restored.

## BR2 --dry-run writes accounts

Change in `api/app/Console/Commands/StagingSeedCommand.php`:

```
-             $this->count('accounts');
-             if (! $this->dry) {
+             $this->count('accounts');
+             if (true) {
```

Run: `pest tests/Feature/Platform/StagingSeedTest.php --filter "dry-run"` exit 1

```
  ⨯ --dry-run prints what would be created and writes nothing            0.87s  
  Failed asserting that two arrays are identical.
  Tests:    1 failed (2 assertions)
```

Restored.

## BR3 projects not looked up first (a second run duplicates)

Change in `api/app/Console/Commands/StagingSeedCommand.php`:

```
-             $project = Project::query()->where('title', $title)->first();
+             $project = null;
```

Run: `pest tests/Feature/Platform/StagingSeedTest.php --filter "seeds two"` exit 1

```
  ⨯ it seeds two companies, eight people, ten projects over the eight s… 3.13s  
  Expecting 'Created:+------------------…---+' not to match '/\|\s*[1-9]\d*\s*\|$/m'.
  Tests:    1 failed (22 assertions)
```

Restored.

## BR4 smoke-auth accepts a cache hit

Change in `api/app/Console/Commands/StagingSmokeAuthCommand.php`:

```
- $ok = $response->status() === 200 && ! str_contains(strtolower($cache), 'hit');
+ $ok = $response->status() === 200;
```

Run: `pest tests/Feature/Platform/StagingSmokeAuthTest.php --filter "cache hit"` exit 1

```
  ✓ a 200 that is not a cache hit passes; the token goes in Authorizati… 0.84s  
  ⨯ a cache hit, or an answer other than 200, fails with (200, 'Hit fro… 0.02s  
  ✓ a cache hit, or an answer other than 200, fails with (401, 'Miss fr… 0.03s  
  ✓ a cache hit, or an answer other than 200, fails with (403, 'Error f… 0.02s  
  Failed asserting that 0 is identical to 1.
  Tests:    1 failed, 3 passed (17 assertions)
```

Restored.

## BR5 smoke-auth keeps its token

Change in `api/app/Console/Commands/StagingSmokeAuthCommand.php`:

```
-             $token->accessToken->delete();
+             // kept
```

Run: `pest tests/Feature/Platform/StagingSmokeAuthTest.php --filter "200 that is not"` exit 1

```
  ⨯ a 200 that is not a cache hit passes; the token goes in Authorizati… 0.86s  
  Failed asserting that 1 is identical to 0.
  Tests:    1 failed (10 assertions)
```

Restored.

## BR6 (TD-027) incoming objects back under <key>/incoming

Change in `api/app/Domain/Platform/Models/StoredFile.php`:

```
-         return 'incoming/'.$this->s3_key;
+         return $this->s3_key.'/incoming';
```

Run: `pest tests/Feature/Platform/FilesTest.php` exit 1

```
  ⨯ requesting an upload returns a policy bound to a server-built key w… 0.99s  
  ✓ confirm rejects a missing object                                     0.04s  
  ✓ confirm rejects an object larger than the collection allows          0.04s  
  ✓ confirm rejects bytes that are not the declared type (HTML named pn… 0.03s  
  ✓ confirm by another user is 404, and a second confirm is 409          0.05s  
  ✓ processing writes lg and sm WebP variants, applies EXIF orientation… 0.05s  
  ✓ a logo keeps its aspect ratio and is never upscaled                  0.06s  
  ✓ processing rejects an undecodable image, an image over 40 MP and a…  0.04s  
  ✓ processing rejects an undecodable image, an image over 40 MP and a…  0.04s  
  ✓ processing rejects an undecodable image, an image over 40 MP and a…  0.04s  
  ✓ image URLs are stable within a time window and change in the next    0.05s  
  ✓ upload requests are rate-limited per user per collection             0.05s  
  ✓ files:check-worker processes a generated image through the queue an… 0.30s  
  Failed asserting that two strings are identical.
```

Restored.
## BR7 app:check-key without the round trip

Change in `api/app/Console/Commands/CheckKeyCommand.php`: `$round = Crypt::decryptString(Crypt::encryptString($value));` → `$round = $value;`

Run: `pest tests/Feature/Platform/CheckKeyTest.php` exit 1

```
  ✓ a working key passes                                                 0.85s  
  ⨯ a key the encrypter refuses fails, and the key is never printed wit… 0.02s  
  ⨯ a key the encrypter refuses fails, and the key is never printed wit… 0.01s  
  ⨯ a key the encrypter refuses fails, and the key is never printed wit… 0.01s  
  ✓ a key the encrypter refuses fails, and the key is never printed wit… 0.01s  
  Tests:    3 failed, 2 passed (7 assertions)
```

Restored: 5 passed.
