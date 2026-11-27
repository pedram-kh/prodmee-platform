<?php

namespace App\Domain\Greenlight\Http\Controllers;

use App\Domain\Greenlight\Http\Requests\GreenlightListRequest;
use App\Domain\Greenlight\Http\Resources\GreenlightRowResource;
use App\Domain\Greenlight\Http\Resources\GreenlightRowView;
use App\Domain\Greenlight\Models\CommitteeMember;
use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Greenlight\Models\GreenlightApprover;
use App\Domain\Greenlight\Models\GreenlightVote;
use App\Domain\Greenlight\Services\Pools;
use App\Domain\Slate\Services\GreenlightProjects;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The Greenlight page (P9 = A): the company's pipelines the person may view (GreenlightAccess's rule,
 * for many at once): owners and admins all; a member those of projects they are on, those they are an
 * approver of, and all of them while on the committee. "Waiting for your vote" first, then the most
 * recently changed. Each row shows only the project's title, format and genre (C1).
 */
final class GreenlightListController extends GreenlightController
{
    public function __construct(
        private readonly GreenlightProjects $projects,
        private readonly Pools $pools,
        private readonly CurrentCompany $current,
    ) {}

    public function __invoke(GreenlightListRequest $request): AnonymousResourceCollection
    {
        $userId = $this->current->userId();
        $role = $this->current->role();
        if ($userId === null || ! in_array($role, ['owner', 'admin', 'member'], true) || $this->current->partnerGrant() !== null) {
            throw new AuthorizationException;
        }
        $query = Greenlight::query();
        if ($request->filled('stage')) {
            $query->where('stage', $request->string('stage')->toString());
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }
        $all = $query->get();
        $manager = in_array($role, ['owner', 'admin'], true);
        $committee = CommitteeMember::query()->where('user_id', $userId)->exists();
        $insider = array_flip($this->projects->insiderIds(array_values(array_map(fn (Greenlight $g) => $g->project_id, $all->all()))));
        /** @var list<string> $approverOf */
        $approverOf = GreenlightApprover::query()->where('user_id', $userId)->pluck('greenlight_id')->all();
        $visible = $all->filter(fn (Greenlight $g) => $manager || $committee || isset($insider[$g->project_id]) || in_array($g->id, $approverOf, true))->values();

        $facts = $this->projects->factsMany(array_values(array_map(fn (Greenlight $g) => $g->project_id, $visible->all())));
        $rows = [];
        foreach ($visible as $g) {
            $project = $facts[$g->project_id] ?? null;
            if ($project === null) {
                continue;
            }
            $rows[] = new GreenlightRowView($g, $project, isset($insider[$g->project_id]) || $manager, $this->waiting($g, $userId));
        }
        usort($rows, fn (GreenlightRowView $a, GreenlightRowView $b) => [$b->waiting, $b->greenlight->updated_at->getTimestamp(), $b->greenlight->id] <=> [$a->waiting, $a->greenlight->updated_at->getTimestamp(), $a->greenlight->id]);

        return GreenlightRowResource::collection($rows);
    }

    private function waiting(Greenlight $g, string $userId): bool
    {
        if ($g->status !== 'open' || ! Pools::isVotingStage($g->stage) || ! in_array($userId, $this->pools->of($g, $g->stage), true)) {
            return false;
        }

        return ! GreenlightVote::query()->where('greenlight_id', $g->id)->where('stage', $g->stage)->where('round', $g->round)->where('user_id', $userId)->exists();
    }
}
