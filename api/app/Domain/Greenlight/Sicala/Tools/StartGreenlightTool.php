<?php

namespace App\Domain\Greenlight\Sicala\Tools;

use App\Domain\Greenlight\Actions\RunPipeline;
use App\Domain\Greenlight\Sicala\GreenlightTools;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;

/**
 * Start a project's greenlight pipeline at Submission and intake (P3, T0): the route's rule (insiders of a live project, one pipeline per project) and RunPipeline::start.
 */
final class StartGreenlightTool extends GreenlightWriteTool
{
    public function __construct(private readonly GreenlightTools $gl, private readonly RunPipeline $run) {}

    public function name(): string
    {
        return 'start_greenlight';
    }

    public function description(): string
    {
        return 'Propose starting the greenlight pipeline of one project (a project has one): it begins at Submission and intake. The person confirms.';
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
        return $this->gl->refusal($arguments['projectId'] ?? null, 'start');
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null);
        $locale = $this->gl->locale($context);

        return $p === null ? [] : ['project' => $p->project->title];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null) ?? throw new ToolFailed('not_found');
        $this->gl->guard(fn () => $this->run->start($p->project->id, $context->userId));

        return ['projectId' => $p->project->id, 'stage' => 'submission'];
    }
}
