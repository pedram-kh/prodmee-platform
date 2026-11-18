<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| A project's share links (P2-04, DA-T1, DA-T3, QA7, QA8, QA9, C1): one row per token. The token is
| stored only as its SHA-256 (lookup) and an encrypted copy (to show the link again); never plain.
| Regenerating revokes the old row and inserts a new one; at most one live link per project.
| Documents are off by default (C1). Links are revoked, never deleted.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_share_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('project_id');
            $table->char('token_hash', 64)->unique();
            $table->text('token_encrypted');
            $table->boolean('share_documents')->default(false);
            $table->timestampTz('expires_at')->nullable();
            $table->unsignedInteger('view_count')->default(0);
            $table->timestampTz('last_viewed_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('revoked_at')->nullable();
            $table->foreignUuid('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'project_id']);
            $table->foreign(['company_id', 'project_id'], 'project_share_links_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
        });

        DB::statement('CREATE UNIQUE INDEX project_share_links_one_live ON project_share_links (project_id) WHERE revoked_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('project_share_links');
    }
};
