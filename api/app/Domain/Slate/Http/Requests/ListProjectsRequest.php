<?php

namespace App\Domain\Slate\Http\Requests;

use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\ProjectAccess;
use App\Domain\Slate\Services\SlateLists;
use App\Domain\Tenancy\Services\Groups;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The projects list and the board (P2-01, D6; 04-API-DESIGN filters): search, stage, format and
 * genre (a built-in code or an option id), origin, budget, archived, people (P2-02: user ids, all
 * of them on the project, at most 10); sort; cursor pages of at most 100. CH-008 (G4): group, a live
 * group of the company; a member may filter by the groups they are in only (P6 = A).
 */
final class ListProjectsRequest extends FormRequest
{
    public const SORTS = ['-stageChangedAt', 'title', '-createdAt', '-updatedAt'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $lists = app(SlateLists::class);
        $codeOrUuid = fn (array $codes) => ['sometimes', 'string', 'max:36', function (string $attribute, mixed $value, \Closure $fail) use ($codes): void {
            if (! is_string($value) || (! in_array($value, $codes, true) && ! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value))) {
                $fail(__('validation.in', ['attribute' => $attribute]));
            }
        }];

        return [
            'filter' => ['sometimes', 'array:q,stage,format,genre,origin,budgetTier,archived,people,coprod,group,prodType'],
            'filter.q' => ['sometimes', 'string', 'max:200'],
            'filter.stage' => ['sometimes', 'string', Rule::in($lists->stages())],
            'filter.format' => $codeOrUuid($lists->formats()),
            'filter.genre' => $codeOrUuid($lists->genres()),
            'filter.origin' => ['sometimes', 'string', Rule::in(['internal', 'external', 'content'])],
            'filter.budgetTier' => ['sometimes', 'string', Rule::in($lists->budgetTiers())],
            'filter.archived' => ['sometimes', 'string', Rule::in(['only'])],
            'filter.people' => ['sometimes', 'array', 'list', 'max:10'],
            // CH-009 F11c: the production type replaces the co-production filter; an old
            // `coprod=yes|no` is still accepted and read as coproduction|proprietary (ProjectsController).
            'filter.coprod' => ['sometimes', 'string', Rule::in(['yes', 'no'])],
            'filter.prodType' => ['sometimes', 'string', Rule::in(Project::PRODUCTION_TYPES)],
            'filter.people.*' => ['string', 'uuid'],
            'filter.group' => ['sometimes', 'string', 'uuid', function (string $attribute, mixed $value, \Closure $fail): void {
                $groups = app(Groups::class);
                $userId = app(CurrentCompany::class)->userId();
                $allowed = is_string($value) && $groups->live($value) !== null
                    && (app(ProjectAccess::class)->manages() || ($userId !== null && in_array($value, $groups->idsOf($userId), true)));
                if (! $allowed) {
                    $fail(__('groups.validation.not_found'));
                }
            }],
            'sort' => ['sometimes', 'string', Rule::in(self::SORTS)],
            'cursor' => ['sometimes', 'string', 'max:500'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            // CH-007 F2: the number of projects the filters match, for the board's collapsed
            // Archived column (its count only, before its cards are loaded).
            // The generated client sends a boolean query value as "true" / "false" (Laravel's `boolean`
            // rule refuses those strings): both spellings are accepted, read with boolean().
            'withTotal' => ['sometimes', 'string', 'in:true,false,1,0'],
        ];
    }

    public function filter(string $name): ?string
    {
        $value = $this->input("filter.$name");

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** @return list<string> */
    public function people(): array
    {
        $value = $this->input('filter.people');

        return is_array($value) ? array_values(array_unique(array_filter($value, 'is_string'))) : [];
    }

    public function sort(): string
    {
        return $this->string('sort', '-stageChangedAt')->toString();
    }

    public function limit(): int
    {
        return $this->integer('limit', 50);
    }
}
