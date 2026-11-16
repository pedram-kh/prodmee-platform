<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| A project's documents (P2-03, D2, D13, P16): which file is in which collection of which project,
| with a label and an order. The owner company's row, also when a partner with edit adds one (S7):
| `added_as_company_id` then names the partner (contract 8: for its role, never a scope). Removal is
| soft (D14). No versions (D4).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('project_id');
            $table->uuid('file_id')->unique();
            $table->string('collection', 16);
            $table->string('label', 120)->nullable();
            $table->integer('position');
            $table->foreignUuid('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('added_as_company_id')->nullable()->constrained('companies');
            $table->foreignUuid('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'project_id', 'collection', 'position']);
            $table->foreign(['company_id', 'project_id'], 'project_documents_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
            $table->foreign(['company_id', 'file_id'], 'project_documents_file_fk')
                ->references(['company_id', 'id'])->on('company_files')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE project_documents ADD CONSTRAINT project_documents_collection_check CHECK (collection IN ('pitch_deck', 'scripts', 'bible', 'budget', 'general'))");
        DB::statement('ALTER TABLE project_documents ADD CONSTRAINT project_documents_not_self CHECK (added_as_company_id IS NULL OR added_as_company_id <> company_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('project_documents');
    }
};
