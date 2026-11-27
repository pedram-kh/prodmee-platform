<?php

namespace App\Domain\Greenlight\Sicala\Tools;

use App\Domain\Greenlight\Actions\Voting;
use App\Domain\Greenlight\Sicala\GreenlightTools;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;

/**
 * A manager closes a stage's vote now (P3, T4): after one vote at Initial review and Gut-check, with votes from more than half the pool at Quadrant and Committee; Voting::close. Always a card the person confirms.
 */
final class CloseGreenlightVoteTool extends GreenlightWriteTool
{
    public function __construct(private readonly GreenlightTools $gl, private readonly Voting $voting) {}

    public function name(): string
    {
        return 'close_greenlight_vote';
    }

    public function description(): string
    {
        return 'Propose closing a project\'s open greenlight vote now (owners and admins only): stage and round are the current ones. At Initial review and Gut-check it needs one vote; at Quadrant and Committee votes from more than half of the committee. The decision follows the usual rules. The person confirms.';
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

        return $p === null ? [] : ['project' => $p->project->title, 'stage' => $this->gl->label('stages', is_string($arguments['stage'] ?? null) ? $arguments['stage'] : null, $locale), 'round' => (string) (is_int($arguments['round'] ?? null) ? $arguments['round'] : '')];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null) ?? throw new ToolFailed('not_found');
        $this->gl->guard(fn () => $this->voting->close($p->started(), GreenlightTools::str($arguments, 'stage'), GreenlightTools::int($arguments, 'round'), $context->userId));

        return ['projectId' => $p->project->id, 'closed' => $arguments['stage']];
    }
}
