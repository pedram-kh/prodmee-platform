<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| A task's people (CH-011 X3): scope C, one row per task and person. Inside the company by composite
| keys to the task ((company_id, task_id) → tasks, cascade) and to the person's membership
| ((company_id, user_id) → company_user, cascade: a person who leaves the company leaves their
| assignments). Per person: when they were last told "due tomorrow" (once per task and due date, K5)
| and when their creator was told they lost access (once, K2). `tasks.assignee_id` stays in place, no
| longer read or written (TD-103). Structure only: `tasks:copy-assignees` copies the old assignees.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_assignees', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('task_id');
            $table->uuid('user_id');
            $table->date('due_notice_sent_on')->nullable();
            $table->date('access_lost_notified_on')->nullable();
            $table->timestampTz('created_at')->nullable();

            $table->unique(['task_id', 'user_id']);
            $table->index(['company_id', 'user_id', 'task_id']);
            $table->index(['company_id', 'task_id']);
            $table->foreign(['company_id', 'task_id'], 'task_assignees_task_fk')
                ->references(['company_id', 'id'])->on('tasks')->cascadeOnDelete();
            $table->foreign(['company_id', 'user_id'], 'task_assignees_member_fk')
                ->references(['company_id', 'user_id'])->on('company_user')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_assignees');
    }
};
