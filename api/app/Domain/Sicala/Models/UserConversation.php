<?php

namespace App\Domain\Sicala\Models;

/**
 * A personal conversation (scope U), with no company.
 */
class UserConversation extends Conversation
{
    protected $table = 'user_ai_conversations';

    public static function messageClass(): string
    {
        return UserMessage::class;
    }

    public static function toolRunClass(): string
    {
        return UserToolRun::class;
    }
}
