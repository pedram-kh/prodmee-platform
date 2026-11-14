<?php

namespace App\Domain\Sicala\Usage;

use App\Domain\Sicala\Models\ModelPrice;
use App\Domain\Sicala\Provider\TokenUsage;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * The cost of one call in USD micros (P1-06, D9; Q6). Each of the five token kinds is priced at the
 * model's price valid at the call's time and rounded UP, so a cost is never under-counted. Integers
 * only. A prompt over the model's long-prompt threshold is billed at the long prices for the whole
 * call (Haiku 5.5 over 100K tokens).
 */
final class CostCalculator
{
    public function micros(string $model, TokenUsage $usage, ?Carbon $at = null): int
    {
        $price = ModelPrice::query()
            ->where('model', $model)
            ->where('valid_from', '<=', $at ?? now())
            ->orderByDesc('valid_from')
            ->first();
        if ($price === null) {
            // A call is never free by accident: an unpriced model is a configuration error.
            throw new RuntimeException("No price for model {$model}; run `php artisan sicala:prices`.");
        }

        $long = $price->long_prompt_threshold !== null && $usage->promptTokens() > $price->long_prompt_threshold;
        $tokens = [
            'input' => $usage->inputTokens,
            'output' => $usage->outputTokens,
            'cache_read' => $usage->cacheReadTokens,
            'cache_write_5m' => $usage->cacheWrite5mTokens,
            'cache_write_1h' => $usage->cacheWrite1hTokens,
        ];
        $total = 0;
        foreach ($tokens as $kind => $count) {
            $perMillion = $long ? $price->{'long_'.$kind.'_per_mtok_micros'} : $price->{$kind.'_per_mtok_micros'};
            $perMillion = is_int($perMillion) ? $perMillion : (int) $price->{$kind.'_per_mtok_micros'};
            // ceil(count × perMillion / 1,000,000) in integers.
            $total += intdiv($count * $perMillion + 999_999, 1_000_000);
        }

        return $total;
    }
}
