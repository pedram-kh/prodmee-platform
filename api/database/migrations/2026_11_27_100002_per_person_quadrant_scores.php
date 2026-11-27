<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| P3 walk, Part 2 (Pedram's ruling D1–D7): each person's own quadrant score and note. One row per
| (pipeline, quadrant, person); an erased person's row stays as "Deleted user" (user_id null), as a
| vote. `greenlight_quadrants` (one shared score and note per quadrant) is dropped: nothing else refers
| to it. No row is written; dropping the table discards the shared scores a dev database already holds
| (they are entered again). down() recreates it empty.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('greenlight_quadrant_scores', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('greenlight_id');
            $table->string('quadrant', 16);
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('score', 8)->nullable();
            $table->text('note')->nullable();
            $table->timestampsTz();

            $table->unique(['greenlight_id', 'quadrant', 'user_id']);
            $table->index(['company_id', 'greenlight_id']);
            $table->foreign(['company_id', 'greenlight_id'], 'greenlight_quadrant_scores_greenlight_fk')
                ->references(['company_id', 'id'])->on('greenlights')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE greenlight_quadrant_scores ADD CONSTRAINT greenlight_quadrant_scores_quadrant_check CHECK (quadrant IN ('creative', 'finance', 'production', 'business'))");
        DB::statement("ALTER TABLE greenlight_quadrant_scores ADD CONSTRAINT greenlight_quadrant_scores_score_check CHECK (score IS NULL OR score IN ('strong', 'ok', 'weak'))");
        DB::statement('ALTER TABLE greenlight_quadrant_scores ADD CONSTRAINT greenlight_quadrant_scores_note_length CHECK (note IS NULL OR char_length(note) <= 5000)');

        Schema::dropIfExists('greenlight_quadrants');
    }

    public function down(): void
    {
        Schema::create('greenlight_quadrants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('greenlight_id');
            $table->string('quadrant', 16);
            $table->string('score', 8)->nullable();
            $table->text('note')->nullable();
            $table->foreignUuid('scored_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['greenlight_id', 'quadrant']);
            $table->index(['company_id', 'greenlight_id']);
            $table->foreign(['company_id', 'greenlight_id'], 'greenlight_quadrants_greenlight_fk')
                ->references(['company_id', 'id'])->on('greenlights')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE greenlight_quadrants ADD CONSTRAINT greenlight_quadrants_quadrant_check CHECK (quadrant IN ('creative', 'finance', 'production', 'business'))");
        DB::statement("ALTER TABLE greenlight_quadrants ADD CONSTRAINT greenlight_quadrants_score_check CHECK (score IS NULL OR score IN ('strong', 'ok', 'weak'))");
        DB::statement('ALTER TABLE greenlight_quadrants ADD CONSTRAINT greenlight_quadrants_note_length CHECK (note IS NULL OR char_length(note) <= 5000)');
        Schema::dropIfExists('greenlight_quadrant_scores');
    }
};
