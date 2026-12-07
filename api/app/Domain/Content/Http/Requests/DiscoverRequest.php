<?php

namespace App\Domain\Content\Http\Requests;

use App\Domain\Content\Enums\ProductionStage;
use App\Domain\Content\Enums\StoryStatus;
use App\Domain\Content\Services\ContentLists;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** P4: Discover's search and filters (P5 = A, Clearance Q4). */
final class DiscoverRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        /** @var list<string> $languages */
        $languages = config('prodmee.locales.languages');

        // P4 run 3 (V4): format and genre membership is checked in after(): the lists live in the
        // database, and the spec must not change with the data.
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:200'],
            'format' => ['sometimes', 'nullable', 'string', 'max:24'],
            'genre' => ['sometimes', 'nullable', 'string', 'max:24'],
            'status' => ['sometimes', 'nullable', 'string', Rule::in(StoryStatus::published())],
            'stage' => ['sometimes', 'nullable', 'string', Rule::enum(ProductionStage::class)],
            'language' => ['sometimes', 'nullable', 'string', Rule::in($languages)],
            'cursor' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    /** @return list<\Closure(Validator): void> any known option, hidden ones included (a story may still carry one) */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $lists = app(ContentLists::class);
            foreach (['format' => 'format', 'genre' => 'genre'] as $key => $kind) {
                $value = $this->input($key);
                if (is_string($value) && $value !== '' && ! $validator->errors()->has($key) && ! in_array($value, $lists->codes($kind), true)) {
                    $validator->errors()->add($key, (string) __('validation.in', ['attribute' => $validator->getDisplayableAttribute($key)]));
                }
            }
        }];
    }

    /** @return array{q?: string|null, format?: string|null, genre?: string|null, status?: string|null, stage?: string|null, language?: string|null} */
    public function filters(): array
    {
        $out = [];
        foreach (['q', 'format', 'genre', 'status', 'stage', 'language'] as $key) {
            $value = $this->validated($key);
            $out[$key] = is_string($value) ? $value : null;
        }

        return $out;
    }
}
