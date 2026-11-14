<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| The messages of a Sícala conversation, owned by a company (scope C) (P1-06, D7). content holds the blocks exactly as
| sent to and received from the model (text, thinking with its signature, tool_use, tool_result),
| so the history can be sent back unchanged. role: user, assistant, context (the server-built
| per-turn context, a system message) or tool_results (the user turn carrying tool results).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_ai_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->foreignUuid('conversation_id')->constrained('company_ai_conversations');
            $table->string('role', 16);
            $table->jsonb('content');
            $table->string('model', 64)->nullable();
            $table->string('stop_reason', 32)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['company_id', 'conversation_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_ai_messages');
    }
};
