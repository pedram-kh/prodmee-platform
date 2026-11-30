<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolRisk;
use App\Domain\Slate\Models\CompanyProjectFormat;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\PartnerAccess;
use App\Domain\Slate\Services\ProjectAccess;
use App\Domain\Slate\Services\ProjectQuery;
use App\Domain\Slate\Services\SlateLabels;
use App\Domain\Slate\Services\SlateLists;
use App\Domain\Tenancy\Services\Companies;
use Illuminate\Support\Facades\Gate;

/**
 * Find projects of the current company (P2-01, D8): the list route's own query, so the same
 * visibility rule (P2-02: the projects the person is on; owners and admins all; no budget for an
 * external, D5: the key is left out, walk F6). Read only. Stages, formats and genres
 * come back as labels in the person's language; a company's own format or genre as typed (C7).
 * A format is matched exactly (code, label or a company format's name), never fuzzily.
 */
final class SearchProjects implements Tool
{
    public function __construct(
        private readonly ProjectQuery $projects,
        private readonly SlateLists $lists,
        private readonly SlateLabels $labels,
        private readonly Accounts $accounts,
        private readonly ProjectAccess $access,
        private readonly PartnerAccess $partners,
        private readonly Companies $companies,
    ) {}

    public function name(): string
    {
        return 'search_projects';
    }

    public function description(): string
    {
        return 'Find projects on the current company\'s slate. Optionally filter by words in the title, logline or tagline (query), '
            .'by stage code (idea, development, packaging, financing, preproduction, production, postproduction, delivered), '
            .'by format (a name such as "Series" or "Film", or one of the company\'s own formats), by production type (proprietary, coproduction, service), or list archived projects instead. '
            .'Returns id, title, stage, format, genre, logline, production type and budget (both left out for an external collaborator) and checklist progress, newest moves first. Paged: pass nextCursor for more. '
            .'Use get_project with an id for everything about one project.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'properties' => [
            'query' => ['type' => 'string', 'maxLength' => 120, 'description' => 'Words in the title, logline or tagline'],
            'stage' => ['type' => 'string', 'enum' => $this->lists->stages()],
            'format' => ['type' => 'string', 'maxLength' => 60, 'description' => 'A format name or code'],
            'archived' => ['type' => 'boolean', 'description' => 'true to list archived projects only'],
            'productionType' => ['type' => 'string', 'enum' => Project::PRODUCTION_TYPES],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 25],
            'cursor' => ['type' => 'string', 'maxLength' => 500],
        ]];
    }

    public function rules(): array
    {
        return [
            'query' => ['sometimes', 'nullable', 'string', 'max:120'],
            'stage' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', $this->lists->stages())],
            'format' => ['sometimes', 'nullable', 'string', 'max:60'],
            'archived' => ['sometimes', 'boolean'],
            'productionType' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', Project::PRODUCTION_TYPES)],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:25'],
            'cursor' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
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

    /** P2-06 (DC-2): nothing beyond allowed() and run()'s own checks for this tool. */
    public function authorize(array $arguments, ToolContext $context): ?string
    {
        return null;
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        return [];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $locale = $this->accounts->findById($context->userId)->locale ?? 'en';
        $format = null;
        if (is_string($arguments['format'] ?? null) && trim($arguments['format']) !== '') {
            $format = $this->format(trim($arguments['format']));
            if ($format === null) {
                return ['projects' => [], 'nextCursor' => null, 'note' => 'No format with that name.'];
            }
        }
        $page = $this->projects->page([
            'q' => is_string($arguments['query'] ?? null) ? $arguments['query'] : null,
            'stage' => is_string($arguments['stage'] ?? null) ? $arguments['stage'] : null,
            'format' => $format,
            'archived' => ($arguments['archived'] ?? false) === true ? 'only' : null,
            'prodType' => is_string($arguments['productionType'] ?? null) ? $arguments['productionType'] : null,
        ], '-stageChangedAt', is_string($arguments['cursor'] ?? null) ? $arguments['cursor'] : null, is_int($arguments['limit'] ?? null) ? $arguments['limit'] : 10);

        // P2-02 half 2 (D16): shared projects carry their grant; a partner sees their budget (D11).
        $items = array_values($page->items());
        $this->partners->attach($items);
        $owners = $this->companies->names(array_values(array_unique(array_map(fn (Project $p) => $p->company_id, array_filter($items, fn (Project $p) => $p->partnerGrant !== null)))));
        $rows = [];
        foreach ($items as $project) {
            $done = $project->getAttribute('checklist_done');
            $rows[] = [
                'id' => $project->id,
                'title' => $project->title,
                'stage' => $this->labels->stage($project->stage, $locale),
                'format' => $this->labels->format($project, $locale),
                'genre' => $this->labels->genre($project, $locale),
                'logline' => $project->logline,
                'productionType' => $this->labels->productionType($project->production_type, $locale),
                'budget' => $this->labels->budget($project->budget_tier),
                'checklist' => (is_numeric($done) ? (int) $done : 0).'/27',
                'archived' => $project->trashed(),
            ];
            // An external's rows leave the budget out (walk F6), rather than a null that reads as "none".
            if (! ProjectAccess::seesBudget($this->access->audience($project))) {
                unset($rows[array_key_last($rows)]['budget']);
            }
            if (! ProjectAccess::seesProductionType($this->access->audience($project))) {
                unset($rows[array_key_last($rows)]['productionType']);
            }
            if ($project->partnerGrant !== null) {
                $rows[array_key_last($rows)]['sharedBy'] = $owners[$project->company_id] ?? null;
            }
        }

        return ['projects' => $rows, 'nextCursor' => $page->nextCursor()?->encode()];
    }

    /** A built-in format by code or label (EN or ES), or a company format by name; exact, any case. */
    private function format(string $given): ?string
    {
        $lower = mb_strtolower($given);
        foreach ($this->lists->formats() as $code) {
            if ($lower === $code || $lower === mb_strtolower($this->lists->label('format', $code, 'en')) || $lower === mb_strtolower($this->lists->label('format', $code, 'es'))) {
                return $code;
            }
        }
        $option = CompanyProjectFormat::query()->whereRaw('lower(name) = ?', [$lower])->value('id');

        return is_string($option) ? $option : null;
    }
}
