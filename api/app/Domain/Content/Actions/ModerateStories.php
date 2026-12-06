<?php

namespace App\Domain\Content\Actions;

use App\Domain\Content\Enums\FreezeReason;
use App\Domain\Content\Enums\OfferStatus;
use App\Domain\Content\Enums\StoryStatus;
use App\Domain\Content\Exceptions\StoryNotPublished;
use App\Domain\Content\Exceptions\StoryNotWithdrawn;
use App\Domain\Content\Models\Offer;
use App\Domain\Content\Models\Story;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use App\Support\Tenancy\CompanyScope;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;

/**
 * Moderation (P4, P10 = A): a platform admin unpublishes a published story with a reason; it becomes
 * `withdrawn` with `withdrawn_by` the admin, the writer is told (the reason is on the story page), and it leaves
 * Discover. The admin can republish a story they (Prodmee) unpublished: it returns to `available`
 * (run 2: the offers that unpublishing froze return to the state they had, Clearance Q2). Recorded in
 * the writer's account log and on the platform. The admin never reads gated materials.
 *
 * P4 run 2 (P10, Clearance Q2; tenancy X14, S6): the unpublish pauses every open offer on the story
 * (`frozen`, reason `unpublished`) and the republish returns the offers it paused to the state they
 * had. The story's offers are listed here by id and company only (X14), then each is re-read and
 * written inside its own company (`runAs`), in the story's transaction.
 */
final class ModerateStories
{
    public function __construct(
        private readonly Activity $activity,
        private readonly Notifications $notifications,
        private readonly CurrentCompany $current,
        private readonly PauseOffers $pause,
    ) {}

    public function unpublish(Story $story, string $adminId, string $reason): Story
    {
        $done = DB::transaction(function () use ($story, $adminId, $reason): Story {
            $locked = Story::query()->with('writer')->whereKey($story->id)->lockForUpdate()->firstOrFail();
            if (! $locked->status->isPublished()) {
                throw new StoryNotPublished;
            }
            $locked->forceFill(['status' => StoryStatus::Withdrawn, 'withdrawn_at' => now(), 'withdrawn_by' => $adminId, 'withdraw_reason' => $reason])->save();
            foreach (self::offersOf($locked->id, OfferStatus::open(), null) as $o) {
                $this->current->runAs($o['companyId'], fn () => $this->pause->freeze($o['id'], $locked->id, FreezeReason::Unpublished, null, $adminId));
            }
            $this->activity->account(ActivityEvent::StoryUnpublished, $locked->writer->user_id, $adminId, ['story' => $locked->id]);
            $this->activity->platform(ActivityEvent::StoryUnpublished, $adminId, 'story', $locked->id, ['story' => $locked->id]);

            return $locked;
        });
        $this->notifications->notify(NotificationType::ContentStoryUnpublished, $done->writer->user_id, $adminId, null, ['story' => $done->id]);

        return $done;
    }

    /**
     * Tenancy X14: the story's offers in the given states, by id and company only, locked.
     *
     * @param  list<string>  $statuses
     * @return list<array{id: string, companyId: string}>
     */
    private static function offersOf(string $storyId, array $statuses, ?FreezeReason $reason): array
    {
        $rows = Offer::query()->withoutGlobalScope(CompanyScope::class)->where('story_id', $storyId)->whereIn('status', $statuses)
            ->when($reason !== null, fn ($q) => $q->where('frozen_reason', $reason?->value))
            ->orderBy('id')->lockForUpdate()->get(['id', 'company_id']);

        return array_values($rows->map(fn (Offer $o) => ['id' => $o->id, 'companyId' => $o->company_id])->all());
    }

    public function republish(Story $story, string $adminId): Story
    {
        return DB::transaction(function () use ($story, $adminId): Story {
            $locked = Story::query()->with('writer')->whereKey($story->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== StoryStatus::Withdrawn || $locked->withdrawn_by === null || $locked->withdrawn_by === $locked->writer->user_id) {
                throw new StoryNotWithdrawn;
            }
            $locked->forceFill(['status' => StoryStatus::Available, 'withdrawn_at' => null, 'withdrawn_by' => null, 'withdraw_reason' => null])->save();
            foreach (self::offersOf($locked->id, [OfferStatus::Frozen->value], FreezeReason::Unpublished) as $o) {
                $this->current->runAs($o['companyId'], fn () => $this->pause->resume($o['id'], $locked->id, FreezeReason::Unpublished, $adminId));
            }
            SettleStory::settle($locked);
            $this->activity->account(ActivityEvent::StoryRepublished, $locked->writer->user_id, $adminId, ['story' => $locked->id]);
            $this->activity->platform(ActivityEvent::StoryRepublished, $adminId, 'story', $locked->id, ['story' => $locked->id]);

            return $locked;
        });
    }
}
