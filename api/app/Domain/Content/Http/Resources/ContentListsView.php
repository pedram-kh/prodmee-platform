<?php

namespace App\Domain\Content\Http\Resources;

use App\Domain\Content\Services\ContentLists;
use App\Domain\Content\Support\ListOption;

/** Both lists and the codes in use (P4 run 3, V4). */
final readonly class ContentListsView
{
    /**
     * @param  list<ListOption>  $formats
     * @param  list<ListOption>  $genres
     * @param  list<string>  $formatsInUse
     * @param  list<string>  $genresInUse
     */
    public function __construct(public array $formats, public array $genres, public array $formatsInUse, public array $genresInUse) {}

    public static function of(ContentLists $lists): self
    {
        return new self($lists->options('format'), $lists->options('genre'), $lists->inUse('format'), $lists->inUse('genre'));
    }
}
