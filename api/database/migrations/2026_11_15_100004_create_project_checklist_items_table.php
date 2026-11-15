<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| A project's checklist (P2-01, D7, P1 = A): one row per item ever ticked (sparse, as the old
| platform), with who ticked it and when. The 27 keys are config/prodmee/slate.php; the check
| repeats them. The project is referenced inside its company (company_id, project_id).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_checklist_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('project_id');
            $table->string('item_key', 30);
            $table->boolean('done')->default(false);
            $table->foreignUuid('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'item_key']);
            $table->index(['company_id', 'project_id']);
            $table->foreign(['company_id', 'project_id'], 'project_checklist_items_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE project_checklist_items ADD CONSTRAINT project_checklist_items_key_check CHECK (item_key IN ('dev_deck', 'dev_bible', 'dev_script', 'dev_rights', 'dev_pkg', 'fin_topsheet', 'fin_budget', 'fin_plan', 'fin_deal', 'fin_green', 'pre_cast', 'pre_crew', 'pre_loc', 'pre_equip', 'pre_sched', 'pre_legal', 'prod_shoot', 'prod_dailies', 'post_edit', 'post_sound', 'post_music', 'post_color', 'post_vfx', 'post_deliver', 'post_mkt', 'del_screen', 'del_dist'))");
        DB::statement('ALTER TABLE project_checklist_items ADD CONSTRAINT project_checklist_items_done_check CHECK ((done AND done_at IS NOT NULL) OR (NOT done AND done_by IS NULL AND done_at IS NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('project_checklist_items');
    }
};
