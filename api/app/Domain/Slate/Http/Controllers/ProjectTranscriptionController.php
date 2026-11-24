<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Platform\Services\DocumentFacts;
use App\Domain\Sicala\Services\Transcriptions;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Http\Resources\TranscriptionResource;
use App\Domain\Slate\Http\Resources\TranscriptionView;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\ProjectDocuments;
use App\Support\Api\Attributes\ApiErrors;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A scanned PDF transcribed by Sícala (P2-06 C-S4, QC9 = A): the owner company's people who manage
 * the project's documents see the estimate first, then start it; it runs in the background and the
 * documents list shows its progress. Never for a partner (tenancy.md P2-06: the text is written to
 * the owner's file).
 */
final class ProjectTranscriptionController extends SlateController
{
    public function __construct(private readonly ProjectDocuments $documents, private readonly Transcriptions $transcriptions, private readonly CurrentCompany $current) {}

    /**
     * What a transcription would cost: `pages`, `micros` (USD millionths), `remainingMicros` of the
     * month's cap (null with the company's own key), and `reason` when it cannot start
     * (`not_scanned`, `not_readable`, `too_many_pages`, `running`, `not_configured`, `over_cap`).
     */
    public function show(Request $request, Project $project, string $document): TranscriptionResource
    {
        $file = $this->file($project, $document);

        $e = $this->transcriptions->estimate($file, self::actorId($request), $this->current->require(), (string) $this->current->role());

        return new TranscriptionResource(new TranscriptionView($e['pages'], $e['micros'], $e['currency'], $e['remainingMicros'], $e['reason'], $file->transcription['status'] ?? null));
    }

    /**
     * Start (or resume) it. 202 when started; 422 with the reason when it cannot. Also Sícala's own
     * refusals: `sicala_disabled` (403), `sicala_not_configured` (503), `sicala_cap_reached` (422).
     */
    #[ApiErrors(ProjectArchived::class)]
    public function start(Request $request, Project $project, string $document): JsonResponse
    {
        if ($project->trashed()) {
            throw new ProjectArchived;
        }
        $file = $this->file($project, $document);
        $refused = $this->transcriptions->start($file, self::actorId($request), $this->current->require(), (string) $this->current->role());
        if ($refused !== null) {
            throw ValidationException::withMessages(['document' => __('slate.validation.transcription_'.$refused)]);
        }

        return response()->json(['data' => ['status' => 'running']], 202);
    }

    private function file(Project $project, string $document): DocumentFacts
    {
        Gate::authorize('manageDocuments', $project);
        if ($project->partnerGrant !== null) {
            throw new NotFoundHttpException;
        }
        $found = $this->documents->find($project, $document) ?? throw new NotFoundHttpException;
        // A pitch deck is read as pages and never transcribed (live-ai run 2, L4).
        if ($found['file']->mimeType !== 'application/pdf' || $found['document']->collection === 'pitch_deck') {
            throw new NotFoundHttpException;
        }

        return $found['file'];
    }
}
