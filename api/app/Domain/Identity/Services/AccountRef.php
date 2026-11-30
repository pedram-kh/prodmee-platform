<?php

namespace App\Domain\Identity\Services;

/**
 * What other domains may know about an account (STANDARDS §5.1, P1-02 P1 = A). `name` is the name
 * shown for the person (PersonName: the profile's display name, else the account name, CH-007 F5);
 * `accountName` is the account's own name, for the platform admin console only.
 */
final readonly class AccountRef
{
    public function __construct(
        public string $id,
        public string $email,
        public string $name,
        public string $locale,
        public bool $disabled,
        public string $accountName,
    ) {}
}
