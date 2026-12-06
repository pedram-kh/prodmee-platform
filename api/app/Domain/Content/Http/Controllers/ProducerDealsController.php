<?php

namespace App\Domain\Content\Http\Controllers;

use App\Domain\Content\Actions\ManageOffers;
use App\Domain\Content\Actions\RequestAccess;
use App\Domain\Content\Enums\OfferStatus;
use App\Domain\Content\Exceptions\AccessExists;
use App\Domain\Content\Exceptions\OfferExists;
use App\Domain\Content\Exceptions\OfferNotOpen;
use App\Domain\Content\Exceptions\OwnStory;
use App\Domain\Content\Exceptions\StoryNotAvailable;
use App\Domain\Content\Http\Requests\AccessRequestRequest;
use App\Domain\Content\Http\Requests\MakeOfferRequest;
use App\Domain\Content\Http\Requests\OfferAnswerRequest;
use App\Domain\Content\Http\Resources\ContentCountsResource;
use App\Domain\Content\Http\Resources\ContentCountsView;
use App\Domain\Content\Http\Resources\OfferResource;
use App\Domain\Content\Models\Offer;
use App\Domain\Content\Models\OfferMessage;
use App\Domain\Content\Services\Discover;
use App\Domain\Content\Services\OfferViews;
use App\Support\Api\Attributes\ApiErrors;
use App\Support\Api\RateLimited;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The producer's side of deals (P4 run 2), in the current company (S1): access requests by any
 * internal person; offers made, revised and withdrawn by owners and admins (P7 = A); the company's
 * offers and their threads read by every internal person. Never an external or a partner (403).
 * Another company's offer, or a story not published, is 404.
 */
final class ProducerDealsController extends ContentController
{
    public function __construct(
        private readonly CurrentCompany $current,
        private readonly Discover $discover,
        private readonly RequestAccess $requestAccess,
        private readonly ManageOffers $offers,
        private readonly OfferViews $views,
    ) {}

    /** Ask the writer for the story's gated materials (the confidentiality note ticked). */
    #[ApiErrors(OwnStory::class, AccessExists::class, StoryNotAvailable::class, RateLimited::class)]
    public function requestAccess(AccessRequestRequest $request, string $story): JsonResponse
    {
        $this->internal();
        $found = $this->discover->find($story) ?? throw new NotFoundHttpException;
        $made = ($this->requestAccess)($found, $this->current->require(), self::actorId($request));

        return response()->json(['data' => ['id' => $made->id, 'status' => $made->status->value]], 201);
    }

    /** Make an offer on a story (owners and admins). */
    #[ApiErrors(OwnStory::class, OfferExists::class, StoryNotAvailable::class, RateLimited::class)]
    public function store(MakeOfferRequest $request, string $story): JsonResponse
    {
        $this->dealMaker();
        $found = $this->discover->find($story) ?? throw new NotFoundHttpException;
        $offer = $this->offers->make($found, $this->current->require(), self::actorId($request), $request->offer());

        return $this->room($offer->id)->response()->setStatusCode(201);
    }

    /** The company's offers: those waiting for you first, then the newest. */
    public function index(): AnonymousResourceCollection
    {
        $this->internal();
        $list = Offer::query()->with('story.writer')
            ->orderByRaw("status = 'awaiting_producer' desc")->orderByDesc('updated_at')->orderByDesc('id')->limit(200)->get();

        return OfferResource::collection($this->views->list($list, 'producer'));
    }

    /**
     * One of the company's offers, with its thread (the deal room).
     *
     * @throws NotFoundHttpException not one of the company's offers
     */
    public function show(string $offer): OfferResource
    {
        $this->internal();

        return $this->room($offer);
    }

    /** Answer the writer's counter with revised terms (owners and admins). */
    #[ApiErrors(OfferNotOpen::class, RateLimited::class)]
    public function revise(OfferAnswerRequest $request, string $offer): OfferResource
    {
        $this->dealMaker();
        $found = Offer::query()->whereKey($offer)->first() ?? throw new NotFoundHttpException;
        $this->offers->revise($found, $this->current->require(), self::actorId($request), $request->terms(), $request->note());

        return $this->room($offer);
    }

    /** Withdraw an open or paused offer (owners and admins). */
    #[ApiErrors(OfferNotOpen::class)]
    public function withdraw(Request $request, string $offer): OfferResource
    {
        $this->dealMaker();
        $found = Offer::query()->whereKey($offer)->first() ?? throw new NotFoundHttpException;
        $this->offers->withdraw($found, $this->current->require(), self::actorId($request));

        return $this->room($offer);
    }

    /** The Content badge: offers waiting for the company's answer. */
    public function counts(): ContentCountsResource
    {
        $this->internal();

        return new ContentCountsResource(new ContentCountsView(Offer::query()->where('status', OfferStatus::AwaitingProducer->value)->count(), 0));
    }

    private function room(string $id): OfferResource
    {
        $offer = Offer::query()->with('story.writer')->whereKey($id)->first() ?? throw new NotFoundHttpException;
        $messages = OfferMessage::query()->where('offer_id', $offer->id)->orderBy('created_at')->orderBy('id')->get();

        return new OfferResource($this->views->room($offer, 'producer', $messages));
    }

    private function internal(): void
    {
        if ($this->current->partnerGrant() !== null || ! in_array($this->current->role(), ['owner', 'admin', 'member'], true)) {
            throw new AuthorizationException;
        }
    }

    private function dealMaker(): void
    {
        if ($this->current->partnerGrant() !== null || ! in_array($this->current->role(), ['owner', 'admin'], true)) {
            throw new AuthorizationException;
        }
    }
}
