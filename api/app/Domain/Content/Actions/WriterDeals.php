<?php

namespace App\Domain\Content\Actions;

use App\Domain\Content\Enums\DealType;
use App\Domain\Content\Enums\FreezeReason;
use App\Domain\Content\Enums\OfferStatus;
use App\Domain\Content\Enums\StoryStatus;
use App\Domain\Content\Exceptions\OfferNotOpen;
use App\Domain\Content\Exceptions\StoryNotAvailable;
use App\Domain\Content\Models\Offer;
use App\Domain\Content\Models\OfferMessage;
use App\Domain\Content\Models\Story;
use App\Domain\Content\Models\WriterProfile;
use App\Domain\Content\Services\ContentLists;
use App\Domain\Content\Services\WriterOffers;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use App\Domain\Slate\Services\DealProjects;
use App\Support\Api\RateLimited;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The writer's answers to an offer (P4 run 2, P6, P7, P8; Clearance Q1). Each runs in one
 * transaction: the story row locked first (the writer's own, `FOR UPDATE`), then the offer re-read
 * and locked through tenancy X1 (still on that story, still awaiting the writer), then the write
 * into the offer's company inside setter S10 (WriterWrite). The writer's account log is written
 * after S10 has ended; the other side is told after commit.
 *
 * Accept: the offer → accepted; a development project in the offer's company (the story's fields as
 * data, `proprietary`, `origin = content`, `story_id`, one person; Slate's DealProjects) and the
 * offer's `project_id`. Exclusive: the story → optioned, and every other open offer on it is paused
 * (`frozen`, reason `optioned`), each inside its own company under S10. Not exclusive: the story's
 * status follows its open offers. Two accepts at once: the second waits on the story lock, then
 * finds the story optioned (409 story_not_available) or its offer no longer open (409).
 *
 * P4 run 3 (V4e, Pedram 2026-12-07): the project takes the story's format and genre only when each
 * is one of the Slate's built-in codes. Otherwise (an option the platform admin added) the format is
 * the Slate's `other` (a project needs one, `projects_one_format`), the genre is left empty, and the
 * story's own names are written into the project's notes line after the deal note: nothing is lost,
 * and S10 still writes only its one project row.
 */
final class WriterDeals
{
    public function __construct(
        private readonly WriterOffers $offers,
        private readonly WriterWrite $writerWrite,
        private readonly PauseOffers $pause,
        private readonly DealProjects $projects,
        private readonly Activity $activity,
        private readonly Notifications $notifications,
        private readonly ContentLists $lists,
    ) {}

    /** @param  list<array{label: string, value: string}>  $terms */
    public function counter(WriterProfile $writer, string $offerId, array $terms, ?string $note): Offer
    {
        self::limit('writer', $offerId);

        return $this->answer($writer, $offerId, function (Offer $o, Story $story) use ($writer, $terms, $note): void {
            $o->forceFill(['status' => OfferStatus::AwaitingProducer] + ($terms === [] ? [] : ['terms' => $terms]))->save();
            OfferMessage::query()->create(['offer_id' => $o->id, 'side' => 'writer', 'author_id' => $writer->user_id, 'kind' => 'counter', 'terms' => $terms === [] ? null : $terms, 'note' => $note]);
            $this->activity->company(ActivityEvent::OfferCountered, $writer->user_id, 'offer', $o->id, ['story' => $story->id, 'offer' => $o->id, 'company' => $o->company_id]);
        }, ActivityEvent::OfferCountered, NotificationType::ContentOfferCountered);
    }

    public function decline(WriterProfile $writer, string $offerId, ?string $note): Offer
    {
        return $this->answer($writer, $offerId, function (Offer $o, Story $story) use ($writer, $note): void {
            $o->forceFill(['status' => OfferStatus::Declined])->save();
            OfferMessage::query()->create(['offer_id' => $o->id, 'side' => 'writer', 'author_id' => $writer->user_id, 'kind' => 'decline', 'note' => $note]);
            $this->activity->company(ActivityEvent::OfferDeclined, $writer->user_id, 'offer', $o->id, ['story' => $story->id, 'offer' => $o->id, 'company' => $o->company_id]);
        }, ActivityEvent::OfferDeclined, NotificationType::ContentOfferDeclined);
    }

    public function accept(WriterProfile $writer, string $offerId, ?string $note): Offer
    {
        return $this->answer($writer, $offerId, function (Offer $o, Story $story) use ($writer, $note): void {
            $codes = $this->projectCodes($story);
            $projectId = $this->projects->create([
                'title' => $story->title, 'format' => $codes['format'], 'genre' => $codes['genre'], 'language' => $story->language,
                'logline' => $story->logline, 'tagline' => $story->tagline, 'concept' => $story->concept,
                'why_now' => $story->why_now, 'references_text' => $story->references_text,
            ], $story->id, $o->created_by, $writer->user_id, self::projectNote($writer, $o->deal_type).$codes['note']);
            $o->forceFill(['status' => OfferStatus::Accepted, 'accepted_at' => now(), 'project_id' => $projectId])->save();
            OfferMessage::query()->create(['offer_id' => $o->id, 'side' => 'writer', 'author_id' => $writer->user_id, 'kind' => 'accept', 'note' => $note]);
            $this->activity->company(ActivityEvent::OfferAccepted, $writer->user_id, 'offer', $o->id, ['story' => $story->id, 'offer' => $o->id, 'company' => $o->company_id, 'project' => $projectId]);
        }, ActivityEvent::OfferAccepted, NotificationType::ContentOfferAccepted);
    }

    /**
     * @param  Closure(Offer, Story): void  $write  runs inside setter S10, in the offer's company
     */
    private function answer(WriterProfile $writer, string $offerId, Closure $write, ActivityEvent $event, NotificationType $notice): Offer
    {
        return DB::transaction(function () use ($writer, $offerId, $write, $event, $notice): Offer {
            $found = $this->offers->find($writer, $offerId) ?? throw new NotFoundHttpException;
            $story = Story::query()->whereKey($found->story_id)->where('writer_id', $writer->id)->lockForUpdate()->first()
                ?? throw new NotFoundHttpException;
            $offer = $this->offers->lock($writer, $offerId) ?? throw new NotFoundHttpException;
            if ($offer->status !== OfferStatus::AwaitingWriter || $offer->story_id !== $story->id) {
                throw new OfferNotOpen;
            }
            if (! in_array($story->status, [StoryStatus::Available, StoryStatus::Negotiating], true)) {
                throw new StoryNotAvailable;
            }

            $this->writerWrite->run($offer->company_id, $writer, $story->id, fn () => $write($offer, $story));

            if ($event === ActivityEvent::OfferAccepted && $offer->exclusive) {
                $story->forceFill(['status' => StoryStatus::Optioned])->save();
                foreach ($this->offers->lockOthers($writer, $story->id, OfferStatus::open(), $offer->id) as $other) {
                    $this->writerWrite->run($other['companyId'], $writer, $story->id,
                        fn () => $this->pause->freeze($other['id'], $story->id, FreezeReason::Optioned, $offer->id, $writer->user_id));
                }
            } else {
                SettleStory::settle($story);
            }

            $this->activity->account($event, $writer->user_id, $writer->user_id, ['story' => $story->id, 'offer' => $offer->id, 'company' => $offer->company_id]
                + ($event === ActivityEvent::OfferAccepted && $offer->project_id !== null ? ['project' => $offer->project_id] : []));
            if ($offer->created_by !== null) {
                $this->notifications->notify($notice, $offer->created_by, $writer->user_id, $offer->company_id, ['story' => $story->id, 'offer' => $offer->id]);
            }

            return $offer;
        });
    }

    /** Counters and revisions: 30 an hour per offer and side (plan limits). */
    public static function limit(string $side, string $offerId): void
    {
        $key = "offer-answers:{$side}:{$offerId}";
        if (RateLimiter::tooManyAttempts($key, 30)) {
            throw new RateLimited(RateLimiter::availableIn($key));
        }
        RateLimiter::hit($key, 3600);
    }

    /**
     * V4e: the Slate's codes for the project, and what the notes line keeps of the story's own.
     *
     * @return array{format: string, genre: string|null, note: string}
     */
    private function projectCodes(Story $story): array
    {
        $note = '';
        $format = $story->format;
        if (! $this->lists->isSlateCode('format', $format)) {
            $note .= ' · '.__('content.deal_project_format', ['name' => $this->lists->name('format', $format, app()->getLocale())]);
            $format = 'other';
        }
        $genre = $story->genre;
        if ($genre !== null && ! $this->lists->isSlateCode('genre', $genre)) {
            $note .= ' · '.__('content.deal_project_genre', ['name' => $this->lists->name('genre', $genre, app()->getLocale())]);
            $genre = null;
        }

        return ['format' => $format, 'genre' => $genre, 'note' => $note];
    }

    private static function projectNote(WriterProfile $writer, DealType $type): string
    {
        return __('content.deal_project_note', ['pen' => $writer->pen_name, 'type' => __('content.deal_types.'.$type->value)]);
    }
}
