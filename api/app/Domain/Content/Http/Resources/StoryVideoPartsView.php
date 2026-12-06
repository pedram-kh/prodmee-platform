<?php

namespace App\Domain\Content\Http\Resources;

/** A story video upload's parts for their resource (P4): signed URLs to send, or the parts already received. */
final readonly class StoryVideoPartsView
{
    /**
     * @param  list<array{partNumber: int, url: string}>  $urls
     * @param  list<array{partNumber: int, etag: string, size: int}>  $received
     */
    public function __construct(public array $urls, public array $received) {}
}
