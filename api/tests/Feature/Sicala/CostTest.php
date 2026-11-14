<?php

use App\Domain\Sicala\Models\ModelPrice;
use App\Domain\Sicala\Provider\TokenUsage;
use App\Domain\Sicala\Usage\CostCalculator;
use Illuminate\Testing\PendingCommand;

use function Pest\Laravel\artisan;

/*
| P1-06 S1 (D9, Q6): cost in USD micros, five token kinds, each rounded up; the price table is
| loaded by a command, never a migration.
*/

/** @param  array<string, mixed>  $options */
function sicalaPrices(array $options = []): PendingCommand
{
    $pending = artisan('sicala:prices', $options);
    assert($pending instanceof PendingCommand);

    return $pending;
}

test('cost is the sum of five token kinds at the model\'s price valid at the call, each rounded up, in USD micros', function () {
    sicalaPrices()->assertSuccessful();
    $cost = app(CostCalculator::class);

    // Sonnet 5.5: input 2, output 10, cache read 0.10, cache write 5m 2.50, 1h 4.00 USD per million.
    $usage = new TokenUsage(inputTokens: 1_000_000, outputTokens: 100_000, cacheReadTokens: 50_000, cacheWrite5mTokens: 10_000, cacheWrite1hTokens: 1_000);
    // 2,000,000 + 1,000,000 + 5,000 + 25,000 + 4,000
    expect($cost->micros('claude-sonnet-5-5', $usage))->toBe(3_034_000);

    // One output token on Haiku 5.5 costs 0.5 micro: rounded up to 1, never down to 0.
    expect($cost->micros('claude-haiku-5-5', new TokenUsage(outputTokens: 1)))->toBe(1);
    // Each kind is rounded separately: 1 input (0.1) + 1 output (0.5) = 1 + 1.
    expect($cost->micros('claude-haiku-5-5', new TokenUsage(inputTokens: 1, outputTokens: 1)))->toBe(2);

    // A newer price applies from its date; history keeps the old one.
    ModelPrice::query()->create(array_merge(
        ModelPrice::query()->where('model', 'claude-sonnet-5-5')->firstOrFail()->only(array_merge(['model', 'currency', 'long_prompt_threshold'], array_map(fn ($k) => $k.'_per_mtok_micros', ModelPrice::KINDS))),
        ['input_per_mtok_micros' => 3_000_000, 'valid_from' => now()->addDay()],
    ));
    expect($cost->micros('claude-sonnet-5-5', new TokenUsage(inputTokens: 1_000_000)))->toBe(2_000_000)
        ->and($cost->micros('claude-sonnet-5-5', new TokenUsage(inputTokens: 1_000_000), now()->addDays(2)))->toBe(3_000_000);
});

test('haiku 5.5 prompts over 100K tokens use the long-prompt prices for the whole call', function () {
    sicalaPrices()->assertSuccessful();
    $cost = app(CostCalculator::class);

    // 100,000 prompt tokens: the normal prices (0.10 in, 0.50 out).
    expect($cost->micros('claude-haiku-5-5', new TokenUsage(inputTokens: 100_000, outputTokens: 1_000)))->toBe(10_000 + 500);
    // 100,001 (cached tokens count toward the length): every kind at the long prices (0.50, 2.50, 0.05).
    expect($cost->micros('claude-haiku-5-5', new TokenUsage(inputTokens: 1, outputTokens: 1_000, cacheReadTokens: 100_000)))->toBe(1 + 2_500 + 5_000);
});

test('sicala:prices loads the price table, --dry-run writes nothing, and a second run changes nothing', function () {
    sicalaPrices(['--dry-run' => true])->expectsOutputToContain('[dry-run] sicala:prices: 3 added, 0 unchanged.')->assertSuccessful();
    expect(ModelPrice::query()->count())->toBe(0);

    sicalaPrices()->expectsOutputToContain('sicala:prices: 3 added, 0 unchanged.')->assertSuccessful();
    sicalaPrices()->expectsOutputToContain('sicala:prices: 0 added, 3 unchanged.')->assertSuccessful();
    expect(ModelPrice::query()->count())->toBe(3);

    // Rewriting history is refused: a changed price needs a new valid_from.
    config(['prodmee.sicala.prices.models.claude-opus-5-5.input' => 9_000_000]);
    sicalaPrices()->assertFailed();
    expect(ModelPrice::query()->where('model', 'claude-opus-5-5')->value('input_per_mtok_micros'))->toBe(4_000_000);
});

test('an unpriced model is an error, never a free call', function () {
    expect(fn () => app(CostCalculator::class)->micros('claude-unknown', new TokenUsage(inputTokens: 1)))->toThrow(RuntimeException::class);
});
