<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use App\Domain\Slate\Exceptions\CodeNotRecognised;
use App\Domain\Slate\Exceptions\PartnerAlreadyOn;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectCompany;
use App\Domain\Slate\Services\PartnerAccess;
use App\Domain\Tenancy\Services\Companies;
use App\Domain\Tenancy\Services\PartnerCodes;
use App\Support\Api\RateLimited;
use App\Support\Tenancy\CurrentCompany;
use App\Support\Tenancy\PartnerGrant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Partnerships on a project (P2-02 half 2, D7, D8; tenancy.md S4 and X5d, X5e). The owner company's
 * owners and admins invite a company by its code, change the access, and remove it; the partner's
 * owners and admins accept, decline and leave (D7 amendment b; the policy decided who). Every change
 * is recorded in both companies' logs (the other one through `runAs`, setter S4, for the company of
 * the row just validated) and the other side's owners and admins are told (P17 = A).
 *
 * Codes (D7 amendment a, P7, P21 = A): an unknown code answers 422 code_not_recognised and creates
 * nothing; every attempt counts towards 10 an hour per owner company; a failed one is recorded in the
 * owner's log and logged, without the code.
 */
final class ManagePartnerships
{
    public const ATTEMPTS_PER_HOUR = 10;

    public function __construct(
        private readonly CurrentCompany $current,
        private readonly PartnerAccess $partners,
        private readonly PartnerCodes $codes,
        private readonly Companies $companies,
        private readonly Activity $activity,
        private readonly Notifications $notifications,
        private readonly UpdateProject $updateProject,
    ) {}

    /**
     * CH-009 F11e: with `$setCoproduction` (the form's box, ticked by default), a Proprietary project
     * becomes Co-production in the invite's own transaction, recorded as a project update; a project
     * already Co-production or Service is left as it is. Removing a partner never changes the type.
     */
    public function invite(Project $project, string $code, string $access, string $actorId, bool $setCoproduction = false): ProjectCompany
    {
        if ($project->trashed()) {
            throw new ProjectArchived;
        }
        $owner = $this->current->require();
        $key = 'partner-code:company:'.$owner;
        if (RateLimiter::tooManyAttempts($key, self::ATTEMPTS_PER_HOUR)) {
            throw new RateLimited(RateLimiter::availableIn($key));
        }
        RateLimiter::hit($key, 3600);

        $partner = $this->codes->companyFor($code);
        if ($partner === null || $partner === $owner) {
            DB::transaction(fn () => $this->activity->company(ActivityEvent::ProjectPartnerCodeFailed, $actorId, 'project', $project->id));
            Log::info('slate.partner.code_failed', ['company_id' => $owner, 'project_id' => $project->id, 'actor_id' => $actorId]);
            throw new CodeNotRecognised;
        }

        try {
            $row = DB::transaction(function () use ($project, $partner, $access, $actorId, $setCoproduction): ProjectCompany {
                $row = ProjectCompany::query()->create([
                    'project_id' => $project->id, 'partner_company_id' => $partner, 'access' => $access,
                    'status' => 'invited', 'invited_by' => $actorId,
                ]);
                $this->bothLogs(ActivityEvent::ProjectPartnerInvited, $actorId, $row, ['access' => $access]);
                if ($setCoproduction && $project->production_type === 'proprietary') {
                    ($this->updateProject)($project, ['production_type' => 'coproduction'], $actorId);
                }
                foreach ($this->companies->managerIdsOf($partner) as $userId) {
                    $this->notifications->notify(NotificationType::CoproductionInvited, $userId, $actorId, $row->company_id, ['project' => $row->project_id, 'company' => $partner]);
                }

                return $row;
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23505') {
                throw new PartnerAlreadyOn;
            }
            throw $e;
        }

        return $row;
    }

    public function changeAccess(Project $project, string $partnershipId, string $access, string $actorId): ProjectCompany
    {
        return DB::transaction(function () use ($project, $partnershipId, $access, $actorId): ProjectCompany {
            $row = $this->ownRow($project, $partnershipId, ['invited', 'active']);
            if ($row->access !== $access) {
                $from = $row->access;
                $row->forceFill(['access' => $access])->save();
                $this->activity->company(ActivityEvent::ProjectPartnerAccessChanged, $actorId, 'project', $project->id, ['partnership' => $row->id, 'from' => $from, 'to' => $access]);
            }

            return $row;
        });
    }

    /** Remove a partner, or withdraw an invitation (the owner's owners and admins). */
    public function remove(Project $project, string $partnershipId, string $actorId): ProjectCompany
    {
        return DB::transaction(function () use ($project, $partnershipId, $actorId): ProjectCompany {
            $row = $this->ownRow($project, $partnershipId, ['invited', 'active']);
            $wasActive = $row->status === 'active';
            $row->forceFill(['status' => 'removed', 'ended_by' => 'owner', 'ended_at' => now()])->save();
            $this->bothLogs(ActivityEvent::ProjectPartnerRemoved, $actorId, $row);
            if ($wasActive) {
                foreach ($this->companies->managerIdsOf($row->partner_company_id) as $userId) {
                    $this->notifications->notify(NotificationType::CoproductionRemoved, $userId, $actorId, $row->company_id, ['project' => $row->project_id, 'company' => $row->partner_company_id]);
                }
            }

            return $row;
        });
    }

    /** The partner's owners and admins accept a pending invitation (C5: not while the project is archived). */
    public function accept(string $invitationId, string $actorId): ProjectCompany
    {
        return $this->decide($invitationId, $actorId, true);
    }

    public function decline(string $invitationId, string $actorId): ProjectCompany
    {
        return $this->decide($invitationId, $actorId, false);
    }

    /** The partner's owners and admins end the partnership (C2: the row is locked first). */
    public function leave(PartnerGrant $grant, string $actorId): void
    {
        DB::transaction(function () use ($grant, $actorId): void {
            $row = $this->partners->lockPartnership($grant);
            if ($row === null || $row->status !== 'active') {
                throw new NotFoundHttpException;
            }
            $row->forceFill(['status' => 'removed', 'ended_by' => 'partner', 'ended_at' => now()])->save();
            $this->bothLogs(ActivityEvent::ProjectPartnerLeft, $actorId, $row);
            foreach ($this->companies->managerIdsOf($row->company_id) as $userId) {
                $this->notifications->notify(NotificationType::CoproductionLeft, $userId, $actorId, $row->partner_company_id, ['project' => $row->project_id, 'company' => $row->company_id]);
            }
        });
    }

    /**
     * C5, P20 = A: an archive or a restore of a shared project tells its active partners' owners and
     * admins. Called by ArchiveProject inside its transaction (the owner company is current).
     */
    public function projectArchivedOrRestored(Project $project, bool $archived, string $actorId): void
    {
        $partners = ProjectCompany::query()->where('project_id', $project->id)->where('status', 'active')->pluck('partner_company_id')->all();
        foreach ($partners as $partner) {
            if (! is_string($partner)) {
                continue;
            }
            foreach ($this->companies->managerIdsOf($partner) as $userId) {
                $this->notifications->notify($archived ? NotificationType::CoproductionArchived : NotificationType::CoproductionRestored, $userId, $actorId, $project->company_id, ['project' => $project->id, 'company' => $partner]);
            }
        }
    }

    private function decide(string $invitationId, string $actorId, bool $accept): ProjectCompany
    {
        return DB::transaction(function () use ($invitationId, $actorId, $accept): ProjectCompany {
            $row = $this->partners->pendingInvitation($invitationId);
            if ($row === null || $row->status !== 'invited') {
                throw new NotFoundHttpException;
            }
            if ($accept && $this->partners->projectArchived($row)) {
                throw new ProjectArchived;
            }
            $row->forceFill(['status' => $accept ? 'active' : 'declined', 'decided_by' => $actorId, 'decided_at' => now()])->save();
            $this->bothLogs($accept ? ActivityEvent::ProjectPartnerAccepted : ActivityEvent::ProjectPartnerDeclined, $actorId, $row);
            foreach ($this->companies->managerIdsOf($row->company_id) as $userId) {
                // P6 = A: a decline does not name the company that declined.
                $this->notifications->notify(
                    $accept ? NotificationType::CoproductionAccepted : NotificationType::CoproductionDeclined,
                    $userId, $accept ? $actorId : null, $accept ? $row->partner_company_id : $row->company_id, ['project' => $row->project_id, 'company' => $row->company_id],
                );
            }

            return $row;
        });
    }

    /**
     * A partnership of this owner company on this project, locked.
     *
     * @param  list<string>  $statuses
     */
    private function ownRow(Project $project, string $id, array $statuses): ProjectCompany
    {
        $row = preg_match('/^[0-9a-f-]{36}$/i', $id) === 1
            ? ProjectCompany::query()->where('project_id', $project->id)->whereKey($id)->lockForUpdate()->first()
            : null;
        if ($row === null || ! in_array($row->status, $statuses, true)) {
            throw new NotFoundHttpException;
        }

        return $row;
    }

    /**
     * The owner's log (subject: the project) and the partner's log (subject: the partnership), in
     * the same transaction; the other company through `runAs` (setter S4).
     *
     * @param  array<string, mixed>  $properties
     */
    private function bothLogs(ActivityEvent $event, string $actorId, ProjectCompany $row, array $properties = []): void
    {
        $properties = ['partnership' => $row->id] + $properties;
        $write = [
            $row->company_id => fn () => $this->activity->company($event, $actorId, 'project', $row->project_id, $properties),
            $row->partner_company_id => fn () => $this->activity->company($event, $actorId, 'partnership', $row->id, $properties),
        ];
        foreach ($write as $companyId => $record) {
            $companyId === $this->current->id() ? $record() : $this->current->runAs($companyId, $record);
        }
    }
}
