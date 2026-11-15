<?php

namespace App\Domain\Slate\Http\Resources;

/** A person on a project (P2-02, D5): no email. */
final readonly class ProjectPerson
{
    /** @param  array{sm: string, lg: string}|null  $photo */
    public function __construct(
        public string $id,
        public string $name,
        public ?array $photo,
        public bool $external,
    ) {}
}
