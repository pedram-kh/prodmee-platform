<?php

use App\Domain\Content\Models\StoryAccessRequest;
use App\Domain\Content\Services\WriterRequests;

/*
| Tenancy X2 (P4 run 2): a writer reads access requests of any company only on their own stories,
| and only the count of interested companies (never which). Another writer's request is never
| listed, answered or counted.
*/

test('another writer cannot list, answer or count a request on my story', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    asCall('POST', "/content/stories/{$story->id}/requests", $h, ['acknowledged' => true])->assertCreated();
    $reqId = inCompany($acme, fn () => StoryAccessRequest::query()->sole()->id);
    $intruder = makeWriter('Intrusa');
    $ih = writerHeaders($intruder);

    asCall('GET', "/me/stories/{$story->id}/requests", $ih)->assertNotFound();
    foreach (['grant', 'decline', 'revoke'] as $answer) {
        asCall('POST', "/me/requests/{$reqId}/{$answer}", $ih)->assertNotFound();
    }
    asCall('GET', '/me/content/counts', $ih)->assertJsonPath('data.requests', 0);
    expect(inCompany($acme, fn () => StoryAccessRequest::query()->sole()->status->value))->toBe('pending')
        ->and(app(WriterRequests::class)->interest($intruder, [$story->id]))->toBe([])
        ->and(app(WriterRequests::class)->lock($intruder, $reqId))->toBeNull();
});

test('the writer sees how many companies are interested, never which', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $north = makeCompany(['name' => 'Northlight']);
    makeOfferVia($story, $h);
    asCall('POST', "/content/stories/{$story->id}/requests", actingInCompany(memberOf($north), $north), ['acknowledged' => true])->assertCreated();

    $story2 = asCall('GET', "/me/stories/{$story->id}", writerHeaders($writer))->assertOk();
    expect($story2->json('data.interest'))->toBe(2)
        ->and($list = bodyText(asCall('GET', '/me/stories', writerHeaders($writer))))->not->toContain('Northlight')
        ->and($list)->not->toContain('Acme');
});
