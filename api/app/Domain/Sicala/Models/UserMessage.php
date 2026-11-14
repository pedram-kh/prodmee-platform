<?php

namespace App\Domain\Sicala\Models;

/**
 * @property string $user_id
 */
class UserMessage extends Message
{
    protected $table = 'user_ai_messages';

    protected $fillable = ['user_id', 'conversation_id', 'role', 'content', 'model', 'stop_reason'];
}
