<?php

namespace App\Domain\Greenlight\Sicala\Tools;

use App\Domain\Greenlight\Actions\RunPipeline;
use App\Domain\Greenlight\Sicala\GreenlightTools;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;

/**
 * Choose who manages a pipeline, or nobody (P5 = A): the route's rule and RunPipeline::manager.
 */
final class SetGreenlightManagerTool extends GreenlightWriteTool
{
    public function __construct(private readonly GreenlightTools $gl, private readonly RunPipeline $run) {}

    public function name(): string
    {
        return 'set_greenlight_manager';
    }

    public function description(): string
    {
        return 'Propose who manages a project\'s greenlight pipeline: userId of an owner, admin or member (from list_team_members), or null for nobody. The person confirms.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId', 'userId'], 'properties' => self::projectSchema() + ['userId' => ['type' => ['string', 'null']]]];
    }

    public function rules(): array
    {
        return ['projectId' => ['required', 'string', 'max:36'], 'userId' => ['present', 'nullable', 'uuid']];
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        return $this->gl->refusal($arguments['projectId'] ?? null, 'run');
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null);
        $locale = $this->gl->locale($context);

        return $p === null ? [] : ['project' => $p->project->title, 'manager' => $this->gl->personName(is_string($arguments['userId'] ?? null) ? $arguments['userId'] : null)];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null) ?? throw new ToolFailed('not_found');
        $userId = is_string($arguments['userId'] ?? null) ? $arguments['userId'] : null;
        $this->gl->guard(fn () => $this->run->manager($p->started(), $userId, $context->userId));

        return ['projectId' => $p->project->id];
    }
}
