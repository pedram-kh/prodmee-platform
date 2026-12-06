<?php

namespace App\Domain\Greenlight\Http\Controllers;

use App\Domain\Greenlight\Actions\ManageNotes;
use App\Domain\Greenlight\Actions\RunPipeline;
use App\Domain\Greenlight\Actions\Voting;
use App\Domain\Greenlight\Exceptions\ApproversMissing;
use App\Domain\Greenlight\Exceptions\ChecklistIncomplete;
use App\Domain\Greenlight\Exceptions\DocumentLimit;
use App\Domain\Greenlight\Exceptions\GreenlightExists;
use App\Domain\Greenlight\Exceptions\IntakeIncomplete;
use App\Domain\Greenlight\Exceptions\NoCommittee;
use App\Domain\Greenlight\Exceptions\NotCancellable;
use App\Domain\Greenlight\Exceptions\NoVotes;
use App\Domain\Greenlight\Exceptions\PoolEmpty;
use App\Domain\Greenlight\Exceptions\ProjectArchived;
use App\Domain\Greenlight\Exceptions\QuadrantsUnscored;
use App\Domain\Greenlight\Exceptions\QuorumMissing;
use App\Domain\Greenlight\Exceptions\StageConflict;
use App\Domain\Greenlight\Exceptions\StageDecided;
use App\Domain\Greenlight\Exceptions\VoteClosed;
use App\Domain\Greenlight\Http\Requests\ApproverRequest;
use App\Domain\Greenlight\Http\Requests\ChecklistItemRequest;
use App\Domain\Greenlight\Http\Requests\CloseRequest;
use App\Domain\Greenlight\Http\Requests\IntakeRequest;
use App\Domain\Greenlight\Http\Requests\ManagerRequest;
use App\Domain\Greenlight\Http\Requests\NeedsDevelopmentRequest;
use App\Domain\Greenlight\Http\Requests\NoteRequest;
use App\Domain\Greenlight\Http\Requests\QuadrantDocumentRequest;
use App\Domain\Greenlight\Http\Requests\QuadrantRequest;
use App\Domain\Greenlight\Http\Requests\ReconsiderRequest;
use App\Domain\Greenlight\Http\Requests\ReopenRequest;
use App\Domain\Greenlight\Http\Requests\VoteRequest;
use App\Domain\Greenlight\Http\Resources\PipelineResource;
use App\Domain\Greenlight\Http\Resources\PipelineView as PipelineData;
use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Greenlight\Models\GreenlightNote;
use App\Domain\Greenlight\Models\GreenlightQuadrantDocument;
use App\Domain\Greenlight\Services\GreenlightAccess;
use App\Domain\Greenlight\Services\Pipeline;
use App\Domain\Greenlight\Services\PipelineView;
use App\Domain\Greenlight\Services\Rules;
use App\Domain\Platform\Services\Files;
use App\Domain\Slate\Services\GreenlightProjects;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A project's greenlight pipeline (P3-plan.md "API"). `{glProject}` resolves through GreenlightAccess:
 * insiders and participants reach it, anyone else gets 404 (a partner, an external, another company).
 * Insiders run it; the stage's pool votes; managers close, reopen and reconsider (403 otherwise).
 * An archived project's pipeline is read-only (409 project_archived). Every write answers the pipeline
 * as it is afterwards.
 */
final class PipelineController extends GreenlightController
{
    public function __construct(
        private readonly RunPipeline $run,
        private readonly Voting $voting,
        private readonly ManageNotes $notes,
        private readonly PipelineView $view,
        private readonly GreenlightAccess $access,
        private readonly GreenlightProjects $projects,
        private readonly Files $files,
    ) {}

    /** The pipeline (or `pipeline: null` before it starts), with what the person may do. */
    public function show(string $glProject): PipelineResource
    {
        $p = $this->find($glProject);

        return $this->answer($p);
    }

    /** T0: start the pipeline at Submission. */
    #[ApiErrors(GreenlightExists::class, ProjectArchived::class)]
    public function start(Request $request, string $glProject): JsonResponse
    {
        $p = $this->find($glProject);
        if ($p->greenlight !== null) {
            throw new GreenlightExists;
        }
        $this->live($p);
        if (! GreenlightAccess::canStart($p)) {
            throw new AuthorizationException;
        }
        $this->run->start($p->project->id, self::actorId($request));

        return $this->answer($p)->response()->setStatusCode(201);
    }

    /**
     * CH-011 X8b: cancel a pipeline started by mistake: owners and admins (403 otherwise), only at
     * Submission with nothing entered (409 greenlight_not_cancellable). Answers the project with no
     * pipeline.
     */
    #[ApiErrors(ProjectArchived::class, NotCancellable::class)]
    public function cancel(Request $request, string $glProject): PipelineResource
    {
        $p = $this->find($glProject);
        $gl = $this->runnable($p);
        if (! $p->manager) {
            throw new AuthorizationException;
        }
        $this->run->cancel($gl, self::actorId($request));

        return $this->answer($p);
    }

    #[ApiErrors(ProjectArchived::class)]
    public function intake(IntakeRequest $request, string $glProject): PipelineResource
    {
        $p = $this->find($glProject);
        $gl = $this->runnable($p);
        /** @var array<string, string|null> $fields */
        $fields = (array) $request->validated('fields', []);
        /** @var list<string>|null $documents */
        $documents = $request->has('documentsProvided') ? array_values((array) $request->validated('documentsProvided', [])) : null;
        $this->run->intake($gl, $fields, $documents, self::actorId($request));

        return $this->answer($p);
    }

    #[ApiErrors(ProjectArchived::class)]
    public function manager(ManagerRequest $request, string $glProject): PipelineResource
    {
        $p = $this->find($glProject);
        $gl = $this->runnable($p);
        $userId = $request->validated('userId');
        $this->run->manager($gl, is_string($userId) ? $userId : null, self::actorId($request));

        return $this->answer($p);
    }

    #[ApiErrors(ProjectArchived::class, StageDecided::class)]
    public function addApprover(ApproverRequest $request, string $glProject, string $stage): PipelineResource
    {
        $p = $this->find($glProject);
        $gl = $this->runnable($p);
        $this->run->addApprover($gl, $stage, $request->string('userId')->toString(), self::actorId($request));

        return $this->answer($p);
    }

    #[ApiErrors(ProjectArchived::class, StageDecided::class, PoolEmpty::class)]
    public function removeApprover(Request $request, string $glProject, string $stage, string $user): PipelineResource
    {
        $p = $this->find($glProject);
        $gl = $this->runnable($p);
        $this->run->removeApprover($gl, $stage, $user, self::actorId($request));

        return $this->answer($p);
    }

    /** T1: Submission → Initial review. */
    #[ApiErrors(ProjectArchived::class, StageConflict::class, IntakeIncomplete::class, ApproversMissing::class)]
    public function submit(Request $request, string $glProject): PipelineResource
    {
        $p = $this->find($glProject);
        $this->run->submit($this->runnable($p), self::actorId($request));

        return $this->answer($p);
    }

    /** T2: cast or change your vote at the open stage. */
    #[ApiErrors(ProjectArchived::class, VoteClosed::class, QuadrantsUnscored::class)]
    public function vote(VoteRequest $request, string $glProject, string $stage): PipelineResource
    {
        $p = $this->find($glProject);
        $gl = $p->greenlight ?? throw new NotFoundHttpException;
        $this->live($p);
        $this->voting->vote($gl, $stage, $request->integer('round'), $request->string('value')->toString(), self::actorId($request));

        return $this->answer($p);
    }

    /** T4: a manager closes the open stage's vote now. */
    #[ApiErrors(ProjectArchived::class, VoteClosed::class, QuadrantsUnscored::class, NoVotes::class, QuorumMissing::class)]
    public function close(CloseRequest $request, string $glProject): PipelineResource
    {
        $p = $this->find($glProject);
        $gl = $this->decidable($p);
        $this->voting->close($gl, $request->string('stage')->toString(), $request->integer('round'), self::actorId($request));

        return $this->answer($p);
    }

    #[ApiErrors(ProjectArchived::class)]
    public function quadrant(QuadrantRequest $request, string $glProject, string $quadrant): PipelineResource
    {
        $p = $this->find($glProject);
        $gl = $p->greenlight ?? throw new NotFoundHttpException;
        $this->live($p);
        if (! GreenlightAccess::canScore($p)) {
            throw new AuthorizationException;
        }
        $score = $request->validated('score');
        $note = $request->validated('note');
        $this->run->quadrant($gl, $quadrant, $request->has('score'), is_string($score) ? $score : null, $request->has('note'), is_string($note) ? $note : null, self::actorId($request));

        return $this->answer($p);
    }

    /** P6 = A: attach a document of the project's greenlight collection (uploaded through the project's documents). */
    #[ApiErrors(ProjectArchived::class, DocumentLimit::class)]
    public function attach(QuadrantDocumentRequest $request, string $glProject, string $quadrant): PipelineResource
    {
        $p = $this->find($glProject);
        $gl = $this->runnable($p);
        $documentId = $this->projects->documentOfUpload($p->project->id, $request->string('uploadId')->toString())
            ?? throw ValidationException::withMessages(['uploadId' => __('greenlight.validation.document')]);
        $this->run->attach($gl, $quadrant, $documentId, self::actorId($request));

        return $this->answer($p);
    }

    #[ApiErrors(ProjectArchived::class)]
    public function detach(Request $request, string $glProject, string $quadrant, string $document): PipelineResource
    {
        $p = $this->find($glProject);
        $this->run->detach($this->runnable($p), $quadrant, $document, self::actorId($request));

        return $this->answer($p);
    }

    /** C1: a quadrant's document, for anyone who views the pipeline; nothing else of the project. A URL valid 60 seconds. */
    public function documentUrl(Request $request, string $glProject, string $document): JsonResponse
    {
        $p = $this->find($glProject);
        $gl = $p->greenlight ?? throw new NotFoundHttpException;
        $linked = GreenlightQuadrantDocument::query()->where('greenlight_id', $gl->id)->where('project_document_id', $document)->exists();
        $found = $linked ? $this->projects->document($p->project->id, $document) : null;
        if ($found === null || ! $found['file']->ready()) {
            throw new NotFoundHttpException;
        }
        $ttl = config('prodmee.files.document_url_ttl_seconds');
        assert(is_int($ttl));

        return response()->json(['data' => [
            'url' => $this->files->documentUrl($found['file'], $request->boolean('download')),
            'expiresAt' => now()->addSeconds($ttl)->toIso8601ZuluString(),
        ]]);
    }

    #[ApiErrors(ProjectArchived::class)]
    public function checklist(ChecklistItemRequest $request, string $glProject, int $itemNo): PipelineResource
    {
        $p = $this->find($glProject);
        $gl = $this->runnable($p);
        if ($itemNo < 1 || $itemNo > count(Rules::checklist())) {
            throw new NotFoundHttpException;
        }
        /** @var array{received?: string|null, result?: string|null, note?: string|null} $values */
        $values = $request->validated();
        $this->run->checklist($gl, $itemNo, $values, self::actorId($request));

        return $this->answer($p);
    }

    /** T5: Ready → the committee. */
    #[ApiErrors(ProjectArchived::class, StageConflict::class, ChecklistIncomplete::class, NoCommittee::class)]
    public function send(Request $request, string $glProject): PipelineResource
    {
        $p = $this->find($glProject);
        $this->run->send($this->runnable($p), self::actorId($request));

        return $this->answer($p);
    }

    /** T6: needs development at Ready. */
    #[ApiErrors(ProjectArchived::class, StageConflict::class)]
    public function needsDevelopment(NeedsDevelopmentRequest $request, string $glProject): PipelineResource
    {
        $p = $this->find($glProject);
        $note = $request->validated('note');
        $this->run->needsDevelopment($this->runnable($p), is_string($note) ? $note : null, self::actorId($request));

        return $this->answer($p);
    }

    /** T7: a manager reopens a greenlit committee vote, in a new round. */
    #[ApiErrors(ProjectArchived::class, StageConflict::class)]
    public function reopen(ReopenRequest $request, string $glProject): PipelineResource
    {
        $p = $this->find($glProject);
        $this->voting->reopen($this->decidable($p), $request->integer('round'), self::actorId($request));

        return $this->answer($p);
    }

    /** T8: a manager reconsiders a pipeline not approved at a stage, in a new round. */
    #[ApiErrors(ProjectArchived::class, StageConflict::class)]
    public function reconsider(ReconsiderRequest $request, string $glProject): PipelineResource
    {
        $p = $this->find($glProject);
        $this->voting->reconsider($this->decidable($p), $request->string('stage')->toString(), $request->integer('round'), self::actorId($request));

        return $this->answer($p);
    }

    #[ApiErrors(ProjectArchived::class)]
    public function addNote(NoteRequest $request, string $glProject): JsonResponse
    {
        $p = $this->find($glProject);
        $this->notes->add($this->runnable($p), $request->string('body')->toString(), self::actorId($request));

        return $this->answer($p)->response()->setStatusCode(201);
    }

    /** The author edits their note. */
    #[ApiErrors(ProjectArchived::class)]
    public function editNote(NoteRequest $request, string $glProject, string $note): PipelineResource
    {
        $p = $this->find($glProject);
        $gl = $this->runnable($p);
        $found = $this->note($gl, $note);
        if ($found->author_id !== $p->userId) {
            throw new AuthorizationException;
        }
        $this->notes->edit($gl, $found, $request->string('body')->toString(), self::actorId($request));

        return $this->answer($p);
    }

    /** The author or a manager removes a note. */
    #[ApiErrors(ProjectArchived::class)]
    public function removeNote(Request $request, string $glProject, string $note): PipelineResource
    {
        $p = $this->find($glProject);
        $gl = $this->runnable($p);
        $found = $this->note($gl, $note);
        if ($found->author_id !== $p->userId && ! $p->manager) {
            throw new AuthorizationException;
        }
        $this->notes->remove($gl, $found, self::actorId($request));

        return $this->answer($p);
    }

    /** The pipeline of a project the person may view or start (GreenlightAccess), or 404. */
    private function find(string $projectId): Pipeline
    {
        return $this->access->find($projectId) ?? throw new NotFoundHttpException;
    }

    private function answer(Pipeline $p): PipelineResource
    {
        $fresh = $this->access->find($p->project->id) ?? throw new NotFoundHttpException;

        return new PipelineResource(new PipelineData($this->view->of($fresh)));
    }

    /** Started, live, and the person runs it (an insider): else 404, 409 or 403. */
    private function runnable(Pipeline $p): Greenlight
    {
        $gl = $p->greenlight ?? throw new NotFoundHttpException;
        $this->live($p);
        if (! GreenlightAccess::canRun($p)) {
            throw new AuthorizationException;
        }

        return $gl;
    }

    private function decidable(Pipeline $p): Greenlight
    {
        $gl = $p->greenlight ?? throw new NotFoundHttpException;
        $this->live($p);
        if (! GreenlightAccess::canDecide($p)) {
            throw new AuthorizationException;
        }

        return $gl;
    }

    private function live(Pipeline $p): void
    {
        if ($p->project->archived) {
            throw new ProjectArchived;
        }
    }

    private function note(Greenlight $gl, string $id): GreenlightNote
    {
        $found = preg_match('/^[0-9a-f-]{36}$/i', $id) === 1 ? GreenlightNote::query()->where('greenlight_id', $gl->id)->whereKey($id)->first() : null;

        return $found instanceof GreenlightNote ? $found : throw new NotFoundHttpException;
    }
}
