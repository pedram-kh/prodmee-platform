<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Price per model, history kept (P1-06, D9; scope P). USD micros per million tokens (Q6). The long_*
| prices apply to a whole call whose prompt is over long_prompt_threshold tokens (Haiku 5.5 over
| 100K). Rows are loaded by `sicala:prices`, never by a migration.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_model_prices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('model', 64);
            $table->string('currency', 3);
            foreach (['input', 'output', 'cache_read', 'cache_write_5m', 'cache_write_1h'] as $kind) {
                $table->bigInteger($kind.'_per_mtok_micros');
            }
            $table->integer('long_prompt_threshold')->nullable();
            foreach (['input', 'output', 'cache_read', 'cache_write_5m', 'cache_write_1h'] as $kind) {
                $table->bigInteger('long_'.$kind.'_per_mtok_micros')->nullable();
            }
            $table->timestamp('valid_from');
            $table->timestamps();

            $table->unique(['model', 'valid_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_model_prices');
    }
};
