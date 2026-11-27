<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| P3 (P6 = A): a project document collection `greenlight`, the files attached to a pipeline's four
| quadrants, seen only by those who see the pipeline (ProjectAccess lists it for the internal audience
| only; no page section other than the pipeline shows it). The P2-05 precedent: a wider check, and
| (company_id, id) unique so `greenlight_quadrant_documents` can refer to a document inside its company.
| No existing row is written; every existing row stays valid.
*/
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE project_documents DROP CONSTRAINT project_documents_collection_check');
        DB::statement("ALTER TABLE project_documents ADD CONSTRAINT project_documents_collection_check CHECK (collection IN ('pitch_deck', 'scripts', 'bible', 'budget', 'general', 'prepro_breakdown', 'prepro_schedule', 'prepro_permits', 'prepro_contracts', 'dailies', 'shooting_plans', 'post', 'delivery', 'greenlight'))");
        Schema::table('project_documents', function (Blueprint $table) {
            $table->unique(['company_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('project_documents', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'id']);
        });
        DB::statement('ALTER TABLE project_documents DROP CONSTRAINT project_documents_collection_check');
        DB::statement("ALTER TABLE project_documents ADD CONSTRAINT project_documents_collection_check CHECK (collection IN ('pitch_deck', 'scripts', 'bible', 'budget', 'general', 'prepro_breakdown', 'prepro_schedule', 'prepro_permits', 'prepro_contracts', 'dailies', 'shooting_plans', 'post', 'delivery'))");
    }
};
