<?php

namespace App\Domain\Sicala\Models;

use App\Domain\Sicala\Enums\ToolRunStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A tool call Sícala made or proposed (P1-06, D4, C1). arguments are frozen when the call is made.
 *
 * @property string $id
 * @property string $conversation_id
 * @property string $message_id
 * @property string $tool_use_id
 * @property string $tool
 * @property string $risk
 * @property array<string, mixed> $arguments
 * @property ToolRunStatus $status
 * @property string|null $reason
 * @property array<string, mixed>|null $result
 * @property array<string, string>|null $summary the card as proposed (P2-06, C6); null before P2-06
 * @property string|null $error_code
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon|null $executed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
abstract class ToolRun extends Model
{
    use HasUuids;

    protected $fillable = ['conversation_id', 'message_id', 'tool_use_id', 'tool', 'risk', 'arguments', 'summary', 'status', 'reason', 'result', 'error_code', 'decided_by', 'decided_at', 'executed_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['arguments' => 'array', 'summary' => 'array', 'result' => 'array', 'status' => ToolRunStatus::class, 'decided_at' => 'datetime', 'executed_at' => 'datetime'];
    }
}
