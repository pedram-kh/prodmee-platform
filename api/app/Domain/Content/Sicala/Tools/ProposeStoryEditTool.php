<?php

namespace App\Domain\Content\Sicala\Tools;

use App\Domain\Content\Actions\ManageStories;
use App\Domain\Content\Sicala\ContentTools;
use App\Domain\Content\Sicala\GatedByContent;
use App\Domain\Sicala\Services\GatedTool;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Sicala\Services\ToolRisk;
use App\Support\Api\ApiError;

/**
 * Propose a new logline, tagline, concept or "why now" for one of the writer's stories (P4 run 3,
 * P12; the prototype's set_field as a proposal, architecture §9). The card shows "old → new"; the
 * story editor's own limits apply and the edit runs through its action (ManageStories::update), so a
 * story under option refuses it exactly as the page does. Content door only.
 */
final class ProposeStoryEditTool implements GatedTool, Tool
{
    use GatedByContent;

    /** request key => story column */
    private const FIELDS = ['logline' => 'logline', 'tagline' => 'tagline', 'concept' => 'concept', 'whyNow' => 'why_now'];

    public function __construct(private readonly ContentTools $content, private readonly ManageStories $stories) {}

    public function name(): string
    {
        return 'content_propose_story_edit';
    }

    public function description(): string
    {
        return "Propose new text for one of the writer's stories: logline (max 500), tagline (max 200), concept (max 5000) or whyNow (max 2000). "
            .'Only the fields given change. The writer sees old and new and must confirm.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['storyId'], 'properties' => [
            'storyId' => ['type' => 'string'],
            'logline' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 500],
            'tagline' => ['type' => 'string', 'maxLength' => 200],
            'concept' => ['type' => 'string', 'maxLength' => 5000],
            'whyNow' => ['type' => 'string', 'maxLength' => 2000],
        ]];
    }

    public function rules(): array
    {
        return [
            'storyId' => ['required', 'string', 'max:36'],
            'logline' => ['sometimes', 'string', 'min:1', 'max:500', 'required_without_all:tagline,concept,whyNow'],
            'tagline' => ['sometimes', 'nullable', 'string', 'max:200'],
            'concept' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'whyNow' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function risk(): ToolRisk
    {
        return ToolRisk::Write;
    }

    public function doors(): array
    {
        return ['content'];
    }

    public function allowed(ToolContext $context): bool
    {
        return $this->content->writer($context) !== null;
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        $writer = $this->content->writer($context);
        $story = $writer === null ? null : $this->content->ownStory($writer, $arguments['storyId'] ?? null);
        if ($story === null) {
            return 'not_found';
        }

        return ManageStories::editable($story) ? null : 'story_not_editable';
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $writer = $this->content->writer($context);
        $story = $writer === null ? null : $this->content->ownStory($writer, $arguments['storyId'] ?? null);
        if ($story === null) {
            return [];
        }
        $lines = ['story' => $story->title];
        foreach (self::FIELDS as $key => $column) {
            if (array_key_exists($key, $arguments)) {
                $old = $story->getAttribute($column);
                $new = $arguments[$key];
                $lines[$key] = (is_string($old) && $old !== '' ? $old : ContentTools::EMPTY).' → '.(is_string($new) && trim($new) !== '' ? trim($new) : ContentTools::EMPTY);
            }
        }

        return $lines;
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $writer = $this->content->writer($context) ?? throw new ToolFailed('forbidden');
        $story = $this->content->ownStory($writer, $arguments['storyId'] ?? null) ?? throw new ToolFailed('not_found');
        $fields = [];
        foreach (array_keys(self::FIELDS) as $key) {
            if (array_key_exists($key, $arguments)) {
                $value = is_string($arguments[$key]) ? trim($arguments[$key]) : null;
                $fields[$key] = $value === '' && $key !== 'logline' ? null : $value;
            }
        }
        try {
            $this->stories->update($writer, $story, $fields);
        } catch (ApiError $e) {
            throw new ToolFailed($e->errorCode);
        }

        return ['saved' => true, 'storyId' => $story->id, 'changed' => array_keys($fields)];
    }
}
