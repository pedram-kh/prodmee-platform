<?php

namespace App\Domain\Content\Services;

use App\Domain\Content\Enums\AccessStatus;
use App\Domain\Content\Models\StoryAccessRequest;
use App\Domain\Content\Models\StoryInterest;
use App\Domain\Content\Models\WriterProfile;
use App\Support\Tenancy\CompanyScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Tenancy X2 (P4 run 2): the access requests of any company on the reader's own stories (the
 * company's and the requester's names come from Tenancy and Identity), and the **count** of
 * companies interested in each story (never which). Every read joins the story and requires its
 * `writer_id` to be the reader's writer profile.
 */
final class WriterRequests
{
    /** @return Builder<StoryAccessRequest> */
    private static function mine(WriterProfile $writer): Builder
    {
        return StoryAccessRequest::query()->withoutGlobalScope(CompanyScope::class)
            ->select('story_access_requests.*')
            ->join('stories', 'stories.id', '=', 'story_access_requests.story_id')
            ->where('stories.writer_id', $writer->id);
    }

    /** @return Collection<int, StoryAccessRequest> pending first, then newest */
    public function forStory(WriterProfile $writer, string $storyId): Collection
    {
        return self::mine($writer)->where('story_access_requests.story_id', $storyId)
            ->orderByRaw("story_access_requests.status = 'pending' desc")
            ->orderByDesc('story_access_requests.created_at')->orderByDesc('story_access_requests.id')->get();
    }

    /** Inside a write's transaction: the request, re-read and locked, still on the writer's story. */
    public function lock(WriterProfile $writer, string $requestId): ?StoryAccessRequest
    {
        return self::mine($writer)->where('story_access_requests.id', $requestId)->lockForUpdate()->first();
    }

    /** Pending requests across the writer's stories (the badge). */
    public function pendingCount(WriterProfile $writer): int
    {
        return self::mine($writer)->where('story_access_requests.status', AccessStatus::Pending->value)->count();
    }

    /**
     * @param  list<string>  $storyIds  the writer's own stories (the caller's list)
     * @return array<string, int> story id => companies interested
     */
    public function interest(WriterProfile $writer, array $storyIds): array
    {
        if ($storyIds === []) {
            return [];
        }
        /** @var array<string, int> $counts */
        $counts = StoryInterest::query()->withoutGlobalScope(CompanyScope::class)
            ->join('stories', 'stories.id', '=', 'story_interest.story_id')
            ->where('stories.writer_id', $writer->id)->whereIn('story_interest.story_id', $storyIds)
            ->groupBy('story_interest.story_id')->selectRaw('story_interest.story_id as story, count(*) as n')
            ->pluck('n', 'story')->map(fn (mixed $n): int => is_numeric($n) ? (int) $n : 0)->all();

        return $counts;
    }
}
