<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Sicala\Services\OpensPage;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Sicala\Services\ToolRisk;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\ProjectAccess;
use App\Domain\Slate\Sicala\SlateTools;
use Illuminate\Support\Facades\Gate;

/**
 * A button to open a page of the app (P2-06 C-S7, DC-9 = A, QC12 = A; TD-047 closes): one page of a
 * fixed list (the board, the projects list, Sales, the team, the company's settings or activity, or a
 * project, optionally at one of its sections), and only a project the person sees, a section their
 * audience sees. Never a URL: the stream carries the route and its parameters, the panel shows the
 * button, and nothing opens until the person presses it. Read only.
 */
final class OpenPageTool implements OpensPage, Tool
{
    /** The pages Sícala may offer, by the web's route names. */
    public const PAGES = ['project', 'slate-board', 'projects', 'sales', 'members', 'company-settings', 'company-activity', 'greenlight', 'greenlight-pipeline'];

    /** CH-007 F6: Greenlight is no longer a project section; its pipeline is the page `greenlight-pipeline`. */
    public const SECTIONS = ['budget', 'shortlist', 'prepro', 'production', 'post', 'delivery', 'distribution', 'documents'];

    public function __construct(private readonly SlateTools $slate, private readonly ProjectAccess $access) {}

    public function name(): string
    {
        return 'open_page';
    }

    public function description(): string
    {
        return 'Offer the person a button that opens a page of Prodmee: page is one of '.implode(', ', self::PAGES).'. For page "project" give projectId and optionally a section ('
            .implode(', ', self::SECTIONS).'); for page "greenlight-pipeline" (a project\'s greenlight pipeline) give projectId. The button opens nothing until the person presses it.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['page'], 'properties' => [
            'page' => ['type' => 'string', 'enum' => self::PAGES],
            'projectId' => ['type' => 'string', 'description' => 'For a project page'],
            'section' => ['type' => 'string', 'enum' => self::SECTIONS],
        ]];
    }

    public function rules(): array
    {
        return [
            'page' => ['required', 'string', 'in:'.implode(',', self::PAGES)],
            'projectId' => ['required_if:page,project,greenlight-pipeline', 'nullable', 'string', 'max:36'],
            'section' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', self::SECTIONS)],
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
        $page = is_string($arguments['page'] ?? null) ? $arguments['page'] : '';
        $locale = $this->slate->locale($context);
        if ($page === 'greenlight-pipeline') {
            // CH-007 F6: a project's pipeline page, offered to its own company's people (P4 = A).
            $project = $this->slate->project($arguments['projectId'] ?? null, $context) ?? throw new ToolFailed('not_found');
            if ($this->access->audience($project) !== ProjectAccess::INTERNAL) {
                throw new ToolFailed('forbidden');
            }

            return ['route' => 'greenlight-pipeline', 'params' => ['projectId' => $project->id], 'label' => $project->title.' · '.__('slate.sections.greenlight', [], $locale)];
        }
        if ($page !== 'project') {
            // An external has no board, Sales or team: their own pages refuse them; they are not offered.
            if ($context->role === 'external' && $page !== 'projects') {
                throw new ToolFailed('forbidden');
            }

            return ['route' => $page, 'params' => [], 'label' => (string) __('slate.pages.'.$page, [], $locale)];
        }
        $project = $this->slate->project($arguments['projectId'] ?? null, $context) ?? throw new ToolFailed('not_found');
        $section = is_string($arguments['section'] ?? null) ? $arguments['section'] : null;
        if ($section !== null && ! $this->sees($project, $section)) {
            throw new ToolFailed('forbidden');
        }
        $label = $project->title.($section === null ? '' : ' · '.__('slate.sections.'.$section, [], $locale));

        return ['route' => 'project', 'params' => ['projectId' => $project->id] + ($section === null ? [] : ['section' => $section]), 'label' => $label];
    }

    public function link(array $result): ?array
    {
        $route = $result['route'] ?? null;
        $params = $result['params'] ?? null;
        $label = $result['label'] ?? null;
        if (! is_string($route) || ! in_array($route, self::PAGES, true) || ! is_array($params) || ! is_string($label)) {
            return null;
        }

        return ['route' => $route, 'params' => array_filter($params, fn ($v, $k) => is_string($k) && is_string($v), ARRAY_FILTER_USE_BOTH), 'label' => $label];
    }

    private function sees(Project $project, string $section): bool
    {
        $audience = $this->access->audience($project);

        return match ($section) {
            'budget' => ProjectAccess::seesMoney($audience),
            'shortlist' => ProjectAccess::seesShortlist($audience),
            'distribution' => ProjectAccess::seesDistribution($audience),
            'post', 'delivery' => ProjectAccess::seesVideo($audience),
            default => true,
        };
    }
}
