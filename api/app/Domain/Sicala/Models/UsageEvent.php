<?php

namespace App\Domain\Sicala\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What company_usage_events and user_usage_events share (P1-06, D9; the C-or-P rule): one row per
 * provider call, tokens by kind and the cost in USD micros, rounded up.
 *
 * @property string $id
 * @property string|null $user_id
 * @property string $feature
 * @property string $model
 * @property string|null $conversation_id
 * @property string $key_source
 * @property int $input_tokens
 * @property int $output_tokens
 * @property int $cache_read_tokens
 * @property int $cache_write_5m_tokens
 * @property int $cache_write_1h_tokens
 * @property int $cost_micros
 * @property string $currency
 * @property Carbon $created_at
 */
abstract class UsageEvent extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'feature', 'model', 'conversation_id', 'key_source', 'input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_5m_tokens', 'cache_write_1h_tokens', 'cost_micros', 'currency'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['input_tokens' => 'integer', 'output_tokens' => 'integer', 'cache_read_tokens' => 'integer', 'cache_write_5m_tokens' => 'integer', 'cache_write_1h_tokens' => 'integer', 'cost_micros' => 'integer'];
    }
}
