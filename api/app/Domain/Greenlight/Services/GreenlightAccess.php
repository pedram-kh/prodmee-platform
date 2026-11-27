<?php

namespace App\Domain\Greenlight\Services;

use App\Domain\Greenlight\Models\CommitteeMember;
use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Greenlight\Models\GreenlightApprover;
use App\Domain\Slate\Services\GreenlightProjects;
use App\Support\Tenancy\CurrentCompany;

/**
 * Who sees and does what in a pipeline (P3-plan.md "Who may do what", P4 = A, A, A; C1). The one rule
 * for every route and every Sícala tool.
 *
 * - **view**: insiders (owners, admins, members on the project) and participants (this pipeline's
 *   approvers, the company's committee).
 * - **run** (start, intake, manager, approvers, quadrants, check-list, submit, send, needs
 *   development, notes): insiders, on a live project.
 * - **vote**: a member of the stage's pool (Pools), on a live project.
 * - **decide** (close early, reopen, reconsider) and **the committee**: managers (owners, admins).
 * - Partners, externals and clients: nothing (404). A partner's requests run in its own company, so the
 *   owner's project is never found; an external is neither an insider nor a participant (participants
 *   must be active owners, admins or members).
 */
final class GreenlightAccess
{
    public function __construct(
        private readonly GreenlightProjects $projects,
        private readonly CurrentCompany $current,
    ) {}

    /** The pipeline of a project the person may view (or start), or null: the route answers 404. */
    public function find(string $projectId): ?Pipeline
    {
        $userId = $this->current->userId();
        $role = $this->current->role();
        if ($userId === null || ! in_array($role, ['owner', 'admin', 'member'], true) || $this->current->partnerGrant() !== null) {
            return null;
        }
        $facts = $this->projects->facts($projectId);
        if ($facts === null) {
            return null;
        }
        $greenlight = Greenlight::query()->where('project_id', $facts->id)->first();
        $insider = $this->projects->insider($facts->id);
        $participant = $greenlight !== null && $this->participates($greenlight, $userId);
        if (! $insider && ! $participant) {
            return null;
        }
        $committee = CommitteeMember::query()->where('user_id', $userId)->exists();

        return new Pipeline($facts, $greenlight, $userId, $insider, $participant, in_array($role, ['owner', 'admin'], true), $committee);
    }

    /** Whether the person is on the company's committee or named an approver of this pipeline. */
    public function participates(Greenlight $greenlight, string $userId): bool
    {
        return CommitteeMember::query()->where('user_id', $userId)->exists()
            || GreenlightApprover::query()->where('greenlight_id', $greenlight->id)->where('user_id', $userId)->exists();
    }

    public static function canStart(Pipeline $p): bool
    {
        return $p->insider && $p->greenlight === null && ! $p->project->archived;
    }

    public static function canRun(Pipeline $p): bool
    {
        return $p->insider && $p->greenlight !== null && ! $p->project->archived;
    }

    /** P3 walk D2: a quadrant score: insiders and the company's committee members, on a live project. */
    public static function canScore(Pipeline $p): bool
    {
        return ($p->insider || $p->committee) && $p->greenlight !== null && ! $p->project->archived;
    }

    public static function canDecide(Pipeline $p): bool
    {
        return $p->manager && $p->insider && $p->greenlight !== null && ! $p->project->archived;
    }

    /** The current person's role allows managing the committee (owners and admins). */
    public function managesCommittee(): bool
    {
        return in_array($this->current->role(), ['owner', 'admin'], true) && $this->current->partnerGrant() === null;
    }

    /** Owners, admins and members read the committee list. */
    public function readsCommittee(): bool
    {
        return in_array($this->current->role(), ['owner', 'admin', 'member'], true) && $this->current->partnerGrant() === null;
    }
}
