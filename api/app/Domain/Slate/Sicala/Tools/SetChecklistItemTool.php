<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Sicala\Services\ToolRisk;
use App\Domain\Slate\Actions\PartnerWrite;
use App\Domain\Slate\Actions\SetChecklistItem;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectChecklistItem;
use App\Domain\Slate\Services\PartnerAccess;
use App\Domain\Slate\Services\SlateLists;
use App\Domain\Slate\Sicala\SlateTools;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Tick or untick one item of a project's production checklist (P2-06 C-S2): the same rules as the
 * checklist route (a known item key; done true or false), the `update` policy, the same action
 * (SetChecklistItem) and, for a partner with edit, setter S7. The card names the item and its
 * change (C6).
 */
final class SetChecklistItemTool implements Tool
{
    public function __construct(
        private readonly SlateTools $slate,
        private readonly SlateLists $lists,
        private readonly PartnerAccess $partners,
        private readonly SetChecklistItem $set,
        private readonly PartnerWrite $writes,
    ) {}

    public function name(): string
    {
        return 'set_checklist_item';
    }

    public function description(): string
    {
        $items = array_map(fn (string $k) => $k.' = '.$this->lists->label('checklist', $k, 'en'), $this->lists->checklistKeys());

        return 'Propose ticking (done true) or unticking (done false) one item of a project\'s production checklist. itemKey is one of: '.implode('; ', $items).'. '
            .'get_project lists the items by name. The person sees the item and must confirm.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId', 'itemKey', 'done'], 'properties' => [
            'projectId' => ['type' => 'string', 'description' => 'The project id'],
            'itemKey' => ['type' => 'string', 'enum' => $this->lists->checklistKeys()],
            'done' => ['type' => 'boolean'],
        ]];
    }

    public function rules(): array
    {
        return [
            'projectId' => ['required', 'string', 'max:36'],
            'itemKey' => ['required', 'string', Rule::in($this->lists->checklistKeys())],
            'done' => ['required', 'boolean'],
        ];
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
        return $this->slate->refusal($arguments['projectId'] ?? null, 'update', $context);
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $project = $this->slate->project($arguments['projectId'] ?? null, $context);
        if ($project === null) {
            return [];
        }
        $locale = $this->slate->locale($context);
        $key = is_string($arguments['itemKey'] ?? null) ? $arguments['itemKey'] : '';
        $wasDone = $this->partners->rows($project, ProjectChecklistItem::class)->where('item_key', $key)->where('done', true)->exists();
        $state = fn (bool $done) => (string) __($done ? 'slate.card.done' : 'slate.card.pending', [], $locale);

        return ['project' => $project->title, 'item' => $this->slate->checklistItem($key, $locale), 'done' => SlateTools::change($state($wasDone), $state((bool) ($arguments['done'] ?? false)))];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $project = $this->slate->project($arguments['projectId'] ?? null, $context) ?? throw new ToolFailed('not_found');
        $key = is_string($arguments['itemKey'] ?? null) ? $arguments['itemKey'] : '';
        $done = (bool) ($arguments['done'] ?? false);
        $this->slate->guard(fn () => $this->writes->run($project, fn () => ($this->set)($project, $key, $done, $context->userId)));

        return ['projectId' => $project->id, 'itemKey' => $key, 'done' => $done];
    }
}
