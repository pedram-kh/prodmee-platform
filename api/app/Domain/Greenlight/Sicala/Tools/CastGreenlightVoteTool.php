<?php

namespace App\Domain\Greenlight\Sicala\Tools;

use App\Domain\Greenlight\Actions\Voting;
use App\Domain\Greenlight\Sicala\GreenlightTools;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;

/**
 * Cast the person's own vote at the open stage (P3, T2): only someone in the stage's pool, at the open stage and round; Quadrant only with all four scored (the prototype's tool skipped that lock, L2926); Voting::vote. Always a card the person confirms.
 */
final class CastGreenlightVoteTool extends GreenlightWriteTool
{
    public function __construct(private readonly GreenlightTools $gl, private readonly Voting $voting) {}

    public function name(): string
    {
        return 'cast_greenlight_vote';
    }

    public function description(): string
    {
        return 'Propose casting the person\'s OWN vote (yes, no or abstain) at a project\'s open greenlight stage. stage and round must be the pipeline\'s current ones (from get_greenlight). Only someone in that stage\'s pool may vote. Never vote without the person asking. The person confirms.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId', 'stage', 'round', 'value'], 'properties' => self::projectSchema() + ['stage' => ['type' => 'string', 'enum' => ['initial', 'gutcheck', 'quadrant', 'committee']], 'round' => ['type' => 'integer', 'minimum' => 1], 'value' => ['type' => 'string', 'enum' => ['yes', 'no', 'abstain']]]];
    }

    public function rules(): array
    {
        return ['projectId' => ['required', 'string', 'max:36'], 'stage' => ['required', 'string', 'in:initial,gutcheck,quadrant,committee'], 'round' => ['required', 'integer', 'min:1'], 'value' => ['required', 'string', 'in:yes,no,abstain']];
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        return $this->gl->voteRefusal($arguments['projectId'] ?? null, $arguments['stage'] ?? null, $arguments['round'] ?? null, $context->userId);
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null);
        $locale = $this->gl->locale($context);

        return $p === null ? [] : ['project' => $p->project->title, 'stage' => $this->gl->label('stages', is_string($arguments['stage'] ?? null) ? $arguments['stage'] : null, $locale), 'round' => (string) (is_int($arguments['round'] ?? null) ? $arguments['round'] : ''), 'vote' => $this->gl->label('votes', is_string($arguments['value'] ?? null) ? $arguments['value'] : null, $locale)];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null) ?? throw new ToolFailed('not_found');
        $stage = GreenlightTools::str($arguments, 'stage');
        $round = GreenlightTools::int($arguments, 'round');
        $this->gl->guard(fn () => $this->voting->vote($p->started(), $stage, $round, GreenlightTools::str($arguments, 'value'), $context->userId));

        return ['projectId' => $p->project->id, 'stage' => $stage, 'round' => $round, 'value' => $arguments['value']];
    }
}
