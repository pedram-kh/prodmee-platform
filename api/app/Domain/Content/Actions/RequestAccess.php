<?php

namespace App\Domain\Content\Actions;

use App\Domain\Content\Enums\AccessStatus;
use App\Domain\Content\Exceptions\AccessExists;
use App\Domain\Content\Exceptions\OwnStory;
use App\Domain\Content\Exceptions\StoryNotAvailable;
use App\Domain\Content\Models\Story;
use App\Domain\Content\Models\StoryAccessRequest;
use App\Domain\Content\Models\StoryInterest;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use App\Support\Api\RateLimited;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * A company's request to see a story's gated materials (P4 run 2, P4 = A), by any internal person,
 * in the current company (S1). The person ticks the confidentiality note (`acknowledged_at`). One
 * live request (pending or granted) per company and story; never on a story the person wrote (P2).
 * The first request or offer records the company's interest. The writer is told. 50 a day per
 * company.
 */
final class RequestAccess
{
    public const PER_DAY = 50;

    public function __construct(private readonly Activity $activity, private readonly Notifications $notifications) {}

    public function __invoke(Story $story, string $companyId, string $userId): StoryAccessRequest
    {
        $key = 'content-requests:'.$companyId;
        if (RateLimiter::tooManyAttempts($key, self::PER_DAY)) {
            throw new RateLimited(RateLimiter::availableIn($key));
        }

        try {
            $request = DB::transaction(function () use ($story, $companyId, $userId): StoryAccessRequest {
                $locked = Story::query()->with('writer')->whereKey($story->id)->lockForUpdate()->firstOrFail();
                if (! $locked->status->isPublished()) {
                    throw new StoryNotAvailable;
                }
                if ($locked->writer->user_id === $userId) {
                    throw new OwnStory;
                }
                if (StoryAccessRequest::query()->where('story_id', $locked->id)->whereIn('status', [AccessStatus::Pending->value, AccessStatus::Granted->value])->exists()) {
                    throw new AccessExists;
                }
                $request = StoryAccessRequest::query()->create([
                    'story_id' => $locked->id, 'requested_by' => $userId, 'status' => AccessStatus::Pending, 'acknowledged_at' => now(),
                ]);
                self::interest($locked->id, $userId);
                $this->activity->company(ActivityEvent::AccessRequested, $userId, 'story', $locked->id, ['story' => $locked->id, 'request' => $request->id, 'company' => $companyId]);
                $this->notifications->notify(NotificationType::ContentAccessRequested, $locked->writer->user_id, $userId, null, ['story' => $locked->id]);

                return $request;
            });
        } catch (UniqueConstraintViolationException) {
            throw new AccessExists;
        }
        RateLimiter::hit($key, 86400);

        return $request;
    }

    /** The company's interest in a story: one row, the first time (P5). */
    public static function interest(string $storyId, string $userId): void
    {
        StoryInterest::query()->insertOrIgnore(['id' => (string) Str::uuid7(), 'story_id' => $storyId, 'user_id' => $userId, 'created_at' => now()]);
    }
}
