<?php

namespace App\Domain\Greenlight\Sicala\Tools;

use App\Domain\Greenlight\Actions\ManageNotes;
use App\Domain\Greenlight\Sicala\GreenlightTools;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;

/**
 * A note on a pipeline (P3): insiders; ManageNotes::add.
 */
final class AddGreenlightNoteTool extends GreenlightWriteTool
{
    public function __construct(private readonly GreenlightTools $gl, private readonly ManageNotes $notes) {}

    public function name(): string
    {
        return 'add_greenlight_note';
    }

    public function description(): string
    {
        return 'Propose adding a note to a project\'s greenlight pipeline, seen by everyone who sees the pipeline. The person confirms.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId', 'body'], 'properties' => self::projectSchema() + ['body' => ['type' => 'string']]];
    }

    public function rules(): array
    {
        return ['projectId' => ['required', 'string', 'max:36'], 'body' => ['required', 'string', 'max:2000', 'regex:/\\S/']];
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        return $this->gl->refusal($arguments['projectId'] ?? null, 'run');
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null);
        $locale = $this->gl->locale($context);

        return $p === null ? [] : ['project' => $p->project->title, 'note' => is_string($arguments['body'] ?? null) ? $arguments['body'] : ''];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null) ?? throw new ToolFailed('not_found');
        $this->gl->guard(fn () => $this->notes->add($p->started(), GreenlightTools::str($arguments, 'body'), $context->userId));

        return ['projectId' => $p->project->id];
    }
}
