<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| P4 (run 1): a story's materials (03-DATA-MODEL §9). Scope P (the writer's, through the story). Each
| names one of the writer's own files (`user_files`, collection `story_document`); a producer reaches
| a gated one only through tenancy X13. Structure only.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('story_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('story_id')->constrained('stories')->cascadeOnDelete();
            $table->foreignUuid('file_id')->unique()->constrained('user_files')->restrictOnDelete();
            $table->string('kind', 16);
            $table->string('name', 120);
            $table->string('visibility', 8)->default('gated');
            $table->integer('position')->default(0);
            $table->timestamps();

            $table->index(['story_id', 'position']);
        });

        DB::statement("ALTER TABLE story_documents ADD CONSTRAINT story_documents_kind_check CHECK (kind IN ('one_pager', 'deck', 'bible', 'script', 'treatment', 'sample', 'video', 'other'))");
        DB::statement("ALTER TABLE story_documents ADD CONSTRAINT story_documents_visibility_check CHECK (visibility IN ('public', 'gated'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('story_documents');
    }
};
