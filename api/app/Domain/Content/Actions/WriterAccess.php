<?php

namespace App\Domain\Content\Actions;

use App\Domain\Content\Enums\AccessStatus;
use App\Domain\Content\Exceptions\RequestNotOpen;
use App\Domain\Content\Models\StoryAccessRequest;
use App\Domain\Content\Models\WriterProfile;
use App\Domain\Content\Services\WriterRequests;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The writer's answer to an access request (P4 run 2, P4 = A): grant or decline a pending one,
 * revoke a granted one. The request is re-read `FOR UPDATE` through tenancy X2 (its story the
 * writer's), then written in its company inside setter S10. A grant opens the gated materials to
 * that company at once and a revoke closes them at once (StoryMaterials reads the row on every
 * request). The company's requester is told of a grant or a decline; a revoke is recorded only.
 */
final class WriterAccess
{
    public function __construct(
        private readonly WriterRequests $requests,
        private readonly WriterWrite $writerWrite,
        private readonly Activity $activity,
        private readonly Notifications $notifications,
    ) {}

    public function answer(WriterProfile $writer, string $requestId, string $answer): StoryAccessRequest
    {
        [$from, $to, $event, $notice] = match ($answer) {
            'grant' => [AccessStatus::Pending, AccessStatus::Granted, ActivityEvent::AccessGranted, NotificationType::ContentAccessGranted],
            'decline' => [AccessStatus::Pending, AccessStatus::Declined, ActivityEvent::AccessDeclined, NotificationType::ContentAccessDeclined],
            'revoke' => [AccessStatus::Granted, AccessStatus::Revoked, ActivityEvent::AccessRevoked, null],
            default => throw new \InvalidArgumentException("Unknown answer {$answer}"),
        };

        return DB::transaction(function () use ($writer, $requestId, $from, $to, $event, $notice): StoryAccessRequest {
            $request = $this->requests->lock($writer, $requestId) ?? throw new NotFoundHttpException;
            if ($request->status !== $from) {
                throw new RequestNotOpen;
            }
            $props = ['story' => $request->story_id, 'request' => $request->id, 'company' => $request->company_id];
            $this->writerWrite->run($request->company_id, $writer, $request->story_id, function () use ($request, $to, $event, $writer, $props): void {
                $request->forceFill(['status' => $to, 'decided_at' => now()])->save();
                $this->activity->company($event, $writer->user_id, 'story', $request->story_id, $props);
            });
            $this->activity->account($event, $writer->user_id, $writer->user_id, $props);
            if ($notice !== null && $request->requested_by !== null) {
                $this->notifications->notify($notice, $request->requested_by, $writer->user_id, $request->company_id, ['story' => $request->story_id]);
            }

            return $request;
        });
    }
}
