<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| A group on a project (CH-008, G3): scope C. Its live group's people are on the project as if added
| one by one. Both sides inside the same company (composite keys): a group never reaches another
| company's project (P8 = A). Indexes (company_id, project_id) and (company_id, group_id) lead with
| the company (C3).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('project_id');
            $table->uuid('group_id');
            $table->foreignUuid('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'group_id']);
            $table->index(['company_id', 'project_id', 'group_id']);
            $table->index(['company_id', 'group_id', 'project_id']);
            $table->foreign(['company_id', 'project_id'], 'project_groups_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
            $table->foreign(['company_id', 'group_id'], 'project_groups_group_fk')
                ->references(['company_id', 'id'])->on('groups')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_groups');
    }
};
