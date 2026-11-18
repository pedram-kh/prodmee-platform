<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Pitches (P2-04, QA2, QA3, QA12, DA-T11): one project offered to one buyer, moving through six
| statuses. Both keys are composite, so a pitch can only join a project and a buyer of its own
| company. No uniqueness on (project, buyer): both sources allow a second pitch. Removal is soft
| (STANDARDS §2.5, C2).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pitches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('project_id');
            $table->uuid('buyer_id');
            $table->string('status', 16)->default('preparing');
            $table->date('last_contact_on')->nullable();
            $table->text('next_step')->nullable();
            $table->timestampTz('status_changed_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'project_id']);
            $table->index(['company_id', 'buyer_id']);
            $table->foreign(['company_id', 'project_id'], 'pitches_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
            $table->foreign(['company_id', 'buyer_id'], 'pitches_buyer_fk')
                ->references(['company_id', 'id'])->on('buyers')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE pitches ADD CONSTRAINT pitches_status_check CHECK (status IN ('preparing', 'sent', 'in_review', 'negotiation', 'closed', 'passed'))");
        DB::statement('ALTER TABLE pitches ADD CONSTRAINT pitches_next_step_length CHECK (next_step IS NULL OR char_length(next_step) <= 2000)');
    }

    public function down(): void
    {
        Schema::dropIfExists('pitches');
    }
};
