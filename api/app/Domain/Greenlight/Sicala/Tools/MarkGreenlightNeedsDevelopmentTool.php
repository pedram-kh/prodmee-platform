<?php

namespace App\Domain\Greenlight\Sicala\Tools;

use App\Domain\Greenlight\Actions\RunPipeline;
use App\Domain\Greenlight\Sicala\GreenlightTools;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;

/**
 * Needs development at Ready (P3, T6): one more loop and a note in the log; the stage check the prototype's tool lacked (L2949); RunPipeline::needsDevelopment.
 */
final class MarkGreenlightNeedsDevelopmentTool extends GreenlightWriteTool
{
    public function __construct(private readonly GreenlightTools $gl, private readonly RunPipeline $run) {}

    public function name(): string
    {
        return 'mark_greenlight_needs_development';
    }

    public function description(): string
    {
        return 'Propose marking a project\'s greenlight as needing development before the committee (only at Ready for greenlight): it counts a development loop and keeps the note in the decision log. The person confirms.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId'], 'properties' => self::projectSchema() + ['note' => ['type' => ['string', 'null']]]];
    }

    public function rules(): array
    {
        return ['projectId' => ['required', 'string', 'max:36'], 'note' => ['sometimes', 'nullable', 'string', 'max:2000']];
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

        return $p === null ? [] : ['project' => $p->project->title, 'note' => is_string($arguments['note'] ?? null) ? $arguments['note'] : ''];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null) ?? throw new ToolFailed('not_found');
        $note = is_string($arguments['note'] ?? null) ? $arguments['note'] : null;
        $this->gl->guard(fn () => $this->run->needsDevelopment($p->started(), $note, $context->userId));

        return ['projectId' => $p->project->id];
    }
}
