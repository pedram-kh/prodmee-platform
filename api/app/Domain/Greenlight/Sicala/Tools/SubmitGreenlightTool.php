<?php

namespace App\Domain\Greenlight\Sicala\Tools;

use App\Domain\Greenlight\Actions\RunPipeline;
use App\Domain\Greenlight\Sicala\GreenlightTools;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;

/**
 * Submission → Initial review (P3, T1): the intake complete and an approver at both stages (the route's checks, at confirm) and RunPipeline::submit.
 */
final class SubmitGreenlightTool extends GreenlightWriteTool
{
    public function __construct(private readonly GreenlightTools $gl, private readonly RunPipeline $run) {}

    public function name(): string
    {
        return 'submit_greenlight';
    }

    public function description(): string
    {
        return 'Propose moving a project\'s greenlight from Submission and intake to Initial review. It needs the six required intake answers and at least one approver for Initial review and one for Gut-check. The person confirms.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId'], 'properties' => self::projectSchema() + []];
    }

    public function rules(): array
    {
        return ['projectId' => ['required', 'string', 'max:36']];
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        $refusal = $this->gl->refusal($arguments['projectId'] ?? null, 'run');

        return $refusal ?? ($this->gl->pipeline($arguments['projectId'])?->greenlight?->stage === 'submission' ? null : 'greenlight_stage_conflict');
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null);
        $locale = $this->gl->locale($context);

        return $p === null ? [] : ['project' => $p->project->title, 'stage' => $this->gl->label('stages', 'submission', $locale).' → '.$this->gl->label('stages', 'initial', $locale)];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null) ?? throw new ToolFailed('not_found');
        $this->gl->guard(fn () => $this->run->submit($p->started(), $context->userId));

        return ['projectId' => $p->project->id, 'stage' => 'initial'];
    }
}
