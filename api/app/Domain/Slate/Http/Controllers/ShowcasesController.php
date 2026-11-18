<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Slate\Actions\ManageShowcases;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Http\Requests\ShowcaseRequest;
use App\Domain\Slate\Http\Resources\ShowcaseResource;
use App\Domain\Slate\Http\Resources\ShowcaseView;
use App\Domain\Slate\Models\Showcase;
use App\Domain\Slate\Services\Showcases;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Showcases (P2-04, QA4, DA-T14): owners, admins and members; externals and partners 403. A member
 * sees and changes only showcases whose projects they all see; adding a project they do not see is
 * refused (403), an archived one is 409 project_archived.
 */
final class ShowcasesController extends SlateController
{
    public function __construct(private readonly Showcases $showcases, private readonly ManageShowcases $manage) {}

    /** The showcases the person sees, newest first. */
    public function index(): AnonymousResourceCollection
    {
        $list = $this->showcases->list();
        $titles = $this->showcases->titles(array_values(array_unique(array_merge([], ...array_map(fn (array $e) => $e['projectIds'], $list)))));

        return ShowcaseResource::collection(array_map(fn (array $e) => $this->view($e['showcase'], $e['projectIds'], $titles), $list));
    }

    /** A new showcase: documents off unless asked (C1). */
    #[ApiErrors(ProjectArchived::class)]
    public function store(ShowcaseRequest $request): JsonResponse
    {
        $this->showcases->require();
        $projects = $this->showcases->choose($request->projectIds() ?? []);
        $fields = $request->fields();
        $showcase = $this->manage->create($fields['title'] ?? '', $fields['note'] ?? null, $projects, $fields['share_documents'] ?? false, $fields['expires_at'] ?? null, self::actorId($request));

        return (new ShowcaseResource($this->fresh($showcase)))->response()->setStatusCode(201);
    }

    #[ApiErrors(ProjectArchived::class)]
    public function update(ShowcaseRequest $request, string $showcase): ShowcaseResource
    {
        $found = $this->showcases->find($showcase) ?? throw new NotFoundHttpException;
        $ids = $request->projectIds();
        $projects = $ids === null ? null : $this->showcases->choose($ids);

        return new ShowcaseResource($this->fresh($this->manage->update($found['showcase'], $request->fields(), $projects, self::actorId($request))));
    }

    /** A new URL; the old one stops at once. */
    public function regenerate(Request $request, string $showcase): ShowcaseResource
    {
        $found = $this->showcases->find($showcase) ?? throw new NotFoundHttpException;

        return new ShowcaseResource($this->fresh($this->manage->regenerate($found['showcase'], self::actorId($request))));
    }

    /** Delete the showcase (soft, C2); its link stops at once. */
    public function destroy(Request $request, string $showcase): Response
    {
        $found = $this->showcases->find($showcase) ?? throw new NotFoundHttpException;
        $this->manage->delete($found['showcase'], self::actorId($request));

        return response()->noContent();
    }

    private function fresh(Showcase $showcase): ShowcaseView
    {
        $found = $this->showcases->find($showcase->id) ?? throw new NotFoundHttpException;

        return $this->view($found['showcase'], $found['projectIds'], $this->showcases->titles($found['projectIds']));
    }

    /**
     * @param  list<string>  $ids
     * @param  array<string, string>  $titles
     */
    private function view(Showcase $showcase, array $ids, array $titles): ShowcaseView
    {
        return new ShowcaseView($showcase, array_map(fn (string $id) => ['id' => $id, 'title' => $titles[$id] ?? ''], $ids));
    }
}
