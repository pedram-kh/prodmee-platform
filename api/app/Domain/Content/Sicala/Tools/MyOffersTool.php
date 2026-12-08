<?php

namespace App\Domain\Content\Sicala\Tools;

use App\Domain\Content\Http\Resources\OfferView;
use App\Domain\Content\Models\Offer;
use App\Domain\Content\Models\OfferMessage;
use App\Domain\Content\Services\OfferViews;
use App\Domain\Content\Services\WriterOffers;
use App\Domain\Content\Sicala\ContentTools;
use App\Domain\Content\Sicala\GatedByContent;
use App\Domain\Sicala\Services\GatedTool;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Sicala\Services\ToolRisk;
use Illuminate\Support\Str;

/**
 * The offers on the writer's own stories (P4 run 3, P12), read through tenancy X1 exactly as the
 * writer's offers page reads them: the offering company's name, the deal and its terms, whose turn it
 * is; with offerId, the thread (each step's side, kind, terms and note). Nothing else of a company.
 * Read only, Content door only.
 */
final class MyOffersTool implements GatedTool, Tool
{
    use GatedByContent;

    public function __construct(private readonly ContentTools $content, private readonly WriterOffers $offers, private readonly OfferViews $views) {}

    public function name(): string
    {
        return 'content_my_offers';
    }

    public function description(): string
    {
        return "List the offers on the writer's stories (optionally one story's): the company, deal type, exclusive, window in months, terms, status and whether the writer is to answer. "
            .'Give offerId for one offer with its whole negotiation thread. Use the actual terms; never invent any.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'properties' => [
            'storyId' => ['type' => 'string', 'description' => "One story's offers"],
            'offerId' => ['type' => 'string', 'description' => 'One offer, with its thread'],
        ]];
    }

    public function rules(): array
    {
        return ['storyId' => ['sometimes', 'nullable', 'string', 'max:36'], 'offerId' => ['sometimes', 'nullable', 'string', 'max:36']];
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
        $offerId = $arguments['offerId'] ?? null;
        if (is_string($offerId) && $offerId !== '') {
            $offer = Str::isUuid($offerId) ? $this->offers->find($writer, strtolower($offerId)) : null;
            if ($offer === null) {
                throw new ToolFailed('not_found');
            }
            $offer->story->setRelation('writer', $writer);
            $view = $this->views->room($offer, 'writer', $this->offers->thread($writer, $offer));

            return ['offer' => self::offer($view) + ['thread' => array_map(fn (array $t) => self::step($t['message']), $view->thread ?? [])]];
        }
        $storyId = $arguments['storyId'] ?? null;
        $list = $this->offers->list($writer, is_string($storyId) && Str::isUuid($storyId) ? strtolower($storyId) : null);
        $list->each(fn (Offer $o) => $o->story->setRelation('writer', $writer));

        return ['offers' => array_map(fn (OfferView $v) => self::offer($v), $this->views->list($list, 'writer'))];
    }

    /** @return array<string, mixed> */
    private static function offer(OfferView $v): array
    {
        $o = $v->offer;

        return [
            'id' => $o->id,
            'storyId' => $o->story_id,
            'storyTitle' => $v->storyTitle,
            'companyName' => $v->companyName,
            'dealType' => $o->deal_type->value,
            'exclusive' => (bool) $o->exclusive,
            'termMonths' => (int) $o->term_months,
            'terms' => $o->terms,
            'status' => $o->status->value,
            'frozenReason' => $o->frozen_reason?->value,
            'writerToAnswer' => $o->status->value === 'awaiting_writer',
        ];
    }

    /** @return array<string, mixed> */
    private static function step(OfferMessage $m): array
    {
        return ['side' => $m->side, 'kind' => $m->kind, 'terms' => $m->terms, 'note' => $m->note, 'at' => $m->created_at->toIso8601ZuluString()];
    }
}
