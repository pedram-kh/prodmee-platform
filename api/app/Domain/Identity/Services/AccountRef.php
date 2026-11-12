<?php

namespace App\Domain\Identity\Services;

/**
 * What other domains may know about an account (STANDARDS §5.1, P1-02 P1 = A).
 */
final readonly class AccountRef
{
    public function __construct(
        public string $id,
        public string $email,
        public string $name,
        public string $locale,
        public bool $disabled,
    ) {}
}
