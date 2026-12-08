<?php

namespace App\Domain\Content\Sicala\Tools;

use App\Domain\Content\Actions\ManageStories;
use App\Domain\Content\Models\Story;
use App\Domain\Content\Models\StoryDocument;
use App\Domain\Content\Sicala\ContentTools;
use App\Domain\Content\Sicala\GatedByContent;
use App\Domain\Sicala\Services\GatedTool;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Sicala\Services\ToolRisk;

/**
 * The writer's own stories (P4 run 3, P12): their fields, status and materials (name, kind,
 * Public/Gated; never a file). Read only, Content door only.
 */
final class MyStoriesTool implements GatedTool, Tool
{
    use GatedByContent;

    public function __construct(private readonly ContentTools $content) {}

    public function name(): string
    {
        return 'content_my_stories';
    }

    public function description(): string
    {
        return "List the writer's own stories (title, status, format, genre, logline, tagline and their materials with Public or Gated). "
            .'Give storyId for one story in full (concept, why now, references).';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'properties' => [
            'storyId' => ['type' => 'string', 'description' => 'One story, in full'],
        ]];
    }

    public function rules(): array
    {
        return ['storyId' => ['sometimes', 'nullable', 'string', 'max:36']];
    }

    public function risk(): ToolRisk
    {
        return ToolRisk::Read;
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
        return null;
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        return [];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $writer = $this->content->writer($context) ?? throw new ToolFailed('forbidden');
        $locale = $this->content->locale($context);
        $id = $arguments['storyId'] ?? null;
        if (is_string($id) && $id !== '') {
            $story = $this->content->ownStory($writer, $id) ?? throw new ToolFailed('not_found');

            return ['story' => $this->story($story, $locale, true)];
        }
        $stories = Story::query()->where('writer_id', $writer->id)->orderByDesc('updated_at')->orderByDesc('id')->limit(50)->get();

        return ['stories' => array_values($stories->map(function (Story $s) use ($writer, $locale) {
            $s->setRelation('writer', $writer);

            return $this->story($s, $locale, false);
        })->all())];
    }

    /** @return array<string, mixed> */
    private function story(Story $story, string $locale, bool $full): array
    {
        $names = $this->content->names($story, $locale);
        $materials = StoryDocument::query()->where('story_id', $story->id)->orderBy('position')->get();

        return [
            'id' => $story->id,
            'title' => $story->title,
            'status' => $story->status->value,
            'editable' => ManageStories::editable($story),
            'format' => $names['format'],
            'genre' => $names['genre'],
            'language' => $story->language,
            'productionStage' => $story->production_stage->value,
            'logline' => $story->logline,
            'tagline' => $story->tagline,
        ] + ($full ? ['concept' => $story->concept, 'whyNow' => $story->why_now, 'references' => $story->references_text] : []) + [
            'materials' => array_values($materials->map(fn (StoryDocument $d) => [
                'id' => $d->id, 'name' => $d->name, 'kind' => $d->kind->value, 'visibility' => $d->visibility->value,
            ])->all()),
        ];
    }
}
