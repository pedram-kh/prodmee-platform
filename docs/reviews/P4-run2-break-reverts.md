# P4 run 2 — break-reverts (verbatim)

Each break was made in a separate checkout of `62331dd` (`git worktree`, so the web builder's e2e
never served a broken file), the named tests run, the file restored and compared (`restored`).
Run on 2026-12-07 against `prodmee_test`.

| # | Break | Caught by |
|---|---|---|
| BR1 | A member makes an offer (Q5) | `OffersTest` |
| BR2 | A paused offer takes the writer's answer (Q2) | `ModerationOffersTest` (after the test was sharpened; first run not caught, below) |
| BR3 | An exclusive accept leaves another offer open | `AcceptTest` (the first break was a no-op, below) |
| BR4 | Setter S10 writes a row of another story | `WriterSetterTest` |
| BR5 | The accept without the story lock | `ConcurrentAcceptTest` (two processes: deadlock) |
| BR6 | S10 entered for a company other than the offer's (Q1) | `AcceptTest` |
| BR7 | A revoked request still opens a gated material (Q4) | `AccessRequestsTest` |
| BR8 | W3: an admin section's address opened directly skips the second-factor step | `admin.spec.ts` (web) |

## Not caught at first, and why

- **BR2, first run:** the same break, `OfferThreadTest` only: `Tests: 4 passed (59 assertions)`. The
  story's own status check (optioned or withdrawn) refused the answer as well, so no test reached a
  paused offer on an open story. That state exists: an offer paused by an exclusive deal stays paused
  after the writer withdraws and republishes the story (`available`). `ModerationOffersTest` now
  answers that offer (accept, counter, decline: each 409 `offer_not_open`); commit `1aacd5f`. The run
  below is with it.
- **BR3, first run:** the break was `fn () => null ?? $this->pause->freeze(...)`, which still runs
  the freeze (`null ?? x` is `x`): `Tests: 5 passed`. My mistake in the break, not a gap; the run below
  replaces the freeze with `fn () => null`.
- **BR5:** caught at first through a worker's missing output (`Trying to access array offset on
  null`). The worker now reports any other exception as its outcome (`1aacd5f`), so the run below
  names the deadlock. The unbroken checkout passes the same test (2 passed, 15 assertions).

```
### BR1-member-makes-offer
--- break (diff):
@@ -132,7 +132,7 @@
 
     private function dealMaker(): void
     {
-        if ($this->current->partnerGrant() !== null || ! in_array($this->current->role(), ['owner', 'admin'], true)) {
+        if ($this->current->partnerGrant() !== null || ! in_array($this->current->role(), ['owner', 'admin', 'member'], true)) {
             throw new AuthorizationException;
         }
     }
--- run: pest tests/Feature/Content/OffersTest.php 
   FAILED  Tests\Feature\Content\OffersTest > an owner and an admin make off…   
  Expected response status code [403] but received 201.
Failed asserting that 201 is identical to 403.
  Tests:    1 failed, 12 passed (41 assertions)
restored
```

```
### BR2-frozen-offer-answerable
--- break (diff):
@@ -94,7 +94,7 @@
             $story = Story::query()->whereKey($found->story_id)->where('writer_id', $writer->id)->lockForUpdate()->first()
                 ?? throw new NotFoundHttpException;
             $offer = $this->offers->lock($writer, $offerId) ?? throw new NotFoundHttpException;
-            if ($offer->status !== OfferStatus::AwaitingWriter || $offer->story_id !== $story->id) {
+            if (! in_array($offer->status, [OfferStatus::AwaitingWriter, OfferStatus::Frozen], true) || $offer->story_id !== $story->id) {
                 throw new OfferNotOpen;
             }
             if (! in_array($story->status, [StoryStatus::Available, StoryStatus::Negotiating], true)) {
--- run: pest tests/Feature/Content/ModerationOffersTest.php 
   FAILED  Tests\Feature\Content\ModerationOffersTest > an offer paused by a…   
  Expected response status code [409] but received 500.
Failed asserting that 500 is identical to 409.
  Tests:    1 failed, 3 passed (36 assertions)
restored
```

```
### BR3-exclusive-leaves-offer-open
--- break (diff):
@@ -107,7 +107,7 @@
                 $story->forceFill(['status' => StoryStatus::Optioned])->save();
                 foreach ($this->offers->lockOthers($writer, $story->id, OfferStatus::open(), $offer->id) as $other) {
                     $this->writerWrite->run($other['companyId'], $writer, $story->id,
-                        fn () => $this->pause->freeze($other['id'], $story->id, FreezeReason::Optioned, $offer->id, $writer->user_id));
+                        fn () => null);
                 }
             } else {
                 SettleStory::settle($story);
--- run: pest tests/Feature/Content/AcceptTest.php 
   FAILED  Tests\Feature\Content\AcceptTest > exclusive: the story is option…   
  Failed asserting that two arrays are identical.
  Tests:    1 failed, 4 passed (40 assertions)
restored
```

```
### BR4-setter-writes-other-story
--- break (diff):
@@ -318,7 +318,7 @@
             'offer_messages' => $storyOfRow,
             default => $this->writerStoryId,
         };
-        if (! is_string($story) || strtolower($story) !== $this->writerStoryId) {
+        if (! is_string($story)) {
             throw new CompanyMismatch("A writer's write may touch only rows of its own story (setter S10).");
         }
         if ($table === 'projects') {
--- run: pest tests/Feature/Content/WriterSetterTest.php 
   FAILED  Tests\Feature\Content\WriterSetterTest > a row of its own story m…   
  Tests:    1 failed, 5 passed (29 assertions)
restored
```

```
### BR5-accept-without-story-lock
--- break (diff):
@@ -91,7 +91,7 @@
     {
         return DB::transaction(function () use ($writer, $offerId, $write, $event, $notice): Offer {
             $found = $this->offers->find($writer, $offerId) ?? throw new NotFoundHttpException;
-            $story = Story::query()->whereKey($found->story_id)->where('writer_id', $writer->id)->lockForUpdate()->first()
+            $story = Story::query()->whereKey($found->story_id)->where('writer_id', $writer->id)->first()
                 ?? throw new NotFoundHttpException;
             $offer = $this->offers->lock($writer, $offerId) ?? throw new NotFoundHttpException;
             if ($offer->status !== OfferStatus::AwaitingWriter || $offer->story_id !== $story->id) {
--- run: pest tests/Feature/Concurrency/ConcurrentAcceptTest.php 
   FAILED  Tests\Feature\Concurrency\ConcurrentAcceptTest >…   ErrorException   
   FAILED  Tests\Feature\Concurrency\ConcurrentAcceptTest >…   ErrorException   
  Tests:    2 failed (6 assertions)
restored
```

```
### BR6-S10-other-company
--- break (diff):
@@ -101,7 +101,7 @@
                 throw new StoryNotAvailable;
             }
 
-            $this->writerWrite->run($offer->company_id, $writer, $story->id, fn () => $write($offer, $story));
+            $this->writerWrite->run((string) (\App\Domain\Tenancy\Models\Company::query()->whereKeyNot($offer->company_id)->value('id') ?? $offer->company_id), $writer, $story->id, fn () => $write($offer, $story));
 
             if ($event === ActivityEvent::OfferAccepted && $offer->exclusive) {
                 $story->forceFill(['status' => StoryStatus::Optioned])->save();
--- run: pest tests/Feature/Content/AcceptTest.php 
   FAILED  Tests\Feature\Content\AcceptTest > exclusive: the story is option…   
  Expected response status code [200] but received 500.
Failed asserting that 500 is identical to 200.
   FAILED  Tests\Feature\Content\AcceptTest > not exclusive: the story stays…   
  Expected response status code [200] but received 500.
Failed asserting that 500 is identical to 200.
   FAILED  Tests\Feature\Content\AcceptTest > an accepted deal opens the gat…   
  Expected response status code [200] but received 500.
Failed asserting that 500 is identical to 200.
  Tests:    3 failed, 2 passed (31 assertions)
restored
```

```
### BR7-revoke-keeps-link
--- break (diff):
@@ -102,7 +102,7 @@
             return false;
         }
 
-        return StoryAccessRequest::query()->where('story_id', $story->id)->where('status', AccessStatus::Granted->value)->exists()
+        return StoryAccessRequest::query()->where('story_id', $story->id)->whereIn('status', [AccessStatus::Granted->value, AccessStatus::Revoked->value])->exists()
             || Offer::query()->where('story_id', $story->id)->where('status', OfferStatus::Accepted->value)->exists();
     }
 }
--- run: pest tests/Feature/Content/AccessRequestsTest.php 
   FAILED  Tests\Feature\Content\AccessRequestsTest > grant opens the gated…    
  Expected response status code [403] but received 200.
Failed asserting that 200 is identical to 403.
  Tests:    1 failed, 4 passed (50 assertions)
restored
```

### BR5, the full output (the deadlock named)
```
  ⨯⨯
  ────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\Concurrency\ConcurrentAcceptTest > two exclusive ac…   
  Failed asserting that two arrays are identical.
   Array &0 [
       0 => 'done',
  -    1 => 'offer_not_open',
  +    1 => 'error: Illuminate\Database\QueryException: SQLSTATE[40P01]: Deadlock detected: 7 ERROR:  deadlock detected\n
  +DETAIL:  Process 173853 waits for ShareLock on transaction 1622021; blocked by process 173852.\n
  +Process 173852 waits for ShareLock on transaction 1622022; blocked by process 173853.\n
  +HINT:  See server log for query details.\n
  +CONTEXT:  while locking tuple (0,3) in relation "stories" (Connection: pgsql, Host: 127.0.0.1, Port: 5440, Database: prodmee_test, SQL: select "offers".* from "offers" inner join "stories" on "stories"."id" = "offers"."story_id" where "stories"."writer_id" = 01a24da2-9637-73af-b931-958f322822f9 and "offers"."id" = 01a24da2-965d-70c9-b4f7-8fb9f2dd3d8c limit 1 for update)',
   ]
  at tests/Feature/Concurrency/ConcurrentAcceptTest.php:90
     86▕     $outcomes = [dealWorkerResult($first), dealWorkerResult($second)];
     87▕     $statuses = [offerStatus($a, $acme), offerStatus($b, $north)];
     88▕     sort($outcomes);
     89▕     sort($statuses);
  ➜  90▕     expect($outcomes)->toBe(['done', 'offer_not_open'])
     91▕         ->and($statuses)->toBe(['accepted', 'frozen'])
     92▕         ->and(inCompany($acme, fn () => Project::query()->count()) + inCompany($north, fn () => Project::query()->count()))->toBe(1)
     93▕         ->and(Story::query()->find($story->id)?->status->value)->toBe('optioned');
     94▕ });
  1   tests/Feature/Concurrency/ConcurrentAcceptTest.php:90
  ────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\Concurrency\ConcurrentAcceptTest > an accept and a…    
  Failed asserting that an array contains 'offer_not_open'.
  at tests/Feature/Concurrency/ConcurrentAcceptTest.php:109
    105▕ 
    106▕     $outcomes = ['accept' => dealWorkerResult($accept), 'withdraw' => dealWorkerResult($withdraw)];
    107▕     $status = offerStatus($a, $acme);
    108▕     $projects = inCompany($acme, fn () => Project::query()->count());
  ➜ 109▕     expect(array_values($outcomes))->toContain('done')->toContain('offer_not_open')
    110▕         ->and($status === 'accepted' ? [$outcomes['accept'], $projects] : [$outcomes['withdraw'], $projects])
    111▕         ->toBe($status === 'accepted' ? ['done', 1] : ['done', 0])
    112▕         ->and(inCompany($acme, fn () => Offer::query()->findOrFail($a)->project_id !== null))->toBe($status === 'accepted');
    113▕ });
  1   tests/Feature/Concurrency/ConcurrentAcceptTest.php:109
  Tests:    2 failed (10 assertions)
  Duration: 6.56s
```

## BR8 (W3, web; made in place after the web builder had finished)

```
### BR8-admin-section-skips-second-factor
--- break (diff):
@@ -32,7 +32,7 @@
   if (admin.access === 'none' || admin.status === null) return 'none'
   if (settingUp.value) return 'setup'
   if (!admin.status.enrolled) return 'closed'
-  return admin.passed() ? 'open' : 'verify'
+  return 'open'
 })
 </script>
 
--- run: npx vitest run src/shared/admin/admin.spec.ts
     × asks for a code on this device; a wrong one shows why; a right one opens the area 4ms
     × a recovery code can be used instead 5ms
     × suspending asks for a fresh code when the API says so, then suspends 27ms
     × a section's address opened directly still asks for the second factor (P4 run 2 W3) 2ms
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 4 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/shared/admin/admin.spec.ts > the admin gate (P1-07, D2, D5) > asks for a code on this device; a wrong one shows why; a right one opens the area
 FAIL  src/shared/admin/admin.spec.ts > the admin gate (P1-07, D2, D5) > a recovery code can be used instead
 FAIL  src/shared/admin/admin.spec.ts > sensitive actions (P3: a code from the last 15 minutes) > suspending asks for a fresh code when the API says so, then suspends
 FAIL  src/shared/admin/admin.spec.ts > sensitive actions (P3: a code from the last 15 minutes) > a section's address opened directly still asks for the second factor (P4 run 2 W3)
 Test Files  1 failed (1)
      Tests  4 failed | 6 passed (10)
restored
```
