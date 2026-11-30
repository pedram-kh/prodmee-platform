<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Sicala\Services\ToolRisk;
use App\Domain\Slate\Actions\PartnerWrite;
use App\Domain\Slate\Actions\UpdateProject;
use App\Domain\Slate\Http\Requests\ProjectRequest;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\OptionChoices;
use App\Domain\Slate\Sicala\SlateTools;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Change several fields of one project in one card (P2-06 C-S2, DC-3 = A): the same rules as
 * PATCH /projects/{id} (ProjectRequest), the `update` policy, the same action (UpdateProject) and,
 * for a partner with edit, setter S7 (PartnerWrite). A partner never sets origin or internal notes
 * (C10) nor one of the owner company's own formats or genres (TD-058). The card lists each field
 * as old → new (C6).
 */
final class UpdateProjectTool implements Tool
{
    public function __construct(
        private readonly SlateTools $slate,
        private readonly OptionChoices $choices,
        private readonly UpdateProject $update,
        private readonly PartnerWrite $writes,
    ) {}

    public function name(): string
    {
        return 'update_project';
    }

    public function description(): string
    {
        return 'Propose changes to the fields of one project (several fields in one proposal): title, format, genre, origin, productionType, budgetTier, language, episodes, territory, logline, tagline, concept, whyNow, references, participants (cast and talent), packaging, notes (internal). '
            .'Send only the fields to change; an empty string clears a field. Format and genre are {"code": …} for a built-in item. Never the stage: use move_project_stage. '
            .'The person sees each field as old → new and must confirm. A partner company cannot change origin, production type or internal notes.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId'], 'properties' => ['projectId' => ['type' => 'string', 'description' => 'The project id']] + SlateToolSchemas::projectFields()];
    }

    public function rules(): array
    {
        return ['projectId' => ['required', 'string', 'max:36']] + ProjectRequest::rulesFor(false, false);
    }

    public function risk(): ToolRisk
    {
        return ToolRisk::Write;
    }

    public function doors(): array
    {
        return ['company'];
    }

    /** People of a company (a partner too, refused per project by authorize()); never an external. */
    public function allowed(ToolContext $context): bool
    {
        return in_array($context->role, ['owner', 'admin', 'member'], true) && Gate::forUser($context->user)->allows('viewAny', Project::class);
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        $refusal = $this->slate->refusal($arguments['projectId'] ?? null, 'update', $context);
        if ($refusal !== null) {
            return $refusal;
        }
        $fields = self::fields($arguments);
        if ($fields === []) {
            return 'invalid_input:no_fields';
        }
        if (($wrong = ProjectRequest::notOneChoice($fields)) !== []) {
            return 'invalid_input:'.implode(',', $wrong);
        }
        /** @var Project $project */
        $project = $this->slate->project($arguments['projectId'], $context);
        if ($project->partnerGrant !== null) {
            // C10 and TD-058: what a partner's own route refuses.
            if (array_key_exists('origin', $fields) || array_key_exists('notes', $fields) || array_key_exists('productionType', $fields)) {
                return 'forbidden_field';
            }
            foreach (['format', 'genre'] as $kind) {
                if (is_array($fields[$kind] ?? null) && filled($fields[$kind]['optionId'] ?? null)) {
                    return 'forbidden_field';
                }
            }

            return null;
        }
        try {
            ProjectRequest::columnsFrom($fields, $this->choices, $project);
        } catch (ValidationException $e) {
            return substr('invalid_input:'.implode(',', array_keys($e->errors())), 0, 64);
        }

        return null;
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $project = $this->slate->project($arguments['projectId'] ?? null, $context);
        if ($project === null) {
            return [];
        }
        $locale = $this->slate->locale($context);
        $card = ['project' => $project->title];
        foreach (self::fields($arguments) as $name => $value) {
            $column = ProjectRequest::TEXT[$name] ?? $name;
            $old = $this->slate->currentLabel($project, $column, $locale);
            $new = match ($name) {
                'format', 'genre' => is_array($value) ? $this->slate->optionLabel($name, is_string($value['code'] ?? null) ? $value['code'] : null, is_string($value['optionId'] ?? null) ? $value['optionId'] : null, $locale) : null,
                'budgetTier' => $this->slate->budgetLabel(is_string($value) && $value !== '' ? $value : null),
                'origin' => $this->slate->originLabel(is_string($value) ? $value : null, $locale),
                'productionType' => $this->slate->productionTypeLabel(is_string($value) ? $value : null, $locale),
                default => is_string($value) ? trim($value) : null,
            };
            $card[$name] = SlateTools::change($old, $new);
        }

        return $card;
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $project = $this->slate->project($arguments['projectId'] ?? null, $context) ?? throw new ToolFailed('not_found');
        $fields = self::fields($arguments);

        // The owner's options resolve inside S7 for a partner, as the route does.
        $this->slate->guard(fn () => $this->writes->run($project, fn () => ($this->update)($project, ProjectRequest::columnsFrom($fields, $this->choices, $project), $context->userId)));

        return ['projectId' => $project->id, 'changed' => array_keys($fields)];
    }

    /**
     * The project fields of the arguments (everything but the id).
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private static function fields(array $arguments): array
    {
        return array_intersect_key($arguments, array_flip([...array_keys(ProjectRequest::TEXT), 'format', 'genre']));
    }
}
