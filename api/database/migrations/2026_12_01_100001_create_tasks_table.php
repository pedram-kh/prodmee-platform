<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Tasks (CH-010 T2, part A): scope C. A task belongs to its company; it may belong to one of the
| company's projects ((company_id, project_id) → projects) and be assigned to one of the company's
| people ((company_id, assignee_id) → company_user). When that membership goes, the assignee is set
| null on that column only (Postgres 15+ `set null (column)`), the company untouched. The four
| statuses and three priorities are fixed (T2, T9). `due_on` is a date (the same calendar day for
| everyone, P3). `due_notice_sent_on` makes "due tomorrow" once per task and due date (K5);
| `assignee_access_lost_notified_on` makes the creator's "no longer has access" notice once (K2).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->uuid('assignee_id')->nullable();
            $table->uuid('project_id')->nullable();
            $table->date('due_on')->nullable();
            $table->string('priority', 10)->default('medium');
            $table->string('status', 12)->default('todo');
            $table->timestampTz('completed_at')->nullable();
            $table->date('due_notice_sent_on')->nullable();
            $table->date('assignee_access_lost_notified_on')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'assignee_id', 'status', 'due_on']);
            $table->index(['company_id', 'project_id', 'status']);
            $table->foreign(['company_id', 'project_id'], 'tasks_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
        });
        DB::statement('alter table tasks add constraint tasks_assignee_fk foreign key (company_id, assignee_id) references company_user (company_id, user_id) on delete set null (assignee_id)');
        DB::statement("alter table tasks add constraint tasks_priority_check check (priority in ('high', 'medium', 'low'))");
        DB::statement("alter table tasks add constraint tasks_status_check check (status in ('todo', 'in_progress', 'review', 'done'))");
        DB::statement('create index tasks_company_due_live_index on tasks (company_id, due_on) where deleted_at is null');
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
