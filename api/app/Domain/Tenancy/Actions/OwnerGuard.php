<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Exceptions\LastOwner;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Membership;
use App\Support\Tenancy\CurrentCompany;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * A company always keeps at least one active owner (D4), enforced in the database transaction
 * (inventory P-10, P8 = A). Every change to a membership's role or status goes through here:
 *  1. lock the company row FOR UPDATE, so owner-affecting changes in one company run one at a time;
 *  2. re-read the target membership under that lock;
 *  3. apply the change, then count the active owners from the database;
 *  4. refuse with 409 last_owner if none would remain; otherwise save.
 * A value read before the lock is never trusted (the P1-01 F1 lesson).
 */
final class OwnerGuard
{
    public function __construct(private readonly CurrentCompany $current) {}

    /**
     * @param  Closure(Membership): void  $change  sets attributes; does not save
     */
    public function change(string $membershipId, Closure $change): Membership
    {
        return DB::transaction(function () use ($membershipId, $change): Membership {
            Company::query()->whereKey($this->current->require())->lockForUpdate()->firstOrFail();

            $membership = Membership::query()->whereKey($membershipId)->lockForUpdate()->firstOrFail();
            $change($membership);

            $otherActiveOwners = Membership::query()
                ->whereKeyNot($membership->id)
                ->where('role', CompanyRole::Owner)
                ->where('status', MembershipStatus::Active)
                ->count();
            $thisOneIsActiveOwner = $membership->role === CompanyRole::Owner && $membership->status === MembershipStatus::Active;

            if ($otherActiveOwners === 0 && ! $thisOneIsActiveOwner) {
                throw new LastOwner;
            }

            $membership->save();

            return $membership;
        });
    }
}
