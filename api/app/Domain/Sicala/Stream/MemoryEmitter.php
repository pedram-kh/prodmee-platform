<?php

namespace App\Domain\Sicala\Stream;

/**
 * Collects events in memory (P1-06): used by the title writer's caller paths that have no stream,
 * and by tests that drive a turn directly, including one that drops the "connection".
 */
final class MemoryEmitter implements Emitter
{
    /** @var list<array{event: string, data: array<string, mixed>}> */
    public array $events = [];

    public int $ticks = 0;

    public function __construct(private readonly ?int $dropAfter = null) {}

    public function event(string $name, array $data): void
    {
        if ($this->dropAfter !== null && count($this->events) >= $this->dropAfter) {
            return;
        }
        $this->events[] = ['event' => $name, 'data' => $data];
    }

    public function tick(): void
    {
        $this->ticks++;
    }
}
