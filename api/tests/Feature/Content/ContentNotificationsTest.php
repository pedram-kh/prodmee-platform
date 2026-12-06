<?php

use App\Domain\Content\Models\StoryAccessRequest;
use App\Domain\Platform\Models\Notification;
use App\Domain\Platform\Services\NotificationType;

/*
| P4 run 2 (P11 = A): the 11 content notification types reach the other side, never the person who
| acted; a writer's carry no company (they open the Content door), a producer's carry the offer's or
| request's company. Each type has its defaults and its EN and ES mail texts.
*/

test('each type has defaults and mail texts in English and Spanish', function () {
    foreach (NotificationType::cases() as $type) {
        if (! str_starts_with($type->value, 'content_')) {
            continue;
        }
        expect(config('prodmee.notifications.types.'.$type->value))->toHaveKeys(['in_app', 'email']);
        foreach (['en', 'es'] as $locale) {
            expect(trans("notifications.mail.{$type->value}.subject", [], $locale))->not->toBe("notifications.mail.{$type->value}.subject");
        }
    }
    expect(array_filter(NotificationType::cases(), fn ($t) => str_starts_with($t->value, 'content_')))->toHaveCount(11);
});

test('a deal\'s notices go to the other side, with or without a company', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $id = makeOfferVia($story, $h);
    asCall('POST', "/me/offers/{$id}/counter", writerHeaders($writer), ['note' => 'x'])->assertOk();
    asCall('POST', "/content/offers/{$id}/revise", $h, ['note' => 'y'])->assertOk();
    asCall('POST', "/me/offers/{$id}/accept", writerHeaders($writer))->assertOk();

    $writerNotes = Notification::query()->where('user_id', $writer->user_id)->orderBy('created_at')->get();
    $producerNotes = Notification::query()->where('user_id', $owner->id)->orderBy('created_at')->get();
    expect($writerNotes->pluck('type')->all())->toBe(['content_offer_received', 'content_offer_revised'])
        ->and($writerNotes->pluck('about_company_id')->unique()->all())->toBe([null])
        ->and($producerNotes->pluck('type')->all())->toBe(['content_offer_countered', 'content_offer_accepted'])
        ->and($producerNotes->pluck('about_company_id')->unique()->all())->toBe([$acme->id])
        ->and($producerNotes->first()?->data)->toEqual(['story' => $story->id, 'offer' => $id]);
});

test('access notices: requested to the writer; granted and declined to the requester; nothing for a revoke', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    asCall('POST', "/content/stories/{$story->id}/requests", $h, ['acknowledged' => true])->assertCreated();
    $req = inCompany($acme, fn () => StoryAccessRequest::query()->sole()->id);
    asCall('POST', "/me/requests/{$req}/grant", writerHeaders($writer))->assertOk();
    asCall('POST', "/me/requests/{$req}/revoke", writerHeaders($writer))->assertOk();

    expect(noticesOf($writer->user_id))->toBe(['content_access_requested'])
        ->and(noticesOf($owner->id))->toBe(['content_access_granted']);
});
