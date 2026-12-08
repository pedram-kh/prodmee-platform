<?php

namespace App\Domain\Content\Sicala\Tools;

use App\Domain\Content\Actions\ManageStories;
use App\Domain\Content\Actions\ManageStoryDocuments;
use App\Domain\Content\Enums\MaterialVisibility;
use App\Domain\Content\Models\Story;
use App\Domain\Content\Models\StoryDocument;
use App\Domain\Content\Models\WriterProfile;
use App\Domain\Content\Sicala\ContentTools;
use App\Domain\Content\Sicala\GatedByContent;
use App\Domain\Sicala\Services\GatedTool;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Sicala\Services\ToolRisk;
use App\Support\Api\ApiError;
use Illuminate\Support\Str;

/**
 * Propose Public or Gated for one of the writer's materials (P4 run 3, P12; the prototype's
 * set_visibility as a proposal). Runs through the materials page's own action
 * (ManageStoryDocuments::update). Content door only.
 */
final class ProposeVisibilityTool implements GatedTool, Tool
{
    use GatedByContent;

    public function __construct(private readonly ContentTools $content, private readonly ManageStoryDocuments $documents) {}

    public function name(): string
    {
        return 'content_propose_visibility';
    }

    public function description(): string
    {
        return "Propose making one of the writer's materials public (any producer on Discover can open it) or gated (only a company the writer grants access, or with a deal). "
            .'Read the materials with content_my_stories first. The writer must confirm.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['storyId', 'documentId', 'visibility'], 'properties' => [
            'storyId' => ['type' => 'string'],
            'documentId' => ['type' => 'string'],
            'visibility' => ['type' => 'string', 'enum' => ['public', 'gated']],
        ]];
    }

    public function rules(): array
    {
        return [
            'storyId' => ['required', 'string', 'max:36'],
            'documentId' => ['required', 'string', 'max:36'],
            'visibility' => ['required', 'string', 'in:public,gated'],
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
        $found = $this->find($arguments, $context);
        if ($found === null) {
            return 'not_found';
        }

        return ManageStories::editable($found[1]) ? null : 'story_not_editable';
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $found = $this->find($arguments, $context);
        if ($found === null) {
            return [];
        }
        [, $story, $document] = $found;
        $locale = $this->content->locale($context);
        $new = is_string($arguments['visibility'] ?? null) ? $arguments['visibility'] : '';

        return [
            'story' => $story->title,
            'material' => $document->name,
            'visibility' => __('content.visibility.'.$document->visibility->value, [], $locale).' → '.__('content.visibility.'.$new, [], $locale),
        ];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        [$writer, $story, $document] = $this->find($arguments, $context) ?? throw new ToolFailed('not_found');
        $visibility = MaterialVisibility::from(is_string($arguments['visibility'] ?? null) ? $arguments['visibility'] : '');
        try {
            $this->documents->update($writer, $story, $document, ['visibility' => $visibility->value]);
        } catch (ApiError $e) {
            throw new ToolFailed($e->errorCode);
        }

        return ['saved' => true, 'documentId' => $document->id, 'visibility' => $visibility->value];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{0: WriterProfile, 1: Story, 2: StoryDocument}|null
     */
    private function find(array $arguments, ToolContext $context): ?array
    {
        $writer = $this->content->writer($context);
        $story = $writer === null ? null : $this->content->ownStory($writer, $arguments['storyId'] ?? null);
        $docId = $arguments['documentId'] ?? null;
        if ($writer === null || $story === null || ! is_string($docId) || ! Str::isUuid($docId)) {
            return null;
        }
        $document = StoryDocument::query()->where('story_id', $story->id)->whereKey(strtolower($docId))->first();

        return $document === null ? null : [$writer, $story, $document];
    }
}
