<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Sicala\Services\ToolRisk;
use App\Domain\Slate\Actions\ManageProjectPeople;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectMember;
use App\Domain\Slate\Sicala\SlateTools;
use App\Domain\Tenancy\Services\Companies;
use Illuminate\Support\Facades\Gate;

/**
 * Take one person off one project (P2-06 C-S2, QC5 = A: the only removal Sícala proposes): the
 * `managePeople` policy (owners and admins), the same action (ManageProjectPeople::remove). Never on
 * a project shared with the company. The person is named by their memberId (list_team_members), so
 * only a current member of the company can be taken off this way. The card names the person and
 * the project (C6).
 */
final class RemoveProjectPersonTool implements Tool
{
    public function __construct(private readonly SlateTools $slate, private readonly Companies $companies, private readonly ManageProjectPeople $people) {}

    public function name(): string
    {
        return 'remove_project_person';
    }

    public function description(): string
    {
        return 'Propose taking one person (memberId from list_team_members) off one project. Only owners and admins can do this. The person sees who and which project, and must confirm.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId', 'memberId'], 'properties' => [
            'projectId' => ['type' => 'string', 'description' => 'The project id'],
            'memberId' => ['type' => 'string', 'description' => 'The person\'s memberId (list_team_members)'],
        ]];
    }

    public function rules(): array
    {
        return ['projectId' => ['required', 'string', 'max:36'], 'memberId' => ['required', 'string', 'uuid']];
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
        return in_array($context->role, ['owner', 'admin'], true) && Gate::forUser($context->user)->allows('viewAny', Project::class);
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        $refusal = $this->slate->refusal($arguments['projectId'] ?? null, 'managePeople', $context);
        if ($refusal !== null) {
            return $refusal;
        }
        $project = $this->slate->project($arguments['projectId'], $context);
        if ($project === null || $project->partnerGrant !== null) {
            return 'forbidden';
        }
        $member = $this->companies->activeMember(is_string($arguments['memberId'] ?? null) ? $arguments['memberId'] : '');
        if ($member === null || ! ProjectMember::query()->where('project_id', $project->id)->where('user_id', $member['userId'])->exists()) {
            return 'person_not_on_project';
        }

        return null;
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $project = $this->slate->project($arguments['projectId'] ?? null, $context);
        $member = $this->companies->activeMember(is_string($arguments['memberId'] ?? null) ? $arguments['memberId'] : '');

        return $project === null || $member === null ? [] : ['person' => $this->slate->personName($member['userId']), 'project' => $project->title];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $project = $this->slate->project($arguments['projectId'] ?? null, $context) ?? throw new ToolFailed('not_found');
        $member = $this->companies->activeMember(is_string($arguments['memberId'] ?? null) ? $arguments['memberId'] : '') ?? throw new ToolFailed('person_not_on_project');
        $this->slate->guard(fn () => $this->people->remove($project, $member['userId'], $context->userId));

        return ['projectId' => $project->id, 'removed' => true];
    }
}
