<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Sicala\Services\ToolRisk;
use App\Domain\Slate\Http\Resources\ProjectPerson;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectChecklistItem;
use App\Domain\Slate\Models\ProjectComment;
use App\Domain\Slate\Models\ProjectLink;
use App\Domain\Slate\Services\ProjectAccess;
use App\Domain\Slate\Services\ProjectPeople;
use App\Domain\Slate\Services\SlateLabels;
use App\Domain\Slate\Services\SlateLists;
use Illuminate\Support\Facades\Gate;

/**
 * Everything about one project of the current company (P2-01, D8): the one-pager, the checklist
 * (done and pending items), links and the last 10 internal comments. Read only. Resolved through
 * ProjectAccess and the project page's own policy: a project the person cannot see, of another
 * company, or a made-up id are the same `not_found`. Labels, not codes (C7). For an external
 * (P2-02 D5, D16): no internal notes, budget, origin or comments. Those keys are left out, not null
 * (walk F6), so Sícala never reports them as empty. `people`: names and whether each is external
 * (never emails).
 */
final class GetProject implements Tool
{
    public function __construct(
        private readonly ProjectAccess $access,
        private readonly SlateLists $lists,
        private readonly SlateLabels $labels,
        private readonly Accounts $accounts,
        private readonly ProjectPeople $people,
    ) {}

    public function name(): string
    {
        return 'get_project';
    }

    public function description(): string
    {
        return 'Read one project of the current company by its id (from search_projects, or the currentProject in the context): '
            .'title, stage, format, genre, origin, budget, language, episodes, territory, logline, tagline, concept, why now, references, '
            .'cast and talent, packaging, internal notes, the people on it (names; external collaborators marked), the production checklist (done and pending items), links, and the last 10 internal comments. '
            .'For an external collaborator, origin, budget, internal notes and comments are not shared with them and are left out of the answer: never describe them as empty.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId'], 'properties' => [
            'projectId' => ['type' => 'string', 'description' => 'The project id'],
        ]];
    }

    public function rules(): array
    {
        return ['projectId' => ['required', 'string', 'max:36']];
    }

    public function risk(): ToolRisk
    {
        return ToolRisk::Read;
    }

    public function doors(): array
    {
        return ['company'];
    }

    public function allowed(ToolContext $context): bool
    {
        return Gate::forUser($context->user)->allows('viewAny', Project::class);
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        return [];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $project = $this->access->find(is_string($arguments['projectId'] ?? null) ? $arguments['projectId'] : '');
        if ($project === null || Gate::forUser($context->user)->denies('view', $project)) {
            throw new ToolFailed('not_found');
        }
        $project->loadMissing(['formatOption', 'genreOption']);
        $locale = $this->accounts->findById($context->userId)->locale ?? 'en';

        /** @var list<string> $done */
        $done = ProjectChecklistItem::query()->where('project_id', $project->id)->where('done', true)->orderBy('item_key')->pluck('item_key')->all();
        $pending = array_values(array_diff($this->lists->checklistKeys(), $done));
        $internal = $this->access->audience() === ProjectAccess::INTERNAL;
        $comments = ! $internal ? [] : array_values(ProjectComment::query()->where('project_id', $project->id)->orderByDesc('created_at')->orderByDesc('id')->limit(10)->get()->all());
        $authors = $this->accounts->summaries(array_values(array_unique(array_filter(array_map(fn (ProjectComment $c) => $c->author_id, $comments), 'is_string'))));

        $fields = [
            'id' => $project->id,
            'title' => $project->title,
            'archived' => $project->trashed(),
            'stage' => $this->labels->stage($project->stage, $locale),
            'format' => $this->labels->format($project, $locale),
            'genre' => $this->labels->genre($project, $locale),
            'origin' => $project->origin,
            'budget' => $this->labels->budget($project->budget_tier),
            'language' => $project->language,
            'episodes' => $project->episodes,
            'territory' => $project->territory,
            'logline' => $project->logline,
            'tagline' => $project->tagline,
            'concept' => $project->concept,
            'whyNow' => $project->why_now,
            'references' => $project->references_text,
            'castAndTalent' => $project->participants,
            'packaging' => $project->packaging,
            'internalNotes' => $project->notes,
            'people' => array_map(fn (ProjectPerson $p) => ['name' => $p->name, 'external' => $p->external], $this->people->of($project->id)),
            'checklist' => [
                'done' => count($done),
                'total' => 27,
                'doneItems' => array_map(fn (string $k) => $this->labels->checklistItem($k, $locale), $done),
                'pendingItems' => array_map(fn (string $k) => $this->labels->checklistItem($k, $locale), $pending),
            ],
            'links' => array_values(array_map(fn (ProjectLink $l) => ['label' => $l->label, 'url' => $l->url], ProjectLink::query()->where('project_id', $project->id)->orderBy('position')->get()->all())),
            'recentComments' => array_map(fn (ProjectComment $c) => [
                'author' => $c->author_id !== null ? ($authors[$c->author_id]->name ?? null) : $c->author_name,
                'date' => $c->created_at->toDateString(),
                'text' => $c->body,
            ], $comments),
        ];
        // An external's answer leaves the hidden fields out (walk F6): a null reads to the model as
        // "empty", and it would report a budget or notes that are only hidden. The HTTP API is unchanged.
        if (! $internal) {
            unset($fields['origin'], $fields['budget'], $fields['internalNotes'], $fields['recentComments']);
        }

        return ['project' => $fields];
    }
}
