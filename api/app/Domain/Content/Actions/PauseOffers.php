<?php

namespace App\Domain\Content\Actions;

use App\Domain\Content\Enums\FreezeReason;
use App\Domain\Content\Enums\OfferStatus;
use App\Domain\Content\Models\Offer;
use App\Domain\Content\Models\OfferMessage;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;

/**
 * Pausing and returning one offer, in the company that is current (P4 run 2, P6, P10, Clearance Q2):
 * inside setter S10 (an exclusive accept elsewhere; the writer withdrawing or publishing again) or
 * inside `runAs` for Prodmee's unpublish and republish (S6, X14). The offer is re-read `FOR UPDATE`
 * here, pinned to its story. A paused offer keeps the state it had (`frozen_from`) and why
 * (`frozen_reason`); Prodmee's note goes in the thread; its company is told. Its company may always
 * withdraw it (ManageOffers).
 */
final class PauseOffers
{
    public function __construct(private readonly Activity $activity, private readonly Notifications $notifications) {}

    public function freeze(string $offerId, string $storyId, FreezeReason $reason, ?string $byOfferId, ?string $actorId): bool
    {
        $offer = Offer::query()->whereKey($offerId)->where('story_id', $storyId)->lockForUpdate()->first();
        if ($offer === null || ! $offer->status->isOpen()) {
            return false;
        }
        $offer->forceFill(['frozen_from' => $offer->status, 'frozen_reason' => $reason, 'frozen_by_offer_id' => $byOfferId, 'status' => OfferStatus::Frozen])->save();
        OfferMessage::query()->create(['offer_id' => $offer->id, 'side' => 'prodmee', 'author_id' => null, 'kind' => 'freeze', 'reason' => $reason->value]);
        $this->activity->company(ActivityEvent::OfferFrozen, $actorId, 'offer', $offer->id, ['story' => $storyId, 'offer' => $offer->id, 'reason' => $reason->value]);
        if ($offer->created_by !== null) {
            $this->notifications->notify(NotificationType::ContentOfferFrozen, $offer->created_by, $actorId, $offer->company_id, ['story' => $storyId, 'offer' => $offer->id, 'reason' => $reason->value]);
        }

        return true;
    }

    /** Returns an offer paused for this reason to the state it had; true when it is open again. */
    public function resume(string $offerId, string $storyId, FreezeReason $reason, ?string $actorId): bool
    {
        $offer = Offer::query()->whereKey($offerId)->where('story_id', $storyId)->lockForUpdate()->first();
        if ($offer === null || $offer->status !== OfferStatus::Frozen || $offer->frozen_reason !== $reason || $offer->frozen_from === null) {
            return false;
        }
        $offer->forceFill(['status' => $offer->frozen_from, 'frozen_from' => null, 'frozen_reason' => null, 'frozen_by_offer_id' => null])->save();
        OfferMessage::query()->create(['offer_id' => $offer->id, 'side' => 'prodmee', 'author_id' => null, 'kind' => 'resume', 'reason' => $reason->value]);
        $this->activity->company(ActivityEvent::OfferResumed, $actorId, 'offer', $offer->id, ['story' => $storyId, 'offer' => $offer->id, 'reason' => $reason->value]);

        return true;
    }
}
