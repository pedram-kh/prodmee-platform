<?php

namespace App\Domain\Greenlight\Sicala\Tools;

use App\Domain\Greenlight\Actions\RunPipeline;
use App\Domain\Greenlight\Services\Rules;
use App\Domain\Greenlight\Sicala\GreenlightTools;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;

/**
 * The person's own score and note on a quadrant (P3; walk D5: each person's own): the route's rules and RunPipeline::quadrant. No files (attaching stays on the pipeline's page).
 */
final class ScoreGreenlightQuadrantTool extends GreenlightWriteTool
{
    public function __construct(private readonly GreenlightTools $gl, private readonly RunPipeline $run) {}

    public function name(): string
    {
        return 'score_greenlight_quadrant';
    }

    public function description(): string
    {
        return 'Propose the person\'s OWN score (strong, ok or weak, or null to clear) and/or note on one of a project\'s four greenlight quadrants: creative, finance, production, business. Each person scores separately; the Quadrant vote opens when every quadrant has at least one score. The person confirms.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId', 'quadrant'], 'properties' => self::projectSchema() + ['quadrant' => ['type' => 'string', 'enum' => Rules::quadrants()], 'score' => ['type' => ['string', 'null'], 'enum' => ['strong', 'ok', 'weak', null]], 'note' => ['type' => ['string', 'null']]]];
    }

    public function rules(): array
    {
        return ['projectId' => ['required', 'string', 'max:36'], 'quadrant' => ['required', 'string', 'in:'.implode(',', Rules::quadrants())], 'score' => ['sometimes', 'nullable', 'string', 'in:strong,ok,weak'], 'note' => ['sometimes', 'nullable', 'string', 'max:5000']];
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        return $this->gl->refusal($arguments['projectId'] ?? null, 'score');
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null);
        $locale = $this->gl->locale($context);
        if ($p === null) {
            return [];
        }
        $card = ['project' => $p->project->title, 'quadrant' => $this->gl->label('quadrants', is_string($arguments['quadrant'] ?? null) ? $arguments['quadrant'] : null, $locale)];
        if (array_key_exists('score', $arguments)) {
            $card['score'] = $this->gl->label('scores', is_string($arguments['score']) ? $arguments['score'] : null, $locale);
        }
        if (array_key_exists('note', $arguments)) {
            $card['note'] = is_string($arguments['note']) ? $arguments['note'] : '';
        }

        return $card;
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null) ?? throw new ToolFailed('not_found');
        $score = is_string($arguments['score'] ?? null) ? $arguments['score'] : null;
        $note = is_string($arguments['note'] ?? null) ? $arguments['note'] : null;
        $this->gl->guard(fn () => $this->run->quadrant($p->started(), GreenlightTools::str($arguments, 'quadrant'), array_key_exists('score', $arguments), $score, array_key_exists('note', $arguments), $note, $context->userId));

        return ['projectId' => $p->project->id, 'quadrant' => $arguments['quadrant']];
    }
}
