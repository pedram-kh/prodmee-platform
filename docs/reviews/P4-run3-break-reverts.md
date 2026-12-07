# P4 run 3 — break-reverts (verbatim)

Run in a separate checkout of `f10cec3` (the run 3 API, unchanged since), against the test database
only. Each break is applied, the named test file runs, and the file is restored (`restored` is the
byte comparison). Eight breaks, all caught; **BR1 and BR7 at the second attempt**, explained:

- **BR1, first attempt not caught:** widening `MyStoriesTool::doors()` to the company door alone
  changes nothing, because `ContentTools::writer()` also refuses any door but `content` (a guard
  behind a guard). The second attempt removes both guards; the doors test fails.
- **BR7, first attempt not caught:** the break registered a second `GET /admin/content-lists`
  outside `platform.admin`, but two routes with the same method and path replace each other and the
  admin one was registered later, so nothing changed. The second attempt moves the route out of the
  admin group; the non-admin test gets 200 instead of 404.

| # | Break | Test | Result |
|---|---|---|---|
| BR1 | a writer tool offered in the company door | `SicalaContentToolsTest` (doors) | caught (second attempt) |
| BR2 | the content context carrying `companies` | `SicalaContentToolsTest` (the Content door) | caught |
| BR3 | a producer search returning material names | `SicalaContentToolsTest` (producer search) | caught |
| BR4 | `content_make_offer` allowed for a member | `SicalaContentToolsTest` (doors) | caught |
| BR5 | a hidden option offered to a new story | `ContentListsTest` (hidden option) | caught |
| BR6 | a story keeping its hidden option refused on save | `ContentListsTest` (hidden option) | caught |
| BR7 | the admin lists route without `platform.admin` | `ContentListsTest` (non-admin) | caught (second attempt) |
| BR8 | V4e writing the added code into the project's format | `ContentListsTest` (V4e) | caught |

## First pass (all eight)

```
### BR1-writer-tool-in-company-door
--- break (diff):
@@ -49,7 +49,7 @@
 
     public function doors(): array
     {
-        return ['content'];
+        return ['content', 'company'];
     }
 
     public function allowed(ToolContext $context): bool
--- run: pest tests/Feature/Sicala/SicalaContentToolsTest.php 
  Tests:    7 passed (105 assertions)
restored
### BR2-content-context-companies
--- break (diff):
@@ -65,6 +65,7 @@
             'person' => ['id' => $scope->userId, 'name' => $name, 'locale' => $locale],
             'writer' => ['penName' => $this->writers->penName($scope->userId)],
             'door' => 'content',
+            'companies' => $this->companies->membershipsOf($scope->userId),
             'screen' => $screen,
             'today' => now()->utc()->toDateString(),
         ];
--- run: pest tests/Feature/Sicala/SicalaContentToolsTest.php 
   FAILED  Tests\Feature\Sicala\SicalaContentToolsTest > the Content door: i…   
Failed asserting that true is false.
  Tests:    1 failed, 6 passed (96 assertions)
restored
### BR3-search-returns-materials
--- break (diff):
@@ -106,6 +106,7 @@
                 'title' => $s->title,
                 'penName' => $s->writer->pen_name,
                 'logline' => $s->logline,
+                'materials' => $s->documents()->pluck('name')->all(),
                 'tagline' => $s->tagline,
                 'format' => $names['format'],
                 'genre' => $names['genre'],
--- run: pest tests/Feature/Sicala/SicalaContentToolsTest.php 
   FAILED  Tests\Feature\Sicala\SicalaContentToolsTest > producer search: pu…   
Failed asserting that true is false.
  Tests:    1 failed, 6 passed (103 assertions)
restored
### BR4-member-makes-offer
--- break (diff):
@@ -59,7 +59,7 @@
     /** Owners and admins make offers (P7 = A, P12). */
     public function dealMaker(ToolContext $context): bool
     {
-        return $this->internal($context) && in_array($context->role, ['owner', 'admin'], true);
+        return $this->internal($context) && in_array($context->role, ['owner', 'admin', 'member'], true);
     }
 
     public function locale(ToolContext $context): string
--- run: pest tests/Feature/Sicala/SicalaContentToolsTest.php 
   FAILED  Tests\Feature\Sicala\SicalaContentToolsTest > doors: the writer's…   
  Failed asserting that two arrays are identical.
  Tests:    1 failed, 6 passed (92 assertions)
restored
### BR5-hidden-option-offered
--- break (diff):
@@ -67,7 +67,7 @@
             $current = $this->currentStory();
             foreach (['format' => 'format', 'genre' => 'genre'] as $key => $kind) {
                 $value = $this->input($key);
-                if (! is_string($value) || $validator->errors()->has($key) || in_array($value, $lists->visibleCodes($kind), true)) {
+                if (! is_string($value) || $validator->errors()->has($key) || in_array($value, $lists->codes($kind), true)) {
                     continue;
                 }
                 if ($current === null || $current->{$kind} !== $value) {
--- run: pest tests/Feature/Content/ContentListsTest.php 
   FAILED  Tests\Feature\Content\ContentListsTest > a hidden option is not o…   
  Expected response status code [422] but received 201.
Failed asserting that 201 is identical to 422.
  Tests:    1 failed, 6 passed (119 assertions)
restored
### BR6-current-hidden-refused
--- break (diff):
@@ -70,7 +70,7 @@
                 if (! is_string($value) || $validator->errors()->has($key) || in_array($value, $lists->visibleCodes($kind), true)) {
                     continue;
                 }
-                if ($current === null || $current->{$kind} !== $value) {
+                if (true) {
                     $validator->errors()->add($key, (string) __('content.lists.not_offered'));
                 }
             }
--- run: pest tests/Feature/Content/ContentListsTest.php 
   FAILED  Tests\Feature\Content\ContentListsTest > a hidden option is not o…   
  Expected response status code [200] but received 422.
Failed asserting that 422 is identical to 200.
  Tests:    1 failed, 6 passed (124 assertions)
restored
### BR7-admin-lists-without-platform-admin
--- break (diff):
@@ -146,6 +146,7 @@
     Route::post('/me/writer', [WriterController::class, 'store'])->name('v1.me.writer.store');
     // P4 run 3 (V4): the formats and genres, platform vocabulary, for any signed-in person.
     Route::get('/content-lists', ContentListsController::class)->name('v1.content_lists.index');
+    Route::get('/admin/content-lists', [AdminContentListsController::class, 'index'])->name('v1.admin.content_lists.index_open');
     Route::middleware('writer')->prefix('me')->name('v1.me.')->group(function () {
         Route::get('/writer', [WriterController::class, 'show'])->name('writer.show');
         Route::patch('/writer', [WriterController::class, 'update'])->name('writer.update');
--- run: pest tests/Feature/Content/ContentListsTest.php 
  Tests:    7 passed (134 assertions)
restored
### BR8-added-code-into-project-format
--- break (diff):
@@ -153,7 +153,7 @@
         $format = $story->format;
         if (! $this->lists->isSlateCode('format', $format)) {
             $note .= ' · '.__('content.deal_project_format', ['name' => $this->lists->name('format', $format, app()->getLocale())]);
-            $format = 'other';
+            // $format stays the added code
         }
         $genre = $story->genre;
         if ($genre !== null && ! $this->lists->isSlateCode('genre', $genre)) {
--- run: pest tests/Feature/Content/ContentListsTest.php 
   FAILED  Tests\Feature\Content\ContentListsTest > V4e: built-in codes go t…   
  Expected response status code [200] but received 500.
Failed asserting that 500 is identical to 200.
  Tests:    1 failed, 6 passed (128 assertions)
restored
```

## Second attempts

```
### BR1b-writer-tool-in-company-door
--- break (diff):
@@ -49,7 +49,7 @@
 
     public function doors(): array
     {
-        return ['content'];
+        return ['content', 'company'];
     }
 
     public function allowed(ToolContext $context): bool

@@ -28,9 +28,6 @@
     /** The signed-in writer, only in the Content door. */
     public function writer(ToolContext $context): ?WriterProfile
     {
-        if ($context->door() !== 'content') {
-            return null;
-        }
 
         return WriterProfile::query()->where('user_id', $context->userId)->first();
     }

--- run: pest tests/Feature/Sicala/SicalaContentToolsTest.php
   FAILED  Tests\Feature\Sicala\SicalaContentToolsTest > doors: the writer's…   
  Failed asserting that two arrays are identical.
  Tests:    1 failed, 6 passed (90 assertions)
restored
### BR7b-admin-lists-without-platform-admin
--- break (diff):
@@ -146,6 +146,7 @@
     Route::post('/me/writer', [WriterController::class, 'store'])->name('v1.me.writer.store');
     // P4 run 3 (V4): the formats and genres, platform vocabulary, for any signed-in person.
     Route::get('/content-lists', ContentListsController::class)->name('v1.content_lists.index');
+    Route::get('/admin/content-lists', [AdminContentListsController::class, 'index'])->name('v1.admin.content_lists.index');
     Route::middleware('writer')->prefix('me')->name('v1.me.')->group(function () {
         Route::get('/writer', [WriterController::class, 'show'])->name('writer.show');
         Route::patch('/writer', [WriterController::class, 'update'])->name('writer.update');
@@ -498,8 +499,8 @@
         // P4 (P10): stories, for moderation.
         Route::get('/stories', [AdminStoriesController::class, 'index'])->name('v1.admin.stories.index');
         // P4 run 3 (V4): the formats and genres writers choose from.
-        Route::get('/content-lists', [AdminContentListsController::class, 'index'])->name('v1.admin.content_lists.index');
 
+
         // Sensitive: a code entered in the last 15 minutes (P3 = A).
         Route::middleware('second.factor:fresh')->group(function () {
             Route::post('/companies', [AdminCompaniesController::class, 'store'])->name('v1.admin.companies.store');

--- run: pest tests/Feature/Content/ContentListsTest.php
   FAILED  Tests\Feature\Content\ContentListsTest > a non-admin is refused (…   
  Expected response status code [404] but received 200.
Failed asserting that 200 is identical to 404.
  Tests:    1 failed, 6 passed (124 assertions)
restored
```
