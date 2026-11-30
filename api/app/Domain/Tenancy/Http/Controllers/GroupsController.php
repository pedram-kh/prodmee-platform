<?php

namespace App\Domain\Tenancy\Http\Controllers;

use App\Domain\Tenancy\Actions\ManageGroups;
use App\Domain\Tenancy\Http\Requests\AddGroupMemberRequest;
use App\Domain\Tenancy\Http\Requests\GroupRequest;
use App\Domain\Tenancy\Http\Resources\GroupResource;
use App\Domain\Tenancy\Models\Group;
use App\Domain\Tenancy\Services\Groups;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The company's groups (CH-008). G1: owners and admins create, rename and remove groups and put
 * people in them; P5 = A: a member reads only the groups they are in; an external, nothing (403).
 * Every write answers the list as the person sees it.
 */
final class GroupsController
{
    public function __construct(private readonly Groups $groups, private readonly ManageGroups $manage, private readonly CurrentCompany $current) {}

    /** The live groups, A–Z, with their people (owners and admins: all; a member: their own). */
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Group::class);

        return $this->list();
    }

    /** Create a group (owners and admins). */
    public function store(GroupRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('manage', Group::class);
        $this->manage->create(trim($request->string('name')->toString()), self::actorId($request));

        return $this->list();
    }

    /** Rename a group (owners and admins). */
    public function update(GroupRequest $request, string $group): AnonymousResourceCollection
    {
        Gate::authorize('manage', Group::class);
        $this->manage->rename($this->find($group), trim($request->string('name')->toString()), self::actorId($request));

        return $this->list();
    }

    /** Remove a group (owners and admins): its people lose what it gave them, unless they have it otherwise (P1 = A). */
    public function destroy(Request $request, string $group): AnonymousResourceCollection
    {
        Gate::authorize('manage', Group::class);
        $this->manage->remove($this->find($group), self::actorId($request));

        return $this->list();
    }

    /** Put an owner, admin or member of this company in the group (G2). */
    public function addMember(AddGroupMemberRequest $request, string $group): AnonymousResourceCollection
    {
        Gate::authorize('manage', Group::class);
        $this->manage->addMember($this->find($group), $request->string('membershipId')->toString(), self::actorId($request));

        return $this->list();
    }

    /** Take a person out of the group. */
    public function removeMember(Request $request, string $group, string $user): AnonymousResourceCollection
    {
        Gate::authorize('manage', Group::class);
        $this->manage->removeMember($this->find($group), $user, self::actorId($request));

        return $this->list();
    }

    private function list(): AnonymousResourceCollection
    {
        $userId = $this->current->userId();
        $managers = Gate::allows('manage', Group::class);

        return GroupResource::collection($this->groups->list($managers || $userId === null ? null : $userId));
    }

    private function find(string $id): Group
    {
        $group = preg_match('/^[0-9a-f-]{36}$/i', $id) === 1 ? Group::query()->whereKey($id)->first() : null;

        return $group ?? throw new NotFoundHttpException;
    }

    private static function actorId(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();
        assert(is_string($id));

        return $id;
    }
}
