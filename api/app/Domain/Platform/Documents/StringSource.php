<?php

namespace App\Domain\Platform\Documents;

/** Bytes already in memory (LEGACY-01 Q6). */
final class StringSource implements ByteSource
{
    public function __construct(private readonly string $bytes) {}

    public function length(): int
    {
        return strlen($this->bytes);
    }

    public function slice(int $offset, int $length): string
    {
        return $offset >= strlen($this->bytes) || $length < 1 ? '' : substr($this->bytes, max(0, $offset), $length);
    }

    public function bytes(): string
    {
        return $this->bytes;
    }
}
