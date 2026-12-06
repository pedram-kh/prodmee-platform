<?php

namespace App\Domain\Content\Http\Requests;

use App\Domain\Content\Enums\ProductionStage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * P4: a story's fields (P3 = A): format and genre from the Slate's fixed lists, the language an
 * ISO 639-1 code from the profile's list, the production stage one of seven. A new story needs a
 * title; publishing checks the rest (ManageStories).
 */
final class StoryRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $merge = [];
        foreach (['title', 'logline', 'tagline', 'concept', 'whyNow', 'references'] as $key) {
            $value = $this->input($key);
            if (is_string($value)) {
                $value = trim($value);
                $merge[$key] = $value === '' && ! in_array($key, ['title', 'logline'], true) ? null : $value;
            }
        }
        foreach (['genre'] as $key) {
            if ($this->input($key) === '') {
                $merge[$key] = null;
            }
        }
        $this->merge($merge);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');
        /** @var list<string> $formats */
        $formats = config('prodmee.slate.formats');
        /** @var list<string> $genres */
        $genres = config('prodmee.slate.genres');
        /** @var list<string> $languages */
        $languages = config('prodmee.locales.languages');

        return [
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'min:1', 'max:200'],
            'format' => [$creating ? 'required' : 'sometimes', 'string', Rule::in($formats)],
            'genre' => ['sometimes', 'nullable', 'string', Rule::in($genres)],
            'language' => [$creating ? 'required' : 'sometimes', 'string', Rule::in($languages)],
            'logline' => ['sometimes', 'nullable', 'string', 'max:500'],
            'tagline' => ['sometimes', 'nullable', 'string', 'max:200'],
            'concept' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'whyNow' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'references' => ['sometimes', 'nullable', 'string', 'max:500'],
            'productionStage' => ['sometimes', 'string', Rule::enum(ProductionStage::class)],
        ];
    }

    /** @return array<string, string|null> the fields sent, by request key */
    public function fields(): array
    {
        $out = [];
        foreach ($this->validated() as $key => $value) {
            $out[(string) $key] = is_string($value) ? $value : null;
        }

        return $out;
    }
}
