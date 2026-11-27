<?php

namespace App\Domain\Greenlight\Sicala\Tools;

use App\Domain\Greenlight\Actions\RunPipeline;
use App\Domain\Greenlight\Sicala\GreenlightTools;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;

/**
 * Ready → the committee (P3, T5): the 22 items answered and a committee (checked at confirm) and RunPipeline::send.
 */
final class SendGreenlightToCommitteeTool extends GreenlightWriteTool
{
    public function __construct(private readonly GreenlightTools $gl, private readonly RunPipeline $run) {}

    public function name(): string
    {
        return 'send_greenlight_to_committee';
    }

    public function description(): string
    {
        return 'Propose sending a project\'s greenlight from Ready for greenlight to the greenlight committee\'s vote. It needs all 22 check-list items answered. The person confirms.';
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

        return $refusal ?? ($this->gl->pipeline($arguments['projectId'])?->greenlight?->stage === 'ready' ? null : 'greenlight_stage_conflict');
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null);
        $locale = $this->gl->locale($context);

        return $p === null ? [] : ['project' => $p->project->title, 'stage' => $this->gl->label('stages', 'ready', $locale).' → '.$this->gl->label('stages', 'committee', $locale)];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null) ?? throw new ToolFailed('not_found');
        $this->gl->guard(fn () => $this->run->send($p->started(), $context->userId));

        return ['projectId' => $p->project->id, 'stage' => 'committee'];
    }
}
