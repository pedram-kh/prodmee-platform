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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Put one person of the company on one or more projects, in one card (P2-06 C-S2, QC4 = A): the
 * same rule as the people route (an active membership of this company), the `managePeople` policy
 * on every project (owners and admins), the same action (ManageProjectPeople::add), all or nothing.
 * Never on a project shared with the company (a partner never manages people, D-C2). The card names
 * the person and their role, and each project (C6).
 */
final class AddProjectPeopleTool implements Tool
{
    private const MAX_PROJECTS = 20;

    public function __construct(private readonly SlateTools $slate, private readonly Companies $companies, private readonly ManageProjectPeople $people) {}

    public function name(): string
    {
        return 'add_project_people';
    }

    public function description(): string
    {
        return 'Propose putting one person of the current company (memberId from list_team_members) on one or more projects (projectIds, at most '.self::MAX_PROJECTS.'), in one proposal. '
            .'Only owners and admins can do this. The person sees who and which projects, and must confirm; they are told in the app.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['memberId', 'projectIds'], 'properties' => [
            'memberId' => ['type' => 'string', 'description' => 'The person\'s memberId (list_team_members)'],
            'projectIds' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'The project ids'],
        ]];
    }

    public function rules(): array
    {
        return [
            'memberId' => ['required', 'string', 'uuid'],
            'projectIds' => ['required', 'array', 'min:1', 'max:'.self::MAX_PROJECTS],
            'projectIds.*' => ['required', 'string', 'max:36', 'distinct'],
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
        return in_array($context->role, ['owner', 'admin'], true) && Gate::forUser($context->user)->allows('viewAny', Project::class);
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        $member = $this->companies->activeMember(is_string($arguments['memberId'] ?? null) ? $arguments['memberId'] : '');
        if ($member === null) {
            return 'person_not_member';
        }
        foreach ($this->projectIds($arguments) as $id) {
            $refusal = $this->slate->refusal($id, 'managePeople', $context);
            if ($refusal !== null) {
                return $refusal;
            }
            if ($this->slate->project($id, $context)?->partnerGrant !== null) {
                return 'forbidden';
            }
            if (ProjectMember::query()->where('project_id', $id)->where('user_id', $member['userId'])->exists()) {
                return 'person_already_on';
            }
        }

        return null;
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $member = $this->companies->activeMember(is_string($arguments['memberId'] ?? null) ? $arguments['memberId'] : '');
        if ($member === null) {
            return [];
        }
        $locale = $this->slate->locale($context);
        $titles = [];
        foreach ($this->projectIds($arguments) as $id) {
            $titles[] = $this->slate->project($id, $context)->title ?? SlateTools::EMPTY;
        }

        return ['person' => $this->slate->personName($member['userId']).' ('.__('roles.'.$member['role'], [], $locale).')', 'projects' => implode(', ', $titles)];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $memberId = is_string($arguments['memberId'] ?? null) ? $arguments['memberId'] : '';
        $projects = [];
        foreach ($this->projectIds($arguments) as $id) {
            $projects[] = $this->slate->project($id, $context) ?? throw new ToolFailed('not_found');
        }
        // All or nothing (QC4): one transaction for every project.
        $this->slate->guard(fn () => DB::transaction(function () use ($projects, $memberId, $context): void {
            foreach ($projects as $project) {
                $this->people->add($project, $memberId, $context->userId);
            }
        }));

        return ['memberId' => $memberId, 'projectIds' => array_map(fn (Project $p) => $p->id, $projects)];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return list<string>
     */
    private function projectIds(array $arguments): array
    {
        $ids = $arguments['projectIds'] ?? [];

        return is_array($ids) ? array_values(array_filter($ids, 'is_string')) : [];
    }
}
