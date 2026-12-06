<?php

use App\Domain\Content\Services\WriterOffers;

/*
| Tenancy X1 (P4 run 2): a writer reads the offers of any company only on their own stories. Another
| writer's offer is never found, listed, answered or counted, whatever id is sent; a producer never
| reaches another company's offer (scope C, 404).
*/

test('another writer\'s offer: not listed, not shown, not answerable (404), not counted', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $id = makeOfferVia($story, $h);
    $intruder = makeWriter('Intrusa');
    $ih = writerHeaders($intruder);

    expect(asCall('GET', '/me/offers', $ih)->assertOk()->json('data'))->toBe([])
        ->and(asCall('GET', "/me/offers?story={$story->id}", $ih)->json('data'))->toBe([]);
    asCall('GET', "/me/offers/{$id}", $ih)->assertNotFound();
    foreach (['counter', 'accept', 'decline'] as $answer) {
        asCall('POST', "/me/offers/{$id}/{$answer}", $ih, ['note' => 'x'])->assertNotFound();
    }
    asCall('GET', '/me/content/counts', $ih)->assertJsonPath('data.offers', 0);
    expect(offerStatus($id, $acme))->toBe('awaiting_writer')
        ->and(app(WriterOffers::class)->find($intruder, $id))->toBeNull()
        ->and(app(WriterOffers::class)->lockOthers($intruder, $story->id, ['awaiting_writer']))->toBe([]);
});

test('the writer reads every company\'s offer on their own story, and nothing else of those companies', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $north = makeCompany(['name' => 'Northlight']);
    makeOfferVia($story, $h);
    makeOfferVia($story, actingInCompany(memberOf($north, 'owner'), $north));
    makeProject($acme, ['title' => 'Secret slate project']);

    $body = bodyText(asCall('GET', '/me/offers', writerHeaders($writer))->assertOk());
    expect(array_column(jsonRows(asCall('GET', '/me/offers', writerHeaders($writer)), 'data'), 'companyName'))->toEqualCanonicalizing(['Acme', 'Northlight'])
        ->and($body)->not->toContain('Secret slate project')
        ->and($body)->not->toContain($owner->email);
});

test('the writer\'s routes ignore X-Company', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $id = makeOfferVia($story, $h);
    $other = makeCompany(['name' => 'Other']);
    asCall('GET', "/me/offers/{$id}", writerHeaders($writer) + ['X-Company' => $other->id])->assertOk()->assertJsonPath('data.companyName', 'Acme');
});
