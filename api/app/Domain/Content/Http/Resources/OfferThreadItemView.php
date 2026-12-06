<?php

namespace App\Domain\Content\Http\Resources;

use App\Domain\Content\Models\OfferMessage;

/**
 * One step of a negotiation as the deal room shows it (P4 run 2). Typed here so the spec says what
 * the API sends: the terms are a list or null; the author, note and reason may be null.
 */
final readonly class OfferThreadItemView
{
    /**
     * @param  list<array{label: string, value: string}>|null  $terms
     */
    public function __construct(
        public string $id,
        public string $side,
        public string $kind,
        public ?string $author,
        public ?array $terms,
        public ?string $note,
        public ?string $reason,
        public string $createdAt,
    ) {}

    public static function of(OfferMessage $m, ?string $author): self
    {
        return new self(
            (string) $m->id,
            (string) $m->side,
            (string) $m->kind,
            $author,
            $m->terms,
            is_string($m->note) ? $m->note : null,
            is_string($m->reason) ? $m->reason : null,
            $m->created_at->toIso8601ZuluString(),
        );
    }
}
