<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Platform\Services\DocumentFacts;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Sicala\Services\ToolRisk;
use App\Domain\Slate\Actions\PartnerWrite;
use App\Domain\Slate\Actions\ProjectCover;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\ProjectDocuments;
use App\Domain\Slate\Sicala\SlateTools;
use Illuminate\Support\Facades\Gate;

/**
 * Set a project's cover from a page of one of its PDFs (P2-06 C-S6, QC6 = C, DC-10 = A): the
 * `manageDocuments` policy (a partner with edit sets it through S7; never removes it), a readable
 * PDF of the project the person's audience sees, a page it has. The worker renders the page and the
 * image pipeline processes it; the cover changes when it is ready. The card names the project, the
 * document and the page (C6).
 */
final class SetProjectCoverTool implements Tool
{
    public function __construct(
        private readonly SlateTools $slate,
        private readonly ProjectDocuments $documents,
        private readonly ProjectCover $cover,
        private readonly PartnerWrite $writes,
    ) {}

    public function name(): string
    {
        return 'set_project_cover';
    }

    public function description(): string
    {
        return 'Propose setting a project\'s cover from one page of one of its PDF documents (documentId from get_project or the attached documents, page from 1). '
            .'Usually the first page of the pitch deck or a page with a strong image. The person sees the project, the document and the page, and must confirm.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId', 'documentId', 'page'], 'properties' => [
            'projectId' => ['type' => 'string', 'description' => 'The project id'],
            'documentId' => ['type' => 'string', 'description' => 'A PDF document of the project'],
            'page' => ['type' => 'integer', 'description' => 'The page number, from 1'],
        ]];
    }

    public function rules(): array
    {
        return ['projectId' => ['required', 'string', 'max:36'], 'documentId' => ['required', 'uuid'], 'page' => ['required', 'integer', 'min:1', 'max:10000']];
    }

    public function risk(): ToolRisk
    {
        return ToolRisk::Write;
    }

    public function doors(): array
    {
        return ['company'];
    }

    public function allowed(ToolContext $context): bool
    {
        return in_array($context->role, ['owner', 'admin', 'member'], true) && Gate::forUser($context->user)->allows('viewAny', Project::class);
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        $refusal = $this->slate->refusal($arguments['projectId'] ?? null, 'manageDocuments', $context);
        if ($refusal !== null) {
            return $refusal;
        }
        $file = $this->file($arguments, $context);
        if ($file === null) {
            return 'document_not_found';
        }
        $page = is_int($arguments['page'] ?? null) ? $arguments['page'] : 0;

        return $file->mimeType !== 'application/pdf' || $file->pdf !== 'ok' || $page > ($file->pages ?? 0) ? 'page_not_available' : null;
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $project = $this->slate->project($arguments['projectId'] ?? null, $context);
        $file = $this->file($arguments, $context);
        if ($project === null || $file === null) {
            return [];
        }
        $locale = $this->slate->locale($context);

        return ['project' => $project->title, 'document' => $file->originalName ?? SlateTools::EMPTY, 'page' => (string) __('slate.card.page', ['page' => is_int($arguments['page'] ?? null) ? $arguments['page'] : 1], $locale)];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $project = $this->slate->project($arguments['projectId'] ?? null, $context) ?? throw new ToolFailed('not_found');
        $file = $this->file($arguments, $context) ?? throw new ToolFailed('document_not_found');
        $page = is_int($arguments['page'] ?? null) ? $arguments['page'] : 1;
        $started = $this->slate->guard(fn () => $this->writes->run($project, fn () => $this->cover->fromPage($project, $file, $page, $context->userId)));
        if (! $started) {
            throw new ToolFailed('page_not_available');
        }

        return ['projectId' => $project->id, 'status' => 'rendering', 'note' => 'The cover changes when the page is rendered, in a few seconds.'];
    }

    /** @param  array<string, mixed>  $arguments */
    private function file(array $arguments, ToolContext $context): ?DocumentFacts
    {
        $project = $this->slate->project($arguments['projectId'] ?? null, $context);

        return $project === null || ! is_string($arguments['documentId'] ?? null) ? null : ($this->documents->find($project, $arguments['documentId'])['file'] ?? null);
    }
}
