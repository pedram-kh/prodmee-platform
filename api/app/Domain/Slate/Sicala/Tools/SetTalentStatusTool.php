<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Slate\Actions\ManageShortlist;
use App\Domain\Slate\Actions\PartnerWrite;
use App\Domain\Slate\Http\Requests\TalentCandidateRequest;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\TalentCandidate;
use App\Domain\Slate\Services\PartnerAccess;
use App\Domain\Slate\Services\ProjectAccess;
use App\Domain\Slate\Sicala\SlateTools;
use Illuminate\Validation\Rule;

/**
 * Change the status of a name on a project's talent shortlist (P2-06 C-S7): the name as on the
 * list, the route's rule (`editShortlist`; a partner with edit through S7), the same action. The card
 * shows the status old → new (C6).
 */
final class SetTalentStatusTool extends SlateWriteTool
{
    public function __construct(private readonly SlateTools $slate, private readonly ManageShortlist $manage, private readonly PartnerWrite $writes, private readonly ProjectAccess $access, private readonly PartnerAccess $partners) {}

    public function name(): string
    {
        return 'set_talent_status';
    }

    public function description(): string
    {
        return 'Propose changing the status of a name on a project\'s talent shortlist (the name as on the list): '.implode(', ', TalentCandidateRequest::STATUSES).'. The person sees old → new and must confirm.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId', 'name', 'status'], 'properties' => [
            'projectId' => ['type' => 'string', 'description' => 'The project id'],
            'name' => ['type' => 'string', 'description' => 'The name on the shortlist'],
            'status' => ['type' => 'string', 'enum' => TalentCandidateRequest::STATUSES],
        ]];
    }

    public function rules(): array
    {
        return ['projectId' => ['required', 'string', 'max:36'], 'name' => ['required', 'string', 'max:160'], 'status' => ['required', 'string', Rule::in(TalentCandidateRequest::STATUSES)]];
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        $refusal = $this->slate->refusal($arguments['projectId'] ?? null, 'editShortlist', $context);
        if ($refusal !== null) {
            return $refusal;
        }
        /** @var Project $project */
        $project = $this->slate->project($arguments['projectId'], $context);
        if (! ProjectAccess::seesShortlist($this->access->audience($project))) {
            return 'forbidden';
        }

        return $this->candidate($project, $arguments) === null ? 'name_not_found' : null;
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $project = $this->slate->project($arguments['projectId'] ?? null, $context);
        $candidate = $project === null ? null : $this->candidate($project, $arguments);
        if ($project === null || $candidate === null) {
            return [];
        }
        $locale = $this->slate->locale($context);
        $label = fn (string $s) => (string) __('slate.talent.'.$s, [], $locale);

        return ['project' => $project->title, 'name' => $candidate->name, 'status' => SlateTools::change($label($candidate->status), $label(is_string($arguments['status'] ?? null) ? $arguments['status'] : $candidate->status))];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $project = $this->slate->project($arguments['projectId'] ?? null, $context) ?? throw new ToolFailed('not_found');
        $candidate = $this->candidate($project, $arguments) ?? throw new ToolFailed('name_not_found');
        $status = is_string($arguments['status'] ?? null) ? $arguments['status'] : $candidate->status;
        $this->slate->guard(fn () => $this->writes->run($project, fn () => $this->manage->update($project, $candidate, ['status' => $status], $context->userId)));

        return ['projectId' => $project->id, 'candidateId' => $candidate->id, 'status' => $status];
    }

    /** @param  array<string, mixed>  $arguments */
    private function candidate(Project $project, array $arguments): ?TalentCandidate
    {
        $name = is_string($arguments['name'] ?? null) ? mb_strtolower(trim($arguments['name'])) : '';
        $found = $name === '' ? null : $this->partners->rows($project, TalentCandidate::class)->whereRaw('lower(name) = ?', [$name])->first();

        return $found instanceof TalentCandidate ? $found : null;
    }
}
