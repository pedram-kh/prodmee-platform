<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Slate\Actions\ManageShortlist;
use App\Domain\Slate\Actions\PartnerWrite;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\ProjectAccess;
use App\Domain\Slate\Sicala\SlateTools;

/**
 * Add a name to a project's talent shortlist (P2-06 C-S7, C8): the same rules as the shortlist
 * route (TalentCandidateRequest), its rule (`editShortlist`; a partner with edit through S7; never an
 * external), the same action. A name added by Sícala is stored as an AI suggestion (`source = ai`),
 * always at Potential, and shown "AI suggestion — verify". The card says so (C6).
 */
final class AddTalentCandidateTool extends SlateWriteTool
{
    public function __construct(private readonly SlateTools $slate, private readonly ManageShortlist $manage, private readonly PartnerWrite $writes, private readonly ProjectAccess $access) {}

    public function name(): string
    {
        return 'add_talent_candidate';
    }

    public function description(): string
    {
        return 'Propose adding a name to a project\'s talent shortlist: category (director, cast or producer), name, and optionally role and note. It is saved as an AI suggestion to verify, at status Potential. Call it only when the person asks to add a name to the shortlist; when they ask for suggestions, give the names in your answer and do not call this tool. The person sees it and must confirm.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId', 'category', 'name'], 'properties' => [
            'projectId' => ['type' => 'string', 'description' => 'The project id'],
            'category' => ['type' => 'string', 'enum' => ['director', 'cast', 'producer']],
            'name' => ['type' => 'string', 'description' => 'The person\'s name'],
            'role' => ['type' => 'string', 'description' => 'For cast, the part'],
            'note' => ['type' => 'string', 'description' => 'A short note'],
        ]];
    }

    public function rules(): array
    {
        return [
            'projectId' => ['required', 'string', 'max:36'],
            'category' => ['required', 'string', 'in:director,cast,producer'],
            'name' => ['required', 'string', 'max:160', 'regex:/\S/'],
            'role' => ['sometimes', 'nullable', 'string', 'max:120'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        $refusal = $this->slate->refusal($arguments['projectId'] ?? null, 'editShortlist', $context);
        if ($refusal !== null) {
            return $refusal;
        }
        /** @var Project $project */
        $project = $this->slate->project($arguments['projectId'], $context);

        return ProjectAccess::seesShortlist($this->access->audience($project)) ? null : 'forbidden';
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $project = $this->slate->project($arguments['projectId'] ?? null, $context);
        if ($project === null) {
            return [];
        }
        $locale = $this->slate->locale($context);
        $card = ['project' => $project->title, 'category' => (string) __('slate.shortlist.'.(is_string($arguments['category'] ?? null) ? $arguments['category'] : 'cast'), [], $locale), 'name' => is_string($arguments['name'] ?? null) ? trim($arguments['name']) : ''];
        if (is_string($arguments['role'] ?? null) && trim($arguments['role']) !== '') {
            $card['role'] = trim($arguments['role']);
        }
        $card['status'] = (string) __('slate.card.ai_suggestion', [], $locale);

        return $card;
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $project = $this->slate->project($arguments['projectId'] ?? null, $context) ?? throw new ToolFailed('not_found');
        /** @var array{category: string, name: string, role?: string|null, note?: string|null} $fields */
        $fields = array_intersect_key($arguments, array_flip(['category', 'name', 'role', 'note']));
        $candidate = $this->slate->guard(fn () => $this->writes->run($project, fn () => $this->manage->add($project, $fields, $context->userId, 'ai')));

        return ['projectId' => $project->id, 'candidateId' => $candidate->id, 'source' => 'ai', 'status' => 'potential'];
    }
}
