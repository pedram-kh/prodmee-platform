<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Slate\Actions\ManageProjectOptions;
use App\Domain\Slate\Exceptions\OptionInUse;
use App\Domain\Slate\Http\Requests\CreateProjectOptionRequest;
use App\Domain\Slate\Http\Requests\UpdateProjectOptionRequest;
use App\Domain\Slate\Http\Resources\OptionView;
use App\Domain\Slate\Http\Resources\ProjectOptionResource;
use App\Domain\Slate\Models\ProjectOption;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The company's own formats and genres (P2-01, C7; addendum A2). Every member who works on
 * projects reads them (the dropdowns); owners and admins add, rename, hide, show and delete them.
 * `kind` is `formats` or `genres`; another company's option answers 404.
 */
final class ProjectOptionsController extends SlateController
{
    public function __construct(private readonly ManageProjectOptions $options) {}

    /**
     * The company's own formats and genres, with how many projects use each.
     *
     * @response array{data: array{formats: list<array{id: string, kind: string, name: string, hidden: bool, usage: int}>, genres: list<array{id: string, kind: string, name: string, hidden: bool, usage: int}>}}
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ProjectOption::class);
        $data = [];
        foreach (['format' => 'formats', 'genre' => 'genres'] as $kind => $key) {
            $usage = $this->options->usageOf($kind);
            $model = ManageProjectOptions::model($kind);
            $views = $model::query()->orderByRaw('lower(name)')->orderBy('id')->get()
                ->map(fn (ProjectOption $o) => new OptionView($o, $usage[$o->id] ?? 0))->values()->all();
            $data[$key] = ProjectOptionResource::collection($views)->toArray($request);
        }

        return new JsonResponse(['data' => $data]);
    }

    /**
     * Add a format or genre of your company's own (owners and admins).
     */
    public function store(CreateProjectOptionRequest $request, string $kind): JsonResponse
    {
        Gate::authorize('manage', ProjectOption::class);
        $option = $this->options->create(self::kind($kind), $request->name(), self::actorId($request));

        return (new ProjectOptionResource(new OptionView($option, 0)))->response()->setStatusCode(201);
    }

    /**
     * Rename, hide or show one (owners and admins). A rename shows on every project at once.
     */
    public function update(UpdateProjectOptionRequest $request, string $kind, string $option): ProjectOptionResource
    {
        Gate::authorize('manage', ProjectOption::class);
        $found = self::find($kind, $option);
        $this->options->update($found, $request->name(), $request->hidden(), self::actorId($request));

        return new ProjectOptionResource(new OptionView($found, $this->options->usage($found)));
    }

    /**
     * Delete one that no project uses (owners and admins); in use, hide it instead.
     */
    #[ApiErrors(OptionInUse::class)]
    public function destroy(Request $request, string $kind, string $option): Response
    {
        Gate::authorize('manage', ProjectOption::class);
        $this->options->delete(self::find($kind, $option), self::actorId($request));

        return response()->noContent();
    }

    private static function kind(string $kind): string
    {
        return match ($kind) {
            'formats' => 'format',
            'genres' => 'genre',
            default => throw new NotFoundHttpException,
        };
    }

    private static function find(string $kind, string $id): ProjectOption
    {
        $model = ManageProjectOptions::model(self::kind($kind));
        $option = $model::query()->whereKey($id)->first();
        if (! $option instanceof ProjectOption) {
            throw new NotFoundHttpException;
        }

        return $option;
    }
}
