<?php

use App\Domain\Content\Models\Offer;
use App\Domain\Content\Models\OfferMessage;
use App\Domain\Content\Models\Story;
use App\Domain\Content\Models\StoryInterest;
use App\Domain\Platform\Models\CompanyActivity;

/*
| P4 run 2 (P6, P7 = A; Clearance Q5): a company's offers. Owners and admins make, revise and
| withdraw; members read the company's offers and threads; externals and partners nothing. One open
| or accepted offer per company and story; six deal types, a window of 1–36 months, 1–10 terms of
| at most 60/120 characters. The story turns `negotiating` while an offer is open and `available`
| again when none is. Never on one's own story; never on a draft, withdrawn or optioned story.
*/

test('an owner and an admin make offers; a member and an external may not (403); members read them', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $member = actingInCompany(memberOf($acme, 'member'), $acme);
    $external = actingInCompany(memberOf($acme, 'external'), $acme);

    asCall('POST', "/content/stories/{$story->id}/offers", $member, offerBody())->assertForbidden();
    asCall('POST', "/content/stories/{$story->id}/offers", $external, offerBody())->assertForbidden();
    asCall('GET', '/content/offers', $external)->assertForbidden();

    $id = makeOfferVia($story, $h);
    asCall('GET', '/content/offers', $member)->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.penName', 'La Pluma');
    asCall('GET', "/content/offers/{$id}", $member)->assertOk()
        ->assertJsonPath('data.thread.0.kind', 'offer')->assertJsonPath('data.thread.0.terms.0.label', 'Option fee')
        ->assertJsonPath('data.status', 'awaiting_writer')->assertJsonPath('data.yourTurn', false);

    $other = makeStory(makeWriter('Otra'), ['title' => 'Other'], 'available');
    $admin = actingInCompany(memberOf($acme, 'admin'), $acme);
    makeOfferVia($other, $admin, ['dealType' => 'profit_share', 'exclusive' => false]);
});

test('making an offer: the thread starts, the writer is told, the story negotiates, the company is interested', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $id = makeOfferVia($story, $h);

    expect(Story::query()->find($story->id)?->status->value)->toBe('negotiating')
        ->and(noticesOf($writer->user_id))->toBe(['content_offer_received'])
        ->and(inCompany($acme, fn () => OfferMessage::query()->where('offer_id', $id)->pluck('kind')->all()))->toBe(['offer'])
        ->and(inCompany($acme, fn () => StoryInterest::query()->count()))->toBe(1)
        ->and(inCompany($acme, fn () => CompanyActivity::query()->where('event', 'content.offer_made')->value('properties')))->toMatchArray(['deal_type' => 'option', 'exclusive' => true]);

    // One open offer per company and story.
    asCall('POST', "/content/stories/{$story->id}/offers", $h, offerBody())->assertStatus(409)->assertJsonPath('error.code', 'offer_exists');

    // Withdrawn: the story is available again; a new offer may be made.
    asCall('POST', "/content/offers/{$id}/withdraw", $h)->assertOk()->assertJsonPath('data.status', 'withdrawn');
    expect(Story::query()->find($story->id)?->status->value)->toBe('available')
        ->and(noticesOf($writer->user_id))->toBe(['content_offer_received', 'content_offer_withdrawn']);
    makeOfferVia($story, $h);
});

test('the terms and the window are checked', function (string $field, mixed $value) {
    [, $story, , , $h] = dealWorld();
    asCall('POST', "/content/stories/{$story->id}/offers", $h, offerBody([$field => $value]))->assertStatus(422);
})->with([
    'no terms' => ['terms', []],
    'eleven terms' => ['terms', array_fill(0, 11, ['label' => 'Fee', 'value' => '1'])],
    'a long label' => ['terms', [['label' => str_repeat('a', 61), 'value' => '1']]],
    'a long value' => ['terms', [['label' => 'Fee', 'value' => str_repeat('a', 121)]]],
    'an empty value' => ['terms', [['label' => 'Fee', 'value' => '']]],
    'window 0' => ['termMonths', 0],
    'window 37' => ['termMonths', 37],
    'unknown deal type' => ['dealType', 'commission'],
    'a long note' => ['note', str_repeat('a', 2001)],
]);

test('never on a draft (404), a withdrawn story (404), an optioned one (409) or your own (403)', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $draft = makeStory($writer, ['title' => 'Draft']);
    $gone = makeStory($writer, ['title' => 'Gone'], 'withdrawn');
    $optioned = makeStory($writer, ['title' => 'Taken'], 'optioned');

    asCall('POST', "/content/stories/{$draft->id}/offers", $h, offerBody())->assertNotFound();
    asCall('POST', "/content/stories/{$gone->id}/offers", $h, offerBody())->assertNotFound();
    asCall('POST', "/content/stories/{$optioned->id}/offers", $h, offerBody())->assertStatus(409)->assertJsonPath('error.code', 'story_not_available');
    asCall('GET', "/content/stories/{$optioned->id}", $h)->assertJsonPath('data.canOffer', false);

    $studio = makeCompany(['name' => 'Studio']);
    addMember($studio, writerUser($writer), 'owner');
    asCall('POST', "/content/stories/{$story->id}/offers", actingInCompany(writerUser($writer), $studio), offerBody())
        ->assertForbidden()->assertJsonPath('error.code', 'own_story');
});

test('another company\'s offer is not found; the badge counts offers waiting for the company', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $id = makeOfferVia($story, $h);
    $other = makeCompany(['name' => 'Other']);
    $oh = actingInCompany(memberOf($other, 'owner'), $other);

    asCall('GET', "/content/offers/{$id}", $oh)->assertNotFound();
    asCall('POST', "/content/offers/{$id}/withdraw", $oh)->assertNotFound();
    expect(asCall('GET', '/content/offers', $oh)->json('data'))->toBe([]);

    asCall('GET', '/content/counts', $h)->assertJsonPath('data.offers', 0);
    asCall('POST', "/me/offers/{$id}/counter", writerHeaders($writer), ['note' => 'More, please.'])->assertOk();
    asCall('GET', '/content/counts', $h)->assertJsonPath('data.offers', 1);
    expect(inCompany($acme, fn () => Offer::query()->count()))->toBe(1);
});
