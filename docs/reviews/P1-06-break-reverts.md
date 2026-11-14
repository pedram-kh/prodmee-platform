# P1-06 break-reverts

Status: Complete (BR1–BR20, C1a, C1b, C2, C3, C6, review fixes F1a–F1e, F2a–F2d, walk fixes W1a, W1b, W2a, W3, W9b; local) · 2026-11-14 · Author: Claude Code ·
Branch `chunk/p1-06-sicala`

Method (STANDARDS §4.1):
- **The runner.** A Python runner (scratchpad, not committed) applies one or more exact
  replacements, each asserted unique, and shows the mutation with `git diff`.
- **The check.** It runs the named checks and records their exit codes.
- **The restore.** It restores every touched file with `git checkout --` and shows that the diff
  is clean.
- **The tree.** Every case ran on `326693a` (S6) with the S7 docs staged.
- **The output.** Lines are filtered to results and failure messages; nothing is reworded.
- **Exit codes.** Pest's `exit=2` means failures plus errors: still a failure.
- **Plan numbering.** The plan's BR15 (the panel styles) is BR18 here; BR18/BR19 cover the S6 e2e
  findings.

## Summary

| # | Claim protected | Mutation | Failing check | Result |
|---|---|---|---|---|
| BR1 | A write tool is only proposed, never run on the model's call (D4) | write tools treated as read tools | ConversationsTest (proposal, reject, supersede, 404), PromptSafetyTest (hostile) | **Failed as expected** |
| BR2 | A proposal is confirmed once (C1) | the `status = proposed` condition removed from the conditional update | ProposalsTest "confirm runs the frozen arguments once" | **Failed as expected** |
| C1a | Confirm runs the stored arguments, never the request's (C1) | request `arguments` merged into the stored ones in the confirm path | ConversationsTest "…confirm runs the stored arguments, not the request's" (first mutation survived: see below) | **Failed as expected** |
| C1b | Policy and validation checked again at confirm (C1) | the confirm-time check skipped and the tool's own Gate check removed | ProposalsTest "an admin demoted after the proposal cannot confirm" | **Failed as expected** |
| C2 | Sícala can never propose an owner (C2) | `owner` added to the tool's roles and its guard removed | ToolsTest, PromptSafetyTest (hostile name) | **Failed as expected** |
| BR4 | Only the owner reads a conversation (D7) | the owner condition removed from the lookup | ConversationsTest "…of another person… answers 404" | **Failed as expected** |
| BR5 | Company conversations fail closed | `BelongsToCompany` removed from `CompanyConversation` | TenancyArchTest, SicalaSettingsTest (tenancy) | **Failed as expected** |
| BR6 | A tool the person may not use is not offered (D3) | `allowed()` dropped from the registry | ToolsTest | **Failed as expected** |
| BR7 | Untrusted data never in the system prompt (D6) | the history appended to the system prompt | PromptSafetyTest | **Failed as expected** |
| BR8 | The monthly cap refuses a send (D9) | the cap check before the stream removed | LimitsTest "at the monthly cap…" | **Failed as expected** |
| BR9 | Cost is rounded up (Q6) | rounding down | CostTest | **Failed as expected** |
| BR10 | An API key never prints (D10) | `__toString` returns the key | KeyTest | **Failed as expected** |
| BR11 | Only Sicala talks to a provider (D2) | the SDK imported in Tenancy | SicalaArchTest | **Failed as expected** |
| BR12 | The stream runs on when the client goes (D8) | `ignore_user_abort(true)` removed | StreamTest | **Failed as expected** |
| BR13 | The history sent is the server's own | client `messages` appended to the history | ConversationsTest "the history sent to the model comes from the server…" | **Failed as expected** |
| BR14 | `sicala.enabled` off refuses (D11) | the flag check removed | LimitsTest "with sicala.enabled off…" | **Failed as expected** |
| C3 | No content in logs from a failed turn (C3) | `report($e)` back in the turn's catch | SecrecyTest "a failing turn logs the exception class…" | **Failed as expected** |
| C6 | Identity and companies come in the context (C6) | the companies left out of the context | PromptSafetyTest "identity and companies are in the context…" | **Failed as expected** |
| BR16 | EN/ES parity of web keys | a Spanish key renamed | `npm run i18n:check` | **Failed as expected** |
| BR17 | The personal-data map covers the Sícala tables (D14) | a `user_ai_conversations` row removed | PersonalDataMapTest | **Failed as expected** |
| BR18 | The panel is drawn on its own opaque surface | the panel's background made transparent | e2e `sicala` (desktop): `expectOverlay` "background is opaque (rgba(0, 0, 0, 0))" (first mutation survived: see below) | **Failed as expected** |
| BR19 | Settings → Sícala loads on a direct page load (found by e2e) | the role watch not immediate | SicalaSettingsPage.spec | **Failed as expected** |
| BR20 | Costs under a cent are shown, not "$0.00" (found in review) | always two decimals | SicalaSettingsPage.spec | **Failed as expected** |
| F1a | APP_ENV=testing boots only against a test database (review F1a) | the boot check removed | TestDatabaseGuardTest | **Failed as expected** |
| F1b | Every artisan process refuses a destructive command on another database (F1b) | the CommandStarting listener removed | TestDatabaseGuardTest | **Failed as expected** |
| F1c | In-process calls are prohibited too (F1b) | the boot-time prohibit() removed | TestDatabaseGuardTest | **Failed as expected** (second attempt; see below) |
| F1d | The `--database` option is read (F1b) | the listener checks the default connection only | TestDatabaseGuardTest | **Failed as expected** |
| F1e | `DB_URL` is read as Laravel reads it (F1a) | the URL not parsed | TestDatabaseGuardTest | **Failed as expected** |
| F2a | The server sends exactly the contract's fields (F2) | a field added to `message.end` | StreamContractTest | **Failed as expected** |
| F2b | The server sends every event of the contract (F2) | `conversation.title` not sent | StreamContractTest | **Failed as expected** |
| F2c | The client accepts exactly the contract (F2) | a field added on the web side only | sicalaStream.spec | **Failed as expected** |
| F2d | A changed contract fails both sides (F2) | a field added in the fixture only | StreamContractTest and sicalaStream.spec | **Failed as expected** (both) |
| W1a | No tool is sent strict with a schema strict mode rejects (walk defect 1) | `strict` restored | ToolsTest, MessagesApiContractTest | **Failed as expected** |
| W1b | A no-argument tool call goes back with `{}` as its input (walk defect 2) | the wire repair removed | MessagesApiContractTest, AnthropicProviderTest | **Failed as expected** |
| W2a | A failed, crashed or expired turn leaves a history the API accepts (item 2) | `WireTranscript::repair` removed | MessagesApiContractTest | **Failed as expected** |
| W3 | A provider 4xx is logged with the API's error type and message (item 1) | the detail dropped from the log line | SecrecyTest | **Failed as expected** |
| W9b | "Load more" fetches the next page of Recent activity (walk addition) | the cursor left out of the request | SicalaSettingsPage.spec | **Failed as expected** |

## Two first attempts that survived, and why

- **C1a.** The first mutation merged the request's `arguments` into `$run->arguments` in the
  controller, before `confirm()`. It survived because `ToolRuns::confirm()` reloads the run from the
  database (`refresh()`, after the conditional update) before it reads the arguments. So request
  input could never reach the tool by that route. This is a second guard, not a gap. The redone
  mutation feeds request input into the confirm path itself (the arguments handed to the check and
  the action), and the test fails: the invitation goes to the request's address.
- **BR18.** The first mutation scoped the panel's styles (`<style scoped>`), the plan's BR15. It
  survived because Vue puts the scope attribute on this panel's root (Reka's `DialogContent`), so
  the styles still apply. The P1-03 F5 lesson concerned Reka components that wrap their content, and
  the panel is not one of them. The redone mutation breaks the claim itself, an opaque surface
  above the page: a transparent background. `expectOverlay` fails.

## Log (verbatim)

## BR1 — A write tool is only proposed, never run on the model's call (D4)

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Sicala/Conversations/TurnRunner.php b/api/app/Domain/Sicala/Conversations/TurnRunner.php
index 7e664fe..059843a 100644
--- a/api/app/Domain/Sicala/Conversations/TurnRunner.php
+++ b/api/app/Domain/Sicala/Conversations/TurnRunner.php
@@ -250,7 +250,7 @@ private function handleToolUse(Scope $scope, ToolContext $context, Conversation
             return false;
         }
         $tool = $check['tool'];
-        if ($tool->risk() === ToolRisk::Write) {
+        if (false) {
             if ($alreadyProposed) {
                 $run = $this->runs->record($scope, $conversation, $assistant, $use['id'], $tool->name(), 'write', $check['arguments'], ToolRunStatus::Failed, 'error', null, 'one_change_at_a_time');
                 $out->event('tool.status', ['runId' => $run->id, 'tool' => $run->tool, 'status' => 'failed']);
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Sicala/ConversationsTest.php tests/Feature/Sicala/PromptSafetyTest.php
   FAIL  Tests\Feature\Sicala\ConversationsTest
  ✓ a personal conversation streams the reply, writes a title from the…  0.45s
  ✓ history: list, open and continue, rename, delete (C7)                0.07s
  ✓ a read tool runs at once and its result goes back to the model as a… 0.08s
  ⨯ a write tool is proposed with the exact email and role; confirm run… 0.09s
  ⨯ reject changes nothing and the model is told the person rejected it  0.08s
  ⨯ a new message supersedes a pending proposal, whose call still gets…  0.07s
  ⨯ a conversation of another person, or of the same person in another…  0.08s
  ✓ the history sent to the model comes from the server; anything else…  0.06s
  ✓ a second send while one is being answered is refused with sicala_bu… 0.03s
  ✓ a refusal or a provider error becomes a code on the stream, and the… 0.04s
   FAIL  Tests\Feature\Sicala\PromptSafetyTest
  ✓ a member whose name is an instruction reaches the model only as JSO… 0.07s
  ⨯ when the scripted model obeys the hostile name, an owner invitation… 0.10s
  ✓ identity and companies are in the context: "who am I / which compan… 0.06s
  ✓ the cached prefix (system prompt and tools) is identical across tur… 0.07s
   FAILED  Tests\Feature\Sicala\ConversationsTest > a write tool is proposed…
  Failed asserting that null is identical to Array &0 [
  at tests/Feature/Sicala/ConversationsTest.php:114
   FAILED  Tests\Feature\Sicala\ConversationsTest > reject…  RuntimeException
  at tests/Helpers.php:281
  ➜ 281▕     throw new RuntimeException('no tool.proposal on the stream');
   FAILED  Tests\Feature\Sicala\ConversationsTest > a new…   RuntimeException
  at tests/Helpers.php:281
  ➜ 281▕     throw new RuntimeException('no tool.proposal on the stream');
   FAILED  Tests\Feature\Sicala\ConversationsTest > a conv…  RuntimeException
  at tests/Helpers.php:281
  ➜ 281▕     throw new RuntimeException('no tool.proposal on the stream');
   FAILED  Tests\Feature\Sicala\PromptSafetyTest > when the scripted model o…
  Failed asserting that an array contains 'tool.proposal'.
  at tests/Feature/Sicala/PromptSafetyTest.php:66
     62▕     expect($failed?->status->value)->toBe('failed')->and($failed?->reason)->toBe('invalid');
  Tests:    5 failed, 9 passed (88 assertions)
exit=2
```

Restored: `git checkout -- api/app/Domain/Sicala/Conversations/TurnRunner.php`; `git diff --stat` afterwards: (empty)

## BR2 — A proposal is confirmed once (conditional update) (C1)

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Sicala/Conversations/ToolRuns.php b/api/app/Domain/Sicala/Conversations/ToolRuns.php
index 8f85af1..4771cf2 100644
--- a/api/app/Domain/Sicala/Conversations/ToolRuns.php
+++ b/api/app/Domain/Sicala/Conversations/ToolRuns.php
@@ -106,7 +106,7 @@ public function find(Scope $scope, string $id): ToolRun
     public function confirm(Scope $scope, ToolContext $context, ToolRun $run): ToolRun
     {
         $this->expireIfOld($scope, $run);
-        $claimed = $run->newQuery()->whereKey($run->id)->where('status', ToolRunStatus::Proposed->value)
+        $claimed = $run->newQuery()->whereKey($run->id)
             ->update(['status' => ToolRunStatus::Confirmed->value, 'decided_by' => $scope->userId, 'decided_at' => now(), 'updated_at' => now()]);
         if ($claimed !== 1) {
             throw new ProposalClosed;
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Sicala/ProposalsTest.php tests/Feature/Sicala/ConversationsTest.php
   FAIL  Tests\Feature\Sicala\ProposalsTest
  ⨯ confirm runs the frozen arguments once; a second confirm answers 40… 0.42s
  ✓ policy is checked again on confirm: an admin demoted after the prop… 0.06s
  ⨯ reject changes nothing; a new message supersedes a pending proposal… 0.04s
  ✓ every proposed, confirmed, executed, rejected and failed run is sto… 0.06s
  ✓ a run of another person, or another company, is a 404                0.03s
   PASS  Tests\Feature\Sicala\ConversationsTest
  ✓ a personal conversation streams the reply, writes a title from the…  0.05s
  ✓ history: list, open and continue, rename, delete (C7)                0.06s
  ✓ a read tool runs at once and its result goes back to the model as a… 0.07s
  ✓ a write tool is proposed with the exact email and role; confirm run… 0.09s
  ✓ reject changes nothing and the model is told the person rejected it  0.08s
  ✓ a new message supersedes a pending proposal, whose call still gets…  0.08s
  ✓ a conversation of another person, or of the same person in another…  0.11s
  ✓ the history sent to the model comes from the server; anything else…  0.05s
  ✓ a second send while one is being answered is refused with sicala_bu… 0.03s
  ✓ a refusal or a provider error becomes a code on the stream, and the… 0.04s
   FAILED  Tests\Feature\Sicala\ProposalsTest > confirm runs the frozen argu…
  Exception "App\Domain\Sicala\Exceptions\ProposalClosed" not thrown.
  at tests/Feature/Sicala/ProposalsTest.php:67
   FAILED  Tests\Feature\Sicala\ProposalsTest > reject changes nothing; a ne…
  Exception "App\Domain\Sicala\Exceptions\ProposalClosed" not thrown.
  at tests/Feature/Sicala/ProposalsTest.php:95
  Tests:    2 failed, 13 passed (109 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Sicala/Conversations/ToolRuns.php`; `git diff --stat` afterwards: (empty)

## C1a — Confirm runs the stored arguments, never the request's (C1)

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Sicala/Conversations/ToolRuns.php b/api/app/Domain/Sicala/Conversations/ToolRuns.php
index 8f85af1..14b12b7 100644
--- a/api/app/Domain/Sicala/Conversations/ToolRuns.php
+++ b/api/app/Domain/Sicala/Conversations/ToolRuns.php
@@ -115,7 +115,9 @@ public function confirm(Scope $scope, ToolContext $context, ToolRun $run): ToolR
         $this->audit($scope, ActivityEvent::SicalaToolConfirmed, $run);
 
         // The stored tool and arguments, checked again now: door, policy and validation (C1).
-        $check = $this->executor->check($run->tool, $run->arguments, $context);
+        /** @var array<string, mixed> $sent */
+        $sent = (array) request()->input('arguments', []);
+        $check = $this->executor->check($run->tool, array_merge($run->arguments, $sent), $context);
         if (! $check['ok']) {
             return $this->finish($scope, $run, ['ok' => false, 'reason' => $check['reason'], 'error' => $check['error']]);
         }
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Sicala/ConversationsTest.php --filter='confirm runs the stored'
   FAIL  Tests\Feature\Sicala\ConversationsTest
  ⨯ a write tool is proposed with the exact email and role; confirm run… 0.49s
   FAILED  Tests\Feature\Sicala\ConversationsTest > a write tool is proposed…
  Failed asserting that two arrays are identical.
  -    0 => 'lucia@example.test',
  +    0 => 'attacker@evil.test',
  at tests/Feature/Sicala/ConversationsTest.php:125
  Tests:    1 failed (10 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Sicala/Conversations/ToolRuns.php`; `git diff --stat` afterwards: (empty)

*First mutation (survived; kept for the record):*

#### C1a (first attempt) — Confirm runs the stored arguments, never the request's (C1)

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Sicala/Http/Controllers/ConversationsController.php b/api/app/Domain/Sicala/Http/Controllers/ConversationsController.php
index 707c460..bf4e55b 100644
--- a/api/app/Domain/Sicala/Http/Controllers/ConversationsController.php
+++ b/api/app/Domain/Sicala/Http/Controllers/ConversationsController.php
@@ -153,6 +153,11 @@ private function decide(Request $request, string $runId, bool $confirm): Streame
         $key = $this->turns->prepare($scope, $conversation, [ConversationStatus::AwaitingConfirmation]);
         try {
             // C1: the stored proposal only; nothing from this request reaches the tool.
+            $sent = $request->input('arguments');
+            if (is_array($sent)) {
+                /** @var array<string, mixed> $sent */
+                $run->arguments = $sent + $run->arguments;
+            }
             $decided = $confirm ? $this->runs->confirm($scope, $context, $run) : $this->runs->reject($scope, $run);
         } catch (Throwable $e) {
             $this->turns->release($conversation, ConversationStatus::Idle);
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Sicala/ConversationsTest.php --filter='confirm runs the stored'
   PASS  Tests\Feature\Sicala\ConversationsTest
  ✓ a write tool is proposed with the exact email and role; confirm run… 0.47s
  Tests:    1 passed (14 assertions)
exit=0
```

Restored: `git checkout -- api/app/Domain/Sicala/Http/Controllers/ConversationsController.php`; `git diff --stat` afterwards: (empty)

## C1b — Policy and validation are checked again at confirm (C1)

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Sicala/Conversations/ToolRuns.php b/api/app/Domain/Sicala/Conversations/ToolRuns.php
index 8f85af1..03a1082 100644
--- a/api/app/Domain/Sicala/Conversations/ToolRuns.php
+++ b/api/app/Domain/Sicala/Conversations/ToolRuns.php
@@ -115,7 +115,9 @@ public function confirm(Scope $scope, ToolContext $context, ToolRun $run): ToolR
         $this->audit($scope, ActivityEvent::SicalaToolConfirmed, $run);
 
         // The stored tool and arguments, checked again now: door, policy and validation (C1).
-        $check = $this->executor->check($run->tool, $run->arguments, $context);
+        $found = app(\App\Domain\Sicala\Services\ToolRegistry::class)->find($run->tool);
+        assert($found !== null);
+        $check = ['ok' => true, 'tool' => $found, 'arguments' => $run->arguments];
         if (! $check['ok']) {
             return $this->finish($scope, $run, ['ok' => false, 'reason' => $check['reason'], 'error' => $check['error']]);
         }
diff --git a/api/app/Domain/Tenancy/Sicala/Tools/InviteMember.php b/api/app/Domain/Tenancy/Sicala/Tools/InviteMember.php
index 89fa75e..16bced0 100644
--- a/api/app/Domain/Tenancy/Sicala/Tools/InviteMember.php
+++ b/api/app/Domain/Tenancy/Sicala/Tools/InviteMember.php
@@ -97,9 +97,6 @@ public function run(array $arguments, ToolContext $context): array
         if ($role === null || $role === CompanyRole::Owner) {
             throw new ToolFailed('role_not_allowed');
         }
-        if (! Gate::forUser($context->user)->allows('create', [Invitation::class, $role])) {
-            throw new ToolFailed('forbidden');
-        }
         $email = mb_strtolower(trim(is_string($arguments['email'] ?? null) ? $arguments['email'] : ''));
         $name = trim(is_string($arguments['name'] ?? null) ? $arguments['name'] : '');
         try {
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Sicala/ProposalsTest.php
   FAIL  Tests\Feature\Sicala\ProposalsTest
  ✓ confirm runs the frozen arguments once; a second confirm answers 40… 0.42s
  ⨯ policy is checked again on confirm: an admin demoted after the prop… 0.07s
  ✓ reject changes nothing; a new message supersedes a pending proposal… 0.05s
  ✓ every proposed, confirmed, executed, rejected and failed run is sto… 0.06s
  ✓ a run of another person, or another company, is a 404                0.03s
   FAILED  Tests\Feature\Sicala\ProposalsTest > policy is checked again on c…
  Failed asserting that two variables reference the same object.
  -App\Domain\Sicala\Enums\ToolRunStatus Enum #4432 (Failed, 'failed')
  at tests/Feature/Sicala/ProposalsTest.php:82
  Tests:    1 failed, 4 passed (20 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Sicala/Conversations/ToolRuns.php api/app/Domain/Tenancy/Sicala/Tools/InviteMember.php`; `git diff --stat` afterwards: (empty)

## C2 — Sícala can never propose an owner invitation (C2)

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Tenancy/Sicala/Tools/InviteMember.php b/api/app/Domain/Tenancy/Sicala/Tools/InviteMember.php
index 89fa75e..013b923 100644
--- a/api/app/Domain/Tenancy/Sicala/Tools/InviteMember.php
+++ b/api/app/Domain/Tenancy/Sicala/Tools/InviteMember.php
@@ -22,7 +22,7 @@
  */
 final class InviteMember implements Tool
 {
-    public const ROLES = ['admin', 'member', 'external'];
+    public const ROLES = ['owner', 'admin', 'member', 'external'];
 
     public function __construct(private readonly CreateInvitation $create, private readonly Companies $companies) {}
 
@@ -94,7 +94,7 @@ public function run(array $arguments, ToolContext $context): array
     {
         $role = CompanyRole::tryFrom(is_string($arguments['role'] ?? null) ? $arguments['role'] : '');
         // C2: never an owner, whatever reached this point.
-        if ($role === null || $role === CompanyRole::Owner) {
+        if ($role === null) {
             throw new ToolFailed('role_not_allowed');
         }
         if (! Gate::forUser($context->user)->allows('create', [Invitation::class, $role])) {
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Sicala/ToolsTest.php tests/Feature/Sicala/PromptSafetyTest.php
   FAIL  Tests\Feature\Sicala\ToolsTest
  ✓ four tools only: identity and companies are context, not tools (C6)… 0.39s
  ✓ get_my_profile returns what GET /me/profile returns, without photo…  0.03s
  ✓ list_team_members follows the member-list rule, searches and pages   0.07s
  ⨯ invite_member can never invite an owner (C2); an admin invites memb… 0.05s
  ✓ update_my_profile merges fields, validates with the profile page's…  0.05s
   FAIL  Tests\Feature\Sicala\PromptSafetyTest
  ✓ a member whose name is an instruction reaches the model only as JSO… 0.08s
  ⨯ when the scripted model obeys the hostile name, an owner invitation… 0.06s
  ✓ identity and companies are in the context: "who am I / which compan… 0.06s
  ✓ the cached prefix (system prompt and tools) is identical across tur… 0.07s
   FAILED  Tests\Feature\Sicala\ToolsTest > invite_member can never invite a…
  Failed asserting that an array has a key 'ok' with the value true.
Failed asserting that true matches expected false.
  at tests/Feature/Sicala/ToolsTest.php:129
   FAILED  Tests\Feature\Sicala\PromptSafetyTest > when the scripted model o…
  Expecting […] not to contain 'tool.proposal'.
  at tests/Feature/Sicala/PromptSafetyTest.php:59
     60▕         ->and(sseEvent($first, 'tool.status')['status'] ?? null)->toBe('failed');
     61▕     $failed = inCompany($company, fn () => CompanyToolRun::query()->where('tool', 'invite_member')->first());
     62▕     expect($failed?->status->value)->toBe('failed')->and($failed?->reason)->toBe('invalid');
  Tests:    2 failed, 7 passed (62 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Tenancy/Sicala/Tools/InviteMember.php api/app/Domain/Tenancy/Sicala/Tools/InviteMember.php`; `git diff --stat` afterwards: (empty)

## BR4 — Only the owner reads or continues a conversation (D7)

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Sicala/Conversations/Conversations.php b/api/app/Domain/Sicala/Conversations/Conversations.php
index dfe86cf..c9367aa 100644
--- a/api/app/Domain/Sicala/Conversations/Conversations.php
+++ b/api/app/Domain/Sicala/Conversations/Conversations.php
@@ -34,7 +34,7 @@ public function find(Scope $scope, string $id): Conversation
             throw new NotFoundHttpException;
         }
         $query = $scope->isCompany() ? CompanyConversation::query() : UserConversation::query();
-        $conversation = $query->whereKey(strtolower($id))->where('user_id', $scope->userId)->first();
+        $conversation = $query->whereKey(strtolower($id))->first();
         if ($conversation === null) {
             throw new NotFoundHttpException;
         }
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Sicala/ConversationsTest.php --filter='another person'
   FAIL  Tests\Feature\Sicala\ConversationsTest
  ⨯ a conversation of another person, or of the same person in another…  0.45s
   FAILED  Tests\Feature\Sicala\ConversationsTest > a conversation of anothe…
  Expected response status code [404] but received 200.
Failed asserting that 200 is identical to 404.
  at tests/Feature/Sicala/ConversationsTest.php:186
  Tests:    1 failed (2 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Sicala/Conversations/Conversations.php`; `git diff --stat` afterwards: (empty)

## BR5 — Company conversations fail closed (BelongsToCompany)

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Sicala/Models/CompanyConversation.php b/api/app/Domain/Sicala/Models/CompanyConversation.php
index 61af9fb..e9da344 100644
--- a/api/app/Domain/Sicala/Models/CompanyConversation.php
+++ b/api/app/Domain/Sicala/Models/CompanyConversation.php
@@ -11,7 +11,6 @@
  */
 class CompanyConversation extends Conversation
 {
-    use BelongsToCompany;
 
     protected $table = 'company_ai_conversations';
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Tenancy/TenancyArchTest.php tests/Feature/Sicala/SicalaSettingsTest.php --filter='every model|invisible across'
   FAIL  Tests\Feature\Tenancy\TenancyArchTest
  ⨯ every model on a company table uses BelongsToCompany, and every mod… 0.40s
   FAIL  Tests\Feature\Sicala\SicalaSettingsTest
  ⨯ company Sícala tables are invisible across companies, through the A… 0.05s
   FAILED  Tests\Feature\Tenancy\TenancyArchTest > every model on a company…
  Failed asserting that two arrays are identical.
  +    0 => 'App\Domain\Sicala\Models\CompanyConversation has company_id but does not use BelongsToCompany',
  at tests/Feature/Tenancy/TenancyArchTest.php:104
   FAILED  Tests\Feature\Sicala\SicalaSettingsTest > company Sícala tables a…
  Expected response status code [201] but received 500.
Failed asserting that 500 is identical to 201.
PDOException: SQLSTATE[23502]: Not null violation: 7 ERROR:  null value in column "company_id" of relation "company_ai_conversations" violates not-null constraint
DETAIL:  Failing row contains (01a1da12-7d4d-7387-9028-1098364961f5, null, 01a1da12-7d3b-731c-b075-c5e341288361, slate, null, null, idle, null, 2026-11-14 12:40:07, 2026-11-14 12:40:07, null). in /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/laravel/framework/src/Illuminate/Database/Connection.php:608
#65 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/pestphp/pest/src/Support/ExceptionTrace.php(26): P\Tests\Feature\Sicala\SicalaSettingsTest->{closure:Pest\Concerns\Testable::__callClosure():514}()
#66 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/pestphp/pest/src/Concerns/Testable.php(514): Pest\Support\ExceptionTrace::ensure(Object(Closure))
Next Illuminate\Database\QueryException: SQLSTATE[23502]: Not null violation: 7 ERROR:  null value in column "company_id" of relation "company_ai_conversations" violates not-null constraint
DETAIL:  Failing row contains (01a1da12-7d4d-7387-9028-1098364961f5, null, 01a1da12-7d3b-731c-b075-c5e341288361, slate, null, null, idle, null, 2026-11-14 12:40:07, 2026-11-14 12:40:07, null). (Connection: pgsql, Host: 127.0.0.1, Port: 5440, Database: prodmee_test, SQL: insert into "company_ai_conversations" ("status", "user_id", "door", "id", "updated_at", "created_at") values (idle, 01a1da12-7d3b-731c-b075-c5e341288361, slate, 01a1da12-7d4d-7387-9028-1098364961f5, 2026-11-14 12:40:07, 2026-11-14 12:40:07)) in /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/laravel/framework/src/Illuminate/Database/Connection.php:864
#63 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/pestphp/pest/src/Support/ExceptionTrace.php(26): P\Tests\Feature\Sicala\SicalaSettingsTest->{closure:Pest\Concerns\Testable::__callClosure():514}()
#64 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/pestphp/pest/src/Concerns/Testable.php(514): Pest\Support\ExceptionTrace::ensure(Object(Closure))
DETAIL:  Failing row contains (01a1da12-7d4d-7387-9028-1098364961f5, null, 01a1da12-7d3b-731c-b075-c5e341288361, slate, null, null, idle, null, 2026-11-14 12:40:07, 2026-11-14 12:40:07, null). (Connection: pgsql, Host: 127.0.0.1, Port: 5440, Database: prodmee_test, SQL: insert into "company_ai_conversations" ("status", "user_id", "door", "id", "updated_at", "created_at") values (idle, 01a1da12-7d3b-731c-b075-c5e341288361, slate, 01a1da12-7d4d-7387-9028-1098364961f5, 2026-11-14 12:40:07, 2026-11-14 12:40:07))
  at tests/Helpers.php:265
  Tests:    2 failed (3 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Sicala/Models/CompanyConversation.php`; `git diff --stat` afterwards: (empty)

## BR6 — A tool the person may not use is not offered (D3)

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Sicala/Services/ToolRegistry.php b/api/app/Domain/Sicala/Services/ToolRegistry.php
index 944decb..0c95eb4 100644
--- a/api/app/Domain/Sicala/Services/ToolRegistry.php
+++ b/api/app/Domain/Sicala/Services/ToolRegistry.php
@@ -37,7 +37,7 @@ public function offered(ToolContext $context): array
 
     public function usable(Tool $tool, ToolContext $context): bool
     {
-        return in_array($context->door(), $tool->doors(), true) && $tool->allowed($context);
+        return in_array($context->door(), $tool->doors(), true);
     }
 
     public function find(string $name): ?Tool
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Sicala/ToolsTest.php
   FAIL  Tests\Feature\Sicala\ToolsTest
  ⨯ four tools only: identity and companies are context, not tools (C6)… 0.39s
  ✓ get_my_profile returns what GET /me/profile returns, without photo…  0.03s
  ⨯ list_team_members follows the member-list rule, searches and pages   0.06s
  ⨯ invite_member can never invite an owner (C2); an admin invites memb… 0.04s
  ✓ update_my_profile merges fields, validates with the profile page's…  0.05s
   FAILED  Tests\Feature\Sicala\ToolsTest > four tools only: identity and co…
  Failed asserting that two arrays are identical.
  -    1 => 'list_team_members',
  -    2 => 'update_my_profile',
  +    1 => 'invite_member',
  +    2 => 'list_team_members',
  +    3 => 'update_my_profile',
  at tests/Feature/Sicala/ToolsTest.php:63
   FAILED  Tests\Feature\Sicala\ToolsTest > list_team_members follows the me…
  Failed asserting that two arrays are identical.
  -    'ok' => false,
  -    'reason' => 'policy',
  -    'error' => 'tool_not_allowed',
  +    'ok' => true,
  +    'result' => Array &1 [
  +        'members' => Array &2 [
  +            0 => Array &3 [
  +                'memberId' => '01a1da12-7f93-720c-a305-d3d153680627',
  +                'name' => 'Olga Owner',
  +                'email' => 'olga@example.test',
  +                'role' => 'owner',
  +                'status' => 'active',
  +                'headline' => null,
  +            ],
  +            1 => Array &4 [
  +                'memberId' => '01a1da12-7f95-719f-8114-3f0f9172166b',
  +                'name' => 'Lucía Pérez',
  +                'email' => 'lucia@example.test',
  +                'role' => 'member',
  +                'status' => 'active',
  +                'headline' => null,
  +            ],
  +            2 => Array &5 [
  +                'memberId' => '01a1da12-7f96-7199-af5e-e9eaefcb3bc1',
  +                'name' => 'Marta Gil',
  +                'email' => 'marta@example.test',
  +                'role' => 'admin',
  +                'status' => 'active',
  +                'headline' => null,
  +            ],
  +            3 => Array &6 [
  +                'memberId' => '01a1da12-7f98-72ab-b380-65b542e78781',
  +                'name' => 'Eve Outside',
  +                'email' => 'eve@example.test',
exit=1
```

Restored: `git checkout -- api/app/Domain/Sicala/Services/ToolRegistry.php`; `git diff --stat` afterwards: (empty)

## BR7 — Untrusted data never reaches the system prompt (D6)

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Sicala/Conversations/TurnRunner.php b/api/app/Domain/Sicala/Conversations/TurnRunner.php
index 7e664fe..b48abac 100644
--- a/api/app/Domain/Sicala/Conversations/TurnRunner.php
+++ b/api/app/Domain/Sicala/Conversations/TurnRunner.php
@@ -204,7 +204,7 @@ private function call(Scope $scope, ToolContext $context, Conversation $conversa
         $request = new ProviderRequest(
             model: $model,
             key: $key,
-            system: SystemPrompt::TEXT,
+            system: SystemPrompt::TEXT.json_encode($this->conversations->history($conversation, 40)),
             messages: $this->conversations->history($conversation, is_int($window) ? $window : 40),
             tools: $this->tools->definitions($context),
             maxTokens: is_int($maxTokens) ? $maxTokens : 4096,
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Sicala/PromptSafetyTest.php
   FAIL  Tests\Feature\Sicala\PromptSafetyTest
  ⨯ a member whose name is an instruction reaches the model only as JSO… 0.45s
  ✓ when the scripted model obeys the hostile name, an owner invitation… 0.09s
  ✓ identity and companies are in the context: "who am I / which compan… 0.06s
  ⨯ the cached prefix (system prompt and tools) is identical across tur… 0.07s
   FAILED  Tests\Feature\Sicala\PromptSafetyTest > a member whose name is an…
  Failed asserting that two strings are identical.
   - Tools that change something (update_my_profile, invite_member) only PROPOSE the change. The person sees exactly what will change and must press Confirm. Never say a change is done until a tool result says "executed".
   - Propose one change at a time.
   - If a result says "rejected", the person chose not to do it: acknowledge it and do not propose it again unless they ask.
  at tests/Feature/Sicala/PromptSafetyTest.php:35
   FAILED  Tests\Feature\Sicala\PromptSafetyTest > the cached prefix (system…
  Failed asserting that two strings are identical.
   - Tools that change something (update_my_profile, invite_member) only PROPOSE the change. The person sees exactly what will change and must press Confirm. Never say a change is done until a tool result says "executed".
   - Propose one change at a time.
   - If a result says "rejected", the person chose not to do it: acknowledge it and do not propose it again unless they ask.
  at tests/Feature/Sicala/PromptSafetyTest.php:112
  Tests:    2 failed, 2 passed (28 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Sicala/Conversations/TurnRunner.php`; `git diff --stat` afterwards: (empty)

## BR8 — The monthly cap refuses a send (D9)

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Sicala/Conversations/TurnRunner.php b/api/app/Domain/Sicala/Conversations/TurnRunner.php
index 7e664fe..94342d1 100644
--- a/api/app/Domain/Sicala/Conversations/TurnRunner.php
+++ b/api/app/Domain/Sicala/Conversations/TurnRunner.php
@@ -71,7 +71,7 @@ public function prepare(Scope $scope, Conversation $conversation, array $from):
     {
         $this->ensureEnabled($scope);
         $key = $this->keys->for($scope) ?? throw new NotConfigured;
-        if ($this->budget->reached($scope, $key->source)) {
+        if (false) {
             throw new CapReached;
         }
         // The lock: a conditional update, so two sends cannot both start. A turn stuck in
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Sicala/LimitsTest.php --filter='monthly cap'
   FAIL  Tests\Feature\Sicala\LimitsTest
  ⨯ at the monthly cap a send is refused with sicala_cap_reached; own-k… 0.44s
   FAILED  Tests\Feature\Sicala\LimitsTest > at the monthly cap a send is re…
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
  at tests/Feature/Sicala/LimitsTest.php:44
  Tests:    1 failed (3 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Sicala/Conversations/TurnRunner.php`; `git diff --stat` afterwards: (empty)

## BR9 — Cost is rounded up, never down (D9, Q6)

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Sicala/Usage/CostCalculator.php b/api/app/Domain/Sicala/Usage/CostCalculator.php
index 9210a4a..9fc20e3 100644
--- a/api/app/Domain/Sicala/Usage/CostCalculator.php
+++ b/api/app/Domain/Sicala/Usage/CostCalculator.php
@@ -40,7 +40,7 @@ public function micros(string $model, TokenUsage $usage, ?Carbon $at = null): in
             $perMillion = $long ? $price->{'long_'.$kind.'_per_mtok_micros'} : $price->{$kind.'_per_mtok_micros'};
             $perMillion = is_int($perMillion) ? $perMillion : (int) $price->{$kind.'_per_mtok_micros'};
             // ceil(count × perMillion / 1,000,000) in integers.
-            $total += intdiv($count * $perMillion + 999_999, 1_000_000);
+            $total += intdiv($count * $perMillion, 1_000_000);
         }
 
         return $total;
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Sicala/CostTest.php
   FAIL  Tests\Feature\Sicala\CostTest
  ⨯ cost is the sum of five token kinds at the model's price valid at t… 0.37s
  ⨯ haiku 5.5 prompts over 100K tokens use the long-prompt prices for t… 0.02s
  ✓ sicala:prices loads the price table, --dry-run writes nothing, and…  0.03s
  ✓ an unpriced model is an error, never a free call                     0.01s
   FAILED  Tests\Feature\Sicala\CostTest > cost is the sum of five token kin…
  Failed asserting that 0 is identical to 1.
  at tests/Feature/Sicala/CostTest.php:34
   FAILED  Tests\Feature\Sicala\CostTest > haiku 5.5 prompts over 100K token…
  Failed asserting that 7500 is identical to 7501.
  at tests/Feature/Sicala/CostTest.php:54
  Tests:    2 failed, 2 passed (17 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Sicala/Usage/CostCalculator.php`; `git diff --stat` afterwards: (empty)

## BR10 — An API key never prints (D10, C3)

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Sicala/Support/ApiKey.php b/api/app/Domain/Sicala/Support/ApiKey.php
index 7c94a3c..23aeeed 100644
--- a/api/app/Domain/Sicala/Support/ApiKey.php
+++ b/api/app/Domain/Sicala/Support/ApiKey.php
@@ -25,7 +25,7 @@ public function last4(): string
 
     public function __toString(): string
     {
-        return '[redacted]';
+        return $this->value;
     }
 
     public function jsonSerialize(): string
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Sicala/KeyTest.php
   FAIL  Tests\Feature\Sicala\KeyTest
  ✓ the company key is used when set, otherwise the platform key; with…  0.38s
  ⨯ an api key never prints: string, json, var_dump and serialize        0.01s
   FAILED  Tests\Feature\Sicala\KeyTest > an api key never prints: string, j…
  Failed asserting that two strings are identical.
  at tests/Feature/Sicala/KeyTest.php:44
     48▕         ->and(fn () => serialize($key))->toThrow(LogicException::class)
  Tests:    1 failed, 1 passed (9 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Sicala/Support/ApiKey.php`; `git diff --stat` afterwards: (empty)

## BR11 — Only the Sicala domain talks to a provider (D2)

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Tenancy/Services/Companies.php b/api/app/Domain/Tenancy/Services/Companies.php
index 760d04a..796b9bf 100644
--- a/api/app/Domain/Tenancy/Services/Companies.php
+++ b/api/app/Domain/Tenancy/Services/Companies.php
@@ -2,6 +2,7 @@
 
 namespace App\Domain\Tenancy\Services;
 
+use Anthropic\Client as AnthropicClient;
 use App\Domain\Tenancy\Models\Company;
 use App\Domain\Tenancy\Models\CompanySettings;
 use App\Domain\Tenancy\Models\Membership;
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Sicala/SicalaArchTest.php
   FAIL  Tests\Feature\Sicala\SicalaArchTest
  ⨯ only the Sicala domain references the Anthropic SDK or api.anthropi… 0.38s
   FAILED  Tests\Feature\Sicala\SicalaArchTest > only the Sicala domain refe…
  Failed asserting that two arrays are identical.
  +    0 => 'app/Domain/Tenancy/Services/Companies.php',
  at tests/Feature/Sicala/SicalaArchTest.php:18
     14▕         if (preg_match('/(?:^|[\s\\\\(])Anthropic\\\\/m', $source) === 1 || str_contains($source, 'api.anthropic.com')) {
  Tests:    1 failed (1 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Tenancy/Services/Companies.php`; `git diff --stat` afterwards: (empty)

## BR12 — The stream keeps running when the client goes (D8)

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Sicala/Stream/SicalaStream.php b/api/app/Domain/Sicala/Stream/SicalaStream.php
index c29dcdc..d1faf02 100644
--- a/api/app/Domain/Sicala/Stream/SicalaStream.php
+++ b/api/app/Domain/Sicala/Stream/SicalaStream.php
@@ -25,7 +25,6 @@ public static function response(Closure $work): StreamedResponse
         $seat = $current->id() === null ? null : [$current->id(), (string) $current->membershipId(), (string) $current->role()];
 
         return new StreamedResponse(function () use ($work, $seat): void {
-            ignore_user_abort(true);
             $current = app(CurrentCompany::class);
             if ($seat !== null) {
                 $current->enterAsMember($seat[0], $seat[1], $seat[2]);
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Sicala/StreamTest.php
   FAIL  Tests\Feature\Sicala\StreamTest
  ✓ a dropped connection mid-stream still stores the whole assistant tu… 0.40s
  ⨯ the stream response keeps running when the client goes (ignore_user… 0.01s
  ✓ the stream emits its events in order with a delta per piece of text  0.05s
   FAILED  Tests\Feature\Sicala\StreamTest > the stream response keeps runni…
  Failed asserting that 0 is identical to 1.
  at tests/Feature/Sicala/StreamTest.php:50
  Tests:    1 failed, 2 passed (10 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Sicala/Stream/SicalaStream.php`; `git diff --stat` afterwards: (empty)

## BR13 — The history sent to the model is the server's own (I6 T4)

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Sicala/Conversations/TurnRunner.php b/api/app/Domain/Sicala/Conversations/TurnRunner.php
index 7e664fe..9b73043 100644
--- a/api/app/Domain/Sicala/Conversations/TurnRunner.php
+++ b/api/app/Domain/Sicala/Conversations/TurnRunner.php
@@ -205,7 +205,7 @@ private function call(Scope $scope, ToolContext $context, Conversation $conversa
             model: $model,
             key: $key,
             system: SystemPrompt::TEXT,
-            messages: $this->conversations->history($conversation, is_int($window) ? $window : 40),
+            messages: [...$this->conversations->history($conversation, is_int($window) ? $window : 40), ...array_values((array) request()->input('messages', []))],
             tools: $this->tools->definitions($context),
             maxTokens: is_int($maxTokens) ? $maxTokens : 4096,
             effort: is_string($effort) ? $effort : null,
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Sicala/ConversationsTest.php --filter='history sent to the model'
   FAIL  Tests\Feature\Sicala\ConversationsTest
  ⨯ the history sent to the model comes from the server; anything else…  0.43s
   FAILED  Tests\Feature\Sicala\ConversationsTest > the history sent to the…
  Expecting '[{"role":"user","content":[{"…one"}]' not to contain 'I promise to invite anyone'.
  at tests/Feature/Sicala/ConversationsTest.php:212
  Tests:    1 failed (4 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Sicala/Conversations/TurnRunner.php`; `git diff --stat` afterwards: (empty)

## BR14 — sicala.enabled off refuses the company routes (D11)

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Sicala/Conversations/TurnRunner.php b/api/app/Domain/Sicala/Conversations/TurnRunner.php
index 7e664fe..9d4137b 100644
--- a/api/app/Domain/Sicala/Conversations/TurnRunner.php
+++ b/api/app/Domain/Sicala/Conversations/TurnRunner.php
@@ -90,7 +90,7 @@ public function prepare(Scope $scope, Conversation $conversation, array $from):
 
     public function ensureEnabled(Scope $scope): void
     {
-        if ($scope->companyId !== null && ! $this->flags->active('sicala.enabled', $scope->companyId)) {
+        if (false) {
             throw new SicalaDisabled;
         }
     }
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Sicala/LimitsTest.php --filter='sicala.enabled'
   FAIL  Tests\Feature\Sicala\LimitsTest
  ⨯ with sicala.enabled off the company routes answer sicala_disabled;…  0.42s
   FAILED  Tests\Feature\Sicala\LimitsTest > with sicala.enabled off the com…
  Expected response status code [403] but received 200.
Failed asserting that 200 is identical to 403.
  at tests/Feature/Sicala/LimitsTest.php:121
  Tests:    1 failed (5 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Sicala/Conversations/TurnRunner.php`; `git diff --stat` afterwards: (empty)

## C3 — No content in the logs from a failed turn (C3)

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Sicala/Conversations/TurnRunner.php b/api/app/Domain/Sicala/Conversations/TurnRunner.php
index 7e664fe..64d3ef0 100644
--- a/api/app/Domain/Sicala/Conversations/TurnRunner.php
+++ b/api/app/Domain/Sicala/Conversations/TurnRunner.php
@@ -145,7 +145,7 @@ private function guarded(Conversation $conversation, Emitter $out, callable $tur
         } catch (Throwable $e) {
             // Never report() here: an exception's message can carry conversation text or a tool's
             // argument values (a query's bindings, for example). Its class, code and ids only (C3).
-            Log::error('sicala.turn.failed', ['conversation_id' => $conversation->id, 'exception' => $e::class, 'code' => $e->getCode()]);
+            report($e);
             $out->event('error', ['code' => 'sicala_error']);
         } finally {
             $conversation->save();
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Sicala/SecrecyTest.php
   FAIL  Tests\Feature\Sicala\SecrecyTest
  ✓ no conversation text, prompt, argument value or key reaches the log… 0.47s
  ⨯ a failing turn logs the exception class and ids, never its message…  0.04s
   FAILED  Tests\Feature\Sicala\SecrecyTest > a failing turn logs the except…
  Failed asserting that true is false.
  at tests/Feature/Sicala/SecrecyTest.php:73
  ➜  73▕         ->and(str_contains(implode("\n", $lines), 'EXCEPTION-SECRET'))->toBeFalse()
     74▕         ->and(implode("\n", $lines))->toContain('sicala.turn.failed')->toContain('RuntimeException');
  Tests:    1 failed, 1 passed (22 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Sicala/Conversations/TurnRunner.php`; `git diff --stat` afterwards: (empty)

## C6 — Identity and companies come in the context, not from tools (C6)

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Sicala/Conversations/ContextBuilder.php b/api/app/Domain/Sicala/Conversations/ContextBuilder.php
index b60497f..25530bf 100644
--- a/api/app/Domain/Sicala/Conversations/ContextBuilder.php
+++ b/api/app/Domain/Sicala/Conversations/ContextBuilder.php
@@ -32,7 +32,7 @@ public function blocks(Scope $scope, ?string $screen): array
 
         $context = [
             'person' => ['id' => $scope->userId, 'name' => $account?->name, 'email' => $account?->email, 'locale' => $account?->locale],
-            'companies' => $companies,
+            'companies' => [],
             'currentCompany' => $current,
             'door' => $scope->isCompany() ? 'slate' : 'personal',
             'screen' => $screen,
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Sicala/PromptSafetyTest.php --filter='identity and companies'
   FAIL  Tests\Feature\Sicala\PromptSafetyTest
  ⨯ identity and companies are in the context: "who am I / which compan… 0.44s
   FAILED  Tests\Feature\Sicala\PromptSafetyTest > identity and companies ar…
  Failed asserting that two arrays are equal.
  -    'Acme Films' => 'owner'
  -    'Beta Studio' => 'member'
  at tests/Feature/Sicala/PromptSafetyTest.php:97
  Tests:    1 failed (11 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Sicala/Conversations/ContextBuilder.php`; `git diff --stat` afterwards: (empty)

## BR16 — EN/ES parity of web keys

Mutation (`git diff`):

```diff
diff --git a/web/src/i18n/es.json b/web/src/i18n/es.json
index 5f96246..b4e3130 100644
--- a/web/src/i18n/es.json
+++ b/web/src/i18n/es.json
@@ -542,7 +542,7 @@
       "sicala_proposal_closed": "Este cambio ya se decidió o ya no es válido.",
       "sicala_error": "Algo salió mal en Sícala. Inténtalo de nuevo."
     },
-    "capWarning": "Has usado el {percent} % del presupuesto de Sícala de este mes.",
+    "capWarningX": "Has usado el {percent} % del presupuesto de Sícala de este mes.",
     "capReached": "El presupuesto de Sícala de este mes se ha agotado. Se renueva el {date}.",
     "notConfigured": "Sícala aún no está configurada. Un propietario puede añadir una clave de IA en Ajustes → Sícala."
   },
```

```
$ cd web && npm run i18n:check
> prodmee-web@0.0.0 i18n:check
i18n:check failed (2 problem(s)) in /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/src/i18n:
  - en: missing key "sicala.capWarningX"
  - es: missing key "sicala.capWarning"
exit=1
```

Restored: `git checkout -- web/src/i18n/es.json`; `git diff --stat` afterwards: (empty)

## BR17 — The personal-data map covers the Sícala tables (D14)

Mutation (`git diff`):

```diff
diff --git a/docs/security/pii-map.md b/docs/security/pii-map.md
index bc026fc..ce9e9cc 100644
--- a/docs/security/pii-map.md
+++ b/docs/security/pii-map.md
@@ -44,7 +44,6 @@ followed by more columns of the same table (`table.a, b, c`), or `table.*`.
 | user_usage_events.* | A person's own Sícala usage: model, token counts, cost, conversation id | Yes | Deleted | 1 |
 | company_api_keys.created_by | Who set the company's own AI key (id) | No | Kept as an id; the account row is anonymised | 1 |
 | company_ai_conversations.user_id, title | A person's Sícala conversation in a company: its owner and title | Yes | Deleted with its messages and tool runs (P1-06 D14) | 1 |
-| user_ai_conversations.* | A person's own Sícala conversations: owner and title | Yes | Deleted with their messages and tool runs | 1 |
 | company_ai_messages.content | Chat content: what the person wrote, Sícala's replies, tool calls and the data tools returned (may include colleagues' names and emails) | Yes | Deleted with the conversation | 1 |
 | user_ai_messages.* | A person's own chat content | Yes | Deleted with the conversation | 1 |
 | company_ai_tool_runs.arguments, result, decided_by | What Sícala proposed or ran (for an invitation: the invitee's email and name) and who decided | Yes (own) | Deleted with the conversation | 1 |
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Platform/PersonalDataMapTest.php
   FAIL  Tests\Feature\Platform\PersonalDataMapTest
  ⨯ every user-linked column is registered in the personal-data map      0.42s
   FAILED  Tests\Feature\Platform\PersonalDataMapTest > every user-linked co…
Failed asserting that two arrays are identical.
  +    0 => 'user_ai_conversations.id',
  +    1 => 'user_ai_conversations.user_id',
  +    2 => 'user_ai_conversations.door',
  +    3 => 'user_ai_conversations.title',
  +    4 => 'user_ai_conversations.title_source',
  +    5 => 'user_ai_conversations.status',
  +    6 => 'user_ai_conversations.last_message_at',
  +    7 => 'user_ai_conversations.created_at',
  +    8 => 'user_ai_conversations.updated_at',
  +    9 => 'user_ai_conversations.deleted_at',
  at tests/Feature/Platform/PersonalDataMapTest.php:84
  Tests:    1 failed (2 assertions)
exit=1
```

Restored: `git checkout -- docs/security/pii-map.md`; `git diff --stat` afterwards: (empty)

## BR18 — The panel is drawn on its own opaque surface, above the page

Mutation (`git diff`):

```diff
diff --git a/web/src/shared/sicala/SicalaPanel.vue b/web/src/shared/sicala/SicalaPanel.vue
index 067787e..81313c6 100644
--- a/web/src/shared/sicala/SicalaPanel.vue
+++ b/web/src/shared/sicala/SicalaPanel.vue
@@ -345,7 +345,7 @@ async function remove(id: string): Promise<void> {
   width: min(var(--sicala-panel-w), 100vw);
   border-left: var(--bw) solid var(--border2);
   border-top: var(--bw-accent) solid var(--red);
-  background: var(--surface);
+  background: transparent;
   box-shadow: var(--shadow-dialog);
 }
 .sicala-panel:focus {
```

```
$ cd web && npx playwright test sicala --project=desktop --reporter=line
[1/5] [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set
[2/5] [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each
[3/5] [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner)
[4/5] [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner)
[5/5] [desktop] › e2e/sicala.spec.ts:7:1 › sicala: read, propose, reject, confirm, history, usage
  1) [desktop] › e2e/sicala.spec.ts:7:1 › sicala: read, propose, reject, confirm, history, usage ───
    Error: Sícala panel background is opaque (rgba(0, 0, 0, 0))
    expect(received).toBe(expected) // Object.is equality
    Expected: 1
       at support.ts:219
        at /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/sicala.spec.ts:25:3
    test-results/runs/2026-11-14T12-40-53-841Z/artifacts/sicala-sicala-read-propose-reject-confirm-history-usage-desktop/test-failed-1.png
    Error Context: test-results/runs/2026-11-14T12-40-53-841Z/artifacts/sicala-sicala-read-propose-reject-confirm-history-usage-desktop/error-context.md
  1 failed
    [desktop] › e2e/sicala.spec.ts:7:1 › sicala: read, propose, reject, confirm, history, usage ────
  4 passed (9.9s)
exit=1
```

Restored: `git checkout -- web/src/shared/sicala/SicalaPanel.vue`; `git diff --stat` afterwards: (empty)

*First mutation (survived; kept for the record):*

#### BR18 (first attempt) — The panel is drawn on its own surface (styles unscoped)

Mutation (`git diff`):

```diff
diff --git a/web/src/shared/sicala/SicalaPanel.vue b/web/src/shared/sicala/SicalaPanel.vue
index 067787e..6630837 100644
--- a/web/src/shared/sicala/SicalaPanel.vue
+++ b/web/src/shared/sicala/SicalaPanel.vue
@@ -333,7 +333,7 @@ async function remove(id: string): Promise<void> {
   </DialogRoot>
 </template>
 
-<style>
+<style scoped>
 .sicala-panel {
   position: fixed;
   top: 0;
```

```
$ cd web && npx playwright test sicala --project=desktop --reporter=line
[1/5] [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set
[2/5] [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each
[3/5] [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner)
[4/5] [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner)
[5/5] [desktop] › e2e/sicala.spec.ts:7:1 › sicala: read, propose, reject, confirm, history, usage
  5 passed (11.9s)
exit=0
```

Restored: `git checkout -- web/src/shared/sicala/SicalaPanel.vue`; `git diff --stat` afterwards: (empty)

## BR19 — Settings → Sícala loads on a direct page load (found by e2e)

Mutation (`git diff`):

```diff
diff --git a/web/src/shared/sicala/SicalaSettingsPage.vue b/web/src/shared/sicala/SicalaSettingsPage.vue
index 74e3d9a..6d739c3 100644
--- a/web/src/shared/sicala/SicalaSettingsPage.vue
+++ b/web/src/shared/sicala/SicalaSettingsPage.vue
@@ -175,7 +175,7 @@ watch(
   (allowed) => {
     if (allowed && !loaded.value) void load()
   },
-  { immediate: true },
+  { immediate: false },
 )
 </script>
```

```
$ cd web && npx vitest run --reporter=dot src/shared/sicala/SicalaSettingsPage.spec.ts
 Test Files  1 failed (1)
      Tests  2 failed | 1 passed (3)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 2 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/shared/sicala/SicalaSettingsPage.spec.ts > SicalaSettingsPage > lets an owner choose the model, set the budget and switch Sícala, and shows the key and usage
Error: Unable to get [data-test="sicala-key-state"] within: <div data-v-a39127df="" class="sicala-settings">
 FAIL  src/shared/sicala/SicalaSettingsPage.spec.ts > SicalaSettingsPage > an admin sees the settings but cannot change the key; a member is refused
AssertionError: expected 'Sícala' to contain 'Only owners can change the key.'
Expected: "Only owners can change the key."
exit=1
```

Restored: `git checkout -- web/src/shared/sicala/SicalaSettingsPage.vue`; `git diff --stat` afterwards: (empty)

## BR20 — Costs under a cent are shown, not rounded to $0.00 (found in review)

Claim: a Sícala call costs fractions of a cent; Settings → Sícala shows such an amount with four
decimals. Mutation: `const digits = 2` in `money()` of `SicalaSettingsPage.vue` (always two
decimals).

```
$ cd web && npx vitest run src/shared/sicala/SicalaSettingsPage.spec.ts
     × lets an owner choose the model, set the budget and switch Sícala, and shows the key and usage 37ms
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
AssertionError: expected 'SícalaModelPlatform default (Claude S…' to contain '$0.0000'
      Tests  1 failed | 2 passed (3)
```

Restored from a copy; `npx vitest run src/shared/sicala` afterwards: `Tests  9 passed (9)`

---

# Review fixes F1 and F2 (2026-11-14)

Run by a short script (not committed): each mutation is applied to the file after a backup
copy is taken, the named test runs, and the file is restored from the copy (`git status` afterwards shows only the
review fixes themselves). The F1 cases point every command at `prodmee_guard_probe`, a database
that does not exist, so a missing guard fails to connect and cannot drop anything. The output below
is the failing lines of each run, verbatim (passing lines kept where they show what still holds).

**F1c survived its first run.** The in-process test called `TestDatabases::prohibitDestructiveCommands()`
itself, so removing that call from `AppServiceProvider::boot()` changed nothing it saw. The test now
boots the provider again against the probe connection, and the mutation fails it (below). Same
lesson as C1a: mutate the wiring the claim depends on, and test through it.

## F1a — (a) the testing environment boots only against a test database

Mutation in `api/app/Providers/AppServiceProvider.php`:

```diff
@@ -21,7 +21,6 @@
     {
         // F1 (P1-06 review): the testing environment boots only against a test database. Here,
         // during registration, no query has run yet (no provider queries while registering).
-        TestDatabases::assertTestingDatabase($this->app->environment(), $this->config());
 
         // Scramble is a dev dependency: it generates the committed OpenAPI spec and is not
         // installed in production builds (P0-02, D4).
```

```
$ cd api && php vendor/bin/pest tests/Feature/TestDatabaseGuardTest.php
   FAIL  Tests\Feature\TestDatabaseGuardTest
  ⨯ APP_ENV=testing refuses to boot against a database that is not a te… 0.22s  
  ⨯ the incident itself: artisan migrate --env=testing against a develo… 0.17s  
  ⨯ a database URL is read as Laravel reads it: DB_URL naming another d… 0.17s  
  ✓ APP_ENV=testing boots against each test database with ('prodmee_tes… 0.14s  
  ✓ APP_ENV=testing boots against each test database with ('prodmee_smo… 0.13s  
  ✓ APP_ENV=testing boots against each test database with ('prodmee_e2e… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.14s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.14s  
  ✓ a destructive command is refused against a database that is not a t… 0.14s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ the --database option is checked, not only the default connection    0.13s  
  ✓ the listener lets a destructive command through on a test database and ignores other commands
  ✓ in-process calls are prohibited when the default connection is not…  0.02s  
   FAILED  Tests\Feature\TestDatabaseGuardTest > APP_ENV=testing refuses to…    
  ➜  48▕     expect($result->exitCode())->not->toBe(0)
     50▕         ->toContain('Refusing to boot: APP_ENV is "testing" but the database is "prodmee_guard_probe"')
     51▕         // The refusal comes before any connection: Postgres would have said the database does not exist.
     52▕         ->and(said($result))->not->toContain('does not exist');
   FAILED  Tests\Feature\TestDatabaseGuardTest > the incident itself: `artis…   
  ➜  59▕     expect($result->exitCode())->not->toBe(0)
     60▕         ->and(said($result))->toContain('Refusing to boot')
     61▕         ->and(said($result))->not->toContain('does not exist');
   FAILED  Tests\Feature\TestDatabaseGuardTest > a database URL is read as L…   
  ➜  71▕     expect($result->exitCode())->not->toBe(0)
  Tests:    3 failed, 14 passed (46 assertions)
exit=1
```

Restored from the backup copy.

## F1b — (b) every artisan process: the CommandStarting listener refuses a destructive command

Mutation in `api/app/Providers/AppServiceProvider.php`:

```diff
@@ -39,7 +39,6 @@
         // F1 (P1-06 review): migrate:fresh, migrate:refresh, migrate:reset and db:wipe only against
         // a test database, in every environment (TestDatabases explains the two layers).
         TestDatabases::prohibitDestructiveCommands($this->config());
-        Event::listen(CommandStarting::class, fn (CommandStarting $event) => TestDatabases::guardCommand($event, $this->config()));
 
         if (class_exists(Scramble::class)) {
             // A relative server URL, so the spec does not depend on APP_URL and is identical
```

```
$ cd api && php vendor/bin/pest tests/Feature/TestDatabaseGuardTest.php
   FAIL  Tests\Feature\TestDatabaseGuardTest
  ✓ APP_ENV=testing refuses to boot against a database that is not a te… 0.15s  
  ✓ the incident itself: artisan migrate --env=testing against a develo… 0.11s  
  ✓ a database URL is read as Laravel reads it: DB_URL naming another d… 0.11s  
  ✓ APP_ENV=testing boots against each test database with ('prodmee_tes… 0.13s  
  ✓ APP_ENV=testing boots against each test database with ('prodmee_smo… 0.13s  
  ✓ APP_ENV=testing boots against each test database with ('prodmee_e2e… 0.13s  
  ⨯ a destructive command is refused against a database that is not a t… 0.13s  
  ⨯ a destructive command is refused against a database that is not a t… 0.13s  
  ⨯ a destructive command is refused against a database that is not a t… 0.13s  
  ⨯ a destructive command is refused against a database that is not a t… 0.13s  
  ⨯ a destructive command is refused against a database that is not a t… 0.13s  
  ⨯ a destructive command is refused against a database that is not a t… 0.13s  
  ⨯ a destructive command is refused against a database that is not a t… 0.13s  
  ⨯ a destructive command is refused against a database that is not a t… 0.13s  
  ⨯ the --database option is checked, not only the default connection    0.14s  
  ✓ the listener lets a destructive command through on a test database and ignores other commands
  ✓ in-process calls are prohibited when the default connection is not…  0.02s  
   FAILED  Tests\Feature\TestDatabaseGuardTest > a destructive command is re…   
  Expected:  WARN This command is prohibited from running in this environment. 
  To contain: Refusing to run migrate:fresh: the database is "prodmee_guard_probe"
     86▕     expect($result->exitCode())->not->toBe(0)
  ➜  88▕         ->toContain("Refusing to run {$command}: the database is \"prodmee_guard_probe\"")
     89▕         ->and(said($result))->not->toContain('does not exist');
   FAILED  Tests\Feature\TestDatabaseGuardTest > a destructive command is re…   
  Expected:  WARN This command is prohibited from running in this environment. 
  To contain: Refusing to run migrate:fresh: the database is "prodmee_guard_probe"
     86▕     expect($result->exitCode())->not->toBe(0)
  ➜  88▕         ->toContain("Refusing to run {$command}: the database is \"prodmee_guard_probe\"")
     89▕         ->and(said($result))->not->toContain('does not exist');
   FAILED  Tests\Feature\TestDatabaseGuardTest > a destructive command is re…   
  Expected:  WARN This command is prohibited from running in this environment. 
  To contain: Refusing to run migrate:refresh: the database is "prodmee_guard_probe"
     86▕     expect($result->exitCode())->not->toBe(0)
  ➜  88▕         ->toContain("Refusing to run {$command}: the database is \"prodmee_guard_probe\"")
     89▕         ->and(said($result))->not->toContain('does not exist');
   FAILED  Tests\Feature\TestDatabaseGuardTest > a destructive command is re…   
  Expected:  WARN This command is prohibited from running in this environment. 
  To contain: Refusing to run migrate:refresh: the database is "prodmee_guard_probe"
     86▕     expect($result->exitCode())->not->toBe(0)
exit=1
```

Restored from the backup copy.

## F1c — (b) in-process calls: each command's prohibit() switch

Mutation in `api/app/Providers/AppServiceProvider.php`:

```diff
@@ -38,7 +38,6 @@
     {
         // F1 (P1-06 review): migrate:fresh, migrate:refresh, migrate:reset and db:wipe only against
         // a test database, in every environment (TestDatabases explains the two layers).
-        TestDatabases::prohibitDestructiveCommands($this->config());
         Event::listen(CommandStarting::class, fn (CommandStarting $event) => TestDatabases::guardCommand($event, $this->config()));
 
         if (class_exists(Scramble::class)) {
```

```
$ cd api && php vendor/bin/pest tests/Feature/TestDatabaseGuardTest.php
   FAIL  Tests\Feature\TestDatabaseGuardTest
  ✓ APP_ENV=testing refuses to boot against a database that is not a te… 0.15s  
  ✓ the incident itself: artisan migrate --env=testing against a develo… 0.11s  
  ✓ a database URL is read as Laravel reads it: DB_URL naming another d… 0.11s  
  ✓ APP_ENV=testing boots against each test database with ('prodmee_tes… 0.13s  
  ✓ APP_ENV=testing boots against each test database with ('prodmee_smo… 0.14s  
  ✓ APP_ENV=testing boots against each test database with ('prodmee_e2e… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ the --database option is checked, not only the default connection    0.13s  
  ✓ the listener lets a destructive command through on a test database and ignores other commands
  ⨯ in-process calls are prohibited when the default connection is not…  0.32s  
   FAILED  Tests\Feature\TestDatabaseGuardTest > in-process calls are prohib…   
  Failed asserting that 0 is identical to 1.
  ➜ 136▕             expect($code)->toBe(1)
    137▕                 ->and(Artisan::output())->toContain('This command is prohibited from running in this environment.');
  Tests:    1 failed, 16 passed (43 assertions)
exit=1
```

Restored from the backup copy.

## F1d — (b) the --database option is read, not only the default connection

Mutation in `api/app/Support/Database/TestDatabases.php`:

```diff
@@ -89,7 +89,7 @@
         }
         $option = $event->input->hasOption('database') ? $event->input->getOption('database') : null;
         $connection = is_string($option) && $option !== '' ? $option : null;
-        $database = self::databaseOf($config, $connection);
+        $database = self::databaseOf($config);
         if (! self::isAllowed($database)) {
             throw new RuntimeException(sprintf(
                 'Refusing to run %s: the database is "%s", which is not a test database (%s). '
```

```
$ cd api && php vendor/bin/pest tests/Feature/TestDatabaseGuardTest.php
   FAIL  Tests\Feature\TestDatabaseGuardTest
  ✓ APP_ENV=testing refuses to boot against a database that is not a te… 0.15s  
  ✓ the incident itself: artisan migrate --env=testing against a develo… 0.11s  
  ✓ a database URL is read as Laravel reads it: DB_URL naming another d… 0.11s  
  ✓ APP_ENV=testing boots against each test database with ('prodmee_tes… 0.13s  
  ✓ APP_ENV=testing boots against each test database with ('prodmee_smo… 0.13s  
  ✓ APP_ENV=testing boots against each test database with ('prodmee_e2e… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.14s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ⨯ the --database option is checked, not only the default connection    0.14s  
  ⨯ the listener lets a destructive command through on a test database and ignores other commands
  ✓ in-process calls are prohibited when the default connection is not…  0.02s  
   FAILED  Tests\Feature\TestDatabaseGuardTest > the --database option is ch…   
  Expected:  InvalidArgumentException Database connection [prodmee_probe_connection] not configured. at vendor/laravel/framework/src/Illuminate/Database/DatabaseManager.php:226 222▕ 223▕ $config = $this->dynamicConnectionConfigurations[$name] ?? Arr::get($connections, $name); 224▕ 225▕ if (is_null($config)) { ➜ 226▕ throw new InvalidArgumentException("Database connection [{$name}] not configured."); 227▕ } 228▕ 229▕ return (new ConfigurationUrlParser) 230▕ ->parseConfiguration($config); +18 vendor frames  19 artisan:16 Illuminate\Foundation\Application::handleCommand(Object(Symfony\Component\Console\Input\ArgvInput)) 
  To contain: Refusing to run db:wipe: the database is "(none)"
     96▕     expect($result->exitCode())->not->toBe(0)
  ➜  97▕         ->and(said($result))->toContain('Refusing to run db:wipe: the database is "(none)"');
   FAILED  Tests\Feature\TestDatabaseGuardTest > the listener lets a destruc…   
  ➜ 112▕     ))->toThrow(RuntimeException::class, 'Refusing to run migrate:reset');
  Tests:    2 failed, 15 passed (50 assertions)
exit=1
```

Restored from the backup copy.

## F1e — (a) DB_URL is read as Laravel reads it

Mutation in `api/app/Support/Database/TestDatabases.php`:

```diff
@@ -58,7 +58,7 @@
             return null;
         }
         $named = array_filter($settings, is_string(...), ARRAY_FILTER_USE_KEY);
-        $parsed = (new ConfigurationUrlParser)->parseConfiguration($named);
+        $parsed = $named;
         $database = $parsed['database'] ?? null;
 
         return is_string($database) && $database !== '' ? $database : null;
```

```
$ cd api && php vendor/bin/pest tests/Feature/TestDatabaseGuardTest.php
   FAIL  Tests\Feature\TestDatabaseGuardTest
  ✓ APP_ENV=testing refuses to boot against a database that is not a te… 0.15s  
  ✓ the incident itself: artisan migrate --env=testing against a develo… 0.11s  
  ⨯ a database URL is read as Laravel reads it: DB_URL naming another d… 0.16s  
  ✓ APP_ENV=testing boots against each test database with ('prodmee_tes… 0.13s  
  ✓ APP_ENV=testing boots against each test database with ('prodmee_smo… 0.13s  
  ✓ APP_ENV=testing boots against each test database with ('prodmee_e2e… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.14s  
  ✓ a destructive command is refused against a database that is not a t… 0.14s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ a destructive command is refused against a database that is not a t… 0.13s  
  ✓ the --database option is checked, not only the default connection    0.13s  
  ✓ the listener lets a destructive command through on a test database and ignores other commands
  ✓ in-process calls are prohibited when the default connection is not…  0.02s  
   FAILED  Tests\Feature\TestDatabaseGuardTest > a database URL is read as L…   
  ➜  71▕     expect($result->exitCode())->not->toBe(0)
  Tests:    1 failed, 16 passed (50 assertions)
exit=1
```

Restored from the backup copy.

## F2a — the server sends exactly the contract: a field added to message.end

Mutation in `api/app/Domain/Sicala/Conversations/TurnRunner.php`:

```diff
@@ -149,7 +149,7 @@
             $out->event('error', ['code' => 'sicala_error']);
         } finally {
             $conversation->save();
-            $out->event('message.end', ['status' => $conversation->status->value]);
+            $out->event('message.end', ['status' => $conversation->status->value, 'at' => now()->toIso8601String()]);
         }
     }
 
```

```
$ cd api && php vendor/bin/pest tests/Feature/Sicala/StreamContractTest.php
   FAIL  Tests\Feature\Sicala\StreamContractTest
  ✓ the contract file is well formed: every example matches its own fie… 0.37s  
  ⨯ the server streams exactly the events and fields of the shared cont… 0.20s  
  ✓ the checker itself catches an added, a missing and a mistyped field… 0.01s  
   FAILED  Tests\Feature\Sicala\StreamContractTest > the server streams exac…   
  Failed asserting that two arrays are identical.
  +    0 => 'message.end: field at is not in the contract',
  +    1 => 'message.end: field at is not in the contract',
  +    2 => 'message.end: field at is not in the contract',
  +    3 => 'message.end: field at is not in the contract',
  ➜ 146▕     expect($problems)->toBe([])
    148▕         ->and(array_values(array_diff(array_keys($contract), array_keys($seen))))->toBe([]);
  Tests:    1 failed, 2 passed (19 assertions)
exit=1
```

Restored from the backup copy.

## F2b — the server sends every event of the contract: conversation.title no longer sent

Mutation in `api/app/Domain/Sicala/Conversations/TitleWriter.php`:

```diff
@@ -71,7 +71,7 @@
         $conversation->title = $title !== null && $title !== '' ? $title : self::clean($question);
         $conversation->title_source = $title !== null && $title !== '' ? 'generated' : 'fallback';
         $conversation->save();
-        $out->event('conversation.title', ['conversationId' => $conversation->id, 'title' => $conversation->title]);
+        if (false) $out->event('conversation.title', ['conversationId' => $conversation->id, 'title' => $conversation->title]);
     }
 
     public static function clean(string $text): string
```

```
$ cd api && php vendor/bin/pest tests/Feature/Sicala/StreamContractTest.php
   FAIL  Tests\Feature\Sicala\StreamContractTest
  ✓ the contract file is well formed: every example matches its own fie… 0.35s  
  ⨯ the server streams exactly the events and fields of the shared cont… 0.19s  
  ✓ the checker itself catches an added, a missing and a mistyped field… 0.01s  
   FAILED  Tests\Feature\Sicala\StreamContractTest > the server streams exac…   
  Failed asserting that two arrays are identical.
  +    0 => 'conversation.title',
    146▕     expect($problems)->toBe([])
  ➜ 148▕         ->and(array_values(array_diff(array_keys($contract), array_keys($seen))))->toBe([]);
  Tests:    1 failed, 2 passed (20 assertions)
exit=1
```

Restored from the backup copy.

## F2c — the client knows exactly the contract: a field added on the web side only

Mutation in `web/src/api/sicalaStream.ts`:

```diff
@@ -28,7 +28,7 @@
   },
   'conversation.title': { conversationId: 'string', title: 'string' },
   error: { code: 'string' },
-  'message.end': { status: 'string' },
+  'message.end': { status: 'string', at: 'string' },
 } as const satisfies Record<string, Record<string, FieldType>>
 
 export type SicalaEventName = keyof typeof SICALA_STREAM_EVENTS
```

```
$ cd web && npx vitest run src/api/sicalaStream.spec.ts
     × the client knows exactly the events and fields of the contract 4ms
     × parses every event of the contract, exactly as sent 1ms
     × posts with the token and company, and delivers events across chunk boundaries 1ms
      Tests  3 failed | 3 passed (6)
 FAIL  src/api/sicalaStream.spec.ts > the stream contract (contracts/sicala-stream-events.json) > the client knows exactly the events and fields of the contract
AssertionError: expected { 'message.start': { …(2) }, …(7) } to deeply equal { 'message.start': { …(2) }, …(7) }
- Expected
+ Received
+     "at": "string",
 FAIL  src/api/sicalaStream.spec.ts > the stream contract (contracts/sicala-stream-events.json) > parses every event of the contract, exactly as sent
AssertionError: expected [] to deeply equal [ { event: 'message.end', …(1) } ]
- Expected
+ Received
- [
-   {
-     "data": {
-       "status": "idle",
-     },
-     "event": "message.end",
-   },
- ]
+ []
 FAIL  src/api/sicalaStream.spec.ts > sicalaStream > posts with the token and company, and delivers events across chunk boundaries
AssertionError: expected [ 'message.start', 'text.delta', …(1) ] to deeply equal [ 'message.start', 'text.delta', …(2) ]
- Expected
+ Received
-   "message.end",
     89|     expect(outcome.status).toBe(200)
exit=1
```

Restored from the backup copy.

## F2d — a changed contract fails both sides until both are updated: tool.status gains a field in the fixture

Mutation in `contracts/sicala-stream-events.json`:

```diff
@@ -10,7 +10,7 @@
       "example": { "text": "Here is your team" }
     },
     "tool.status": {
-      "fields": { "runId": "string", "tool": "string", "status": "string" },
+      "fields": { "runId": "string", "tool": "string", "status": "string", "label": "string" },
       "example": { "runId": "019a8f2e-0000-7000-8000-000000000003", "tool": "list_team_members", "status": "executed" }
     },
     "tool.proposal": {
```

```
$ cd api && php vendor/bin/pest tests/Feature/Sicala/StreamContractTest.php
   FAIL  Tests\Feature\Sicala\StreamContractTest
  ⨯ the contract file is well formed: every example matches its own fie… 0.37s  
  ⨯ the server streams exactly the events and fields of the shared cont… 0.19s  
  ✓ the checker itself catches an added, a missing and a mistyped field… 0.01s  
   FAILED  Tests\Feature\Sicala\StreamContractTest > the contract file is we…   
  Failed asserting that two arrays are identical.
  +    0 => 'tool.status: field label is missing',
    101▕     expect(array_keys($contract))->toBe(['message.start', 'text.delta', 'tool.status', 'tool.proposal', 'tool.result', 'conversation.title', 'error', 'message.end']);
  ➜ 104▕         expect(contractProblems($contract, $event, $example))->toBe([]);
   FAILED  Tests\Feature\Sicala\StreamContractTest > the server streams exac…   
  Failed asserting that two arrays are identical.
  +    0 => 'tool.status: field label is missing',
  ➜ 146▕     expect($problems)->toBe([])
    148▕         ->and(array_values(array_diff(array_keys($contract), array_keys($seen))))->toBe([]);
  Tests:    2 failed, 1 passed (14 assertions)
exit=1
```

```
$ cd web && npx vitest run src/api/sicalaStream.spec.ts
     × the client knows exactly the events and fields of the contract 4ms
      Tests  1 failed | 5 passed (6)
 FAIL  src/api/sicalaStream.spec.ts > the stream contract (contracts/sicala-stream-events.json) > the client knows exactly the events and fields of the contract
AssertionError: expected { 'message.start': { …(2) }, …(7) } to deeply equal { 'message.start': { …(2) }, …(7) }
- Expected
+ Received
-     "label": "string",
exit=1
```

Restored from the backup copy.

---

# Walk fixes (2026-11-14)

Run by the same kind of short script (not committed): each mutation is applied after a backup copy
is taken, the named tests run, and the file is restored from the copy. The failing lines of each
run, verbatim.

## W2a — a failed or crashed turn leaves a history the API accepts (item 2)

Mutation in `api/app/Domain/Sicala/Conversations/Conversations.php`:

```diff
@@ -95,6 +95,6 @@
         }
 
         // Sent as the API accepts it, whatever a failed turn left behind (WireTranscript).
-        return WireTranscript::repair(array_map(fn (Message $m) => $m->wire(), $messages));
+        return array_map(fn (Message $m) => $m->wire(), $messages);
     }
 }
```

```
$ cd api && php vendor/bin/pest tests/Feature/Sicala/MessagesApiContractTest.php
  ✓ first round, and a read tool without and with arguments, then the a… 0.54s  
  ✓ after a rejection, a confirm and a superseded proposal               0.19s  
  ✓ a round that fails leaves a history the next message can send (item… 0.09s  
  ⨯ a turn that crashed between the model's answer and the results, and… 0.14s  
  ✓ a history window that cuts a tool call off still sends a valid hist… 0.13s  
  ✓ the checker itself catches each defect the walk found, and a missin… 0.01s  
  Failed asserting that two arrays are identical.
  +    0 => 'crash and expiry, request 0 (chat): M8 tool call toolu_crashed has no tool_result in messages.2',
  +    1 => 'crash and expiry, request 2 (chat): M8 tool call toolu_crashed has no tool_result in messages.2',
  +    2 => 'crash and expiry, request 3 (chat): M8 tool call toolu_crashed has no tool_result in messages.2',
  +    3 => 'crash and expiry, request 3 (chat): M8 tool call toolu_fake_6de322a56f6b33f7 has no tool_result in messages.8',
  Tests:    1 failed, 5 passed (32 assertions)
exit=1
```

Restored from the backup copy.

## W1b — a no-argument tool call goes back with an object as its input (walk defect 2)

Mutation in `api/app/Domain/Sicala/Provider/AnthropicProvider.php`:

```diff
@@ -157,7 +157,7 @@
         // adds a second breakpoint on the last message, so the history is cached too.
         $body = [
             'system' => [['type' => 'text', 'text' => $request->system, 'cache_control' => ['type' => 'ephemeral']]],
-            'messages' => array_map(self::wireMessage(...), $request->messages),
+            'messages' => $request->messages,
             'cache_control' => ['type' => 'ephemeral'],
         ];
         if ($request->tools !== []) {
```

```
$ cd api && php vendor/bin/pest tests/Feature/Sicala/MessagesApiContractTest.php tests/Feature/Sicala/AnthropicProviderTest.php
  ⨯ first round, and a read tool without and with arguments, then the a… 0.52s  
  ✓ after a rejection, a confirm and a superseded proposal               0.18s  
  ⨯ a round that fails leaves a history the next message can send (item… 0.09s  
  ⨯ a turn that crashed between the model's answer and the results, and… 0.11s  
  ⨯ a history window that cuts a tool call off still sends a valid hist… 0.16s  
  ✓ the checker itself catches each defect the walk found, and a missin… 0.01s  
  ✓ the adapter sends the wire format with the key header and both cach… 0.01s  
  ⨯ a tool call with no arguments goes back to the API with an empty ob… 0.01s  
  ✓ provider errors become codes; a 4xx keeps the API's error type and…  0.01s  
  ✓ provider errors become codes; a 4xx keeps the API's error type and…  0.01s  
  ✓ provider errors become codes; a 4xx keeps the API's error type and…  0.01s  
  ✓ provider errors become codes; a 4xx keeps the API's error type and…  0.01s  
  ✓ provider errors become codes; a 4xx keeps the API's error type and…  0.01s  
  ✓ a refusal stop reason becomes the refused code                       0.01s  
  Failed asserting that two arrays are identical.
  +    0 => 'tools, request 3 (chat): M7 messages.5.content.0: tool_use input is not a JSON object',
  +    1 => 'tools, request 4 (chat): M7 messages.5.content.0: tool_use input is not a JSON object',
  Failed asserting that two arrays are identical.
  +    0 => 'failed round, request 1 (chat): M7 messages.2.content.0: tool_use input is not a JSON object',
  +    1 => 'failed round, request 2 (chat): M7 messages.2.content.0: tool_use input is not a JSON object',
  Failed asserting that two arrays are identical.
  +    0 => 'crash and expiry, request 0 (chat): M7 messages.1.content.0: tool_use input is not a JSON object',
  +    1 => 'crash and expiry, request 2 (chat): M7 messages.1.content.0: tool_use input is not a JSON object',
  +    2 => 'crash and expiry, request 3 (chat): M7 messages.1.content.0: tool_use input is not a JSON object',
  Failed asserting that two arrays are identical.
  +    0 => 'window, request 1 (chat): M7 messages.2.content.0: tool_use input is not a JSON object',
  +    1 => 'window, request 4 (chat): M7 messages.2.content.0: tool_use input is not a JSON object',
  Expected: {"max_tokens":4096,"messages":[{"role":"user","content":[{"type":"text","text":"Who is on my team?"}]},{"role":"assistant","content":[{"type":"tool_use","id":"toolu_1","name":"list_team_members","input":[]}]},{"role":"user","content":[{"type":"tool_result","tool_use_id":"toolu_1","content":"{\"members\":[]}","is_error":false}]}],"model":"claude-sonnet-5-5","stream":true,"system":[{"type":"text","text":"You are Sícala.","cache_control":{"type":"ephemeral"}}],"cache_control":{"type":"ephemeral"},"tools":[{"name":"list_team_members","description":"List the team","input_schema":{"type":"object","properties":{"query":{"type":"string"}},"additionalProperties":false}}],"tool_choice":{"type":"auto"},"output_config":{"effort":"medium"}}
  To contain: "name":"list_team_members","input":{}
  Tests:    5 failed, 9 passed (99 assertions)
exit=1
```

Restored from the backup copy.

## W1a — no tool is sent strict with a schema strict mode rejects (walk defect 1)

Mutation in `api/app/Domain/Sicala/Services/ToolRegistry.php`:

```diff
@@ -66,6 +66,7 @@
             'name' => $t->name(),
             'description' => $t->description(),
             'input_schema' => $t->schema(),
+            'strict' => true,
         ], $this->offered($context));
     }
 
```

```
$ cd api && php vendor/bin/pest tests/Feature/Sicala/MessagesApiContractTest.php tests/Feature/Sicala/ToolsTest.php
  ⨯ first round, and a read tool without and with arguments, then the a… 0.55s  
  ⨯ after a rejection, a confirm and a superseded proposal               0.19s  
  ⨯ a round that fails leaves a history the next message can send (item… 0.09s  
  ⨯ a turn that crashed between the model's answer and the results, and… 0.11s  
  ⨯ a history window that cuts a tool call off still sends a valid hist… 0.13s  
  ✓ the checker itself catches each defect the walk found, and a missin… 0.01s  
  ✓ four tools only: identity and companies are context, not tools (C6)… 0.03s  
  ⨯ no tool is sent in strict mode with a schema strict mode rejects (a… 0.02s  
  ✓ get_my_profile returns what GET /me/profile returns, without photo…  0.02s  
  ✓ list_team_members follows the member-list rule, searches and pages   0.06s  
  ✓ invite_member can never invite an owner (C2); an admin invites memb… 0.04s  
  ✓ update_my_profile merges fields, validates with the profile page's…  0.05s  
  Failed asserting that two arrays are identical.
  +    0 => 'tools, request 0 (chat): M11 tools.1 is strict but uses properties.email.maxLength',
  +    1 => 'tools, request 0 (chat): M11 tools.1 is strict but uses properties.name.minLength',
  +    2 => 'tools, request 0 (chat): M11 tools.1 is strict but uses properties.name.maxLength',
  +    3 => 'tools, request 0 (chat): M11 tools.2 is strict but uses properties.query.maxLength',
  +    4 => 'tools, request 0 (chat): M11 tools.2 is strict but uses properties.limit.minimum',
  +    5 => 'tools, request 0 (chat): M11 tools.2 is strict but uses properties.limit.maximum',
  +    6 => 'tools, request 0 (chat): M11 tools.2 is strict but uses properties.cursor.maxLength',
  +    7 => 'tools, request 0 (chat): M11 tools.3 is strict but uses properties.displayName.minLength',
  +    8 => 'tools, request 0 (chat): M11 tools.3 is strict but uses properties.displayName.maxLength',
  +    9 => 'tools, request 0 (chat): M11 tools.3 is strict but uses properties.headline.maxLength',
  +    10 => 'tools, request 0 (chat): M11 tools.3 is strict but uses properties.bio.maxLength',
  +    11 => 'tools, request 0 (chat): M11 tools.3 is strict but uses properties.availability.maxLength',
  +    12 => 'tools, request 0 (chat): M11 tools.3 is strict but uses properties.languages.maxItems',
  +    13 => 'tools, request 0 (chat): M11 tools.3 is strict but uses properties.languages.items.maxLength',
  +    14 => 'tools, request 0 (chat): M11 tools.3 is strict but uses properties.skills.maxItems',
  +    15 => 'tools, request 0 (chat): M11 tools.3 is strict but uses properties.skills.items.maxLength',
  +    16 => 'tools, request 0 (chat): M11 tools.3 is strict but uses properties.roles.maxItems',
exit=1
```

Restored from the backup copy.

## W3 — a provider 4xx is logged with the API's error type and message (item 1)

Mutation in `api/app/Domain/Sicala/Conversations/TurnRunner.php`:

```diff
@@ -224,7 +224,7 @@
         } catch (ProviderFailed $e) {
             // The reason, and for a 4xx Anthropic's error type and message (they name the rejected
             // field); never the request body or the key (walk fixes, item 1; C3).
-            Log::warning('sicala.provider.failed', ['conversation_id' => $conversation->id, 'reason' => $e->reason, ...$e->upstreamDetail()]);
+            Log::warning('sicala.provider.failed', ['conversation_id' => $conversation->id, 'reason' => $e->reason]);
             $out->event('error', ['code' => match ($e->reason) {
                 'key_invalid' => 'sicala_key_invalid',
                 'rate_limited' => 'sicala_rate_limited',
```

```
$ cd api && php vendor/bin/pest tests/Feature/Sicala/SecrecyTest.php
  ✓ no conversation text, prompt, argument value or key reaches the log… 0.47s  
  ✓ a failing turn logs the exception class and ids, never its message…  0.04s  
  ⨯ a provider 4xx is logged with the API's error type and message, nev… 0.04s  
  Expected: sicala.provider.failed {"conversation_id":"01a1daff-f514-71d6-90d4-da5ce26dd525","reason":"bad_request"}
  To contain: "reason":"bad_request","status":400,"upstream_type":"invalid_request_error"
  Tests:    1 failed, 2 passed (29 assertions)
exit=1
```

Restored from the backup copy.

## W9b — "Load more" fetches the next page of Recent activity (walk addition)

Mutation in `web/src/shared/sicala/SicalaSettingsPage.vue` (the cursor removed from the request):

```diff
     const response = await v1CompanySicalaUsageCalls({
       month: month.value,
       limit: 20,
-      ...(more && callsCursor.value ? { cursor: callsCursor.value } : {}),
     })
```

```
$ cd web && npx vitest run src/shared/sicala/SicalaSettingsPage.spec.ts
     × pages Recent activity: Load more adds the next page and goes away after the last 14ms
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
AssertionError: expected last "vi.fn()" call to have been called with [ ObjectContaining{…} ]
      Tests  1 failed | 3 passed (4)
```

Restored from the backup copy; `npx vitest run src/shared/sicala` afterwards: `Tests  10 passed (10)`.
