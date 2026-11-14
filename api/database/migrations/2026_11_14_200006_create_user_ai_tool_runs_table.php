<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Every tool call Sícala makes or proposes, owned by a person (scope U) (P1-06, D4, C1). arguments are frozen when
| the call is made: confirm runs exactly these. status: proposed, confirmed, executed, rejected,
| failed; reason: superseded, expired, policy, invalid, error.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_ai_tool_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users');
            $table->foreignUuid('conversation_id')->constrained('user_ai_conversations');
            $table->foreignUuid('message_id')->constrained('user_ai_messages');
            $table->string('tool_use_id', 64);
            $table->string('tool', 48);
            $table->string('risk', 8);
            $table->jsonb('arguments');
            $table->string('status', 16);
            $table->string('reason', 16)->nullable();
            $table->jsonb('result')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->timestamps();

            $table->unique(['conversation_id', 'tool_use_id']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_ai_tool_runs');
    }
};
