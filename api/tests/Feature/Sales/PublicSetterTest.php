<?php

use App\Domain\Slate\Models\Buyer;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\PublicPages;
use App\Domain\Tenancy\Models\Company;
use App\Support\Tenancy\CompanyMismatch;
use App\Support\Tenancy\CurrentCompany;
use App\Support\Tenancy\PartnerGrant;

/*
| Setter S8, `CurrentCompany::asPublicReader` (P2-04, DA-T4; tenancy.md S8): a public page's read
| inside the owner company, with no person, role 'public', and every write refused. Restored after,
| also on an exception; nothing nests in it.
*/

test('S8 enters the owner company as "public", with no person, and restores the previous state after', function () {
    $acme = makeCompany();
    $current = app(CurrentCompany::class);

    $seen = app(PublicPages::class)->within($acme->id, fn () => [$current->id(), $current->role(), $current->userId(), $current->membershipId(), $current->readOnly()]);
    try {
        app(PublicPages::class)->within($acme->id, fn () => throw new RuntimeException('boom'));
    } catch (RuntimeException) {
    }

    expect($seen)->toBe([$acme->id, 'public', null, null, true])
        ->and([$current->id(), $current->role(), $current->readOnly()])->toBe([null, null, false]);
});

test('S8 reads the owner company\'s rows only', function () {
    $acme = makeCompany();
    makeProject($acme, ['title' => 'Mine']);
    makeProject(makeCompany(), ['title' => 'Theirs']);

    expect(app(PublicPages::class)->within($acme->id, fn () => Project::query()->pluck('title')->all()))->toBe(['Mine']);
});

test('every write is refused inside S8: create, save, update, increment, delete, soft and force delete, insert', function (Closure $write) {
    $acme = makeCompany();
    $buyer = makeBuyer($acme, ['platform' => 'Netflix']);

    expect(fn () => app(PublicPages::class)->within($acme->id, fn () => $write($buyer)))->toThrow(CompanyMismatch::class);
    expect(inCompany($acme, fn () => Buyer::query()->withTrashed()->pluck('platform')->all()))->toBe(['Netflix']);
})->with([
    'create' => [fn () => Buyer::query()->create(['platform' => 'HBO'])],
    'save' => [function (Buyer $b) {
        $b->platform = 'Changed';
        $b->save();
    }],
    'update' => [fn () => Buyer::query()->update(['platform' => 'Changed'])],
    'increment' => [fn () => Buyer::query()->increment('platform')],
    'soft delete' => [fn (Buyer $b) => $b->delete()],
    'force delete' => [fn (Buyer $b) => $b->forceDelete()],
    'query delete' => [fn () => Buyer::query()->delete()],
    'insert' => [fn () => Buyer::query()->insert(['id' => (string) Str::uuid7(), 'platform' => 'X', 'created_at' => now(), 'updated_at' => now()])],
]);

test('nothing nests inside S8, and S8 cannot start inside S7', function () {
    $acme = makeCompany();
    $current = app(CurrentCompany::class);
    $pages = app(PublicPages::class);

    $partner = makeCompany();
    expect(function () use ($pages, $current, $acme): void {
        $pages->within($acme->id, fn () => $current->runAs($acme->id, fn () => null));
    })->toThrow(LogicException::class);
    expect(function () use ($pages, $acme): void {
        $pages->within($acme->id, fn () => $pages->within($acme->id, fn () => null));
    })->toThrow(LogicException::class);
    expect(function () use ($pages, $current, $acme, $partner): void {
        $pages->within($acme->id, fn () => $current->asPartner(new PartnerGrant('g', $acme->id, 'p', $partner->id, 'edit'), fn () => null));
    })->toThrow(LogicException::class);
});
