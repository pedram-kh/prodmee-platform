<?php

use App\Domain\Slate\Models\Event;
use App\Support\Tenancy\CompanyMismatch;
use App\Support\Tenancy\CurrentCompany;

/*
| Setter S9, `CurrentCompany::asFeedReader` (CH-010 T6; tenancy.md S9): one feed read in the link's
| company as its person (their role now), with every write refused. Restored after, also on an
| exception; nothing nests in it, and it cannot start inside S7 or S8.
*/

test('S9 enters the company as the person, read-only, and restores the previous state after', function () {
    $acme = makeCompany();
    $mia = memberOf($acme);
    $current = app(CurrentCompany::class);

    $seen = $current->asFeedReader($acme->id, $mia->id, 'member', fn () => [$current->id(), $current->role(), $current->userId(), $current->membershipId(), $current->readOnly()]);
    try {
        $current->asFeedReader($acme->id, $mia->id, 'member', fn () => throw new RuntimeException('boom'));
    } catch (RuntimeException) {
    }

    expect($seen)->toBe([$acme->id, 'member', $mia->id, null, true])
        ->and([$current->id(), $current->role(), $current->userId(), $current->readOnly()])->toBe([null, null, null, false]);
});

test('every write is refused inside S9', function () {
    $acme = makeCompany();
    $mia = memberOf($acme);
    $event = makeEvent($acme, ['title' => 'Kept', 'creator' => $mia]);
    $current = app(CurrentCompany::class);

    foreach ([
        fn () => Event::query()->create(['title' => 'X', 'all_day' => true, 'starts_on' => '2027-03-10']),
        fn () => Event::query()->whereKey($event->id)->update(['title' => 'Changed']),
        fn () => Event::query()->whereKey($event->id)->delete(),
    ] as $write) {
        expect(function () use ($current, $acme, $mia, $write): void {
            $current->asFeedReader($acme->id, $mia->id, 'member', fn () => $write());
        })->toThrow(CompanyMismatch::class);
    }
    expect(inCompany($acme, fn () => Event::query()->pluck('title')->all()))->toBe(['Kept']);
});

test('S9 is for an owner, admin or member only; nothing nests in it; it cannot start inside S8', function () {
    $acme = makeCompany();
    $mia = memberOf($acme);
    $current = app(CurrentCompany::class);

    expect(function () use ($current, $acme, $mia): void {
        $current->asFeedReader($acme->id, $mia->id, 'external', fn () => null);
    })->toThrow(CompanyMismatch::class);
    expect(function () use ($current, $acme, $mia): void {
        $current->asFeedReader($acme->id, $mia->id, 'member', fn () => $current->runAs($acme->id, fn () => null));
    })->toThrow(LogicException::class);
    expect(function () use ($current, $acme, $mia): void {
        $current->asFeedReader($acme->id, $mia->id, 'member', fn () => $current->asFeedReader($acme->id, $mia->id, 'member', fn () => null));
    })->toThrow(LogicException::class);
    expect(function () use ($current, $acme, $mia): void {
        $current->asFeedReader($acme->id, $mia->id, 'member', fn () => $current->asPublicReader($acme->id, fn () => null));
    })->toThrow(LogicException::class);
    expect(function () use ($current, $acme, $mia): void {
        $current->asPublicReader($acme->id, fn () => $current->asFeedReader($acme->id, $mia->id, 'member', fn () => null));
    })->toThrow(LogicException::class);
});
