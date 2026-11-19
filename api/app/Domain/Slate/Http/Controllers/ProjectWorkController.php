<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Identity\Services\Profiles;
use App\Domain\Slate\Actions\ManageComments;
use App\Domain\Slate\Actions\ManageLinks;
use App\Domain\Slate\Actions\PartnerWrite;
use App\Domain\Slate\Actions\SetChecklistItem;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Http\Requests\ChecklistItemRequest;
use App\Domain\Slate\Http\Requests\CommentRequest;
use App\Domain\Slate\Http\Requests\LinkRequest;
use App\Domain\Slate\Http\Resources\CommentResource;
use App\Domain\Slate\Http\Resources\CommentView;
use App\Domain\Slate\Http\Resources\ProjectDetailResource;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectComment;
use App\Domain\Slate\Models\ProjectLink;
use App\Domain\Slate\Services\PartnerAccess;
use App\Domain\Slate\Services\ProjectPages;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Work on a project (P2-01, D7): the checklist, internal comments and links. Each change goes
 * through an action; an archived project answers 409 project_archived.
 */
final class ProjectWorkController extends SlateController
{
    public function __construct(private readonly ProjectPages $pages, private readonly PartnerAccess $partners, private readonly PartnerWrite $writes) {}

    /**
     * Tick or untick a checklist item; answers the project's page.
     */
    #[ApiErrors(ProjectArchived::class)]
    public function checklist(ChecklistItemRequest $request, Project $project, string $itemKey, SetChecklistItem $set): ProjectDetailResource
    {
        Gate::authorize('update', $project);
        $this->writes->run($project, fn () => $set($project, $itemKey, $request->boolean('done'), self::actorId($request)));

        return new ProjectDetailResource($this->pages->detail($project, self::user($request)));
    }

    /**
     * The project's internal comments, newest first (20 a page). An external is told nothing (404).
     */
    public function comments(Request $request, Project $project, Accounts $accounts, Profiles $profiles): AnonymousResourceCollection
    {
        if (Gate::denies('comment', $project)) {
            throw new NotFoundHttpException;
        }
        $request->validate(['cursor' => ['sometimes', 'string', 'max:500'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:50']]);
        // A partner with edit reads the owner's thread (D11; tenancy.md X5b).
        $page = $this->partners->rows($project, ProjectComment::class)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->cursorPaginate($request->integer('limit', 20), ['*'], 'cursor', $request->string('cursor')->toString() ?: null);

        return CommentResource::collection($this->views(array_values($page->items()), $project, self::user($request), $accounts, $profiles))
            ->additional(['meta' => ['nextCursor' => $page->nextCursor()?->encode()]]);
    }

    /**
     * Post an internal comment (never shown outside the company).
     */
    #[ApiErrors(ProjectArchived::class)]
    public function comment(CommentRequest $request, Project $project, ManageComments $comments, Accounts $accounts, Profiles $profiles): JsonResponse
    {
        Gate::authorize('comment', $project);
        $comment = $this->writes->run($project, fn () => $comments->add($project, $request->string('body')->toString(), self::actorId($request)));

        return (new CommentResource($this->views([$comment], $project, self::user($request), $accounts, $profiles)[0]))->response()->setStatusCode(201);
    }

    /**
     * Delete a comment (the author, an owner or an admin). It is kept, hidden.
     */
    #[ApiErrors(ProjectArchived::class)]
    public function deleteComment(Request $request, Project $project, string $comment, ManageComments $comments): Response
    {
        $found = $this->partners->rows($project, ProjectComment::class)->whereKey($comment)->first() ?? throw new NotFoundHttpException;
        Gate::authorize('deleteComment', [$project, $found]);
        $this->writes->run($project, fn () => $comments->delete($project, $found, self::actorId($request)));

        return response()->noContent();
    }

    /**
     * Add a link (`https://` is added when there is no scheme; http and https only; at most 50).
     */
    #[ApiErrors(ProjectArchived::class)]
    public function link(LinkRequest $request, Project $project, ManageLinks $links): ProjectDetailResource
    {
        Gate::authorize('update', $project);
        $label = $request->input('label');
        $this->writes->run($project, fn () => $links->add($project, is_string($label) ? $label : null, $request->string('url')->toString(), self::actorId($request)));

        return new ProjectDetailResource($this->pages->detail($project, self::user($request)));
    }

    /**
     * Remove a link (kept, hidden).
     */
    #[ApiErrors(ProjectArchived::class)]
    public function unlink(Request $request, Project $project, string $link, ManageLinks $links): ProjectDetailResource
    {
        Gate::authorize('update', $project);
        $found = $this->partners->rows($project, ProjectLink::class)->whereKey($link)->whereNull('collection')->first() ?? throw new NotFoundHttpException;
        $this->writes->run($project, fn () => $links->remove($project, $found, self::actorId($request)));

        return new ProjectDetailResource($this->pages->detail($project, self::user($request)));
    }

    /**
     * @param  list<ProjectComment>  $comments
     * @return list<CommentView>
     */
    private function views(array $comments, Project $project, Authenticatable $user, Accounts $accounts, Profiles $profiles): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn (ProjectComment $c) => $c->author_id, $comments), 'is_string')));
        $people = $accounts->summaries($ids);
        $cards = $profiles->cards($ids);
        $gate = Gate::forUser($user);

        return array_map(fn (ProjectComment $c) => new CommentView(
            $c,
            $c->author_id === null ? null : ($people[$c->author_id] ?? null),
            $c->author_id === null ? null : ($cards[$c->author_id] ?? null),
            ! $project->trashed() && $gate->allows('deleteComment', [$project, $c]),
        ), $comments);
    }
}
