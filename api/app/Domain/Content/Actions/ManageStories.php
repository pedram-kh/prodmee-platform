<?php

namespace App\Domain\Content\Actions;

use App\Domain\Content\Enums\FreezeReason;
use App\Domain\Content\Enums\OfferStatus;
use App\Domain\Content\Enums\StoryStatus;
use App\Domain\Content\Exceptions\StoryNotEditable;
use App\Domain\Content\Exceptions\StoryNotPublishable;
use App\Domain\Content\Exceptions\StoryNotPublished;
use App\Domain\Content\Models\Story;
use App\Domain\Content\Models\WriterProfile;
use App\Domain\Content\Services\WriterOffers;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Support\Api\RateLimited;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * A writer's stories (P4, run 1): create a draft, edit, publish, withdraw. Only the writer's own
 * (the caller found the story through the writer's persona). Each act is recorded in the writer's
 * account log, inside the transaction.
 *
 * - A story is editable unless it is under option or was withdrawn by Prodmee (P3, P10).
 * - Publishing needs a title, a logline, a format and a language; 20 a day per person (plan limits).
 *   A draft publishes; so does a story the writer withdrew themselves (published again).
 * - Withdrawing takes a published story off Discover; Prodmee's unpublish is ModerateStories.
 * - P4 run 2 (Clearance Q2): withdrawing pauses every open offer on the story (`frozen`, reason
 *   `withdrawn`), each in its own company inside setter S10; publishing it again returns those
 *   offers to the state they had. Offers paused by an exclusive accept stay paused (TD: the lapse).
 */
final class ManageStories
{
    /** The fields a writer edits, request key => column. */
    public const FIELDS = [
        'title' => 'title', 'format' => 'format', 'genre' => 'genre', 'language' => 'language',
        'logline' => 'logline', 'tagline' => 'tagline', 'concept' => 'concept', 'whyNow' => 'why_now',
        'references' => 'references_text', 'productionStage' => 'production_stage',
    ];

    public const PUBLISH_PER_DAY = 20;

    public function __construct(
        private readonly Activity $activity,
        private readonly WriterOffers $offers,
        private readonly WriterWrite $writerWrite,
        private readonly PauseOffers $pause,
    ) {}

    /** @param  array<string, string|null>  $fields  request keys */
    public function create(WriterProfile $writer, array $fields): Story
    {
        return DB::transaction(function () use ($writer, $fields): Story {
            $story = new Story(['writer_id' => $writer->id, 'logline' => '', 'language' => 'en', 'format' => 'other']);
            $this->fill($story, $fields);
            $story->save();
            $this->activity->account(ActivityEvent::StoryCreated, $writer->user_id, $writer->user_id, ['story' => $story->id]);

            return $story;
        });
    }

    /** @param  array<string, string|null>  $fields  request keys (only those sent) */
    public function update(WriterProfile $writer, Story $story, array $fields): Story
    {
        return DB::transaction(function () use ($writer, $story, $fields): Story {
            $locked = $this->lock($story);
            if (! self::editable($locked)) {
                throw new StoryNotEditable;
            }
            $changed = $this->fill($locked, $fields);
            if ($changed !== []) {
                $locked->save();
                $names = array_map(fn (string $c) => $c === 'references_text' ? 'references' : $c, $changed);
                $this->activity->account(ActivityEvent::StoryUpdated, $writer->user_id, $writer->user_id, ['story' => $locked->id, 'fields' => $names]);
            }

            return $locked;
        });
    }

    public function publish(WriterProfile $writer, Story $story): Story
    {
        $key = 'story-publish:'.$writer->user_id;
        if (RateLimiter::tooManyAttempts($key, self::PUBLISH_PER_DAY)) {
            throw new RateLimited(RateLimiter::availableIn($key));
        }

        $published = DB::transaction(function () use ($writer, $story): Story {
            $locked = $this->lock($story);
            $own = $locked->status === StoryStatus::Withdrawn && $locked->withdrawn_by === $writer->user_id;
            if ($locked->status !== StoryStatus::Draft && ! $own) {
                throw new StoryNotEditable;
            }
            if (trim($locked->title) === '' || trim($locked->logline) === '') {
                throw new StoryNotPublishable;
            }
            $locked->forceFill([
                'status' => StoryStatus::Available,
                'published_at' => now(),
                'withdrawn_at' => null,
                'withdrawn_by' => null,
                'withdraw_reason' => null,
            ])->save();
            if ($own) {
                foreach ($this->offers->lockOthers($writer, $locked->id, [OfferStatus::Frozen->value]) as $o) {
                    $this->writerWrite->run($o['companyId'], $writer, $locked->id,
                        fn () => $this->pause->resume($o['id'], $locked->id, FreezeReason::Withdrawn, $writer->user_id));
                }
                SettleStory::settle($locked);
            }
            $this->activity->account(ActivityEvent::StoryPublished, $writer->user_id, $writer->user_id, ['story' => $locked->id]);

            return $locked;
        });
        RateLimiter::hit($key, 86400);

        return $published;
    }

    public function withdraw(WriterProfile $writer, Story $story): Story
    {
        return DB::transaction(function () use ($writer, $story): Story {
            $locked = $this->lock($story);
            if (! $locked->status->isPublished()) {
                throw new StoryNotPublished;
            }
            $locked->forceFill(['status' => StoryStatus::Withdrawn, 'withdrawn_at' => now(), 'withdrawn_by' => $writer->user_id, 'withdraw_reason' => null])->save();
            foreach ($this->offers->lockOthers($writer, $locked->id, OfferStatus::open()) as $o) {
                $this->writerWrite->run($o['companyId'], $writer, $locked->id,
                    fn () => $this->pause->freeze($o['id'], $locked->id, FreezeReason::Withdrawn, null, $writer->user_id));
            }
            $this->activity->account(ActivityEvent::StoryWithdrawn, $writer->user_id, $writer->user_id, ['story' => $locked->id]);

            return $locked;
        });
    }

    public static function editable(Story $story): bool
    {
        if ($story->status === StoryStatus::Optioned) {
            return false;
        }

        return ! ($story->status === StoryStatus::Withdrawn && $story->withdrawn_by !== null && $story->withdrawn_by !== $story->writer->user_id);
    }

    private function lock(Story $story): Story
    {
        $locked = Story::query()->whereKey($story->id)->lockForUpdate()->first();
        if (! $locked instanceof Story) {
            throw new StoryNotEditable;
        }

        return $locked;
    }

    /**
     * @param  array<string, string|null>  $fields
     * @return list<string> the columns that changed
     */
    private function fill(Story $story, array $fields): array
    {
        $changed = [];
        foreach (self::FIELDS as $key => $column) {
            if (! array_key_exists($key, $fields)) {
                continue;
            }
            $value = $fields[$key];
            if (in_array($column, ['title', 'logline', 'format', 'language', 'production_stage'], true)) {
                $value ??= $column === 'production_stage' ? 'concept' : '';
            }
            $story->setAttribute($column, $value);
            if ($story->isDirty($column)) {
                $changed[] = $column;
            }
        }

        return $changed;
    }
}
