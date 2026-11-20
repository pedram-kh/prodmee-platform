<?php

namespace App\Domain\Slate\Http\Resources;

/** A PDF's page thumbnails (P2-06 C-S6); typed for the API's schema. */
final readonly class PagesView
{
    /** @param  list<array{page: int, url: string}>  $pages */
    public function __construct(public string $status, public array $pages) {}
}
