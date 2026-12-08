<?php

namespace App\Domain\Content\Sicala\Tools;

use App\Domain\Content\Actions\RequestAccess;
use App\Domain\Content\Models\Story;
use App\Domain\Content\Services\Discover;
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
 * Propose asking a writer for a story's gated materials (P4 run 3, P12). The card carries the
 * confidentiality note: confirming it is the person ticking it, as on the story's page. Runs through
 * the page's own action (RequestAccess) in the current company. Company door, internal people only.
 */
final class RequestAccessTool implements GatedTool, Tool
{
    use GatedByContent;

    public function __construct(private readonly ContentTools $content, private readonly Discover $discover, private readonly RequestAccess $request) {}

    public function name(): string
    {
        return 'content_request_access';
    }

    public function description(): string
    {
        return "Propose asking the writer for a published story's gated materials, for your company. The person must confirm, accepting the confidentiality note.";
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['storyId'], 'properties' => ['storyId' => ['type' => 'string']]];
    }

    public function rules(): array
    {
        return ['storyId' => ['required', 'string', 'max:36']];
    }

    public function risk(): ToolRisk
    {
        return ToolRisk::Write;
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
        if (! $this->content->internal($context)) {
            return 'forbidden';
        }

        return $this->story($arguments) === null ? 'not_found' : null;
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $story = $this->story($arguments);
        if ($story === null) {
            return [];
        }
        $locale = $this->content->locale($context);

        return ['story' => $story->title, 'writer' => $story->writer->pen_name, 'confidentiality' => (string) __('content.sicala.confidentiality', [], $locale)];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        if (! $this->content->internal($context) || $context->companyId === null) {
            throw new ToolFailed('forbidden');
        }
        $story = $this->story($arguments) ?? throw new ToolFailed('not_found');
        try {
            $made = ($this->request)($story, $context->companyId, $context->userId);
        } catch (ApiError $e) {
            throw new ToolFailed($e->errorCode);
        }

        return ['requested' => true, 'storyId' => $story->id, 'status' => $made->status->value];
    }

    /** @param  array<string, mixed>  $arguments */
    private function story(array $arguments): ?Story
    {
        $id = $arguments['storyId'] ?? null;

        return is_string($id) && Str::isUuid($id) ? $this->discover->find(strtolower($id)) : null;
    }
}
