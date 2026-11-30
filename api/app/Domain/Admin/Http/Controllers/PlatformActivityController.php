<?php

namespace App\Domain\Admin\Http\Controllers;

use App\Domain\Admin\Http\Requests\AdminListRequest;
use App\Domain\Identity\Services\Accounts;
use App\Domain\Platform\Services\ActivityEntry;
use App\Domain\Platform\Services\ActivityLog;
use App\Domain\Tenancy\Services\Companies;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * The platform's activity log (P1-07, D4): newest first. Rows hold ids; people and companies are
 * named here, at read time.
 */
final class PlatformActivityController extends Controller
{
    public function __construct(private readonly ActivityLog $log, private readonly Accounts $accounts, private readonly Companies $companies) {}

    /**
     * @response array{data: list<array{id: string, event: string, actorId: string|null, actorName: string|null, actorDisplayName: string|null, subjectType: string|null, subjectId: string|null, subjectLabel: string|null, properties: array<string, mixed>, createdAt: string}>, meta: array{nextCursor: string|null}}
     */
    public function __invoke(AdminListRequest $request): JsonResponse
    {
        $page = $this->log->platform($request->filter('event'), $request->filter('cursor'), $request->limit());
        $entries = $page['entries'];
        $userIds = array_values(array_filter([
            ...array_map(fn (ActivityEntry $e) => $e->actorId, $entries),
            ...array_map(fn (ActivityEntry $e) => $e->subjectType === 'user' ? $e->subjectId : null, $entries),
        ], 'is_string'));
        $people = $this->accounts->summaries(array_values(array_unique($userIds)));
        $companyNames = $this->companies->names(array_values(array_filter(array_map(fn (ActivityEntry $e) => $e->subjectType === 'company' ? $e->subjectId : null, $entries), 'is_string')));

        return response()->json([
            'data' => array_map(fn (ActivityEntry $e): array => [
                'id' => $e->id,
                'event' => $e->event,
                'actorId' => $e->actorId,
                // CH-007 F5: the console shows the account name and the shown name.
                'actorName' => $e->actorId === null ? null : ($people[$e->actorId]->accountName ?? null),
                'actorDisplayName' => $e->actorId === null ? null : ($people[$e->actorId]->name ?? null),
                'subjectType' => $e->subjectType,
                'subjectId' => $e->subjectId,
                'subjectLabel' => match ($e->subjectType) {
                    'user' => $people[(string) $e->subjectId]->accountName ?? null,
                    'company' => $companyNames[(string) $e->subjectId] ?? null,
                    default => null,
                },
                'properties' => $e->properties,
                'createdAt' => $e->createdAt->toIso8601String(),
            ], $entries),
            'meta' => ['nextCursor' => $page['nextCursor']],
        ]);
    }
}
