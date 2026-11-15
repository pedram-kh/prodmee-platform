<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| A partnership on a project (P2-02 half 2, D7, D8, D14): scope C, owned by the **owner** company
| (`company_id`). `partner_company_id` is the co-producing company. Never deleted: invited → active
| or declined; active → removed (by the owner) or ended by the partner (`ended_by`). The project is
| referenced inside its company; (`id`, `partner_company_id`) is unique so the partner's people table
| can only point at a partnership of its own company. At most one open (invited or active)
| partnership per project and partner.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_companies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('project_id');
            $table->foreignUuid('partner_company_id')->constrained('companies');
            $table->string('access', 10);
            $table->string('status', 10);
            $table->string('ended_by', 10)->nullable();
            $table->foreignUuid('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->unique(['id', 'partner_company_id']);
            $table->index(['company_id', 'project_id']);
            $table->index(['partner_company_id', 'status']);
            $table->foreign(['company_id', 'project_id'], 'project_companies_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE project_companies ADD CONSTRAINT project_companies_access CHECK (access in ('read', 'edit'))");
        DB::statement("ALTER TABLE project_companies ADD CONSTRAINT project_companies_status CHECK (status in ('invited', 'active', 'declined', 'removed'))");
        DB::statement("ALTER TABLE project_companies ADD CONSTRAINT project_companies_ended_by CHECK (ended_by is null or ended_by in ('owner', 'partner'))");
        DB::statement('ALTER TABLE project_companies ADD CONSTRAINT project_companies_not_self CHECK (partner_company_id <> company_id)');
        DB::statement("CREATE UNIQUE INDEX project_companies_open ON project_companies (project_id, partner_company_id) WHERE status in ('invited', 'active')");
    }

    public function down(): void
    {
        Schema::dropIfExists('project_companies');
    }
};
