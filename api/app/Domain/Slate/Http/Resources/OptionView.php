<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Models\ProjectOption;

/** A company option with the number of projects (archived included) that use it (C7). */
final readonly class OptionView
{
    public function __construct(public ProjectOption $option, public int $usage) {}
}
