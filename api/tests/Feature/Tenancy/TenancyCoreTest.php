<?php

use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\Models\CompanySettings;
use App\Domain\Tenancy\Models\Invitation;
use App\Domain\Tenancy\Models\Membership;
use App\Support\Tenancy\CompanyMismatch;
use App\Support\Tenancy\CurrentCompany;
use App\Support\Tenancy\NoCurrentCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\getJson;

/*
| The fail-closed scope and the creating/updating hooks (P1-02, D3; tenancy.md contract 2).
*/

test('a query on a company-owned model with no current company throws NoCurrentCompany', function (string $model) {
    /** @var class-string<Model> $model */
    expect(app(CurrentCompany::class)->id())->toBeNull();

    $model::query()->count();
})->with([Membership::class, Invitation::class, CompanySettings::class])->throws(NoCurrentCompany::class);

test('a query inside a company returns only that company\'s rows', function () {
    $a = makeCompany();
    $b = makeCompany();
    $inA = memberOf($a);
    $inB = memberOf($b);

    $ids = inCompany($a, fn () => Membership::query()->pluck('user_id')->all());

    expect($ids)->toBe([$inA->id]);
    expect($ids)->not->toContain($inB->id);
    expect(inCompany($b, fn () => CompanySettings::query()->count()))->toBe(1);
});

test('creating a row fills company_id from the current company', function () {
    $a = makeCompany();
    $user = User::factory()->create();

    $membership = inCompany($a, fn () => Membership::query()->create(['user_id' => $user->id, 'role' => 'member']));

    expect($membership->company_id)->toBe($a->id);
});

test('creating a row with another company\'s id throws CompanyMismatch', function () {
    $a = makeCompany();
    $b = makeCompany();
    $user = User::factory()->create();

    inCompany($a, fn () => Membership::query()->create(['company_id' => $b->id, 'user_id' => $user->id, 'role' => 'member']));
})->throws(CompanyMismatch::class);

test('creating a row with no current company throws NoCurrentCompany', function () {
    $user = User::factory()->create();

    Membership::query()->create(['user_id' => $user->id, 'role' => 'member']);
})->throws(NoCurrentCompany::class);

test('changing company_id on an existing row is refused', function () {
    $a = makeCompany();
    $b = makeCompany();
    memberOf($a);

    inCompany($a, function () use ($b) {
        $membership = Membership::query()->firstOrFail();
        $membership->company_id = $b->id;
        $membership->save();
    });
})->throws(CompanyMismatch::class);

test('runAs restores the previous company after the callback, also when it throws', function () {
    $a = makeCompany();
    $b = makeCompany();
    $current = app(CurrentCompany::class);

    inCompany($a, function () use ($current, $a, $b) {
        expect($current->id())->toBe($a->id);
        $current->runAs($b->id, fn () => expect($current->id())->toBe($b->id));
        expect($current->id())->toBe($a->id);

        try {
            $current->runAs($b->id, fn () => throw new RuntimeException('boom'));
        } catch (RuntimeException) {
        }
        expect($current->id())->toBe($a->id);

        $current->runAs(null, fn () => expect($current->id())->toBeNull());
    });

    expect($current->id())->toBeNull();
});

test('the current company is empty after a request completes', function () {
    Route::middleware(['api', 'auth:sanctum', 'company'])->get('/api/v1/_probe/current', fn (CurrentCompany $c) => ['data' => $c->id()]);
    $a = makeCompany();
    $user = memberOf($a);

    getJson('/api/v1/_probe/current', actingInCompany($user, $a))->assertOk()->assertJsonPath('data', $a->id);

    expect(app(CurrentCompany::class)->id())->toBeNull();
});
