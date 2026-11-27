<?php

namespace App\Domain\Greenlight\Sicala\Tools;

use App\Domain\Greenlight\Actions\RunPipeline;
use App\Domain\Greenlight\Sicala\GreenlightTools;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;

/**
 * Name or remove an approver of Initial review or Gut-check (P3): the route's rules (an active owner, admin or member; only while the stage is undecided; C2) and RunPipeline. The prototype's tool could only add.
 */
final class NameGreenlightApproverTool extends GreenlightWriteTool
{
    public function __construct(private readonly GreenlightTools $gl, private readonly RunPipeline $run) {}

    public function name(): string
    {
        return 'name_greenlight_approver';
    }

    public function description(): string
    {
        return 'Propose naming (action add) or removing (action remove) an approver of a project\'s greenlight stage initial (Initial review) or gutcheck (Gut-check). userId is a member of the company (from list_team_members). The person confirms.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId', 'stage', 'userId', 'action'], 'properties' => self::projectSchema() + ['stage' => ['type' => 'string', 'enum' => ['initial', 'gutcheck']], 'userId' => ['type' => 'string'], 'action' => ['type' => 'string', 'enum' => ['add', 'remove']]]];
    }

    public function rules(): array
    {
        return ['projectId' => ['required', 'string', 'max:36'], 'stage' => ['required', 'string', 'in:initial,gutcheck'], 'userId' => ['required', 'uuid'], 'action' => ['required', 'string', 'in:add,remove']];
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        return $this->gl->refusal($arguments['projectId'] ?? null, 'run');
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null);
        $locale = $this->gl->locale($context);

        return $p === null ? [] : ['project' => $p->project->title, 'stage' => $this->gl->label('stages', is_string($arguments['stage'] ?? null) ? $arguments['stage'] : null, $locale), ($arguments['action'] ?? '') === 'remove' ? 'removeApprover' : 'approver' => $this->gl->personName(is_string($arguments['userId'] ?? null) ? $arguments['userId'] : null)];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null) ?? throw new ToolFailed('not_found');
        $stage = GreenlightTools::str($arguments, 'stage');
        $userId = GreenlightTools::str($arguments, 'userId');
        $this->gl->guard(fn () => ($arguments['action'] ?? '') === 'remove'
            ? $this->run->removeApprover($p->started(), $stage, $userId, $context->userId)
            : $this->run->addApprover($p->started(), $stage, $userId, $context->userId));

        return ['projectId' => $p->project->id, 'stage' => $stage, 'action' => $arguments['action']];
    }
}
