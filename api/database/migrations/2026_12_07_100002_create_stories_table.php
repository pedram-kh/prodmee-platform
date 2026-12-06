<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| P4 (run 1): a writer's story (03-DATA-MODEL §9). Scope P: the writer's own work, owned through
| `writer_id`. Format and genre are the Slate's fixed codes (P3); the production stage is one of the
| prototype's seven (N4691). `search` covers the public fields only (Clearance Q4): title, logline,
| tagline, format, genre and language; never the concept, never a material. Accents are folded by
| `content_fold` (an immutable SQL function, so the column can be generated; no extension needed;
| `create or replace`: `migrate:fresh` drops tables, not functions).
| Structure only.
*/
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION content_fold(text) RETURNS text
            LANGUAGE sql IMMUTABLE PARALLEL SAFE RETURNS NULL ON NULL INPUT
            AS $$ SELECT translate(lower($1), 'áàâäãåéèêëíìîïóòôöõúùûüñçý', 'aaaaaaeeeeiiiiooooouuuuncy') $$
            SQL);

        Schema::create('stories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('writer_id')->constrained('writer_profiles')->restrictOnDelete();
            $table->string('title', 200);
            $table->string('format', 24);
            $table->string('genre', 24)->nullable();
            $table->string('language', 8);
            $table->string('logline', 500);
            $table->string('tagline', 200)->nullable();
            $table->text('concept')->nullable();
            $table->text('why_now')->nullable();
            $table->string('references_text', 500)->nullable();
            $table->string('production_stage', 16)->default('concept');
            $table->string('status', 16)->default('draft');
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->foreignUuid('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('withdraw_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['writer_id', 'created_at']);
            $table->index(['status', 'published_at']);
        });

        $formats = "'series', 'film', 'vertical', 'reality', 'docuseries', 'docufollow', 'documentary', 'other'";
        DB::statement("ALTER TABLE stories ADD CONSTRAINT stories_format_check CHECK (format IN ($formats))");
        DB::statement("ALTER TABLE stories ADD CONSTRAINT stories_stage_check CHECK (production_stage IN ('concept', 'script', 'packaged', 'proof', 'pilot', 'partial', 'completed'))");
        DB::statement("ALTER TABLE stories ADD CONSTRAINT stories_status_check CHECK (status IN ('draft', 'available', 'negotiating', 'optioned', 'withdrawn'))");
        DB::statement("ALTER TABLE stories ADD CONSTRAINT stories_published_check CHECK (status = 'draft' OR published_at IS NOT NULL)");
        DB::statement('ALTER TABLE stories ADD CONSTRAINT stories_concept_length CHECK (char_length(concept) <= 5000)');
        DB::statement('ALTER TABLE stories ADD CONSTRAINT stories_why_now_length CHECK (char_length(why_now) <= 2000)');
        DB::statement(<<<'SQL'
            ALTER TABLE stories ADD COLUMN search tsvector GENERATED ALWAYS AS (
                to_tsvector('simple'::regconfig, content_fold(
                    coalesce(title, '') || ' ' || coalesce(logline, '') || ' ' || coalesce(tagline, '') || ' '
                    || replace(format, '_', ' ') || ' ' || replace(coalesce(genre, ''), '_', ' ') || ' ' || language
                ))
            ) STORED
            SQL);
        DB::statement('CREATE INDEX stories_search_index ON stories USING gin (search)');
    }

    public function down(): void
    {
        Schema::dropIfExists('stories');
        DB::statement('DROP FUNCTION IF EXISTS content_fold(text)');
    }
};
