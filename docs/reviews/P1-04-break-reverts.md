# P1-04 break-reverts

Status: Complete (BR1–BR19, local) · 2026-11-13 · Author: Claude Code · Branch
`chunk/p1-04-profiles-files`

Method (STANDARDS §4.1):
- **The runner.** A Python runner (scratchpad, not committed) replaces one exact string, asserting
  it occurs once.
- **The check.** It runs the named check and records its exit code.
- **The restore.** It restores the file with `git checkout --` and shows that the diff is clean.
- **The tree.** Every case ran on the S5 tree (`101920c`) with the S6/S7 docs staged.
- **The output.** Lines are filtered to the results and failure messages; nothing is reworded.

## Summary

| # | Claim protected | Mutation | Failing check | Result |
|---|---|---|---|---|
| BR1 | The upload policy binds the key and the type (what a presigned PUT cannot do; inventory I4) | the `eq $key` and `eq $Content-Type` conditions removed | `StorageContractTest`: a different type and a different key are accepted (`204`, expected `403`) | **Failed as expected** |
| BR2 | The upload policy limits the size | `content-length-range` removed | `StorageContractTest`: a body over the range is accepted (`204`, expected `400`) | **Failed as expected** |
| BR3 | Object keys are built by the server only | the declared type appended to the key | `FilesTest` "…server-built key with no user input" | **Failed as expected** |
| BR4 | Confirm reads the magic bytes, not the claim | the magic-number check skipped | `FilesTest` "…not the declared type (HTML named png)" | **Failed as expected** |
| BR5 | Size and pixel limits are checked on the header, before decoding | the limit check removed | `FilesTest` "processing rejects…": the 100 MP bomb and the 9,000 px image get another reason (GD still refused the bomb when it tried to decode it, as `undecodable`). So the test proves the check happens first, with its own reason | **Failed as expected** |
| BR6 | Images are served from the processed variants | URLs point at the original upload | `FilesTest` "…WebP variants…": the URL answers `404` (the original was deleted) | **Failed as expected** |
| BR7 | EXIF orientation is applied | the orientation step removed | `FilesTest` "…applies EXIF orientation…": the dimensions differ | **Failed as expected** |
| BR8 | Company files fail closed | `BelongsToCompany` removed from `CompanyFile` | `TenancyArchTest` names the model | **Failed as expected** |
| BR9 | A private profile is hidden on the platform route | `ProfilePolicy::view` always true | `ProfileTest` "a public profile is visible…; private… are 404 to others" | **Failed as expected** |
| BR10 | The company profile route shows active members only | the active-status check removed | `MemberProfileTest` "…404 for a disabled member…" | **Failed as expected** |
| BR11 | Credits are manual and unverified | `verified` and `source` accepted by the rule | `ProfileTest` "source and verified cannot be set by the client" (`200`, expected `422`) | **Failed as expected** |
| BR12 | Saving replaces only my own child rows (STANDARDS §2.5) | the roles delete not limited to my profile | `ProfileTest` "saving replaces only my own…": another profile's roles go to 0 | **Failed as expected** |
| BR13 | `storage:cors` never writes `*` | `*` added to the origins | `StorageContractTest` "storage:cors…" | **Failed as expected** |
| BR14 | The CSP names the storage origin when it is set | the origin left out of `img-src` | `csp.spec.ts` | **Failed as expected** |
| BR15 | The mini card has its own surface (the P1-03 F5 trap) | `PmPopover` styles `scoped` | e2e `team` on desktop and phone: `member card background is opaque (rgba(0, 0, 0, 0))` | **Failed as expected** |
| BR16a | EN/ES parity of web keys | a Spanish key removed | `npm run i18n:check` | **Failed as expected** |
| BR16b | EN/ES parity of API field names | a Spanish attribute removed | `ValidationMessagesTest` names it | **Failed as expected** |
| BR17 | The personal-data map covers the new tables | the `user_files.*` row renamed | `PersonalDataMapTest` lists the columns | **Failed as expected** |
| BR18 | `files:prune` never removes a referenced file (C2) | the "referenced" check removed | `PruneFilesTest` (referenced user file and company logo) | **Failed as expected** |
| BR19 | Externals do not see members' profiles through the company route (C1) | the member-list policy check removed | `MemberProfileTest` "an external does not see…" (`200`, expected `403`) | **Failed as expected** |

## Log (verbatim)

## BR1 — The upload policy binds the key and the type (a presigned PUT would bind neither)

```text
--- mutation: api/app/Domain/Platform/Storage/ObjectStore.php
diff --git a/api/app/Domain/Platform/Storage/ObjectStore.php b/api/app/Domain/Platform/Storage/ObjectStore.php
index 31b3994..b9f8beb 100644
--- a/api/app/Domain/Platform/Storage/ObjectStore.php
+++ b/api/app/Domain/Platform/Storage/ObjectStore.php
@@ -50,4 +50,2 @@ public function uploadForm(string $key, string $type, int $maxBytes, int $ttlSec
                 ['bucket' => $bucket],
-                ['eq', '$key', $key],
-                ['eq', '$Content-Type', $type],
                 ['content-length-range', 1, $maxBytes],
$ cd api && vendor/bin/pest --colors=never tests/Feature/StorageContractTest.php
   FAIL  Tests\Feature\StorageContractTest
  ✓ a POST policy upload succeeds for the exact key, type and size rang… 0.08s
  ✓ a POST policy refuses a body larger than the range                   0.01s
  ⨯ a POST policy refuses a different content type                       0.01s
  ⨯ a POST policy refuses a different key                                0.01s
  ✓ a presigned GET forces the response content type and disposition, a… 0.01s
  ✓ storage:cors sets the web origins only, never *, and --dry-run writ… 0.03s
   FAILED  Tests\Feature\StorageContractTest > a POST policy refuses a diffe…
  Failed asserting that 204 is identical to 403.
   FAILED  Tests\Feature\StorageContractTest > a POST policy refuses a diffe…
  Failed asserting that 204 is identical to 403.
  Tests:    2 failed, 4 passed (21 assertions)
exit=1
$ git diff --stat -- api/app/Domain/Platform/Storage/ObjectStore.php  (after restore)
(clean)
```

## BR2 — The upload policy limits the size

```text
--- mutation: api/app/Domain/Platform/Storage/ObjectStore.php
diff --git a/api/app/Domain/Platform/Storage/ObjectStore.php b/api/app/Domain/Platform/Storage/ObjectStore.php
index 31b3994..22c4a91 100644
--- a/api/app/Domain/Platform/Storage/ObjectStore.php
+++ b/api/app/Domain/Platform/Storage/ObjectStore.php
@@ -52,3 +52,2 @@ public function uploadForm(string $key, string $type, int $maxBytes, int $ttlSec
                 ['eq', '$Content-Type', $type],
-                ['content-length-range', 1, $maxBytes],
             ],
$ cd api && vendor/bin/pest --colors=never tests/Feature/StorageContractTest.php
   FAIL  Tests\Feature\StorageContractTest
  ✓ a POST policy upload succeeds for the exact key, type and size rang… 0.08s
  ⨯ a POST policy refuses a body larger than the range                   0.01s
  ✓ a POST policy refuses a different content type                       0.01s
  ✓ a POST policy refuses a different key                                0.01s
  ✓ a presigned GET forces the response content type and disposition, a… 0.02s
  ✓ storage:cors sets the web origins only, never *, and --dry-run writ… 0.03s
   FAILED  Tests\Feature\StorageContractTest > a POST policy refuses a body…
  Failed asserting that 204 is identical to 400.
  Tests:    1 failed, 5 passed (23 assertions)
exit=1
$ git diff --stat -- api/app/Domain/Platform/Storage/ObjectStore.php  (after restore)
(clean)
```

## BR3 — Object keys are built by the server only (no client input)

```text
--- mutation: api/app/Domain/Platform/Actions/RequestUpload.php
diff --git a/api/app/Domain/Platform/Actions/RequestUpload.php b/api/app/Domain/Platform/Actions/RequestUpload.php
index d0d9088..26fb7c2 100644
--- a/api/app/Domain/Platform/Actions/RequestUpload.php
+++ b/api/app/Domain/Platform/Actions/RequestUpload.php
@@ -40,3 +40,3 @@ public function __invoke(FileCollection $collection, string $type, int $bytes, s
         } else {
-            $file = new UserFile($attributes + ['user_id' => $actorId, 's3_key' => UserFile::baseKey('user', $actorId, $id)]);
+            $file = new UserFile($attributes + ['user_id' => $actorId, 's3_key' => UserFile::baseKey('user', $actorId, $id).'-'.str_replace('/', '-', $type)]);
         }
$ cd api && vendor/bin/pest --colors=never tests/Feature/Platform/FilesTest.php --filter "server-built key"
   FAIL  Tests\Feature\Platform\FilesTest
  ⨯ requesting an upload returns a policy bound to a server-built key w… 0.28s
   FAILED  Tests\Feature\Platform\FilesTest > requesting an upload returns a…
  Failed asserting that two strings are identical.
  Tests:    1 failed (1 assertions)
exit=1
$ git diff --stat -- api/app/Domain/Platform/Actions/RequestUpload.php  (after restore)
(clean)
```

## BR4 — Confirm checks the magic bytes, not the declared type

```text
--- mutation: api/app/Domain/Platform/Actions/ConfirmUpload.php
diff --git a/api/app/Domain/Platform/Actions/ConfirmUpload.php b/api/app/Domain/Platform/Actions/ConfirmUpload.php
index 9d0f2c1..97e377f 100644
--- a/api/app/Domain/Platform/Actions/ConfirmUpload.php
+++ b/api/app/Domain/Platform/Actions/ConfirmUpload.php
@@ -59,3 +59,3 @@ public function __invoke(FileCollection $collection, string $uploadId, string $a
         }
-        if (! $this->matchesDeclaredType($file)) {
+        if (false) {
             $this->reject($file, RejectionReason::WrongType);
$ cd api && vendor/bin/pest --colors=never tests/Feature/Platform/FilesTest.php --filter "not the declared type"
   FAIL  Tests\Feature\Platform\FilesTest
  ⨯ confirm rejects bytes that are not the declared type (HTML named pn… 0.30s
   FAILED  Tests\Feature\Platform\FilesTest > confirm rejects bytes that are…
  Tests:    1 failed (2 assertions)
exit=1
$ git diff --stat -- api/app/Domain/Platform/Actions/ConfirmUpload.php  (after restore)
(clean)
```

## BR5 — Size and pixel limits are checked on the header before decoding

```text
--- mutation: api/app/Domain/Platform/Images/ImageProcessor.php
diff --git a/api/app/Domain/Platform/Images/ImageProcessor.php b/api/app/Domain/Platform/Images/ImageProcessor.php
index 0c11dd5..191c2ad 100644
--- a/api/app/Domain/Platform/Images/ImageProcessor.php
+++ b/api/app/Domain/Platform/Images/ImageProcessor.php
@@ -40,3 +40,3 @@ public function process(string $bytes, string $declaredType, FileCollection $col
         }
-        if ($width > $collection->maxSide || $height > $collection->maxSide || $width * $height > $collection->maxPixels) {
+        if (false) {
             throw new ImageRejected(RejectionReason::TooManyPixels);
$ cd api && vendor/bin/pest --colors=never tests/Feature/Platform/FilesTest.php --filter "processing rejects"
   FAIL  Tests\Feature\Platform\FilesTest
  ✓ processing rejects an undecodable image, an image over 40 MP and a…  0.29s
  ⨯ processing rejects an undecodable image, an image over 40 MP and a…  0.81s
  ⨯ processing rejects an undecodable image, an image over 40 MP and a…  0.04s
   FAILED  Tests\Feature\Platform\FilesTest > processing rejects an undecoda…
  Failed asserting that two strings are identical.
   FAILED  Tests\Feature\Platform\FilesTest > processing rejects an undecoda…
  Failed asserting that two strings are identical.
  Tests:    2 failed, 1 passed (9 assertions)
exit=1
$ git diff --stat -- api/app/Domain/Platform/Images/ImageProcessor.php  (after restore)
(clean)
```

## BR6 — Images are served from the processed variants

```text
--- mutation: api/app/Domain/Platform/Services/Files.php
diff --git a/api/app/Domain/Platform/Services/Files.php b/api/app/Domain/Platform/Services/Files.php
index 5668b8c..6d40916 100644
--- a/api/app/Domain/Platform/Services/Files.php
+++ b/api/app/Domain/Platform/Services/Files.php
@@ -135,3 +135,3 @@ private function urlsForKey(string $baseKey): ImageUrls
         $start = intdiv(now()->getTimestamp(), $window) * $window;
-        $url = fn (string $variant) => $this->store->signedGet($baseKey.'/'.$variant.'.webp', 'image/webp', 'inline', $start, $ttl);
+        $url = fn (string $variant) => $this->store->signedGet($baseKey.'/incoming', 'image/webp', 'inline', $start, $ttl);
$ cd api && vendor/bin/pest --colors=never tests/Feature/Platform/FilesTest.php --filter "EXIF orientation"
   FAIL  Tests\Feature\Platform\FilesTest
  ⨯ processing writes lg and sm WebP variants, applies EXIF orientation… 0.30s
   FAILED  Tests\Feature\Platform\FilesTest > processing writes lg and sm We…
  Failed asserting that 404 is identical to 200.
  Tests:    1 failed (14 assertions)
exit=1
$ git diff --stat -- api/app/Domain/Platform/Services/Files.php  (after restore)
(clean)
```

## BR7 — EXIF orientation is applied

```text
--- mutation: api/app/Domain/Platform/Images/ImageProcessor.php
diff --git a/api/app/Domain/Platform/Images/ImageProcessor.php b/api/app/Domain/Platform/Images/ImageProcessor.php
index 0c11dd5..b70309a 100644
--- a/api/app/Domain/Platform/Images/ImageProcessor.php
+++ b/api/app/Domain/Platform/Images/ImageProcessor.php
@@ -52,3 +52,3 @@ public function process(string $bytes, string $declaredType, FileCollection $col
         if ($type === IMAGETYPE_JPEG) {
-            $image = $this->orient($image, $this->orientation($bytes));
+            // orientation skipped
         }
$ cd api && vendor/bin/pest --colors=never tests/Feature/Platform/FilesTest.php --filter "EXIF orientation"
   FAIL  Tests\Feature\Platform\FilesTest
  ⨯ processing writes lg and sm WebP variants, applies EXIF orientation… 0.30s
   FAILED  Tests\Feature\Platform\FilesTest > processing writes lg and sm We…
  Failed asserting that two arrays are identical.
  Tests:    1 failed (5 assertions)
exit=1
$ git diff --stat -- api/app/Domain/Platform/Images/ImageProcessor.php  (after restore)
(clean)
```

## BR8 — Company files fail closed (BelongsToCompany)

```text
--- mutation: api/app/Domain/Platform/Models/CompanyFile.php
diff --git a/api/app/Domain/Platform/Models/CompanyFile.php b/api/app/Domain/Platform/Models/CompanyFile.php
index b6edb2c..7da51ad 100644
--- a/api/app/Domain/Platform/Models/CompanyFile.php
+++ b/api/app/Domain/Platform/Models/CompanyFile.php
@@ -34,3 +34,3 @@ class CompanyFile extends Model
 {
-    use BelongsToCompany, StoredFile;
+    use StoredFile;
$ cd api && vendor/bin/pest --colors=never tests/Feature/Tenancy/TenancyArchTest.php && cd api && vendor/bin/pest --colors=never tests/Feature/Tenancy/CompanyFilesTest.php
   FAIL  Tests\Feature\Tenancy\TenancyArchTest
  ✓ tenancy.md lists files for its setters and its P1-02 allowlist rows… 0.23s
  ✓ every company_id column is not null and leads an index               0.02s
  ⨯ every model on a company table uses BelongsToCompany, and every mod… 0.03s
  ✓ withoutGlobalScope(s) appears only in files listed in tenancy.md     0.01s
  ✓ no raw SQL names a company table outside files listed in tenancy.md  0.02s
  ✓ the current company is set only by the setters listed in tenancy.md  0.01s
  ✓ quiet writes and builder escapes appear only in files listed under…  0.01s
  ✓ every company-owned model queries through CompanyBuilder             0.01s
  ✓ the company scope never reads the log Context                        0.01s
   FAILED  Tests\Feature\Tenancy\TenancyArchTest > every model on a company…
  Failed asserting that two arrays are identical.
  +    0 => 'App\Domain\Platform\Models\CompanyFile has company_id but does not use BelongsToCompany',
  Tests:    1 failed, 8 passed (28 assertions)
exit=1
$ git diff --stat -- api/app/Domain/Platform/Models/CompanyFile.php  (after restore)
(clean)
```

## BR9 — A private profile is hidden from others on the platform route

```text
--- mutation: api/app/Domain/Identity/Policies/ProfilePolicy.php
diff --git a/api/app/Domain/Identity/Policies/ProfilePolicy.php b/api/app/Domain/Identity/Policies/ProfilePolicy.php
index 4294b19..58c7a38 100644
--- a/api/app/Domain/Identity/Policies/ProfilePolicy.php
+++ b/api/app/Domain/Identity/Policies/ProfilePolicy.php
@@ -18,3 +18,3 @@ public function view(Authenticatable $viewer, Profile $profile): bool
         return $viewer->getAuthIdentifier() === $profile->user_id
-            || $profile->visibility === ProfileVisibility::Public;
+            || true;
     }
$ cd api && vendor/bin/pest --colors=never tests/Feature/Identity/ProfileTest.php --filter "public profile is visible"
   FAIL  Tests\Feature\Identity\ProfileTest
  ⨯ a public profile is visible to any signed-in user; private and conn… 0.33s
   FAILED  Tests\Feature\Identity\ProfileTest > a public profile is visible…
  Expected response status code [404] but received 200.
Failed asserting that 200 is identical to 404.
  Tests:    1 failed (5 assertions)
exit=1
$ git diff --stat -- api/app/Domain/Identity/Policies/ProfilePolicy.php  (after restore)
(clean)
```

## BR10 — The company profile route shows active members only

```text
--- mutation: api/app/Domain/Tenancy/Http/Controllers/MembersController.php
diff --git a/api/app/Domain/Tenancy/Http/Controllers/MembersController.php b/api/app/Domain/Tenancy/Http/Controllers/MembersController.php
index 6b15e9a..ad9ec50 100644
--- a/api/app/Domain/Tenancy/Http/Controllers/MembersController.php
+++ b/api/app/Domain/Tenancy/Http/Controllers/MembersController.php
@@ -55,3 +55,3 @@ public function profile(Membership $member): ProfileResource
         Gate::authorize('viewAny', Membership::class);
-        if ($member->status !== MembershipStatus::Active) {
+        if (false) {
             throw new NotFoundHttpException;
$ cd api && vendor/bin/pest --colors=never tests/Feature/Tenancy/MemberProfileTest.php --filter "404 for a disabled member"
   FAIL  Tests\Feature\Tenancy\MemberProfileTest
  ⨯ a member profile is 404 for a disabled member, a member of another…  0.33s
   FAILED  Tests\Feature\Tenancy\MemberProfileTest > a member profile is 404…
  Expected response status code [404] but received 200.
Failed asserting that 200 is identical to 404.
  Tests:    1 failed (3 assertions)
exit=1
$ git diff --stat -- api/app/Domain/Tenancy/Http/Controllers/MembersController.php  (after restore)
(clean)
```

## BR11 — Credits are manual and unverified: verified is refused

```text
--- mutation: api/app/Domain/Identity/Http/Requests/UpdateProfileRequest.php
diff --git a/api/app/Domain/Identity/Http/Requests/UpdateProfileRequest.php b/api/app/Domain/Identity/Http/Requests/UpdateProfileRequest.php
index 4cff2f0..f9db750 100644
--- a/api/app/Domain/Identity/Http/Requests/UpdateProfileRequest.php
+++ b/api/app/Domain/Identity/Http/Requests/UpdateProfileRequest.php
@@ -44,3 +44,3 @@ public function rules(): array
             'credits' => ['present', 'array', 'max:50'],
-            'credits.*' => ['required', 'array:title,role,year'],
+            'credits.*' => ['required', 'array:title,role,year,verified,source'],
             'credits.*.title' => ['required', 'string', 'min:1', 'max:150'],
$ cd api && vendor/bin/pest --colors=never tests/Feature/Identity/ProfileTest.php --filter "source and verified"
   FAIL  Tests\Feature\Identity\ProfileTest
  ⨯ source and verified cannot be set by the client                      0.29s
   FAILED  Tests\Feature\Identity\ProfileTest > source and verified cannot b…
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
  Tests:    1 failed (1 assertions)
exit=1
$ git diff --stat -- api/app/Domain/Identity/Http/Requests/UpdateProfileRequest.php  (after restore)
(clean)
```

## BR12 — Saving replaces only my own child rows

```text
--- mutation: api/app/Domain/Identity/Actions/SaveProfile.php
diff --git a/api/app/Domain/Identity/Actions/SaveProfile.php b/api/app/Domain/Identity/Actions/SaveProfile.php
index b046ebf..9638314 100644
--- a/api/app/Domain/Identity/Actions/SaveProfile.php
+++ b/api/app/Domain/Identity/Actions/SaveProfile.php
@@ -36,3 +36,3 @@ public function __invoke(string $userId, array $data): void
 
-            ProfileRole::query()->where('profile_id', $profile->id)->delete();
+            ProfileRole::query()->delete();
             ProfileLocation::query()->where('profile_id', $profile->id)->delete();
$ cd api && vendor/bin/pest --colors=never tests/Feature/Identity/ProfileTest.php --filter "only my own"
   FAIL  Tests\Feature\Identity\ProfileTest
  ⨯ saving replaces only my own roles, locations and credits             0.33s
   FAILED  Tests\Feature\Identity\ProfileTest > saving replaces only my own…
  Failed asserting that two arrays are identical.
  +    0 => 0,
  Tests:    1 failed (5 assertions)
exit=1
$ git diff --stat -- api/app/Domain/Identity/Actions/SaveProfile.php  (after restore)
(clean)
```

## BR13 — storage:cors never writes *

```text
--- mutation: api/app/Domain/Platform/Console/StorageCorsCommand.php
diff --git a/api/app/Domain/Platform/Console/StorageCorsCommand.php b/api/app/Domain/Platform/Console/StorageCorsCommand.php
index 75051c3..53ab7e9 100644
--- a/api/app/Domain/Platform/Console/StorageCorsCommand.php
+++ b/api/app/Domain/Platform/Console/StorageCorsCommand.php
@@ -62,3 +62,3 @@ public static function origins(): array
 
-        return array_values(array_unique($origins));
+        return array_values(array_unique([...$origins, '*']));
     }
$ cd api && vendor/bin/pest --colors=never tests/Feature/StorageContractTest.php --filter "storage:cors"
   FAIL  Tests\Feature\StorageContractTest
  ⨯ storage:cors sets the web origins only, never *, and --dry-run writ… 0.08s
   FAILED  Tests\Feature\StorageContractTest > storage:cors sets the web ori…
  Failed asserting that two arrays are identical.
  +    2 => '*',
  Tests:    1 failed (1 assertions)
exit=1
$ git diff --stat -- api/app/Domain/Platform/Console/StorageCorsCommand.php  (after restore)
(clean)
```

## BR14 — The CSP names the storage origin in img-src (and connect-src)

```text
--- mutation: web/vite.config.ts
diff --git a/web/vite.config.ts b/web/vite.config.ts
index c7c2bb4..0359ab3 100644
--- a/web/vite.config.ts
+++ b/web/vite.config.ts
@@ -19,3 +19,3 @@ export function contentSecurityPolicy(apiOrigin = '', storageOrigin = ''): strin
   const connect = ["'self'", apiOrigin, storageOrigin].filter((source) => source !== '').join(' ')
-  const img = ["'self'", 'data:', storageOrigin].filter((source) => source !== '').join(' ')
+  const img = ["'self'", 'data:'].filter((source) => source !== '').join(' ')
$ cd web && npx vitest run csp.spec.ts
 ❯ csp.spec.ts (3 tests | 1 failed) 3ms
     × adds the storage origin to img-src and connect-src only (P1-04, P13 = A) 1ms
 Test Files  1 failed (1)
      Tests  1 failed | 2 passed (3)
 FAIL  csp.spec.ts > the production Content-Security-Policy (P1-01, C1) > adds the storage origin to img-src and connect-src only (P1-04, P13 = A)
AssertionError: expected [ 'default-src \'self\'', …(8) ] to include 'img-src \'self\' data: https://files.…'
exit=1
$ git diff --stat -- web/vite.config.ts  (after restore)
(clean)
```

## BR15 — The mini card is drawn on its own surface (popover styles reach it)

```text
--- mutation: web/src/shared/design-system/PmPopover.vue
diff --git a/web/src/shared/design-system/PmPopover.vue b/web/src/shared/design-system/PmPopover.vue
index 2a8ac0d..61c5298 100644
--- a/web/src/shared/design-system/PmPopover.vue
+++ b/web/src/shared/design-system/PmPopover.vue
@@ -48,3 +48,3 @@ const { t } = useI18n()
 -->
-<style>
+<style scoped>
 .pm-popover {
$ cd web && npm run e2e
  ✓   1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (154ms)
  ✓   2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (1.7s)
  ✓   3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (1.5s)
  ✓   4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (924ms)
  ✓   5 [desktop] › e2e/company-settings.spec.ts:14:1 › company settings: upload a logo; it shows on the page and beside the switcher (2.8s)
  ✓   6 [desktop] › e2e/profile.spec.ts:17:1 › profile: edit everything, upload a photo, see it on the profile and in the sidebar (3.0s)
  ✓   7 [desktop] › e2e/switch-company.spec.ts:4:1 › switch company (1.1s)
  ✘   8 [desktop] › e2e/team.spec.ts:18:1 › invite, accept in a second browser, change a role, disable (3.7s)
  ✓   9 [phone] › e2e/company-settings.spec.ts:14:1 › company settings: upload a logo; it shows on the page and beside the switcher (1.9s)
  ✓  10 [phone] › e2e/profile.spec.ts:17:1 › profile: edit everything, upload a photo, see it on the profile and in the sidebar (3.0s)
  ✓  11 [phone] › e2e/switch-company.spec.ts:4:1 › switch company (1.1s)
  ✘  12 [phone] › e2e/team.spec.ts:18:1 › invite, accept in a second browser, change a role, disable (3.7s)
    Error: member card background is opaque (rgba(0, 0, 0, 0))
    Expected: 1
    Received: 0
    test-results/team-invite-accept-in-a-second-browser-change-a-role-disable-desktop/test-failed-2.png
    test-results/team-invite-accept-in-a-second-browser-change-a-role-disable-desktop/test-failed-1.png
    Error: member card background is opaque (rgba(0, 0, 0, 0))
    Expected: 1
    Received: 0
    test-results/team-invite-accept-in-a-second-browser-change-a-role-disable-phone/test-failed-2.png
    test-results/team-invite-accept-in-a-second-browser-change-a-role-disable-phone/test-failed-1.png
  2 failed
  10 passed (30.2s)
exit=1
$ git diff --stat -- web/src/shared/design-system/PmPopover.vue  (after restore)
(clean)
```

## BR16a — EN/ES parity of web keys

```text
--- mutation: web/src/i18n/es.json
diff --git a/web/src/i18n/es.json b/web/src/i18n/es.json
index dc9715e..13d1457 100644
--- a/web/src/i18n/es.json
+++ b/web/src/i18n/es.json
@@ -264,3 +264,2 @@
     "view": "Ver perfil",
-    "notFound": "Este perfil no está disponible.",
     "cardLabel": "Perfil de {name}"
$ cd web && npm run i18n:check
> prodmee-web@0.0.0 i18n:check
i18n:check failed (1 problem(s)) in /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/src/i18n:
  - es: missing key "profile.notFound"
exit=1
$ git diff --stat -- web/src/i18n/es.json  (after restore)
(clean)
```

## BR16b — EN/ES parity of API field names

```text
--- mutation: api/lang/es/validation.php
diff --git a/api/lang/es/validation.php b/api/lang/es/validation.php
index bc0fa59..0cc1ba2 100644
--- a/api/lang/es/validation.php
+++ b/api/lang/es/validation.php
@@ -59,3 +59,2 @@
         'credits.*.role' => 'rol',
-        'credits.*.year' => 'año',
         'contentType' => 'tipo de archivo',
$ cd api && vendor/bin/pest --colors=never tests/Feature/Platform/ValidationMessagesTest.php && cd api && vendor/bin/pest --colors=never tests/Feature/TranslationsTest.php
   FAIL  Tests\Feature\Platform\ValidationMessagesTest
  ✓ validation field messages follow Accept-Language in English and Spa… 0.26s
  ✓ validation messages in a company request are Spanish too             0.02s
  ⨯ every rule used by a form request has an English and a Spanish mess… 0.02s
   FAILED  Tests\Feature\Platform\ValidationMessagesTest > every rule used b…
  Failed asserting that two arrays are identical.
  +    0 => 'App\Domain\Identity\Http\Requests\UpdateProfileRequest: attribute 'credits.*.year' (es)',
  ➜  96▕         ->and(array_values(array_unique($missing)))->toBe([]);
  Tests:    1 failed, 2 passed (12 assertions)
exit=1
$ git diff --stat -- api/lang/es/validation.php  (after restore)
(clean)
```

## BR17 — Personal-data map covers the new tables

```text
--- mutation: docs/security/pii-map.md
diff --git a/docs/security/pii-map.md b/docs/security/pii-map.md
index d36330c..54aa27d 100644
--- a/docs/security/pii-map.md
+++ b/docs/security/pii-map.md
@@ -34,3 +34,3 @@ followed by more columns of the same table (`table.a, b, c`), or `table.*`.
 | (queue) `SendInvitation` job payload | Company and invitation ids only; no email, no token (the token is generated inside the job) | No | Not stored | 1 |
-| user_files.* | A person's uploaded files (the profile photo: owner, uploader, sizes, image dimensions, storage key) | Yes (the image) | Objects removed (`files:prune` after soft delete); rows kept as purged | 1 |
+| user_files_x.* | A person's uploaded files (the profile photo: owner, uploader, sizes, image dimensions, storage key) | Yes (the image) | Objects removed (`files:prune` after soft delete); rows kept as purged | 1 |
 | company_files.uploaded_by | Who uploaded a company file (the logo) | No (the company's record) | Set null when the account is deleted | 1 |
$ cd api && vendor/bin/pest --colors=never tests/Feature/Platform/PersonalDataMapTest.php
   FAIL  Tests\Feature\Platform\PersonalDataMapTest
  ⨯ every user-linked column is registered in the personal-data map      0.25s
   FAILED  Tests\Feature\Platform\PersonalDataMapTest > every user-linked co…
Failed asserting that two arrays are identical.
  +    0 => 'user_files.id',
  +    1 => 'user_files.user_id',
  +    2 => 'user_files.collection',
  +    3 => 'user_files.status',
  +    4 => 'user_files.rejection_reason',
  +    5 => 'user_files.declared_type',
  +    6 => 'user_files.declared_bytes',
  +    7 => 'user_files.s3_key',
  +    8 => 'user_files.mime_type',
  +    9 => 'user_files.size_bytes',
  +    10 => 'user_files.meta',
  +    11 => 'user_files.uploaded_by',
  +    12 => 'user_files.processed_at',
  +    13 => 'user_files.purged_at',
  +    14 => 'user_files.deleted_at',
  +    15 => 'user_files.created_at',
  +    16 => 'user_files.updated_at',
  Tests:    1 failed (2 assertions)
exit=1
$ git diff --stat -- docs/security/pii-map.md  (after restore)
(clean)
```

## BR18 — files:prune never removes a referenced file (C2)

```text
--- mutation: api/app/Domain/Platform/Console/PruneFilesCommand.php
diff --git a/api/app/Domain/Platform/Console/PruneFilesCommand.php b/api/app/Domain/Platform/Console/PruneFilesCommand.php
index cccf897..dcee44d 100644
--- a/api/app/Domain/Platform/Console/PruneFilesCommand.php
+++ b/api/app/Domain/Platform/Console/PruneFilesCommand.php
@@ -94,3 +94,3 @@ private function prune(string $table, Builder $query, ObjectStore $store, FileCo
             foreach ($files as $file) {
-                if (in_array($file->id, $referenced, true)) {
+                if (false) {
                     $this->add($table, 'referenced', 1);
$ cd api && vendor/bin/pest --colors=never tests/Feature/Platform/PruneFilesTest.php
   FAIL  Tests\Feature\Platform\PruneFilesTest
  ✓ files:prune --dry-run changes nothing                                0.35s
  ⨯ files:prune removes objects past retention and sets purged_at, and…  0.07s
  ✓ files:prune respects --limit and leaves files inside their retentio… 0.04s
  ⨯ files:prune runs company files inside each company only, and keeps…  0.04s
   FAILED  Tests\Feature\Platform\PruneFilesTest > fil…  AssertionFailedError
  Output does not contain "user_files: candidates=4 referenced_skipped=1 removed=3 failed=0".
  ➜ 115▕     prune()->expectsOutputToContain('user_files: candidates=4 referenced_skipped=1 removed=3 failed=0')->assertSuccessful();
   FAILED  Tests\Feature\Platform\PruneFilesTest > fil…  AssertionFailedError
  Output does not contain "company_files: candidates=3 referenced_skipped=1 removed=2 failed=0".
  ➜ 159▕     prune()->expectsOutputToContain('company_files: candidates=3 referenced_skipped=1 removed=2 failed=0')->assertSuccessful();
  Tests:    2 failed, 2 passed (28 assertions)
exit=1
$ git diff --stat -- api/app/Domain/Platform/Console/PruneFilesCommand.php  (after restore)
(clean)
```

## BR19 — Externals do not see members' profiles through the company route (C1)

```text
--- mutation: api/app/Domain/Tenancy/Http/Controllers/MembersController.php
diff --git a/api/app/Domain/Tenancy/Http/Controllers/MembersController.php b/api/app/Domain/Tenancy/Http/Controllers/MembersController.php
index 6b15e9a..6ad0aba 100644
--- a/api/app/Domain/Tenancy/Http/Controllers/MembersController.php
+++ b/api/app/Domain/Tenancy/Http/Controllers/MembersController.php
@@ -54,3 +54,2 @@ public function profile(Membership $member): ProfileResource
     {
-        Gate::authorize('viewAny', Membership::class);
         if ($member->status !== MembershipStatus::Active) {
$ cd api && vendor/bin/pest --colors=never tests/Feature/Tenancy/MemberProfileTest.php --filter "external"
   FAIL  Tests\Feature\Tenancy\MemberProfileTest
  ⨯ an external does not see other members' profiles or photos through…  0.32s
   FAILED  Tests\Feature\Tenancy\MemberProfileTest > an external does not se…
  Expected response status code [403] but received 200.
Failed asserting that 200 is identical to 403.
  Tests:    1 failed (2 assertions)
exit=1
$ git diff --stat -- api/app/Domain/Tenancy/Http/Controllers/MembersController.php  (after restore)
(clean)
```

