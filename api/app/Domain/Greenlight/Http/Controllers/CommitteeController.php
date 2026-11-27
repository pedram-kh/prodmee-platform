<?php

namespace App\Domain\Greenlight\Http\Controllers;

use App\Domain\Greenlight\Actions\ManageCommittee;
use App\Domain\Greenlight\Exceptions\PoolEmpty;
use App\Domain\Greenlight\Http\Requests\CommitteeMemberRequest;
use App\Domain\Greenlight\Http\Resources\CommitteeResource;
use App\Domain\Greenlight\Http\Resources\CommitteeView;
use App\Domain\Greenlight\Models\CommitteeMember;
use App\Domain\Greenlight\Services\GreenlightAccess;
use App\Domain\Greenlight\Services\People;
use App\Domain\Greenlight\Services\Pools;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The company's greenlight committee (P3): owners, admins and members read it; owners and admins seat
 * and remove people (an external or a partner: 403).
 */
final class CommitteeController extends GreenlightController
{
    public function __construct(
        private readonly ManageCommittee $manage,
        private readonly GreenlightAccess $access,
        private readonly People $people,
        private readonly Pools $pools,
    ) {}

    /** The committee, in the order seated; and the people who may be seated (owners and admins only). */
    public function index(): CommitteeResource
    {
        if (! $this->access->readsCommittee()) {
            throw new AuthorizationException;
        }
        /** @var list<string> $seated */
        $seated = CommitteeMember::query()->orderBy('created_at')->orderBy('id')->pluck('user_id')->all();
        $manages = $this->access->managesCommittee();

        return new CommitteeResource(new CommitteeView(
            $this->people->of($seated, $this->pools->committee()),
            $manages ? $this->people->candidates($seated) : [],
            $manages,
        ));
    }

    public function store(CommitteeMemberRequest $request): Response
    {
        $this->manageable();
        $this->manage->add($request->string('userId')->toString(), self::actorId($request));

        return response()->noContent();
    }

    #[ApiErrors(PoolEmpty::class)]
    public function destroy(Request $request, string $user): Response
    {
        $this->manageable();
        $this->manage->remove($user, self::actorId($request));

        return response()->noContent();
    }

    private function manageable(): void
    {
        if (! $this->access->managesCommittee()) {
            throw new AuthorizationException;
        }
    }
}
