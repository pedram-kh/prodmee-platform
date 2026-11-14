<?php

namespace App\Domain\Sicala\Provider;

/**
 * The tokens of one provider call, by kind, because each kind has its own price (P1-06, D9).
 * inputTokens is only the uncached part (Anthropic: the tokens after the last cache breakpoint).
 */
final readonly class TokenUsage
{
    public function __construct(
        public int $inputTokens = 0,
        public int $outputTokens = 0,
        public int $cacheReadTokens = 0,
        public int $cacheWrite5mTokens = 0,
        public int $cacheWrite1hTokens = 0,
    ) {}

    /** The whole prompt, cached or not: what the long-prompt price threshold is compared with. */
    public function promptTokens(): int
    {
        return $this->inputTokens + $this->cacheReadTokens + $this->cacheWrite5mTokens + $this->cacheWrite1hTokens;
    }
}
