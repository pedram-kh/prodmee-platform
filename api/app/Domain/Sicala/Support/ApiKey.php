<?php

namespace App\Domain\Sicala\Support;

use SensitiveParameter;
use Stringable;

/**
 * A provider API key (P1-06, D10, C3). It never prints: string casts, var_dump, json_encode and
 * exception traces show `[redacted]`. Only the provider adapter reads the value, with reveal().
 */
final class ApiKey implements \JsonSerializable, Stringable
{
    public function __construct(#[SensitiveParameter] private readonly string $value, public readonly string $source) {}

    public function reveal(): string
    {
        return $this->value;
    }

    public function last4(): string
    {
        return substr($this->value, -4);
    }

    public function __toString(): string
    {
        return '[redacted]';
    }

    public function jsonSerialize(): string
    {
        return '[redacted]';
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['value' => '[redacted]', 'source' => $this->source];
    }

    /** @return array<string, string> */
    public function __serialize(): array
    {
        throw new \LogicException('An API key is never serialized.');
    }
}
