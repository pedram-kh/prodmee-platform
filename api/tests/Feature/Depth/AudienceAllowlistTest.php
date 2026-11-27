<?php

use App\Domain\Slate\Models\ProjectDocument;
use App\Domain\Slate\Services\ProjectAccess;

/*
| P2-05 walk, review R1: what an audience sees is an allowlist. An audience the code does not know,
| or a collection not listed for an audience, sees nothing (fails closed).
*/

const KNOWN_AUDIENCES = [ProjectAccess::INTERNAL, ProjectAccess::EXTERNAL, ProjectAccess::PARTNER_READ, ProjectAccess::PARTNER_EDIT, ProjectAccess::CLIENT];

it('gives an unknown audience nothing: no document, money, shortlist, video, comments or distribution', function (string $audience) {
    foreach (ProjectDocument::COLLECTIONS as $collection) {
        expect(ProjectAccess::seesDocuments($audience, $collection))->toBeFalse("{$audience} sees {$collection}");
    }
    /** @var array<string, list<string>> $sections */
    $sections = config('prodmee.slate.documents.sections');
    foreach (array_keys($sections) as $section) {
        expect(ProjectAccess::documentCollections($audience, $section))->toBe([]);
    }
    expect(ProjectAccess::seesNotes($audience))->toBeFalse()
        ->and(ProjectAccess::seesBudget($audience))->toBeFalse()
        ->and(ProjectAccess::seesMoney($audience))->toBeFalse()
        ->and(ProjectAccess::seesShortlist($audience))->toBeFalse()
        ->and(ProjectAccess::seesVideo($audience))->toBeFalse()
        ->and(ProjectAccess::seesComments($audience))->toBeFalse()
        ->and(ProjectAccess::seesDistribution($audience))->toBeFalse();
})->with(['partner', 'viewer', 'INTERNAL', 'internal ', '', 'guest']);

it('hides a made-up new collection from every audience until it is listed', function () {
    foreach (KNOWN_AUDIENCES as $audience) {
        expect(ProjectAccess::seesDocuments($audience, 'casting_tapes'))->toBeFalse("{$audience} sees casting_tapes");
    }
});

it('keeps the rulings: internal sees every collection, partners every one but greenlight (P3, P4 = A), an external not budget, contracts, post, delivery or greenlight, a client Pitch deck and Files', function () {
    $all = ProjectDocument::COLLECTIONS;
    $seen = fn (string $audience) => array_values(array_filter($all, fn ($c) => ProjectAccess::seesDocuments($audience, $c)));

    expect($seen(ProjectAccess::INTERNAL))->toBe($all)
        ->and($seen(ProjectAccess::PARTNER_READ))->toBe(array_values(array_diff($all, ['greenlight'])))
        ->and($seen(ProjectAccess::PARTNER_EDIT))->toBe(array_values(array_diff($all, ['greenlight'])))
        ->and($seen(ProjectAccess::EXTERNAL))->toBe(array_values(array_diff($all, ['budget', 'prepro_contracts', 'post', 'delivery', 'greenlight'])))
        ->and($seen(ProjectAccess::CLIENT))->toBe(['pitch_deck', 'general']);
});
