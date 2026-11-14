<?php

namespace App\Domain\Sicala\Enums;

/**
 * user and assistant are the conversation; context is the server-built per-turn context (sent as a
 * system message, C6); tool_results is the user turn that carries tool results back to the model.
 */
enum MessageRole: string
{
    case User = 'user';
    case Assistant = 'assistant';
    case Context = 'context';
    case ToolResults = 'tool_results';

    /** The role on the wire. */
    public function wire(): string
    {
        return match ($this) {
            self::Assistant => 'assistant',
            self::Context => 'system',
            self::User, self::ToolResults => 'user',
        };
    }
}
