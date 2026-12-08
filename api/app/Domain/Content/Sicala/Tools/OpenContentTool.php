<?php

namespace App\Domain\Content\Sicala\Tools;

use App\Domain\Content\Enums\OfferStatus;
use App\Domain\Content\Services\WriterOffers;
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
 * A button to a page of the writer's door (P4 run 3, P12; the prototype's open_story, open_offers,
 * open_offer and prefill_counter): one of the writer's stories, the offers, or an offer, optionally
 * with the counter form filled with a note and one term (only while the offer awaits the writer).
 * Nothing is sent: the writer reviews and sends the counter on the page. Read only, Content door only.
 */
final class OpenContentTool implements GatedTool, OpensPage, Tool
{
    use GatedByContent;

    public const PAGES = ['story' => 'write-story', 'offers' => 'write-offers', 'offer' => 'write-offer'];

    public function __construct(private readonly ContentTools $content, private readonly WriterOffers $offers) {}

    public function name(): string
    {
        return 'content_open';
    }

    public function description(): string
    {
        return 'Offer the writer a button that opens a page: page "story" (give storyId), "offers" (all offers) or "offer" (give offerId). '
            .'For an offer awaiting the writer, counterNote and optionally counterTermLabel and counterTermValue open it with the counter form filled for the writer to review and send.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['page'], 'properties' => [
            'page' => ['type' => 'string', 'enum' => array_keys(self::PAGES)],
            'storyId' => ['type' => 'string'],
            'offerId' => ['type' => 'string'],
            'counterNote' => ['type' => 'string', 'maxLength' => 500],
            'counterTermLabel' => ['type' => 'string', 'maxLength' => 60],
            'counterTermValue' => ['type' => 'string', 'maxLength' => 120],
        ]];
    }

    public function rules(): array
    {
        return [
            'page' => ['required', 'string', 'in:'.implode(',', array_keys(self::PAGES))],
            'storyId' => ['required_if:page,story', 'nullable', 'string', 'max:36'],
            'offerId' => ['required_if:page,offer', 'nullable', 'string', 'max:36'],
            'counterNote' => ['sometimes', 'nullable', 'string', 'max:500'],
            'counterTermLabel' => ['sometimes', 'nullable', 'string', 'max:60', 'required_with:counterTermValue'],
            'counterTermValue' => ['sometimes', 'nullable', 'string', 'max:120', 'required_with:counterTermLabel'],
        ];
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
        $page = is_string($arguments['page'] ?? null) ? $arguments['page'] : '';
        if ($page === 'story') {
            $story = $this->content->ownStory($writer, $arguments['storyId'] ?? null) ?? throw new ToolFailed('not_found');

            return ['route' => self::PAGES['story'], 'params' => ['storyId' => $story->id], 'label' => $story->title];
        }
        if ($page === 'offers') {
            return ['route' => self::PAGES['offers'], 'params' => [], 'label' => (string) __('content.pages.offers', [], $locale)];
        }
        $id = $arguments['offerId'] ?? null;
        $offer = is_string($id) && Str::isUuid($id) ? $this->offers->find($writer, strtolower($id)) : null;
        if ($offer === null) {
            throw new ToolFailed('not_found');
        }
        $params = ['offerId' => $offer->id];
        $counter = false;
        foreach (['counterNote' => 'note', 'counterTermLabel' => 'termLabel', 'counterTermValue' => 'termValue'] as $arg => $param) {
            $value = $arguments[$arg] ?? null;
            if (is_string($value) && trim($value) !== '') {
                $params[$param] = trim($value);
                $counter = true;
            }
        }
        if ($counter) {
            if ($offer->status !== OfferStatus::AwaitingWriter) {
                throw new ToolFailed('offer_not_open');
            }
            $params['counter'] = '1';
        }
        $label = $offer->story->title.($counter ? ' · '.__('content.pages.counter', [], $locale) : '');

        return ['route' => self::PAGES['offer'], 'params' => $params, 'label' => $label];
    }

    public function link(array $result): ?array
    {
        $route = $result['route'] ?? null;
        $params = $result['params'] ?? null;
        $label = $result['label'] ?? null;
        if (! is_string($route) || ! in_array($route, self::PAGES, true) || ! is_array($params) || ! is_string($label)) {
            return null;
        }

        return ['route' => $route, 'params' => array_filter($params, fn ($v, $k) => is_string($k) && is_string($v), ARRAY_FILTER_USE_BOTH), 'label' => $label];
    }
}
