<?php

namespace App\Domain\Slate\Http\Requests;

use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\OptionChoices;
use App\Domain\Slate\Services\SlateLists;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create (POST) or change (PATCH) a project (P2-01, D6). On create, `title` and `format` are
 * required; on change every field is optional. `stage` is refused: only the move changes it (D4).
 * `format` and `genre` are `{code}` (built-in) or `{optionId}` (the company's own), never both (C7).
 */
final class ProjectRequest extends FormRequest
{
    /** API name => column. */
    public const TEXT = [
        'title' => 'title', 'language' => 'language', 'episodes' => 'episodes', 'territory' => 'territory',
        'logline' => 'logline', 'tagline' => 'tagline', 'concept' => 'concept', 'whyNow' => 'why_now',
        'references' => 'references_text', 'participants' => 'participants', 'packaging' => 'packaging',
        'notes' => 'notes', 'origin' => 'origin', 'budgetTier' => 'budget_tier',
        'productionType' => 'production_type',
    ];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // P2-02 half 2, C10: a partner cannot write what its audience cannot see (422, nothing written).
        $project = $this->route('project');

        return self::rulesFor($this->isMethod('post'), $project instanceof Project && $project->partnerGrant !== null);
    }

    /**
     * The rules, shared with Sícala's create_project and update_project (P2-06 C-S2: the same
     * validation as this request).
     *
     * @return array<string, mixed>
     */
    public static function rulesFor(bool $creating, bool $partner): array
    {
        $lists = app(SlateLists::class);

        return [
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'max:200', 'regex:/\S/'],
            'format' => [$creating ? 'required' : 'sometimes', 'array:code,optionId'],
            'format.code' => ['nullable', 'string', Rule::in($lists->formats())],
            'format.optionId' => ['nullable', 'uuid'],
            'genre' => ['sometimes', 'nullable', 'array:code,optionId'],
            'genre.code' => ['nullable', 'string', Rule::in($lists->genres())],
            'genre.optionId' => ['nullable', 'uuid'],
            'stage' => ['prohibited'],
            'origin' => $partner ? ['prohibited'] : ['sometimes', 'string', Rule::in($lists->origins())],
            'budgetTier' => ['sometimes', 'nullable', 'string', Rule::in($lists->budgetTiers())],
            'language' => ['sometimes', 'nullable', 'string', 'max:120'],
            'episodes' => ['sometimes', 'nullable', 'string', 'max:120'],
            'territory' => ['sometimes', 'nullable', 'string', 'max:120'],
            'logline' => ['sometimes', 'nullable', 'string', 'max:600'],
            'tagline' => ['sometimes', 'nullable', 'string', 'max:300'],
            'concept' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'whyNow' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'references' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'participants' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'packaging' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'notes' => $partner ? ['prohibited'] : ['sometimes', 'nullable', 'string', 'max:10000'],
            // CH-009 F11b: the owner company decides the type; a partner with edit may not change it (like origin).
            'productionType' => $partner ? ['prohibited'] : ['sometimes', 'string', Rule::in(Project::PRODUCTION_TYPES)],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (self::notOneChoice($this->all()) as $kind) {
                $validator->errors()->add($kind, (string) __('slate.validation.choose_one'));
            }
        }];
    }

    /**
     * Format or genre given as neither or both of `code` and `optionId` (C7).
     *
     * @param  array<array-key, mixed>  $input
     * @return list<string>
     */
    public static function notOneChoice(array $input): array
    {
        $wrong = [];
        foreach (['format', 'genre'] as $kind) {
            $value = $input[$kind] ?? null;
            if (! is_array($value)) {
                continue;
            }
            $given = (int) filled($value['code'] ?? null) + (int) filled($value['optionId'] ?? null);
            if ($given !== 1) {
                $wrong[] = $kind;
            }
        }

        return $wrong;
    }

    /**
     * The columns to write, for the keys present in the request (format and genre resolved).
     *
     * @return array<string, string|null>
     */
    public function columns(OptionChoices $choices, ?Project $current = null): array
    {
        return self::columnsFrom($this->all(), $choices, $current);
    }

    /**
     * The columns for the keys present in validated input (shared with Sícala's tools, P2-06).
     *
     * @param  array<array-key, mixed>  $input
     * @return array<string, string|null>
     */
    public static function columnsFrom(array $input, OptionChoices $choices, ?Project $current = null): array
    {
        $columns = [];
        foreach (self::TEXT as $name => $column) {
            if (array_key_exists($name, $input)) {
                $value = $input[$name];
                $columns[$column] = is_string($value) && trim($value) !== '' ? trim($value) : null;
            }
        }
        foreach (['format', 'genre'] as $kind) {
            if (array_key_exists($kind, $input)) {
                /** @var array{code?: string|null, optionId?: string|null}|null $value */
                $value = $input[$kind];
                [$code, $optionId] = $choices->resolve($kind, $value, $current);
                $columns[$kind] = $code;
                $columns[$kind.'_option_id'] = $optionId;
            }
        }

        return $columns;
    }
}
