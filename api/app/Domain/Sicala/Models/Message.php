<?php

namespace App\Domain\Sicala\Models;

use App\Domain\Sicala\Enums\MessageRole;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A message of a conversation (P1-06, D7): its blocks exactly as sent or received (wire format).
 *
 * @property string $id
 * @property string $conversation_id
 * @property MessageRole $role
 * @property list<array<string, mixed>> $content
 * @property string|null $model
 * @property string|null $stop_reason
 * @property Carbon $created_at
 */
abstract class Message extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['conversation_id', 'role', 'content', 'model', 'stop_reason'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['role' => MessageRole::class, 'content' => 'array'];
    }

    /**
     * The message as sent to the model.
     *
     * @return array{role: string, content: list<array<string, mixed>>}
     */
    public function wire(): array
    {
        return ['role' => $this->role->wire(), 'content' => $this->content];
    }
}
