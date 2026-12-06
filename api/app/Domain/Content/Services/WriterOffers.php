<?php

namespace App\Domain\Content\Services;

use App\Domain\Content\Enums\OfferStatus;
use App\Domain\Content\Models\Offer;
use App\Domain\Content\Models\OfferMessage;
use App\Domain\Content\Models\WriterProfile;
use App\Support\Tenancy\CompanyScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Tenancy X1 (P4 run 2): the offers of any company on the reader's own stories, and their threads.
 * Every read joins the story and requires its `writer_id` to be the reader's writer profile, so an
 * offer id from input never reaches another writer's deal. Also: the competing open offers of the
 * writer's story (ids and companies, `FOR UPDATE`) for an exclusive accept's freeze and a
 * withdrawal's pause; and the count of open offers on a story (no row), for the story's status.
 * Never another company row: the companies' names come from Tenancy's `Companies::names`.
 */
final class WriterOffers
{
    /** @return Builder<Offer> offers on the writer's stories, any company */
    private static function mine(WriterProfile $writer): Builder
    {
        return Offer::query()->withoutGlobalScope(CompanyScope::class)
            ->select('offers.*')
            ->join('stories', 'stories.id', '=', 'offers.story_id')
            ->where('stories.writer_id', $writer->id);
    }

    /** @return Collection<int, Offer> newest first, the story loaded */
    public function list(WriterProfile $writer, ?string $storyId = null): Collection
    {
        return self::mine($writer)->with('story')
            ->when($storyId !== null, fn (Builder $q) => $q->where('offers.story_id', $storyId))
            ->orderByDesc('offers.updated_at')->orderByDesc('offers.id')->get();
    }

    public function find(WriterProfile $writer, string $offerId): ?Offer
    {
        return self::mine($writer)->with('story')->where('offers.id', $offerId)->first();
    }

    /** Inside a write's transaction: the offer, re-read and locked, still on the writer's story. */
    public function lock(WriterProfile $writer, string $offerId): ?Offer
    {
        return self::mine($writer)->where('offers.id', $offerId)->lockForUpdate()->first();
    }

    /** @return Collection<int, OfferMessage> the thread, oldest first */
    public function thread(WriterProfile $writer, Offer $offer): Collection
    {
        if ($this->find($writer, $offer->id) === null) {
            return new Collection;
        }

        return OfferMessage::query()->withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $offer->company_id)->where('offer_id', $offer->id)
            ->orderBy('created_at')->orderBy('id')->get();
    }

    /**
     * Inside a write's transaction: the writer's story's offers in the given states, except one,
     * locked (ids and companies only are used; each is re-read inside its company under S10).
     *
     * @param  list<string>  $statuses
     * @return list<array{id: string, companyId: string}>
     */
    public function lockOthers(WriterProfile $writer, string $storyId, array $statuses, ?string $exceptId = null): array
    {
        $rows = self::mine($writer)->where('offers.story_id', $storyId)->whereIn('offers.status', $statuses)
            ->when($exceptId !== null, fn (Builder $q) => $q->where('offers.id', '<>', $exceptId))
            ->orderBy('offers.id')->lockForUpdate()->get(['offers.id', 'offers.company_id']);

        return array_values($rows->map(fn (Offer $o) => ['id' => $o->id, 'companyId' => $o->company_id])->all());
    }

    /** How many offers on a story are open, in any company (a number only; the story's status). */
    public static function openCount(string $storyId): int
    {
        return Offer::query()->withoutGlobalScope(CompanyScope::class)
            ->where('story_id', $storyId)->whereIn('status', OfferStatus::open())->count();
    }

    /** Offers waiting for the writer's answer (the Offers badge). */
    public function awaitingCount(WriterProfile $writer): int
    {
        return self::mine($writer)->where('offers.status', OfferStatus::AwaitingWriter->value)->count();
    }
}
