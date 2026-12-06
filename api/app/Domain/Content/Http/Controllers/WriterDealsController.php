<?php

namespace App\Domain\Content\Http\Controllers;

use App\Domain\Content\Actions\WriterAccess;
use App\Domain\Content\Actions\WriterDeals;
use App\Domain\Content\Exceptions\OfferNotOpen;
use App\Domain\Content\Exceptions\RequestNotOpen;
use App\Domain\Content\Exceptions\StoryNotAvailable;
use App\Domain\Content\Http\Requests\OfferAnswerRequest;
use App\Domain\Content\Http\Resources\AccessRequestResource;
use App\Domain\Content\Http\Resources\AccessRequestView;
use App\Domain\Content\Http\Resources\ContentCountsResource;
use App\Domain\Content\Http\Resources\ContentCountsView;
use App\Domain\Content\Http\Resources\OfferResource;
use App\Domain\Content\Services\OfferViews;
use App\Domain\Content\Services\WriterOffers;
use App\Domain\Content\Services\WriterRequests;
use App\Domain\Identity\Services\Accounts;
use App\Domain\Tenancy\Services\Companies;
use App\Support\Api\Attributes\ApiErrors;
use App\Support\Api\RateLimited;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The writer's side of deals (P4 run 2), with no current company: the offers on the writer's own
 * stories and their threads (tenancy X1), the access requests on them (X2), and the writer's
 * answers (setter S10). An offer or request on another writer's story is never found (404).
 */
final class WriterDealsController extends ContentController
{
    public function __construct(
        private readonly WriterOffers $offers,
        private readonly WriterRequests $requests,
        private readonly WriterDeals $deals,
        private readonly WriterAccess $access,
        private readonly OfferViews $views,
        private readonly Companies $companies,
        private readonly Accounts $accounts,
    ) {}

    /** Offers on your stories (optionally one story's): those waiting for you first, then the newest. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $writer = self::writer($request);
        $story = $request->query('story');
        $list = $this->offers->list($writer, is_string($story) && preg_match('/^[0-9a-f-]{36}$/i', $story) === 1 ? $story : null);
        $list->each(fn ($o) => $o->story->setRelation('writer', $writer));
        $sorted = $list->sortBy(fn ($o) => $o->status->value === 'awaiting_writer' ? 0 : 1)->values();

        return OfferResource::collection($this->views->list($sorted, 'writer'));
    }

    /**
     * One offer with its thread (the offer room).
     *
     * @throws NotFoundHttpException not an offer on one of your stories
     */
    public function show(Request $request, string $offer): OfferResource
    {
        return $this->room($request, $offer);
    }

    /** Counter the offer: your terms and a note (it goes back to the producer). */
    #[ApiErrors(OfferNotOpen::class, StoryNotAvailable::class, RateLimited::class)]
    public function counter(OfferAnswerRequest $request, string $offer): OfferResource
    {
        $this->deals->counter(self::writer($request), $offer, $request->terms(), $request->note());

        return $this->room($request, $offer);
    }

    /** Accept the offer: the deal is recorded and the story becomes a project in the producer's slate. */
    #[ApiErrors(OfferNotOpen::class, StoryNotAvailable::class)]
    public function accept(OfferAnswerRequest $request, string $offer): OfferResource
    {
        $this->deals->accept(self::writer($request), $offer, $request->note());

        return $this->room($request, $offer);
    }

    /** Decline the offer. */
    #[ApiErrors(OfferNotOpen::class, StoryNotAvailable::class)]
    public function decline(OfferAnswerRequest $request, string $offer): OfferResource
    {
        $this->deals->decline(self::writer($request), $offer, $request->note());

        return $this->room($request, $offer);
    }

    /**
     * The access requests on one of your stories: pending first.
     *
     * @throws NotFoundHttpException not one of your stories
     */
    public function requests(Request $request, string $story): AnonymousResourceCollection
    {
        $found = self::ownStory($request, $story);
        $rows = $this->requests->forStory(self::writer($request), $found->id);
        $companyIds = [];
        $personIds = [];
        foreach ($rows as $r) {
            $companyIds[$r->company_id] = true;
            if ($r->requested_by !== null) {
                $personIds[$r->requested_by] = true;
            }
        }
        $names = $this->companies->names(array_keys($companyIds));
        $people = $this->accounts->summaries(array_keys($personIds));
        $views = [];
        foreach ($rows as $r) {
            $views[] = new AccessRequestView($r, $names[$r->company_id] ?? '', $r->requested_by === null ? null : ($people[$r->requested_by]->name ?? null));
        }

        return AccessRequestResource::collection($views);
    }

    /**
     * Grant, decline (a pending request) or revoke (a granted one).
     *
     * @throws NotFoundHttpException not a request on one of your stories
     */
    #[ApiErrors(RequestNotOpen::class)]
    public function answerRequest(Request $request, string $accessRequest, string $answer): AccessRequestResource
    {
        $writer = self::writer($request);
        $saved = $this->access->answer($writer, $accessRequest, $answer);
        $name = $this->companies->names([$saved->company_id])[$saved->company_id] ?? '';
        $person = $saved->requested_by === null ? null : ($this->accounts->summaries([$saved->requested_by])[$saved->requested_by]->name ?? null);

        return new AccessRequestResource(new AccessRequestView($saved, $name, $person));
    }

    /** Your badges: offers waiting for your answer and pending access requests. */
    public function counts(Request $request): ContentCountsResource
    {
        $writer = self::writer($request);

        return new ContentCountsResource(new ContentCountsView($this->offers->awaitingCount($writer), $this->requests->pendingCount($writer)));
    }

    private function room(Request $request, string $offerId): OfferResource
    {
        $writer = self::writer($request);
        $offer = $this->offers->find($writer, $offerId) ?? throw new NotFoundHttpException;
        $offer->story->setRelation('writer', $writer);

        return new OfferResource($this->views->room($offer, 'writer', $this->offers->thread($writer, $offer)));
    }
}
