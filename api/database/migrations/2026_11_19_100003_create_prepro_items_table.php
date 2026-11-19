<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Pre-production lists (P2-05, QB3 = B, DB-2 = B, C4): cast, crew, locations and equipment, each item
| with an optional cost in minor units of the project's budget currency (summed into the linked budget
| department). An external sees the lists without costs; a partner with edit edits items through
| setter S7 but never sets or changes a cost (C4). Removal is soft.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prepro_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('project_id');
            $table->string('list', 16);
            $table->string('name', 160);
            $table->string('detail', 500)->nullable();
            $table->bigInteger('cost_minor')->nullable();
            $table->integer('position');
            $table->foreignUuid('added_as_company_id')->nullable()->constrained('companies');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'project_id', 'list', 'position']);
            $table->foreign(['company_id', 'project_id'], 'prepro_items_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE prepro_items ADD CONSTRAINT prepro_items_list_check CHECK (list IN ('cast', 'crew', 'locations', 'equipment'))");
        DB::statement('ALTER TABLE prepro_items ADD CONSTRAINT prepro_items_cost_check CHECK (cost_minor IS NULL OR cost_minor >= 0)');
        DB::statement('ALTER TABLE prepro_items ADD CONSTRAINT prepro_items_not_self CHECK (added_as_company_id IS NULL OR added_as_company_id <> company_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('prepro_items');
    }
};
