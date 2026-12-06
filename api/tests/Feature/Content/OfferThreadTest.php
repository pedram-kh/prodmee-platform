<?php

use App\Domain\Content\Models\Offer;
use App\Domain\Content\Models\OfferMessage;
use App\Domain\Platform\Models\AccountActivity;

/*
| P4 run 2 (P6, P7): who may answer at each state of the thread. Awaiting the writer: the writer
| counters, accepts or declines; the producer may only withdraw. Awaiting the producer (after a
| counter): the producer revises or withdraws; the writer waits. A closed offer (accepted, declined,
| withdrawn) takes no answer; a paused one (frozen) takes only its company's withdraw. The writer
| is shown by pen name only; a producer's author by their name.
*/

test('counter and revise go back and forth; each side answers only on its turn', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $id = makeOfferVia($story, $h);
    $wh = writerHeaders($writer);

    asCall('POST', "/content/offers/{$id}/revise", $h, ['note' => 'Early'])->assertStatus(409)->assertJsonPath('error.code', 'offer_not_open');
    asCall('POST', "/me/offers/{$id}/counter", $wh, [])->assertStatus(422);
    asCall('POST', "/me/offers/{$id}/counter", $wh, ['terms' => [['label' => 'Option fee', 'value' => '$9,000']], 'note' => 'Raise it.'])->assertOk()
        ->assertJsonPath('data.status', 'awaiting_producer')->assertJsonPath('data.terms.0.value', '$9,000')->assertJsonPath('data.yourTurn', false);
    asCall('POST', "/me/offers/{$id}/counter", $wh, ['note' => 'Again'])->assertStatus(409);
    asCall('POST', "/me/offers/{$id}/accept", $wh)->assertStatus(409);

    asCall('POST', "/content/offers/{$id}/revise", $h, ['terms' => [['label' => 'Option fee', 'value' => '$8,000']]])->assertOk()
        ->assertJsonPath('data.status', 'awaiting_writer')->assertJsonPath('data.terms.0.value', '$8,000');

    $thread = jsonRows(asCall('GET', "/me/offers/{$id}", $wh)->assertOk()->assertJsonPath('data.yourTurn', true)->assertJsonPath('data.companyName', 'Acme'), 'data.thread');
    expect(array_column($thread, 'kind'))->toBe(['offer', 'counter', 'revised'])
        ->and(array_column($thread, 'side'))->toBe(['producer', 'writer', 'producer'])
        ->and($thread[1]['author'])->toBe('La Pluma')
        ->and($thread[0]['author'])->toBe($owner->name)
        ->and(noticesOf($owner->id))->toBe(['content_offer_countered'])
        ->and(noticesOf($writer->user_id))->toBe(['content_offer_received', 'content_offer_revised'])
        ->and(AccountActivity::query()->where('user_id', $writer->user_id)->where('event', 'content.offer_countered')->count())->toBe(1);

    // The producer sees the writer by pen name, never the account's name or email.
    $room = bodyText(asCall('GET', "/content/offers/{$id}", $h));
    expect($room)->not->toContain(writerUser($writer)->email)
        ->and($room)->not->toContain(writerUser($writer)->name);
});

test('a declined or withdrawn offer takes no answer', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $wh = writerHeaders($writer);
    $id = makeOfferVia($story, $h);
    asCall('POST', "/me/offers/{$id}/decline", $wh, ['note' => 'Not for me.'])->assertOk()->assertJsonPath('data.status', 'declined');
    foreach (['counter', 'accept', 'decline'] as $answer) {
        asCall('POST', "/me/offers/{$id}/{$answer}", $wh, ['note' => 'x'])->assertStatus(409);
    }
    asCall('POST', "/content/offers/{$id}/withdraw", $h)->assertStatus(409);
    expect(noticesOf($owner->id))->toBe(['content_offer_declined']);

    $id2 = makeOfferVia($story, $h);
    asCall('POST', "/content/offers/{$id2}/withdraw", $h)->assertOk();
    asCall('POST', "/me/offers/{$id2}/accept", $wh)->assertStatus(409);
});

test('a paused offer takes no answer from the writer; its company may withdraw it (Q2)', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $other = makeCompany(['name' => 'Northlight']);
    $oh = actingInCompany(memberOf($other, 'owner'), $other);
    $wh = writerHeaders($writer);
    $ours = makeOfferVia($story, $h);
    $theirs = makeOfferVia($story, $oh);

    asCall('POST', "/me/offers/{$theirs}/accept", $wh)->assertOk();
    expect(offerStatus($ours, $acme))->toBe('frozen');

    foreach (['counter', 'accept', 'decline'] as $answer) {
        asCall('POST', "/me/offers/{$ours}/{$answer}", $wh, ['note' => 'x'])->assertStatus(409);
    }
    asCall('GET', "/content/offers/{$ours}", $h)->assertJsonPath('data.status', 'frozen')->assertJsonPath('data.frozenReason', 'optioned');
    asCall('POST', "/content/offers/{$ours}/withdraw", $h)->assertOk()->assertJsonPath('data.status', 'withdrawn');
    expect(inCompany($acme, fn () => OfferMessage::query()->where('offer_id', $ours)->pluck('kind')->all()))->toBe(['offer', 'freeze', 'withdraw'])
        ->and(inCompany($acme, fn () => Offer::query()->findOrFail($ours)->frozen_from))->toBeNull();
});

test('the writer\'s offers list puts those waiting for an answer first; the badge counts them', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $other = makeCompany(['name' => 'Northlight']);
    $oh = actingInCompany(memberOf($other, 'owner'), $other);
    $wh = writerHeaders($writer);
    $a = makeOfferVia($story, $h);
    $b = makeOfferVia($story, $oh);
    asCall('POST', "/me/offers/{$a}/counter", $wh, ['note' => 'x'])->assertOk();

    expect(array_column(jsonRows(asCall('GET', '/me/offers', $wh)->assertOk(), 'data'), 'id'))->toBe([$b, $a]);
    asCall('GET', '/me/content/counts', $wh)->assertJsonPath('data.offers', 1);
    expect(array_column(jsonRows(asCall('GET', "/me/offers?story={$story->id}", $wh), 'data'), 'companyName'))->toEqualCanonicalizing(['Acme', 'Northlight']);
});
