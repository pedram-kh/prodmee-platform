<?php

namespace App\Domain\Sicala\Stream;

/**
 * Where a turn's events go (P1-06, D8). The turn never depends on anyone reading them: when the
 * client has gone, events are dropped and the turn completes and is stored.
 */
interface Emitter
{
    /** @param  array<string, mixed>  $data */
    public function event(string $name, array $data): void;

    /** Called often while the model works; writes a keep-alive when one is due. */
    public function tick(): void;
}
