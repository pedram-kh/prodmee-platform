<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolRisk;
use App\Domain\Slate\Actions\CreateProject;
use App\Domain\Slate\Http\Requests\ProjectRequest;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\OptionChoices;
use App\Domain\Slate\Sicala\SlateTools;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Create a project at the Idea stage (P2-06 C-S2): the same rules as POST /projects
 * (ProjectRequest: title and format required), the `create` policy (owners, admins and members of
 * the company; never an external or a partner) and the same action (CreateProject). The creator is
 * put on it. The card lists every field given (C6).
 */
final class CreateProjectTool implements Tool
{
    public function __construct(
        private readonly SlateTools $slate,
        private readonly OptionChoices $choices,
        private readonly CreateProject $create,
    ) {}

    public function name(): string
    {
        return 'create_project';
    }

    public function description(): string
    {
        return 'Propose creating a project of the current company at the Idea stage. title and format are required; any other field of update_project may be given too. '
            .'The person sees every field and must confirm. Only for people of the company (not externals).';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['title', 'format'], 'properties' => SlateToolSchemas::projectFields()];
    }

    public function rules(): array
    {
        return ProjectRequest::rulesFor(true, false);
    }

    public function risk(): ToolRisk
    {
        return ToolRisk::Write;
    }

    public function doors(): array
    {
        return ['company'];
    }

    public function allowed(ToolContext $context): bool
    {
        return Gate::forUser($context->user)->allows('create', Project::class);
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        if (Gate::forUser($context->user)->denies('create', Project::class)) {
            return 'forbidden';
        }
        if (($wrong = ProjectRequest::notOneChoice($arguments)) !== []) {
            return 'invalid_input:'.implode(',', $wrong);
        }
        try {
            ProjectRequest::columnsFrom($arguments, $this->choices);
        } catch (ValidationException $e) {
            return substr('invalid_input:'.implode(',', array_keys($e->errors())), 0, 64);
        }

        return null;
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $locale = $this->slate->locale($context);
        $card = [];
        foreach ($arguments as $name => $value) {
            $shown = match ($name) {
                'format', 'genre' => is_array($value) ? $this->slate->optionLabel($name, is_string($value['code'] ?? null) ? $value['code'] : null, is_string($value['optionId'] ?? null) ? $value['optionId'] : null, $locale) : null,
                'budgetTier' => $this->slate->budgetLabel(is_string($value) && $value !== '' ? $value : null),
                'origin' => $this->slate->originLabel(is_string($value) ? $value : null, $locale),
                'productionType' => $this->slate->productionTypeLabel(is_string($value) ? $value : null, $locale),
                default => is_string($value) ? trim($value) : null,
            };
            if ($shown !== null && $shown !== '') {
                $card[$name] = $shown;
            }
        }
        $card['stage'] = $this->slate->stage('idea', $locale);

        return $card;
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $project = $this->slate->guard(fn () => ($this->create)(ProjectRequest::columnsFrom($arguments, $this->choices), $context->userId));

        return ['projectId' => $project->id, 'title' => $project->title];
    }
}
