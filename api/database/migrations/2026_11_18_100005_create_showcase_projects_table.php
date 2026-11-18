<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| The projects in a showcase (P2-04, DA-T14), in order. An association, removed outright like a
| project member (C2); both keys composite, so a showcase holds only its own company's projects.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('showcase_projects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('showcase_id');
            $table->uuid('project_id');
            $table->integer('position');
            $table->timestamps();

            $table->unique(['showcase_id', 'project_id']);
            $table->index(['company_id', 'project_id']);
            $table->foreign(['company_id', 'showcase_id'], 'showcase_projects_showcase_fk')
                ->references(['company_id', 'id'])->on('showcases')->cascadeOnDelete();
            $table->foreign(['company_id', 'project_id'], 'showcase_projects_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('showcase_projects');
    }
};
