<?php

namespace App\Domain\Greenlight\Sicala\Tools;

use App\Domain\Greenlight\Actions\RunPipeline;
use App\Domain\Greenlight\Services\Intake;
use App\Domain\Greenlight\Services\Rules;
use App\Domain\Greenlight\Sicala\GreenlightTools;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;

/**
 * Answer the intake form (P3, I4): any of its keys and the documents provided; the route's rules (IntakeRequest's keys and lengths) and RunPipeline::intake.
 */
final class SetGreenlightIntakeTool extends GreenlightWriteTool
{
    public function __construct(private readonly GreenlightTools $gl, private readonly RunPipeline $run) {}

    public function name(): string
    {
        return 'set_greenlight_intake';
    }

    public function description(): string
    {
        return 'Propose answers for a project\'s greenlight intake form. fields maps a key to its text (an empty string clears it); keys: '.implode(', ', Intake::keys()).'. Required to leave Submission: '.implode(', ', Intake::required()).'. documentsProvided, if given, is the full list of documents provided: '.implode(', ', Rules::documentsProvided()).'. The person sees each answer and confirms.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId'], 'properties' => self::projectSchema() + ['fields' => ['type' => 'object', 'additionalProperties' => false, 'properties' => array_fill_keys(Intake::keys(), ['type' => 'string'])], 'documentsProvided' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => Rules::documentsProvided()]]]];
    }

    public function rules(): array
    {
        return ['projectId' => ['required', 'string', 'max:36'], 'fields' => ['sometimes', 'array:'.implode(',', Intake::keys())], 'fields.*' => ['nullable', 'string', 'max:'.Rules::int('intake.text_max')], 'documentsProvided' => ['sometimes', 'array'], 'documentsProvided.*' => ['string', 'in:'.implode(',', Rules::documentsProvided())]];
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
        $card = ['project' => $p->project->title];
        foreach ((array) ($arguments['fields'] ?? []) as $key => $value) {
            $card[$this->gl->label('intake', (string) $key, $locale)] = is_string($value) ? $value : '';
        }
        if (is_array($arguments['documentsProvided'] ?? null)) {
            $card['documentsProvided'] = implode(', ', array_map(fn (mixed $c) => $this->gl->label('documents_provided', is_string($c) ? $c : '', $locale), $arguments['documentsProvided']));
        }

        return $card;
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null) ?? throw new ToolFailed('not_found');
        /** @var array<string, string|null> $fields */
        $fields = (array) ($arguments['fields'] ?? []);
        $documents = is_array($arguments['documentsProvided'] ?? null) ? array_values(array_filter($arguments['documentsProvided'], 'is_string')) : null;
        $this->gl->guard(fn () => $this->run->intake($p->started(), $fields, $documents, $context->userId));

        return ['projectId' => $p->project->id, 'changed' => array_keys($fields)];
    }
}
