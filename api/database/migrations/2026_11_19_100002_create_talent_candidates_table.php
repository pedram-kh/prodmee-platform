<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| A project's talent shortlist (P2-05, QB1 = B, QB12 = B, DB-14): directors, cast and producers being
| approached, each with a status picked from a menu. `source` is `person`, or `ai` for a suggestion
| (P2-06 C8 writes it; nothing does yet). A partner with edit adds through setter S7
| (`added_as_company_id`). Names are people outside the platform (pii-map, D-B5). Removal is soft.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('talent_candidates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('project_id');
            $table->string('category', 16);
            $table->string('name', 160);
            $table->string('role', 120)->nullable();
            $table->string('status', 16)->default('potential');
            $table->text('note')->nullable();
            $table->string('source', 8)->default('person');
            $table->integer('position');
            $table->foreignUuid('added_as_company_id')->nullable()->constrained('companies');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'project_id', 'category', 'position']);
            $table->foreign(['company_id', 'project_id'], 'talent_candidates_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE talent_candidates ADD CONSTRAINT talent_candidates_category_check CHECK (category IN ('director', 'cast', 'producer'))");
        DB::statement("ALTER TABLE talent_candidates ADD CONSTRAINT talent_candidates_status_check CHECK (status IN ('potential', 'contacted', 'interested', 'attached', 'passed'))");
        DB::statement("ALTER TABLE talent_candidates ADD CONSTRAINT talent_candidates_source_check CHECK (source IN ('person', 'ai'))");
        DB::statement('ALTER TABLE talent_candidates ADD CONSTRAINT talent_candidates_note_length CHECK (note IS NULL OR char_length(note) <= 2000)');
        DB::statement('ALTER TABLE talent_candidates ADD CONSTRAINT talent_candidates_not_self CHECK (added_as_company_id IS NULL OR added_as_company_id <> company_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('talent_candidates');
    }
};
