<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| A project's budget plan (P2-05, DB-1 = A, DB-2 = B, DB-3 = A, QB10 = A): one plan per project,
| created on its first write (no row for a project without one); departments (categories) and their
| lines. Money in minor units of the plan's currency (CLP 0 decimals, the others 2), never negative;
| totals are summed by the server. A category may be linked to one pre-production list (cast, crew,
| locations, equipment; one per plan): its linked line is the sum of that list's costs, read, never
| copied. Categories and items carry `project_id` so a partner reads them through tenancy.md X5b like
| every other child of a project. Removal is soft (STANDARDS §2.5).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('project_id');
            $table->char('currency', 3);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'project_id']);
            $table->unique(['company_id', 'id']);
            $table->foreign(['company_id', 'project_id'], 'budget_plans_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE budget_plans ADD CONSTRAINT budget_plans_currency_check CHECK (currency ~ '^[A-Z]{3}$')");

        Schema::create('budget_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('project_id');
            $table->uuid('plan_id');
            $table->string('name', 120);
            $table->integer('position');
            $table->string('linked_list', 16)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'project_id', 'position']);
            $table->foreign(['company_id', 'plan_id'], 'budget_categories_plan_fk')
                ->references(['company_id', 'id'])->on('budget_plans')->restrictOnDelete();
            $table->foreign(['company_id', 'project_id'], 'budget_categories_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE budget_categories ADD CONSTRAINT budget_categories_linked_check CHECK (linked_list IS NULL OR linked_list IN ('cast', 'crew', 'locations', 'equipment'))");
        DB::statement('CREATE UNIQUE INDEX budget_categories_one_link ON budget_categories (plan_id, linked_list) WHERE linked_list IS NOT NULL AND deleted_at IS NULL');

        Schema::create('budget_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('project_id');
            $table->uuid('category_id');
            $table->string('label', 200);
            $table->bigInteger('budget_minor')->default(0);
            $table->bigInteger('spent_minor')->default(0);
            $table->integer('position');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'category_id', 'position']);
            $table->index(['company_id', 'project_id']);
            $table->foreign(['company_id', 'category_id'], 'budget_items_category_fk')
                ->references(['company_id', 'id'])->on('budget_categories')->restrictOnDelete();
            $table->foreign(['company_id', 'project_id'], 'budget_items_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE budget_items ADD CONSTRAINT budget_items_money_check CHECK (budget_minor >= 0 AND spent_minor >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_items');
        Schema::dropIfExists('budget_categories');
        Schema::dropIfExists('budget_plans');
    }
};
