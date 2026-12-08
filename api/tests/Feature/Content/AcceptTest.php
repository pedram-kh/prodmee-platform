<?php

use App\Domain\Content\Models\Offer;
use App\Domain\Content\Models\OfferMessage;
use App\Domain\Content\Models\Story;
use App\Domain\Content\Models\StoryDocument;
use App\Domain\Platform\Models\AccountActivity;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectMember;

/*
| P4 run 2 (P6, P8; Clearance Q1): the writer's accept, in one transaction. The offer is accepted;
| the story becomes a development project in the offer's company (the story's fields as data,
| `proprietary`, `origin = content`, `story_id`), with one person (the offer's author while still an
| active internal person, else the company's first owner); nothing else is written there. Exclusive:
| the story is optioned and every other open offer is paused (`frozen`, `frozen_from` kept, its
| company told). Not exclusive: the story stays open. The deal opens the gated materials to that
| company. Accepting twice is refused (the project is made once).
*/

afterEach(fn () => clearStoragePrefixes('user-files/'));

test('accept: the project in the offer\'s company, copied from the story, with the offer\'s author; logged on both sides', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $admin = memberOf($acme, 'admin');
    $id = makeOfferVia($story, actingInCompany($admin, $acme));

    asCall('POST', "/me/offers/{$id}/accept", writerHeaders($writer), ['note' => 'Let us make it.'])->assertOk()->assertJsonPath('data.status', 'accepted');

    $offer = inCompany($acme, fn () => Offer::query()->findOrFail($id));
    $project = inCompany($acme, fn () => Project::query()->findOrFail($offer->project_id));
    expect($project->only(['title', 'format', 'genre', 'language', 'logline', 'tagline', 'concept', 'stage', 'origin', 'production_type', 'story_id', 'budget_tier', 'created_by']))->toBe([
        'title' => 'The Border', 'format' => 'series', 'genre' => 'drama', 'language' => 'es', 'logline' => 'Two smugglers fall for each other.',
        'tagline' => 'Love at the line', 'concept' => 'A concept.', 'stage' => 'development', 'origin' => 'content',
        'production_type' => 'proprietary', 'story_id' => $story->id, 'budget_tier' => null, 'created_by' => $admin->id,
    ])->and($project->notes)->toBe('From Prodmee Content · deal with La Pluma (Option)')
        ->and(inCompany($acme, fn () => ProjectMember::query()->where('project_id', $project->id)->pluck('user_id')->all()))->toBe([$admin->id])
        ->and($offer->accepted_at)->not->toBeNull()
        ->and(inCompany($acme, fn () => CompanyActivity::query()->whereIn('event', ['content.offer_accepted', 'project.created'])->orderBy('event')->pluck('actor_id', 'event')->all()))
        ->toBe(['content.offer_accepted' => $writer->user_id, 'project.created' => $writer->user_id])
        ->and(AccountActivity::query()->where('user_id', $writer->user_id)->where('event', 'content.offer_accepted')->value('properties'))->toMatchArray(['project' => $project->id, 'company' => $acme->id])
        ->and(noticesOf($admin->id))->toBe(['content_offer_accepted'])
        ->and(Story::query()->find($story->id)?->status->value)->toBe('optioned');

    // The producer sees the project; the writer never gets its id.
    asCall('GET', "/content/offers/{$id}", $h)->assertJsonPath('data.projectId', $project->id);
    asCall('GET', "/me/offers/{$id}", writerHeaders($writer))->assertJsonPath('data.projectId', null);

    // Not twice.
    asCall('POST', "/me/offers/{$id}/accept", writerHeaders($writer))->assertStatus(409);
    expect(inCompany($acme, fn () => Project::query()->where('story_id', $story->id)->count()))->toBe(1);
});

test('the offer\'s author left: the project goes to the company\'s first owner', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $admin = memberOf($acme, 'admin');
    $id = makeOfferVia($story, actingInCompany($admin, $acme));
    inCompany($acme, fn () => membershipOf($acme, $admin)->forceFill(['status' => 'disabled'])->save());

    asCall('POST', "/me/offers/{$id}/accept", writerHeaders($writer))->assertOk();
    $project = inCompany($acme, fn () => Project::query()->where('story_id', $story->id)->sole());
    expect(inCompany($acme, fn () => ProjectMember::query()->where('project_id', $project->id)->pluck('user_id')->all()))->toBe([$owner->id]);
});

test('exclusive: the story is optioned; the other open offers pause, keep their state and their companies are told', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $north = makeCompany(['name' => 'Northlight']);
    $nora = memberOf($north, 'owner');
    $third = makeCompany(['name' => 'Third']);
    $tess = memberOf($third, 'owner');
    $wh = writerHeaders($writer);
    $win = makeOfferVia($story, $h);
    $countered = makeOfferVia($story, actingInCompany($nora, $north));
    asCall('POST', "/me/offers/{$countered}/counter", $wh, ['note' => 'More'])->assertOk();
    $waiting = makeOfferVia($story, actingInCompany($tess, $third), ['exclusive' => false]);

    asCall('POST', "/me/offers/{$win}/accept", $wh)->assertOk();

    $n = inCompany($north, fn () => Offer::query()->findOrFail($countered));
    $t = inCompany($third, fn () => Offer::query()->findOrFail($waiting));
    expect([$n->status->value, $n->frozen_from?->value, $n->frozen_reason?->value, $n->frozen_by_offer_id])->toBe(['frozen', 'awaiting_producer', 'optioned', $win])
        ->and([$t->status->value, $t->frozen_from?->value])->toBe(['frozen', 'awaiting_writer'])
        ->and(inCompany($north, fn () => OfferMessage::query()->where('offer_id', $countered)->orderByDesc('created_at')->value('kind')))->toBe('freeze')
        ->and(noticesOf($nora->id))->toBe(['content_offer_countered', 'content_offer_frozen'])
        ->and(noticesOf($tess->id))->toBe(['content_offer_frozen'])
        ->and(Story::query()->find($story->id)?->status->value)->toBe('optioned');

    // An optioned story takes no new offer; it stays in Discover.
    $late = makeCompany(['name' => 'Late']);
    asCall('POST', "/content/stories/{$story->id}/offers", actingInCompany(memberOf($late, 'owner'), $late), offerBody())->assertStatus(409);
    expect(discoverTitles($h))->toBe(['The Border']);
});

test('not exclusive: the story stays open to the other offers and new ones', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $north = makeCompany(['name' => 'Northlight']);
    $wh = writerHeaders($writer);
    $win = makeOfferVia($story, $h, ['exclusive' => false, 'dealType' => 'shopping']);
    $other = makeOfferVia($story, actingInCompany(memberOf($north, 'owner'), $north));

    asCall('POST', "/me/offers/{$win}/accept", $wh)->assertOk();
    expect(offerStatus($other, $north))->toBe('awaiting_writer')
        ->and(Story::query()->find($story->id)?->status->value)->toBe('negotiating');

    asCall('POST', "/content/offers/{$other}/withdraw", actingInCompany(memberOf($north, 'admin'), $north))->assertOk();
    expect(Story::query()->find($story->id)?->status->value)->toBe('available');
});

test('an accepted deal opens the gated materials to that company only', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    uploadMaterial($story, writerHeaders($writer), pdfBytes(), 'Bible', 'gated', 'bible');
    $doc = StoryDocument::query()->sole()->id;
    $north = makeCompany(['name' => 'Northlight']);
    $nh = actingInCompany(memberOf($north), $north);
    $id = makeOfferVia($story, $h);
    $link = "/content/stories/{$story->id}/documents/{$doc}/link";

    asCall('GET', $link, $h)->assertStatus(403);
    asCall('POST', "/me/offers/{$id}/accept", writerHeaders($writer))->assertOk();
    asCall('GET', $link, actingInCompany(memberOf($acme), $acme))->assertOk();
    asCall('GET', $link, $nh)->assertStatus(403);
});

// Pedram's walk Z4 (2026-12-08): rule (b), a company with an accepted deal on a story makes no other
// offer on it (409 offer_exists); another company still may when the deal is not exclusive. Rule (a),
// an optioned story takes no offer, is the "exclusive" test above.
test('a company with an accepted deal makes no new offer on that story (409); another company may when it is not exclusive', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $win = makeOfferVia($story, $h, ['exclusive' => false, 'dealType' => 'shopping']);
    asCall('POST', "/me/offers/{$win}/accept", writerHeaders($writer))->assertOk();

    asCall('POST', "/content/stories/{$story->id}/offers", $h, offerBody(['exclusive' => false]))->assertStatus(409)->assertJsonPath('error.code', 'offer_exists');
    $north = makeCompany(['name' => 'Northlight']);
    makeOfferVia($story, actingInCompany(memberOf($north, 'owner'), $north), ['exclusive' => false]);
    expect(Story::query()->find($story->id)?->status->value)->toBe('negotiating');
});
