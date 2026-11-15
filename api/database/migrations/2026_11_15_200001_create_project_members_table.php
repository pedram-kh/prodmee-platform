<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| People on a project (P2-02, D2–D6; plan P1 = A, C6): scope C. Owners and admins see every project of
| their company; members and externals see only the projects they have a row on. `member` or
| `external` is the membership's role, read when needed (no relation column). No key to company_user:
| leaving a company deletes the membership (LeaveCompany), and the rows stay, giving nothing until the
| person is a member again (D6). The project is referenced inside its company, as comments and links.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('project_id');
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'user_id']);
            $table->index(['company_id', 'user_id', 'project_id']);
            $table->foreign(['company_id', 'project_id'], 'project_members_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_members');
    }
};
