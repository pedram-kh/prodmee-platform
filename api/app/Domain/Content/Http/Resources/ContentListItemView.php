<?php

namespace App\Domain\Content\Http\Resources;

use App\Domain\Content\Support\ListOption;

/** One format or genre as the API sends it (P4 run 3, V4); typed here so the spec says so. */
final readonly class ContentListItemView
{
    public function __construct(
        public string $code,
        public string $nameEn,
        public string $nameEs,
        public bool $builtin,
        public bool $hidden,
        public bool $inUse,
    ) {}

    public static function of(ListOption $o, bool $inUse): self
    {
        return new self($o->code, $o->nameEn, $o->nameEs, $o->builtin, $o->hidden, $inUse);
    }
}
