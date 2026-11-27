<?php

namespace App\Domain\Greenlight\Http\Resources;

/** A pipeline for its resource (P3): what PipelineView built. */
final readonly class PipelineView
{
    /** @param  array<string, mixed>  $data */
    public function __construct(public array $data) {}
}
