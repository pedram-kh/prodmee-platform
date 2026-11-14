<?php

namespace App\Domain\Sicala\Stream;

/**
 * Server-Sent Events to the browser (P1-06, D8; inventory I5). Our own writer, not Laravel's
 * eventStream(), which stops the generator when the client disconnects:
 * - the response's callback calls ignore_user_abort(true) (SicalaStream), so the turn completes;
 * - once connection_aborted(), writes are skipped (nothing to write to);
 * - a `: ping` comment every 15 s keeps proxies and load balancers from closing an idle stream.
 */
final class SseEmitter implements Emitter
{
    private float $lastWrite;

    private int $id = 0;

    public function __construct(private readonly float $heartbeatSeconds = 15.0)
    {
        $this->lastWrite = microtime(true);
    }

    public function event(string $name, array $data): void
    {
        $this->write('id: '.(++$this->id)."\nevent: {$name}\ndata: ".json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n\n");
    }

    public function tick(): void
    {
        if (microtime(true) - $this->lastWrite >= $this->heartbeatSeconds) {
            $this->write(": ping\n\n");
        }
    }

    private function write(string $chunk): void
    {
        $this->lastWrite = microtime(true);
        if (connection_aborted() === 1) {
            return;
        }
        echo $chunk;
        if (ob_get_level() > 0) {
            ob_flush();
        }
        flush();
    }
}
