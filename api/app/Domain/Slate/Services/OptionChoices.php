<?php

namespace App\Domain\Slate\Services;

use App\Domain\Slate\Models\CompanyProjectFormat;
use App\Domain\Slate\Models\CompanyProjectGenre;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectOption;
use Illuminate\Validation\ValidationException;

/**
 * A project's format or genre from the request (P2-01, C7; addendum A2): `{code}` for a built-in
 * item or `{optionId}` for one of the current company's own. The option is looked up inside the
 * current company (scope), so another company's option is "not found"; a hidden option is refused
 * unless the project already has it. The database enforces the same with its composite keys.
 */
final class OptionChoices
{
    public function __construct(private readonly SlateLists $lists) {}

    /**
     * @param  array{code?: string|null, optionId?: string|null}|null  $input  already shaped by the request
     * @return array{0: string|null, 1: string|null} [code, option id]
     */
    public function resolve(string $kind, ?array $input, ?Project $current = null): array
    {
        if ($input === null) {
            return [null, null];
        }
        $code = $input['code'] ?? null;
        if (is_string($code)) {
            return [$code, null];
        }
        $optionId = (string) ($input['optionId'] ?? '');
        $model = $kind === 'format' ? CompanyProjectFormat::class : CompanyProjectGenre::class;
        /** @var ProjectOption|null $option */
        $option = $model::query()->whereKey($optionId)->first();
        if ($option === null) {
            throw ValidationException::withMessages(["$kind.optionId" => __('slate.validation.option_missing')]);
        }
        $currentId = $current?->getAttribute(ProjectOption::projectColumnFor($kind));
        if ($option->hidden_at !== null && $currentId !== $option->id) {
            throw ValidationException::withMessages(["$kind.optionId" => __('slate.validation.option_hidden')]);
        }

        return [null, $option->id];
    }

    /**
     * The codes a request may name.
     *
     * @return list<string>
     */
    public function codes(string $kind): array
    {
        return $kind === 'format' ? $this->lists->formats() : $this->lists->genres();
    }
}
