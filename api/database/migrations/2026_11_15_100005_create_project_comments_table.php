<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Internal comments on a project (P2-01, D7, P8 = A, P9 = A): never shown outside the company.
| The author's name is read from the account when shown; author_name is filled only by the phase 8
| import, for old comments whose author no longer exists. Deleted comments are kept (soft delete).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_comments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('project_id');
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_name', 200)->nullable();
            $table->text('body');
            $table->timestamps();
            $table->softDeletes();
            $table->foreignUuid('deleted_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['company_id', 'project_id', 'created_at']);
            $table->foreign(['company_id', 'project_id'], 'project_comments_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_comments');
    }
};
