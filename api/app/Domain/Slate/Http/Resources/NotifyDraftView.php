<?php

namespace App\Domain\Slate\Http\Resources;

/** The addresses for one notify draft (P2-05, DB-5). */
final readonly class NotifyDraftView
{
    /** @param  list<string>  $addresses */
    public function __construct(public array $addresses, public int $total, public bool $capped) {}
}
