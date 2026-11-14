<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| One row per provider call (P1-06, D9; scope C: a company conversation, billed to the company). Tokens by kind, because each kind has
| its own price, and the cost in USD micros (Q6), rounded up. user_id is who asked; it becomes
| null when that person is erased, so the totals stay right (D14).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_usage_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->foreignUuid('user_id')->nullable()->constrained('users');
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

            $table->index(['company_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_usage_events');
    }
};
