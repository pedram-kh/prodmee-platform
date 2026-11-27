<?php

namespace App\Domain\Greenlight\Sicala\Tools;

use App\Domain\Greenlight\Actions\Voting;
use App\Domain\Greenlight\Sicala\GreenlightTools;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;

/**
 * A manager reconsiders a pipeline not approved at a stage, in a new round (P3, T8, P3 = A); Voting::reconsider. Always a card the person confirms.
 */
final class ReconsiderGreenlightTool extends GreenlightWriteTool
{
    public function __construct(private readonly GreenlightTools $gl, private readonly Voting $voting) {}

    public function name(): string
    {
        return 'reconsider_greenlight';
    }

    public function description(): string
    {
        return 'Propose reconsidering a project whose greenlight was not approved at a stage (owners and admins only): stage is where it was not approved and round the current one (from get_greenlight). That stage is voted on again in a new round. The person confirms.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId', 'stage', 'round'], 'properties' => self::projectSchema() + ['stage' => ['type' => 'string', 'enum' => ['initial', 'gutcheck', 'quadrant', 'committee']], 'round' => ['type' => 'integer', 'minimum' => 1]]];
    }

    public function rules(): array
    {
        return ['projectId' => ['required', 'string', 'max:36'], 'stage' => ['required', 'string', 'in:initial,gutcheck,quadrant,committee'], 'round' => ['required', 'integer', 'min:1']];
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        return $this->gl->refusal($arguments['projectId'] ?? null, 'decide');
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null);
        $locale = $this->gl->locale($context);

        return $p === null ? [] : ['project' => $p->project->title, 'stage' => $this->gl->label('stages', is_string($arguments['stage'] ?? null) ? $arguments['stage'] : null, $locale), 'round' => (string) ((is_int($arguments['round'] ?? null) ? $arguments['round'] : 0) + 1)];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null) ?? throw new ToolFailed('not_found');
        $this->gl->guard(fn () => $this->voting->reconsider($p->started(), GreenlightTools::str($arguments, 'stage'), GreenlightTools::int($arguments, 'round'), $context->userId));

        return ['projectId' => $p->project->id, 'round' => GreenlightTools::int($arguments, 'round') + 1];
    }
}
