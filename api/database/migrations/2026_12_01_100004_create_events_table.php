<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Calendar events (CH-010 T4, T5; part B): scope C. An event belongs to its company and, optionally,
| to one of its projects ((company_id, project_id) → projects); without a project it is personal to
| its creator and its invitees (K1). Either all-day (`starts_on`, and `ends_on` for several days: the
| same calendar days for everyone, P3) or timed (`starts_at`, `ends_at`: instants, stored in UTC and
| shown in each person's zone); a check keeps exactly one kind. Six types (P10).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->string('title', 200);
            $table->string('type', 12)->default('other');
            $table->uuid('project_id')->nullable();
            $table->boolean('all_day')->default(false);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'starts_at']);
            $table->index(['company_id', 'starts_on']);
            $table->index(['company_id', 'project_id']);
            $table->foreign(['company_id', 'project_id'], 'events_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
        });
        DB::statement("alter table events add constraint events_type_check check (type in ('meeting', 'shoot', 'deadline', 'delivery', 'callback', 'other'))");
        DB::statement('alter table events add constraint events_kind_check check ((all_day and starts_on is not null and starts_at is null and ends_at is null) or (not all_day and starts_at is not null and ends_at is not null and starts_on is null and ends_on is null))');
        DB::statement('alter table events add constraint events_order_check check ((ends_on is null or ends_on >= starts_on) and (ends_at is null or ends_at > starts_at))');
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
