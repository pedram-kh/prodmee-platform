<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Models\ProjectOption;

/**
 * A project's format or genre as the API shows it (C7): a built-in code (the web translates it) or
 * a company option (its name, shown as typed, and whether it is hidden).
 */
final class ChoiceShape
{
    /** @return array{code: string|null, optionId: string|null, name: string|null, hidden: bool}|null */
    public static function of(?string $code, ?ProjectOption $option): ?array
    {
        if ($code === null && $option === null) {
            return null;
        }

        return [
            'code' => $code,
            'optionId' => $option?->id,
            'name' => $option?->name,
            'hidden' => $option?->hidden_at !== null,
        ];
    }
}
