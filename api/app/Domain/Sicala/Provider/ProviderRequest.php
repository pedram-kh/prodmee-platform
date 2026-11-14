<?php

namespace App\Domain\Sicala\Provider;

use App\Domain\Sicala\Support\ApiKey;

/**
 * One call to the model (P1-06). Messages, tools and system are in Anthropic's wire format
 * (snake_case), as stored; the adapter converts them for the SDK.
 *
 * - system: the fixed prompt (cached with the tools).
 * - messages: the stored history, then this turn's context as a `system` message, then the new
 *   user message (C6: identity, companies and role are in the context, not in tools).
 * - purpose: `chat` or `title` (C7: the title call is short and cheap).
 */
final readonly class ProviderRequest
{
    /**
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array<string, mixed>>  $tools
     */
    public function __construct(
        public string $model,
        public ApiKey $key,
        public string $system,
        public array $messages,
        public array $tools = [],
        public int $maxTokens = 4096,
        public ?string $effort = null,
        public string $purpose = 'chat',
    ) {}
}
