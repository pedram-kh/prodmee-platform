<?php

namespace App\Domain\Content\Actions;

use App\Domain\Content\Enums\OfferStatus;
use App\Domain\Content\Enums\StoryStatus;
use App\Domain\Content\Exceptions\OfferExists;
use App\Domain\Content\Exceptions\OfferNotOpen;
use App\Domain\Content\Exceptions\OwnStory;
use App\Domain\Content\Exceptions\StoryNotAvailable;
use App\Domain\Content\Models\Offer;
use App\Domain\Content\Models\OfferMessage;
use App\Domain\Content\Models\Story;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use App\Support\Api\RateLimited;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * A company's offers (P4 run 2, P6, P7 = A), in the current company (S1), by its owners and admins
 * (the controller checks the role). Every change locks the story row first, then re-reads the offer
 * `FOR UPDATE` (the same order as the writer's answers, so a withdraw and an accept never both win).
 * - make: on an available or negotiating story, never one the person wrote (P2); one open or
 *   accepted offer per company and story; 20 a day per company; the story turns `negotiating`.
 * - revise: answers the writer's counter (awaiting the producer → awaiting the writer).
 * - withdraw: an open or paused offer (Clearance Q2: a paused offer always has this way out).
 * The writer is told of each.
 */
final class ManageOffers
{
    public const PER_DAY = 20;

    public function __construct(private readonly Activity $activity, private readonly Notifications $notifications) {}

    /**
     * @param  array{deal_type: string, exclusive: bool, term_months: int, terms: list<array{label: string, value: string}>, note: string|null}  $input
     */
    public function make(Story $story, string $companyId, string $userId, array $input): Offer
    {
        $key = 'content-offers:'.$companyId;
        if (RateLimiter::tooManyAttempts($key, self::PER_DAY)) {
            throw new RateLimited(RateLimiter::availableIn($key));
        }
        try {
            $offer = DB::transaction(function () use ($story, $userId, $input): Offer {
                $locked = Story::query()->with('writer')->whereKey($story->id)->lockForUpdate()->firstOrFail();
                if (! in_array($locked->status, [StoryStatus::Available, StoryStatus::Negotiating], true)) {
                    throw new StoryNotAvailable;
                }
                if ($locked->writer->user_id === $userId) {
                    throw new OwnStory;
                }
                if (Offer::query()->where('story_id', $locked->id)->whereIn('status', [...OfferStatus::open(), OfferStatus::Accepted->value])->exists()) {
                    throw new OfferExists;
                }
                $offer = Offer::query()->create([
                    'story_id' => $locked->id, 'created_by' => $userId, 'deal_type' => $input['deal_type'],
                    'exclusive' => $input['exclusive'], 'term_months' => $input['term_months'], 'terms' => $input['terms'],
                ]);
                OfferMessage::query()->create(['offer_id' => $offer->id, 'side' => 'producer', 'author_id' => $userId, 'kind' => 'offer', 'terms' => $input['terms'], 'note' => $input['note']]);
                RequestAccess::interest($locked->id, $userId);
                $this->activity->company(ActivityEvent::OfferMade, $userId, 'offer', $offer->id, ['story' => $locked->id, 'offer' => $offer->id, 'deal_type' => $input['deal_type'], 'exclusive' => $input['exclusive']]);
                SettleStory::settle($locked);
                $this->notifications->notify(NotificationType::ContentOfferReceived, $locked->writer->user_id, $userId, null, ['story' => $locked->id, 'offer' => $offer->id]);

                return $offer;
            });
        } catch (UniqueConstraintViolationException) {
            throw new OfferExists;
        }
        RateLimiter::hit($key, 86400);

        return $offer;
    }

    /** @param  list<array{label: string, value: string}>  $terms */
    public function revise(Offer $offer, string $companyId, string $userId, array $terms, ?string $note): Offer
    {
        WriterDeals::limit('producer', $offer->id);

        return $this->change($offer, function (Offer $o, Story $story) use ($companyId, $userId, $terms, $note): void {
            if ($o->status !== OfferStatus::AwaitingProducer) {
                throw new OfferNotOpen;
            }
            $o->forceFill(['status' => OfferStatus::AwaitingWriter] + ($terms === [] ? [] : ['terms' => $terms]))->save();
            OfferMessage::query()->create(['offer_id' => $o->id, 'side' => 'producer', 'author_id' => $userId, 'kind' => 'revised', 'terms' => $terms === [] ? null : $terms, 'note' => $note]);
            $this->activity->company(ActivityEvent::OfferRevised, $userId, 'offer', $o->id, ['story' => $story->id, 'offer' => $o->id, 'company' => $companyId]);
            $this->notifications->notify(NotificationType::ContentOfferRevised, $story->writer->user_id, $userId, null, ['story' => $story->id, 'offer' => $o->id]);
        });
    }

    public function withdraw(Offer $offer, string $companyId, string $userId): Offer
    {
        return $this->change($offer, function (Offer $o, Story $story) use ($companyId, $userId): void {
            if (! $o->status->isOpen() && $o->status !== OfferStatus::Frozen) {
                throw new OfferNotOpen;
            }
            $o->forceFill(['status' => OfferStatus::Withdrawn, 'frozen_from' => null, 'frozen_reason' => null, 'frozen_by_offer_id' => null])->save();
            OfferMessage::query()->create(['offer_id' => $o->id, 'side' => 'producer', 'author_id' => $userId, 'kind' => 'withdraw']);
            $this->activity->company(ActivityEvent::OfferWithdrawn, $userId, 'offer', $o->id, ['story' => $story->id, 'offer' => $o->id, 'company' => $companyId]);
            SettleStory::settle($story);
            $this->notifications->notify(NotificationType::ContentOfferWithdrawn, $story->writer->user_id, $userId, null, ['story' => $story->id, 'offer' => $o->id]);
        });
    }

    /** @param  \Closure(Offer, Story): void  $change */
    private function change(Offer $offer, \Closure $change): Offer
    {
        return DB::transaction(function () use ($offer, $change): Offer {
            $story = Story::query()->with('writer')->whereKey($offer->story_id)->lockForUpdate()->firstOrFail();
            $locked = Offer::query()->whereKey($offer->id)->lockForUpdate()->firstOrFail();
            $change($locked, $story);

            return $locked;
        });
    }
}
