<?php

namespace App\Domain\Sicala\Provider;

use Generator;

/**
 * The only way to the model (P1-06, D2; P1 = A). AnthropicProvider in the app; FakeProvider in every
 * automated test and in the e2e API (D13).
 *
 * stream() yields text as it is written, and an empty string on any other event (a tick, so the
 * caller can send keep-alives while the model thinks); it returns the finished call.
 *
 * @throws ProviderFailed with a code, never the upstream message
 */
interface ModelProvider
{
    /** @return Generator<int, string, mixed, ProviderResult> */
    public function stream(ProviderRequest $request): Generator;
}
