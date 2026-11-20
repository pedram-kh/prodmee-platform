<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| P2-06 C-S5 (D-C3, QC1 = A, QC2 = B, DC-4; tenancy.md P2-06): files dropped into a company Sícala
| conversation. They are `company_files` of the new collection `sicala_attachment`, private to the
| conversation's owner, kept 30 days if never filed into a project. The link table is scope C; its
| keys pin the conversation and the file to the same company. Structure only: no existing row is
| written; the widened check accepts every existing row.
*/
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE company_files DROP CONSTRAINT company_files_collection_check');
        DB::statement("ALTER TABLE company_files ADD CONSTRAINT company_files_collection_check CHECK (collection IN ('company_logo', 'project_cover', 'project_document', 'sicala_attachment'))");

        Schema::table('company_ai_conversations', function (Blueprint $table) {
            $table->unique(['company_id', 'id']);
        });

        Schema::create('sicala_conversation_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('conversation_id');
            $table->uuid('file_id');
            $table->foreignUuid('added_by')->nullable()->constrained('users')->nullOnDelete();
            // When it was filed into a project's documents (place_file); null until then.
            $table->timestampTz('filed_at')->nullable();
            $table->timestampTz('created_at');
            $table->foreign('company_id')->references('id')->on('companies');
            $table->foreign(['company_id', 'conversation_id'])->references(['company_id', 'id'])->on('company_ai_conversations')->cascadeOnDelete();
            $table->foreign(['company_id', 'file_id'])->references(['company_id', 'id'])->on('company_files');
            $table->unique(['conversation_id', 'file_id']);
            $table->index(['company_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sicala_conversation_files');
        Schema::table('company_ai_conversations', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'id']);
        });
        DB::statement('ALTER TABLE company_files DROP CONSTRAINT company_files_collection_check');
        DB::statement("ALTER TABLE company_files ADD CONSTRAINT company_files_collection_check CHECK (collection IN ('company_logo', 'project_cover', 'project_document'))");
    }
};
