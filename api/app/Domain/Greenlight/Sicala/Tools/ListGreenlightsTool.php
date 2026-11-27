<?php

namespace App\Domain\Greenlight\Sicala\Tools;

use App\Domain\Greenlight\Models\CommitteeMember;
use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Greenlight\Models\GreenlightApprover;
use App\Domain\Greenlight\Models\GreenlightVote;
use App\Domain\Greenlight\Services\Pools;
use App\Domain\Greenlight\Sicala\GreenlightTools;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolRisk;
use App\Domain\Slate\Services\GreenlightProjects;

/**
 * The Greenlight page's list for Sícala (P3 Part B, read): the pipelines the person may view (the
 * page's rule), waiting for their vote first, with the project's title only (C1). Read only.
 */
final class ListGreenlightsTool implements Tool
{
    public function __construct(
        private readonly GreenlightTools $gl,
        private readonly GreenlightProjects $projects,
        private readonly Pools $pools,
    ) {}

    public function name(): string
    {
        return 'list_greenlights';
    }

    public function description(): string
    {
        return 'List the company\'s projects in the greenlight process that the person may see: project id and title, stage, status (open, greenlit, passed = not approved), round, and whether one waits for the person\'s vote. Use get_greenlight for one in full.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'properties' => (object) []];
    }

    public function rules(): array
    {
        return [];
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
        return GreenlightTools::offered($context);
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
        $locale = $this->gl->locale($context);
        $all = Greenlight::query()->orderByDesc('updated_at')->get();
        $manager = in_array($context->role, ['owner', 'admin'], true);
        $committee = CommitteeMember::query()->where('user_id', $context->userId)->exists();
        $insider = array_flip($this->projects->insiderIds(array_values(array_map(fn (Greenlight $g) => $g->project_id, $all->all()))));
        /** @var list<string> $approverOf */
        $approverOf = GreenlightApprover::query()->where('user_id', $context->userId)->pluck('greenlight_id')->all();
        $visible = array_values(array_filter($all->all(), fn (Greenlight $g) => $manager || $committee || isset($insider[$g->project_id]) || in_array($g->id, $approverOf, true)));
        $facts = $this->projects->factsMany(array_map(fn (Greenlight $g) => $g->project_id, $visible));
        $rows = [];
        foreach ($visible as $g) {
            if (! isset($facts[$g->project_id])) {
                continue;
            }
            $waiting = $g->status === 'open' && Pools::isVotingStage($g->stage) && in_array($context->userId, $this->pools->of($g, $g->stage), true)
                && ! GreenlightVote::query()->where('greenlight_id', $g->id)->where('stage', $g->stage)->where('round', $g->round)->where('user_id', $context->userId)->exists();
            $rows[] = [
                'projectId' => $g->project_id,
                'title' => $facts[$g->project_id]->title,
                'stage' => $this->gl->label('stages', $g->stage, $locale),
                'status' => $this->gl->label('statuses', $g->status, $locale),
                'round' => $g->round,
                'waitingForYourVote' => $waiting,
            ];
        }
        usort($rows, fn (array $a, array $b) => $b['waitingForYourVote'] <=> $a['waitingForYourVote']);

        return ['greenlights' => $rows];
    }
}
