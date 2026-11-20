<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Slate\Actions\ManageSales;
use App\Domain\Slate\Services\Sales;
use App\Domain\Slate\Sicala\SlateTools;

/**
 * Add a buyer (a platform, broadcaster or distributor) to the company's Sales (P2-06 C-S7): the
 * same rules as POST /sales/buyers (BuyerRequest), Sales' own rule (the company's people, never a
 * partner or an external; D-C2), the same action. The card lists what will be saved (C6).
 */
final class AddBuyerTool extends SlateWriteTool
{
    public function __construct(private readonly Sales $sales, private readonly ManageSales $manage) {}

    public function name(): string
    {
        return 'add_buyer';
    }

    public function description(): string
    {
        return 'Propose adding a buyer (a platform, broadcaster or distributor) to the company\'s Sales: platform (its name), and optionally contact, contactRole, territory and notes. The person sees it and must confirm.';
    }

    public function schema(): array
    {
        $text = fn (string $d) => ['type' => 'string', 'description' => $d];

        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['platform'], 'properties' => [
            'platform' => $text('The buyer\'s name'), 'contact' => $text('A person there'), 'contactRole' => $text('Their role'),
            'territory' => $text('Territory'), 'notes' => $text('Notes'),
        ]];
    }

    public function rules(): array
    {
        return [
            'platform' => ['required', 'string', 'max:120', 'regex:/\S/'],
            'contact' => ['sometimes', 'nullable', 'string', 'max:120'],
            'contactRole' => ['sometimes', 'nullable', 'string', 'max:120'],
            'territory' => ['sometimes', 'nullable', 'string', 'max:120'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        if (! $this->sales->allowed()) {
            return 'forbidden';
        }

        return $this->sales->buyerNamed(is_string($arguments['platform'] ?? null) ? $arguments['platform'] : '') !== null ? 'buyer_exists' : null;
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        return array_filter(['platform' => self::str($arguments['platform'] ?? null), 'contact' => self::str($arguments['contact'] ?? null), 'contactRole' => self::str($arguments['contactRole'] ?? null), 'territory' => self::str($arguments['territory'] ?? null), 'notes' => self::str($arguments['notes'] ?? null)], fn (string $v) => $v !== '');
    }

    public function run(array $arguments, ToolContext $context): array
    {
        /** @var array{platform: string, contact?: string|null, contactRole?: string|null, territory?: string|null, notes?: string|null} $fields */
        $fields = array_intersect_key($arguments, array_flip(['platform', 'contact', 'contactRole', 'territory', 'notes']));
        $buyer = app(SlateTools::class)->guard(fn () => $this->manage->createBuyer($fields, $context->userId));

        return ['buyerId' => $buyer->id, 'platform' => $buyer->platform];
    }

    private static function str(mixed $v): string
    {
        return is_string($v) ? trim($v) : '';
    }
}
