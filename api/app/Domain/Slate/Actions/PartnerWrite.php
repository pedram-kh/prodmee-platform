<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\PartnerAccess;
use App\Support\Tenancy\CurrentCompany;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Every write a partner makes on a shared project (P2-02 half 2, P10, C1, C2): the only caller of
 * setter S7. For the current company's own project it just runs the write. For a shared one it opens
 * a transaction, reads the grant again `FOR SHARE` (still active, the owner still active, the person
 * still on it; C2, C8), refuses a write that needs edit under a read grant, then runs the existing
 * action inside `CurrentCompany::asPartner`, in the same transaction.
 *
 * P2-02 half 2 walk G2 (P13 = B): every event the write recorded in the owner's log is recorded
 * again in the partner's own log, after S7 has ended (the partner company is current again, so the
 * row is the partner's own; no cross-tenant write), in the same transaction. Its subject is the
 * partnership; the project's title is read through PartnerAccess when the log is read.
 */
final class PartnerWrite
{
    public function __construct(private readonly PartnerAccess $partners, private readonly CurrentCompany $current, private readonly Activity $activity) {}

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $write
     * @return TReturn
     */
    public function run(Project $project, Closure $write, bool $needsEdit = true): mixed
    {
        $grant = $project->partnerGrant;
        if ($grant === null) {
            return $write();
        }

        return DB::transaction(function () use ($grant, $write, $needsEdit) {
            $now = $this->partners->lockActiveGrant($grant) ?? throw new NotFoundHttpException;
            if ($needsEdit && ! $now->edits()) {
                throw new AuthorizationException;
            }

            [$result, $events] = $this->activity->collectingPartnerEchoes(fn () => $this->current->asPartner($now, $write));
            foreach ($events as $e) {
                $this->activity->company($e['event'], $e['actorId'], 'partnership', $now->grantId, $e['properties']);
            }

            return $result;
        });
    }
}
