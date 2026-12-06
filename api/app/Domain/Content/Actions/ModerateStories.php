<?php

namespace App\Domain\Content\Actions;

use App\Domain\Content\Enums\StoryStatus;
use App\Domain\Content\Exceptions\StoryNotPublished;
use App\Domain\Content\Exceptions\StoryNotWithdrawn;
use App\Domain\Content\Models\Story;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use Illuminate\Support\Facades\DB;

/**
 * Moderation (P4, P10 = A): a platform admin unpublishes a published story with a reason; it becomes
 * `withdrawn` with `withdrawn_by` the admin, the writer is told (the reason is on the story page), and it leaves
 * Discover. The admin can republish a story they (Prodmee) unpublished: it returns to `available`
 * (run 2: the offers that unpublishing froze return to the state they had, Clearance Q2). Recorded in
 * the writer's account log and on the platform. The admin never reads gated materials.
 */
final class ModerateStories
{
    public function __construct(private readonly Activity $activity, private readonly Notifications $notifications) {}

    public function unpublish(Story $story, string $adminId, string $reason): Story
    {
        $done = DB::transaction(function () use ($story, $adminId, $reason): Story {
            $locked = Story::query()->with('writer')->whereKey($story->id)->lockForUpdate()->firstOrFail();
            if (! $locked->status->isPublished()) {
                throw new StoryNotPublished;
            }
            $locked->forceFill(['status' => StoryStatus::Withdrawn, 'withdrawn_at' => now(), 'withdrawn_by' => $adminId, 'withdraw_reason' => $reason])->save();
            $this->activity->account(ActivityEvent::StoryUnpublished, $locked->writer->user_id, $adminId, ['story' => $locked->id]);
            $this->activity->platform(ActivityEvent::StoryUnpublished, $adminId, 'story', $locked->id, ['story' => $locked->id]);

            return $locked;
        });
        $this->notifications->notify(NotificationType::ContentStoryUnpublished, $done->writer->user_id, $adminId, null, ['story' => $done->id]);

        return $done;
    }

    public function republish(Story $story, string $adminId): Story
    {
        return DB::transaction(function () use ($story, $adminId): Story {
            $locked = Story::query()->with('writer')->whereKey($story->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== StoryStatus::Withdrawn || $locked->withdrawn_by === null || $locked->withdrawn_by === $locked->writer->user_id) {
                throw new StoryNotWithdrawn;
            }
            $locked->forceFill(['status' => StoryStatus::Available, 'withdrawn_at' => null, 'withdrawn_by' => null, 'withdraw_reason' => null])->save();
            $this->activity->account(ActivityEvent::StoryRepublished, $locked->writer->user_id, $adminId, ['story' => $locked->id]);
            $this->activity->platform(ActivityEvent::StoryRepublished, $adminId, 'story', $locked->id, ['story' => $locked->id]);

            return $locked;
        });
    }
}
