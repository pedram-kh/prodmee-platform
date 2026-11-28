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
 * - CH-006 (TD-037): this request only may run past PHP's 30 s web limit, up to `stream_seconds`
 *   plus 30 s (the turn ends itself at `stream_seconds`; the extra 30 s let it save and close).
 * - The body runs after the request's middleware has finished, and SetCurrentCompany clears the
 *   current company on the way out. So the stream re-enters exactly the company, membership and
 *   role that SetCurrentCompany verified for this request (setter S5, tenancy.md), and clears it
 *   again at the end. A personal stream enters none.
 */
final class SicalaStream
{
    /** PHP's time limit for a Sícala stream's request: the turn's own limit plus 30 s to close. */
    public static function timeLimit(): int
    {
        return self::streamSeconds() + 30;
    }

    public static function streamSeconds(): int
    {
        $seconds = config('prodmee.sicala.stream_seconds');

        return is_int($seconds) && $seconds > 0 ? $seconds : 240;
    }

    /** @param  Closure(Emitter): void  $work */
    public static function response(Closure $work): StreamedResponse
    {
        $current = app(CurrentCompany::class);
        $seat = $current->id() === null ? null : [$current->id(), (string) $current->membershipId(), (string) $current->role(), (string) $current->userId()];

        return new StreamedResponse(function () use ($work, $seat): void {
            ignore_user_abort(true);
            // Raise PHP's web limit for this request only; where there is none (the CLI), leave it.
            if ((int) ini_get('max_execution_time') > 0) {
                set_time_limit(self::timeLimit());
            }
            $current = app(CurrentCompany::class);
            if ($seat !== null) {
                $current->enterAsMember($seat[0], $seat[1], $seat[2], $seat[3]);
            }
            try {
                $heartbeat = config('prodmee.sicala.heartbeat_seconds');
                $work(new SseEmitter(is_numeric($heartbeat) ? (float) $heartbeat : 15.0));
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
