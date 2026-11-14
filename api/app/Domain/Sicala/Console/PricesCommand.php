<?php

namespace App\Domain\Sicala\Console;

use App\Domain\Sicala\Models\ModelPrice;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Loads the price table from config/prodmee/sicala.php (P1-06, D9). A data change, so a command with
 * --dry-run, never a migration (CLAUDE.md §5). Idempotent: a (model, valid_from) row that exists
 * with the same prices is left alone; one with different prices is refused (history is not
 * rewritten: a new price needs a new valid_from).
 */
final class PricesCommand extends Command
{
    protected $signature = 'sicala:prices {--dry-run : Show what would be written; write nothing}';

    protected $description = 'Load the Sícala model price table from config (USD micros per million tokens)';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        /** @var array{valid_from: string, currency: string, models: array<string, array<string, mixed>>} $config */
        $config = config('prodmee.sicala.prices');
        $validFrom = Carbon::parse($config['valid_from'], 'UTC');
        $created = 0;
        $same = 0;

        foreach ($config['models'] as $model => $prices) {
            $row = ['model' => $model, 'currency' => $config['currency'], 'valid_from' => $validFrom];
            foreach (ModelPrice::KINDS as $kind) {
                $row[$kind.'_per_mtok_micros'] = $prices[$kind];
                /** @var array<string, int>|null $long */
                $long = $prices['long'] ?? null;
                $row['long_'.$kind.'_per_mtok_micros'] = $long[$kind] ?? null;
            }
            $row['long_prompt_threshold'] = $prices['long_prompt_threshold'] ?? null;

            $existing = ModelPrice::query()->where('model', $model)->where('valid_from', $validFrom)->first();
            if ($existing !== null) {
                foreach ($row as $key => $value) {
                    if ($key !== 'valid_from' && $existing->{$key} !== $value) {
                        $this->error("{$model} from {$validFrom->toDateTimeString()} exists with different prices; add a new valid_from instead.");

                        return self::FAILURE;
                    }
                }
                $same++;

                continue;
            }
            $this->line(($dry ? 'would add ' : 'add ').$model.' from '.$validFrom->toDateTimeString());
            if (! $dry) {
                ModelPrice::query()->create($row);
            }
            $created++;
        }

        $this->info(($dry ? '[dry-run] ' : '')."sicala:prices: {$created} added, {$same} unchanged.");

        return self::SUCCESS;
    }
}
