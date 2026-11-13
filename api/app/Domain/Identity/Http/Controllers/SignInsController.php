<?php

namespace App\Domain\Identity\Http\Controllers;

use App\Domain\Platform\Services\ActivityEntry;
use App\Domain\Platform\Services\ActivityLog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Your sign-in history (P1-05, D4): when you signed in or out, and failed or locked attempts on
 * your account. When, not where: no IP address or device is recorded (P3 = A).
 */
final class SignInsController extends Controller
{
    public const EVENTS = ['auth.signed_in', 'auth.sign_in_failed', 'auth.locked', 'auth.signed_out'];

    public function __invoke(Request $request, ActivityLog $log): JsonResponse
    {
        $request->validate(['cursor' => ['sometimes', 'string', 'max:500'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $me = $request->user()?->getAuthIdentifier();
        assert(is_string($me));

        $cursor = $request->query('cursor');
        $page = $log->account($me, self::EVENTS, is_string($cursor) ? $cursor : null, $request->integer('limit', 50));

        return response()->json([
            'data' => array_map(fn (ActivityEntry $e) => [
                'id' => $e->id,
                'event' => $e->event,
                'createdAt' => $e->createdAt->toIso8601String(),
                'reason' => is_string($reason = $e->properties['reason'] ?? null) ? $reason : null,
            ], $page['entries']),
            'meta' => ['nextCursor' => $page['nextCursor']],
        ]);
    }
}
