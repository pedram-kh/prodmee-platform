<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Slate\Actions\ManagePrepro;
use App\Domain\Slate\Actions\PartnerWrite;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Http\Requests\PreproItemRequest;
use App\Domain\Slate\Http\Requests\PreproItemUpdateRequest;
use App\Domain\Slate\Http\Resources\PreproResource;
use App\Domain\Slate\Http\Resources\PreproView;
use App\Domain\Slate\Models\PreproItem;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\Budgets;
use App\Domain\Slate\Services\PartnerAccess;
use App\Domain\Slate\Services\ProjectAccess;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A project's pre-production lists (P2-05, QB3 = B, C4, DB-11 = B): everyone who sees the project
 * reads them (an external without costs); anyone internal on it and a partner with edit write them,
 * the partner through setter S7, never a cost (403 on `costMinor`, C4), removing only its own. Every
 * call answers the whole lists.
 */
final class PreproController extends SlateController
{
    public function __construct(
        private readonly ManagePrepro $manage,
        private readonly Budgets $budgets,
        private readonly ProjectAccess $access,
        private readonly PartnerAccess $partners,
        private readonly PartnerWrite $writes,
    ) {}

    public function index(Request $request, Project $project): PreproResource
    {
        Gate::authorize('view', $project);

        return $this->answer($request, $project);
    }

    #[ApiErrors(ProjectArchived::class)]
    public function store(PreproItemRequest $request, Project $project): PreproResource
    {
        $this->writable($request, $project);
        /** @var array{list: string, name: string, detail?: string|null, costMinor?: int|null} $fields */
        $fields = $request->validated();
        $this->writes->run($project, fn () => $this->manage->add($project, $fields, self::actorId($request)));

        return $this->answer($request, $project);
    }

    #[ApiErrors(ProjectArchived::class)]
    public function update(PreproItemUpdateRequest $request, Project $project, string $item): PreproResource
    {
        $this->writable($request, $project);
        $found = $this->find($project, $item);
        /** @var array{name?: string, detail?: string|null, costMinor?: int|null} $fields */
        $fields = $request->validated();
        $this->writes->run($project, fn () => $this->manage->update($project, $found, $fields, self::actorId($request)));

        return $this->answer($request, $project);
    }

    /** Remove an item (kept, hidden). A partner removes only what its own people added. */
    #[ApiErrors(ProjectArchived::class)]
    public function destroy(Request $request, Project $project, string $item): PreproResource
    {
        $this->writable($request, $project);
        $found = $this->find($project, $item);
        $grant = $project->partnerGrant;
        if ($grant !== null && $found->added_as_company_id !== $grant->partnerCompanyId) {
            throw new AuthorizationException;
        }
        $this->writes->run($project, fn () => $this->manage->remove($project, $found, self::actorId($request)));

        return $this->answer($request, $project);
    }

    /** C4: a write by someone who may edit; a cost only from the owner company (a partner sending `costMinor` is 403). */
    private function writable(Request $request, Project $project): void
    {
        Gate::authorize('view', $project);
        Gate::authorize('editPrepro', $project);
        if ($request->exists('costMinor')) {
            Gate::authorize('setPreproCost', $project);
        }
    }

    private function find(Project $project, string $id): PreproItem
    {
        $found = $this->partners->rows($project, PreproItem::class)->whereKey($id)->first();

        return $found instanceof PreproItem ? $found : throw new NotFoundHttpException;
    }

    private function answer(Request $request, Project $project): PreproResource
    {
        /** @var list<PreproItem> $items */
        $items = $this->partners->rows($project, PreproItem::class)
            ->orderByRaw("array_position(array['cast', 'crew', 'locations', 'equipment']::varchar[], list)")
            ->orderBy('position')->orderBy('id')->get()->all();
        $gate = Gate::forUser(self::user($request));
        $live = ! $project->trashed();
        $money = $this->budgets->currency($project);
        $seesCosts = ProjectAccess::seesMoney($this->access->audience($project));
        $edit = $live && $gate->allows('editPrepro', $project);
        $partner = $project->partnerGrant?->partnerCompanyId;
        // An external never receives a cost (QB3 = B); a partner removes only its own items.
        $rows = [];
        foreach ($items as $i) {
            $rows[] = [
                'id' => $i->id,
                'list' => $i->list,
                'name' => $i->name,
                'detail' => $i->detail,
                'costMinor' => $seesCosts ? $i->cost_minor : null,
                'can' => ['remove' => $edit && ($partner === null || $i->added_as_company_id === $partner)],
            ];
        }

        return new PreproResource(new PreproView(
            $rows,
            $money['currency'],
            $money['exponent'],
            $seesCosts,
            $edit,
            $live && $gate->allows('setPreproCost', $project),
        ));
    }
}
