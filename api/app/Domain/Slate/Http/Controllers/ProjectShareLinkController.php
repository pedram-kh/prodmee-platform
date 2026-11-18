<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Slate\Actions\ManageShareLinks;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Http\Requests\ShareLinkRequest;
use App\Domain\Slate\Http\Resources\ShareLinkResource;
use App\Domain\Slate\Models\Project;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A project's share link (P2-04, QA4 = A): owners, admins and members on the project; never an
 * external or a partner (403). One live link per project (DA-T3). A project with no live link
 * answers 404 to everything but create.
 */
final class ProjectShareLinkController extends SlateController
{
    public function __construct(private readonly ManageShareLinks $links) {}

    /** The live link, with its URL to copy. */
    public function show(Project $project): ShareLinkResource
    {
        Gate::authorize('share', $project);

        return new ShareLinkResource($this->links->live($project) ?? throw new NotFoundHttpException);
    }

    /** Turn sharing on: 201 with a new link, or 200 with the live one. Documents are off unless asked (C1). */
    #[ApiErrors(ProjectArchived::class)]
    public function store(ShareLinkRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('share', $project);
        [$link, $created] = $this->links->create($project, $request->shareDocuments() ?? false, $request->expiresAt(), self::actorId($request));

        return (new ShareLinkResource($link))->response()->setStatusCode($created ? 201 : 200);
    }

    /** Change whether documents are shared, or the expiry (null: none). */
    #[ApiErrors(ProjectArchived::class)]
    public function update(ShareLinkRequest $request, Project $project): ShareLinkResource
    {
        Gate::authorize('share', $project);
        $link = $this->links->live($project) ?? throw new NotFoundHttpException;

        return new ShareLinkResource($this->links->update($project, $link, $request->shareDocuments(), $request->hasExpiry(), $request->expiresAt(), self::actorId($request)));
    }

    /** A new URL with the same settings; the old one stops at once. */
    #[ApiErrors(ProjectArchived::class)]
    public function regenerate(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('share', $project);
        $link = $this->links->live($project) ?? throw new NotFoundHttpException;

        return (new ShareLinkResource($this->links->regenerate($project, $link, self::actorId($request))))->response()->setStatusCode(200);
    }

    /** Stop sharing: the link stops at once. */
    public function destroy(Request $request, Project $project): Response
    {
        Gate::authorize('share', $project);
        $this->links->revoke($project, $this->links->live($project) ?? throw new NotFoundHttpException, self::actorId($request));

        return response()->noContent();
    }
}
