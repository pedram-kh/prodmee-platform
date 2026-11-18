<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Slate\Actions\ManageSales;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Http\Requests\PitchRequest;
use App\Domain\Slate\Http\Requests\PitchUpdateRequest;
use App\Domain\Slate\Http\Resources\PitchResource;
use App\Domain\Slate\Http\Resources\PitchView;
use App\Domain\Slate\Models\Buyer;
use App\Domain\Slate\Models\Pitch;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\Sales;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The sales pipeline (P2-04, QA2, QA3, QA12): owners and admins see every pitch, a member the
 * pitches of the projects they are on; everyone who sees a pitch may change it. Externals and
 * partners: 403. A pitch on an archived project: 409 project_archived.
 */
final class PitchesController extends SlateController
{
    public function __construct(private readonly Sales $sales, private readonly ManageSales $manage) {}

    /** The pitches the person may see, filtered by project, buyer or status; newest contact first. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->sales->require();
        $request->validate([
            'filter.project' => ['sometimes', 'uuid'],
            'filter.buyer' => ['sometimes', 'uuid'],
            'filter.status' => ['sometimes', 'string', Rule::in(Pitch::STATUSES)],
        ]);
        $query = $this->sales->pitches();
        foreach (['project' => 'project_id', 'buyer' => 'buyer_id', 'status' => 'status'] as $key => $column) {
            $value = $request->input('filter.'.$key);
            if (is_string($value)) {
                $query->where('pitches.'.$column, $value);
            }
        }
        /** @var list<Pitch> $pitches */
        $pitches = $query->orderByRaw('last_contact_on desc nulls last')->orderByDesc('updated_at')->limit(1000)->get()->all();

        return PitchResource::collection($this->resources($pitches));
    }

    /** Pitch a project the person sees (the company's own, live) to a buyer of the company. */
    #[ApiErrors(ProjectArchived::class)]
    public function store(PitchRequest $request): JsonResponse
    {
        $project = $this->sales->project($request->string('projectId')->toString())
            ?? throw ValidationException::withMessages(['projectId' => __('validation.exists', ['attribute' => 'projectId'])]);
        $buyer = $this->sales->buyer($request->string('buyerId')->toString())
            ?? throw ValidationException::withMessages(['buyerId' => __('validation.exists', ['attribute' => 'buyerId'])]);
        /** @var array{status?: string, lastContactOn?: string|null, nextStep?: string|null} $fields */
        $fields = $request->safe()->only(['status', 'lastContactOn', 'nextStep']);
        $pitch = $this->manage->createPitch($project, $buyer, $fields, self::actorId($request));

        return $this->resources([$pitch])[0]->response()->setStatusCode(201);
    }

    #[ApiErrors(ProjectArchived::class)]
    public function update(PitchUpdateRequest $request, string $pitch): PitchResource
    {
        $found = $this->sales->pitch($pitch) ?? throw new NotFoundHttpException;
        $buyer = null;
        if ($request->has('buyerId')) {
            $buyer = $this->sales->buyer($request->string('buyerId')->toString())
                ?? throw ValidationException::withMessages(['buyerId' => __('validation.exists', ['attribute' => 'buyerId'])]);
        }
        /** @var array{status?: string, lastContactOn?: string|null, nextStep?: string|null} $fields */
        $fields = $request->safe()->only(['status', 'lastContactOn', 'nextStep']);
        $updated = $this->manage->updatePitch($found, $this->projectOf($found), $buyer, $fields, self::actorId($request));

        return $this->resources([$updated])[0];
    }

    #[ApiErrors(ProjectArchived::class)]
    public function destroy(Request $request, string $pitch): Response
    {
        $found = $this->sales->pitch($pitch) ?? throw new NotFoundHttpException;
        $this->manage->deletePitch($found, $this->projectOf($found), self::actorId($request));

        return response()->noContent();
    }

    private function projectOf(Pitch $pitch): Project
    {
        return Project::query()->withTrashed()->findOrFail($pitch->project_id);
    }

    /**
     * @param  list<Pitch>  $pitches
     * @return list<PitchResource>
     */
    private function resources(array $pitches): array
    {
        $projectIds = array_values(array_unique(array_map(fn (Pitch $p) => $p->project_id, $pitches)));
        $buyerIds = array_values(array_unique(array_map(fn (Pitch $p) => $p->buyer_id, $pitches)));
        /** @var array<string, string> $titles */
        $titles = Project::query()->withTrashed()->whereIn('id', $projectIds)->pluck('title', 'id')->all();
        /** @var array<string, string> $platforms */
        $platforms = Buyer::query()->withTrashed()->whereIn('id', $buyerIds)->pluck('platform', 'id')->all();

        return array_map(fn (Pitch $p) => new PitchResource(new PitchView($p, $titles[$p->project_id] ?? '', $platforms[$p->buyer_id] ?? '')), $pitches);
    }
}
