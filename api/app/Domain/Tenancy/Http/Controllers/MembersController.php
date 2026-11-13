<?php

namespace App\Domain\Tenancy\Http\Controllers;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Identity\Services\Http\ProfileResource;
use App\Domain\Identity\Services\Profiles;
use App\Domain\Tenancy\Actions\OwnerGuard;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Exceptions\LastOwner;
use App\Domain\Tenancy\Http\Requests\ListRequest;
use App\Domain\Tenancy\Http\Requests\UpdateMemberRequest;
use App\Domain\Tenancy\Http\Resources\MemberResource;
use App\Domain\Tenancy\Http\Resources\MemberView;
use App\Domain\Tenancy\Models\Membership;
use App\Http\Controllers\Controller;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Members of the company named in X-Company. A member of another company answers 404.
 */
final class MembersController extends Controller
{
    public function __construct(private readonly Accounts $accounts, private readonly OwnerGuard $guard, private readonly Profiles $profiles) {}

    /**
     * List the members, oldest first (owners, admins and members; not externals).
     */
    public function index(ListRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Membership::class);

        $page = Membership::query()->orderBy('created_at')->orderBy('id')->cursorPaginate($request->limit());
        $memberships = array_values($page->items());
        $userIds = array_map(fn (Membership $m) => $m->user_id, $memberships);
        $accounts = $this->accounts->summaries($userIds);
        $cards = $this->profiles->cards($userIds);
        $views = array_map(fn (Membership $m) => new MemberView($m, $accounts[$m->user_id] ?? null, $cards[$m->user_id] ?? null), $memberships);

        return MemberResource::collection($views)->additional(['meta' => ['nextCursor' => $page->nextCursor()?->encode()]]);
    }

    /**
     * A member's whole profile, whatever its visibility: colleagues see each other inside the
     * company (P1-04 P7 = A). Same rule as the member list, so externals are refused (C1). A member
     * who is disabled, or of another company, answers 404.
     */
    public function profile(Membership $member): ProfileResource
    {
        Gate::authorize('viewAny', Membership::class);
        if ($member->status !== MembershipStatus::Active) {
            throw new NotFoundHttpException;
        }
        $document = $this->profiles->document($member->user_id);
        if ($document === null) {
            throw new NotFoundHttpException;
        }

        return new ProfileResource($document);
    }

    /**
     * Change a member's role. Only owners grant or change the owner role.
     */
    #[ApiErrors(LastOwner::class)]
    public function update(UpdateMemberRequest $request, Membership $member): MemberResource
    {
        $to = $request->role();
        Gate::authorize('changeRole', [$member, $to]);

        $from = $member->role;
        $updated = $this->guard->change($member->id, function (Membership $m) use ($to): void {
            $m->role = $to;
        });
        Log::info('company.member.role_changed', $this->logContext($request, $updated) + ['from' => $from->value, 'to' => $to->value]);

        return $this->resource($updated);
    }

    /**
     * Disable a member: they lose access to this company at once. Their account is unchanged.
     */
    #[ApiErrors(LastOwner::class)]
    public function disable(Request $request, Membership $member): MemberResource
    {
        Gate::authorize('disable', $member);

        $updated = $this->guard->change($member->id, function (Membership $m): void {
            $m->status = MembershipStatus::Disabled;
        });
        Log::info('company.member.disabled', $this->logContext($request, $updated));

        return $this->resource($updated);
    }

    /**
     * Enable a disabled member again.
     */
    public function enable(Request $request, Membership $member): MemberResource
    {
        Gate::authorize('enable', $member);

        $updated = $this->guard->change($member->id, function (Membership $m): void {
            $m->status = MembershipStatus::Active;
        });
        Log::info('company.member.enabled', $this->logContext($request, $updated));

        return $this->resource($updated);
    }

    private function resource(Membership $membership): MemberResource
    {
        $card = $this->profiles->cards([$membership->user_id])[$membership->user_id] ?? null;

        return new MemberResource(new MemberView($membership, $this->accounts->findById($membership->user_id), $card));
    }

    /** @return array<string, mixed> */
    private function logContext(Request $request, Membership $membership): array
    {
        return [
            'company_id' => $membership->company_id,
            'membership_id' => $membership->id,
            'actor_id' => $request->user()?->getAuthIdentifier(),
        ];
    }
}
