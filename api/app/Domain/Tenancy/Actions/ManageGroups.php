<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use App\Domain\Slate\Services\OnProject;
use App\Domain\Slate\Services\TaskAssignees;
use App\Domain\Tenancy\Models\Group;
use App\Domain\Tenancy\Models\GroupMember;
use App\Domain\Tenancy\Models\Membership;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Groups of a company's people (CH-008, G1, G2; owners and admins: the policy decided).
 *
 * - A name is unique per company among live groups, case-insensitive (the database's index).
 * - Only an active owner, admin or member of this company joins a group (G2); never an external,
 *   never another company's person (the database key to company_user refuses that too).
 * - Removing a group soft-deletes it (P1 = A): its people and its projects stay as rows and give
 *   nothing (C1); it is never listed again.
 * - A person who joins a group already on projects is told once, with the number of projects
 *   (P3 = A); leaving tells nobody.
 */
final class ManageGroups
{
    public const ROLES = ['owner', 'admin', 'member'];

    public function __construct(private readonly Activity $activity, private readonly Notifications $notifications, private readonly OnProject $onProject) {}

    public function create(string $name, string $actorId): Group
    {
        return $this->unique(fn (): Group => DB::transaction(function () use ($name, $actorId): Group {
            $group = Group::query()->create(['name' => $name, 'created_by' => $actorId]);
            $this->activity->company(ActivityEvent::GroupCreated, $actorId, 'group', $group->id);

            return $group;
        }));
    }

    public function rename(Group $group, string $name, string $actorId): Group
    {
        return $this->unique(fn (): Group => DB::transaction(function () use ($group, $name, $actorId): Group {
            $group->update(['name' => $name]);
            $this->activity->company(ActivityEvent::GroupRenamed, $actorId, 'group', $group->id);

            return $group;
        }));
    }

    public function remove(Group $group, string $actorId): void
    {
        DB::transaction(function () use ($group, $actorId): void {
            /** @var list<string> $people */
            $people = GroupMember::query()->where('group_id', $group->id)->pluck('user_id')->all();
            $group->delete();
            $this->activity->company(ActivityEvent::GroupRemoved, $actorId, 'group', $group->id);
            // CH-010 K2.
            app(TaskAssignees::class)->sweep($people);
        });
    }

    /** Put an active owner, admin or member of this company in the group (G2), by membership id. */
    public function addMember(Group $group, string $membershipId, string $actorId): void
    {
        $member = preg_match('/^[0-9a-f-]{36}$/i', $membershipId) === 1
            ? Membership::query()->whereKey($membershipId)->where('status', 'active')->first()
            : null;
        if ($member === null || ! in_array($member->role->value, self::ROLES, true)) {
            throw ValidationException::withMessages(['membershipId' => __('groups.validation.person_not_internal')]);
        }
        try {
            DB::transaction(function () use ($group, $member, $actorId): void {
                GroupMember::query()->create(['group_id' => $group->id, 'user_id' => $member->user_id, 'added_by' => $actorId]);
                $this->activity->company(ActivityEvent::GroupMemberAdded, $actorId, 'group', $group->id, ['person' => $member->user_id]);
                $projects = $this->onProject->projectCount($group->company_id, $group->id);
                if ($projects > 0) {
                    $this->notifications->notify(NotificationType::AddedToGroup, $member->user_id, $actorId, $group->company_id, ['group' => $group->id, 'projects' => $projects]);
                }
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23505') {
                throw ValidationException::withMessages(['membershipId' => __('groups.validation.already_in')]);
            }
            throw $e;
        }
    }

    public function removeMember(Group $group, string $userId, string $actorId): void
    {
        DB::transaction(function () use ($group, $userId, $actorId): void {
            $deleted = preg_match('/^[0-9a-f-]{36}$/i', $userId) === 1
                ? GroupMember::query()->where('group_id', $group->id)->where('user_id', $userId)->delete()
                : 0;
            if ($deleted === 0) {
                throw new NotFoundHttpException;
            }
            $this->activity->company(ActivityEvent::GroupMemberRemoved, $actorId, 'group', $group->id, ['person' => $userId]);
            // CH-010 K2.
            app(TaskAssignees::class)->sweep([$userId]);
        });
    }

    /**
     * A role change to external takes the person out of every group of the company (G2), in the
     * role change's own transaction (ChangeMemberRole). OnProject reads the role too (C2).
     */
    public static function leaveAllGroups(Membership $member): void
    {
        GroupMember::query()->where('company_id', $member->company_id)->where('user_id', $member->user_id)->delete();
    }

    /**
     * @template T
     *
     * @param  callable(): T  $write
     * @return T
     */
    private function unique(callable $write): mixed
    {
        try {
            return $write();
        } catch (QueryException $e) {
            if ($e->getCode() === '23505') {
                throw ValidationException::withMessages(['name' => __('groups.validation.name_taken')]);
            }
            throw $e;
        }
    }
}
