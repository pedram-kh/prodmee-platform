<?php

namespace App\Domain\Sicala\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A model's prices from a date (P1-06, D9; scope P). USD micros per million tokens. Loaded by
 * `sicala:prices`; the price valid at a call's time is used, so history stays correct.
 *
 * @property string $id
 * @property string $model
 * @property string $currency
 * @property int $input_per_mtok_micros
 * @property int $output_per_mtok_micros
 * @property int $cache_read_per_mtok_micros
 * @property int $cache_write_5m_per_mtok_micros
 * @property int $cache_write_1h_per_mtok_micros
 * @property int|null $long_prompt_threshold
 * @property int|null $long_input_per_mtok_micros
 * @property int|null $long_output_per_mtok_micros
 * @property int|null $long_cache_read_per_mtok_micros
 * @property int|null $long_cache_write_5m_per_mtok_micros
 * @property int|null $long_cache_write_1h_per_mtok_micros
 * @property Carbon $valid_from
 */
class ModelPrice extends Model
{
    use HasUuids;

    protected $table = 'ai_model_prices';

    public const KINDS = ['input', 'output', 'cache_read', 'cache_write_5m', 'cache_write_1h'];

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['valid_from' => 'datetime'];
    }
}
