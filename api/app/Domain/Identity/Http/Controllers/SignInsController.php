<?php

namespace App\Domain\Identity\Http\Controllers;

use App\Domain\Identity\Services\Devices;
use App\Domain\Platform\Services\ActivityEntry;
use App\Domain\Platform\Services\ActivityLog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Your sign-in history (P1-05, D4): when you signed in or out, and failed or locked attempts on
 * your account. Where (P1-07, TD-032): a sign-in shows its device and country while its token
 * exists, read from the token row (the activity row holds only the token's id); once that device is
 * signed out, nothing about it is left. No IP address is ever recorded.
 */
final class SignInsController extends Controller
{
    public const EVENTS = ['auth.signed_in', 'auth.sign_in_failed', 'auth.locked', 'auth.signed_out'];

    /**
     * @response array{data: list<array{id: string, event: string, createdAt: string, reason: string|null, deviceLabel: string|null, countryCode: string|null, signedIn: bool|null}>, meta: array{nextCursor: string|null}}
     */
    public function __invoke(Request $request, ActivityLog $log, Devices $devices): JsonResponse
    {
        $request->validate(['cursor' => ['sometimes', 'string', 'max:500'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $me = $request->user()?->getAuthIdentifier();
        assert(is_string($me));

        $cursor = $request->query('cursor');
        $page = $log->account($me, self::EVENTS, is_string($cursor) ? $cursor : null, $request->integer('limit', 50));

        $tokenOf = fn (ActivityEntry $e): ?string => is_string($id = $e->properties['token_id'] ?? null) ? $id : null;
        $tokens = $devices->describeTokens(array_values(array_filter(array_map($tokenOf, $page['entries']), 'is_string')));

        return response()->json([
            'data' => array_map(function (ActivityEntry $e) use ($tokenOf, $tokens): array {
                $token = $tokenOf($e);
                $device = $token === null ? null : ($tokens[$token] ?? null);

                return [
                    'id' => $e->id,
                    'event' => $e->event,
                    'createdAt' => $e->createdAt->toIso8601String(),
                    'reason' => is_string($reason = $e->properties['reason'] ?? null) ? $reason : null,
                    'deviceLabel' => $device['deviceLabel'] ?? null,
                    'countryCode' => $device['countryCode'] ?? null,
                    // null: not a sign-in with a known token (older rows, other events)
                    'signedIn' => $token === null ? null : $device !== null,
                ];
            }, $page['entries']),
            'meta' => ['nextCursor' => $page['nextCursor']],
        ]);
    }
}
