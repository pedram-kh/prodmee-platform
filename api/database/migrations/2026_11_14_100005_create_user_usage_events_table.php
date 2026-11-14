<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| One row per provider call (P1-06, D9; scope U: a personal conversation, billed to the person). Tokens by kind, because each kind has
| its own price, and the cost in USD micros (Q6), rounded up. user_id is the owner (not null);
| the rows are deleted when that person is erased (D14).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_usage_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users');
            $table->string('feature', 32);
            $table->string('model', 64);
            $table->uuid('conversation_id')->nullable();
            $table->string('key_source', 16);
            foreach (['input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_5m_tokens', 'cache_write_1h_tokens'] as $column) {
                $table->integer($column)->default(0);
            }
            $table->bigInteger('cost_micros');
            $table->string('currency', 3);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_usage_events');
    }
};
