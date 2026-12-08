<?php

namespace App\Domain\Content\Sicala\Tools;

use App\Domain\Content\Models\Offer;
use App\Domain\Content\Models\Story;
use App\Domain\Content\Models\StoryAccessRequest;
use App\Domain\Content\Services\ContentLists;
use App\Domain\Content\Services\Discover;
use App\Domain\Content\Sicala\ContentTools;
use App\Domain\Content\Sicala\GatedByContent;
use App\Domain\Sicala\Services\GatedTool;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Sicala\Services\ToolRisk;

/**
 * Discover for Sícala (P4 run 3, P12; the prototype's producer search): published stories by their
 * public fields only (title, logline, tagline, format, genre, language; Q4), each with the current
 * company's own offer and access request on it. Never a material, its name or its content (Q6), never
 * the concept. Company door, internal people only. Read only.
 */
final class SearchStoriesTool implements GatedTool, Tool
{
    use GatedByContent;

    public function __construct(private readonly ContentTools $content, private readonly Discover $discover, private readonly ContentLists $lists) {}

    public function name(): string
    {
        return 'content_search_stories';
    }

    public function description(): string
    {
        return 'Search the stories writers published on Prodmee Content, by words in their public fields (title, logline, tagline, format, genre, language) and optional format and genre codes. '
            .'Each result has your company\'s own offer and access request on it, if any. Gated materials are never readable here.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'properties' => [
            'query' => ['type' => 'string', 'maxLength' => 200],
            'format' => ['type' => 'string', 'description' => 'A format code: '.implode(', ', $this->lists->codes('format'))],
            'genre' => ['type' => 'string', 'description' => 'A genre code: '.implode(', ', $this->lists->codes('genre'))],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20],
        ]];
    }

    public function rules(): array
    {
        return [
            'query' => ['sometimes', 'nullable', 'string', 'max:200'],
            'format' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', $this->lists->codes('format'))],
            'genre' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', $this->lists->codes('genre'))],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:20'],
        ];
    }

    public function risk(): ToolRisk
    {
        return ToolRisk::Read;
    }

    public function doors(): array
    {
        return ['company'];
    }

    public function allowed(ToolContext $context): bool
    {
        return $this->content->internal($context);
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
        if (! $this->content->internal($context)) {
            throw new ToolFailed('forbidden');
        }
        $locale = $this->content->locale($context);
        $limit = is_int($arguments['limit'] ?? null) ? $arguments['limit'] : 10;
        $stories = $this->discover->search([
            'q' => is_string($arguments['query'] ?? null) ? $arguments['query'] : null,
            'format' => is_string($arguments['format'] ?? null) ? $arguments['format'] : null,
            'genre' => is_string($arguments['genre'] ?? null) ? $arguments['genre'] : null,
        ])->limit($limit)->get();
        $ids = $stories->pluck('id')->all();
        // The current company's own rows only (scope C).
        $offers = Offer::query()->whereIn('story_id', $ids)->orderByDesc('updated_at')->get()->groupBy('story_id');
        $requests = StoryAccessRequest::query()->whereIn('story_id', $ids)->orderByDesc('created_at')->get()->groupBy('story_id');

        return ['stories' => array_values($stories->map(function (Story $s) use ($locale, $offers, $requests): array {
            $names = $this->content->names($s, $locale);
            $offer = $offers->get($s->id)?->first();
            $request = $requests->get($s->id)?->first();

            return [
                'id' => $s->id,
                'title' => $s->title,
                'penName' => $s->writer->pen_name,
                'logline' => $s->logline,
                'tagline' => $s->tagline,
                'format' => $names['format'],
                'genre' => $names['genre'],
                'language' => $s->language,
                'productionStage' => $s->production_stage->value,
                'status' => $s->status->value,
                'myOffer' => $offer instanceof Offer ? ['id' => $offer->id, 'status' => $offer->status->value, 'dealType' => $offer->deal_type->value] : null,
                'myAccessRequest' => $request instanceof StoryAccessRequest ? $request->status->value : null,
            ];
        })->all())];
    }
}
