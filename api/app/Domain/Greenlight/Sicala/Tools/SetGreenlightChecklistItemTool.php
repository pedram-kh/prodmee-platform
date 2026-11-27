<?php

namespace App\Domain\Greenlight\Sicala\Tools;

use App\Domain\Greenlight\Actions\RunPipeline;
use App\Domain\Greenlight\Services\Rules;
use App\Domain\Greenlight\Sicala\GreenlightTools;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;

/**
 * One of the 22 check-list items (P3, I5): explicit values, never a flip; the route's rules and RunPipeline::checklist.
 */
final class SetGreenlightChecklistItemTool extends GreenlightWriteTool
{
    public function __construct(private readonly GreenlightTools $gl, private readonly RunPipeline $run) {}

    public function name(): string
    {
        return 'set_greenlight_checklist_item';
    }

    public function description(): string
    {
        return 'Propose answering one of the 22 items of a project\'s greenlight document check-list (itemNo 1–22, in order: '.implode(', ', Rules::checklist()).'): received yes, no or na; result pass, flag or na; an optional note. The person confirms.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId', 'itemNo'], 'properties' => self::projectSchema() + ['itemNo' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 22], 'received' => ['type' => ['string', 'null'], 'enum' => ['yes', 'no', 'na', null]], 'result' => ['type' => ['string', 'null'], 'enum' => ['pass', 'flag', 'na', null]], 'note' => ['type' => ['string', 'null']]]];
    }

    public function rules(): array
    {
        return ['projectId' => ['required', 'string', 'max:36'], 'itemNo' => ['required', 'integer', 'min:1', 'max:22'], 'received' => ['sometimes', 'nullable', 'string', 'in:yes,no,na'], 'result' => ['sometimes', 'nullable', 'string', 'in:pass,flag,na'], 'note' => ['sometimes', 'nullable', 'string', 'max:2000']];
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        return $this->gl->refusal($arguments['projectId'] ?? null, 'run');
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null);
        $locale = $this->gl->locale($context);
        if ($p === null) {
            return [];
        }
        $no = is_int($arguments['itemNo'] ?? null) ? $arguments['itemNo'] : 0;
        $card = ['project' => $p->project->title, 'item' => $no.'. '.$this->gl->label('checklist', Rules::checklist()[$no - 1] ?? null, $locale)];
        foreach (['received' => 'received', 'result' => 'results'] as $key => $group) {
            if (array_key_exists($key, $arguments)) {
                $card[$key] = $this->gl->label($group, is_string($arguments[$key]) ? $arguments[$key] : null, $locale);
            }
        }
        if (array_key_exists('note', $arguments)) {
            $card['note'] = is_string($arguments['note']) ? $arguments['note'] : '';
        }

        return $card;
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null) ?? throw new ToolFailed('not_found');
        /** @var array{received?: string|null, result?: string|null, note?: string|null} $values */
        $values = array_intersect_key($arguments, array_flip(['received', 'result', 'note']));
        $this->gl->guard(fn () => $this->run->checklist($p->started(), GreenlightTools::int($arguments, 'itemNo'), $values, $context->userId));

        return ['projectId' => $p->project->id, 'itemNo' => $arguments['itemNo']];
    }
}
