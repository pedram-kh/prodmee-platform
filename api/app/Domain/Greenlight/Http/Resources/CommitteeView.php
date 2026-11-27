<?php

namespace App\Domain\Greenlight\Http\Resources;

/** The committee for its resource (P3). */
final readonly class CommitteeView
{
    /**
     * @param  list<array{id: string|null, name: string, counts: bool}>  $members
     * @param  list<array{id: string|null, name: string, counts: bool}>  $candidates
     */
    public function __construct(public array $members, public array $candidates, public bool $manage) {}
}
