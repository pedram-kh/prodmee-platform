<?php

namespace App\Domain\Greenlight\Services;

use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use App\Domain\Slate\Services\GreenlightProjects;
use App\Domain\Tenancy\Services\Companies;
use App\Support\Tenancy\CurrentCompany;

/**
 * Who hears about a pipeline (P3-plan.md "Notification types"). Notifications are written after the
 * action commits and never to the person who acted (Notifications). Only active owners, admins and
 * members of the company are told: an external on the project never hears about its greenlight.
 */
final class Recipients
{
    public function __construct(
        private readonly Notifications $notifications,
        private readonly Pools $pools,
        private readonly GreenlightProjects $projects,
        private readonly Companies $companies,
        private readonly CurrentCompany $current,
    ) {}

    /** A stage opened for voting: its pool. */
    public function voteNeeded(Greenlight $greenlight, string $stage, ?string $actorId): void
    {
        foreach ($this->pools->of($greenlight, $stage) as $id) {
            $this->notifications->notify(NotificationType::GreenlightVoteNeeded, $id, $actorId, $this->current->require(), ['project' => $greenlight->project_id, 'stage' => $stage]);
        }
    }

    /** Greenlit, or not approved at a stage: the project's people, its approvers, the committee, its manager and starter. */
    public function decided(Greenlight $greenlight, string $stage, string $outcome, ?string $actorId): void
    {
        $ids = [
            ...$this->projectPeople($greenlight),
            ...$this->pools->approvers($greenlight, 'initial'),
            ...$this->pools->approvers($greenlight, 'gutcheck'),
            ...$this->pools->committee(),
        ];
        foreach ($this->internal($ids) as $id) {
            $this->notifications->notify(NotificationType::GreenlightDecided, $id, $actorId, $this->current->require(), ['project' => $greenlight->project_id, 'stage' => $stage, 'outcome' => $outcome]);
        }
    }

    /** Needs development: the project's people, its manager and starter. */
    public function needsDevelopment(Greenlight $greenlight, string $actorId): void
    {
        foreach ($this->internal($this->projectPeople($greenlight)) as $id) {
            $this->notifications->notify(NotificationType::GreenlightNeedsDevelopment, $id, $actorId, $this->current->require(), ['project' => $greenlight->project_id]);
        }
    }

    public function approverNamed(Greenlight $greenlight, string $stage, string $userId, string $actorId): void
    {
        $this->notifications->notify(NotificationType::GreenlightApproverNamed, $userId, $actorId, $this->current->require(), ['project' => $greenlight->project_id, 'stage' => $stage]);
    }

    /** @return list<string> */
    private function projectPeople(Greenlight $greenlight): array
    {
        return array_values(array_filter([...$this->projects->peopleIds($greenlight->project_id), $greenlight->manager_id, $greenlight->created_by], 'is_string'));
    }

    /**
     * Each active owner, admin or member once, in order.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function internal(array $ids): array
    {
        $ids = array_values(array_unique($ids));
        $roles = $this->companies->activeRoles($ids);

        return array_values(array_filter($ids, fn (string $id) => in_array($roles[$id] ?? null, ['owner', 'admin', 'member'], true)));
    }
}
