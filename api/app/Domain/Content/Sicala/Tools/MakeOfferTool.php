<?php

namespace App\Domain\Content\Sicala\Tools;

use App\Domain\Content\Actions\ManageOffers;
use App\Domain\Content\Enums\DealType;
use App\Domain\Content\Models\Story;
use App\Domain\Content\Services\Discover;
use App\Domain\Content\Sicala\ContentTools;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Sicala\Services\ToolRisk;
use App\Support\Api\ApiError;
use Illuminate\Support\Str;

/**
 * Propose an offer on a published story (P4 run 3, P12, Q6: a confirmed proposal, owners and admins
 * only). The same rules as the offer form (MakeOfferRequest: a deal type, exclusive or not, a window
 * of 1–36 months, 1–10 terms of text, a note) and the same action (ManageOffers::make), in the
 * current company. The terms are the person's own: Sícala must not invent them.
 */
final class MakeOfferTool implements Tool
{
    public function __construct(private readonly ContentTools $content, private readonly Discover $discover, private readonly ManageOffers $offers) {}

    public function name(): string
    {
        return 'content_make_offer';
    }

    public function description(): string
    {
        return 'Propose an offer from your company on a published story: dealType ('.implode(', ', DealType::values()).'), exclusive, termMonths (1-36), '
            .'terms (1-10 label and value pairs of text, as the person gave them) and an optional note. The person must confirm. Owners and admins only.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['storyId', 'dealType', 'exclusive', 'termMonths', 'terms'], 'properties' => [
            'storyId' => ['type' => 'string'],
            'dealType' => ['type' => 'string', 'enum' => DealType::values()],
            'exclusive' => ['type' => 'boolean'],
            'termMonths' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 36],
            'terms' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 10, 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['label', 'value'], 'properties' => [
                'label' => ['type' => 'string', 'maxLength' => 60],
                'value' => ['type' => 'string', 'maxLength' => 120],
            ]]],
            'note' => ['type' => 'string', 'maxLength' => 2000],
        ]];
    }

    public function rules(): array
    {
        return [
            'storyId' => ['required', 'string', 'max:36'],
            'dealType' => ['required', 'string', 'in:'.implode(',', DealType::values())],
            'exclusive' => ['required', 'boolean'],
            'termMonths' => ['required', 'integer', 'min:1', 'max:36'],
            'terms' => ['required', 'array', 'min:1', 'max:10'],
            'terms.*' => ['array:label,value'],
            'terms.*.label' => ['required', 'string', 'max:60'],
            'terms.*.value' => ['required', 'string', 'max:120'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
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
        return $this->content->dealMaker($context);
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        if (! $this->content->dealMaker($context)) {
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
        $lines = [
            'story' => $story->title,
            'writer' => $story->writer->pen_name,
            'dealType' => (string) __('content.deal_types.'.self::str($arguments['dealType'] ?? null), [], $locale),
            'exclusive' => (string) __(($arguments['exclusive'] ?? false) ? 'content.sicala.yes' : 'content.sicala.no', [], $locale),
            'termMonths' => (string) self::int($arguments['termMonths'] ?? null),
        ];
        foreach (self::terms($arguments) as $term) {
            $lines['terms.'.$term['label']] = $term['value'];
        }
        $note = is_string($arguments['note'] ?? null) ? trim($arguments['note']) : '';
        if ($note !== '') {
            $lines['note'] = $note;
        }

        return $lines;
    }

    public function run(array $arguments, ToolContext $context): array
    {
        if (! $this->content->dealMaker($context) || $context->companyId === null) {
            throw new ToolFailed('forbidden');
        }
        $story = $this->story($arguments) ?? throw new ToolFailed('not_found');
        $note = is_string($arguments['note'] ?? null) ? trim($arguments['note']) : '';
        try {
            $offer = $this->offers->make($story, $context->companyId, $context->userId, [
                'deal_type' => self::str($arguments['dealType'] ?? null),
                'exclusive' => (bool) ($arguments['exclusive'] ?? false),
                'term_months' => self::int($arguments['termMonths'] ?? null),
                'terms' => self::terms($arguments),
                'note' => $note === '' ? null : $note,
            ]);
        } catch (ApiError $e) {
            throw new ToolFailed($e->errorCode);
        }

        return ['made' => true, 'offerId' => $offer->id, 'status' => $offer->status->value];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return list<array{label: string, value: string}>
     */
    private static function terms(array $arguments): array
    {
        $out = [];
        foreach ((array) ($arguments['terms'] ?? []) as $t) {
            if (is_array($t) && is_string($t['label'] ?? null) && is_string($t['value'] ?? null)) {
                $out[] = ['label' => trim($t['label']), 'value' => trim($t['value'])];
            }
        }

        return $out;
    }

    private static function str(mixed $v): string
    {
        return is_string($v) ? $v : '';
    }

    private static function int(mixed $v): int
    {
        return is_int($v) ? $v : (is_numeric($v) ? (int) $v : 0);
    }

    /** @param  array<string, mixed>  $arguments */
    private function story(array $arguments): ?Story
    {
        $id = $arguments['storyId'] ?? null;

        return is_string($id) && Str::isUuid($id) ? $this->discover->find(strtolower($id)) : null;
    }
}
