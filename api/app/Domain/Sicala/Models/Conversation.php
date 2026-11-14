<?php

namespace App\Domain\Sicala\Models;

use App\Domain\Sicala\Enums\ConversationStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * What company and personal conversations share (P1-06, D7; the C-or-P rule). user_id is the owner,
 * the only person who reads or continues it.
 *
 * @property string $id
 * @property string $user_id
 * @property string $door
 * @property string|null $title
 * @property string|null $title_source
 * @property ConversationStatus $status
 * @property Carbon|null $last_message_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 */
abstract class Conversation extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = ['user_id', 'door', 'title', 'title_source', 'status', 'last_message_at'];

    protected $attributes = ['status' => 'idle'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => ConversationStatus::class, 'last_message_at' => 'datetime'];
    }

    /** @return class-string<Message> */
    abstract public static function messageClass(): string;

    /** @return class-string<ToolRun> */
    abstract public static function toolRunClass(): string;
}
