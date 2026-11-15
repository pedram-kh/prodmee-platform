<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Projects (P2-01, D2; 03-DATA-MODEL §6 with the plan's differences): scope C, soft-deleted
| (archived) and restored, never removed.
|
| - stage: only MoveProjectStage changes it after creation (D4); stage_changed_at orders a column
|   (P3 = A).
| - format and genre (C7, addendum A2): a built-in code OR a company option, never free text, never
|   another company's option (composite keys on company_id), never an option deleted while in use
|   (restrict). Exactly one format; at most one genre.
| - The lists in the check constraints equal config/prodmee/slate.php (SlateConfigTest).
| - (company_id, id) is unique so the child tables can refer to a project inside its company.
| Not built yet: cover_file_id (P2-03), story_id (phase 4).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->string('title', 200);
            $table->string('format', 20)->nullable();
            $table->uuid('format_option_id')->nullable();
            $table->string('genre', 20)->nullable();
            $table->uuid('genre_option_id')->nullable();
            $table->string('stage', 20)->default('idea');
            $table->timestamp('stage_changed_at');
            $table->string('origin', 10)->default('internal');
            $table->string('budget_tier', 10)->nullable();
            $table->string('language', 120)->nullable();
            $table->string('episodes', 120)->nullable();
            $table->string('territory', 120)->nullable();
            $table->string('logline', 600)->nullable();
            $table->string('tagline', 300)->nullable();
            $table->text('concept')->nullable();
            $table->text('why_now')->nullable();
            $table->text('references_text')->nullable();
            $table->text('participants')->nullable();
            $table->text('packaging')->nullable();
            $table->text('notes')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'deleted_at']);
            $table->index(['company_id', 'created_at']);

            $table->foreign(['company_id', 'format_option_id'], 'projects_format_option_fk')
                ->references(['company_id', 'id'])->on('company_project_formats')->restrictOnDelete();
            $table->foreign(['company_id', 'genre_option_id'], 'projects_genre_option_fk')
                ->references(['company_id', 'id'])->on('company_project_genres')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE projects ADD CONSTRAINT projects_stage_check CHECK (stage IN ('idea', 'development', 'packaging', 'financing', 'preproduction', 'production', 'postproduction', 'delivered'))");
        DB::statement("ALTER TABLE projects ADD CONSTRAINT projects_format_check CHECK (format IN ('series', 'film', 'vertical', 'reality', 'docuseries', 'docufollow', 'documentary', 'other'))");
        DB::statement("ALTER TABLE projects ADD CONSTRAINT projects_genre_check CHECK (genre IN ('action', 'adventure', 'animation', 'anthology', 'biopic', 'comedy', 'coming_of_age', 'crime', 'documentary', 'drama', 'family', 'fantasy', 'historical', 'horror', 'musical', 'mystery', 'romance', 'sci_fi', 'sports', 'suspense', 'thriller', 'war', 'western', 'other'))");
        DB::statement('ALTER TABLE projects ADD CONSTRAINT projects_one_format CHECK (num_nonnulls(format, format_option_id) = 1)');
        DB::statement('ALTER TABLE projects ADD CONSTRAINT projects_at_most_one_genre CHECK (num_nonnulls(genre, genre_option_id) <= 1)');
        DB::statement("ALTER TABLE projects ADD CONSTRAINT projects_origin_check CHECK (origin IN ('internal', 'external', 'content'))");
        DB::statement("ALTER TABLE projects ADD CONSTRAINT projects_budget_tier_check CHECK (budget_tier IN ('0_1m', '1_3m', '3_5m', '5_10m', '10_20m', '20m_plus'))");
        DB::statement('ALTER TABLE projects ADD CONSTRAINT projects_title_check CHECK (char_length(btrim(title)) > 0)');
        // The board: a company's live projects by stage, the most recently moved first (P3 = A).
        DB::statement('CREATE INDEX projects_board ON projects (company_id, stage, stage_changed_at DESC) WHERE deleted_at IS NULL');
        // The option keys, so "is this option in use" and the restrict check do not scan.
        DB::statement('CREATE INDEX projects_format_option ON projects (company_id, format_option_id) WHERE format_option_id IS NOT NULL');
        DB::statement('CREATE INDEX projects_genre_option ON projects (company_id, genre_option_id) WHERE genre_option_id IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
