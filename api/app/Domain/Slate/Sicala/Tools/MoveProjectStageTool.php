<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Sicala\Services\ToolRisk;
use App\Domain\Slate\Actions\MoveProjectStage;
use App\Domain\Slate\Actions\PartnerWrite;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\SlateLists;
use App\Domain\Slate\Sicala\SlateTools;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Move a project to another stage (P2-06 C-S2): the same rules as the move route (MoveStageRequest:
 * `from` is the stage the person saw, `to` a different one), the `update` policy, the same action
 * (MoveProjectStage) and, for a partner with edit, setter S7. If the project moved in between,
 * nothing changes: no card when `from` is not where it is now, and `stage_conflict` at confirm.
 */
final class MoveProjectStageTool implements Tool
{
    public function __construct(
        private readonly SlateTools $slate,
        private readonly SlateLists $lists,
        private readonly MoveProjectStage $move,
        private readonly PartnerWrite $writes,
    ) {}

    public function name(): string
    {
        return 'move_project_stage';
    }

    public function description(): string
    {
        return 'Propose moving one project to another stage. from is the project\'s current stage code (from get_project or the context), to the new one. '
            .'Stages in order: '.implode(', ', $this->lists->stages()).'. The person sees old → new stage and must confirm.';
    }

    public function schema(): array
    {
        $stages = $this->lists->stages();

        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId', 'from', 'to'], 'properties' => [
            'projectId' => ['type' => 'string', 'description' => 'The project id'],
            'from' => ['type' => 'string', 'enum' => $stages, 'description' => 'The current stage'],
            'to' => ['type' => 'string', 'enum' => $stages, 'description' => 'The new stage'],
        ]];
    }

    public function rules(): array
    {
        $stages = $this->lists->stages();

        return [
            'projectId' => ['required', 'string', 'max:36'],
            'from' => ['required', 'string', Rule::in($stages)],
            'to' => ['required', 'string', Rule::in($stages), 'different:from'],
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

    /** People of a company (a partner too, refused per project by authorize()); never an external. */
    public function allowed(ToolContext $context): bool
    {
        return in_array($context->role, ['owner', 'admin', 'member'], true) && Gate::forUser($context->user)->allows('viewAny', Project::class);
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        $refusal = $this->slate->refusal($arguments['projectId'] ?? null, 'update', $context);
        if ($refusal !== null) {
            return $refusal;
        }
        $project = $this->slate->project($arguments['projectId'], $context);

        return $project !== null && $project->stage !== ($arguments['from'] ?? null) ? 'stage_conflict' : null;
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $project = $this->slate->project($arguments['projectId'] ?? null, $context);
        $locale = $this->slate->locale($context);
        $from = is_string($arguments['from'] ?? null) ? $arguments['from'] : '';
        $to = is_string($arguments['to'] ?? null) ? $arguments['to'] : '';

        return $project === null ? [] : ['project' => $project->title, 'stage' => SlateTools::change($this->slate->stage($from, $locale), $this->slate->stage($to, $locale))];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $project = $this->slate->project($arguments['projectId'] ?? null, $context) ?? throw new ToolFailed('not_found');
        $from = is_string($arguments['from'] ?? null) ? $arguments['from'] : '';
        $to = is_string($arguments['to'] ?? null) ? $arguments['to'] : '';
        $moved = $this->slate->guard(fn () => $this->writes->run($project, fn () => ($this->move)($project, $from, $to, $context->userId)));

        return ['projectId' => $moved->id, 'stage' => $moved->stage];
    }
}
