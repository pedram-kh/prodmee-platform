<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Slate\Actions\ManageDistribution;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\ProjectAccess;
use App\Domain\Slate\Sicala\SlateTools;

/**
 * Add a contact to a project's distribution list (P2-06 C-S7): the same rules as the route
 * (DistributionContactRequest), its rule (the owner company only, `manageDistribution`; never a
 * partner or an external, DB-7 = A), the same action. The card shows the name, the email and the group
 * (C6).
 */
final class AddDistributionContactTool extends SlateWriteTool
{
    public function __construct(private readonly SlateTools $slate, private readonly ManageDistribution $manage, private readonly ProjectAccess $access) {}

    public function name(): string
    {
        return 'add_distribution_contact';
    }

    public function description(): string
    {
        return 'Propose adding a contact to a project\'s distribution list: name, group (cast, crew or other) and optionally email. Owner company only. The person sees it and must confirm.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId', 'name', 'group'], 'properties' => [
            'projectId' => ['type' => 'string', 'description' => 'The project id'],
            'name' => ['type' => 'string', 'description' => 'The contact\'s name'],
            'email' => ['type' => 'string', 'description' => 'Their email'],
            'group' => ['type' => 'string', 'enum' => ['cast', 'crew', 'other']],
        ]];
    }

    public function rules(): array
    {
        return [
            'projectId' => ['required', 'string', 'max:36'],
            'name' => ['required', 'string', 'max:160', 'regex:/\S/'],
            'email' => ['sometimes', 'nullable', 'string', 'max:254', 'email:rfc'],
            'group' => ['required', 'string', 'in:cast,crew,other'],
        ];
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        $refusal = $this->slate->refusal($arguments['projectId'] ?? null, 'manageDistribution', $context);
        if ($refusal !== null) {
            return $refusal;
        }
        /** @var Project $project */
        $project = $this->slate->project($arguments['projectId'], $context);

        return ProjectAccess::seesDistribution($this->access->audience($project)) ? null : 'forbidden';
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $project = $this->slate->project($arguments['projectId'] ?? null, $context);
        if ($project === null) {
            return [];
        }
        $locale = $this->slate->locale($context);
        $card = ['project' => $project->title, 'name' => is_string($arguments['name'] ?? null) ? trim($arguments['name']) : ''];
        if (is_string($arguments['email'] ?? null) && trim($arguments['email']) !== '') {
            $card['email'] = trim($arguments['email']);
        }
        $card['group'] = (string) __('slate.distribution.'.(is_string($arguments['group'] ?? null) ? $arguments['group'] : 'other'), [], $locale);

        return $card;
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $project = $this->slate->project($arguments['projectId'] ?? null, $context) ?? throw new ToolFailed('not_found');
        /** @var array{name: string, email?: string|null, group: string} $fields */
        $fields = array_intersect_key($arguments, array_flip(['name', 'email', 'group']));
        $contact = $this->slate->guard(fn () => $this->manage->add($project, $fields, $context->userId));

        return ['projectId' => $project->id, 'contactId' => $contact->id];
    }
}
