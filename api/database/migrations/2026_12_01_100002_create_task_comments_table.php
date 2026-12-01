<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| A task's comments (CH-010 T2): scope C, as project comments (P2-01): the author (null when the
| account is deleted), the body, removed = soft-deleted with who removed it. Inside the task's
| company ((company_id, task_id) → tasks).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_comments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('task_id');
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();
            $table->softDeletes();
            $table->foreignUuid('deleted_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['company_id', 'task_id', 'created_at']);
            $table->foreign(['company_id', 'task_id'], 'task_comments_task_fk')
                ->references(['company_id', 'id'])->on('tasks')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_comments');
    }
};
