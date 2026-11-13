<?php

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\AccountActivity;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Platform\Models\PlatformActivity;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Support\Tenancy\NoCurrentCompany;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
| The activity core (P1-05 S1, D2, P1 = A): append-only in the database and in code; one recorder;
| properties checked per event.
*/

function activity(): Activity
{
    return app(Activity::class);
}

/** Runs one statement in a savepoint and returns its SQLSTATE, or 'ok'. */
function sqlState(string $sql): string
{
    try {
        DB::transaction(fn () => DB::statement($sql));

        return 'ok';
    } catch (QueryException $e) {
        return (string) $e->getCode();
    }
}

test('the database refuses UPDATE, DELETE and TRUNCATE on every activity table', function () {
    $user = User::factory()->create();
    $company = makeCompany();
    activity()->account(ActivityEvent::SignedIn, $user->id, $user->id);
    inCompany($company, fn () => activity()->company(ActivityEvent::MemberDisabled, $user->id, 'membership', $user->id));
    activity()->platform(ActivityEvent::FlagChanged, null, 'flag', null, ['flag' => 'mail.outbound', 'from' => false, 'to' => true]);

    foreach (['company_activity', 'account_activity', 'platform_activity'] as $table) {
        expect(sqlState("update {$table} set event = 'x'"))->toBe('42501', "$table update")
            ->and(sqlState("delete from {$table}"))->toBe('42501', "$table delete")
            ->and(sqlState("truncate {$table}"))->toBe('42501', "$table truncate")
            ->and(DB::table($table)->count())->toBe(1, "$table row kept");
    }
    // The local role is a superuser: the triggers bind it (inventory I2).
    $role = (array) DB::selectOne('select usesuper from pg_user where usename = current_user');
    expect($role['usesuper'] ?? null)->toBeTrue();
});

test('activity models refuse update and delete before any SQL', function () {
    $user = User::factory()->create();
    activity()->account(ActivityEvent::SignedIn, $user->id, $user->id);
    $row = AccountActivity::query()->firstOrFail();

    DB::enableQueryLog();
    expect(fn () => $row->forceFill(['event' => 'auth.signed_out'])->save())->toThrow(LogicException::class)
        ->and(fn () => $row->delete())->toThrow(LogicException::class)
        ->and(DB::getQueryLog())->toBe([]);
});

test('the recorder refuses properties outside the event\'s rules', function (ActivityEvent $event, array $properties) {
    /** @var array<string, mixed> $properties */
    $user = User::factory()->create();

    expect(fn () => activity()->account($event, $user->id, $user->id, $properties))->toThrow(InvalidArgumentException::class);
    expect(AccountActivity::query()->count())->toBe(0);
})->with([
    'a name' => [ActivityEvent::SignedIn, ['name' => 'Ana García']],
    'an email in a known key' => [ActivityEvent::SignInFailed, ['reason' => 'ana@example.test']],
    'free text' => [ActivityEvent::ProfileVisibilityChanged, ['from' => 'private', 'to' => 'everyone, really']],
    'an unknown key' => [ActivityEvent::AccountDisabled, ['tokens_revoked' => 2, 'note' => 'x']],
    'a wrong type' => [ActivityEvent::AccountDisabled, ['tokens_revoked' => '2']],
]);

test('an event goes only to its own table', function () {
    $user = User::factory()->create();

    expect(fn () => activity()->account(ActivityEvent::MemberDisabled, $user->id, $user->id))->toThrow(InvalidArgumentException::class)
        ->and(fn () => activity()->platform(ActivityEvent::SignedIn, $user->id))->toThrow(InvalidArgumentException::class)
        // Company activity without a current company fails closed.
        ->and(fn () => activity()->company(ActivityEvent::MemberDisabled, $user->id))->toThrow(NoCurrentCompany::class);
});

test('a failed change records nothing; a committed change records exactly one row', function () {
    $user = User::factory()->create();

    try {
        DB::transaction(function () use ($user) {
            activity()->account(ActivityEvent::SignedIn, $user->id, $user->id);
            throw new RuntimeException('the change failed');
        });
    } catch (RuntimeException) {
    }
    expect(AccountActivity::query()->count())->toBe(0);

    DB::transaction(fn () => activity()->account(ActivityEvent::SignedIn, $user->id, $user->id));
    expect(AccountActivity::query()->count())->toBe(1);
});

test('company activity is behind the company scope: another company\'s rows are invisible', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $user = User::factory()->create();
    inCompany($acme, fn () => activity()->company(ActivityEvent::MemberDisabled, $user->id, 'membership', $user->id));

    expect(inCompany($beta, fn () => CompanyActivity::query()->count()))->toBe(0)
        ->and(inCompany($acme, fn () => CompanyActivity::query()->count()))->toBe(1)
        ->and(fn () => CompanyActivity::query()->count())->toThrow(NoCurrentCompany::class)
        ->and(PlatformActivity::query()->count())->toBe(0);
});
