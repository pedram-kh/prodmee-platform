<?php

namespace App\Domain\Sicala\Stream;

use App\Support\Tenancy\CurrentCompany;
use Closure;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The text/event-stream response of a turn (P1-06, D8).
 *
 * - ignore_user_abort(true): a dropped connection does not stop the turn, so the transcript and the
 *   usage are always stored whole.
 * - The body runs after the request's middleware has finished, and SetCurrentCompany clears the
 *   current company on the way out. So the stream re-enters exactly the company, membership and
 *   role that SetCurrentCompany verified for this request (setter S5, tenancy.md), and clears it
 *   again at the end. A personal stream enters none.
 */
final class SicalaStream
{
    /** @param  Closure(Emitter): void  $work */
    public static function response(Closure $work): StreamedResponse
    {
        $current = app(CurrentCompany::class);
        $seat = $current->id() === null ? null : [$current->id(), (string) $current->membershipId(), (string) $current->role(), (string) $current->userId()];

        return new StreamedResponse(function () use ($work, $seat): void {
            ignore_user_abort(true);
            $current = app(CurrentCompany::class);
            if ($seat !== null) {
                $current->enterAsMember($seat[0], $seat[1], $seat[2], $seat[3]);
            }
            try {
                $work(new SseEmitter);
            } finally {
                if ($seat !== null) {
                    $current->clear();
                }
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-transform',
            'X-Accel-Buffering' => 'no',
        ]);
    }
}
