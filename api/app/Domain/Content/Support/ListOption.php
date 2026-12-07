<?php

namespace App\Domain\Content\Support;

/** One format or genre as the lists give it (P4 run 3, V4). */
final readonly class ListOption
{
    public function __construct(
        public string $code,
        public string $nameEn,
        public string $nameEs,
        public bool $builtin,
        public bool $hidden,
    ) {}

    public function name(?string $locale): string
    {
        return $locale === 'es' ? $this->nameEs : $this->nameEn;
    }
}
