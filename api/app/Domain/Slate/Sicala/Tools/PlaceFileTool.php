<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Sicala\Services\ConversationFiles;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Sicala\Services\ToolRisk;
use App\Domain\Slate\Actions\ManageDocuments;
use App\Domain\Slate\Actions\PartnerWrite;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectDocument;
use App\Domain\Slate\Services\ProjectAccess;
use App\Domain\Slate\Sicala\SlateTools;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * File a file dropped into this conversation into one of a project's document collections (P2-06
 * C-S5, D-C3, DC-4): the `manageDocuments` policy, a collection the person's audience sees, a type
 * the collection takes and room in it, as an upload would. The file is copied server side into a new
 * project document (verified and ready at once in the person's own company; processed again when the
 * project is shared with the company: a partner with edit, through setter S7, tenancy.md P2-06). The
 * chat file stays in the conversation, marked filed. The card names the file, the project and where
 * it goes (C6).
 */
final class PlaceFileTool implements Tool
{
    public function __construct(
        private readonly SlateTools $slate,
        private readonly ConversationFiles $chatFiles,
        private readonly ManageDocuments $manage,
        private readonly PartnerWrite $writes,
        private readonly ProjectAccess $access,
    ) {}

    public function name(): string
    {
        return 'place_file';
    }

    public function description(): string
    {
        return 'Propose filing a file the person dropped into this conversation (fileId: its id from filesToFile in the session context, never its name) into one of a project\'s document collections: '
            .implode(', ', ProjectDocument::COLLECTIONS).'. Optionally a label. The person sees the file, the project and the collection, and must confirm.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['fileId', 'projectId', 'collection'], 'properties' => [
            'fileId' => ['type' => 'string', 'description' => 'The file\'s id from filesToFile in the session context'],
            'projectId' => ['type' => 'string', 'description' => 'The project id'],
            'collection' => ['type' => 'string', 'enum' => ProjectDocument::COLLECTIONS],
            'label' => ['type' => 'string', 'description' => 'A label (else the file name)'],
        ]];
    }

    public function rules(): array
    {
        return [
            'fileId' => ['required', 'uuid'],
            'projectId' => ['required', 'string', 'max:36'],
            'collection' => ['required', 'string', Rule::in(ProjectDocument::COLLECTIONS)],
            'label' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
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
        $file = $this->chatFiles->find($context->conversationId, $arguments['fileId'] ?? null);
        if ($file === null) {
            return 'file_not_found';
        }
        $refusal = $this->slate->refusal($arguments['projectId'] ?? null, 'manageDocuments', $context);
        if ($refusal !== null) {
            return $refusal;
        }
        /** @var Project $project */
        $project = $this->slate->project($arguments['projectId'], $context);
        $collection = is_string($arguments['collection'] ?? null) ? $arguments['collection'] : '';
        if (! ProjectAccess::seesDocuments($this->access->audience($project), $collection)) {
            return 'forbidden';
        }

        return $this->manage->placeRefusal($project, $collection, $file->mimeType);
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $file = $this->chatFiles->find($context->conversationId, $arguments['fileId'] ?? null);
        $project = $this->slate->project($arguments['projectId'] ?? null, $context);
        if ($file === null || $project === null) {
            return [];
        }
        $locale = $this->slate->locale($context);
        $collection = is_string($arguments['collection'] ?? null) ? $arguments['collection'] : '';
        $card = ['file' => $file->originalName ?? SlateTools::EMPTY, 'project' => $project->title, 'collection' => (string) __('slate.collections.'.$collection, [], $locale)];
        if (is_string($arguments['label'] ?? null) && trim($arguments['label']) !== '') {
            $card['label'] = trim($arguments['label']);
        }

        return $card;
    }

    public function run(array $arguments, ToolContext $context): array
    {
        // The chat file is read in the person's own company, before S7 is entered (tenancy.md P2-06).
        $file = $this->chatFiles->find($context->conversationId, $arguments['fileId'] ?? null) ?? throw new ToolFailed('file_not_found');
        $project = $this->slate->project($arguments['projectId'] ?? null, $context) ?? throw new ToolFailed('not_found');
        $collection = is_string($arguments['collection'] ?? null) ? $arguments['collection'] : '';
        $label = is_string($arguments['label'] ?? null) ? $arguments['label'] : null;
        $documentId = $this->slate->guard(fn () => $this->writes->run($project, fn () => $this->manage->place($project, $collection, $file, $label, $context->userId)));
        $this->chatFiles->markFiled((string) $context->conversationId, $file->id);

        return ['projectId' => $project->id, 'documentId' => $documentId, 'collection' => $collection];
    }
}
