# P1-05 break-reverts

Status: Complete (BR1–BR21, C1, C2a, C2b, C5a, C5b, W6a, W6b; local) · 2026-11-13 · Author: Claude Code ·
Branch `chunk/p1-05-notifications-activity`

Method (STANDARDS §4.1):
- **The runner.** A Python runner (scratchpad, not committed) replaces one exact string, asserting
  it occurs once, and shows the mutation with `git diff`.
- **The check.** It runs the named check and records its exit code.
- **The restore.** It restores the file with `git checkout --` and shows that the diff is clean.
- **The tree.** Every case ran on `2dc29cf` (S7) with the three tests added after the first run
  staged. Those tests were then committed in `c303dec`, which also writes the rollback test's
  `withoutExceptionHandling()` in Pest's function form for Larastan. The test does the same thing.
- **The output.** Lines are filtered to the results and failure messages; nothing is reworded.
- **BR15** is the plan's "`Horizon::auth` allows local", adapted: the dashboard's routes are
  removed, so the mutation keeps them.

## Summary

| # | Claim protected | Mutation | Failing check | Result |
|---|---|---|---|---|
| BR1 | The database refuses UPDATE and DELETE on activity rows | the row trigger not created | `ActivityTest` "the database refuses…"; `ActivityArchTest` names the missing trigger | **Failed as expected** |
| BR2 | The database refuses TRUNCATE | the statement trigger not created | `ActivityTest` "the database refuses…"; `ActivityArchTest` | **Failed as expected** |
| BR3 | Activity models refuse update before any SQL | `performUpdate` calls the parent | `ActivityTest` "activity models refuse update and delete…" | **Failed as expected** |
| BR4 | Properties follow the event's schema (no names, emails, free text) | the schema check skipped | `ActivityTest` "the recorder refuses properties…" (all 5 data sets) | **Failed as expected** |
| BR5 | Activity is written in the action's transaction | `save()` moved to `DB::afterCommit` | `EventsTest` "if the record cannot be written, the change itself rolls back" (new in S7; see the note) and the sign-out/company:create test | **Failed as expected** |
| BR6 | Company activity fails closed | `BelongsToCompany` removed from `CompanyActivity` | `TenancyArchTest`; `ActivityTest` scope test; `CompanyActivityTest` | **Failed as expected** |
| BR7 | Only owners and admins read company activity | `viewActivity` allows any member | `CompanyActivityTest` "owners and admins … a member and an external get 403" | **Failed as expected** |
| BR8 | A failed sign-in is recorded only when a code existed | the reason filter removed | `EventsTest` sign-in test (an account with no code now gets 500) and the lock test (survived the first run; tests added) | **Failed as expected** |
| BR9 | With `mail.outbound` off, mail is not sent | the gate always lets mail through | `FeatureFlagsTest` "with mail.outbound off…" | **Failed as expected** |
| BR10 | Sign-in codes are exempt | the exemption always false | `FeatureFlagsTest` "…a sign-in code is still sent…" | **Failed as expected** |
| BR11 | Workers read flags fresh per job | the `Queue::before` flush removed | `FeatureFlagsTest` "a worker sees a flag change between two jobs" | **Failed as expected** |
| BR12 | Every flag in code is documented | an undocumented flag added to config | `FeatureFlagsTest` "every flag in code is in docs/feature-flags.md…" | **Failed as expected** |
| BR13 | The actor is never notified | the actor check removed | `NotificationsTest` "the notifier itself never notifies the person who acted…" (survived the first run; test added) | **Failed as expected** |
| BR14 | Preferences are honoured | preferences replaced by all-on | `NotificationsTest` "preferences turn in-app and email off…" | **Failed as expected** |
| BR15 | No Horizon dashboard, even locally | the route removal skipped | `SchedulerTest` "the Horizon dashboard does not exist…"; `PublicRoutesTest` | **Failed as expected** |
| BR16 | `auth:prune` removes only expired codes past retention | the expiry condition removed | `SchedulerTest` "auth:prune removes only expired…" | **Failed as expected** |
| BR17 | Polling pauses while hidden | the visibility check in `schedule()` removed | `notificationsStore.spec` "an answer that arrives after the page was hidden…" (survived the first run; test added) | **Failed as expected** |
| BR18 | The notification panel has its own opaque surface | `PmPopover` styles scoped | e2e `notifications-activity` (desktop): `expectOverlay` "background is opaque (rgba(0, 0, 0, 0))" | **Failed as expected** |
| BR19a | EN/ES parity of web keys | a Spanish key renamed | `npm run i18n:check` | **Failed as expected** |
| BR19b | EN/ES parity of API translations | a Spanish key removed | `TranslationsTest` | **Failed as expected** |
| BR20 | The personal-data map covers the new tables | the `notification_preferences` row removed | `PersonalDataMapTest` | **Failed as expected** |
| C1 | `mail.outbound` fails safe | a failed read returns on | `FeatureFlagsTest` "if the flag cannot be read…" | **Failed as expected** |
| C2a | The exemption needs the class Laravel records, not only the header | the class check removed (header alone exempts) | `FeatureFlagsTest` "the sign-in exemption cannot be forged…" | **Failed as expected** |
| C2b | The marker header never leaves the server | the header not stripped | `FeatureFlagsTest` "…the exempting header never leaves the server" and the forgery test | **Failed as expected** |
| C5a | Every scheduled command runs on one server | `onOneServer` removed from the heartbeat | `SchedulerTest` "the schedule runs … all on one server without overlap" | **Failed as expected** |
| C5b | Two scheduler containers never run a command twice | in the image: `onOneServer` removed; then both `onOneServer` and `withoutOverlapping` removed | `smoke-image.sh` 5d: the first mutation is **not caught** (see the note); the second is | **Failed as expected** (both locks removed) |
| BR21 | The activity page loads on a direct page load | the watch not immediate | `ActivityPages.spec` "loads once the companies arrive…" (the S7 e2e finding) | **Failed as expected** |

## What the first run found

The first full run had three survivors. Each survivor was a test gap, not a code defect. A test was
added for each, and the whole set was run again; the log below is that second run.

- **BR8** (the filter on failure reasons removed): no test signed in to an existing account with no
  live code, or retried a locked code. The mutation turns both into a `500`, because the schema
  refuses the reasons `no_code` and `locked`. `EventsTest` now covers both.
- **BR13** (the actor check removed): every flow under test has a recipient different from the
  actor. `NotificationsTest` now calls the notifier with the actor as the recipient.
- **BR17** (the visibility check in `schedule()` removed): the guard matters only when an answer
  arrives after the page was hidden. `notificationsStore.spec` now does exactly that.
- **BR5** (record after commit): the planned check, test 5, cannot catch it. A rollback discards
  after-commit callbacks, so "a failed change records nothing" still holds. The case that matters
  is a change that commits and a record that then fails. `EventsTest` "if the record cannot be
  written, the change itself rolls back" was added in S7 for this reason. It makes every
  `company_activity` insert fail with a trigger created inside the test's transaction.

## C5b — honest result

Removing only `onOneServer` from the heartbeat was **not caught** by the containers. Both
schedulers fire in the same second, and `withoutOverlapping` takes its lock in the same Redis
cache, so the second container skips the run. With both locks removed, the smoke test sees two
runs in one minute and fails. What each check proves:
- the smoke test proves that two scheduler containers run a command once (C5), with the locks as
  built;
- `SchedulerTest` (C5a) pins `onOneServer` on every scheduled command, so it cannot be removed
  silently.

Relying on `withoutOverlapping` alone would be timing-dependent (a run longer than a minute, or
clocks apart); `onOneServer` is the guard meant for several servers.

## Log (verbatim)

## BR1 — The database refuses UPDATE and DELETE on activity rows

Mutation (`git diff`):

```diff
diff --git a/api/database/migrations/2026_11_13_100004_create_activity_append_only_triggers.php b/api/database/migrations/2026_11_13_100004_create_activity_append_only_triggers.php
index a85e3b6..ec22859 100644
--- a/api/database/migrations/2026_11_13_100004_create_activity_append_only_triggers.php
+++ b/api/database/migrations/2026_11_13_100004_create_activity_append_only_triggers.php
@@ -25,7 +25,6 @@ public function up(): void
             SQL);
 
         foreach (self::TABLES as $table) {
-            DB::unprepared("CREATE TRIGGER {$table}_no_update_delete BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION prodmee_refuse_change()");
             DB::unprepared("CREATE TRIGGER {$table}_no_truncate BEFORE TRUNCATE ON {$table} FOR EACH STATEMENT EXECUTE FUNCTION prodmee_refuse_change()");
         }
     }
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Platform/ActivityTest.php tests/Feature/Platform/ActivityArchTest.php
   FAIL  Tests\Feature\Platform\ActivityTest
  ⨯ the database refuses UPDATE, DELETE and TRUNCATE on every activity…  0.32s
  ✓ activity models refuse update and delete before any SQL              0.02s
  ✓ the recorder refuses properties outside the event's rules with data… 0.01s
  ✓ the recorder refuses properties outside the event's rules with data… 0.01s
  ✓ the recorder refuses properties outside the event's rules with data… 0.01s
  ✓ the recorder refuses properties outside the event's rules with data… 0.01s
  ✓ the recorder refuses properties outside the event's rules with data… 0.01s
  ✓ an event goes only to its own table                                  0.01s
  ✓ a failed change records nothing; a committed change records exactly… 0.02s
  ✓ company activity is behind the company scope: another company's row… 0.02s
   FAIL  Tests\Feature\Platform\ActivityArchTest
  ⨯ every activity table has the append-only triggers                    0.02s
  ✓ only the recorder and the read service use the activity models       0.02s
   FAILED  Tests\Feature\Platform\ActivityTest > the database refuses UPDATE…
Failed asserting that two strings are identical.
  at tests/Feature/Platform/ActivityTest.php:43
   FAILED  Tests\Feature\Platform\ActivityArchTest > every activity table ha…
Failed asserting that two arrays are identical.
  at tests/Feature/Platform/ActivityArchTest.php:17
  Tests:    2 failed, 10 passed (26 assertions)
exit=1
```

Restored: `git checkout -- api/database/migrations/2026_11_13_100004_create_activity_append_only_triggers.php`; `git diff --stat` afterwards: (empty)

## BR2 — The database refuses TRUNCATE on activity tables

Mutation (`git diff`):

```diff
diff --git a/api/database/migrations/2026_11_13_100004_create_activity_append_only_triggers.php b/api/database/migrations/2026_11_13_100004_create_activity_append_only_triggers.php
index a85e3b6..7c40663 100644
--- a/api/database/migrations/2026_11_13_100004_create_activity_append_only_triggers.php
+++ b/api/database/migrations/2026_11_13_100004_create_activity_append_only_triggers.php
@@ -26,7 +26,6 @@ public function up(): void
 
         foreach (self::TABLES as $table) {
             DB::unprepared("CREATE TRIGGER {$table}_no_update_delete BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION prodmee_refuse_change()");
-            DB::unprepared("CREATE TRIGGER {$table}_no_truncate BEFORE TRUNCATE ON {$table} FOR EACH STATEMENT EXECUTE FUNCTION prodmee_refuse_change()");
         }
     }
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Platform/ActivityTest.php tests/Feature/Platform/ActivityArchTest.php
   FAIL  Tests\Feature\Platform\ActivityTest
  ⨯ the database refuses UPDATE, DELETE and TRUNCATE on every activity…  0.33s
  ✓ activity models refuse update and delete before any SQL              0.02s
  ✓ the recorder refuses properties outside the event's rules with data… 0.01s
  ✓ the recorder refuses properties outside the event's rules with data… 0.01s
  ✓ the recorder refuses properties outside the event's rules with data… 0.01s
  ✓ the recorder refuses properties outside the event's rules with data… 0.01s
  ✓ the recorder refuses properties outside the event's rules with data… 0.01s
  ✓ an event goes only to its own table                                  0.01s
  ✓ a failed change records nothing; a committed change records exactly… 0.02s
  ✓ company activity is behind the company scope: another company's row… 0.02s
   FAIL  Tests\Feature\Platform\ActivityArchTest
  ⨯ every activity table has the append-only triggers                    0.02s
  ✓ only the recorder and the read service use the activity models       0.02s
   FAILED  Tests\Feature\Platform\ActivityTest > the database refuses UPDATE…
Failed asserting that two strings are identical.
  at tests/Feature/Platform/ActivityTest.php:45
   FAILED  Tests\Feature\Platform\ActivityArchTest > every activity table ha…
Failed asserting that two arrays are identical.
  at tests/Feature/Platform/ActivityArchTest.php:17
  Tests:    2 failed, 10 passed (28 assertions)
exit=1
```

Restored: `git checkout -- api/database/migrations/2026_11_13_100004_create_activity_append_only_triggers.php`; `git diff --stat` afterwards: (empty)

## BR3 — Activity models refuse update before any SQL

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Platform/Models/ActivityRecord.php b/api/app/Domain/Platform/Models/ActivityRecord.php
index c6ff2cf..40684af 100644
--- a/api/app/Domain/Platform/Models/ActivityRecord.php
+++ b/api/app/Domain/Platform/Models/ActivityRecord.php
@@ -26,7 +26,7 @@ protected function casts(): array
     /** @param  Builder<static>  $query */
     protected function performUpdate(Builder $query): bool
     {
-        throw new LogicException('Activity is append-only: '.static::class.' rows cannot be updated.');
+        return parent::performUpdate($query);
     }
 
     public function delete(): bool
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Platform/ActivityTest.php --filter='refuse update and delete'
   FAIL  Tests\Feature\Platform\ActivityTest
  ⨯ activity models refuse update and delete before any SQL              0.33s
   FAILED  Tests\Feature\Platform\ActivityTest > activity models refuse upda…
  Failed asserting that an instance of class Illuminate\Database\QueryException is an instance of class LogicException.
  at tests/Feature/Platform/ActivityTest.php:59
  ➜  59▕     expect(fn () => $row->forceFill(['event' => 'auth.signed_out'])->save())->toThrow(LogicException::class)
     60▕         ->and(fn () => $row->delete())->toThrow(LogicException::class)
  Tests:    1 failed (1 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Platform/Models/ActivityRecord.php`; `git diff --stat` afterwards: (empty)

## BR4 — The recorder enforces each event's property schema (no names, emails or free text)

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Platform/Services/Activity.php b/api/app/Domain/Platform/Services/Activity.php
index 3c1dd40..7dbfd03 100644
--- a/api/app/Domain/Platform/Services/Activity.php
+++ b/api/app/Domain/Platform/Services/Activity.php
@@ -49,7 +49,7 @@ private function write(ActivityRecord $row, string $table, ActivityEvent $event,
         $row->forceFill($columns + [
             'actor_id' => $actorId,
             'event' => $event->value,
-            'properties' => self::checked($event, $properties),
+            'properties' => $properties,
         ]);
         $row->save();
     }
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Platform/ActivityTest.php --filter='outside the event'
   FAIL  Tests\Feature\Platform\ActivityTest
  ⨯ the recorder refuses properties outside the event's rules with data… 0.33s
  ⨯ the recorder refuses properties outside the event's rules with data… 0.02s
  ⨯ the recorder refuses properties outside the event's rules with data… 0.01s
  ⨯ the recorder refuses properties outside the event's rules with data… 0.01s
  ⨯ the recorder refuses properties outside the event's rules with data… 0.01s
   FAILED  Tests\Feature\Platform\ActivityTest > the recorder refuses proper…
  Exception "InvalidArgumentException" not thrown.
  at tests/Feature/Platform/ActivityTest.php:68
  ➜  68▕     expect(fn () => activity()->account($event, $user->id, $user->id, $properties))->toThrow(InvalidArgumentException::class);
   FAILED  Tests\Feature\Platform\ActivityTest > the recorder refuses proper…
  Exception "InvalidArgumentException" not thrown.
  at tests/Feature/Platform/ActivityTest.php:68
  ➜  68▕     expect(fn () => activity()->account($event, $user->id, $user->id, $properties))->toThrow(InvalidArgumentException::class);
   FAILED  Tests\Feature\Platform\ActivityTest > the recorder refuses proper…
  Exception "InvalidArgumentException" not thrown.
  at tests/Feature/Platform/ActivityTest.php:68
  ➜  68▕     expect(fn () => activity()->account($event, $user->id, $user->id, $properties))->toThrow(InvalidArgumentException::class);
   FAILED  Tests\Feature\Platform\ActivityTest > the recorder refuses proper…
  Exception "InvalidArgumentException" not thrown.
  at tests/Feature/Platform/ActivityTest.php:68
  ➜  68▕     expect(fn () => activity()->account($event, $user->id, $user->id, $properties))->toThrow(InvalidArgumentException::class);
   FAILED  Tests\Feature\Platform\ActivityTest > the recorder refuses proper…
  Exception "InvalidArgumentException" not thrown.
  at tests/Feature/Platform/ActivityTest.php:68
  ➜  68▕     expect(fn () => activity()->account($event, $user->id, $user->id, $properties))->toThrow(InvalidArgumentException::class);
  Tests:    5 failed (5 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Platform/Services/Activity.php`; `git diff --stat` afterwards: (empty)

## BR5 — Activity is written in the action's transaction (not after commit)

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Platform/Services/Activity.php b/api/app/Domain/Platform/Services/Activity.php
index 3c1dd40..fafd6ec 100644
--- a/api/app/Domain/Platform/Services/Activity.php
+++ b/api/app/Domain/Platform/Services/Activity.php
@@ -51,7 +51,7 @@ private function write(ActivityRecord $row, string $table, ActivityEvent $event,
             'event' => $event->value,
             'properties' => self::checked($event, $properties),
         ]);
-        $row->save();
+        \Illuminate\Support\Facades\DB::afterCommit(fn () => $row->save());
     }
 
     /**
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Activity/EventsTest.php tests/Feature/Platform/ActivityTest.php
   FAIL  Tests\Feature\Activity\EventsTest
  ✓ signing in records auth.signed_in; a wrong code records auth.sign_i… 0.40s
  ✓ the fifth wrong code records auth.locked                             0.05s
  ⨯ signing out, disabling an account, creating a company each record t… 0.04s
  ✓ settings changes record the changed fields only; logo set and remov… 0.10s
  ✓ invite, resend, revoke and accept are recorded with the right actor  0.10s
  ✓ role changes record from and to; disable and enable are recorded     0.10s
  ⨯ if the record cannot be written, the change itself rolls back (acti… 0.03s
  ✓ a refused change under the last-owner guard records nothing          0.06s
  ✓ a profile save records profile.visibility_changed only when visibil… 0.05s
   PASS  Tests\Feature\Platform\ActivityTest
  ✓ the database refuses UPDATE, DELETE and TRUNCATE on every activity…  0.03s
  ✓ activity models refuse update and delete before any SQL              0.01s
  ✓ the recorder refuses properties outside the event's rules with data… 0.02s
  ✓ the recorder refuses properties outside the event's rules with data… 0.01s
  ✓ the recorder refuses properties outside the event's rules with data… 0.01s
  ✓ the recorder refuses properties outside the event's rules with data… 0.01s
  ✓ the recorder refuses properties outside the event's rules with data… 0.01s
  ✓ an event goes only to its own table                                  0.02s
  ✓ a failed change records nothing; a committed change records exactly… 0.02s
  ✓ company activity is behind the company scope: another company's row… 0.02s
   FAILED  Tests\Feature\Activity\EventsTest > signing out…  NoCurrentCompany
  at app/Support/Tenancy/CurrentCompany.php:32
   FAILED  Tests\Feature\Activity\EventsTest > if the record…  QueryException
  SQLSTATE[25P02]: In failed sql transaction: 7 ERROR:  current transaction is aborted, commands ignored until end of transaction block (Connection: pgsql, Host: 127.0.0.1, Port: 5440, Database: prodmee_test, SQL: select * from "company_user" where "user_id" = 01a1d4b8-19a6-723a-9f1b-200a3d7bf11a and "company_user"."company_id" = 01a1d4b8-19a1-73fb-bfe0-571eb58ba645 limit 1)
  at vendor/laravel/framework/src/Illuminate/Database/Connection.php:447
  Tests:    2 failed, 17 passed (77 assertions)
exit=2
```

Restored: `git checkout -- api/app/Domain/Platform/Services/Activity.php`; `git diff --stat` afterwards: (empty)

## BR6 — Company activity fails closed (BelongsToCompany)

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Platform/Models/CompanyActivity.php b/api/app/Domain/Platform/Models/CompanyActivity.php
index e35d26f..f04db10 100644
--- a/api/app/Domain/Platform/Models/CompanyActivity.php
+++ b/api/app/Domain/Platform/Models/CompanyActivity.php
@@ -19,7 +19,6 @@
  */
 class CompanyActivity extends ActivityRecord
 {
-    use BelongsToCompany;
 
     protected $table = 'company_activity';
 }
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Tenancy/TenancyArchTest.php tests/Feature/Platform/ActivityTest.php tests/Feature/Tenancy/CompanyActivityTest.php
   FAIL  Tests\Feature\Tenancy\TenancyArchTest
  ✓ tenancy.md lists files for its setters and its P1-02 allowlist rows… 0.33s
  ✓ every company_id column is not null and leads an index               0.03s
  ⨯ every model on a company table uses BelongsToCompany, and every mod… 0.04s
  ✓ withoutGlobalScope(s) appears only in files listed in tenancy.md     0.02s
  ✓ no raw SQL names a company table outside files listed in tenancy.md  0.02s
  ✓ the current company is set only by the setters listed in tenancy.md  0.01s
  ✓ quiet writes and builder escapes appear only in files listed under…  0.02s
  ✓ every company-owned model queries through CompanyBuilder             0.01s
  ✓ the company scope never reads the log Context                        0.01s
   FAIL  Tests\Feature\Platform\ActivityTest
  ⨯ the database refuses UPDATE, DELETE and TRUNCATE on every activity…  0.03s
  ✓ activity models refuse update and delete before any SQL              0.02s
  ✓ the recorder refuses properties outside the event's rules with data… 0.01s
  ✓ the recorder refuses properties outside the event's rules with data… 0.02s
  ✓ the recorder refuses properties outside the event's rules with data… 0.01s
  ✓ the recorder refuses properties outside the event's rules with data… 0.01s
  ✓ the recorder refuses properties outside the event's rules with data… 0.01s
  ⨯ an event goes only to its own table                                  0.01s
  ✓ a failed change records nothing; a committed change records exactly… 0.02s
  ⨯ company activity is behind the company scope: another company's row… 0.02s
   FAIL  Tests\Feature\Tenancy\CompanyActivityTest
  ✓ owners and admins read company activity; a member and an external g… 0.05s
  ✓ owners and admins read company activity; a member and an external g… 0.03s
  ✓ owners and admins read company activity; a member and an external g… 0.02s
  ✓ owners and admins read company activity; a member and an external g… 0.02s
  ⨯ another company's activity is invisible (same user, owner in both)   0.03s
  ⨯ activity filters by event and actor and pages by cursor, newest fir… 0.03s
  ⨯ names are resolved at read time; no row holds a name or an email     0.03s
  ✓ sign-in history shows only my own auth events                        0.04s
   FAILED  Tests\Feature\Tenancy\TenancyArchTest > every model on a company…
  Failed asserting that two arrays are identical.
  at tests/Feature/Tenancy/TenancyArchTest.php:120
   FAILED  Tests\Feature\Platform\ActivityTest > the databas…  QueryException
  SQLSTATE[23502]: Not null violation: 7 ERROR:  null value in column "company_id" of relation "company_activity" violates not-null constraint
  at vendor/laravel/framework/src/Illuminate/Database/Connection.php:608
   FAILED  Tests\Feature\Platform\ActivityTest > an event goes only to its o…
  Failed asserting that an instance of class Illuminate\Database\QueryException is an instance of class App\Support\Tenancy\NoCurrentCompany.
  at tests/Feature/Platform/ActivityTest.php:84
     81▕     expect(fn () => activity()->account(ActivityEvent::MemberDisabled, $user->id, $user->id))->toThrow(InvalidArgumentException::class)
     82▕         ->and(fn () => activity()->platform(ActivityEvent::SignedIn, $user->id))->toThrow(InvalidArgumentException::class)
     87▕ test('a failed change records nothing; a committed change records exactly one row', function () {
   FAILED  Tests\Feature\Platform\ActivityTest > company act…  QueryException
  SQLSTATE[23502]: Not null violation: 7 ERROR:  null value in column "company_id" of relation "company_activity" violates not-null constraint
  at vendor/laravel/framework/src/Illuminate/Database/Connection.php:608
   FAILED  Tests\Feature\Tenancy\CompanyActivityTest > another company's act…
  Expected response status code [200] but received 500.
Failed asserting that 500 is identical to 200.
The following exception occurred during the last request:
PDOException: SQLSTATE[23502]: Not null violation: 7 ERROR:  null value in column "company_id" of relation "company_activity" violates not-null constraint
#72 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/pestphp/pest/src/Support/ExceptionTrace.php(26): P\Tests\Feature\Tenancy\CompanyActivityTest->{closure:Pest\Concerns\Testable::__callClosure():514}()
#73 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/pestphp/pest/src/Concerns/Testable.php(514): Pest\Support\ExceptionTrace::ensure(Object(Closure))
Next Illuminate\Database\QueryException: SQLSTATE[23502]: Not null violation: 7 ERROR:  null value in column "company_id" of relation "company_activity" violates not-null constraint
#70 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/pestphp/pest/src/Support/ExceptionTrace.php(26): P\Tests\Feature\Tenancy\CompanyActivityTest->{closure:Pest\Concerns\Testable::__callClosure():514}()
#71 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/pestphp/pest/src/Concerns/Testable.php(514): Pest\Support\ExceptionTrace::ensure(Object(Closure))
SQLSTATE[23502]: Not null violation: 7 ERROR:  null value in column "company_id" of relation "company_activity" violates not-null constraint
  at tests/Feature/Tenancy/CompanyActivityTest.php:37
   FAILED  Tests\Feature\Tenancy\CompanyActivityTest > activity filters by e…
  Expected response status code [200] but received 500.
Failed asserting that 500 is identical to 200.
exit=2
```

Restored: `git checkout -- api/app/Domain/Platform/Models/CompanyActivity.php`; `git diff --stat` afterwards: (empty)

## BR7 — Only owners and admins read company activity

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Tenancy/Policies/CompanyPolicy.php b/api/app/Domain/Tenancy/Policies/CompanyPolicy.php
index c6598e8..e30b1e6 100644
--- a/api/app/Domain/Tenancy/Policies/CompanyPolicy.php
+++ b/api/app/Domain/Tenancy/Policies/CompanyPolicy.php
@@ -28,7 +28,7 @@ public function update(Authenticatable $user, Company $company): bool
     /** Company activity (P1-05, D4, P13 = A): owners and admins. */
     public function viewActivity(Authenticatable $user, Company $company): bool
     {
-        return $this->actorRoleIn($company)?->manages() === true;
+        return $this->actorRoleIn($company) !== null;
     }
 
     private function actorRoleIn(Company $company): ?CompanyRole
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Tenancy/CompanyActivityTest.php
   FAIL  Tests\Feature\Tenancy\CompanyActivityTest
  ✓ owners and admins read company activity; a member and an external g… 0.33s
  ✓ owners and admins read company activity; a member and an external g… 0.03s
  ⨯ owners and admins read company activity; a member and an external g… 0.03s
  ⨯ owners and admins read company activity; a member and an external g… 0.03s
  ✓ another company's activity is invisible (same user, owner in both)   0.06s
  ✓ activity filters by event and actor and pages by cursor, newest fir… 0.14s
  ✓ names are resolved at read time; no row holds a name or an email     0.07s
  ✓ sign-in history shows only my own auth events                        0.05s
   FAILED  Tests\Feature\Tenancy\CompanyActivityTest > owners and admins rea…
  Expected response status code [403] but received 200.
Failed asserting that 200 is identical to 403.
  at tests/Feature/Tenancy/CompanyActivityTest.php:23
   FAILED  Tests\Feature\Tenancy\CompanyActivityTest > owners and admins rea…
  Expected response status code [403] but received 200.
Failed asserting that 200 is identical to 403.
  at tests/Feature/Tenancy/CompanyActivityTest.php:23
  Tests:    2 failed, 6 passed (42 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Tenancy/Policies/CompanyPolicy.php`; `git diff --stat` afterwards: (empty)

## BR8 — A failed sign-in is recorded only when a code existed for an account

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Identity/Actions/AttemptLogin.php b/api/app/Domain/Identity/Actions/AttemptLogin.php
index 6094dc8..71298aa 100644
--- a/api/app/Domain/Identity/Actions/AttemptLogin.php
+++ b/api/app/Domain/Identity/Actions/AttemptLogin.php
@@ -124,7 +124,7 @@ private function fail(string $reason, string $email): never
         Log::info('auth.login.failed', ['reason' => $reason, 'email_hmac' => Hmac::email($email)]);
         // Recorded only when a code existed for an account (inventory I1): an unknown email, a
         // request with no code, or an already locked code leaves no activity row.
-        if (in_array($reason, ['wrong_code', 'expired', 'already_used'], true)) {
+        if (true) {
             $this->recordForAccount($email, ActivityEvent::SignInFailed, ['reason' => $reason]);
         }
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Activity/EventsTest.php
   FAIL  Tests\Feature\Activity\EventsTest
  ⨯ signing in records auth.signed_in; a wrong code records auth.sign_i… 0.38s
  ⨯ the fifth wrong code records auth.locked                             0.05s
  ✓ signing out, disabling an account, creating a company each record t… 0.07s
  ✓ settings changes record the changed fields only; logo set and remov… 0.09s
  ✓ invite, resend, revoke and accept are recorded with the right actor  0.11s
  ✓ role changes record from and to; disable and enable are recorded     0.10s
  ✓ if the record cannot be written, the change itself rolls back (acti… 0.04s
  ✓ a refused change under the last-owner guard records nothing          0.07s
  ✓ a profile save records profile.visibility_changed only when visibil… 0.06s
   FAILED  Tests\Feature\Activity\EventsTest > signing in records auth.signe…
  Expected response status code [422] but received 500.
Failed asserting that 500 is identical to 422.
The following exception occurred during the last request:
InvalidArgumentException: auth.sign_in_failed.reason must be enum:wrong_code,expired,already_used. in /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/app/Domain/Platform/Services/Activity.php:76
#59 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/pestphp/pest/src/Support/ExceptionTrace.php(26): P\Tests\Feature\Activity\EventsTest->{closure:Pest\Concerns\Testable::__callClosure():514}()
#60 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/pestphp/pest/src/Concerns/Testable.php(514): Pest\Support\ExceptionTrace::ensure(Object(Closure))
#63 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/phpunit/phpunit/src/Framework/TestCase.php(1318): P\Tests\Feature\Activity\EventsTest->__pest_evaluable_signing_in_records_auth_signed__in__a_wrong_code_records_auth_sign__in__failed_for_that_account__an_unknown_email_records_nothing()
auth.sign_in_failed.reason must be enum:wrong_code,expired,already_used.
  at tests/Feature/Activity/EventsTest.php:79
     77▕     // An existing account with no live code: refused, and nothing recorded (inventory I1).
     82▕         ['event' => 'auth.sign_in_failed', 'actor_id' => null, 'properties' => ['reason' => 'wrong_code']],
   FAILED  Tests\Feature\Activity\EventsTest > the fifth wrong code records…
  Expected response status code [422] but received 500.
Failed asserting that 500 is identical to 422.
The following exception occurred during the last request:
InvalidArgumentException: auth.sign_in_failed.reason must be enum:wrong_code,expired,already_used. in /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/app/Domain/Platform/Services/Activity.php:76
#59 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/pestphp/pest/src/Support/ExceptionTrace.php(26): P\Tests\Feature\Activity\EventsTest->{closure:Pest\Concerns\Testable::__callClosure():514}()
#60 /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/vendor/pestphp/pest/src/Concerns/Testable.php(514): Pest\Support\ExceptionTrace::ensure(Object(Closure))
auth.sign_in_failed.reason must be enum:wrong_code,expired,already_used.
  at tests/Feature/Activity/EventsTest.php:95
     94▕     // A sixth try on the locked code is refused and records nothing more.
     98▕     expect(array_count_values($events))->toBe(['auth.sign_in_failed' => 5, 'auth.locked' => 1]);
  Tests:    2 failed, 7 passed (42 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Identity/Actions/AttemptLogin.php`; `git diff --stat` afterwards: (empty)

## BR9 — With mail.outbound off, non-exempt mail is not sent

Mutation (`git diff`):

```diff
diff --git a/api/app/Support/Mail/OutboundMailGate.php b/api/app/Support/Mail/OutboundMailGate.php
index 521c11f..f0aeda5 100644
--- a/api/app/Support/Mail/OutboundMailGate.php
+++ b/api/app/Support/Mail/OutboundMailGate.php
@@ -26,7 +26,7 @@ public function handle(MessageSending $event): bool
         $exempt = self::isExempt($event);
         $event->message->getHeaders()->remove(self::HEADER);
 
-        if ($exempt || $this->flags->mailOutbound()) {
+        if (true) {
             return true;
         }
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Platform/FeatureFlagsTest.php
   FAIL  Tests\Feature\Platform\FeatureFlagsTest
  ⨯ with mail.outbound off no invitation mail is sent, and the suppress… 0.39s
  ✓ with mail.outbound off a sign-in code is still sent, and the exempt… 0.04s
  ✓ with mail.outbound on, mail is sent                                  0.04s
  ✓ the default is on in local and off elsewhere                         0.02s
  ⨯ if the flag cannot be read, non-exempt mail is not sent and the fai… 0.04s
  ⨯ the sign-in exemption cannot be forged by a header, a subject or a…  0.04s
  ✓ feature:set reads back, records flag.changed, and --dry-run changes… 0.02s
  ✓ feature:set refuses an unknown flag, a bad state, --company on a gl… 0.02s
  ✓ every flag in code is in docs/feature-flags.md and the reverse       0.01s
  ✓ a worker sees a flag change between two jobs                         0.01s
   FAILED  Tests\Feature\Platform\FeatureFlagsTest > with mail.outbound off…
  Failed asserting that two arrays are identical.
  at tests/Feature/Platform/FeatureFlagsTest.php:102
   FAILED  Tests\Feature\Platform\FeatureFlagsTest > if the flag cannot be r…
  Failed asserting that actual size 2 matches expected size 1.
  at tests/Feature/Platform/FeatureFlagsTest.php:152
    154▕         ->and($log)->toContain('flags.read_failed')
   FAILED  Tests\Feature\Platform\FeatureFlagsTest > the sign-in exemption c…
  Failed asserting that two arrays are identical.
  at tests/Feature/Platform/FeatureFlagsTest.php:166
  Tests:    3 failed, 7 passed (38 assertions)
exit=1
```

Restored: `git checkout -- api/app/Support/Mail/OutboundMailGate.php`; `git diff --stat` afterwards: (empty)

## BR10 — Sign-in codes are exempt from mail.outbound

Mutation (`git diff`):

```diff
diff --git a/api/app/Support/Mail/OutboundMailGate.php b/api/app/Support/Mail/OutboundMailGate.php
index 521c11f..9faebd8 100644
--- a/api/app/Support/Mail/OutboundMailGate.php
+++ b/api/app/Support/Mail/OutboundMailGate.php
@@ -47,7 +47,7 @@ private static function isExempt(MessageSending $event): bool
         $expected = is_string($mailable) ? ($exempt[$mailable] ?? null) : null;
         $headers = $event->message->getHeaders();
 
-        return $expected !== null
+        return false && $expected !== null
             && $headers->has(self::HEADER)
             && $headers->get(self::HEADER)?->getBodyAsString() === $expected;
     }
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Platform/FeatureFlagsTest.php
   FAIL  Tests\Feature\Platform\FeatureFlagsTest
  ✓ with mail.outbound off no invitation mail is sent, and the suppress… 0.36s
  ⨯ with mail.outbound off a sign-in code is still sent, and the exempt… 0.02s
  ✓ with mail.outbound on, mail is sent                                  0.04s
  ✓ the default is on in local and off elsewhere                         0.02s
  ⨯ if the flag cannot be read, non-exempt mail is not sent and the fai… 0.04s
  ✓ the sign-in exemption cannot be forged by a header, a subject or a…  0.04s
  ✓ feature:set reads back, records flag.changed, and --dry-run changes… 0.02s
  ✓ feature:set refuses an unknown flag, a bad state, --company on a gl… 0.02s
  ✓ every flag in code is in docs/feature-flags.md and the reverse       0.01s
  ✓ a worker sees a flag change between two jobs                         0.01s
   FAILED  Tests\Feature\Platform\FeatureFlagsTest > with mail.outbound off…
  Failed asserting that actual size 0 matches expected size 1.
  at tests/Feature/Platform/FeatureFlagsTest.php:114
   FAILED  Tests\Feature\Platform\FeatureFlagsTest > if the flag cannot be r…
  Failed asserting that actual size 0 matches expected size 1.
  at tests/Feature/Platform/FeatureFlagsTest.php:152
    154▕         ->and($log)->toContain('flags.read_failed')
  Tests:    2 failed, 8 passed (38 assertions)
exit=1
```

Restored: `git checkout -- api/app/Support/Mail/OutboundMailGate.php`; `git diff --stat` afterwards: (empty)

## BR11 — A worker reads flags fresh for every job (Queue::before flush)

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Platform/PlatformServiceProvider.php b/api/app/Domain/Platform/PlatformServiceProvider.php
index c2575be..1f9e8f3 100644
--- a/api/app/Domain/Platform/PlatformServiceProvider.php
+++ b/api/app/Domain/Platform/PlatformServiceProvider.php
@@ -36,7 +36,6 @@ public function boot(): void
             Feature::define($name, fn (mixed $scope = null): bool => $this->app->environment($flag['default_on_in']));
         }
         // A long-running worker must never act on a stale flag (inventory I4, premise 3).
-        Queue::before(fn () => Feature::flushCache());
         // The mail.outbound gate (P6 = A; C1, C2).
         Event::listen(MessageSending::class, [OutboundMailGate::class, 'handle']);
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Platform/FeatureFlagsTest.php --filter='worker sees'
   FAIL  Tests\Feature\Platform\FeatureFlagsTest
  ⨯ a worker sees a flag change between two jobs                         0.34s
   FAILED  Tests\Feature\Platform\FeatureFlagsTest > a worker sees a flag ch…
  Failed asserting that true is false.
  at tests/Feature/Platform/FeatureFlagsTest.php:222
  Tests:    1 failed (2 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Platform/PlatformServiceProvider.php`; `git diff --stat` afterwards: (empty)

## BR12 — Every flag in code is documented

Mutation (`git diff`):

```diff
diff --git a/api/config/prodmee/flags.php b/api/config/prodmee/flags.php
index 00d2522..03a4045 100644
--- a/api/config/prodmee/flags.php
+++ b/api/config/prodmee/flags.php
@@ -11,6 +11,7 @@
         // Every outbound email except sign-in codes. Default (P5 = A): on only when APP_ENV=local
         // (Mailpit); off in every other environment until `feature:set mail.outbound on`.
         'mail.outbound' => ['scope' => 'global', 'default_on_in' => ['local']],
+        'undocumented.flag' => ['scope' => 'global', 'default_on_in' => []],
     ],
 
     // Mailables that are sent whatever mail.outbound says. Exempt only when the message carries
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Platform/FeatureFlagsTest.php --filter='every flag in code'
   FAIL  Tests\Feature\Platform\FeatureFlagsTest
  ⨯ every flag in code is in docs/feature-flags.md and the reverse       0.31s
   FAILED  Tests\Feature\Platform\FeatureFlagsTest > every flag in code is i…
  Failed asserting that two arrays are identical.
  at tests/Feature/Platform/FeatureFlagsTest.php:207
  Tests:    1 failed (1 assertions)
exit=1
```

Restored: `git checkout -- api/config/prodmee/flags.php`; `git diff --stat` afterwards: (empty)

## BR13 — The person who acted is never notified

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Platform/Services/Notifications.php b/api/app/Domain/Platform/Services/Notifications.php
index 093179e..dd95239 100644
--- a/api/app/Domain/Platform/Services/Notifications.php
+++ b/api/app/Domain/Platform/Services/Notifications.php
@@ -25,7 +25,7 @@ public function notify(NotificationType $type, string $recipientId, ?string $act
         }
 
         DB::afterCommit(function () use ($type, $recipientId, $actorId, $aboutCompanyId, $data): void {
-            if ($recipientId === $actorId) {
+            if (false) {
                 return;
             }
             $preferences = $this->preferencesFor($recipientId)[$type->value];
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Platform/NotificationsTest.php
   FAIL  Tests\Feature\Platform\NotificationsTest
  ✓ accepting an invitation notifies the inviter, not the invitee        0.36s
  ✓ a role change, disable and enable notify the member, never the acto… 0.08s
  ⨯ the notifier itself never notifies the person who acted, even when…  0.02s
  ✓ company:create notifies the new owner                                0.02s
  ✓ preferences turn in-app and email off per type; defaults apply with… 0.03s
  ✓ notification mail is in the recipient's language and queued on defa… 0.03s
  ✓ emailed_at is set only when the mail is really sent (mail.outbound)  0.03s
  ✓ unread count, list (newest first, cursor), mark read, mark all read… 0.06s
  ✓ notifications are created after commit only                          0.01s
  ✓ notifications:prune removes only read ones after 90 days and unread… 0.03s
   FAILED  Tests\Feature\Platform\NotificationsTest > the notifier itself ne…
  Failed asserting that 1 is identical to 0.
  at tests/Feature/Platform/NotificationsTest.php:82
  Tests:    1 failed, 9 passed (53 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Platform/Services/Notifications.php`; `git diff --stat` afterwards: (empty)

## BR14 — Notification preferences are honoured

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Platform/Services/Notifications.php b/api/app/Domain/Platform/Services/Notifications.php
index 093179e..5013d2f 100644
--- a/api/app/Domain/Platform/Services/Notifications.php
+++ b/api/app/Domain/Platform/Services/Notifications.php
@@ -28,7 +28,7 @@ public function notify(NotificationType $type, string $recipientId, ?string $act
             if ($recipientId === $actorId) {
                 return;
             }
-            $preferences = $this->preferencesFor($recipientId)[$type->value];
+            $preferences = ['in_app' => true, 'email' => true];
 
             $notificationId = null;
             if ($preferences['in_app']) {
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Platform/NotificationsTest.php
   FAIL  Tests\Feature\Platform\NotificationsTest
  ✓ accepting an invitation notifies the inviter, not the invitee        0.36s
  ✓ a role change, disable and enable notify the member, never the acto… 0.07s
  ✓ the notifier itself never notifies the person who acted, even when…  0.02s
  ✓ company:create notifies the new owner                                0.02s
  ⨯ preferences turn in-app and email off per type; defaults apply with… 0.04s
  ✓ notification mail is in the recipient's language and queued on defa… 0.03s
  ✓ emailed_at is set only when the mail is really sent (mail.outbound)  0.03s
  ✓ unread count, list (newest first, cursor), mark read, mark all read… 0.06s
  ✓ notifications are created after commit only                          0.02s
  ✓ notifications:prune removes only read ones after 90 days and unread… 0.03s
   FAILED  Tests\Feature\Platform\NotificationsTest > preferences turn in-ap…
  Failed asserting that two arrays are identical.
  at tests/Feature/Platform/NotificationsTest.php:110
  Tests:    1 failed, 9 passed (52 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Platform/Services/Notifications.php`; `git diff --stat` afterwards: (empty)

## BR15 — The Horizon dashboard does not exist, even locally

Mutation (`git diff`):

```diff
diff --git a/api/app/Providers/HorizonServiceProvider.php b/api/app/Providers/HorizonServiceProvider.php
index 3fdd812..3e5b50c 100644
--- a/api/app/Providers/HorizonServiceProvider.php
+++ b/api/app/Providers/HorizonServiceProvider.php
@@ -29,7 +29,6 @@ public function boot(): void
                     $kept->add($route);
                 }
             }
-            $router->setRoutes($kept);
         });
     }
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Platform/SchedulerTest.php --filter='Horizon dashboard'
   FAIL  Tests\Feature\Platform\SchedulerTest
  ⨯ the Horizon dashboard does not exist, even locally                   0.30s
   FAILED  Tests\Feature\Platform\SchedulerTest > the Horizon dashboard does…
  Expected response status code [404] but received 403.
Failed asserting that 403 is identical to 404.
  at tests/Feature/Platform/SchedulerTest.php:90
  Tests:    1 failed (1 assertions)
exit=1
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/PublicRoutesTest.php
   FAIL  Tests\Feature\PublicRoutesTest
  ⨯ every route requires authentication except the public allowlist      0.06s
   FAILED  Tests\Feature\PublicRoutesTest > every route requires authenticat…
Failed asserting that 'horizon/api/stats' starts with "api/v1/".
  at tests/Feature/PublicRoutesTest.php:35
  Tests:    1 failed (2 assertions)
exit=1
```

Restored: `git checkout -- api/app/Providers/HorizonServiceProvider.php`; `git diff --stat` afterwards: (empty)

## BR16 — auth:prune removes only codes past their expiry plus retention

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Identity/Console/PruneAuthCommand.php b/api/app/Domain/Identity/Console/PruneAuthCommand.php
index dbe929a..2a55ec0 100644
--- a/api/app/Domain/Identity/Console/PruneAuthCommand.php
+++ b/api/app/Domain/Identity/Console/PruneAuthCommand.php
@@ -26,7 +26,7 @@ public function handle(): int
         $limit = max(0, (int) $this->option('limit'));
         $dry = (bool) $this->option('dry-run');
 
-        $codes = LoginCode::query()->where('expires_at', '<', now()->subHours(self::CODE_HOURS))->orderBy('expires_at')->limit($limit)->pluck('id')->all();
+        $codes = LoginCode::query()->whereNotNull('expires_at')->orderBy('expires_at')->limit($limit)->pluck('id')->all();
         $tokens = PersonalAccessToken::query()->whereNotNull('expires_at')->where('expires_at', '<', now()->subDays(self::TOKEN_DAYS))->orderBy('expires_at')->limit($limit)->pluck('id')->all();
 
         $deletedCodes = $dry ? 0 : LoginCode::query()->whereIn('id', $codes)->delete();
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Platform/SchedulerTest.php --filter='auth:prune'
   FAIL  Tests\Feature\Platform\SchedulerTest
  ⨯ auth:prune removes only expired codes and tokens past retention; --… 0.34s
   FAILED  Tests\Feature\Platform\SchedulerTest > auth…  AssertionFailedError
  at tests/Feature/Platform/SchedulerTest.php:62
  Tests:    1 failed (3 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Identity/Console/PruneAuthCommand.php`; `git diff --stat` afterwards: (empty)

## BR17 — Polling pauses while the page is hidden

Mutation (`git diff`):

```diff
diff --git a/web/src/shared/notifications/notificationsStore.ts b/web/src/shared/notifications/notificationsStore.ts
index 23adfab..b0012e4 100644
--- a/web/src/shared/notifications/notificationsStore.ts
+++ b/web/src/shared/notifications/notificationsStore.ts
@@ -18,7 +18,7 @@ export const useNotificationsStore = defineStore('notifications', () => {
 
   function schedule(ms: number): void {
     if (timer !== null) clearTimeout(timer)
-    timer = document.visibilityState === 'visible' ? setTimeout(() => void refresh(), ms) : null
+    timer = setTimeout(() => void refresh(), ms)
   }
 
   async function refresh(): Promise<void> {
```

```
$ cd web && npx vitest run --reporter=dot src/shared/notifications/notificationsStore.spec.ts
 Test Files  1 failed (1)
      Tests  1 failed | 1 passed (2)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/shared/notifications/notificationsStore.spec.ts > useNotificationsStore (polling) > an answer that arrives after the page was hidden schedules nothing
AssertionError: expected "vi.fn()" to be called 1 times, but got 2 times
exit=1
```

Restored: `git checkout -- web/src/shared/notifications/notificationsStore.ts`; `git diff --stat` afterwards: (empty)

## BR18 — The notification panel is drawn on its own surface (popover styles unscoped)

Mutation (`git diff`):

```diff
diff --git a/web/src/shared/design-system/PmPopover.vue b/web/src/shared/design-system/PmPopover.vue
index 2a8ac0d..61c5298 100644
--- a/web/src/shared/design-system/PmPopover.vue
+++ b/web/src/shared/design-system/PmPopover.vue
@@ -46,7 +46,7 @@ const { t } = useI18n()
   layer is --z-dropdown, above the phone drawer and dialogs. The pm-popover class names are unique
   to this component.
 -->
-<style>
+<style scoped>
 .pm-popover {
   position: relative;
   z-index: var(--z-dropdown);
```

```
$ cd web && npx playwright test notifications-activity --project=desktop --reporter=line
[1/5] [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set
[2/5] [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each
[3/5] [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner)
[4/5] [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner)
[5/5] [desktop] › e2e/notifications-activity.spec.ts:31:1 › notifications, notification settings, sign-in history and company activity
  1) [desktop] › e2e/notifications-activity.spec.ts:31:1 › notifications, notification settings, sign-in history and company activity
    Error: notification panel background is opaque (rgba(0, 0, 0, 0))
    expect(received).toBe(expected) // Object.is equality
    Expected: 1
    test-results/notifications-activity-not-7b67d-istory-and-company-activity-desktop/test-failed-2.png
    test-results/notifications-activity-not-7b67d-istory-and-company-activity-desktop/test-failed-1.png
    Error Context: test-results/notifications-activity-not-7b67d-istory-and-company-activity-desktop/error-context.md
  1 failed
    [desktop] › e2e/notifications-activity.spec.ts:31:1 › notifications, notification settings, sign-in history and company activity
  4 passed (13.6s)
exit=1
```

Restored: `git checkout -- web/src/shared/design-system/PmPopover.vue`; `git diff --stat` afterwards: (empty)

## BR19a — EN/ES parity of web keys

Mutation (`git diff`):

```diff
diff --git a/web/src/i18n/es.json b/web/src/i18n/es.json
index aab4ef9..bff1f6f 100644
--- a/web/src/i18n/es.json
+++ b/web/src/i18n/es.json
@@ -323,7 +323,7 @@
       "membership_enabled": "Se reactivó tu acceso a {company}",
       "added_to_company": "Te añadieron a {company} como {role}"
     },
-    "unreadLabel": "Notificaciones sin leer:"
+    "unreadLabelX": "Notificaciones sin leer:"
   },
   "preferences": {
     "title": "Ajustes de notificaciones",
```

```
$ cd web && npm run i18n:check
> prodmee-web@0.0.0 i18n:check
i18n:check failed (2 problem(s)) in /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/src/i18n:
  - en: missing key "notifications.unreadLabelX"
  - es: missing key "notifications.unreadLabel"
exit=1
```

Restored: `git checkout -- web/src/i18n/es.json`; `git diff --stat` afterwards: (empty)

## BR19b — EN/ES parity of API translations

Mutation (`git diff`):

```diff
diff --git a/api/lang/es/notifications.php b/api/lang/es/notifications.php
index 95b4b02..1ae2a98 100644
--- a/api/lang/es/notifications.php
+++ b/api/lang/es/notifications.php
@@ -2,7 +2,6 @@
 
 return [
     'mail' => [
-        'button' => 'Abrir Prodmee',
         'footer' => 'Puedes elegir qué notificaciones recibes por correo en tus ajustes de notificaciones.',
         'invitation_accepted' => ['subject' => ':actor se unió a :company', 'line' => ':actor aceptó tu invitación a :company.'],
         'role_changed' => ['subject' => 'Tu rol en :company ha cambiado', 'line' => 'Tu rol en :company ahora es :role.'],
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/TranslationsTest.php
   FAIL  Tests\Feature\TranslationsTest
  ⨯ backend translations have the same keys in every locale              0.07s
   FAILED  Tests\Feature\TranslationsTest > backend translations have the sa…
  es differs from en
Failed asserting that two arrays are identical.
  at tests/Feature/TranslationsTest.php:47
  ➜  47▕         expect($keys[$locale])->toBe($keys['en'], "$locale differs from en");
  Tests:    1 failed (251 assertions)
exit=1
```

Restored: `git checkout -- api/lang/es/notifications.php`; `git diff --stat` afterwards: (empty)

## BR20 — The personal-data map covers the new tables

Mutation (`git diff`):

```diff
diff --git a/docs/security/pii-map.md b/docs/security/pii-map.md
index 1cf6303..51746b3 100644
--- a/docs/security/pii-map.md
+++ b/docs/security/pii-map.md
@@ -39,7 +39,6 @@ followed by more columns of the same table (`table.a, b, c`), or `table.*`.
 | company_activity.actor_id, subject_id | Who did what to whom in a company (ids) | Yes (own actions) | Kept as ids (append-only); names are resolved at read time | 1 |
 | platform_activity.actor_id, subject_id | Who changed a platform setting (ids) | No | Kept as ids (append-only) | 1 |
 | notifications.* | A person's notifications: who acted, which company, what changed (ids and codes), read and emailed times | Yes | Deleted | 1 |
-| notification_preferences.* | A person's notification choices | Yes | Deleted | 1 |
 | ai_messages.content | Chat content | Yes | Conversations deleted | 1 |
 | project_comments.author_name, body | Comments | Yes (own) | Author "Deleted user"; body kept (company record) | 2 |
 | distribution_contacts.name, email | Third-party contacts | Company export | Company decides | 2 |
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Platform/PersonalDataMapTest.php
   FAIL  Tests\Feature\Platform\PersonalDataMapTest
  ⨯ every user-linked column is registered in the personal-data map      0.35s
   FAILED  Tests\Feature\Platform\PersonalDataMapTest > every user-linked co…
Failed asserting that two arrays are identical.
  at tests/Feature/Platform/PersonalDataMapTest.php:84
  Tests:    1 failed (2 assertions)
exit=1
```

Restored: `git checkout -- docs/security/pii-map.md`; `git diff --stat` afterwards: (empty)

## C1 — mail.outbound fails safe when the flag cannot be read

Mutation (`git diff`):

```diff
diff --git a/api/app/Domain/Platform/Services/Flags.php b/api/app/Domain/Platform/Services/Flags.php
index f4bfcd6..565da47 100644
--- a/api/app/Domain/Platform/Services/Flags.php
+++ b/api/app/Domain/Platform/Services/Flags.php
@@ -30,7 +30,7 @@ public function mailOutbound(): bool
         } catch (Throwable $e) {
             Log::error('flags.read_failed', ['flag' => 'mail.outbound', 'exception' => $e::class]);
 
-            return false;
+            return true;
         }
     }
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Platform/FeatureFlagsTest.php
   FAIL  Tests\Feature\Platform\FeatureFlagsTest
  ✓ with mail.outbound off no invitation mail is sent, and the suppress… 0.40s
  ✓ with mail.outbound off a sign-in code is still sent, and the exempt… 0.02s
  ✓ with mail.outbound on, mail is sent                                  0.04s
  ✓ the default is on in local and off elsewhere                         0.02s
  ⨯ if the flag cannot be read, non-exempt mail is not sent and the fai… 0.05s
  ✓ the sign-in exemption cannot be forged by a header, a subject or a…  0.04s
  ✓ feature:set reads back, records flag.changed, and --dry-run changes… 0.02s
  ✓ feature:set refuses an unknown flag, a bad state, --company on a gl… 0.02s
  ✓ every flag in code is in docs/feature-flags.md and the reverse       0.01s
  ✓ a worker sees a flag change between two jobs                         0.01s
   FAILED  Tests\Feature\Platform\FeatureFlagsTest > if the flag cannot be r…
  Failed asserting that actual size 2 matches expected size 1.
  at tests/Feature/Platform/FeatureFlagsTest.php:152
    154▕         ->and($log)->toContain('flags.read_failed')
  Tests:    1 failed, 9 passed (40 assertions)
exit=1
```

Restored: `git checkout -- api/app/Domain/Platform/Services/Flags.php`; `git diff --stat` afterwards: (empty)

## C2a — The exemption needs the mailable class set by Laravel, not only the header

Mutation (`git diff`):

```diff
diff --git a/api/app/Support/Mail/OutboundMailGate.php b/api/app/Support/Mail/OutboundMailGate.php
index 521c11f..ca27e53 100644
--- a/api/app/Support/Mail/OutboundMailGate.php
+++ b/api/app/Support/Mail/OutboundMailGate.php
@@ -44,7 +44,7 @@ private static function isExempt(MessageSending $event): bool
         $mailable = $event->data['__laravel_mailable'] ?? null;
         /** @var array<class-string, string> $exempt */
         $exempt = config('prodmee.flags.mail_exempt', []);
-        $expected = is_string($mailable) ? ($exempt[$mailable] ?? null) : null;
+        $expected = 'login-code';
         $headers = $event->message->getHeaders();
 
         return $expected !== null
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Platform/FeatureFlagsTest.php
   FAIL  Tests\Feature\Platform\FeatureFlagsTest
  ✓ with mail.outbound off no invitation mail is sent, and the suppress… 0.36s
  ✓ with mail.outbound off a sign-in code is still sent, and the exempt… 0.02s
  ✓ with mail.outbound on, mail is sent                                  0.04s
  ✓ the default is on in local and off elsewhere                         0.02s
  ✓ if the flag cannot be read, non-exempt mail is not sent and the fai… 0.05s
  ⨯ the sign-in exemption cannot be forged by a header, a subject or a…  0.04s
  ✓ feature:set reads back, records flag.changed, and --dry-run changes… 0.02s
  ✓ feature:set refuses an unknown flag, a bad state, --company on a gl… 0.02s
  ✓ every flag in code is in docs/feature-flags.md and the reverse       0.01s
  ✓ a worker sees a flag change between two jobs                         0.01s
   FAILED  Tests\Feature\Platform\FeatureFlagsTest > the sign-in exemption c…
  Failed asserting that two arrays are identical.
  at tests/Feature/Platform/FeatureFlagsTest.php:166
  Tests:    1 failed, 9 passed (43 assertions)
exit=1
```

Restored: `git checkout -- api/app/Support/Mail/OutboundMailGate.php`; `git diff --stat` afterwards: (empty)

## C2b — The exempting header is stripped before sending

Mutation (`git diff`):

```diff
diff --git a/api/app/Support/Mail/OutboundMailGate.php b/api/app/Support/Mail/OutboundMailGate.php
index 521c11f..cf364b2 100644
--- a/api/app/Support/Mail/OutboundMailGate.php
+++ b/api/app/Support/Mail/OutboundMailGate.php
@@ -24,7 +24,6 @@ public function __construct(private readonly Flags $flags) {}
     public function handle(MessageSending $event): bool
     {
         $exempt = self::isExempt($event);
-        $event->message->getHeaders()->remove(self::HEADER);
 
         if ($exempt || $this->flags->mailOutbound()) {
             return true;
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Platform/FeatureFlagsTest.php
   FAIL  Tests\Feature\Platform\FeatureFlagsTest
  ✓ with mail.outbound off no invitation mail is sent, and the suppress… 0.37s
  ⨯ with mail.outbound off a sign-in code is still sent, and the exempt… 0.02s
  ✓ with mail.outbound on, mail is sent                                  0.04s
  ✓ the default is on in local and off elsewhere                         0.02s
  ✓ if the flag cannot be read, non-exempt mail is not sent and the fai… 0.05s
  ✓ the sign-in exemption cannot be forged by a header, a subject or a…  0.04s
  ✓ feature:set reads back, records flag.changed, and --dry-run changes… 0.02s
  ✓ feature:set refuses an unknown flag, a bad state, --company on a gl… 0.02s
  ✓ every flag in code is in docs/feature-flags.md and the reverse       0.01s
  ✓ a worker sees a flag change between two jobs                         0.01s
   FAILED  Tests\Feature\Platform\FeatureFlagsTest > with mail.outbound off…
  Failed asserting that true is false.
  at tests/Feature/Platform/FeatureFlagsTest.php:115
  Tests:    1 failed, 9 passed (42 assertions)
exit=1
```

Restored: `git checkout -- api/app/Support/Mail/OutboundMailGate.php`; `git diff --stat` afterwards: (empty)

## C5a — Every scheduled command runs on one server

Mutation (`git diff`):

```diff
diff --git a/api/routes/console.php b/api/routes/console.php
index a131e49..5a24c47 100644
--- a/api/routes/console.php
+++ b/api/routes/console.php
@@ -8,7 +8,7 @@
 | task twice (C5). Each command has --dry-run and logs its counts.
 */
 
-Schedule::command('scheduler:heartbeat')->everyMinute()->onOneServer()->withoutOverlapping();
+Schedule::command('scheduler:heartbeat')->everyMinute()->withoutOverlapping();
 Schedule::command('files:prune --limit=5000')->dailyAt('03:10')->onOneServer()->withoutOverlapping();
 Schedule::command('auth:prune')->dailyAt('03:20')->onOneServer()->withoutOverlapping();
 Schedule::command('notifications:prune')->dailyAt('03:30')->onOneServer()->withoutOverlapping();
```

```
$ cd api && php vendor/bin/pest --colors=never tests/Feature/Platform/SchedulerTest.php
   FAIL  Tests\Feature\Platform\SchedulerTest
  ⨯ the schedule runs the prune commands daily and the heartbeat every…  0.33s
  ✓ auth:prune removes only expired codes and tokens past retention; --… 0.04s
  ✓ a job that fails all its tries is kept in failed_jobs, and jobs:pru… 0.02s
  ✓ the Horizon dashboard does not exist, even locally                   0.02s
  ✓ jobs run on their queues: login code critical, invitation default,…  0.01s
  ✓ scheduler:heartbeat counts one run per minute and --show reports th… 0.01s
   FAILED  Tests\Feature\Platform\SchedulerTest > the schedule runs the prun…
  Failed asserting that two arrays are identical.
  at tests/Feature/Platform/SchedulerTest.php:38
  Tests:    1 failed, 5 passed (27 assertions)
exit=1
```

Restored: `git checkout -- api/routes/console.php`; `git diff --stat` afterwards: (empty)

## BR21 — The activity page loads on a direct page load (found by e2e in S7)

Mutation (`git diff`):

```diff
diff --git a/web/src/shared/activity/CompanyActivityPage.vue b/web/src/shared/activity/CompanyActivityPage.vue
index 158b631..56e0c9f 100644
--- a/web/src/shared/activity/CompanyActivityPage.vue
+++ b/web/src/shared/activity/CompanyActivityPage.vue
@@ -75,7 +75,7 @@ watch(
     void load()
     void loadPeople()
   },
-  { immediate: true },
+  { immediate: false },
 )
 watch([event, actor], () => void load())
 watch(
```

```
$ cd web && npx vitest run --reporter=dot src/shared/activity/ActivityPages.spec.ts
 Test Files  1 failed (1)
      Tests  1 failed | 5 passed (6)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/shared/activity/ActivityPages.spec.ts > CompanyActivityPage > shows sentences, filters by event and person, and loads more
Error: Unable to get [data-test="activity-list"] within: <div data-v-f0d1b0af="" class="page">
exit=1
```

Restored: `git checkout -- web/src/shared/activity/CompanyActivityPage.vue`; `git diff --stat` afterwards: (empty)


## C5b — two scheduler containers (image)

### Only `onOneServer` removed: not caught

```
$ git diff -- api/routes/console.php
diff --git a/api/routes/console.php b/api/routes/console.php
index a131e49..5a24c47 100644
--- a/api/routes/console.php
+++ b/api/routes/console.php
@@ -8,7 +8,7 @@
 | task twice (C5). Each command has --dry-run and logs its counts.
 */
 
-Schedule::command('scheduler:heartbeat')->everyMinute()->onOneServer()->withoutOverlapping();
+Schedule::command('scheduler:heartbeat')->everyMinute()->withoutOverlapping();
 Schedule::command('files:prune --limit=5000')->dailyAt('03:10')->onOneServer()->withoutOverlapping();
 Schedule::command('auth:prune')->dailyAt('03:20')->onOneServer()->withoutOverlapping();
 Schedule::command('notifications:prune')->dailyAt('03:30')->onOneServer()->withoutOverlapping();
$ docker build -t prodmee-api:br-c5 api/
sha256:158e1d7c6f2c23149e18c3f5bd9e94144d5fb19f8e3ac92eecd054900bc58666
exit=0
$ scripts/smoke-image.sh prodmee-api:br-c5
PASS  4. GET /api/v1/health with Redis down -> 503 {"data":{"status":"failing","checks":{"database":"ok","redis":"failing","storage":"ok"}}}
PASS  4. docker logs: [2026-11-13 11:44:09] production.WARNING: Health check failed {"check":"redis","exception":"RedisException","message":"Network is unreachable"} 
PASS  5d. two scheduler containers, one run per minute: {"202611131143":0,"202611131144":0,"202611131145":1}
== Image smoke test passed.
exit=
Restored; git diff --stat:
```

(`exit=` is empty: the pipeline's status was not captured. The script printed "Image smoke test
passed".)

### Both `onOneServer` and `withoutOverlapping` removed: caught

```
$ git diff -- api/routes/console.php
-Schedule::command('scheduler:heartbeat')->everyMinute()->onOneServer()->withoutOverlapping();
+Schedule::command('scheduler:heartbeat')->everyMinute();
$ docker build -t prodmee-api:br-c5 api/
sha256:7d61878ac5124f9bcc5cfa56ec1a6f8b0af05d2e0594660daf0e193e232de8e1
$ scripts/smoke-image.sh prodmee-api:br-c5
FAIL  5d. a task ran more than once in a minute with two schedulers: {"202611131144":0,"202611131145":1,"202611131146":2}
exit=1
Restored; git diff --stat:
```

## W6a — A used code is recorded (walk fix): the old behaviour restored

Found in Pedram's walk. The mutation puts back the old line, so a no-live-code attempt is always
`no_code` and never recorded. Both the new API test and the e2e step must fail.

```
$ git diff -- api/app/Domain/Identity/Actions/AttemptLogin.php
diff --git a/api/app/Domain/Identity/Actions/AttemptLogin.php b/api/app/Domain/Identity/Actions/AttemptLogin.php
index 7c8f8b5..ac3f82c 100644
--- a/api/app/Domain/Identity/Actions/AttemptLogin.php
+++ b/api/app/Domain/Identity/Actions/AttemptLogin.php
@@ -41,7 +41,7 @@ public function __invoke(string $email, string $code): array
             // consumed by a sign-in that then failed), the person sees a refused code: record it
             // (walk W6, ruling of 2026-11-13). With no recent code nothing is recorded, so nobody
             // can write to someone's history without first sending them a code (inventory I1).
-            $this->fail($this->hadRecentCode($email) ? 'code_not_valid' : 'no_code', $email);
+            $this->fail('no_code', $email);
         }
 
         // Count the attempt and check the limit in ONE statement, before comparing the code.

$ cd api && php vendor/bin/pest --colors=never tests/Feature/Activity/EventsTest.php
  ✓ signing in records auth.signed_in; a wrong code records auth.sign_i… 0.46s  
  ⨯ every refused sign-in leaves its record in the database after the 4… 0.05s  
  ✓ the fifth wrong code records auth.locked                             0.06s  
  ✓ signing out, disabling an account, creating a company each record t… 0.10s  
  ✓ settings changes record the changed fields only; logo set and remov… 0.10s  
  ✓ invite, resend, revoke and accept are recorded with the right actor  0.11s  
  ✓ role changes record from and to; disable and enable are recorded     0.09s  
  ✓ if the record cannot be written, the change itself rolls back (acti… 0.03s  
  ✓ a refused change under the last-owner guard records nothing          0.06s  
  ✓ a profile save records profile.visibility_changed only when visibil… 0.06s  
   FAILED  Tests\Feature\Activity\EventsTest > every refused sign-in leaves…    
  Failed asserting that two arrays are identical.
  -    1 => Array &2 [
  -        'reason' => 'code_not_valid',
  -    ],
  at tests/Feature/Activity/EventsTest.php:106
  Tests:    1 failed, 9 passed (51 assertions)
exit=

$ cd web && npm run e2e -- notifications-activity --project=desktop
  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (179ms)
  ✓  2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (2.0s)
  ✓  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (1.6s)
  ✓  4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (943ms)
  ✘  5 [desktop] › e2e/notifications-activity.spec.ts:31:1 › notifications, notification settings, sign-in history and company activity (13.2s)
    Error: expect(locator).toHaveCount(expected) failed
    Locator:  getByTestId('sign-in-auth.sign_in_failed')
    Expected: 2
    Received: 1
      - Expect "toHaveCount" getByTestId('sign-in-auth.sign_in_failed') with timeout 10000ms
      - waiting for getByTestId('sign-in-auth.sign_in_failed')
      100 |   const failed = theirs.getByTestId('sign-in-auth.sign_in_failed')
    > 101 |   await expect(failed).toHaveCount(2)
      102 |   await expect(failed.nth(0)).toContainText(es ? 'Código ya no válido' : 'Code no longer valid')
      103 |   await expect(failed.nth(1)).toContainText(es ? 'Código incorrecto' : 'Wrong code')
    test-results/runs/2026-11-13T17-28-03-374Z/artifacts/notifications-activity-not-7b67d-istory-and-company-activity-desktop/test-failed-2.png
    test-results/runs/2026-11-13T17-28-03-374Z/artifacts/notifications-activity-not-7b67d-istory-and-company-activity-desktop/test-failed-1.png
    Error Context: test-results/runs/2026-11-13T17-28-03-374Z/artifacts/notifications-activity-not-7b67d-istory-and-company-activity-desktop/error-context.md
  1 failed
  4 passed (24.1s)
exit=1
Restored: git checkout -- api/app/Domain/Identity/Actions/AttemptLogin.php; git diff --stat afterwards:
```

The Pest block's `exit=` is empty because the status was lost in the subshell. Its output reads
`Tests: 1 failed, 9 passed`.

## W6b — A failure's record survives the failure (the suspected cause)

The mutation writes the failure record inside a transaction that the refusal then rolls back:
the cause suspected in walk F1, which the code did not have. The new API test must fail.

```
$ git diff -- api/app/Domain/Identity/Actions/AttemptLogin.php
diff --git a/api/app/Domain/Identity/Actions/AttemptLogin.php b/api/app/Domain/Identity/Actions/AttemptLogin.php
index 7c8f8b5..18b0993 100644
--- a/api/app/Domain/Identity/Actions/AttemptLogin.php
+++ b/api/app/Domain/Identity/Actions/AttemptLogin.php
@@ -137,7 +137,10 @@ private function fail(string $reason, string $email): never
         // Recorded only when a code was issued to an account (inventory I1, W6 ruling): an unknown
         // email, a request with no recent code, or an already locked code leaves no activity row.
         if (in_array($reason, ['wrong_code', 'expired', 'already_used', 'code_not_valid'], true)) {
-            $this->recordForAccount($email, ActivityEvent::SignInFailed, ['reason' => $reason]);
+            DB::transaction(function () use ($email, $reason): void {
+                $this->recordForAccount($email, ActivityEvent::SignInFailed, ['reason' => $reason]);
+                throw new InvalidLoginCode($reason);
+            });
         }
 
         throw new InvalidLoginCode($reason);

$ cd api && php vendor/bin/pest --colors=never tests/Feature/Activity/EventsTest.php --filter="every refused sign-in"
  ⨯ every refused sign-in leaves its record in the database after the 4… 0.38s  
   FAILED  Tests\Feature\Activity\EventsTest > every refused sign-in leaves…    
  Failed asserting that two arrays are identical.
  -    0 => Array &1 [
  -        'reason' => 'wrong_code',
  -    ],
  at tests/Feature/Activity/EventsTest.php:99
  Tests:    1 failed (3 assertions)
exit=1
Restored: git checkout -- api/app/Domain/Identity/Actions/AttemptLogin.php; git diff --stat afterwards:
```
