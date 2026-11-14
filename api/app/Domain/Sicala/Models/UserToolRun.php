<?php

namespace App\Domain\Sicala\Models;

/**
 * @property string $user_id
 */
class UserToolRun extends ToolRun
{
    protected $table = 'user_ai_tool_runs';

    protected $fillable = ['user_id', 'conversation_id', 'message_id', 'tool_use_id', 'tool', 'risk', 'arguments', 'status', 'reason', 'result', 'error_code', 'decided_by', 'decided_at', 'executed_at'];
}
