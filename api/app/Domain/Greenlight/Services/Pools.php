<?php

namespace App\Domain\Greenlight\Services;

use App\Domain\Greenlight\Models\CommitteeMember;
use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Greenlight\Models\GreenlightApprover;
use App\Domain\Tenancy\Services\Companies;

/**
 * Who votes at a stage (P3, I3): the stage's named approvers at Initial review and Gut-check, the
 * company's committee at Quadrant and Committee. A person counts only while they are an active owner,
 * admin or member of the company: someone who left, was disabled or became an external leaves every
 * pool at once, and their stored vote no longer counts.
 */
final class Pools
{
    public function __construct(private readonly Companies $companies) {}

    public static function isApproverStage(string $stage): bool
    {
        return in_array($stage, (array) config('prodmee.greenlight.approver_stages'), true);
    }

    public static function isVotingStage(string $stage): bool
    {
        return in_array($stage, [...(array) config('prodmee.greenlight.approver_stages'), ...(array) config('prodmee.greenlight.committee_stages')], true);
    }

    /**
     * The people who vote at this stage of this pipeline, in the order they were named or seated.
     *
     * @return list<string> user ids
     */
    public function of(Greenlight $greenlight, string $stage): array
    {
        return self::isApproverStage($stage) ? $this->approvers($greenlight, $stage) : $this->committee();
    }

    /** @return list<string> */
    public function approvers(Greenlight $greenlight, string $stage): array
    {
        /** @var list<string> $ids */
        $ids = GreenlightApprover::query()->where('greenlight_id', $greenlight->id)->where('stage', $stage)
            ->orderBy('created_at')->orderBy('id')->pluck('user_id')->all();

        return $this->active($ids);
    }

    /** @return list<string> */
    public function committee(): array
    {
        /** @var list<string> $ids */
        $ids = CommitteeMember::query()->orderBy('created_at')->orderBy('id')->pluck('user_id')->all();

        return $this->active($ids);
    }

    /**
     * The ids seated or named, whether or not they still count (to show a removed person's vote).
     *
     * @return list<string>
     */
    public function namedApprovers(Greenlight $greenlight, string $stage): array
    {
        /** @var list<string> $ids */
        $ids = GreenlightApprover::query()->where('greenlight_id', $greenlight->id)->where('stage', $stage)
            ->orderBy('created_at')->orderBy('id')->pluck('user_id')->all();

        return $ids;
    }

    /** Whether this person may sit on the committee or be named an approver: an active owner, admin or member. */
    public function eligible(string $userId): bool
    {
        return $this->active([$userId]) !== [];
    }

    /**
     * Of these people, those who still count (an active owner, admin or member).
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    public function counting(array $ids): array
    {
        return $this->active($ids);
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function active(array $ids): array
    {
        $roles = $this->companies->activeRoles($ids);

        return array_values(array_filter($ids, fn (string $id) => in_array($roles[$id] ?? null, ['owner', 'admin', 'member'], true)));
    }
}
