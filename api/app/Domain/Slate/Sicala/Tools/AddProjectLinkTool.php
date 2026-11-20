<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Sicala\Services\ToolRisk;
use App\Domain\Slate\Actions\ManageLinks;
use App\Domain\Slate\Actions\PartnerWrite;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Sicala\SlateTools;
use Illuminate\Support\Facades\Gate;

/**
 * Add a link to a project (P2-06 C-S2): the same rules as the link route (LinkRequest; the action
 * adds `https://` when there is no scheme, http and https only, at most 50), the `update` policy, the
 * same action (ManageLinks::add) and, for a partner with edit, setter S7. The card shows the address
 * as it will be saved (C6).
 */
final class AddProjectLinkTool implements Tool
{
    public function __construct(private readonly SlateTools $slate, private readonly ManageLinks $links, private readonly PartnerWrite $writes) {}

    public function name(): string
    {
        return 'add_project_link';
    }

    public function description(): string
    {
        return 'Propose adding a link (an http or https address, with an optional label) to a project\'s links. The person sees it and must confirm.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId', 'url'], 'properties' => [
            'projectId' => ['type' => 'string', 'description' => 'The project id'],
            'url' => ['type' => 'string', 'description' => 'The address'],
            'label' => ['type' => 'string', 'description' => 'A short label'],
        ]];
    }

    public function rules(): array
    {
        return ['projectId' => ['required', 'string', 'max:36'], 'label' => ['sometimes', 'nullable', 'string', 'max:120'], 'url' => ['required', 'string', 'max:2040']];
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

        // The route's own check, before a card: an address it would refuse is not proposed.
        return ManageLinks::normalise(is_string($arguments['url'] ?? null) ? $arguments['url'] : '') === null ? 'invalid_input:url' : null;
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $project = $this->slate->project($arguments['projectId'] ?? null, $context);
        if ($project === null) {
            return [];
        }
        $card = ['project' => $project->title, 'url' => ManageLinks::normalise(is_string($arguments['url'] ?? null) ? $arguments['url'] : '') ?? ''];
        if (is_string($arguments['label'] ?? null) && trim($arguments['label']) !== '') {
            $card['label'] = trim($arguments['label']);
        }

        return $card;
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $project = $this->slate->project($arguments['projectId'] ?? null, $context) ?? throw new ToolFailed('not_found');
        $label = is_string($arguments['label'] ?? null) ? $arguments['label'] : null;
        $url = is_string($arguments['url'] ?? null) ? $arguments['url'] : '';
        $link = $this->slate->guard(fn () => $this->writes->run($project, fn () => $this->links->add($project, $label, $url, $context->userId)));

        return ['projectId' => $project->id, 'linkId' => $link->id];
    }
}
