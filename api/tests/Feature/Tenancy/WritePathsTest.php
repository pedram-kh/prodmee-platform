<?php

use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Invitation;
use App\Domain\Tenancy\Models\Membership;
use App\Support\Tenancy\CompanyMismatch;
use App\Support\Tenancy\NoCurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
| Review F1: a model hook is not a wall. Bulk writes, builder updates and quiet saves on a
| company-owned model go through CompanyBuilder (tenancy.md contract 6).
*/

/** @return array<string, mixed> An invitation row for the given company (null = no company_id). */
function invitationRow(?string $companyId, string $email = 'row@example.test'): array
{
    $row = [
        'id' => (string) Str::uuid7(),
        'email' => $email,
        'role' => 'member',
        'expires_at' => now()->addDays(14),
        'created_at' => now(),
        'updated_at' => now(),
    ];

    return $companyId === null ? $row : $row + ['company_id' => $companyId];
}

/**
 * Each bulk insert path, given one row.
 *
 * @param  array<string, mixed>  $row
 */
function bulkWrite(string $method, array $row): mixed
{
    $query = Invitation::query();

    return match ($method) {
        'insert (one row)' => $query->insert($row),
        'insert (list)' => $query->insert([$row]),
        'insertOrIgnore' => $query->insertOrIgnore([$row]),
        'insertGetId' => $query->insertGetId($row),
        'insertOrIgnoreReturning' => $query->insertOrIgnoreReturning([$row], ['id']),
        'upsert' => $query->upsert([$row], ['id'], ['role']),
        'fillAndInsert' => $query->fillAndInsert([$row]),
        'fillAndInsertOrIgnore' => $query->fillAndInsertOrIgnore([$row]),
        default => throw new LogicException($method),
    };
}

/** @return array{0: Company, 1: Company} */
function companiesAB(): array
{
    return [makeCompany(['name' => 'A']), makeCompany(['name' => 'B'])];
}

dataset('bulk writes', ['insert (one row)', 'insert (list)', 'insertOrIgnore', 'insertGetId', 'insertOrIgnoreReturning', 'upsert', 'fillAndInsert', 'fillAndInsertOrIgnore']);

test('a bulk write with another company\'s id is refused and writes nothing', function (string $method) {
    [$a, $b] = companiesAB();

    try {
        inCompany($a, fn () => bulkWrite($method, invitationRow($b->id)));
        throw new LogicException('expected CompanyMismatch');
    } catch (CompanyMismatch) {
    }

    expect(DB::table('invitations')->count())->toBe(0);
})->with('bulk writes');

test('a bulk write with no current company throws and writes nothing', function (string $method) {
    [, $b] = companiesAB();

    expect(fn () => bulkWrite($method, invitationRow($b->id)))->toThrow(NoCurrentCompany::class);
    expect(DB::table('invitations')->count())->toBe(0);
})->with('bulk writes');

test('a bulk insert without company_id is filled with the current company', function () {
    [$a] = companiesAB();

    inCompany($a, fn () => Invitation::query()->insert([invitationRow(null, 'one@example.test'), invitationRow(null, 'two@example.test')]));

    expect(DB::table('invitations')->pluck('company_id')->unique()->all())->toBe([$a->id]);
});

test('a bulk insert with the current company\'s own id is accepted', function () {
    [$a] = companiesAB();

    inCompany($a, fn () => Invitation::query()->insert(invitationRow($a->id)));

    expect(DB::table('invitations')->value('company_id'))->toBe($a->id);
});

test('write paths whose rows cannot be checked are refused', function (string $method) {
    [$a, $b] = companiesAB();

    inCompany($a, fn () => match ($method) {
        'insertUsing' => Invitation::query()->insertUsing(['id', 'company_id', 'email', 'role', 'expires_at'], DB::query()->selectRaw('?, ?, ?, ?, now()', [(string) Str::uuid7(), $b->id, 'x@example.test', 'member'])),
        'insertOrIgnoreUsing' => Invitation::query()->insertOrIgnoreUsing(['id', 'company_id', 'email', 'role', 'expires_at'], DB::query()->selectRaw('?, ?, ?, ?, now()', [(string) Str::uuid7(), $b->id, 'x@example.test', 'member'])),
        'updateOrInsert' => Invitation::query()->updateOrInsert(['email' => 'x@example.test'], invitationRow($b->id, 'x@example.test')),
        'updateFrom' => Invitation::query()->updateFrom(['role' => 'admin']),
        default => throw new LogicException($method),
    });
})->with(['insertUsing', 'insertOrIgnoreUsing', 'updateOrInsert', 'updateFrom'])->throws(CompanyMismatch::class);

test('a builder update that sets company_id is refused and changes nothing', function (string $column) {
    [$a, $b] = companiesAB();
    memberOf($a);

    try {
        inCompany($a, fn () => Membership::query()->update([$column => $b->id]));
        throw new LogicException('expected CompanyMismatch');
    } catch (CompanyMismatch) {
    }

    expect(DB::table('company_user')->pluck('company_id')->all())->toBe([$a->id]);
})->with(['company_id', 'company_user.company_id']);

test('increment, decrement and their Each forms refuse company_id in their extra columns', function (string $method) {
    [$a, $b] = companiesAB();
    inCompany($a, fn () => Invitation::query()->insert(invitationRow(null)));

    try {
        inCompany($a, fn () => match ($method) {
            'increment' => Invitation::query()->increment('send_count', 1, ['company_id' => $b->id]),
            'decrement' => Invitation::query()->decrement('send_count', 1, ['company_id' => $b->id]),
            'incrementEach' => Invitation::query()->incrementEach(['send_count' => 1], ['company_id' => $b->id]),
            'decrementEach' => Invitation::query()->decrementEach(['send_count' => 1], ['company_id' => $b->id]),
            default => throw new LogicException($method),
        });
        throw new LogicException('expected CompanyMismatch');
    } catch (CompanyMismatch) {
    }

    expect(DB::table('invitations')->value('company_id'))->toBe($a->id);
})->with(['increment', 'decrement', 'incrementEach', 'decrementEach']);

test('an upsert may not update company_id', function () {
    [$a] = companiesAB();

    inCompany($a, fn () => Invitation::query()->upsert([invitationRow(null)], ['id'], ['company_id', 'role']));
})->throws(CompanyMismatch::class);

test('a quiet save cannot move a row to another company, though it fires no events', function () {
    [$a, $b] = companiesAB();
    memberOf($a);

    try {
        inCompany($a, function () use ($b) {
            $membership = Membership::query()->firstOrFail();
            $membership->company_id = $b->id;
            $membership->saveQuietly();
        });
        throw new LogicException('expected CompanyMismatch');
    } catch (CompanyMismatch) {
    }

    expect(DB::table('company_user')->value('company_id'))->toBe($a->id);
});

test('a quiet create cannot write into another company, though it fires no events', function () {
    [$a, $b] = companiesAB();
    $user = User::factory()->create();

    try {
        inCompany($a, fn () => Membership::query()->createQuietly(['company_id' => $b->id, 'user_id' => $user->id, 'role' => 'member']));
        throw new LogicException('expected CompanyMismatch');
    } catch (CompanyMismatch) {
    }

    expect(DB::table('company_user')->count())->toBe(0);
});
