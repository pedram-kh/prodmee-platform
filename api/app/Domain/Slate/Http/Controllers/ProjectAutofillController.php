<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Http\Resources\AutofillCostResource;
use App\Domain\Slate\Http\Resources\AutofillCostView;
use App\Domain\Slate\Jobs\AutofillProject;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\Autofill;
use App\Support\Api\Attributes\ApiErrors;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Auto-fill from documents (P2-03 D9, C3, C6): the owner company's owners and admins, and its members
 * on the project, start a run with a button; poll it for suggestions for the fields still empty.
 * Nothing is saved: the edit page fills only fields still empty in the form, and the person saves.
 */
final class ProjectAutofillController extends SlateController
{
    public function __construct(private readonly Autofill $autofill, private readonly CurrentCompany $current) {}

    /**
     * Start auto-fill. Answers the run's id; poll it. Also answers Sícala's own refusals:
     * `sicala_disabled` (403), `sicala_not_configured` (503) and `sicala_cap_reached` (422).
     */
    #[ApiErrors(ProjectArchived::class)]
    public function start(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('autofill', $project);
        if ($project->trashed()) {
            throw new ProjectArchived;
        }
        $role = (string) $this->current->role();
        $run = $this->autofill->start($project, self::actorId($request), $this->current->require(), $role);
        AutofillProject::dispatch($project->company_id, $project->id, self::actorId($request), $role, $run);

        return response()->json(['data' => ['runId' => $run, 'status' => 'pending']], 202);
    }

    /**
     * P2-06 C-S4 (QC10 = A): what the documents auto-fill would read cost, before it starts: `large`
     * when over 30 pages or 50,000 characters (the page shows a note then).
     */
    public function estimate(Request $request, Project $project): AutofillCostResource
    {
        Gate::authorize('autofill', $project);

        return new AutofillCostResource(AutofillCostView::of($this->autofill->estimate($project, self::actorId($request), $this->current->require(), (string) $this->current->role())));
    }

    /**
     * A run of yours: `pending`, `ready` with `fields` (only fields that were empty) and `skipped`
     * documents with why, or `failed` with a `reason`.
     */
    public function show(Request $request, Project $project, string $run): JsonResponse
    {
        Gate::authorize('autofill', $project);
        $result = $this->autofill->result($run, self::actorId($request), $this->current->require(), $project->id)
            ?? throw new NotFoundHttpException;

        return response()->json(['data' => ['runId' => $run] + $result]);
    }
}
