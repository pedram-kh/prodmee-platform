<?php

namespace App\Domain\Content\Http\Requests;

use App\Domain\Content\Enums\ProductionStage;
use App\Domain\Content\Enums\StoryStatus;
use App\Domain\Content\Services\ContentLists;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** P4: Discover's search and filters (P5 = A, Clearance Q4). */
final class DiscoverRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        // P4 run 3 (V4): any known option, hidden ones included (a story may still carry one).
        $lists = app(ContentLists::class);
        $formats = $lists->codes('format');
        $genres = $lists->codes('genre');
        /** @var list<string> $languages */
        $languages = config('prodmee.locales.languages');

        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:200'],
            'format' => ['sometimes', 'nullable', 'string', Rule::in($formats)],
            'genre' => ['sometimes', 'nullable', 'string', Rule::in($genres)],
            'status' => ['sometimes', 'nullable', 'string', Rule::in(StoryStatus::published())],
            'stage' => ['sometimes', 'nullable', 'string', Rule::enum(ProductionStage::class)],
            'language' => ['sometimes', 'nullable', 'string', Rule::in($languages)],
            'cursor' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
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
