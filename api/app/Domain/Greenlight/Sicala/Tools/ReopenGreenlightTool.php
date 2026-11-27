<?php

namespace App\Domain\Greenlight\Sicala\Tools;

use App\Domain\Greenlight\Actions\Voting;
use App\Domain\Greenlight\Sicala\GreenlightTools;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;

/**
 * A manager reopens a greenlit committee vote in a new round (P3, T7, P3 = A); Voting::reopen. Always a card the person confirms.
 */
final class ReopenGreenlightTool extends GreenlightWriteTool
{
    public function __construct(private readonly GreenlightTools $gl, private readonly Voting $voting) {}

    public function name(): string
    {
        return 'reopen_greenlight';
    }

    public function description(): string
    {
        return 'Propose reopening the committee vote of a greenlit project (owners and admins only), in a new round: round is the current one (from get_greenlight). Everyone votes again. The person confirms.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId', 'round'], 'properties' => self::projectSchema() + ['round' => ['type' => 'integer', 'minimum' => 1]]];
    }

    public function rules(): array
    {
        return ['projectId' => ['required', 'string', 'max:36'], 'round' => ['required', 'integer', 'min:1']];
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        return $this->gl->refusal($arguments['projectId'] ?? null, 'decide');
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null);
        $locale = $this->gl->locale($context);

        return $p === null ? [] : ['project' => $p->project->title, 'stage' => $this->gl->label('stages', 'committee', $locale), 'round' => (string) ((is_int($arguments['round'] ?? null) ? $arguments['round'] : 0) + 1)];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null) ?? throw new ToolFailed('not_found');
        $this->gl->guard(fn () => $this->voting->reopen($p->started(), GreenlightTools::int($arguments, 'round'), $context->userId));

        return ['projectId' => $p->project->id, 'round' => GreenlightTools::int($arguments, 'round') + 1];
    }
}
