<?php

namespace App\Domain\Content\Http\Requests;

use App\Domain\Content\Enums\ProductionStage;
use App\Domain\Content\Models\Story;
use App\Domain\Content\Models\WriterProfile;
use App\Domain\Content\Services\ContentLists;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * P4: a story's fields (P3 = A): format and genre from the content lists (P4 run 3, V4: the visible
 * options, or the value the story already has, so a hidden option may stay where it is used), the
 * language an ISO 639-1 code from the profile's list, the production stage one of seven. A new story
 * needs a title; publishing checks the rest (ManageStories).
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
        /** @var list<string> $languages */
        $languages = config('prodmee.locales.languages');

        // P4 run 3 (V4): format and genre (a visible option, or the story's own current one) are
        // checked in after(): the lists live in the database, and the spec must not change with them.
        return [
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'min:1', 'max:200'],
            'format' => [$creating ? 'required' : 'sometimes', 'string', 'max:24'],
            'genre' => ['sometimes', 'nullable', 'string', 'max:24'],
            'language' => [$creating ? 'required' : 'sometimes', 'string', Rule::in($languages)],
            'logline' => ['sometimes', 'nullable', 'string', 'max:500'],
            'tagline' => ['sometimes', 'nullable', 'string', 'max:200'],
            'concept' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'whyNow' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'references' => ['sometimes', 'nullable', 'string', 'max:500'],
            'productionStage' => ['sometimes', 'string', Rule::enum(ProductionStage::class)],
        ];
    }

    /** @return list<\Closure(Validator): void> a hidden option only where the story already has it */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $lists = app(ContentLists::class);
            $current = $this->currentStory();
            foreach (['format' => 'format', 'genre' => 'genre'] as $key => $kind) {
                $value = $this->input($key);
                if (! is_string($value) || $validator->errors()->has($key) || in_array($value, $lists->visibleCodes($kind), true)) {
                    continue;
                }
                if ($current === null || $current->{$kind} !== $value) {
                    $validator->errors()->add($key, (string) __('content.lists.not_offered'));
                }
            }
        }];
    }

    /** The writer's own story being changed (PATCH), or null when creating. */
    private function currentStory(): ?Story
    {
        $id = $this->route('story');
        $writer = $this->attributes->get('writer');
        if (! is_string($id) || ! $writer instanceof WriterProfile) {
            return null;
        }

        return Story::query()->where('writer_id', $writer->id)->whereKey($id)->first();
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
