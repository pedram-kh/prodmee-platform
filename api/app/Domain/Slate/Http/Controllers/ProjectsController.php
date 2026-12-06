<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Greenlight\Services\GreenlightStatuses;
use App\Domain\Slate\Actions\ArchiveProject;
use App\Domain\Slate\Actions\CreateProject;
use App\Domain\Slate\Actions\MoveProjectStage;
use App\Domain\Slate\Actions\PartnerWrite;
use App\Domain\Slate\Actions\ProjectCover;
use App\Domain\Slate\Actions\UpdateProject;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Exceptions\StageConflict;
use App\Domain\Slate\Http\Requests\ListProjectsRequest;
use App\Domain\Slate\Http\Requests\MoveStageRequest;
use App\Domain\Slate\Http\Requests\ProjectRequest;
use App\Domain\Slate\Http\Requests\RestoreProjectRequest;
use App\Domain\Slate\Http\Resources\ProjectCard;
use App\Domain\Slate\Http\Resources\ProjectDetailResource;
use App\Domain\Slate\Http\Resources\ProjectPersonResource;
use App\Domain\Slate\Http\Resources\ProjectResource;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\OptionChoices;
use App\Domain\Slate\Services\PartnerAccess;
use App\Domain\Slate\Services\ProjectAccess;
use App\Domain\Slate\Services\ProjectPages;
use App\Domain\Slate\Services\ProjectPeople;
use App\Domain\Slate\Services\ProjectQuery;
use App\Domain\Tenancy\Services\Companies;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Projects of the company named in X-Company (P2-01, D3, D6). A project you cannot see, or of
 * another company, answers 404 (the binding resolves through ProjectAccess). An archived project
 * is readable; changing it answers 409 project_archived.
 */
final class ProjectsController extends SlateController
{
    public function __construct(private readonly ProjectPages $pages) {}

    /**
     * The projects you can see: search, filters, sort, cursor pages (the board and the list).
     * Owners and admins see every project; members and externals the ones they are on. Each card
     * has its first four people and their count. `withTotal=1` adds `meta.total`, how many projects
     * the filters match (CH-007 F2: the Archived column's count).
     */
    public function index(ListProjectsRequest $request, ProjectQuery $projects, ProjectPeople $people, PartnerAccess $partners, ProjectAccess $access, Companies $companies, ProjectCover $covers, GreenlightStatuses $greenlightStatuses): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Project::class);
        $filters = ['people' => $request->people()];
        foreach (['q', 'stage', 'format', 'genre', 'origin', 'budgetTier', 'archived', 'group', 'prodType'] as $name) {
            $filters[$name] = $request->filter($name);
        }
        // CH-009 F11c: the old co-production filter, read as the production type it became.
        $filters['prodType'] ??= ['yes' => 'coproduction', 'no' => 'proprietary'][$request->filter('coprod') ?? ''] ?? null;
        $page = $projects->page($filters, $request->sort(), $request->string('cursor')->toString() ?: null, $request->limit());
        $items = array_values($page->items());
        // P2-02 half 2: shared projects carry their grant; the owner's name; "Coprod" (D10, D12).
        $partners->attach($items);
        $onCards = $people->forProjects($items);
        $owners = $companies->names(array_values(array_unique(array_map(fn (Project $p) => $p->company_id, array_filter($items, fn (Project $p) => $p->partnerGrant !== null)))));
        // P3 walk F7: the greenlight status of the company's own projects, for internal people.
        $internal = array_values(array_map(fn (Project $p) => $p->id, array_filter($items, fn (Project $p) => $access->audience($p) === ProjectAccess::INTERNAL)));
        $greenlights = $greenlightStatuses->of($internal);
        // CH-011 X9: the partners' names, for internal people; the "Coprod" mark for the rest.
        $partnersOf = $partners->partnersOf($internal);
        $marked = $partners->coproduced(array_values(array_map(fn (Project $p) => $p->id, array_filter($items, fn (Project $p) => $p->partnerGrant === null && ! in_array($p->id, $internal, true)))));
        $cards = array_map(fn (Project $p) => new ProjectCard(
            $p,
            array_slice($onCards[$p->id] ?? [], 0, 4),
            count($onCards[$p->id] ?? []),
            $access->audience($p),
            $p->partnerGrant === null ? null : ['id' => $p->company_id, 'name' => $owners[$p->company_id] ?? ''],
            $p->partnerGrant !== null || isset($marked[$p->id]) || isset($partnersOf[$p->id]),
            $covers->urls($p),
            $greenlights[$p->id] ?? null,
            $partnersOf[$p->id] ?? [],
        ), $items);

        $meta = ['nextCursor' => $page->nextCursor()?->encode()];
        if ($request->boolean('withTotal')) {
            $meta['total'] = $projects->query($filters)->count();
        }

        return ProjectResource::collection($cards)->additional(['meta' => $meta]);
    }

    /**
     * Everyone on the live projects you can see, by name: the people filter's choices (never emails).
     */
    public function people(ProjectPeople $people): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Project::class);

        return ProjectPersonResource::collection($people->onVisibleProjects());
    }

    /**
     * Create a project at the Idea stage (owners, admins and members).
     */
    public function store(ProjectRequest $request, OptionChoices $choices, CreateProject $create): JsonResponse
    {
        Gate::authorize('create', Project::class);
        $project = $create($request->columns($choices), self::actorId($request));

        return (new ProjectDetailResource($this->pages->detail($project, self::user($request))))->response()->setStatusCode(201);
    }

    /**
     * A project's page: every field, the checklist with who and when, links, the comment count.
     */
    public function show(Request $request, Project $project): ProjectDetailResource
    {
        Gate::authorize('view', $project);

        return new ProjectDetailResource($this->pages->detail($project, self::user($request)));
    }

    /**
     * Change a project's fields (never its stage: use the move).
     */
    #[ApiErrors(ProjectArchived::class)]
    public function update(ProjectRequest $request, Project $project, OptionChoices $choices, UpdateProject $update, PartnerWrite $writes): ProjectDetailResource
    {
        Gate::authorize('update', $project);
        if ($project->trashed()) {
            throw new ProjectArchived;
        }
        // P2-02 half 2: a partner's write runs through setter S7 after the grant is re-read (C2);
        // the owner's options resolve inside it.
        $writes->run($project, fn () => $update($project, $request->columns($choices, $project), self::actorId($request)));

        return new ProjectDetailResource($this->pages->detail($project, self::user($request)));
    }

    /**
     * Move a project to another stage. `from` is the stage you saw: if someone moved it first, the
     * answer is 409 stage_conflict and nothing changes (read the project for where it is now).
     */
    #[ApiErrors(StageConflict::class, ProjectArchived::class)]
    public function move(MoveStageRequest $request, Project $project, MoveProjectStage $move, PartnerWrite $writes): ProjectDetailResource
    {
        Gate::authorize('update', $project);
        if ($project->trashed()) {
            throw new ProjectArchived;
        }
        $moved = $writes->run($project, fn () => $move($project, $request->string('from')->toString(), $request->string('to')->toString(), self::actorId($request)));
        $moved->partnerGrant = $project->partnerGrant;

        return new ProjectDetailResource($this->pages->detail($moved, self::user($request)));
    }

    /**
     * Archive a project (owners and admins): it leaves the board and is kept, ready to restore.
     */
    public function archive(Request $request, Project $project, ArchiveProject $archive): ProjectDetailResource
    {
        Gate::authorize('archive', $project);
        $archive->archive($project, self::actorId($request));

        return new ProjectDetailResource($this->pages->detail($project, self::user($request)));
    }

    /**
     * Restore an archived project to the stage it had (owners and admins), or, with `stage`, onto
     * that stage (CH-007 F2: a card dragged out of the board's Archived column). One transaction:
     * the restore and the move are both kept or neither.
     */
    #[ApiErrors(StageConflict::class)]
    public function restore(RestoreProjectRequest $request, Project $project, ArchiveProject $archive, MoveProjectStage $move): ProjectDetailResource
    {
        Gate::authorize('restore', $project);
        $actorId = self::actorId($request);
        $stage = $request->filled('stage') ? $request->string('stage')->toString() : null;
        $wasArchived = $project->trashed();
        $project = DB::transaction(function () use ($project, $archive, $move, $stage, $actorId, $wasArchived): Project {
            $archive->restore($project, $actorId);
            if ($wasArchived && $stage !== null && $stage !== $project->stage) {
                return $move($project, $project->stage, $stage, $actorId);
            }

            return $project;
        });

        return new ProjectDetailResource($this->pages->detail($project, self::user($request)));
    }
}
