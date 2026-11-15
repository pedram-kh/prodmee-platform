<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| A partner's own people on a shared project (P2-02 half 2, D9, P16 = B): scope C, owned by the
| **partner** company. (`partnership_id`, `company_id`) points at `project_companies(id,
| partner_company_id)`, so the database refuses a row for a partnership that is not this company's.
| `user_id` → users, not company_user (C6: leaving deletes the membership; the row stays and gives
| nothing). Gives access only while the partnership is active (the reads join it).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_project_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('partnership_id');
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['partnership_id', 'user_id']);
            $table->index(['company_id', 'user_id']);
            $table->foreign(['partnership_id', 'company_id'], 'partner_project_members_partnership_fk')
                ->references(['id', 'partner_company_id'])->on('project_companies')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_project_members');
    }
};
