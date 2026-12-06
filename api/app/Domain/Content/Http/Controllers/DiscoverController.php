<?php

namespace App\Domain\Content\Http\Controllers;

use App\Domain\Content\Enums\AccessStatus;
use App\Domain\Content\Enums\OfferStatus;
use App\Domain\Content\Enums\StoryStatus;
use App\Domain\Content\Exceptions\MaterialLocked;
use App\Domain\Content\Http\Requests\DiscoverRequest;
use App\Domain\Content\Http\Resources\LinkView;
use App\Domain\Content\Http\Resources\StoryCardResource;
use App\Domain\Content\Http\Resources\StoryDetailResource;
use App\Domain\Content\Http\Resources\StoryDetailView;
use App\Domain\Content\Http\Resources\StoryLinkResource;
use App\Domain\Content\Models\Offer;
use App\Domain\Content\Models\StoryAccessRequest;
use App\Domain\Content\Services\Discover;
use App\Domain\Content\Services\StoryMaterials;
use App\Support\Api\Attributes\ApiErrors;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The producer's Content (P4, run 1): Discover and a story's page, for a company's owners, admins
 * and members only (Clearance Q5): never an external, never a partner (403); a suspended company is
 * refused by the company check itself. A story that is not published, or whose writer is paused or
 * blocked, is not found (404). Gated materials are listed with their lock and open only through
 * StoryMaterials (tenancy X13).
 */
final class DiscoverController extends ContentController
{
    public function __construct(
        private readonly Discover $discover,
        private readonly StoryMaterials $materials,
        private readonly CurrentCompany $current,
    ) {}

    /** Published stories, newest first; search the public fields; filter; 24 a page (cursor). */
    public function index(DiscoverRequest $request): AnonymousResourceCollection
    {
        $this->internal();

        return StoryCardResource::collection($this->discover->search($request->filters())->cursorPaginate(Discover::PER_PAGE));
    }

    /**
     * A published story: its fields, the writer's pen name and its materials with their lock; the
     * company's own request and offer on it, and whether you may ask for access or make an offer.
     */
    public function show(Request $request, string $story): StoryDetailResource
    {
        $this->internal();
        $found = $this->discover->find($story) ?? throw new NotFoundHttpException;
        $companyId = $this->current->require();
        $own = $found->writer->user_id === self::actorId($request);
        $access = StoryAccessRequest::query()->where('story_id', $found->id)->orderByDesc('created_at')->orderByDesc('id')->first();
        $offer = Offer::query()->where('story_id', $found->id)->orderByRaw("status in ('awaiting_writer','awaiting_producer','accepted') desc")->orderByDesc('created_at')->first();
        $liveOffer = $offer !== null && in_array($offer->status, [OfferStatus::AwaitingWriter, OfferStatus::AwaitingProducer, OfferStatus::Accepted], true);
        $liveAccess = $access !== null && in_array($access->status, [AccessStatus::Pending, AccessStatus::Granted], true);
        $deal = [
            'access' => $access?->status->value,
            'offerId' => $offer?->id,
            'offerStatus' => $offer?->status->value,
            'ownStory' => $own,
            'canRequest' => ! $own && ! $liveAccess,
            'canOffer' => ! $own && ! $liveOffer && in_array($this->current->role(), ['owner', 'admin'], true)
                && in_array($found->status, [StoryStatus::Available, StoryStatus::Negotiating], true),
        ];

        return new StoryDetailResource(new StoryDetailView($found, $this->materials->forProducer($found, $companyId), $deal));
    }

    /** A link to a material you may open: 60 seconds (a video's playback 15 minutes). A gated one: 403. */
    #[ApiErrors(MaterialLocked::class)]
    public function link(Request $request, string $story, string $document): StoryLinkResource
    {
        $this->internal();
        $found = $this->discover->find($story) ?? throw new NotFoundHttpException;

        return new StoryLinkResource(LinkView::of($this->materials->link($found, $document, $this->current->require(), $request->boolean('download'))));
    }

    private function internal(): void
    {
        if ($this->current->partnerGrant() !== null || ! in_array($this->current->role(), ['owner', 'admin', 'member'], true)) {
            throw new AuthorizationException;
        }
    }
}
