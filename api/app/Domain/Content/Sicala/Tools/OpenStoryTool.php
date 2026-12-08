<?php

namespace App\Domain\Content\Sicala\Tools;

use App\Domain\Content\Services\Discover;
use App\Domain\Content\Sicala\ContentTools;
use App\Domain\Content\Sicala\GatedByContent;
use App\Domain\Sicala\Services\GatedTool;
use App\Domain\Sicala\Services\OpensPage;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Sicala\Services\ToolRisk;
use Illuminate\Support\Str;

/**
 * A button to a published story's page in the producer's Content, or to Discover (P4 run 3, P12).
 * Company door, internal people only. Read only.
 */
final class OpenStoryTool implements GatedTool, OpensPage, Tool
{
    use GatedByContent;

    public function __construct(private readonly ContentTools $content, private readonly Discover $discover) {}

    public function name(): string
    {
        return 'content_open_story';
    }

    public function description(): string
    {
        return "Offer a button that opens a published story's page (give storyId), or Discover without one. The button opens nothing until the person presses it.";
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'properties' => ['storyId' => ['type' => 'string']]];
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
        $id = $arguments['storyId'] ?? null;
        if (! is_string($id) || $id === '') {
            return ['route' => 'content', 'params' => [], 'label' => (string) __('content.pages.discover', [], $this->content->locale($context))];
        }
        $story = Str::isUuid($id) ? $this->discover->find(strtolower($id)) : null;
        if ($story === null) {
            throw new ToolFailed('not_found');
        }

        return ['route' => 'content-story', 'params' => ['storyId' => $story->id], 'label' => $story->title];
    }

    public function link(array $result): ?array
    {
        $route = $result['route'] ?? null;
        $params = $result['params'] ?? null;
        $label = $result['label'] ?? null;
        if (! is_string($route) || ! in_array($route, ['content', 'content-story'], true) || ! is_array($params) || ! is_string($label)) {
            return null;
        }

        return ['route' => $route, 'params' => array_filter($params, fn ($v, $k) => is_string($k) && is_string($v), ARRAY_FILTER_USE_BOTH), 'label' => $label];
    }
}
