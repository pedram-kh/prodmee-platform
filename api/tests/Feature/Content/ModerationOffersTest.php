<?php

use App\Domain\Content\Models\Offer;
use App\Domain\Content\Models\OfferMessage;
use App\Domain\Content\Models\Story;

/*
| P4 run 2 (P10, Clearance Q2; tenancy X14, S6, S10): a story's open offers pause when Prodmee
| unpublishes it or its writer withdraws it, and return to the state they had when Prodmee
| republishes it or the writer publishes it again. An offer paused by an exclusive accept elsewhere
| stays paused through both (the lapse is tech debt). A paused offer may always be withdrawn by its
| company. Each company is told.
*/

test('Prodmee\'s unpublish pauses the open offers; its republish returns them to the state they had', function () {
    [$admin] = enrolledAdmin();
    [$ah] = adminHeaders($admin);
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $north = makeCompany(['name' => 'Northlight']);
    $nora = memberOf($north, 'owner');
    $a = makeOfferVia($story, $h);
    $b = makeOfferVia($story, actingInCompany($nora, $north));
    asCall('POST', "/me/offers/{$b}/counter", writerHeaders($writer), ['note' => 'More'])->assertOk();

    asCall('POST', "/admin/stories/{$story->id}/unpublish", $ah, ['reason' => 'A rights claim'])->assertOk();
    $na = inCompany($acme, fn () => Offer::query()->findOrFail($a));
    expect([$na->status->value, $na->frozen_from?->value, $na->frozen_reason?->value])->toBe(['frozen', 'awaiting_writer', 'unpublished'])
        ->and(offerStatus($b, $north))->toBe('frozen')
        ->and(noticesOf($owner->id))->toBe(['content_offer_frozen'])
        ->and(noticesOf($nora->id))->toBe(['content_offer_countered', 'content_offer_frozen']);

    asCall('POST', "/admin/stories/{$story->id}/republish", $ah)->assertOk();
    expect(offerStatus($a, $acme))->toBe('awaiting_writer')
        ->and(offerStatus($b, $north))->toBe('awaiting_producer')
        ->and(inCompany($acme, fn () => OfferMessage::query()->where('offer_id', $a)->orderBy('created_at')->pluck('kind')->all()))->toBe(['offer', 'freeze', 'resume'])
        ->and(Story::query()->find($story->id)?->status->value)->toBe('negotiating');
});

test('a paused offer its company withdrew stays withdrawn on republish', function () {
    [$admin] = enrolledAdmin();
    [$ah] = adminHeaders($admin);
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $a = makeOfferVia($story, $h);
    asCall('POST', "/admin/stories/{$story->id}/unpublish", $ah, ['reason' => 'Checking'])->assertOk();
    asCall('POST', "/content/offers/{$a}/withdraw", $h)->assertOk();

    asCall('POST', "/admin/stories/{$story->id}/republish", $ah)->assertOk();
    expect(offerStatus($a, $acme))->toBe('withdrawn')
        ->and(Story::query()->find($story->id)?->status->value)->toBe('available');
});

test('the writer\'s withdraw pauses the open offers; publishing again returns them', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $a = makeOfferVia($story, $h);
    $wh = writerHeaders($writer);

    asCall('POST', "/me/stories/{$story->id}/withdraw", $wh)->assertOk();
    expect(offerStatus($a, $acme))->toBe('frozen')
        ->and(inCompany($acme, fn () => Offer::query()->findOrFail($a)->frozen_reason?->value))->toBe('withdrawn');
    asCall('POST', "/me/offers/{$a}/accept", $wh)->assertStatus(409);

    asCall('POST', "/me/stories/{$story->id}/publish", $wh)->assertOk()->assertJsonPath('data.status', 'negotiating');
    expect(offerStatus($a, $acme))->toBe('awaiting_writer');
});

test('an offer paused by an exclusive deal stays paused through a withdraw and a new publish (the writer\'s way out, Q2)', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $north = makeCompany(['name' => 'Northlight']);
    $nh = actingInCompany(memberOf($north, 'owner'), $north);
    $wh = writerHeaders($writer);
    $win = makeOfferVia($story, $h);
    $lost = makeOfferVia($story, $nh);
    asCall('POST', "/me/offers/{$win}/accept", $wh)->assertOk();

    // The deal ends outside Prodmee: the writer withdraws the story and publishes it again.
    asCall('POST', "/me/stories/{$story->id}/withdraw", $wh)->assertOk();
    asCall('POST', "/me/stories/{$story->id}/publish", $wh)->assertOk()->assertJsonPath('data.status', 'available');
    expect(offerStatus($lost, $north))->toBe('frozen')
        ->and(offerStatus($win, $acme))->toBe('accepted');

    // The story is open again, but the paused offer still takes no answer from the writer.
    foreach (['accept', 'counter', 'decline'] as $answer) {
        asCall('POST', "/me/offers/{$lost}/{$answer}", $wh, ['note' => 'Yes'])->assertStatus(409)->assertJsonPath('error.code', 'offer_not_open');
    }
    expect(offerStatus($lost, $north))->toBe('frozen');

    // Its company withdraws the paused offer and makes a new one.
    asCall('POST', "/content/offers/{$lost}/withdraw", $nh)->assertOk();
    makeOfferVia($story, $nh);
});
