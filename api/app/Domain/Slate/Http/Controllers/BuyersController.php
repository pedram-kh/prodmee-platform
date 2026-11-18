<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Slate\Actions\ManageSales;
use App\Domain\Slate\Exceptions\BuyerExists;
use App\Domain\Slate\Exceptions\BuyerHasPitches;
use App\Domain\Slate\Http\Requests\BuyerRequest;
use App\Domain\Slate\Http\Resources\BuyerResource;
use App\Domain\Slate\Http\Resources\BuyerView;
use App\Domain\Slate\Models\Buyer;
use App\Domain\Slate\Services\Sales;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The company's buyers (P2-04, QA2, QA11, DA-T12): every internal person reads and edits the list;
 * owners and admins delete a buyer without live pitches. Externals and partners: 403.
 */
final class BuyersController extends SlateController
{
    public function __construct(private readonly Sales $sales, private readonly ManageSales $manage) {}

    /** The buyers, by platform name, each with the number of pitches the person may see. */
    public function index(): AnonymousResourceCollection
    {
        $this->sales->require();
        /** @var array<string, int|string> $counts */
        $counts = $this->sales->pitches()->selectRaw('buyer_id, count(*) as n')->groupBy('buyer_id')->pluck('n', 'buyer_id')->all();
        $buyers = Buyer::query()->orderByRaw('lower(platform)')->get();

        return BuyerResource::collection($buyers->map(fn (Buyer $b) => new BuyerView($b, (int) ($counts[$b->id] ?? 0), $this->sales->deletesBuyers())));
    }

    /** Add a buyer; 409 buyer_exists when the platform name is taken (ignoring case). */
    #[ApiErrors(BuyerExists::class)]
    public function store(BuyerRequest $request): JsonResponse
    {
        $this->sales->require();
        /** @var array{platform: string, contact?: string|null, contactRole?: string|null, territory?: string|null, notes?: string|null} $fields */
        $fields = $request->validated();
        $buyer = $this->manage->createBuyer($fields, self::actorId($request));

        return (new BuyerResource(new BuyerView($buyer, 0, $this->sales->deletesBuyers())))->response()->setStatusCode(201);
    }

    #[ApiErrors(BuyerExists::class)]
    public function update(BuyerRequest $request, string $buyer): BuyerResource
    {
        $found = $this->sales->buyer($buyer) ?? throw new NotFoundHttpException;
        /** @var array<string, string|null> $fields */
        $fields = $request->validated();

        return new BuyerResource(new BuyerView($this->manage->updateBuyer($found, $fields, self::actorId($request)), $this->sales->pitches()->where('buyer_id', $found->id)->count(), $this->sales->deletesBuyers()));
    }

    /** Owners and admins; 409 buyer_has_pitches while it has live pitches. */
    #[ApiErrors(BuyerHasPitches::class)]
    public function destroy(Request $request, string $buyer): Response
    {
        $found = $this->sales->buyer($buyer) ?? throw new NotFoundHttpException;
        if (! $this->sales->deletesBuyers()) {
            throw new AuthorizationException;
        }
        $this->manage->deleteBuyer($found, self::actorId($request));

        return response()->noContent();
    }
}
